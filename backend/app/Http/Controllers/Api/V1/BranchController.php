<?php

namespace App\Http\Controllers\Api\V1;

use App\Core\AuditLogger;
use App\Core\Controller;
use App\Core\Database;
use App\Core\QueryBuilder;
use App\Core\Request;
use App\Core\Response;

class BranchController extends Controller
{
    /**
     * فهرست عمومی شعبه‌های فعال (بدون نیاز به ورود) - فقط id/name، برای فرم ثبت‌نام.
     */
    public function publicList(Request $request)
    {
        $rows = Database::fetchAll(
            "SELECT id, name FROM `" . Database::table('branches') . "` WHERE status = 'active' ORDER BY name ASC"
        );
        Response::success($rows);
    }

    public function index(Request $request)
    {
        $qb = QueryBuilder::make(Database::table('branches'));
        if ($search = $request->query('search')) {
            $qb->whereLike('name', $search);
        }
        if ($status = $request->query('status')) {
            $qb->where('status', $status);
        }
        $qb->orderBy('name', 'asc');

        if ($request->query('all') === '1') {
            Response::success($qb->get());
            return;
        }
        $result = $qb->paginate($request->query('page', 1), $request->query('per_page', 50));
        Response::success($result['items'], null, 200, $result['meta']);
    }

    public function show(Request $request)
    {
        $branch = QueryBuilder::find(Database::table('branches'), $request->param('id'));
        if (!$branch) {
            Response::error('شعبه یافت نشد.', 404);
        }
        Response::success($branch);
    }

    public function store(Request $request)
    {
        $data = $this->validate($request, [
            'name' => 'required|string|max:150',
            'code' => 'required|string|max:30|unique:branches,code',
            'address' => 'nullable|string|max:500',
            'phone' => 'nullable|string|max:30',
            'manager_name' => 'nullable|string|max:150',
        ], ['name' => 'نام شعبه', 'code' => 'کد شعبه']);

        $id = QueryBuilder::insert(Database::table('branches'), [
            'name' => $data['name'], 'code' => $data['code'],
            'address' => $data['address'] ?? null, 'phone' => $data['phone'] ?? null,
            'manager_name' => $data['manager_name'] ?? null, 'status' => 'active',
        ]);
        AuditLogger::log('branch.create', 'branch', $id, null, $data);
        Response::success(QueryBuilder::find(Database::table('branches'), $id), 'شعبه ایجاد شد.', 201);
    }

    public function update(Request $request)
    {
        $id = $request->param('id');
        $branch = QueryBuilder::find(Database::table('branches'), $id);
        if (!$branch) {
            Response::error('شعبه یافت نشد.', 404);
        }
        $data = $this->validate($request, [
            'name' => 'required|string|max:150',
            'code' => 'required|string|max:30|unique:branches,code,' . $id,
            'address' => 'nullable|string|max:500',
            'phone' => 'nullable|string|max:30',
            'manager_name' => 'nullable|string|max:150',
            'status' => 'nullable|in:active,inactive',
        ]);
        $update = array_merge($data, ['updated_at' => date('Y-m-d H:i:s')]);
        QueryBuilder::update(Database::table('branches'), $id, $update);
        AuditLogger::log('branch.update', 'branch', $id, $branch, $update);

        Response::success(QueryBuilder::find(Database::table('branches'), $id), 'شعبه به‌روزرسانی شد.');
    }

    public function destroy(Request $request)
    {
        $id = $request->param('id');
        $branch = QueryBuilder::find(Database::table('branches'), $id);
        if (!$branch) {
            Response::error('شعبه یافت نشد.', 404);
        }
        QueryBuilder::softDelete(Database::table('branches'), $id);
        AuditLogger::log('branch.delete', 'branch', $id, $branch, null);
        Response::success(null, 'شعبه حذف شد.');
    }
}
