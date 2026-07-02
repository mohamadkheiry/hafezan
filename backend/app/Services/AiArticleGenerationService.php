<?php

namespace App\Services;

use App\Core\Database;
use App\Core\QueryBuilder;
use App\Core\Str;
use App\Core\Uploader;
use App\Core\Notifier;

/**
 * سرویس تولید خودکار مقاله بلاگ با هوش مصنوعی (متن + تصاویر).
 * هر خطای غیرمنتظره در process() باید داخل try/catch مدیریت شود تا کرون‌ورکر
 * که روی چند job حلقه می‌زند، با یک job خراب متوقف نشود.
 */
class AiArticleGenerationService
{
    /**
     * ایجاد یک ai_generation_jobs جدید برای یک موضوع در صف و علامت‌گذاری موضوع به 'queued'.
     * @return int شناسه job ایجادشده
     */
    public static function enqueue($topicQueueId, $createdByUserId)
    {
        $topicsTable = Database::table('blog_topic_queue');
        $topic = QueryBuilder::find($topicsTable, $topicQueueId);
        if (!$topic) {
            throw new \Exception('موضوع مورد نظر در صف تولید یافت نشد.');
        }

        $jobId = QueryBuilder::insert(Database::table('ai_generation_jobs'), [
            'topic_queue_id' => $topicQueueId,
            'status' => 'pending',
            'images_requested' => (int) $topic['images_count'],
            'images_generated' => 0,
            'attempts' => 0,
            'created_by' => $createdByUserId,
        ]);

        Database::query("UPDATE `$topicsTable` SET status = 'queued' WHERE id = :id", ['id' => $topicQueueId]);

        return $jobId;
    }

    /**
     * پردازش واقعی یک job: تولید متن مقاله (و در صورت نیاز تصاویر) از طریق OpenAiClient.
     * این متد هرگز نباید exception پرتاب‌نشده داشته باشد - همه چیز داخل try/catch است.
     */
    public static function process($jobId)
    {
        $jobsTable = Database::table('ai_generation_jobs');
        $job = QueryBuilder::find($jobsTable, $jobId);
        if (!$job) {
            return;
        }

        Database::query(
            "UPDATE `$jobsTable` SET status = 'processing', started_at = NOW(), attempts = attempts + 1 WHERE id = :id",
            ['id' => $jobId]
        );

        try {
            $topic = null;
            if ($job['topic_queue_id']) {
                $topic = QueryBuilder::find(Database::table('blog_topic_queue'), $job['topic_queue_id']);
            }
            if (!$topic) {
                throw new \Exception('موضوع مرتبط با این job یافت نشد.');
            }

            $settings = OpenAiClient::loadSettings();
            $client = new OpenAiClient($settings);

            $targetLanguages = array_filter(array_map('trim', explode(',', (string) $topic['target_languages'])));
            $primaryLocale = $targetLanguages[0] ?? 'fa';

            $imagesCount = (int) $topic['images_count'];

            $systemPrompt = $settings['system_prompt'] ?? 'شما یک نویسنده محتوای متخصص و سئو-محور به زبان فارسی هستید.';
            $template = $settings['article_prompt_template'] ?? self::defaultArticleTemplate();

            $userPrompt = str_replace(
                ['{{topic}}', '{{keywords}}', '{{tone}}', '{{length}}', '{{custom_instructions}}'],
                [
                    (string) $topic['topic'],
                    (string) ($topic['keywords'] ?? ''),
                    (string) ($topic['tone'] ?? ''),
                    (string) ($topic['length_target'] ?? 'medium'),
                    (string) ($topic['custom_instructions'] ?? ''),
                ],
                $template
            );

            $jsonInstruction = "\n\nپاسخ را منحصراً به صورت یک شیء JSON معتبر و بدون هیچ متن اضافه، دقیقا با این ساختار برگردان:\n"
                . '{"title":"...", "slug":"...", "excerpt":"...", "content_html":"...", "meta_title":"...", '
                . '"meta_description":"...", "keywords":["...","..."], "image_prompts":["...","..."]}'
                . "\nدر content_html از تگ‌های معنایی H2/H3 برای زیرعنوان‌ها و پاراگراف‌های <p> برای متن استفاده کن (ساختار سئو-پسند)."
                . ' آرایه image_prompts باید دقیقاً ' . $imagesCount . ' مورد داشته باشد'
                . ($imagesCount === 0 ? ' (یعنی آرایه خالی).' : '.');

            $status = $topic['publish_after_generation'] === 'published' ? 'published' : 'draft';
            $authorId = $job['created_by'];

            // --- تولید هم‌زمان برای همه زبان‌های هدف ---
            // برای هر زبان یک فراخوانی مجزا انجام می‌شود (کیفیت بهتر از یک پاسخ چندزبانه)؛
            // نتیجه‌ی زبان اول، مقاله و تصاویر را می‌سازد و بقیه فقط ترجمه اضافه می‌کنند.
            $localeNames = ['fa' => 'فارسی', 'en' => 'انگلیسی', 'ar' => 'عربی'];
            $articleId = null;
            $primaryResponse = null;
            $primaryTitle = (string) $topic['topic'];
            $allSnapshots = [];

            foreach ($targetLanguages as $index => $locale) {
                $langName = $localeNames[$locale] ?? $locale;
                $langDirective = "\n\nتمام خروجی (عنوان، خلاصه، محتوا و متادیتاها) را کاملاً و فقط به زبان {$langName} بنویس.";

                $messages = [
                    ['role' => 'system', 'content' => $systemPrompt],
                    ['role' => 'user', 'content' => $userPrompt . $jsonInstruction . $langDirective],
                ];
                $allSnapshots[$locale] = $messages;

                try {
                    $aiResponse = $client->chatComplete($messages);
                } catch (\Throwable $langEx) {
                    // اگر زبان اصلی شکست بخورد، کل job شکست می‌خورد؛ زبان‌های فرعی نادیده گرفته می‌شوند
                    if ($articleId === null) {
                        throw $langEx;
                    }
                    continue;
                }

                $title = (string) ($aiResponse['title'] ?? $topic['topic']);
                $keywords = $aiResponse['keywords'] ?? [];
                $keywordsStr = is_array($keywords) ? implode(', ', $keywords) : (string) $keywords;

                if ($articleId === null) {
                    // زبان اول: ساخت رکورد مقاله
                    $primaryResponse = $aiResponse;
                    $primaryTitle = $title;
                    $baseSlug = !empty($aiResponse['slug']) ? Str::slugify($aiResponse['slug'], 'article') : Str::slugify($title, 'article');
                    $slug = Str::ensureUniqueSlug(Database::table('blog_articles'), $baseSlug);

                    $articleId = QueryBuilder::insert(Database::table('blog_articles'), [
                        'category_id' => $topic['category_id'],
                        'slug' => $slug,
                        'status' => $status,
                        'publish_at' => $status === 'published' ? date('Y-m-d H:i:s') : null,
                        'author_id' => $authorId,
                        'is_ai_generated' => 1,
                    ]);
                    Database::query("UPDATE `$jobsTable` SET blog_article_id = :aid WHERE id = :id", ['aid' => $articleId, 'id' => $jobId]);
                }

                // درج/به‌روزرسانی ترجمه‌ی این زبان
                $existingTr = Database::fetchOne(
                    "SELECT id FROM `" . Database::table('blog_article_translations') . "` WHERE article_id = :aid AND locale = :loc LIMIT 1",
                    ['aid' => $articleId, 'loc' => $locale]
                );
                if (!$existingTr) {
                    QueryBuilder::insert(Database::table('blog_article_translations'), [
                        'article_id' => $articleId,
                        'locale' => $locale,
                        'title' => $title,
                        'excerpt' => $aiResponse['excerpt'] ?? null,
                        'content' => $aiResponse['content_html'] ?? null,
                        'meta_title' => $aiResponse['meta_title'] ?? null,
                        'meta_description' => $aiResponse['meta_description'] ?? null,
                        'keywords' => $keywordsStr !== '' ? $keywordsStr : null,
                    ]);
                }
            }

            if ($articleId === null) {
                throw new \Exception('تولید محتوا برای هیچ‌یک از زبان‌های هدف موفق نبود.');
            }

            $aiResponse = $primaryResponse;
            $title = $primaryTitle;

            Database::query(
                "UPDATE `$jobsTable` SET prompt_used = :p, response_snapshot = :r WHERE id = :id",
                [
                    'p' => json_encode($allSnapshots, JSON_UNESCAPED_UNICODE),
                    'r' => json_encode($primaryResponse, JSON_UNESCAPED_UNICODE),
                    'id' => $jobId,
                ]
            );

            // --- تولید تصاویر ---
            $imagePrompts = $aiResponse['image_prompts'] ?? [];
            if (!is_array($imagePrompts)) {
                $imagePrompts = [];
            }
            $imagePrompts = array_slice($imagePrompts, 0, $imagesCount);

            $imagesGenerated = 0;
            $firstMediaId = null;

            foreach ($imagePrompts as $imgPrompt) {
                $imgPrompt = (string) $imgPrompt;
                try {
                    $binary = $client->generateImage($imgPrompt);
                    $saved = Uploader::saveRawImage($binary, 'ai_images', 'jpg', $authorId);

                    QueryBuilder::insert(Database::table('ai_generation_images'), [
                        'job_id' => $jobId,
                        'media_file_id' => $saved['id'],
                        'prompt_used' => $imgPrompt,
                        'status' => 'completed',
                    ]);

                    $imagesGenerated++;
                    if ($firstMediaId === null) {
                        $firstMediaId = $saved['id'];
                    }
                } catch (\Throwable $imgEx) {
                    QueryBuilder::insert(Database::table('ai_generation_images'), [
                        'job_id' => $jobId,
                        'media_file_id' => null,
                        'prompt_used' => $imgPrompt,
                        'status' => 'failed',
                        'error_message' => $imgEx->getMessage(),
                    ]);
                    // خطای یک تصویر، کل job را ناموفق نمی‌کند - ادامه با تصویر بعدی
                }
            }

            if ($firstMediaId !== null) {
                Database::query(
                    "UPDATE `" . Database::table('blog_articles') . "` SET cover_media_id = :mid WHERE id = :id",
                    ['mid' => $firstMediaId, 'id' => $articleId]
                );
            }

            Database::query(
                "UPDATE `$jobsTable` SET status = 'completed', finished_at = NOW(), images_generated = :ig WHERE id = :id",
                ['ig' => $imagesGenerated, 'id' => $jobId]
            );

            Database::query(
                "UPDATE `" . Database::table('blog_topic_queue') . "` SET status = 'done' WHERE id = :id",
                ['id' => $topic['id']]
            );

            Notifier::sendToRole(
                'organization_manager',
                'تولید مقاله با هوش مصنوعی تمام شد',
                'مقاله «' . $title . '» با موفقیت توسط هوش مصنوعی تولید شد و آماده بررسی است.',
                'ai_generation_completed',
                'blog_article',
                $articleId
            );
        } catch (\Throwable $e) {
            Database::query(
                "UPDATE `$jobsTable` SET status = 'failed', error_message = :err, finished_at = NOW() WHERE id = :id",
                ['err' => $e->getMessage(), 'id' => $jobId]
            );

            if (!empty($job['topic_queue_id'])) {
                Database::query(
                    "UPDATE `" . Database::table('blog_topic_queue') . "` SET status = 'failed' WHERE id = :id",
                    ['id' => $job['topic_queue_id']]
                );
            }

            Notifier::sendToRole(
                'organization_manager',
                'خطا در تولید مقاله با هوش مصنوعی',
                'تولید مقاله با هوش مصنوعی با خطا مواجه شد: ' . $e->getMessage(),
                'ai_generation_failed',
                'ai_generation_job',
                $jobId
            );
        }
    }

    private static function defaultArticleTemplate()
    {
        return "یک مقاله کامل، سئو-پسند و مفید درباره موضوع زیر بنویس:\n"
            . "موضوع: {{topic}}\n"
            . "کلمات کلیدی: {{keywords}}\n"
            . "لحن نوشتار: {{tone}}\n"
            . "طول مطلب: {{length}}\n"
            . "دستورالعمل‌های تکمیلی: {{custom_instructions}}";
    }
}
