<?php

namespace App\Http\Controllers\Api\V1;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Core\QueryBuilder;
use App\Core\Database;
use App\Core\AuditLogger;

class AiPromptTemplateController extends Controller
{
    public function index(Request $request)
    {
        $qb = QueryBuilder::make(Database::table('ai_prompt_templates'), null);
        if ($request->query('type')) {
            $qb->where('type', $request->query('type'));
        }
        $result = $qb->orderBy('id', 'desc')->paginate($request->query('page', 1), $request->query('per_page', 50));
        Response::success($result['items'], null, 200, $result['meta']);
    }

    public function show(Request $request)
    {
        $id = $request->param('id');
        $template = QueryBuilder::find(Database::table('ai_prompt_templates'), $id);
        if (!$template) {
            Response::error('قالب یافت نشد.', 404);
        }
        Response::success($template);
    }

    public function store(Request $request)
    {
        $data = $this->validate($request, [
            'name' => 'required|string|max:150',
            'type' => 'required|in:article,image,seo',
            'template_text' => 'required|string',
            'is_default' => 'nullable|in:0,1',
        ]);

        $isDefault = !empty($data['is_default']) ? 1 : 0;

        $id = Database::transaction(function () use ($data, $isDefault) {
            if ($isDefault) {
                $this->clearDefaultsForType($data['type']);
            }
            return QueryBuilder::insert(Database::table('ai_prompt_templates'), [
                'name' => $data['name'],
                'type' => $data['type'],
                'template_text' => $data['template_text'],
                'is_default' => $isDefault,
            ]);
        });

        AuditLogger::log('ai_prompt_template.create', 'ai_prompt_template', $id, null, $data);
        Response::success(QueryBuilder::find(Database::table('ai_prompt_templates'), $id), 'قالب ایجاد شد.', 201);
    }

    public function update(Request $request)
    {
        $id = $request->param('id');
        $template = QueryBuilder::find(Database::table('ai_prompt_templates'), $id);
        if (!$template) {
            Response::error('قالب یافت نشد.', 404);
        }

        $data = $this->validate($request, [
            'name' => 'nullable|string|max:150',
            'type' => 'nullable|in:article,image,seo',
            'template_text' => 'nullable|string',
            'is_default' => 'nullable|in:0,1',
        ]);

        $update = [];
        foreach (['name', 'type', 'template_text'] as $f) {
            if (!empty($data[$f])) {
                $update[$f] = $data[$f];
            }
        }
        $type = $update['type'] ?? $template['type'];

        if (isset($data['is_default'])) {
            $update['is_default'] = (int) $data['is_default'];
        }
        $update['updated_at'] = date('Y-m-d H:i:s');

        Database::transaction(function () use ($id, $update, $type) {
            if (!empty($update['is_default'])) {
                $this->clearDefaultsForType($type, $id);
            }
            QueryBuilder::update(Database::table('ai_prompt_templates'), $id, $update);
        });

        AuditLogger::log('ai_prompt_template.update', 'ai_prompt_template', $id, $template, $update);
        Response::success(QueryBuilder::find(Database::table('ai_prompt_templates'), $id), 'قالب به‌روزرسانی شد.');
    }

    public function destroy(Request $request)
    {
        $id = $request->param('id');
        $template = QueryBuilder::find(Database::table('ai_prompt_templates'), $id);
        if (!$template) {
            Response::error('قالب یافت نشد.', 404);
        }
        Database::query("DELETE FROM `" . Database::table('ai_prompt_templates') . "` WHERE id = :id", ['id' => $id]);
        AuditLogger::log('ai_prompt_template.delete', 'ai_prompt_template', $id, $template, null);
        Response::success(null, 'قالب حذف شد.');
    }

    private function clearDefaultsForType($type, $ignoreId = null)
    {
        $table = Database::table('ai_prompt_templates');
        $sql = "UPDATE `$table` SET is_default = 0 WHERE type = :type";
        $params = ['type' => $type];
        if ($ignoreId) {
            $sql .= ' AND id != :id';
            $params['id'] = $ignoreId;
        }
        Database::query($sql, $params);
    }
}
