<?php

namespace App\Core;

/**
 * الحاق دسته‌ای URL رسانه (مثلا cover_url از روی cover_media_id) به فهرستی از ردیف‌ها،
 * با یک کوئری واحد batch - برای جلوگیری از تکرار این منطق در هر کنترلر (خبر/اطلاعیه/رویداد/بلاگ).
 */
class MediaUrlHelper
{
    /**
     * @param array $rows ردیف‌هایی که هرکدام ممکن است ستون $idColumn را داشته باشند
     * @param string $idColumn نام ستون شناسه رسانه (مثلا cover_media_id)
     * @param string $urlColumn نام کلیدی که URL نتیجه در آن قرار می‌گیرد (مثلا cover_url)
     * @return array همان $rows با کلید $urlColumn افزوده‌شده (null اگر رسانه‌ای نبود)
     */
    public static function attach(array $rows, $idColumn, $urlColumn)
    {
        $ids = array_values(array_unique(array_filter(array_column($rows, $idColumn))));
        $map = [];
        if (!empty($ids)) {
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $stmt = Database::pdo()->prepare(
                "SELECT id, disk_path FROM `" . Database::table('media_files') . "` WHERE id IN ($placeholders)"
            );
            $stmt->execute($ids);
            foreach ($stmt->fetchAll() as $row) {
                $map[(int) $row['id']] = Uploader::toUrl($row['disk_path']);
            }
        }
        foreach ($rows as &$row) {
            $row[$urlColumn] = !empty($row[$idColumn]) ? ($map[(int) $row[$idColumn]] ?? null) : null;
        }
        return $rows;
    }
}
