<?php

namespace App\Http\Controllers\Api\V1;

use App\Core\AuditLogger;
use App\Core\Auth;
use App\Core\BranchScope;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Notifier;
use App\Core\QueryBuilder;
use App\Core\Request;
use App\Core\Response;

class AssignmentController extends Controller
{
    private function table()
    {
        return Database::table('teacher_student_assignments');
    }

    public function index(Request $request)
    {
        $user = $this->requireUser();
        $qb = QueryBuilder::make($this->table(), null);

        if (!BranchScope::isOrgManager($user)) {
            $qb->where('branch_id', BranchScope::userBranchId($user));
        } elseif ($branchId = $request->query('branch_id')) {
            $qb->where('branch_id', $branchId);
        }

        if ($teacherId = $request->query('teacher_id')) {
            $qb->where('teacher_id', $teacherId);
        }
        if ($learnerId = $request->query('learner_id')) {
            $qb->where('learner_id', $learnerId);
        }
        if ($request->query('active_only')) {
            $qb->whereRaw('`unassigned_at` IS NULL');
        }

        $qb->orderBy('assigned_at', 'desc');
        $result = $qb->paginate($request->query('page', 1), $request->query('per_page', 20));
        $result['items'] = array_map([$this, 'present'], $result['items']);
        Response::success($result['items'], null, 200, $result['meta']);
    }

    public function store(Request $request)
    {
        $actor = $this->requireUser();
        $data = $this->validate($request, [
            'learner_id' => 'required|integer|exists:users,id',
            'teacher_id' => 'required|integer|exists:users,id',
        ], [
            'learner_id' => 'قرآن‌آموز',
            'teacher_id' => 'مربی',
        ]);

        $usersTable = Database::table('users');
        $learner = Database::fetchOne("SELECT * FROM `$usersTable` WHERE id = :id AND deleted_at IS NULL", ['id' => $data['learner_id']]);
        $teacher = Database::fetchOne("SELECT * FROM `$usersTable` WHERE id = :id AND deleted_at IS NULL", ['id' => $data['teacher_id']]);
        if (!$learner) {
            Response::error('قرآن‌آموز یافت نشد.', 404);
        }
        if (!$teacher) {
            Response::error('مربی یافت نشد.', 404);
        }

        if (!BranchScope::isOrgManager($actor) && (int) $actor['branch_id'] !== (int) $learner['branch_id']) {
            Response::error('این قرآن‌آموز در شعبه شما نیست.', 403);
        }
        if ((int) $learner['branch_id'] !== (int) $teacher['branch_id']) {
            Response::error('مربی و قرآن‌آموز باید در یک شعبه باشند.', 422);
        }
        BranchScope::assertCanAccessBranch($actor, $learner['branch_id']);

        $branchId = $learner['branch_id'];

        $newId = Database::transaction(function () use ($data, $branchId, $actor) {
            $activeQb = QueryBuilder::make($this->table(), null);
            $activeQb->where('learner_id', $data['learner_id'])->whereRaw('`unassigned_at` IS NULL');
            $active = $activeQb->get();
            foreach ($active as $row) {
                QueryBuilder::update($this->table(), $row['id'], ['unassigned_at' => date('Y-m-d H:i:s')]);
            }
            return QueryBuilder::insert($this->table(), [
                'teacher_id' => $data['teacher_id'],
                'learner_id' => $data['learner_id'],
                'branch_id' => $branchId,
                'assigned_at' => date('Y-m-d H:i:s'),
                'assigned_by' => $actor['id'],
                'created_at' => date('Y-m-d H:i:s'),
            ]);
        });

        AuditLogger::log('assignment.create', 'teacher_student_assignment', $newId, null, [
            'teacher_id' => $data['teacher_id'], 'learner_id' => $data['learner_id'], 'branch_id' => $branchId,
        ], $branchId);

        Notifier::send($data['learner_id'], 'تخصیص مربی', 'یک مربی جدید به شما تخصیص داده شد.', 'teacher_assigned', 'teacher_student_assignment', $newId);
        Notifier::send($data['teacher_id'], 'تخصیص قرآن‌آموز جدید', 'یک قرآن‌آموز جدید به شما تخصیص داده شد.', 'teacher_assigned', 'teacher_student_assignment', $newId);

        Response::success($this->present(QueryBuilder::find($this->table(), $newId)), 'مربی با موفقیت تخصیص داده شد.', 201);
    }

    public function unassign(Request $request)
    {
        $actor = $this->requireUser();
        $id = $request->param('id');
        $assignment = QueryBuilder::find($this->table(), $id);
        if (!$assignment) {
            Response::error('تخصیص یافت نشد.', 404);
        }
        BranchScope::assertCanAccessBranch($actor, $assignment['branch_id']);

        if ($assignment['unassigned_at'] !== null) {
            Response::error('این تخصیص قبلا لغو شده است.', 422);
        }

        QueryBuilder::update($this->table(), $id, ['unassigned_at' => date('Y-m-d H:i:s')]);
        AuditLogger::log('assignment.unassign', 'teacher_student_assignment', $id, $assignment, ['unassigned_at' => date('Y-m-d H:i:s')], $assignment['branch_id']);

        Response::success(null, 'تخصیص لغو شد.');
    }

    public function history(Request $request)
    {
        $user = $this->requireUser();
        $learnerId = $request->query('learner_id');
        $teacherId = $request->query('teacher_id');
        if (!$learnerId && !$teacherId) {
            Response::error('شناسه قرآن‌آموز یا مربی الزامی است.', 422, [
                'learner_id' => ['یکی از فیلدهای learner_id یا teacher_id الزامی است.'],
            ]);
        }

        $qb = QueryBuilder::make($this->table(), null);
        if (!BranchScope::isOrgManager($user)) {
            $qb->where('branch_id', BranchScope::userBranchId($user));
        }
        if ($learnerId) {
            $qb->where('learner_id', $learnerId);
        }
        if ($teacherId) {
            $qb->where('teacher_id', $teacherId);
        }
        $qb->orderBy('assigned_at', 'desc');

        $items = array_map([$this, 'present'], $qb->get());
        Response::success($items);
    }

    private function present(array $a)
    {
        $usersTable = Database::table('users');
        $teacher = Database::fetchOne("SELECT first_name, last_name FROM `$usersTable` WHERE id = :id", ['id' => $a['teacher_id']]);
        $learner = Database::fetchOne("SELECT first_name, last_name FROM `$usersTable` WHERE id = :id", ['id' => $a['learner_id']]);
        return [
            'id' => (int) $a['id'],
            'teacher_id' => (int) $a['teacher_id'],
            'teacher_name' => $teacher ? trim($teacher['first_name'] . ' ' . $teacher['last_name']) : null,
            'learner_id' => (int) $a['learner_id'],
            'learner_name' => $learner ? trim($learner['first_name'] . ' ' . $learner['last_name']) : null,
            'branch_id' => (int) $a['branch_id'],
            'assigned_at' => $a['assigned_at'],
            'unassigned_at' => $a['unassigned_at'],
            'is_active' => $a['unassigned_at'] === null,
            'assigned_by' => $a['assigned_by'] !== null ? (int) $a['assigned_by'] : null,
        ];
    }
}
