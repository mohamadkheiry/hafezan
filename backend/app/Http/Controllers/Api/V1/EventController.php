<?php

namespace App\Http\Controllers\Api\V1;

use App\Core\AuditLogger;
use App\Core\Controller;
use App\Core\Database;
use App\Core\MediaUrlHelper;
use App\Core\QueryBuilder;
use App\Core\Request;
use App\Core\Response;
use App\Core\Str;

class EventController extends Controller
{
    private $table = 'events';
    private $trTable = 'event_translations';
    private $trKey = 'event_id';
    private $entityType = 'event';

    private function attachTranslations(array $rows)
    {
        if (empty($rows)) {
            return $rows;
        }
        $ids = array_column($rows, 'id');
        $trTable = Database::table($this->trTable);
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmt = Database::pdo()->prepare(
            "SELECT * FROM `$trTable` WHERE `{$this->trKey}` IN ($placeholders)"
        );
        $stmt->execute($ids);
        $allTranslations = $stmt->fetchAll();

        $byEntity = [];
        foreach ($allTranslations as $tr) {
            $byEntity[$tr[$this->trKey]][$tr['locale']] = $tr;
        }
        foreach ($rows as &$row) {
            $row['translations'] = $byEntity[$row['id']] ?? [];
        }
        return MediaUrlHelper::attach($rows, 'cover_media_id', 'cover_url');
    }

    private function loadOne($id, $withTrashed = false)
    {
        $qb = QueryBuilder::make(Database::table($this->table));
        if ($withTrashed) {
            $qb->withTrashed();
        }
        $qb->where('id', $id);
        $row = $qb->first();
        if (!$row) {
            return null;
        }
        $rows = $this->attachTranslations([$row]);
        return $rows[0];
    }

    public function index(Request $request)
    {
        $qb = QueryBuilder::make(Database::table($this->table));

        if ($status = $request->query('status')) {
            $qb->where('status', $status);
        }

        $search = $request->query('search');
        $language = $request->query('language');
        if ($search || $language) {
            $trTable = Database::table($this->trTable);
            $sub = "SELECT `{$this->trKey}` FROM `$trTable` WHERE 1=1";
            $params = [];
            if ($language) {
                $sub .= ' AND locale = :tr_locale';
                $params['tr_locale'] = $language;
            }
            if ($search) {
                $sub .= ' AND (title LIKE :tr_search OR short_description LIKE :tr_search2)';
                $params['tr_search'] = '%' . $search . '%';
                $params['tr_search2'] = '%' . $search . '%';
            }
            $qb->whereRaw("id IN ($sub)", $params);
        }

        if ($request->query('trashed') === '1') {
            $qb->withTrashed()->whereRaw('deleted_at IS NOT NULL');
        }

        $qb->orderBy('id', 'desc');
        $result = $qb->paginate($request->query('page', 1), $request->query('per_page', 20));
        $result['items'] = $this->attachTranslations($result['items']);
        Response::success($result['items'], null, 200, $result['meta']);
    }

    public function show(Request $request)
    {
        $row = $this->loadOne($request->param('id'));
        if (!$row) {
            Response::error('رویداد یافت نشد.', 404);
        }
        Response::success($row);
    }

    private function validateTranslations($translations)
    {
        if (!is_array($translations) || empty($translations['fa']) || !is_array($translations['fa'])) {
            Response::error('اطلاعات ارسالی نامعتبر است.', 422, ['translations' => ['ترجمه فارسی الزامی است.']]);
        }
        foreach (['fa', 'en', 'ar'] as $locale) {
            if (!empty($translations[$locale])) {
                if (empty($translations[$locale]['title']) || !is_string($translations[$locale]['title'])) {
                    Response::error('اطلاعات ارسالی نامعتبر است.', 422, ["translations.$locale.title" => ['عنوان الزامی است.']]);
                }
            }
        }
    }

    private function upsertTranslations($entityId, array $translations)
    {
        $trTable = Database::table($this->trTable);
        foreach (['fa', 'en', 'ar'] as $locale) {
            if (empty($translations[$locale])) {
                continue;
            }
            $tr = $translations[$locale];
            $existing = Database::fetchOne(
                "SELECT id FROM `$trTable` WHERE `{$this->trKey}` = :eid AND locale = :locale LIMIT 1",
                ['eid' => $entityId, 'locale' => $locale]
            );
            $fields = [
                'title' => $tr['title'],
                'short_description' => $tr['short_description'] ?? null,
                'content' => $tr['content'] ?? null,
                'meta_title' => $tr['meta_title'] ?? null,
                'meta_description' => $tr['meta_description'] ?? null,
            ];
            if ($existing) {
                QueryBuilder::update($trTable, $existing['id'], $fields);
            } else {
                $fields[$this->trKey] = $entityId;
                $fields['locale'] = $locale;
                QueryBuilder::insert($trTable, $fields);
            }
        }
    }

    public function store(Request $request)
    {
        $data = $request->all();
        $this->validateTranslations($data['translations'] ?? null);

        $status = $data['status'] ?? 'draft';
        if (!in_array($status, ['draft', 'published'], true)) {
            Response::error('اطلاعات ارسالی نامعتبر است.', 422, ['status' => ['وضعیت نامعتبر است.']]);
        }
        if (!empty($data['event_date']) && !strtotime($data['event_date'])) {
            Response::error('اطلاعات ارسالی نامعتبر است.', 422, ['event_date' => ['تاریخ رویداد معتبر نیست.']]);
        }

        $slug = trim((string) ($data['slug'] ?? ''));
        if ($slug === '') {
            $base = Str::slugify($data['translations']['fa']['title'], 'event');
            $slug = Str::ensureUniqueSlug(Database::table($this->table), $base);
        } else {
            $slug = Str::ensureUniqueSlug(Database::table($this->table), Str::slugify($slug, 'event'));
        }

        $user = $this->currentUser();
        $insert = [
            'slug' => $slug,
            'cover_media_id' => $data['cover_media_id'] ?? null,
            'event_date' => !empty($data['event_date']) ? date('Y-m-d H:i:s', strtotime($data['event_date'])) : null,
            'location' => $data['location'] ?? null,
            'status' => $status,
            'published_at' => $status === 'published' ? date('Y-m-d H:i:s') : null,
            'created_by' => $user ? $user['id'] : null,
        ];
        $id = QueryBuilder::insert(Database::table($this->table), $insert);
        $this->upsertTranslations($id, $data['translations']);

        AuditLogger::log($this->entityType . '.create', $this->entityType, $id, null, $insert);
        Response::success($this->loadOne($id), 'رویداد ایجاد شد.', 201);
    }

    public function update(Request $request)
    {
        $id = $request->param('id');
        $existing = QueryBuilder::find(Database::table($this->table), $id);
        if (!$existing) {
            Response::error('رویداد یافت نشد.', 404);
        }
        $data = $request->all();
        $this->validateTranslations($data['translations'] ?? null);

        $update = [];
        if (isset($data['status'])) {
            if (!in_array($data['status'], ['draft', 'published'], true)) {
                Response::error('اطلاعات ارسالی نامعتبر است.', 422, ['status' => ['وضعیت نامعتبر است.']]);
            }
            $update['status'] = $data['status'];
            if ($data['status'] === 'published' && !$existing['published_at']) {
                $update['published_at'] = date('Y-m-d H:i:s');
            }
        }
        if (isset($data['cover_media_id'])) {
            $update['cover_media_id'] = $data['cover_media_id'];
        }
        if (array_key_exists('event_date', $data)) {
            if (!empty($data['event_date']) && !strtotime($data['event_date'])) {
                Response::error('اطلاعات ارسالی نامعتبر است.', 422, ['event_date' => ['تاریخ رویداد معتبر نیست.']]);
            }
            $update['event_date'] = !empty($data['event_date']) ? date('Y-m-d H:i:s', strtotime($data['event_date'])) : null;
        }
        if (array_key_exists('location', $data)) {
            $update['location'] = $data['location'];
        }
        if (isset($data['slug']) && trim((string) $data['slug']) !== '' && $data['slug'] !== $existing['slug']) {
            $update['slug'] = Str::ensureUniqueSlug(Database::table($this->table), Str::slugify($data['slug'], 'event'), 'slug', $id);
        }
        $update['updated_at'] = date('Y-m-d H:i:s');

        QueryBuilder::update(Database::table($this->table), $id, $update);
        $this->upsertTranslations($id, $data['translations']);

        AuditLogger::log($this->entityType . '.update', $this->entityType, $id, $existing, $update);
        Response::success($this->loadOne($id), 'رویداد به‌روزرسانی شد.');
    }

    public function destroy(Request $request)
    {
        $id = $request->param('id');
        $existing = QueryBuilder::find(Database::table($this->table), $id);
        if (!$existing) {
            Response::error('رویداد یافت نشد.', 404);
        }
        QueryBuilder::softDelete(Database::table($this->table), $id);
        AuditLogger::log($this->entityType . '.delete', $this->entityType, $id, $existing, null);
        Response::success(null, 'رویداد حذف شد.');
    }

    public function restore(Request $request)
    {
        $id = $request->param('id');
        $existing = QueryBuilder::make(Database::table($this->table))->withTrashed()->where('id', $id)->first();
        if (!$existing) {
            Response::error('رویداد یافت نشد.', 404);
        }
        QueryBuilder::restore(Database::table($this->table), $id);
        AuditLogger::log($this->entityType . '.restore', $this->entityType, $id, $existing, null);
        Response::success($this->loadOne($id), 'رویداد بازیابی شد.');
    }
}
