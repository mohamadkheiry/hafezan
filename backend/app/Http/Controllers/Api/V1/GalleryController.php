<?php

namespace App\Http\Controllers\Api\V1;

use App\Core\AuditLogger;
use App\Core\Controller;
use App\Core\Database;
use App\Core\QueryBuilder;
use App\Core\Request;
use App\Core\Response;
use App\Core\Uploader;

class GalleryController extends Controller
{
    private $table = 'gallery_items';

    public function index(Request $request)
    {
        $qb = QueryBuilder::make(Database::table($this->table));

        if ($status = $request->query('status')) {
            $qb->where('status', $status);
        }
        if ($mediaType = $request->query('media_type')) {
            $qb->where('media_type', $mediaType);
        }
        if ($search = $request->query('search')) {
            $qb->whereLike('title', $search);
        }
        if ($request->query('trashed') === '1') {
            $qb->withTrashed()->whereRaw('deleted_at IS NOT NULL');
        }

        $qb->orderBy('sort_order', 'asc');

        if ($request->query('all') === '1') {
            Response::success($qb->get());
            return;
        }

        $result = $qb->paginate($request->query('page', 1), $request->query('per_page', 24));
        Response::success(self::attachMediaUrls($result['items']), null, 200, $result['meta']);
    }

    /** الحاق media_url / cover_image_url (تفکیک‌شده از media_files) به هر آیتم گالری */
    private static function attachMediaUrls(array $items)
    {
        $ids = [];
        foreach ($items as $item) {
            if (!empty($item['media_file_id'])) {
                $ids[] = (int) $item['media_file_id'];
            }
            if (!empty($item['cover_image_media_id'])) {
                $ids[] = (int) $item['cover_image_media_id'];
            }
        }
        $ids = array_unique($ids);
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
        foreach ($items as &$item) {
            $item['media_url'] = !empty($item['media_file_id']) ? ($map[(int) $item['media_file_id']] ?? null) : null;
            $item['cover_image_url'] = !empty($item['cover_image_media_id']) ? ($map[(int) $item['cover_image_media_id']] ?? null) : null;
        }
        return $items;
    }

    public function store(Request $request)
    {
        $data = $request->all();
        $mediaType = $data['media_type'] ?? null;
        if (!in_array($mediaType, ['image', 'video_upload', 'external_video'], true)) {
            Response::error('اطلاعات ارسالی نامعتبر است.', 422, ['media_type' => ['نوع رسانه نامعتبر است.']]);
        }
        if (empty($data['title']) || !is_string($data['title'])) {
            Response::error('اطلاعات ارسالی نامعتبر است.', 422, ['title' => ['عنوان الزامی است.']]);
        }

        $status = $data['status'] ?? 'published';
        if (!in_array($status, ['published', 'draft'], true)) {
            Response::error('اطلاعات ارسالی نامعتبر است.', 422, ['status' => ['وضعیت نامعتبر است.']]);
        }

        $user = $this->currentUser();
        $userId = $user ? $user['id'] : null;

        $mediaFileId = null;
        $externalUrl = null;

        if ($mediaType === 'external_video') {
            $externalUrl = trim((string) ($data['external_url'] ?? ''));
            if ($externalUrl === '' || !preg_match('#^https?://[^\s]+$#i', $externalUrl)) {
                Response::error('اطلاعات ارسالی نامعتبر است.', 422, ['external_url' => ['آدرس ویدیو معتبر نیست.']]);
            }
        } else {
            if (!$request->hasFile('media')) {
                Response::error('اطلاعات ارسالی نامعتبر است.', 422, ['media' => ['فایل رسانه الزامی است.']]);
            }
            $category = $mediaType === 'image' ? 'gallery_image' : 'gallery_video';
            $uploadResult = Uploader::handle($request->file('media'), $category, $userId);
            if (!$uploadResult['ok']) {
                Response::error($uploadResult['error'], 422, ['media' => [$uploadResult['error']]]);
            }
            $mediaFileId = $uploadResult['media']['id'];
        }

        $maxOrderRow = Database::fetchOne(
            "SELECT MAX(sort_order) AS m FROM `" . Database::table($this->table) . "`"
        );
        $nextOrder = isset($maxOrderRow['m']) && $maxOrderRow['m'] !== null ? ((int) $maxOrderRow['m'] + 1) : 0;

        $insert = [
            'title' => $data['title'],
            'media_type' => $mediaType,
            'media_file_id' => $mediaFileId,
            'external_url' => $externalUrl,
            'cover_image_media_id' => $data['cover_image_media_id'] ?? null,
            'description' => $data['description'] ?? null,
            'status' => $status,
            'sort_order' => isset($data['sort_order']) ? (int) $data['sort_order'] : $nextOrder,
            'created_by' => $userId,
        ];
        $id = QueryBuilder::insert(Database::table($this->table), $insert);
        AuditLogger::log('gallery.create', 'gallery_item', $id, null, $insert);
        Response::success(self::attachMediaUrls([QueryBuilder::find(Database::table($this->table), $id)])[0], 'مورد گالری ایجاد شد.', 201);
    }

    public function update(Request $request)
    {
        $id = $request->param('id');
        $existing = QueryBuilder::find(Database::table($this->table), $id);
        if (!$existing) {
            Response::error('مورد گالری یافت نشد.', 404);
        }
        $data = $request->all();

        $update = [];
        if (isset($data['title'])) {
            if (!is_string($data['title']) || trim($data['title']) === '') {
                Response::error('اطلاعات ارسالی نامعتبر است.', 422, ['title' => ['عنوان الزامی است.']]);
            }
            $update['title'] = $data['title'];
        }
        if (isset($data['status'])) {
            if (!in_array($data['status'], ['published', 'draft'], true)) {
                Response::error('اطلاعات ارسالی نامعتبر است.', 422, ['status' => ['وضعیت نامعتبر است.']]);
            }
            $update['status'] = $data['status'];
        }
        if (array_key_exists('description', $data)) {
            $update['description'] = $data['description'];
        }
        if (array_key_exists('cover_image_media_id', $data)) {
            $update['cover_image_media_id'] = $data['cover_image_media_id'];
        }
        if (isset($data['sort_order'])) {
            $update['sort_order'] = (int) $data['sort_order'];
        }

        $mediaType = $existing['media_type'];
        if (isset($data['media_type']) && in_array($data['media_type'], ['image', 'video_upload', 'external_video'], true)) {
            $mediaType = $data['media_type'];
            $update['media_type'] = $mediaType;
        }

        $user = $this->currentUser();
        $userId = $user ? $user['id'] : null;

        if ($mediaType === 'external_video' && isset($data['external_url'])) {
            $externalUrl = trim((string) $data['external_url']);
            if ($externalUrl === '' || !preg_match('#^https?://[^\s]+$#i', $externalUrl)) {
                Response::error('اطلاعات ارسالی نامعتبر است.', 422, ['external_url' => ['آدرس ویدیو معتبر نیست.']]);
            }
            $update['external_url'] = $externalUrl;
            $update['media_file_id'] = null;
        } elseif ($request->hasFile('media')) {
            $category = $mediaType === 'image' ? 'gallery_image' : 'gallery_video';
            $uploadResult = Uploader::handle($request->file('media'), $category, $userId);
            if (!$uploadResult['ok']) {
                Response::error($uploadResult['error'], 422, ['media' => [$uploadResult['error']]]);
            }
            $update['media_file_id'] = $uploadResult['media']['id'];
            $update['external_url'] = null;
        }

        $update['updated_at'] = date('Y-m-d H:i:s');
        QueryBuilder::update(Database::table($this->table), $id, $update);
        AuditLogger::log('gallery.update', 'gallery_item', $id, $existing, $update);
        Response::success(self::attachMediaUrls([QueryBuilder::find(Database::table($this->table), $id)])[0], 'مورد گالری به‌روزرسانی شد.');
    }

    public function destroy(Request $request)
    {
        $id = $request->param('id');
        $existing = QueryBuilder::find(Database::table($this->table), $id);
        if (!$existing) {
            Response::error('مورد گالری یافت نشد.', 404);
        }
        QueryBuilder::softDelete(Database::table($this->table), $id);
        AuditLogger::log('gallery.delete', 'gallery_item', $id, $existing, null);
        Response::success(null, 'مورد گالری حذف شد.');
    }

    public function restore(Request $request)
    {
        $id = $request->param('id');
        $existing = QueryBuilder::make(Database::table($this->table))->withTrashed()->where('id', $id)->first();
        if (!$existing) {
            Response::error('مورد گالری یافت نشد.', 404);
        }
        QueryBuilder::restore(Database::table($this->table), $id);
        AuditLogger::log('gallery.restore', 'gallery_item', $id, $existing, null);
        Response::success(self::attachMediaUrls([QueryBuilder::find(Database::table($this->table), $id)])[0], 'مورد گالری بازیابی شد.');
    }

    public function reorder(Request $request)
    {
        $order = $request->input('order');
        if (!is_array($order) || empty($order)) {
            Response::error('اطلاعات ارسالی نامعتبر است.', 422, ['order' => ['لیست ترتیب الزامی است.']]);
        }
        $table = Database::table($this->table);
        foreach ($order as $index => $itemId) {
            Database::query("UPDATE `$table` SET sort_order = :so WHERE id = :id", ['so' => $index, 'id' => $itemId]);
        }
        AuditLogger::log('gallery.reorder', 'gallery_item', null, null, ['order' => $order]);
        Response::success(null, 'ترتیب گالری به‌روزرسانی شد.');
    }
}
