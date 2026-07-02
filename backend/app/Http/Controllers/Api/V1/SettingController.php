<?php

namespace App\Http\Controllers\Api\V1;

use App\Core\AuditLogger;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Uploader;

class SettingController extends Controller
{
    // کلیدهای شناخته‌شده (فقط مرجع - سایر کلیدها هم پذیرفته می‌شوند):
    // org_logo_media_id, org_favicon_media_id, org_phone, org_email, org_address,
    // social_instagram, social_telegram, footer_text, contact_map_embed
    private $table = 'site_settings';

    public function index(Request $request)
    {
        $table = Database::table($this->table);
        $rows = Database::fetchAll("SELECT setting_key, setting_value FROM `$table`");
        $flat = [];
        foreach ($rows as $row) {
            $flat[$row['setting_key']] = $row['setting_value'];
        }
        $flat = self::attachMediaUrls($flat);
        Response::success(empty($flat) ? new \stdClass() : $flat);
    }

    /** الحاق org_logo_url / org_favicon_url (تفکیک‌شده از media_files) به تنظیمات خام */
    private static function attachMediaUrls(array $flat)
    {
        foreach (['org_logo_media_id' => 'org_logo_url', 'org_favicon_media_id' => 'org_favicon_url'] as $idKey => $urlKey) {
            if (!empty($flat[$idKey])) {
                $media = Database::fetchOne(
                    "SELECT disk_path FROM `" . Database::table('media_files') . "` WHERE id = :id",
                    ['id' => (int) $flat[$idKey]]
                );
                $flat[$urlKey] = $media ? Uploader::toUrl($media['disk_path']) : null;
            }
        }
        return $flat;
    }

    public function update(Request $request)
    {
        $data = $request->all();
        if (empty($data) || !is_array($data)) {
            Response::error('اطلاعات ارسالی نامعتبر است.', 422, ['_' => ['حداقل یک تنظیم باید ارسال شود.']]);
        }

        $table = Database::table($this->table);
        $before = [];
        $rowsBefore = Database::fetchAll("SELECT setting_key, setting_value FROM `$table`");
        foreach ($rowsBefore as $row) {
            $before[$row['setting_key']] = $row['setting_value'];
        }

        $applied = [];
        foreach ($data as $key => $value) {
            if (!is_string($key) || $key === '') {
                continue;
            }
            $stringValue = is_array($value) ? json_encode($value, JSON_UNESCAPED_UNICODE) : (string) $value;
            $existing = Database::fetchOne("SELECT id FROM `$table` WHERE setting_key = :k LIMIT 1", ['k' => $key]);
            if ($existing) {
                Database::query(
                    "UPDATE `$table` SET setting_value = :v, updated_at = NOW() WHERE setting_key = :k",
                    ['v' => $stringValue, 'k' => $key]
                );
            } else {
                Database::query(
                    "INSERT INTO `$table` (setting_key, setting_value, updated_at) VALUES (:k, :v, NOW())",
                    ['k' => $key, 'v' => $stringValue]
                );
            }
            $applied[$key] = $stringValue;
        }

        AuditLogger::log('settings.update', 'site_setting', null, $before, $applied);

        $rowsAfter = Database::fetchAll("SELECT setting_key, setting_value FROM `$table`");
        $flat = [];
        foreach ($rowsAfter as $row) {
            $flat[$row['setting_key']] = $row['setting_value'];
        }
        $flat = self::attachMediaUrls($flat);
        Response::success($flat, 'تنظیمات به‌روزرسانی شد.');
    }
}
