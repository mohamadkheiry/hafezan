<?php

namespace App\Site;

use App\Core\Database;
use App\Core\QueryBuilder;
use App\Core\Uploader;

/**
 * توابع رندر هر نوع صفحه عمومی سایت. هر تابع HTML کامل صفحه (شامل layout) را
 * برمی‌گرداند یا مستقیما با App\Core\Response::html() خروجی می‌دهد.
 * هیچ داده‌ای اینجا تغییر نمی‌کند (فقط SELECT).
 */
class Pages
{
    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    private static function esc($v)
    {
        return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
    }

    private static function excerpt($text, $len = 160)
    {
        $text = trim(strip_tags((string) $text));
        if (mb_strlen($text) <= $len) {
            return $text;
        }
        return mb_substr($text, 0, $len) . '…';
    }

    private static function formatDate($datetime, $locale)
    {
        if (!$datetime) {
            return '';
        }
        $ts = strtotime($datetime);
        if (!$ts) {
            return '';
        }
        if ($locale === 'fa' && class_exists('App\\Core\\JalaliDate')) {
            try {
                return Num::localize(\App\Core\JalaliDate::toJalaliString(date('Y-m-d', $ts)), $locale);
            } catch (\Throwable $e) {
                // سقوط به تاریخ میلادی در صورت خطا
            }
        }
        return Num::localize(date('Y-m-d', $ts), $locale);
    }

    private static function card($href, $imageUrl, $title, $excerpt, $date, $readMoreLabel)
    {
        $img = $imageUrl
            ? '<div class="card-media"><img src="' . self::esc($imageUrl) . '" alt="' . self::esc($title) . '" loading="lazy"></div>'
            : '<div class="card-media card-media-placeholder" aria-hidden="true"></div>';
        $dateHtml = $date ? '<time class="card-date">' . self::esc($date) . '</time>' : '';
        return <<<HTML
<article class="card">
  <a class="card-link" href="{$href}">
    {$img}
    <div class="card-body">
      {$dateHtml}
      <h3 class="card-title">{$title}</h3>
      <p class="card-excerpt">{$excerpt}</p>
      <span class="card-readmore">{$readMoreLabel} ←</span>
    </div>
  </a>
</article>
HTML;
    }

    // ------------------------------------------------------------------
    // Homepage
    // ------------------------------------------------------------------

    public static function home($locale)
    {
        $sections = Database::fetchAll(
            'SELECT * FROM `' . Database::table('homepage_sections')
            . '` WHERE is_enabled = 1 ORDER BY sort_order ASC'
        );

        $sectionIds = array_column($sections, 'id');
        $translations = ContentRepo::translationsFor('homepage_section_translations', 'section_id', $sectionIds, $locale);

        $html = '';
        foreach ($sections as $section) {
            $tr = $translations[$section['id']] ?? [];
            $html .= self::renderHomeSection($section, $tr, $locale);
        }
        if ($html === '') {
            $html = '<div class="container"><p class="empty-state">' . self::esc(I18n::t('no_items', $locale)) . '</p></div>';
        }

        $seo = Seo::build([
            'locale' => $locale,
            'path' => '/',
            'scope' => 'homepage',
            'type' => 'website',
            'jsonld' => Seo::organizationJsonLd($locale),
        ]);

        return Layout::render($locale, $seo, $html, 'home');
    }

    private static function renderHomeSection(array $section, array $tr, $locale)
    {
        $type = $section['type'];
        $title = self::esc($tr['title'] ?? '');
        $subtitle = self::esc($tr['subtitle'] ?? '');
        $body = $tr['body'] ?? '';
        $buttonText = self::esc($tr['button_text'] ?? '');
        $buttonLink = self::esc($tr['button_link'] ?? '');

        $kicker = self::esc(I18n::t('site_name', $locale));
        $loginLabel = self::esc(I18n::t('login', $locale));

        switch ($type) {
            case 'hero':
                $btn = $buttonText !== ''
                    ? '<a class="btn btn-primary btn-lg" href="' . $buttonLink . '">' . $buttonText . '</a>'
                    : '';
                $loginBtn = '<a class="btn btn-outline btn-lg" href="/admin/">' . $loginLabel . '</a>';
                $bodyHtml = $body !== '' ? '<div class="hero-body">' . $body . '</div>' : '';
                return <<<HTML
<section class="hero">
  <div class="container hero-inner reveal">
    <span class="eyebrow">{$kicker}</span>
    <h1 class="hero-title">{$title}</h1>
    <p class="hero-subtitle">{$subtitle}</p>
    {$bodyHtml}
    <div class="hero-actions">{$btn}{$loginBtn}</div>
  </div>
</section>
HTML;

            case 'about':
                $aboutLabel = self::esc(I18n::t('section_about', $locale));
                return <<<HTML
<section class="section section-surface section-about">
  <div class="container reveal">
    <div class="section-head">
      <span class="eyebrow">{$aboutLabel}</span>
      <h2 class="section-title-lg">{$title}</h2>
      <p class="section-subtitle">{$subtitle}</p>
    </div>
    <div class="rich-content" style="max-width:820px;margin:0 auto">{$body}</div>
  </div>
</section>
HTML;

            case 'services':
                $servicesLabel = self::esc(I18n::t('section_services', $locale));
                return <<<HTML
<section class="section section-tint section-services">
  <div class="container reveal">
    <div class="section-head">
      <span class="eyebrow">{$servicesLabel}</span>
      <h2 class="section-title-lg">{$title}</h2>
      <p class="section-subtitle">{$subtitle}</p>
    </div>
    <div class="rich-content services-content" style="max-width:960px;margin:0 auto">{$body}</div>
  </div>
</section>
HTML;

            case 'stats':
                return <<<HTML
<section class="section section-stats" style="background:var(--grad-emerald)">
  <div class="container reveal">
    <div class="section-head">
      <h2 class="section-title-lg" style="color:#fff">{$title}</h2>
    </div>
    <div class="rich-content stats-content">{$body}</div>
  </div>
</section>
HTML;

            case 'news':
                return self::renderHomeNewsSection($title, $subtitle, $locale);

            case 'blog':
                return self::renderHomeBlogSection($title, $subtitle, $locale);

            case 'gallery':
                return self::renderHomeGallerySection($title, $subtitle, $locale);

            case 'contact':
                return self::renderHomeContactSection($title, $subtitle, $body, $locale);

            default:
                return <<<HTML
<section class="section">
  <div class="container">
    <h2 class="section-title">{$title}</h2>
    <div class="rich-content">{$body}</div>
  </div>
</section>
HTML;
        }
    }

    /**
     * بخش «اخبار و اطلاعیه‌ها» در صفحه اصلی - ترکیبی از دو جدول news و announcements
     * (بر اساس تاریخ انتشار مرتب می‌شوند) تا هر دو نوع محتوا با تصویرشان نمایش یابند.
     */
    private static function renderHomeNewsSection($title, $subtitle, $locale)
    {
        $title = $title !== '' ? $title : self::esc(I18n::t('section_news', $locale));

        $newsItems = Database::fetchAll(
            'SELECT * FROM `' . Database::table('news')
            . "` WHERE status = 'published' AND deleted_at IS NULL ORDER BY published_at DESC LIMIT 6"
        );
        foreach ($newsItems as &$row) {
            $row['__source'] = 'news';
        }
        $announcementItems = Database::fetchAll(
            'SELECT * FROM `' . Database::table('announcements')
            . "` WHERE status = 'published' AND deleted_at IS NULL ORDER BY published_at DESC LIMIT 6"
        );
        foreach ($announcementItems as &$row) {
            $row['__source'] = 'announcements';
        }

        $items = array_merge($newsItems, $announcementItems);
        usort($items, function ($a, $b) {
            return strcmp((string) $b['published_at'], (string) $a['published_at']);
        });
        $items = array_slice($items, 0, 6);

        $newsIds = array_column(array_filter($items, function ($i) { return $i['__source'] === 'news'; }), 'id');
        $announcementIds = array_column(array_filter($items, function ($i) { return $i['__source'] === 'announcements'; }), 'id');
        $newsTranslations = ContentRepo::translationsFor('news_translations', 'news_id', $newsIds, $locale);
        $announcementTranslations = ContentRepo::translationsFor('announcement_translations', 'announcement_id', $announcementIds, $locale);

        $cards = '';
        foreach ($items as $item) {
            $isNews = $item['__source'] === 'news';
            $tr = $isNews ? ($newsTranslations[$item['id']] ?? []) : ($announcementTranslations[$item['id']] ?? []);
            $basePath = $isNews ? '/news/' : '/announcements/';
            $href = self::esc(Seo::localizedPath($locale, $basePath . $item['slug']));
            $img = $item['cover_media_id'] ? ContentRepo::mediaUrl($item['cover_media_id']) : null;
            $cards .= self::card(
                $href,
                $img,
                self::esc($tr['title'] ?? ''),
                self::esc(self::excerpt($tr['short_description'] ?? ($tr['content'] ?? ''))),
                self::formatDate($item['published_at'], $locale),
                self::esc(I18n::t('read_more', $locale))
            );
        }
        if ($cards === '') {
            $cards = '<p class="empty-state">' . self::esc(I18n::t('no_items', $locale)) . '</p>';
        }
        $viewAllHref = self::esc(Seo::localizedPath($locale, '/news'));
        $viewAllLabel = self::esc(I18n::t('view_all', $locale));
        $subtitleHtml = $subtitle !== '' ? '<p class="section-subtitle">' . $subtitle . '</p>' : '';

        $sectionLabel = self::esc(I18n::t('section_news', $locale));
        return <<<HTML
<section class="section section-surface section-news">
  <div class="container reveal">
    <div class="section-head">
      <span class="eyebrow">{$sectionLabel}</span>
      <h2 class="section-title-lg">{$title}</h2>
      {$subtitleHtml}
    </div>
    <div class="card-grid">{$cards}</div>
    <div style="text-align:center;margin-top:36px"><a class="btn btn-ghost" href="{$viewAllHref}">{$viewAllLabel}</a></div>
  </div>
</section>
HTML;
    }

    private static function renderHomeBlogSection($title, $subtitle, $locale)
    {
        $title = $title !== '' ? $title : self::esc(I18n::t('section_blog', $locale));
        $items = Database::fetchAll(
            'SELECT * FROM `' . Database::table('blog_articles')
            . "` WHERE status = 'published' AND deleted_at IS NULL ORDER BY publish_at DESC LIMIT 6"
        );
        $ids = array_column($items, 'id');
        $translations = ContentRepo::translationsFor('blog_article_translations', 'article_id', $ids, $locale);

        $cards = '';
        foreach ($items as $item) {
            $tr = $translations[$item['id']] ?? [];
            $href = self::esc(Seo::localizedPath($locale, '/blog/' . $item['slug']));
            $img = $item['cover_media_id'] ? ContentRepo::mediaUrl($item['cover_media_id']) : null;
            $cards .= self::card(
                $href,
                $img,
                self::esc($tr['title'] ?? ''),
                self::esc(self::excerpt($tr['excerpt'] ?? ($tr['content'] ?? ''))),
                self::formatDate($item['publish_at'], $locale),
                self::esc(I18n::t('read_more', $locale))
            );
        }
        if ($cards === '') {
            $cards = '<p class="empty-state">' . self::esc(I18n::t('no_items', $locale)) . '</p>';
        }
        $viewAllHref = self::esc(Seo::localizedPath($locale, '/blog'));
        $viewAllLabel = self::esc(I18n::t('view_all', $locale));
        $subtitleHtml = $subtitle !== '' ? '<p class="section-subtitle">' . $subtitle . '</p>' : '';

        $sectionLabel = self::esc(I18n::t('section_blog', $locale));
        return <<<HTML
<section class="section section-tint section-blog">
  <div class="container reveal">
    <div class="section-head">
      <span class="eyebrow">{$sectionLabel}</span>
      <h2 class="section-title-lg">{$title}</h2>
      {$subtitleHtml}
    </div>
    <div class="card-grid">{$cards}</div>
    <div style="text-align:center;margin-top:36px"><a class="btn btn-ghost" href="{$viewAllHref}">{$viewAllLabel}</a></div>
  </div>
</section>
HTML;
    }

    private static function renderHomeGallerySection($title, $subtitle, $locale)
    {
        $title = $title !== '' ? $title : self::esc(I18n::t('section_gallery', $locale));
        $items = Database::fetchAll(
            'SELECT * FROM `' . Database::table('gallery_items')
            . "` WHERE status = 'published' AND deleted_at IS NULL ORDER BY sort_order ASC, created_at DESC LIMIT 6"
        );

        $tiles = '';
        foreach ($items as $item) {
            $imgId = $item['media_type'] === 'image' ? $item['media_file_id'] : $item['cover_image_media_id'];
            $img = $imgId ? ContentRepo::mediaUrl($imgId) : null;
            $imgHtml = $img
                ? '<img src="' . self::esc($img) . '" alt="' . self::esc($item['title']) . '" loading="lazy">'
                : '<div class="gallery-tile-placeholder" aria-hidden="true"></div>';
            $tiles .= '<div class="gallery-tile">' . $imgHtml . '<span class="gallery-tile-title">' . self::esc($item['title']) . '</span></div>';
        }
        if ($tiles === '') {
            $tiles = '<p class="empty-state">' . self::esc(I18n::t('no_items', $locale)) . '</p>';
        }
        $viewAllHref = self::esc(Seo::localizedPath($locale, '/gallery'));
        $viewAllLabel = self::esc(I18n::t('view_all', $locale));
        $subtitleHtml = $subtitle !== '' ? '<p class="section-subtitle">' . $subtitle . '</p>' : '';

        $sectionLabel = self::esc(I18n::t('section_gallery', $locale));
        return <<<HTML
<section class="section section-surface section-gallery">
  <div class="container reveal">
    <div class="section-head">
      <span class="eyebrow">{$sectionLabel}</span>
      <h2 class="section-title-lg">{$title}</h2>
      {$subtitleHtml}
    </div>
    <div class="gallery-grid">{$tiles}</div>
    <div style="text-align:center;margin-top:36px"><a class="btn btn-ghost" href="{$viewAllHref}">{$viewAllLabel}</a></div>
  </div>
</section>
HTML;
    }

    private static function renderHomeContactSection($title, $subtitle, $body, $locale)
    {
        $title = $title !== '' ? $title : self::esc(I18n::t('section_contact', $locale));
        $contactHtml = self::contactInfoBlock($locale);
        $subtitleHtml = $subtitle !== '' ? '<p class="section-subtitle">' . $subtitle . '</p>' : '';
        return <<<HTML
<section class="section section-contact">
  <div class="container">
    <h2 class="section-title">{$title}</h2>
    {$subtitleHtml}
    <div class="rich-content">{$body}</div>
    {$contactHtml}
  </div>
</section>
HTML;
    }

    // ------------------------------------------------------------------
    // News
    // ------------------------------------------------------------------

    public static function newsList($locale, $page = 1)
    {
        $perPage = 9;
        $qb = QueryBuilder::make(Database::table('news'))
            ->where('status', 'published')
            ->orderBy('published_at', 'desc');
        $result = $qb->paginate($page, $perPage);
        $items = $result['items'];
        $ids = array_column($items, 'id');
        $translations = ContentRepo::translationsFor('news_translations', 'news_id', $ids, $locale);

        $cards = '';
        foreach ($items as $item) {
            $tr = $translations[$item['id']] ?? [];
            $href = self::esc(Seo::localizedPath($locale, '/news/' . $item['slug']));
            $img = $item['cover_media_id'] ? ContentRepo::mediaUrl($item['cover_media_id']) : null;
            $cards .= self::card(
                $href,
                $img,
                self::esc($tr['title'] ?? ''),
                self::esc(self::excerpt($tr['short_description'] ?? ($tr['content'] ?? ''))),
                self::formatDate($item['published_at'], $locale),
                self::esc(I18n::t('read_more', $locale))
            );
        }
        if ($cards === '') {
            $cards = '<p class="empty-state">' . self::esc(I18n::t('no_items', $locale)) . '</p>';
        }

        $pagination = self::pagination($locale, '/news', $result['meta']['page'], $result['meta']['total_pages']);
        $pageTitle = self::esc(I18n::t('nav_news', $locale));

        $content = <<<HTML
<section class="section page-header">
  <div class="container"><h1 class="page-title">{$pageTitle}</h1></div>
</section>
<section class="section">
  <div class="container">
    <div class="card-grid">{$cards}</div>
    {$pagination}
  </div>
</section>
HTML;

        $seo = Seo::build([
            'locale' => $locale,
            'path' => '/news',
            'scope' => 'global',
            'title' => I18n::t('nav_news', $locale) . ' | ' . I18n::t('site_name', $locale),
        ]);

        return Layout::render($locale, $seo, $content, 'news');
    }

    public static function newsDetail($locale, $slug)
    {
        $item = Database::fetchOne(
            'SELECT * FROM `' . Database::table('news')
            . "` WHERE slug = :slug AND status = 'published' AND deleted_at IS NULL LIMIT 1",
            ['slug' => $slug]
        );
        if (!$item) {
            return null;
        }
        $tr = ContentRepo::translation('news_translations', 'news_id', $item['id'], $locale);
        if (!$tr) {
            return null;
        }
        $img = $item['cover_media_id'] ? ContentRepo::mediaUrl($item['cover_media_id']) : null;
        $title = self::esc($tr['title'] ?? '');
        $date = self::formatDate($item['published_at'], $locale);
        $imgHtml = $img ? '<div class="detail-cover"><img src="' . self::esc($img) . '" alt="' . $title . '"></div>' : '';
        $publishedLabel = self::esc(I18n::t('published_at', $locale));

        $content = <<<HTML
<article class="section detail">
  <div class="container detail-container">
    <h1 class="detail-title">{$title}</h1>
    <p class="detail-meta">{$publishedLabel}: <time>{$date}</time></p>
    {$imgHtml}
    <div class="rich-content detail-content">{$tr['content']}</div>
  </div>
</article>
HTML;

        $seo = Seo::build([
            'locale' => $locale,
            'path' => '/news/' . $item['slug'],
            'scope' => 'global',
            'title' => $tr['meta_title'] ?? $tr['title'],
            'description' => $tr['meta_description'] ?? self::excerpt($tr['short_description'] ?? $tr['content']),
            'image' => $img,
            'type' => 'article',
        ]);

        return Layout::render($locale, $seo, $content, 'news');
    }

    // ------------------------------------------------------------------
    // Announcements
    // ------------------------------------------------------------------

    public static function announcementsList($locale, $page = 1)
    {
        $perPage = 9;
        $qb = QueryBuilder::make(Database::table('announcements'))
            ->where('status', 'published')
            ->orderBy('published_at', 'desc');
        $result = $qb->paginate($page, $perPage);
        $items = $result['items'];
        $ids = array_column($items, 'id');
        $translations = ContentRepo::translationsFor('announcement_translations', 'announcement_id', $ids, $locale);

        $cards = '';
        foreach ($items as $item) {
            $tr = $translations[$item['id']] ?? [];
            $href = self::esc(Seo::localizedPath($locale, '/announcements/' . $item['slug']));
            $img = $item['cover_media_id'] ? ContentRepo::mediaUrl($item['cover_media_id']) : null;
            $cards .= self::card(
                $href,
                $img,
                self::esc($tr['title'] ?? ''),
                self::esc(self::excerpt($tr['short_description'] ?? ($tr['content'] ?? ''))),
                self::formatDate($item['published_at'], $locale),
                self::esc(I18n::t('read_more', $locale))
            );
        }
        if ($cards === '') {
            $cards = '<p class="empty-state">' . self::esc(I18n::t('no_items', $locale)) . '</p>';
        }

        $pagination = self::pagination($locale, '/announcements', $result['meta']['page'], $result['meta']['total_pages']);
        $pageTitle = self::esc(I18n::t('nav_announcements', $locale));

        $content = <<<HTML
<section class="section page-header">
  <div class="container"><h1 class="page-title">{$pageTitle}</h1></div>
</section>
<section class="section">
  <div class="container">
    <div class="card-grid">{$cards}</div>
    {$pagination}
  </div>
</section>
HTML;

        $seo = Seo::build([
            'locale' => $locale,
            'path' => '/announcements',
            'scope' => 'global',
            'title' => I18n::t('nav_announcements', $locale) . ' | ' . I18n::t('site_name', $locale),
        ]);

        return Layout::render($locale, $seo, $content, 'announcements');
    }

    public static function announcementDetail($locale, $slug)
    {
        $item = Database::fetchOne(
            'SELECT * FROM `' . Database::table('announcements')
            . "` WHERE slug = :slug AND status = 'published' AND deleted_at IS NULL LIMIT 1",
            ['slug' => $slug]
        );
        if (!$item) {
            return null;
        }
        $tr = ContentRepo::translation('announcement_translations', 'announcement_id', $item['id'], $locale);
        if (!$tr) {
            return null;
        }
        $img = $item['cover_media_id'] ? ContentRepo::mediaUrl($item['cover_media_id']) : null;
        $title = self::esc($tr['title'] ?? '');
        $date = self::formatDate($item['published_at'], $locale);
        $imgHtml = $img ? '<div class="detail-cover"><img src="' . self::esc($img) . '" alt="' . $title . '"></div>' : '';
        $publishedLabel = self::esc(I18n::t('published_at', $locale));

        $content = <<<HTML
<article class="section detail">
  <div class="container detail-container">
    <h1 class="detail-title">{$title}</h1>
    <p class="detail-meta">{$publishedLabel}: <time>{$date}</time></p>
    {$imgHtml}
    <div class="rich-content detail-content">{$tr['content']}</div>
  </div>
</article>
HTML;

        $seo = Seo::build([
            'locale' => $locale,
            'path' => '/announcements/' . $item['slug'],
            'scope' => 'global',
            'title' => $tr['meta_title'] ?? $tr['title'],
            'description' => $tr['meta_description'] ?? self::excerpt($tr['short_description'] ?? $tr['content']),
            'image' => $img,
            'type' => 'article',
        ]);

        return Layout::render($locale, $seo, $content, 'announcements');
    }

    // ------------------------------------------------------------------
    // Blog
    // ------------------------------------------------------------------

    public static function blogList($locale, $page = 1, $categorySlug = null)
    {
        $perPage = 9;
        $qb = QueryBuilder::make(Database::table('blog_articles'))
            ->where('status', 'published');

        $categoryId = null;
        if ($categorySlug) {
            $cat = Database::fetchOne(
                'SELECT * FROM `' . Database::table('blog_categories') . '` WHERE slug = :s AND deleted_at IS NULL LIMIT 1',
                ['s' => $categorySlug]
            );
            if ($cat) {
                $categoryId = $cat['id'];
                $qb->where('category_id', $categoryId);
            }
        }

        $result = $qb->orderBy('publish_at', 'desc')->paginate($page, $perPage);
        $items = $result['items'];
        $ids = array_column($items, 'id');
        $translations = ContentRepo::translationsFor('blog_article_translations', 'article_id', $ids, $locale);

        $cards = '';
        foreach ($items as $item) {
            $tr = $translations[$item['id']] ?? [];
            $href = self::esc(Seo::localizedPath($locale, '/blog/' . $item['slug']));
            $img = $item['cover_media_id'] ? ContentRepo::mediaUrl($item['cover_media_id']) : null;
            $cards .= self::card(
                $href,
                $img,
                self::esc($tr['title'] ?? ''),
                self::esc(self::excerpt($tr['excerpt'] ?? ($tr['content'] ?? ''))),
                self::formatDate($item['publish_at'], $locale),
                self::esc(I18n::t('read_more', $locale))
            );
        }
        if ($cards === '') {
            $cards = '<p class="empty-state">' . self::esc(I18n::t('no_items', $locale)) . '</p>';
        }

        $categoriesHtml = self::blogCategoryFilter($locale, $categorySlug);

        $pagination = self::pagination($locale, '/blog', $result['meta']['page'], $result['meta']['total_pages'], $categorySlug);
        $pageTitle = self::esc(I18n::t('nav_blog', $locale));

        $content = <<<HTML
<section class="section page-header">
  <div class="container"><h1 class="page-title">{$pageTitle}</h1></div>
</section>
<section class="section">
  <div class="container">
    {$categoriesHtml}
    <div class="card-grid">{$cards}</div>
    {$pagination}
  </div>
</section>
HTML;

        $seo = Seo::build([
            'locale' => $locale,
            'path' => '/blog',
            'scope' => 'blog_default',
            'title' => I18n::t('nav_blog', $locale) . ' | ' . I18n::t('site_name', $locale),
        ]);

        return Layout::render($locale, $seo, $content, 'blog');
    }

    private static function blogCategoryFilter($locale, $activeSlug)
    {
        $categories = Database::fetchAll(
            'SELECT * FROM `' . Database::table('blog_categories')
            . "` WHERE status = 'active' AND deleted_at IS NULL ORDER BY sort_order ASC"
        );
        if (empty($categories)) {
            return '';
        }
        $ids = array_column($categories, 'id');
        $translations = ContentRepo::translationsFor('blog_category_translations', 'category_id', $ids, $locale);

        $allHref = self::esc(Seo::localizedPath($locale, '/blog'));
        $allLabel = self::esc(I18n::t('all_categories', $locale));
        $allClass = $activeSlug ? '' : ' is-active';
        $html = '<div class="category-filter"><a class="chip' . $allClass . '" href="' . $allHref . '">' . $allLabel . '</a>';
        foreach ($categories as $cat) {
            $tr = $translations[$cat['id']] ?? [];
            $name = self::esc($tr['name'] ?? $cat['slug']);
            $href = self::esc(Seo::localizedPath($locale, '/blog') . '?category=' . rawurlencode($cat['slug']));
            $class = $activeSlug === $cat['slug'] ? ' is-active' : '';
            $html .= '<a class="chip' . $class . '" href="' . $href . '">' . $name . '</a>';
        }
        $html .= '</div>';
        return $html;
    }

    public static function blogDetail($locale, $slug)
    {
        $item = Database::fetchOne(
            'SELECT * FROM `' . Database::table('blog_articles')
            . "` WHERE slug = :slug AND status = 'published' AND deleted_at IS NULL LIMIT 1",
            ['slug' => $slug]
        );
        if (!$item) {
            return null;
        }
        $tr = ContentRepo::translation('blog_article_translations', 'article_id', $item['id'], $locale);
        if (!$tr) {
            return null;
        }

        $img = $item['cover_media_id'] ? ContentRepo::mediaUrl($item['cover_media_id']) : null;
        $title = self::esc($tr['title'] ?? '');
        $date = self::formatDate($item['publish_at'], $locale);
        $imgHtml = $img ? '<div class="detail-cover"><img src="' . self::esc($img) . '" alt="' . $title . '"></div>' : '';
        $publishedLabel = self::esc(I18n::t('published_at', $locale));

        $categoryHtml = '';
        if ($item['category_id']) {
            $cat = Database::fetchOne(
                'SELECT * FROM `' . Database::table('blog_categories') . '` WHERE id = :id LIMIT 1',
                ['id' => $item['category_id']]
            );
            if ($cat) {
                $catTr = ContentRepo::translation('blog_category_translations', 'category_id', $cat['id'], $locale);
                if ($catTr) {
                    $categoryHtml = '<span class="detail-category">' . self::esc(I18n::t('category', $locale)) . ': '
                        . self::esc($catTr['name']) . '</span>';
                }
            }
        }

        $authorName = null;
        if (!empty($item['author_id'])) {
            $author = Database::fetchOne(
                'SELECT first_name, last_name FROM `' . Database::table('users') . '` WHERE id = :id LIMIT 1',
                ['id' => $item['author_id']]
            );
            if ($author) {
                $authorName = trim($author['first_name'] . ' ' . $author['last_name']);
            }
        }

        $content = <<<HTML
<article class="section detail">
  <div class="container detail-container">
    <h1 class="detail-title">{$title}</h1>
    <p class="detail-meta">{$publishedLabel}: <time>{$date}</time> {$categoryHtml}</p>
    {$imgHtml}
    <div class="rich-content detail-content">{$tr['content']}</div>
  </div>
</article>
HTML;

        $jsonld = Seo::articleJsonLd(
            $tr['title'],
            $img,
            $item['publish_at'],
            $authorName,
            $locale,
            '/blog/' . $item['slug']
        );

        $seo = Seo::build([
            'locale' => $locale,
            'path' => '/blog/' . $item['slug'],
            'scope' => 'blog_default',
            'title' => $tr['meta_title'] ?? $tr['og_title'] ?? $tr['title'],
            'description' => $tr['meta_description'] ?? $tr['og_description'] ?? self::excerpt($tr['excerpt'] ?? $tr['content']),
            'image' => $img,
            'type' => 'article',
            'jsonld' => $jsonld,
        ]);

        return Layout::render($locale, $seo, $content, 'blog');
    }

    // ------------------------------------------------------------------
    // Gallery
    // ------------------------------------------------------------------

    public static function gallery($locale)
    {
        $items = Database::fetchAll(
            'SELECT * FROM `' . Database::table('gallery_items')
            . "` WHERE status = 'published' AND deleted_at IS NULL ORDER BY sort_order ASC, created_at DESC"
        );

        $tiles = '';
        foreach ($items as $item) {
            $tiles .= self::galleryTile($item);
        }
        if ($tiles === '') {
            $tiles = '<p class="empty-state">' . self::esc(I18n::t('no_items', $locale)) . '</p>';
        }

        $pageTitle = self::esc(I18n::t('nav_gallery', $locale));
        $content = <<<HTML
<section class="section page-header">
  <div class="container"><h1 class="page-title">{$pageTitle}</h1></div>
</section>
<section class="section">
  <div class="container">
    <div class="gallery-grid gallery-grid-full">{$tiles}</div>
  </div>
</section>
HTML;

        $seo = Seo::build([
            'locale' => $locale,
            'path' => '/gallery',
            'scope' => 'global',
            'title' => I18n::t('nav_gallery', $locale) . ' | ' . I18n::t('site_name', $locale),
        ]);

        return Layout::render($locale, $seo, $content, 'gallery');
    }

    private static function galleryTile(array $item)
    {
        $title = self::esc($item['title']);
        $desc = self::esc(self::excerpt($item['description'] ?? '', 120));

        if ($item['media_type'] === 'image') {
            $img = ContentRepo::mediaUrl($item['media_file_id']);
            $media = $img
                ? '<img src="' . self::esc($img) . '" alt="' . $title . '" loading="lazy">'
                : '<div class="gallery-tile-placeholder" aria-hidden="true"></div>';
        } elseif ($item['media_type'] === 'video_upload') {
            $video = ContentRepo::mediaUrl($item['media_file_id']);
            $media = $video
                ? '<video controls preload="none" src="' . self::esc($video) . '"></video>'
                : '<div class="gallery-tile-placeholder" aria-hidden="true"></div>';
        } else {
            $media = self::externalVideoEmbed($item['external_url'], $title);
        }

        return <<<HTML
<figure class="gallery-tile gallery-tile-full">
  <div class="gallery-media">{$media}</div>
  <figcaption>
    <span class="gallery-tile-title">{$title}</span>
    <span class="gallery-tile-desc">{$desc}</span>
  </figcaption>
</figure>
HTML;
    }

    private static function externalVideoEmbed($url, $title)
    {
        if (!$url) {
            return '<div class="gallery-tile-placeholder" aria-hidden="true"></div>';
        }
        $escUrl = self::esc($url);

        // یوتیوب
        if (preg_match('#(?:youtube\.com/watch\?v=|youtu\.be/|youtube\.com/embed/)([A-Za-z0-9_\-]+)#', $url, $m)) {
            $embedUrl = self::esc('https://www.youtube.com/embed/' . $m[1]);
            return '<iframe src="' . $embedUrl . '" title="' . self::esc($title) . '" loading="lazy" allowfullscreen frameborder="0"></iframe>';
        }

        // آپارات
        if (preg_match('#aparat\.com/(?:v/|video/embed/videohash/)([A-Za-z0-9]+)#', $url, $m)) {
            $embedUrl = self::esc('https://www.aparat.com/video/embed/videohash/' . $m[1] . '/vt/frame');
            return '<iframe src="' . $embedUrl . '" title="' . self::esc($title) . '" loading="lazy" allowfullscreen frameborder="0"></iframe>';
        }
        if (strpos($url, 'aparat.com/video/embed') !== false) {
            return '<iframe src="' . $escUrl . '" title="' . self::esc($title) . '" loading="lazy" allowfullscreen frameborder="0"></iframe>';
        }

        // سایر لینک‌ها: فقط لینک ساده
        return '<a class="external-video-link" href="' . $escUrl . '" target="_blank" rel="noopener noreferrer">' . $escUrl . '</a>';
    }

    // ------------------------------------------------------------------
    // Static pages: about / contact
    // ------------------------------------------------------------------

    public static function staticPage($locale, $slug, $navKey)
    {
        $page = ContentRepo::staticPageBySlug($slug);
        if (!$page) {
            return null;
        }
        $tr = ContentRepo::translation('static_page_translations', 'page_id', $page['id'], $locale);
        if (!$tr) {
            return null;
        }

        $title = self::esc($tr['title'] ?? '');
        $extra = $slug === 'contact' ? self::contactInfoBlock($locale) : '';

        $content = <<<HTML
<section class="section page-header">
  <div class="container"><h1 class="page-title">{$title}</h1></div>
</section>
<section class="section">
  <div class="container detail-container">
    <div class="rich-content">{$tr['content']}</div>
    {$extra}
  </div>
</section>
HTML;

        $seo = Seo::build([
            'locale' => $locale,
            'path' => '/' . $slug,
            'scope' => 'global',
            'title' => $tr['meta_title'] ?? $tr['title'],
            'description' => $tr['meta_description'] ?? self::excerpt($tr['content'] ?? ''),
        ]);

        return Layout::render($locale, $seo, $content, $navKey);
    }

    private static function contactInfoBlock($locale)
    {
        $settings = ContentRepo::siteSettings([
            'org_phone', 'org_email', 'org_address',
            'social_instagram', 'social_telegram', 'social_x', 'social_whatsapp', 'social_youtube', 'social_aparat',
        ]);
        if (empty($settings)) {
            return '';
        }

        $rows = '';
        if (!empty($settings['org_phone'])) {
            $rows .= '<li><strong>' . self::esc(I18n::t('contact_phone', $locale)) . ':</strong> '
                . '<a href="tel:' . self::esc($settings['org_phone']) . '">' . self::esc($settings['org_phone']) . '</a></li>';
        }
        if (!empty($settings['org_email'])) {
            $rows .= '<li><strong>' . self::esc(I18n::t('contact_email', $locale)) . ':</strong> '
                . '<a href="mailto:' . self::esc($settings['org_email']) . '">' . self::esc($settings['org_email']) . '</a></li>';
        }
        if (!empty($settings['org_address'])) {
            $rows .= '<li><strong>' . self::esc(I18n::t('contact_address', $locale)) . ':</strong> '
                . self::esc($settings['org_address']) . '</li>';
        }
        if ($rows === '') {
            $rows = null;
        }

        $socialLabels = [
            'social_instagram' => 'Instagram', 'social_telegram' => 'Telegram', 'social_x' => 'X',
            'social_whatsapp' => 'WhatsApp', 'social_youtube' => 'YouTube', 'social_aparat' => 'Aparat',
        ];
        $socialLinks = '';
        foreach ($socialLabels as $key => $label) {
            if (!empty($settings[$key])) {
                $socialLinks .= '<a class="social-link" href="' . self::esc($settings[$key]) . '" target="_blank" rel="noopener noreferrer">' . self::esc($label) . '</a>';
            }
        }

        if ($rows === null && $socialLinks === '') {
            return '';
        }

        $infoTitle = self::esc(I18n::t('contact_info', $locale));
        $socialTitle = self::esc(I18n::t('contact_social', $locale));

        $rowsHtml = $rows !== null ? '<ul class="contact-info-list">' . $rows . '</ul>' : '';
        $socialHtml = $socialLinks !== '' ? '<div class="contact-social"><h3>' . $socialTitle . '</h3><div class="social-links">' . $socialLinks . '</div></div>' : '';

        return <<<HTML
<div class="contact-info-block">
  <h2>{$infoTitle}</h2>
  {$rowsHtml}
  {$socialHtml}
</div>
HTML;
    }

    // ------------------------------------------------------------------
    // Shared: pagination
    // ------------------------------------------------------------------

    private static function pagination($locale, $basePath, $currentPage, $totalPages, $categorySlug = null)
    {
        if ($totalPages <= 1) {
            return '';
        }
        $prevLabel = self::esc(I18n::t('page_prev', $locale));
        $nextLabel = self::esc(I18n::t('page_next', $locale));

        $makeHref = function ($page) use ($locale, $basePath, $categorySlug) {
            $path = Seo::localizedPath($locale, $basePath);
            $sep = strpos($path, '?') !== false ? '&' : '?';
            $qs = 'page=' . $page;
            if ($categorySlug) {
                $qs = 'category=' . rawurlencode($categorySlug) . '&' . $qs;
            }
            return self::esc($path . $sep . $qs);
        };

        $html = '<nav class="pagination" aria-label="pagination">';
        if ($currentPage > 1) {
            $html .= '<a class="page-link" href="' . $makeHref($currentPage - 1) . '">' . $prevLabel . '</a>';
        }
        for ($p = 1; $p <= $totalPages; $p++) {
            $class = $p === $currentPage ? ' is-active' : '';
            $html .= '<a class="page-link' . $class . '" href="' . $makeHref($p) . '">' . $p . '</a>';
        }
        if ($currentPage < $totalPages) {
            $html .= '<a class="page-link" href="' . $makeHref($currentPage + 1) . '">' . $nextLabel . '</a>';
        }
        $html .= '</nav>';
        return $html;
    }

    // ------------------------------------------------------------------
    // 404
    // ------------------------------------------------------------------

    public static function notFound($locale)
    {
        $seo = Seo::build([
            'locale' => $locale,
            'path' => '/404',
            'scope' => 'global',
            'title' => I18n::t('not_found_title', $locale) . ' | ' . I18n::t('site_name', $locale),
        ]);
        return Layout::render($locale, $seo, Layout::notFoundPage($locale), '');
    }
}
