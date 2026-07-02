<?php

namespace App\Core;

class Str
{
    /**
     * تولید slug. برای متن فارسی/عربی چون تبدیل حرف به حرف معنی‌دار نیست،
     * در صورت نبود ورودی لاتین، یک شناسه یکتای کوتاه تولید می‌شود.
     */
    public static function slugify($text, $fallbackPrefix = 'item')
    {
        $text = trim((string) $text);
        $ascii = preg_replace('/[^A-Za-z0-9\-\s]/', '', $text);
        $ascii = strtolower(trim($ascii));
        $ascii = preg_replace('/[\s_]+/', '-', $ascii);
        $ascii = preg_replace('/-+/', '-', $ascii);
        $ascii = trim($ascii, '-');

        if ($ascii === '' || mb_strlen($ascii) < 2) {
            return $fallbackPrefix . '-' . substr(bin2hex(random_bytes(4)), 0, 8);
        }
        return $ascii;
    }

    public static function ensureUniqueSlug($table, $baseSlug, $column = 'slug', $ignoreId = null)
    {
        $slug = $baseSlug;
        $i = 1;
        while (true) {
            $sql = "SELECT COUNT(*) AS c FROM `$table` WHERE `$column` = :s";
            $params = ['s' => $slug];
            if ($ignoreId) {
                $sql .= ' AND id != :id';
                $params['id'] = $ignoreId;
            }
            $row = Database::fetchOne($sql, $params);
            if (((int) ($row['c'] ?? 0)) === 0) {
                return $slug;
            }
            $slug = $baseSlug . '-' . (++$i);
        }
    }
}
