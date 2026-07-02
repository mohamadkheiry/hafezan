<?php

namespace App\Http\Controllers\Api\V1;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Core\QueryBuilder;
use App\Core\Database;
use App\Core\AuditLogger;
use App\Services\AiArticleGenerationService;

class AiGenerationController extends Controller
{
    public function index(Request $request)
    {
        $qb = QueryBuilder::make(Database::table('ai_generation_jobs'), null);
        if ($request->query('status')) {
            $qb->where('status', $request->query('status'));
        }
        $result = $qb->orderBy('id', 'desc')->paginate($request->query('page', 1), $request->query('per_page', 20));
        Response::success($result['items'], null, 200, $result['meta']);
    }

    public function show(Request $request)
    {
        $id = $request->param('id');
        $job = QueryBuilder::find(Database::table('ai_generation_jobs'), $id);
        if (!$job) {
            Response::error('job یافت نشد.', 404);
        }
        $imagesTable = Database::table('ai_generation_images');
        $job['images'] = Database::fetchAll("SELECT * FROM `$imagesTable` WHERE job_id = :id", ['id' => $id]);
        Response::success($job);
    }

    public function retry(Request $request)
    {
        $id = $request->param('id');
        $job = QueryBuilder::find(Database::table('ai_generation_jobs'), $id);
        if (!$job) {
            Response::error('job یافت نشد.', 404);
        }

        QueryBuilder::update(Database::table('ai_generation_jobs'), $id, [
            'status' => 'pending',
            'error_message' => null,
            'finished_at' => null,
        ]);

        AuditLogger::log('ai_generation_job.retry', 'ai_generation_job', $id, $job, ['status' => 'pending']);

        AiArticleGenerationService::process((int) $id);

        Response::success(QueryBuilder::find(Database::table('ai_generation_jobs'), $id), 'تلاش مجدد برای تولید محتوا انجام شد.');
    }

    public function cancel(Request $request)
    {
        $id = $request->param('id');
        $job = QueryBuilder::find(Database::table('ai_generation_jobs'), $id);
        if (!$job) {
            Response::error('job یافت نشد.', 404);
        }

        QueryBuilder::update(Database::table('ai_generation_jobs'), $id, ['status' => 'cancelled', 'finished_at' => date('Y-m-d H:i:s')]);

        AuditLogger::log('ai_generation_job.cancel', 'ai_generation_job', $id, $job, ['status' => 'cancelled']);
        Response::success(QueryBuilder::find(Database::table('ai_generation_jobs'), $id), 'job لغو شد.');
    }
}
