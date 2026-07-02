<?php

namespace App\Http\Controllers\Api\V1;

use App\Core\AuditLogger;
use App\Core\Controller;
use App\Core\Database;
use App\Core\QueryBuilder;
use App\Core\Request;
use App\Core\Response;
use App\Core\Str;
use App\Core\Uploader;

class FontController extends Controller
{
    public function index(Request $request)
    {
        Response::success(self::listWithUrls());
    }

    public function store(Request $request)
    {
        $user = $this->requireUser();
        $label = trim((string) $request->input('label', ''));
        if ($label === '') {
            Response::error('نام فونت الزامی است.', 422, ['label' => ['نام فونت را وارد کنید.']]);
        }
        if (!$request->hasFile('file')) {
            Response::error('فایل فونت ارسال نشده است.', 422, ['file' => ['فایل فونت (woff2/woff/ttf/otf) را انتخاب کنید.']]);
        }

        $result = Uploader::handle($request->file('file'), 'font', $user['id']);
        if (!$result['ok']) {
            Response::error($result['error'], 422, ['file' => [$result['error']]]);
        }

        $ext = strtolower(pathinfo($result['media']['path'], PATHINFO_EXTENSION));
        // نام خانواده‌ی CSS یکتا و امن از روی برچسب ساخته می‌شود
        $baseFamily = Str::slugify($label, 'font');
        $cssFamily = Str::ensureUniqueSlug(Database::table('custom_fonts'), $baseFamily, 'css_family');

        $id = QueryBuilder::insert(Database::table('custom_fonts'), [
            'label' => $label,
            'css_family' => $cssFamily,
            'media_file_id' => $result['media']['id'],
            'format' => $ext,
            'created_by' => $user['id'],
        ]);

        AuditLogger::log('font.upload', 'custom_font', $id, null, ['label' => $label, 'css_family' => $cssFamily]);
        Response::success(self::presentOne($id), 'فونت با موفقیت بارگذاری شد.', 201);
    }

    public function destroy(Request $request)
    {
        $id = $request->param('id');
        $font = QueryBuilder::find(Database::table('custom_fonts'), $id);
        if (!$font) {
            Response::error('فونت یافت نشد.', 404);
        }
        Database::query("DELETE FROM `" . Database::table('custom_fonts') . "` WHERE id = :id", ['id' => $id]);
        AuditLogger::log('font.delete', 'custom_font', $id, $font, null);
        Response::success(null, 'فونت حذف شد.');
    }

    public static function listWithUrls()
    {
        $rows = Database::fetchAll("SELECT * FROM `" . Database::table('custom_fonts') . "` ORDER BY created_at DESC");
        $mediaTable = Database::table('media_files');
        foreach ($rows as &$row) {
            $row['url'] = null;
            if (!empty($row['media_file_id'])) {
                $media = Database::fetchOne("SELECT disk_path FROM `$mediaTable` WHERE id = :id", ['id' => $row['media_file_id']]);
                if ($media) {
                    $row['url'] = Uploader::toUrl($media['disk_path']);
                }
            }
        }
        return $rows;
    }

    private static function presentOne($id)
    {
        foreach (self::listWithUrls() as $row) {
            if ((int) $row['id'] === (int) $id) {
                return $row;
            }
        }
        return null;
    }
}
