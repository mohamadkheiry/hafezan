<?php

namespace App\Http\Controllers\Api\V1;

use App\Core\AuditLogger;
use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Core\JalaliDate;
use App\Core\QueryBuilder;
use App\Core\Request;
use App\Core\Response;
use App\Core\Uploader;

class ProfileController extends Controller
{
    public function show(Request $request)
    {
        $user = $this->requireUser();
        $full = QueryBuilder::find(Database::table('users'), $user['id']);
        Response::success([
            'id' => (int) $full['id'],
            'username' => $full['username'],
            'first_name' => $full['first_name'],
            'last_name' => $full['last_name'],
            'mobile' => $full['mobile'],
            'national_id' => $full['national_id'],
            'fida_code' => $full['fida_code'],
            'nationality' => $full['nationality'],
            'gender' => $full['gender'],
            'father_name' => $full['father_name'],
            'birth_date' => $full['birth_date'],
            'birth_date_jalali' => $full['birth_date'] ? JalaliDate::toJalaliString($full['birth_date']) : null,
            'marital_status' => $full['marital_status'],
            'education' => $full['education'],
            'residence_place' => $full['residence_place'],
            'address' => $full['address'],
            'social_links' => $full['social_links'] ? json_decode($full['social_links'], true) : null,
            'memorization_background' => $full['memorization_background'],
            'branch_id' => $full['branch_id'] !== null ? (int) $full['branch_id'] : null,
            'status' => $full['status'],
            'roles' => $user['roles'],
            'active_role_id' => $full['active_role_id'] !== null ? (int) $full['active_role_id'] : null,
            'tajweed_audio_url' => $full['tajweed_audio_media_id'] ? $this->mediaUrl($full['tajweed_audio_media_id']) : null,
        ]);
    }

    public function update(Request $request)
    {
        $user = $this->requireUser();
        $editable = ['address', 'social_links', 'memorization_background', 'father_name', 'marital_status', 'education', 'residence_place'];
        $data = $request->all();
        $update = [];
        foreach ($editable as $field) {
            if (array_key_exists($field, $data)) {
                $update[$field] = $field === 'social_links' && is_array($data[$field])
                    ? json_encode($data[$field], JSON_UNESCAPED_UNICODE)
                    : $data[$field];
            }
        }
        if (empty($update)) {
            Response::success(null, 'تغییری اعمال نشد.');
            return;
        }
        $update['updated_at'] = date('Y-m-d H:i:s');
        QueryBuilder::update(Database::table('users'), $user['id'], $update);
        AuditLogger::log('user.profile_update', 'user', $user['id']);
        Response::success(null, 'پروفایل به‌روزرسانی شد.');
    }

    public function uploadTajweedAudio(Request $request)
    {
        $user = $this->requireUser();
        if (!$request->hasFile('tajweed_audio')) {
            Response::error('فایل صوتی ارسال نشده است.', 422);
        }
        $result = Uploader::handle($request->file('tajweed_audio'), 'tajweed', $user['id']);
        if (!$result['ok']) {
            Response::error($result['error'], 422);
        }
        QueryBuilder::update(Database::table('users'), $user['id'], ['tajweed_audio_media_id' => $result['media']['id']]);
        AuditLogger::log('user.tajweed_audio_updated', 'user', $user['id']);
        Response::success(['media' => $result['media']], 'فایل صوتی بارگذاری شد.');
    }

    private function mediaUrl($mediaId)
    {
        $media = QueryBuilder::find(Database::table('media_files'), $mediaId);
        return $media ? Uploader::toUrl($media['disk_path']) : null;
    }
}
