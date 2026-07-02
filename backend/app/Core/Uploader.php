<?php

namespace App\Core;

/**
 * سرویس آپلود امن فایل: اعتبارسنجی پسوند + MIME واقعی، جلوگیری از path traversal،
 * نام‌گذاری تصادفی فایل، ذخیره در storage/uploads (خارج از مسیر اجرای PHP).
 */
class Uploader
{
    const RULES = [
        'tajweed' => [
            'ext' => ['mp3', 'wav', 'm4a'],
            // تشخیص MIME فایل‌های صوتی بین سرورها/کتابخانه‌های libmagic مختلف بسیار متغیر است
            // (مثلا m4a می‌تواند audio/mp4, audio/x-m4a, video/mp4 یا حتی application/octet-stream
            // تشخیص داده شود)؛ به همین دلیل هر MIME که با audio/ شروع شود پذیرفته می‌شود، به‌همراه
            // چند نوع رایج «ظرف MPEG-4» که گاهی برای فایل‌های m4a-فقط-صوتی گزارش می‌شوند.
            // اعتبارسنجی اصلی همچنان بر عهده‌ی پسوند فایل (mp3/wav/m4a) است.
            'mime' => ['audio/*', 'video/mp4', 'application/mp4', 'application/octet-stream'],
            'max_bytes' => 20 * 1024 * 1024,
            'dir' => 'tajweed',
            'type' => 'audio',
        ],
        'gallery_image' => [
            'ext' => ['jpg', 'jpeg', 'png', 'webp'],
            'mime' => ['image/jpeg', 'image/png', 'image/webp'],
            'max_bytes' => 5 * 1024 * 1024,
            'dir' => 'gallery/images',
            'type' => 'image',
        ],
        'gallery_video' => [
            'ext' => ['mp4', 'webm', 'mov'],
            'mime' => ['video/mp4', 'video/webm', 'video/quicktime'],
            'max_bytes' => 1024 * 1024 * 1024,
            'dir' => 'gallery/videos',
            'type' => 'video',
        ],
        'media' => [
            'ext' => ['jpg', 'jpeg', 'png', 'webp'],
            'mime' => ['image/jpeg', 'image/png', 'image/webp'],
            'max_bytes' => 5 * 1024 * 1024,
            'dir' => 'media',
            'type' => 'image',
        ],
        // فونت‌ها فقط توسط مسئول تشکل (نقش قابل‌اعتماد) آپلود می‌شوند و در storage ذخیره
        // می‌شوند که اجرای PHP در آن مسدود است؛ چون تشخیص MIME فونت‌ها ناپایدار است،
        // اعتبارسنجی روی پسوند تکیه دارد و MIMEهای رایج (از جمله octet-stream) پذیرفته می‌شوند.
        'font' => [
            'ext' => ['woff2', 'woff', 'ttf', 'otf'],
            'mime' => [
                'font/woff2', 'font/woff', 'font/ttf', 'font/otf', 'font/sfnt',
                'application/font-woff', 'application/font-woff2', 'application/x-font-woff',
                'application/x-font-ttf', 'application/x-font-otf', 'application/x-font-truetype',
                'application/x-font-opentype', 'application/vnd.ms-opentype', 'application/font-sfnt',
                'application/octet-stream', 'application/zip',
            ],
            'max_bytes' => 8 * 1024 * 1024,
            'dir' => 'fonts',
            'type' => 'document',
        ],
    ];

    /** پشتیبانی از الگوی '*' در انتهای نوع MIME (مثل 'audio/*') در کنار مقادیر دقیق */
    private static function mimeAllowed($realMime, array $allowedList)
    {
        foreach ($allowedList as $allowed) {
            if (substr($allowed, -2) === '/*') {
                $prefix = substr($allowed, 0, -1); // 'audio/'
                if (strncasecmp((string) $realMime, $prefix, strlen($prefix)) === 0) {
                    return true;
                }
            } elseif (strcasecmp($allowed, (string) $realMime) === 0) {
                return true;
            }
        }
        return false;
    }

    /**
     * @return array ['ok'=>bool, 'error'=>?string, 'media'=>?array]
     */
    public static function handle(array $file, $category, $uploadedBy = null)
    {
        if (!isset(self::RULES[$category])) {
            return ['ok' => false, 'error' => 'دسته‌بندی فایل نامعتبر است.'];
        }
        $rule = self::RULES[$category];

        if (!isset($file['error']) || $file['error'] !== UPLOAD_ERR_OK) {
            return ['ok' => false, 'error' => 'خطا در آپلود فایل.'];
        }
        if ($file['size'] > $rule['max_bytes']) {
            $mb = round($rule['max_bytes'] / 1024 / 1024, 1);
            return ['ok' => false, 'error' => "حجم فایل بیشتر از حد مجاز ($mb مگابایت) است."];
        }
        if (!is_uploaded_file($file['tmp_name'])) {
            return ['ok' => false, 'error' => 'درخواست آپلود نامعتبر است.'];
        }

        $originalName = basename($file['name']);
        $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        if (!in_array($ext, $rule['ext'], true)) {
            return ['ok' => false, 'error' => 'فرمت فایل مجاز نیست.'];
        }

        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $realMime = finfo_file($finfo, $file['tmp_name']);
        finfo_close($finfo);
        if (!self::mimeAllowed($realMime, $rule['mime'])) {
            return ['ok' => false, 'error' => 'نوع محتوای فایل با فرمت مجاز مطابقت ندارد.'];
        }

        $subDir = $rule['dir'] . '/' . date('Y') . '/' . date('m');
        $absDir = storage_path('uploads/' . $subDir);
        if (!is_dir($absDir)) {
            mkdir($absDir, 0755, true);
        }

        $randomName = bin2hex(random_bytes(16)) . '.' . $ext;
        $absPath = $absDir . '/' . $randomName;

        if (!move_uploaded_file($file['tmp_name'], $absPath)) {
            return ['ok' => false, 'error' => 'ذخیره فایل با خطا مواجه شد.'];
        }
        @chmod($absPath, 0644);

        $relativePath = 'storage/uploads/' . $subDir . '/' . $randomName;

        $table = Database::table('media_files');
        $id = Database::insertGetId(
            "INSERT INTO `$table` (disk_path, original_name, mime_type, size_bytes, type, uploaded_by)
             VALUES (:path, :name, :mime, :size, :type, :uploader)",
            [
                'path' => $relativePath,
                'name' => $originalName,
                'mime' => $realMime,
                'size' => $file['size'],
                'type' => $rule['type'],
                'uploader' => $uploadedBy,
            ]
        );

        return [
            'ok' => true,
            'media' => [
                'id' => $id,
                'url' => self::toUrl($relativePath),
                'path' => $relativePath,
                'type' => $rule['type'],
            ],
        ];
    }

    public static function toUrl($relativePath)
    {
        $base = rtrim(app_config()['app']['base_url'] ?? '', '/');
        return $base . '/' . ltrim($relativePath, '/');
    }

    public static function saveRawImage($binaryContent, $subDir = 'ai_images', $ext = 'jpg', $uploadedBy = null)
    {
        $dir = storage_path('uploads/' . $subDir . '/' . date('Y') . '/' . date('m'));
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        $name = bin2hex(random_bytes(16)) . '.' . $ext;
        $absPath = $dir . '/' . $name;
        file_put_contents($absPath, $binaryContent);
        @chmod($absPath, 0644);

        $relativePath = 'storage/uploads/' . $subDir . '/' . date('Y') . '/' . date('m') . '/' . $name;
        $table = Database::table('media_files');
        $id = Database::insertGetId(
            "INSERT INTO `$table` (disk_path, original_name, mime_type, size_bytes, type, uploaded_by)
             VALUES (:path, :name, :mime, :size, 'image', :uploader)",
            [
                'path' => $relativePath,
                'name' => $name,
                'mime' => 'image/' . ($ext === 'jpg' ? 'jpeg' : $ext),
                'size' => strlen($binaryContent),
                'uploader' => $uploadedBy,
            ]
        );

        return ['id' => $id, 'url' => self::toUrl($relativePath), 'path' => $relativePath];
    }

    /**
     * محتوای یک فایل رسانه‌ی از قبل ذخیره‌شده را با یک تصویر نرمال‌شده (مثلا لوگو/فاویکون
     * تغییر-اندازه‌داده‌شده توسط ImageNormalizer) جایگزین می‌کند. فایل قدیمی حذف و یک فایل
     * .png جدید در همان پوشه نوشته می‌شود؛ ردیف media_files به‌روزرسانی می‌شود.
     * @return array|null اطلاعات به‌روزشده‌ی رسانه یا null در صورت نبود رکورد
     */
    public static function replaceWithNormalizedPng($mediaId, $binaryPngContent)
    {
        $table = Database::table('media_files');
        $media = Database::fetchOne("SELECT * FROM `$table` WHERE id = :id", ['id' => $mediaId]);
        if (!$media) {
            return null;
        }

        $oldAbsPath = base_path($media['disk_path']);
        $dir = dirname($oldAbsPath);
        $newName = bin2hex(random_bytes(16)) . '.png';
        $newAbsPath = $dir . '/' . $newName;

        file_put_contents($newAbsPath, $binaryPngContent);
        @chmod($newAbsPath, 0644);

        if (is_file($oldAbsPath)) {
            @unlink($oldAbsPath);
        }

        $newRelativePath = dirname($media['disk_path']) . '/' . $newName;
        Database::query(
            "UPDATE `$table` SET disk_path = :path, mime_type = 'image/png', size_bytes = :size WHERE id = :id",
            ['path' => $newRelativePath, 'size' => strlen($binaryPngContent), 'id' => $mediaId]
        );

        return ['id' => (int) $mediaId, 'url' => self::toUrl($newRelativePath), 'path' => $newRelativePath, 'type' => 'image'];
    }
}
