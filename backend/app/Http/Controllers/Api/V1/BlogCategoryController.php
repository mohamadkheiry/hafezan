<?php

namespace App\Http\Controllers\Api\V1;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Core\QueryBuilder;
use App\Core\Database;
use App\Core\AuditLogger;
use App\Core\Str;
use App\Core\Validator;

class BlogCategoryController extends Controller
{
    public function index(Request $request)
    {
        $qb = QueryBuilder::make(Database::table('blog_categories'));
        if ($request->query('with_trashed')) {
            $qb->withTrashed();
        }
        if ($request->query('status')) {
            $qb->where('status', $request->query('status'));
        }
        $result = $qb->orderBy('sort_order', 'ASC')->paginate($request->query('page', 1), $request->query('per_page', 50));
        $result['items'] = array_map(function ($cat) {
            return $this->withTranslations($cat);
        }, $result['items']);
        Response::success($result['items'], null, 200, $result['meta']);
    }

    public function show(Request $request)
    {
        $id = $request->param('id');
        $category = QueryBuilder::make(Database::table('blog_categories'))->withTrashed()->where('id', $id)->first();
        if (!$category) {
            Response::error('دسته‌بندی یافت نشد.', 404);
        }
        Response::success($this->withTranslations($category));
    }

    public function store(Request $request)
    {
        $data = $this->validate($request, [
            'slug' => 'nullable|string|max:255|unique:blog_categories,slug',
            'sort_order' => 'nullable|integer',
            'status' => 'nullable|in:active,inactive',
            'translations' => 'required',
        ]);

        $translations = $request->input('translations', []);
        $this->validateTranslations($translations);

        $baseSlug = !empty($data['slug']) ? Str::slugify($data['slug'], 'blog-category') : Str::slugify($translations['fa']['name'], 'blog-category');
        $slug = Str::ensureUniqueSlug(Database::table('blog_categories'), $baseSlug);

        $id = QueryBuilder::insert(Database::table('blog_categories'), [
            'slug' => $slug,
            'sort_order' => (int) ($data['sort_order'] ?? 0),
            'status' => $data['status'] ?? 'active',
        ]);

        $this->saveTranslations($id, $translations);

        AuditLogger::log('blog_category.create', 'blog_category', $id, null, ['slug' => $slug, 'translations' => $translations]);
        Response::success($this->withTranslations(QueryBuilder::find(Database::table('blog_categories'), $id)), 'دسته‌بندی ایجاد شد.', 201);
    }

    public function update(Request $request)
    {
        $id = $request->param('id');
        $category = QueryBuilder::find(Database::table('blog_categories'), $id);
        if (!$category) {
            Response::error('دسته‌بندی یافت نشد.', 404);
        }

        $data = $this->validate($request, [
            'slug' => 'nullable|string|max:255|unique:blog_categories,slug,' . $id,
            'sort_order' => 'nullable|integer',
            'status' => 'nullable|in:active,inactive',
        ]);

        $update = [];
        if (!empty($data['slug']) && $data['slug'] !== $category['slug']) {
            $update['slug'] = Str::ensureUniqueSlug(Database::table('blog_categories'), Str::slugify($data['slug'], 'blog-category'), 'slug', $id);
        }
        if (isset($data['sort_order'])) {
            $update['sort_order'] = (int) $data['sort_order'];
        }
        if (!empty($data['status'])) {
            $update['status'] = $data['status'];
        }
        $update['updated_at'] = date('Y-m-d H:i:s');

        if (!empty($update)) {
            QueryBuilder::update(Database::table('blog_categories'), $id, $update);
        }

        $translations = $request->input('translations');
        if (is_array($translations)) {
            $this->saveTranslations($id, $translations);
        }

        AuditLogger::log('blog_category.update', 'blog_category', $id, $category, array_merge($update, ['translations' => $translations]));
        Response::success($this->withTranslations(QueryBuilder::find(Database::table('blog_categories'), $id)), 'دسته‌بندی به‌روزرسانی شد.');
    }

    public function destroy(Request $request)
    {
        $id = $request->param('id');
        $category = QueryBuilder::find(Database::table('blog_categories'), $id);
        if (!$category) {
            Response::error('دسته‌بندی یافت نشد.', 404);
        }
        QueryBuilder::softDelete(Database::table('blog_categories'), $id);
        AuditLogger::log('blog_category.delete', 'blog_category', $id, $category, null);
        Response::success(null, 'دسته‌بندی حذف شد.');
    }

    public function restore(Request $request)
    {
        $id = $request->param('id');
        $category = QueryBuilder::make(Database::table('blog_categories'))->withTrashed()->where('id', $id)->first();
        if (!$category) {
            Response::error('دسته‌بندی یافت نشد.', 404);
        }
        QueryBuilder::restore(Database::table('blog_categories'), $id);
        AuditLogger::log('blog_category.restore', 'blog_category', $id, null, null);
        Response::success(null, 'دسته‌بندی بازیابی شد.');
    }

    private function validateTranslations($translations)
    {
        if (!is_array($translations) || empty($translations['fa']) || empty($translations['fa']['name'])) {
            Response::error('اطلاعات ارسالی نامعتبر است.', 422, ['translations' => ['ترجمه فارسی (نام) الزامی است.']]);
        }
    }

    private function saveTranslations($categoryId, array $translations)
    {
        $table = Database::table('blog_category_translations');
        foreach ($translations as $locale => $tr) {
            if (!is_array($tr) || empty($tr['name'])) {
                continue;
            }
            Database::query(
                "INSERT INTO `$table` (category_id, locale, name, description, meta_title, meta_description)
                 VALUES (:cid, :locale, :name, :description, :meta_title, :meta_description)
                 ON DUPLICATE KEY UPDATE name = :name2, description = :description2, meta_title = :meta_title2, meta_description = :meta_description2",
                [
                    'cid' => $categoryId,
                    'locale' => $locale,
                    'name' => $tr['name'],
                    'description' => $tr['description'] ?? null,
                    'meta_title' => $tr['meta_title'] ?? null,
                    'meta_description' => $tr['meta_description'] ?? null,
                    'name2' => $tr['name'],
                    'description2' => $tr['description'] ?? null,
                    'meta_title2' => $tr['meta_title'] ?? null,
                    'meta_description2' => $tr['meta_description'] ?? null,
                ]
            );
        }
    }

    private function withTranslations(array $category)
    {
        $table = Database::table('blog_category_translations');
        $rows = Database::fetchAll("SELECT * FROM `$table` WHERE category_id = :id", ['id' => $category['id']]);
        $translations = [];
        foreach ($rows as $row) {
            $translations[$row['locale']] = [
                'name' => $row['name'],
                'description' => $row['description'],
                'meta_title' => $row['meta_title'],
                'meta_description' => $row['meta_description'],
            ];
        }
        $category['translations'] = $translations;
        return $category;
    }
}
