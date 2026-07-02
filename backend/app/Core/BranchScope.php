<?php

namespace App\Core;

/**
 * قوانین محدودسازی دسترسی بر اساس شعبه.
 * مسئول تشکل: دسترسی کامل به همه شعبه‌ها.
 * مسئول شعبه/مربی/قرآن‌آموز: فقط شعبه خودشان.
 */
class BranchScope
{
    public static function isOrgManager(array $user)
    {
        return in_array('organization_manager', array_column($user['roles'], 'slug'), true);
    }

    public static function userBranchId(array $user)
    {
        return $user['branch_id'] !== null ? (int) $user['branch_id'] : null;
    }

    public static function canAccessBranch(array $user, $branchId)
    {
        if (self::isOrgManager($user)) {
            return true;
        }
        return self::userBranchId($user) === (int) $branchId;
    }

    public static function assertCanAccessBranch(array $user, $branchId)
    {
        if (!self::canAccessBranch($user, $branchId)) {
            Response::error('شما به این شعبه دسترسی ندارید.', 403, [], 'branch_forbidden');
        }
    }

    /** اعمال فیلتر شعبه روی QueryBuilder، مگر برای مسئول تشکل */
    public static function applyScope(QueryBuilder $qb, array $user, $branchColumn = 'branch_id')
    {
        if (!self::isOrgManager($user)) {
            $qb->where($branchColumn, self::userBranchId($user));
        }
        return $qb;
    }
}
