<?php

namespace App\Http\Controllers\Api\V1;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Core\QueryBuilder;
use App\Core\Database;
use App\Core\AuditLogger;
use App\Core\Validator;
use App\Core\Notifier;
use App\Services\AiArticleGenerationService;

class BlogTopicQueueController extends Controller
{
    public function index(Request $request)
    {
        $qb = QueryBuilder::make(Database::table('blog_topic_queue'), null);
        if ($request->query('status')) {
            $qb->where('status', $request->query('status'));
        }
        if ($request->query('category_id')) {
            $qb->where('category_id', $request->query('category_id'));
        }
        $result = $qb->orderBy('id', 'desc')->paginate($request->query('page', 1), $request->query('per_page', 20));
        Response::success($result['items'], null, 200, $result['meta']);
    }

    public function store(Request $request)
    {
        $payload = $request->input('topics');
        $items = is_array($payload) ? $payload : [$request->all()];

        $rules = [
            'topic' => 'required|string|max:500',
            'category_id' => 'nullable|integer|exists:blog_categories,id',
            'target_languages' => 'nullable|string|max:50',
            'priority' => 'nullable|integer|min:1|max:10',
            'length_target' => 'nullable|in:short,medium,long',
            'keywords' => 'nullable|string|max:500',
            'tone' => 'nullable|string|max:100',
            'custom_instructions' => 'nullable|string',
            'images_count' => 'nullable|integer|min:0|max:10',
            'publish_after_generation' => 'nullable|in:draft,published',
        ];

        $created = [];
        $errors = [];
        $user = $this->currentUser();

        foreach ($items as $index => $item) {
            if (!is_array($item)) {
                continue;
            }
            $validator = Validator::make($item, $rules);
            if ($validator->fails()) {
                $errors[$index] = $validator->errors();
                continue;
            }

            $id = QueryBuilder::insert(Database::table('blog_topic_queue'), [
                'category_id' => $item['category_id'] ?? null,
                'topic' => $item['topic'],
                'target_languages' => $item['target_languages'] ?? 'fa',
                'priority' => (int) ($item['priority'] ?? 5),
                'length_target' => $item['length_target'] ?? 'medium',
                'keywords' => $item['keywords'] ?? null,
                'tone' => $item['tone'] ?? null,
                'custom_instructions' => $item['custom_instructions'] ?? null,
                'images_count' => (int) ($item['images_count'] ?? 1),
                'publish_after_generation' => $item['publish_after_generation'] ?? 'draft',
                'status' => 'pending',
                'created_by' => $user ? $user['id'] : null,
            ]);
            $created[] = QueryBuilder::find(Database::table('blog_topic_queue'), $id);
        }

        if (empty($created) && !empty($errors)) {
            Response::error('اطلاعات ارسالی نامعتبر است.', 422, $errors);
        }

        AuditLogger::log('blog_topic.create', 'blog_topic_queue', null, null, ['count' => count($created)]);
        Response::success($created, 'موضوع(ها) به صف اضافه شد.', 201, empty($errors) ? [] : ['errors' => $errors]);
    }

    public function update(Request $request)
    {
        $id = $request->param('id');
        $topic = QueryBuilder::find(Database::table('blog_topic_queue'), $id);
        if (!$topic) {
            Response::error('موضوع یافت نشد.', 404);
        }

        $data = $this->validate($request, [
            'topic' => 'nullable|string|max:500',
            'category_id' => 'nullable|integer|exists:blog_categories,id',
            'target_languages' => 'nullable|string|max:50',
            'priority' => 'nullable|integer|min:1|max:10',
            'length_target' => 'nullable|in:short,medium,long',
            'keywords' => 'nullable|string|max:500',
            'tone' => 'nullable|string|max:100',
            'custom_instructions' => 'nullable|string',
            'images_count' => 'nullable|integer|min:0|max:10',
            'publish_after_generation' => 'nullable|in:draft,published',
            'status' => 'nullable|in:pending,queued,done,failed',
        ]);

        $fields = ['topic', 'category_id', 'target_languages', 'priority', 'length_target', 'keywords', 'tone', 'custom_instructions', 'images_count', 'publish_after_generation', 'status'];
        $update = [];
        foreach ($fields as $f) {
            if (array_key_exists($f, $data) && $data[$f] !== null && $data[$f] !== '') {
                $update[$f] = $data[$f];
            }
        }

        if (!empty($update)) {
            QueryBuilder::update(Database::table('blog_topic_queue'), $id, $update);
        }

        AuditLogger::log('blog_topic.update', 'blog_topic_queue', $id, $topic, $update);
        Response::success(QueryBuilder::find(Database::table('blog_topic_queue'), $id), 'موضوع به‌روزرسانی شد.');
    }

    public function destroy(Request $request)
    {
        $id = $request->param('id');
        $topic = QueryBuilder::find(Database::table('blog_topic_queue'), $id);
        if (!$topic) {
            Response::error('موضوع یافت نشد.', 404);
        }
        Database::query("DELETE FROM `" . Database::table('blog_topic_queue') . "` WHERE id = :id", ['id' => $id]);
        AuditLogger::log('blog_topic.delete', 'blog_topic_queue', $id, $topic, null);
        Response::success(null, 'موضوع حذف شد.');
    }

    public function generate(Request $request)
    {
        $id = $request->param('id');
        $topic = QueryBuilder::find(Database::table('blog_topic_queue'), $id);
        if (!$topic) {
            Response::error('موضوع یافت نشد.', 404);
        }

        $user = $this->currentUser();
        $userId = $user ? $user['id'] : null;

        try {
            $jobId = AiArticleGenerationService::enqueue($id, $userId);
        } catch (\Throwable $e) {
            Response::error('خطا در افزودن به صف تولید: ' . $e->getMessage(), 400);
        }

        Notifier::sendToRole(
            'organization_manager',
            'شروع تولید مقاله با هوش مصنوعی',
            'تولید مقاله برای موضوع «' . $topic['topic'] . '» آغاز شد.',
            'ai_generation_started',
            'blog_topic_queue',
            $id
        );

        AuditLogger::log('blog_topic.generate', 'blog_topic_queue', $id, $topic, ['job_id' => $jobId]);

        AiArticleGenerationService::process($jobId);

        $job = QueryBuilder::find(Database::table('ai_generation_jobs'), $jobId);
        Response::success($job, 'درخواست تولید مقاله پردازش شد.');
    }
}
