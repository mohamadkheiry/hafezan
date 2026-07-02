<?php

namespace App\Core;

class AuditLogger
{
    public static function log($actionType, $entityType = null, $entityId = null, $previousData = null, $newData = null, $branchId = null)
    {
        if (!Database::isBooted()) {
            return;
        }
        $table = Database::table('audit_logs');
        $req = new Request();
        $actor = Auth::id();

        Database::query(
            "INSERT INTO `$table`
             (actor_user_id, action_type, entity_type, entity_id, previous_data, new_data, ip_address, user_agent, branch_context_id)
             VALUES (:actor, :action, :etype, :eid, :prev, :new, :ip, :ua, :branch)",
            [
                'actor' => $actor,
                'action' => $actionType,
                'etype' => $entityType,
                'eid' => $entityId,
                'prev' => $previousData !== null ? json_encode($previousData, JSON_UNESCAPED_UNICODE) : null,
                'new' => $newData !== null ? json_encode($newData, JSON_UNESCAPED_UNICODE) : null,
                'ip' => $req->ip(),
                'ua' => $req->userAgent(),
                'branch' => $branchId,
            ]
        );
    }
}
