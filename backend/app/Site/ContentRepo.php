<?php

namespace App\Site;

use App\Core\Database;

/**
 * توابع کمکی مشترک برای خواندن محتوای چندزبانه با fallback به fa،
 * و تبدیل media_file_id/cover_media_id به URL قابل نمایش.
 * فقط SELECT - این کلاس هیچ داده‌ای را تغییر نمی‌دهد.
 */
class ContentRepo
{
    /**
     * ردیف ترجمه را برای locale درخواستی برمی‌گرداند، در صورت نبود به fa سقوط می‌کند.
     * @return array|null
     */
    public static function translation($table, $fkColumn, $parentId, $locale)
    {
        $t = Database::table($table);
        $row = Database::fetchOne(
            "SELECT * FROM `$t` WHERE `$fkColumn` = :id AND `locale` = :loc LIMIT 1",
            ['id' => $parentId, 'loc' => $locale]
        );
        if ($row) {
            return $row;
        }
        if ($locale !== 'fa') {
            $row = Database::fetchOne(
                "SELECT * FROM `$t` WHERE `$fkColumn` = :id AND `locale` = 'fa' LIMIT 1",
                ['id' => $parentId]
            );
            if ($row) {
                return $row;
            }
        }
        // اگر حتی fa هم نبود، هر ترجمه موجودی را برگردان تا صفحه خالی نباشد
        return Database::fetchOne(
            "SELECT * FROM `$t` WHERE `$fkColumn` = :id LIMIT 1",
            ['id' => $parentId]
        );
    }

    /**
     * نگاشت گروهی ترجمه برای چند parentId با یک کوئری (برای لیست‌ها) - با fallback fa.
     * @return array<int,array> کلید = parentId
     */
    public static function translationsFor($table, $fkColumn, array $parentIds, $locale)
    {
        if (empty($parentIds)) {
            return [];
        }
        $t = Database::table($table);
        $placeholders = [];
        $params = [];
        foreach (array_values($parentIds) as $i => $id) {
            $key = 'id' . $i;
            $placeholders[] = ':' . $key;
            $params[$key] = $id;
        }
        $sql = "SELECT * FROM `$t` WHERE `$fkColumn` IN (" . implode(',', $placeholders) . ') AND `locale` IN (:loc, :fa)';
        $params['loc'] = $locale;
        $params['fa'] = 'fa';
        $rows = Database::fetchAll($sql, $params);

        $byIdLocale = [];
        foreach ($rows as $row) {
            $byIdLocale[$row[$fkColumn]][$row['locale']] = $row;
        }

        $result = [];
        foreach ($parentIds as $id) {
            if (isset($byIdLocale[$id][$locale])) {
                $result[$id] = $byIdLocale[$id][$locale];
            } elseif (isset($byIdLocale[$id]['fa'])) {
                $result[$id] = $byIdLocale[$id]['fa'];
            } elseif (isset($byIdLocale[$id]) && !empty($byIdLocale[$id])) {
                $result[$id] = array_values($byIdLocale[$id])[0];
            }
        }
        return $result;
    }

    /** @return array|null media_files ردیف */
    public static function media($mediaId)
    {
        if (!$mediaId) {
            return null;
        }
        return Database::fetchOne(
            'SELECT * FROM `' . Database::table('media_files') . '` WHERE id = :id LIMIT 1',
            ['id' => $mediaId]
        );
    }

    public static function mediaUrl($mediaId)
    {
        $media = self::media($mediaId);
        if (!$media || empty($media['disk_path'])) {
            return null;
        }
        return \App\Core\Uploader::toUrl($media['disk_path']);
    }

    /** @return array|null */
    public static function siteSetting($key)
    {
        $row = Database::fetchOne(
            'SELECT setting_value FROM `' . Database::table('site_settings') . '` WHERE setting_key = :k LIMIT 1',
            ['k' => $key]
        );
        return $row ? $row['setting_value'] : null;
    }

    /** @return array<string,string> */
    public static function siteSettings(array $keys)
    {
        if (empty($keys)) {
            return [];
        }
        $placeholders = [];
        $params = [];
        foreach (array_values($keys) as $i => $k) {
            $ph = 'k' . $i;
            $placeholders[] = ':' . $ph;
            $params[$ph] = $k;
        }
        $sql = 'SELECT setting_key, setting_value FROM `' . Database::table('site_settings')
            . '` WHERE setting_key IN (' . implode(',', $placeholders) . ')';
        $rows = Database::fetchAll($sql, $params);
        $out = [];
        foreach ($rows as $row) {
            $out[$row['setting_key']] = $row['setting_value'];
        }
        return $out;
    }

    /** @return array|null seo_settings ردیف برای scope مشخص */
    public static function seoSettings($scope)
    {
        return Database::fetchOne(
            'SELECT * FROM `' . Database::table('seo_settings') . '` WHERE scope = :s LIMIT 1',
            ['s' => $scope]
        );
    }

    public static function staticPageBySlug($slug)
    {
        return Database::fetchOne(
            'SELECT * FROM `' . Database::table('static_pages') . '` WHERE slug = :s LIMIT 1',
            ['s' => $slug]
        );
    }
}
