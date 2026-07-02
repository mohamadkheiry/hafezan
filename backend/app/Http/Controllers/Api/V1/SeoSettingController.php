<?php

namespace App\Http\Controllers\Api\V1;

use App\Core\AuditLogger;
use App\Core\Controller;
use App\Core\Database;
use App\Core\MediaUrlHelper;
use App\Core\QueryBuilder;
use App\Core\Request;
use App\Core\Response;

class SeoSettingController extends Controller
{
    private $table = 'seo_settings';
    private $allowedScopes = ['global', 'homepage', 'blog_default'];

    public function show(Request $request)
    {
        $scope = $request->param('scope');
        if (!in_array($scope, $this->allowedScopes, true)) {
            Response::error('محدوده تنظیمات سئو نامعتبر است.', 404);
        }
        $row = QueryBuilder::make(Database::table($this->table), null)->where('scope', $scope)->first();
        if (!$row) {
            Response::success([
                'scope' => $scope,
                'meta_title_template' => null,
                'meta_description' => null,
                'og_image_media_id' => null,
                'og_image_url' => null,
                'robots_txt' => null,
                'sitemap_enabled' => 1,
            ]);
            return;
        }
        Response::success(MediaUrlHelper::attach([$row], 'og_image_media_id', 'og_image_url')[0]);
    }

    public function update(Request $request)
    {
        $scope = $request->param('scope');
        if (!in_array($scope, $this->allowedScopes, true)) {
            Response::error('محدوده تنظیمات سئو نامعتبر است.', 404);
        }
        $data = $this->validate($request, [
            'meta_title_template' => 'nullable|string|max:255',
            'meta_description' => 'nullable|string|max:500',
            'og_image_media_id' => 'nullable|integer',
            'robots_txt' => 'nullable|string',
            'sitemap_enabled' => 'nullable',
        ]);

        $existing = QueryBuilder::make(Database::table($this->table), null)->where('scope', $scope)->first();
        $fields = [
            'meta_title_template' => $data['meta_title_template'] ?? null,
            'meta_description' => $data['meta_description'] ?? null,
            'og_image_media_id' => $data['og_image_media_id'] ?? null,
            'robots_txt' => $data['robots_txt'] ?? null,
            'sitemap_enabled' => isset($data['sitemap_enabled']) ? ((int) $data['sitemap_enabled'] ? 1 : 0) : 1,
        ];

        if ($existing) {
            $fields['updated_at'] = date('Y-m-d H:i:s');
            QueryBuilder::update(Database::table($this->table), $existing['id'], $fields);
            $id = $existing['id'];
        } else {
            $fields['scope'] = $scope;
            $fields['updated_at'] = date('Y-m-d H:i:s');
            $id = QueryBuilder::insert(Database::table($this->table), $fields);
        }

        AuditLogger::log('seo_settings.update', 'seo_setting', $id, $existing, $fields);
        $updated = QueryBuilder::find(Database::table($this->table), $id);
        Response::success(MediaUrlHelper::attach([$updated], 'og_image_media_id', 'og_image_url')[0], 'تنظیمات سئو به‌روزرسانی شد.');
    }
}
