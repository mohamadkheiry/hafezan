<?php

namespace App\Http\Controllers\Api\V1;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Core\QueryBuilder;
use App\Core\Database;
use App\Core\AuditLogger;
use App\Core\Str;

class BlogArticleController extends Controller
{
    public function index(Request $request)
    {
        $qb = QueryBuilder::make(Database::table('blog_articles'));

        if ($request->query('category_id')) {
            $qb->where('category_id', $request->query('category_id'));
        }
        if ($request->query('status')) {
            $qb->where('status', $request->query('status'));
        }
        if ($request->query('author_id')) {
            $qb->where('author_id', $request->query('author_id'));
        }
        if ($request->query('ai_generated_only')) {
            $qb->where('is_ai_generated', 1);
        }
        if ($request->query('date_from')) {
            $qb->whereRaw('created_at >= :date_from', ['date_from' => $request->query('date_from') . ' 00:00:00']);
        }
        if ($request->query('date_to')) {
            $qb->whereRaw('created_at <= :date_to', ['date_to' => $request->query('date_to') . ' 23:59:59']);
        }

        $articlesTable = Database::table('blog_articles');
        $translationsTable = Database::table('blog_article_translations');

        if ($request->query('title') || $request->query('language')) {
            $ids = $this->filterByTitleOrLanguage($translationsTable, $request->query('title'), $request->query('language'));
            $qb->whereIn('id', $ids);
        }

        if ($request->query('tag_id')) {
            $tagTable = Database::table('blog_article_tags');
            $rows = Database::fetchAll("SELECT article_id FROM `$tagTable` WHERE tag_id = :tid", ['tid' => $request->query('tag_id')]);
            $qb->whereIn('id', array_column($rows, 'article_id'));
        }

        $result = $qb->orderBy('id', 'desc')->paginate($request->query('page', 1), $request->query('per_page', 20));
        $result['items'] = array_map(function ($article) {
            return $this->withRelations($article, false);
        }, $result['items']);
        Response::success($result['items'], null, 200, $result['meta']);
    }

    private function filterByTitleOrLanguage($translationsTable, $title, $language)
    {
        $sql = "SELECT DISTINCT article_id FROM `$translationsTable` WHERE 1=1";
        $params = [];
        if ($title) {
            $sql .= ' AND title LIKE :title';
            $params['title'] = '%' . $title . '%';
        }
        if ($language) {
            $sql .= ' AND locale = :locale';
            $params['locale'] = $language;
        }
        $rows = Database::fetchAll($sql, $params);
        $ids = array_column($rows, 'article_id');
        return empty($ids) ? [0] : $ids;
    }

    public function show(Request $request)
    {
        $id = $request->param('id');
        $article = QueryBuilder::make(Database::table('blog_articles'))->withTrashed()->where('id', $id)->first();
        if (!$article) {
            Response::error('مقاله یافت نشد.', 404);
        }
        Response::success($this->withRelations($article, true));
    }

    public function store(Request $request)
    {
        $data = $this->validate($request, [
            'slug' => 'nullable|string|max:255|unique:blog_articles,slug',
            'category_id' => 'nullable|integer|exists:blog_categories,id',
            'cover_media_id' => 'nullable|integer|exists:media_files,id',
            'status' => 'nullable|in:draft,scheduled,published,needs_review',
            'canonical_url' => 'nullable|string|max:500',
            'translations' => 'required',
            'tag_ids' => 'nullable',
        ]);

        $translations = $request->input('translations', []);
        if (!is_array($translations) || empty($translations['fa']) || empty($translations['fa']['title'])) {
            Response::error('اطلاعات ارسالی نامعتبر است.', 422, ['translations' => ['ترجمه فارسی (عنوان) الزامی است.']]);
        }

        $baseSlug = !empty($data['slug']) ? Str::slugify($data['slug'], 'article') : Str::slugify($translations['fa']['title'], 'article');
        $slug = Str::ensureUniqueSlug(Database::table('blog_articles'), $baseSlug);

        $status = $data['status'] ?? 'draft';
        $user = $this->currentUser();

        $id = QueryBuilder::insert(Database::table('blog_articles'), [
            'category_id' => $data['category_id'] ?? null,
            'slug' => $slug,
            'cover_media_id' => $data['cover_media_id'] ?? null,
            'status' => $status,
            'publish_at' => $status === 'published' ? date('Y-m-d H:i:s') : null,
            'author_id' => $user ? $user['id'] : null,
            'is_ai_generated' => 0,
            'canonical_url' => $data['canonical_url'] ?? null,
        ]);

        $this->saveTranslations($id, $translations);
        $this->syncTags($id, $request->input('tag_ids'));

        AuditLogger::log('blog_article.create', 'blog_article', $id, null, ['slug' => $slug, 'status' => $status]);
        if ($status === 'published') {
            AuditLogger::log('blog_article.publish', 'blog_article', $id, null, ['status' => 'published']);
        }
        Response::success($this->withRelations(QueryBuilder::find(Database::table('blog_articles'), $id), true), 'مقاله ایجاد شد.', 201);
    }

    public function update(Request $request)
    {
        $id = $request->param('id');
        $article = QueryBuilder::find(Database::table('blog_articles'), $id);
        if (!$article) {
            Response::error('مقاله یافت نشد.', 404);
        }

        $data = $this->validate($request, [
            'slug' => 'nullable|string|max:255|unique:blog_articles,slug,' . $id,
            'category_id' => 'nullable|integer|exists:blog_categories,id',
            'cover_media_id' => 'nullable|integer|exists:media_files,id',
            'status' => 'nullable|in:draft,scheduled,published,needs_review',
            'canonical_url' => 'nullable|string|max:500',
        ]);

        $update = [];
        if (!empty($data['slug']) && $data['slug'] !== $article['slug']) {
            $update['slug'] = Str::ensureUniqueSlug(Database::table('blog_articles'), Str::slugify($data['slug'], 'article'), 'slug', $id);
        }
        if (array_key_exists('category_id', $data)) {
            $update['category_id'] = $data['category_id'] ?: null;
        }
        if (array_key_exists('cover_media_id', $data)) {
            $update['cover_media_id'] = $data['cover_media_id'] ?: null;
        }
        if (!empty($data['status'])) {
            $update['status'] = $data['status'];
            if ($data['status'] === 'published' && empty($article['publish_at'])) {
                $update['publish_at'] = date('Y-m-d H:i:s');
            }
        }
        if (array_key_exists('canonical_url', $data)) {
            $update['canonical_url'] = $data['canonical_url'] ?: null;
        }
        $update['updated_at'] = date('Y-m-d H:i:s');

        QueryBuilder::update(Database::table('blog_articles'), $id, $update);

        $translations = $request->input('translations');
        if (is_array($translations)) {
            $this->saveTranslations($id, $translations);
        }

        if ($request->input('tag_ids') !== null) {
            $this->syncTags($id, $request->input('tag_ids'));
        }

        $wasPublished = $article['status'] === 'published';
        AuditLogger::log('blog_article.update', 'blog_article', $id, $article, $update);
        if (!$wasPublished && ($update['status'] ?? null) === 'published') {
            AuditLogger::log('blog_article.publish', 'blog_article', $id, $article, ['status' => 'published']);
        }

        Response::success($this->withRelations(QueryBuilder::find(Database::table('blog_articles'), $id), true), 'مقاله به‌روزرسانی شد.');
    }

    public function destroy(Request $request)
    {
        $id = $request->param('id');
        $article = QueryBuilder::find(Database::table('blog_articles'), $id);
        if (!$article) {
            Response::error('مقاله یافت نشد.', 404);
        }
        QueryBuilder::softDelete(Database::table('blog_articles'), $id);
        AuditLogger::log('blog_article.delete', 'blog_article', $id, $article, null);
        Response::success(null, 'مقاله حذف شد.');
    }

    public function restore(Request $request)
    {
        $id = $request->param('id');
        $article = QueryBuilder::make(Database::table('blog_articles'))->withTrashed()->where('id', $id)->first();
        if (!$article) {
            Response::error('مقاله یافت نشد.', 404);
        }
        QueryBuilder::restore(Database::table('blog_articles'), $id);
        AuditLogger::log('blog_article.restore', 'blog_article', $id, null, null);
        Response::success(null, 'مقاله بازیابی شد.');
    }

    public function publish(Request $request)
    {
        $id = $request->param('id');
        $article = QueryBuilder::find(Database::table('blog_articles'), $id);
        if (!$article) {
            Response::error('مقاله یافت نشد.', 404);
        }

        $update = ['status' => 'published', 'updated_at' => date('Y-m-d H:i:s')];
        if (empty($article['publish_at'])) {
            $update['publish_at'] = date('Y-m-d H:i:s');
        }
        QueryBuilder::update(Database::table('blog_articles'), $id, $update);

        AuditLogger::log('blog_article.publish', 'blog_article', $id, $article, $update);
        Response::success($this->withRelations(QueryBuilder::find(Database::table('blog_articles'), $id), true), 'مقاله منتشر شد.');
    }

    private function saveTranslations($articleId, array $translations)
    {
        $table = Database::table('blog_article_translations');
        foreach ($translations as $locale => $tr) {
            if (!is_array($tr) || empty($tr['title'])) {
                continue;
            }
            $keywords = $tr['keywords'] ?? null;
            if (is_array($keywords)) {
                $keywords = implode(', ', $keywords);
            }
            Database::query(
                "INSERT INTO `$table` (article_id, locale, title, excerpt, content, meta_title, meta_description, og_title, og_description, keywords)
                 VALUES (:aid, :locale, :title, :excerpt, :content, :meta_title, :meta_description, :og_title, :og_description, :keywords)
                 ON DUPLICATE KEY UPDATE title = :title2, excerpt = :excerpt2, content = :content2, meta_title = :meta_title2,
                    meta_description = :meta_description2, og_title = :og_title2, og_description = :og_description2, keywords = :keywords2",
                [
                    'aid' => $articleId, 'locale' => $locale, 'title' => $tr['title'],
                    'excerpt' => $tr['excerpt'] ?? null, 'content' => $tr['content'] ?? null,
                    'meta_title' => $tr['meta_title'] ?? null, 'meta_description' => $tr['meta_description'] ?? null,
                    'og_title' => $tr['og_title'] ?? null, 'og_description' => $tr['og_description'] ?? null,
                    'keywords' => $keywords,
                    'title2' => $tr['title'], 'excerpt2' => $tr['excerpt'] ?? null, 'content2' => $tr['content'] ?? null,
                    'meta_title2' => $tr['meta_title'] ?? null, 'meta_description2' => $tr['meta_description'] ?? null,
                    'og_title2' => $tr['og_title'] ?? null, 'og_description2' => $tr['og_description'] ?? null,
                    'keywords2' => $keywords,
                ]
            );
        }
    }

    private function syncTags($articleId, $tagIds)
    {
        if (!is_array($tagIds)) {
            return;
        }
        $table = Database::table('blog_article_tags');
        Database::query("DELETE FROM `$table` WHERE article_id = :aid", ['aid' => $articleId]);
        foreach ($tagIds as $tagId) {
            $tagId = (int) $tagId;
            if ($tagId <= 0) {
                continue;
            }
            Database::query("INSERT INTO `$table` (article_id, tag_id) VALUES (:aid, :tid)", ['aid' => $articleId, 'tid' => $tagId]);
        }
    }

    private function withRelations(array $article, $full = false)
    {
        $translationsTable = Database::table('blog_article_translations');
        $rows = Database::fetchAll("SELECT * FROM `$translationsTable` WHERE article_id = :id", ['id' => $article['id']]);
        $translations = [];
        foreach ($rows as $row) {
            $translations[$row['locale']] = [
                'title' => $row['title'],
                'excerpt' => $row['excerpt'],
                'content' => $full ? $row['content'] : null,
                'meta_title' => $row['meta_title'],
                'meta_description' => $row['meta_description'],
                'og_title' => $row['og_title'],
                'og_description' => $row['og_description'],
                'keywords' => $row['keywords'],
            ];
        }
        $article['translations'] = $translations;

        $tagTable = Database::table('blog_article_tags');
        $tagsTable = Database::table('blog_tags');
        $tags = Database::fetchAll(
            "SELECT t.* FROM `$tagsTable` t INNER JOIN `$tagTable` bat ON bat.tag_id = t.id WHERE bat.article_id = :id",
            ['id' => $article['id']]
        );
        $article['tags'] = $tags;

        if (!empty($article['cover_media_id'])) {
            $mediaTable = Database::table('media_files');
            $article['cover'] = QueryBuilder::find($mediaTable, $article['cover_media_id']);
            $article['cover_url'] = $article['cover'] ? \App\Core\Uploader::toUrl($article['cover']['disk_path']) : null;
        } else {
            $article['cover'] = null;
            $article['cover_url'] = null;
        }

        return $article;
    }
}
