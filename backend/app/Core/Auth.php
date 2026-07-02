<?php

namespace App\Core;

/**
 * احراز هویت مبتنی بر نشست سرور (session) + جدول sessions برای امکان
 * ابطال واقعی نشست‌ها (خروج از سیستم، غیرفعال‌سازی کاربر توسط مدیر و ...).
 */
class Auth
{
    private static $cachedUser = null;
    private static $checked = false;

    const SESSION_LIFETIME_DAYS = 7;

    public static function attempt($username, $password)
    {
        $usersTable = Database::table('users');
        $user = Database::fetchOne("SELECT * FROM `$usersTable` WHERE username = :u AND deleted_at IS NULL LIMIT 1", ['u' => $username]);

        if (!$user || !PasswordHasher::verify($password, $user['password_hash'])) {
            return ['ok' => false, 'error' => 'invalid_credentials'];
        }

        if ($user['status'] === 'rejected') {
            return ['ok' => false, 'error' => 'rejected', 'user' => $user];
        }
        if ($user['status'] === 'inactive') {
            return ['ok' => false, 'error' => 'inactive', 'user' => $user];
        }

        if (PasswordHasher::needsRehash($user['password_hash'])) {
            Database::query("UPDATE `$usersTable` SET password_hash = :h WHERE id = :id", [
                'h' => PasswordHasher::hash($password),
                'id' => $user['id'],
            ]);
        }

        self::startSessionFor($user);

        Database::query("UPDATE `$usersTable` SET last_login_at = NOW(), last_login_ip = :ip WHERE id = :id", [
            'ip' => (new Request())->ip(),
            'id' => $user['id'],
        ]);

        return ['ok' => true, 'user' => self::user(true)];
    }

    private static function startSessionFor(array $user)
    {
        session_regenerate_id(true);
        $_SESSION['user_id'] = (int) $user['id'];

        $sessionsTable = Database::table('sessions');
        $req = new Request();
        Database::query(
            "INSERT INTO `$sessionsTable` (id, user_id, ip_address, user_agent, last_activity, expires_at)
             VALUES (:id, :uid, :ip, :ua, NOW(), DATE_ADD(NOW(), INTERVAL :days DAY))
             ON DUPLICATE KEY UPDATE user_id = :uid2, ip_address = :ip2, user_agent = :ua2, last_activity = NOW(), expires_at = DATE_ADD(NOW(), INTERVAL :days2 DAY)",
            [
                'id' => session_id(), 'uid' => $user['id'], 'ip' => $req->ip(), 'ua' => $req->userAgent(), 'days' => self::SESSION_LIFETIME_DAYS,
                'uid2' => $user['id'], 'ip2' => $req->ip(), 'ua2' => $req->userAgent(), 'days2' => self::SESSION_LIFETIME_DAYS,
            ]
        );
    }

    public static function logout()
    {
        $sessionsTable = Database::table('sessions');
        Database::query("DELETE FROM `$sessionsTable` WHERE id = :id", ['id' => session_id()]);
        unset($_SESSION['user_id']);
        self::$cachedUser = null;
        self::$checked = false;
        session_regenerate_id(true);
    }

    public static function logoutAllSessions($userId)
    {
        $sessionsTable = Database::table('sessions');
        Database::query("DELETE FROM `$sessionsTable` WHERE user_id = :id", ['id' => $userId]);
    }

    public static function check()
    {
        return self::user() !== null;
    }

    public static function id()
    {
        $user = self::user();
        return $user ? (int) $user['id'] : null;
    }

    /**
     * @return array|null کاربر جاری همراه با roles و permissions
     */
    public static function user($fresh = false)
    {
        if (self::$checked && !$fresh) {
            return self::$cachedUser;
        }
        self::$checked = true;
        self::$cachedUser = null;

        if (empty($_SESSION['user_id']) || !Database::isBooted()) {
            return null;
        }

        $sessionsTable = Database::table('sessions');
        $session = Database::fetchOne(
            "SELECT * FROM `$sessionsTable` WHERE id = :id AND user_id = :uid AND expires_at > NOW() LIMIT 1",
            ['id' => session_id(), 'uid' => $_SESSION['user_id']]
        );
        if (!$session) {
            unset($_SESSION['user_id']);
            return null;
        }

        $usersTable = Database::table('users');
        $user = Database::fetchOne("SELECT * FROM `$usersTable` WHERE id = :id AND deleted_at IS NULL LIMIT 1", ['id' => $_SESSION['user_id']]);
        if (!$user || in_array($user['status'], ['rejected', 'inactive'], true)) {
            return null;
        }

        $user['roles'] = self::rolesFor($user['id']);
        $user['permissions'] = self::permissionsFor(array_column($user['roles'], 'id'));

        self::$cachedUser = $user;
        return $user;
    }

    public static function rolesFor($userId)
    {
        $rolesTable = Database::table('roles');
        $userRolesTable = Database::table('user_roles');
        return Database::fetchAll(
            "SELECT r.* FROM `$rolesTable` r
             INNER JOIN `$userRolesTable` ur ON ur.role_id = r.id
             WHERE ur.user_id = :uid ORDER BY r.id ASC",
            ['uid' => $userId]
        );
    }

    private static function permissionsFor(array $roleIds)
    {
        if (empty($roleIds)) {
            return [];
        }
        $permissionsTable = Database::table('permissions');
        $rolePermTable = Database::table('role_permissions');
        $placeholders = implode(',', array_fill(0, count($roleIds), '?'));
        $stmt = Database::pdo()->prepare(
            "SELECT DISTINCT p.slug FROM `$permissionsTable` p
             INNER JOIN `$rolePermTable` rp ON rp.permission_id = p.id
             WHERE rp.role_id IN ($placeholders)"
        );
        $stmt->execute($roleIds);
        return array_column($stmt->fetchAll(), 'slug');
    }

    public static function hasRole($slug)
    {
        $user = self::user();
        if (!$user) {
            return false;
        }
        foreach ($user['roles'] as $role) {
            if ($role['slug'] === $slug) {
                return true;
            }
        }
        return false;
    }

    public static function activeRoleSlug()
    {
        $user = self::user();
        if (!$user) {
            return null;
        }
        foreach ($user['roles'] as $role) {
            if ((int) $role['id'] === (int) $user['active_role_id']) {
                return $role['slug'];
            }
        }
        return $user['roles'][0]['slug'] ?? null;
    }

    public static function can($permissionSlug)
    {
        $user = self::user();
        return $user && in_array($permissionSlug, $user['permissions'], true);
    }

    public static function switchActiveRole($userId, $roleId)
    {
        $roles = self::rolesFor($userId);
        $ids = array_column($roles, 'id');
        if (!in_array((int) $roleId, array_map('intval', $ids), true)) {
            return false;
        }
        $usersTable = Database::table('users');
        Database::query("UPDATE `$usersTable` SET active_role_id = :rid WHERE id = :uid", ['rid' => $roleId, 'uid' => $userId]);
        self::$checked = false;
        return true;
    }
}
