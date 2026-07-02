<?php

namespace App\Http\Controllers\Api\V1;

use App\Core\AuditLogger;
use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Core\SimpleXlsxWriter;
use App\Services\AiReportChatService;

class AiChatController extends Controller
{
    public function ask(Request $request)
    {
        $user = $this->requireUser();
        $data = $this->validate($request, ['message' => 'required|string|max:1000']);
        $history = is_array($request->input('history')) ? $request->input('history') : [];

        try {
            $result = AiReportChatService::ask($data['message'], $history, $user['id']);
        } catch (\Throwable $e) {
            AuditLogger::log('ai_chat.failed', 'ai_chat', null, null, ['error' => $e->getMessage()]);
            Response::error('دریافت پاسخ از سرویس هوش مصنوعی ناموفق بود: ' . $e->getMessage(), 502);
        }

        AuditLogger::log('ai_chat.query', 'ai_chat', null, null, ['message' => $data['message'], 'report_type' => $result['report_type'] ?? null]);
        Response::success($result);
    }

    public function export(Request $request)
    {
        $this->requireUser();
        $data = $this->validate($request, [
            'report_type' => 'required|string',
        ]);
        $filters = is_array($request->input('filters')) ? $request->input('filters') : [];

        try {
            $result = AiReportChatService::exportReport($data['report_type'], $filters);
        } catch (\Throwable $e) {
            Response::error($e->getMessage(), 422);
        }

        SimpleXlsxWriter::output($result['columns'], $result['rows'], 'ai-report.xlsx');
    }
}
