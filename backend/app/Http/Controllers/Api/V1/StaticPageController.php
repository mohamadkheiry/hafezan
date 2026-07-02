<?php

namespace App\Http\Controllers\Api\V1;

use App\Core\AuditLogger;
use App\Core\Controller;
use App\Core\Database;
use App\Core\QueryBuilder;
use App\Core\Request;
use App\Core\Response;

class StaticPageController extends Controller
{
    private $table = 'static_pages';
    private $trTable = 'static_page_translations';
    private $allowedSlugs = ['about', 'contact'];

    private function attachTranslations(array $page)
    {
        $trTable = Database::table($this->trTable);
        $translations = Database::fetchAll("SELECT * FROM `$trTable` WHERE page_id = :pid", ['pid' => $page['id']]);
        $byLocale = [];
        foreach ($translations as $tr) {
            $byLocale[$tr['locale']] = $tr;
        }
        $page['translations'] = $byLocale;
        return $page;
    }

    public function show(Request $request)
    {
        $slug = $request->param('slug');
        if (!in_array($slug, $this->allowedSlugs, true)) {
            Response::error('صفحه یافت نشد.', 404);
        }
        $page = QueryBuilder::make(Database::table($this->table), null)->where('slug', $slug)->first();
        if (!$page) {
            Response::success([
                'id' => null,
                'slug' => $slug,
                'translations' => [],
            ]);
            return;
        }
        Response::success($this->attachTranslations($page));
    }

    private function validateTranslations($translations)
    {
        if (!is_array($translations) || empty($translations['fa']) || !is_array($translations['fa'])) {
            Response::error('اطلاعات ارسالی نامعتبر است.', 422, ['translations' => ['ترجمه فارسی الزامی است.']]);
        }
    }

    private function upsertTranslations($pageId, array $translations)
    {
        $trTable = Database::table($this->trTable);
        foreach (['fa', 'en', 'ar'] as $locale) {
            if (empty($translations[$locale])) {
                continue;
            }
            $tr = $translations[$locale];
            $existing = Database::fetchOne(
                "SELECT id FROM `$trTable` WHERE page_id = :pid AND locale = :locale LIMIT 1",
                ['pid' => $pageId, 'locale' => $locale]
            );
            $fields = [
                'title' => $tr['title'] ?? null,
                'content' => $tr['content'] ?? null,
                'meta_title' => $tr['meta_title'] ?? null,
                'meta_description' => $tr['meta_description'] ?? null,
            ];
            if ($existing) {
                QueryBuilder::update($trTable, $existing['id'], $fields);
            } else {
                $fields['page_id'] = $pageId;
                $fields['locale'] = $locale;
                QueryBuilder::insert($trTable, $fields);
            }
        }
    }

    public function update(Request $request)
    {
        $slug = $request->param('slug');
        if (!in_array($slug, $this->allowedSlugs, true)) {
            Response::error('صفحه یافت نشد.', 404);
        }
        $data = $request->all();
        $this->validateTranslations($data['translations'] ?? null);

        $page = QueryBuilder::make(Database::table($this->table), null)->where('slug', $slug)->first();
        $isNew = false;
        if (!$page) {
            $isNew = true;
            $pageId = QueryBuilder::insert(Database::table($this->table), ['slug' => $slug]);
        } else {
            $pageId = $page['id'];
            QueryBuilder::update(Database::table($this->table), $pageId, ['updated_at' => date('Y-m-d H:i:s')]);
        }

        $this->upsertTranslations($pageId, $data['translations']);

        $updatedPage = QueryBuilder::find(Database::table($this->table), $pageId);
        AuditLogger::log($isNew ? 'static_page.create' : 'static_page.update', 'static_page', $pageId, $page, $data);
        Response::success($this->attachTranslations($updatedPage), 'صفحه به‌روزرسانی شد.');
    }
}
