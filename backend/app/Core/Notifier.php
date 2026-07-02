<?php

namespace App\Core;

class Notifier
{
    public static function send($userId, $title, $message, $type = 'general', $relatedType = null, $relatedId = null)
    {
        if (!Database::isBooted()) {
            return;
        }
        $table = Database::table('notifications');
        Database::query(
            "INSERT INTO `$table` (user_id, title, message, type, related_entity_type, related_entity_id)
             VALUES (:uid, :title, :message, :type, :retype, :reid)",
            [
                'uid' => $userId, 'title' => $title, 'message' => $message, 'type' => $type,
                'retype' => $relatedType, 'reid' => $relatedId,
            ]
        );
    }

    public static function sendToMany(array $userIds, $title, $message, $type = 'general', $relatedType = null, $relatedId = null)
    {
        foreach (array_unique($userIds) as $uid) {
            self::send($uid, $title, $message, $type, $relatedType, $relatedId);
        }
    }

    public static function sendToRole($roleSlug, $title, $message, $type = 'general', $relatedType = null, $relatedId = null, $branchId = null)
    {
        $usersTable = Database::table('users');
        $userRolesTable = Database::table('user_roles');
        $rolesTable = Database::table('roles');
        $sql = "SELECT DISTINCT u.id FROM `$usersTable` u
                INNER JOIN `$userRolesTable` ur ON ur.user_id = u.id
                INNER JOIN `$rolesTable` r ON r.id = ur.role_id
                WHERE r.slug = :slug AND u.deleted_at IS NULL AND u.status = 'approved'";
        $params = ['slug' => $roleSlug];
        if ($branchId) {
            $sql .= ' AND u.branch_id = :bid';
            $params['bid'] = $branchId;
        }
        $rows = Database::fetchAll($sql, $params);
        self::sendToMany(array_column($rows, 'id'), $title, $message, $type, $relatedType, $relatedId);
    }
}
