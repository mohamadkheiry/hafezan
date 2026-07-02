<?php

namespace App\Http\Controllers\Api\V1;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Core\QueryBuilder;
use App\Core\Database;
use App\Core\AuditLogger;
use App\Core\Str;

class BlogTagController extends Controller
{
    public function index(Request $request)
    {
        $qb = QueryBuilder::make(Database::table('blog_tags'), null);
        if ($request->query('search')) {
            $qb->whereLike('slug', $request->query('search'));
        }
        $result = $qb->orderBy('id', 'desc')->paginate($request->query('page', 1), $request->query('per_page', 50));
        $result['items'] = array_map(function ($tag) {
            return $this->withTranslations($tag);
        }, $result['items']);
        Response::success($result['items'], null, 200, $result['meta']);
    }

    public function store(Request $request)
    {
        $data = $this->validate($request, [
            'slug' => 'nullable|string|max:150|unique:blog_tags,slug',
            'translations' => 'required',
        ]);

        $translations = $request->input('translations', []);
        if (!is_array($translations) || empty($translations['fa']) || empty($translations['fa']['name'])) {
            Response::error('اطلاعات ارسالی نامعتبر است.', 422, ['translations' => ['ترجمه فارسی (نام) الزامی است.']]);
        }

        $baseSlug = !empty($data['slug']) ? Str::slugify($data['slug'], 'tag') : Str::slugify($translations['fa']['name'], 'tag');
        $slug = Str::ensureUniqueSlug(Database::table('blog_tags'), $baseSlug);

        $id = QueryBuilder::insert(Database::table('blog_tags'), ['slug' => $slug]);

        $table = Database::table('blog_tag_translations');
        foreach ($translations as $locale => $tr) {
            if (empty($tr['name'])) {
                continue;
            }
            Database::query(
                "INSERT INTO `$table` (tag_id, locale, name) VALUES (:tid, :locale, :name)",
                ['tid' => $id, 'locale' => $locale, 'name' => $tr['name']]
            );
        }

        AuditLogger::log('blog_tag.create', 'blog_tag', $id, null, ['slug' => $slug, 'translations' => $translations]);
        Response::success($this->withTranslations(QueryBuilder::find(Database::table('blog_tags'), $id)), 'برچسب ایجاد شد.', 201);
    }

    public function update(Request $request)
    {
        $id = $request->param('id');
        $tag = QueryBuilder::find(Database::table('blog_tags'), $id);
        if (!$tag) {
            Response::error('برچسب یافت نشد.', 404);
        }

        $data = $this->validate($request, [
            'slug' => 'nullable|string|max:150|unique:blog_tags,slug,' . $id,
        ]);

        if (!empty($data['slug']) && $data['slug'] !== $tag['slug']) {
            $newSlug = Str::ensureUniqueSlug(Database::table('blog_tags'), Str::slugify($data['slug'], 'tag'), 'slug', $id);
            QueryBuilder::update(Database::table('blog_tags'), $id, ['slug' => $newSlug]);
        }

        $translations = $request->input('translations');
        if (is_array($translations)) {
            $table = Database::table('blog_tag_translations');
            foreach ($translations as $locale => $tr) {
                if (empty($tr['name'])) {
                    continue;
                }
                Database::query(
                    "INSERT INTO `$table` (tag_id, locale, name) VALUES (:tid, :locale, :name)
                     ON DUPLICATE KEY UPDATE name = :name2",
                    ['tid' => $id, 'locale' => $locale, 'name' => $tr['name'], 'name2' => $tr['name']]
                );
            }
        }

        AuditLogger::log('blog_tag.update', 'blog_tag', $id, $tag, ['translations' => $translations]);
        Response::success($this->withTranslations(QueryBuilder::find(Database::table('blog_tags'), $id)), 'برچسب به‌روزرسانی شد.');
    }

    public function destroy(Request $request)
    {
        $id = $request->param('id');
        $tag = QueryBuilder::find(Database::table('blog_tags'), $id);
        if (!$tag) {
            Response::error('برچسب یافت نشد.', 404);
        }
        Database::query("DELETE FROM `" . Database::table('blog_tags') . "` WHERE id = :id", ['id' => $id]);
        AuditLogger::log('blog_tag.delete', 'blog_tag', $id, $tag, null);
        Response::success(null, 'برچسب حذف شد.');
    }

    private function withTranslations(array $tag)
    {
        $table = Database::table('blog_tag_translations');
        $rows = Database::fetchAll("SELECT * FROM `$table` WHERE tag_id = :id", ['id' => $tag['id']]);
        $translations = [];
        foreach ($rows as $row) {
            $translations[$row['locale']] = ['name' => $row['name']];
        }
        $tag['translations'] = $translations;
        return $tag;
    }
}
