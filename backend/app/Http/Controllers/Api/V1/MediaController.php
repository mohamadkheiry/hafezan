<?php

namespace App\Http\Controllers\Api\V1;

use App\Core\Controller;
use App\Core\Database;
use App\Core\ImageNormalizer;
use App\Core\QueryBuilder;
use App\Core\RemoteImageFetcher;
use App\Core\Request;
use App\Core\Response;
use App\Core\Uploader;

/**
 * آپلود عمومی تصویر برای فیلدهایی مثل cover_media_id / org_logo_media_id / og_image_media_id
 * که به هیچ ماژول اختصاصی (گالری/تجوید/بلاگ) تعلق ندارند.
 */
class MediaController extends Controller
{
    // حداکثر ابعاد لوگو در قاب هدر (نسبت ابعاد حفظ می‌شود، فقط در صورت بزرگ‌تر بودن کوچک می‌شود)
    const LOGO_MAX_WIDTH = 640;
    const LOGO_MAX_HEIGHT = 200;
    const FAVICON_SIZE = 256;

    public function upload(Request $request)
    {
        $user = $this->requireUser();
        if (!$request->hasFile('file')) {
            Response::error('فایلی ارسال نشده است.', 422, ['file' => ['انتخاب یک تصویر الزامی است.']]);
        }
        $result = Uploader::handle($request->file('file'), 'media', $user['id']);
        if (!$result['ok']) {
            Response::error($result['error'], 422, ['file' => [$result['error']]]);
        }

        $media = $result['media'];
        $purpose = $request->input('purpose');

        // لوگو/فاویکون به‌صورت خودکار متناسب با قاب نمایش (هدر دسکتاپ/موبایل) تغییر اندازه می‌یابند
        // تا صرف‌نظر از ابعاد تصویر اصلی که کاربر آپلود کرده، همیشه درست نمایش داده شوند.
        if (in_array($purpose, ['logo', 'favicon'], true)) {
            $absPath = base_path($media['path']);
            $binary = $purpose === 'favicon'
                ? ImageNormalizer::fitSquare($absPath, self::FAVICON_SIZE)
                : ImageNormalizer::fitWithin($absPath, self::LOGO_MAX_WIDTH, self::LOGO_MAX_HEIGHT);

            if ($binary !== null) {
                $normalized = Uploader::replaceWithNormalizedPng($media['id'], $binary);
                if ($normalized !== null) {
                    $media = $normalized;
                }
            }
        }

        Response::success($media, 'فایل با موفقیت بارگذاری شد.', 201);
    }

    /**
     * دریافت تصویر از یک لینک خارجی (به‌جای آپلود از سیستم کاربر) - برای کاور خبر/اطلاعیه/
     * رویداد/مقاله. تصویر دانلود و مثل یک آپلود معمولی در media_files ذخیره می‌شود.
     */
    public function importFromUrl(Request $request)
    {
        $user = $this->requireUser();
        $url = trim((string) $request->input('url', ''));
        if ($url === '') {
            Response::error('آدرس تصویر الزامی است.', 422, ['url' => ['آدرس تصویر را وارد کنید.']]);
        }

        $fetched = RemoteImageFetcher::fetch($url);
        if (!$fetched['ok']) {
            Response::error($fetched['error'], 422, ['url' => [$fetched['error']]]);
        }

        $saved = Uploader::saveRawImage($fetched['binary'], 'media', $fetched['ext'], $user['id']);
        Response::success($saved, 'تصویر با موفقیت از لینک دریافت شد.', 201);
    }

    public function show(Request $request)
    {
        $media = QueryBuilder::find(Database::table('media_files'), $request->param('id'));
        if (!$media) {
            Response::error('فایل یافت نشد.', 404);
        }
        Response::success([
            'id' => (int) $media['id'],
            'url' => Uploader::toUrl($media['disk_path']),
            'type' => $media['type'],
            'original_name' => $media['original_name'],
        ]);
    }
}
