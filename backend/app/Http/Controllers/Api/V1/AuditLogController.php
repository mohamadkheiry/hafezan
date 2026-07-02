<?php

namespace App\Http\Controllers\Api\V1;

use App\Core\BranchScope;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;

class AuditLogController extends Controller
{
    public function index(Request $request)
    {
        $user = $this->requireUser();

        $auditTable = Database::table('audit_logs');
        $usersTable = Database::table('users');

        $wheres = [];
        $params = [];

        if (!BranchScope::isOrgManager($user)) {
            $branchId = BranchScope::userBranchId($user);
            $wheres[] = '(al.branch_context_id = :branch_id OR al.branch_context_id IS NULL)';
            $params['branch_id'] = $branchId;
        }

        if ($actionType = $request->query('action_type')) {
            $wheres[] = 'al.action_type = :action_type';
            $params['action_type'] = $actionType;
        }
        if ($entityType = $request->query('entity_type')) {
            $wheres[] = 'al.entity_type = :entity_type';
            $params['entity_type'] = $entityType;
        }
        if ($actorUserId = $request->query('actor_user_id')) {
            $wheres[] = 'al.actor_user_id = :actor_user_id';
            $params['actor_user_id'] = $actorUserId;
        }
        if ($dateFrom = $request->query('date_from')) {
            $wheres[] = 'al.created_at >= :date_from';
            $params['date_from'] = $dateFrom . ' 00:00:00';
        }
        if ($dateTo = $request->query('date_to')) {
            $wheres[] = 'al.created_at <= :date_to';
            $params['date_to'] = $dateTo . ' 23:59:59';
        }

        $whereSql = empty($wheres) ? '' : ('WHERE ' . implode(' AND ', $wheres));

        $page = max(1, (int) $request->query('page', 1));
        $perPage = max(1, min(200, (int) $request->query('per_page', 20)));
        $offset = ($page - 1) * $perPage;

        $totalRow = Database::fetchOne(
            "SELECT COUNT(*) AS c FROM `$auditTable` al $whereSql",
            $params
        );
        $total = (int) ($totalRow['c'] ?? 0);

        $rows = Database::fetchAll(
            "SELECT al.*, u.first_name AS actor_first_name, u.last_name AS actor_last_name
             FROM `$auditTable` al
             LEFT JOIN `$usersTable` u ON u.id = al.actor_user_id
             $whereSql
             ORDER BY al.created_at DESC, al.id DESC
             LIMIT $perPage OFFSET $offset",
            $params
        );

        $items = array_map([$this, 'present'], $rows);

        $meta = [
            'page' => $page,
            'per_page' => $perPage,
            'total' => $total,
            'total_pages' => (int) ceil($total / $perPage),
        ];

        Response::success($items, null, 200, $meta);
    }

    private function present(array $r)
    {
        $actorName = trim(($r['actor_first_name'] ?? '') . ' ' . ($r['actor_last_name'] ?? ''));
        return [
            'id' => (int) $r['id'],
            'actor_user_id' => $r['actor_user_id'] !== null ? (int) $r['actor_user_id'] : null,
            'actor_name' => $actorName !== '' ? $actorName : null,
            'action_type' => $r['action_type'],
            'entity_type' => $r['entity_type'],
            'entity_id' => $r['entity_id'] !== null ? (int) $r['entity_id'] : null,
            'previous_data' => $this->decodeJson($r['previous_data']),
            'new_data' => $this->decodeJson($r['new_data']),
            'ip_address' => $r['ip_address'],
            'user_agent' => $r['user_agent'],
            'branch_context_id' => $r['branch_context_id'] !== null ? (int) $r['branch_context_id'] : null,
            'created_at' => $r['created_at'],
        ];
    }

    private function decodeJson($value)
    {
        if ($value === null || $value === '') {
            return null;
        }
        $decoded = json_decode($value, true);
        return $decoded === null ? $value : $decoded;
    }
}
