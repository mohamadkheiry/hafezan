<?php

namespace App\Http\Controllers\Api\V1;

use App\Core\AuditLogger;
use App\Core\Controller;
use App\Core\Database;
use App\Core\QueryBuilder;
use App\Core\Request;
use App\Core\Response;

class HomepageSectionController extends Controller
{
    private $table = 'homepage_sections';
    private $trTable = 'homepage_section_translations';

    private function attachTranslations(array $rows)
    {
        if (empty($rows)) {
            return $rows;
        }
        $ids = array_column($rows, 'id');
        $trTable = Database::table($this->trTable);
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmt = Database::pdo()->prepare(
            "SELECT * FROM `$trTable` WHERE section_id IN ($placeholders)"
        );
        $stmt->execute($ids);
        $allTranslations = $stmt->fetchAll();

        $byEntity = [];
        foreach ($allTranslations as $tr) {
            $byEntity[$tr['section_id']][$tr['locale']] = $tr;
        }
        foreach ($rows as &$row) {
            $row['translations'] = $byEntity[$row['id']] ?? [];
            $row['settings_json'] = $row['settings_json'] !== null ? json_decode($row['settings_json'], true) : null;
        }
        return $rows;
    }

    private function loadOne($id)
    {
        $row = QueryBuilder::find(Database::table($this->table), $id);
        if (!$row) {
            return null;
        }
        $rows = $this->attachTranslations([$row]);
        return $rows[0];
    }

    public function index(Request $request)
    {
        $qb = QueryBuilder::make(Database::table($this->table), null);
        $qb->orderBy('sort_order', 'asc');
        $rows = $qb->get();
        $rows = $this->attachTranslations($rows);
        Response::success($rows);
    }

    private function upsertTranslations($sectionId, array $translations)
    {
        $trTable = Database::table($this->trTable);
        foreach (['fa', 'en', 'ar'] as $locale) {
            if (empty($translations[$locale])) {
                continue;
            }
            $tr = $translations[$locale];
            $existing = Database::fetchOne(
                "SELECT id FROM `$trTable` WHERE section_id = :sid AND locale = :locale LIMIT 1",
                ['sid' => $sectionId, 'locale' => $locale]
            );
            $fields = [
                'title' => $tr['title'] ?? null,
                'subtitle' => $tr['subtitle'] ?? null,
                'body' => $tr['body'] ?? null,
                'button_text' => $tr['button_text'] ?? null,
                'button_link' => $tr['button_link'] ?? null,
            ];
            if ($existing) {
                QueryBuilder::update($trTable, $existing['id'], $fields);
            } else {
                $fields['section_id'] = $sectionId;
                $fields['locale'] = $locale;
                QueryBuilder::insert($trTable, $fields);
            }
        }
    }

    public function update(Request $request)
    {
        $id = $request->param('id');
        $existing = QueryBuilder::find(Database::table($this->table), $id);
        if (!$existing) {
            Response::error('بخش صفحه اصلی یافت نشد.', 404);
        }
        $data = $request->all();

        $update = [];
        if (isset($data['is_enabled'])) {
            $update['is_enabled'] = ((int) $data['is_enabled']) ? 1 : 0;
        }
        if (isset($data['sort_order'])) {
            $update['sort_order'] = (int) $data['sort_order'];
        }
        if (array_key_exists('settings_json', $data)) {
            $settings = $data['settings_json'];
            $update['settings_json'] = is_array($settings) ? json_encode($settings, JSON_UNESCAPED_UNICODE) : ($settings === null ? null : (string) $settings);
        }
        $update['updated_at'] = date('Y-m-d H:i:s');

        if (!empty($update)) {
            QueryBuilder::update(Database::table($this->table), $id, $update);
        }
        if (!empty($data['translations']) && is_array($data['translations'])) {
            $this->upsertTranslations($id, $data['translations']);
        }

        AuditLogger::log('homepage_section.update', 'homepage_section', $id, $existing, $update);
        Response::success($this->loadOne($id), 'بخش صفحه اصلی به‌روزرسانی شد.');
    }

    public function reorder(Request $request)
    {
        $order = $request->input('order');
        if (!is_array($order) || empty($order)) {
            Response::error('اطلاعات ارسالی نامعتبر است.', 422, ['order' => ['لیست ترتیب الزامی است.']]);
        }
        $table = Database::table($this->table);
        foreach ($order as $index => $sectionId) {
            Database::query("UPDATE `$table` SET sort_order = :so WHERE id = :id", ['so' => $index, 'id' => $sectionId]);
        }
        AuditLogger::log('homepage_section.reorder', 'homepage_section', null, null, ['order' => $order]);
        Response::success(null, 'ترتیب بخش‌های صفحه اصلی به‌روزرسانی شد.');
    }
}
