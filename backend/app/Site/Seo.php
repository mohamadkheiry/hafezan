<?php

namespace App\Site;

use App\Site\ContentRepo;

/**
 * ساخت متادیتای SEO (title/description/canonical/OG/hreflang/JSON-LD)
 * با fallback به seo_settings (scope: global/homepage/blog_default/...).
 */
class Seo
{
    /**
     * @param array $opts [
     *   'locale' => 'fa', 'path' => '/blog/xyz' (بدون پیشوند زبان، با / شروع شود),
     *   'title' => override عنوان محتوا یا null,
     *   'description' => override توضیحات یا null,
     *   'image' => URL تصویر یا null,
     *   'scope' => 'global'|'homepage'|'blog_default'|...,
     *   'type' => 'website'|'article',
     *   'jsonld' => آرایه اضافه برای JSON-LD یا null
     * ]
     */
    public static function build(array $opts)
    {
        $locale = $opts['locale'] ?? 'fa';
        $path = $opts['path'] ?? '/';
        $scope = $opts['scope'] ?? 'global';

        $seoRow = ContentRepo::seoSettings($scope);
        if (!$seoRow && $scope !== 'global') {
            $seoRow = ContentRepo::seoSettings('global');
        }

        $siteName = I18n::t('site_name', $locale);

        $title = $opts['title'] ?? null;
        if (!$title && $seoRow && !empty($seoRow['meta_title_template'])) {
            $title = str_replace('%title%', $siteName, $seoRow['meta_title_template']);
        }
        if (!$title) {
            $title = $siteName;
        }

        $description = $opts['description'] ?? null;
        if (!$description && $seoRow) {
            $description = $seoRow['meta_description'] ?? null;
        }
        if (!$description) {
            $description = $siteName;
        }

        $image = $opts['image'] ?? null;
        if (!$image && $seoRow && !empty($seoRow['og_image_media_id'])) {
            $image = ContentRepo::mediaUrl($seoRow['og_image_media_id']);
        }

        $baseUrl = self::baseUrl();
        $canonical = $baseUrl . self::localizedPath($locale, $path);

        $hreflangs = [];
        foreach (['fa', 'en', 'ar'] as $loc) {
            $hreflangs[$loc] = $baseUrl . self::localizedPath($loc, $path);
        }

        return [
            'title' => $title,
            'description' => $description,
            'image' => $image,
            'canonical' => $canonical,
            'hreflangs' => $hreflangs,
            'type' => $opts['type'] ?? 'website',
            'jsonld' => $opts['jsonld'] ?? null,
        ];
    }

    public static function baseUrl()
    {
        $cfg = function_exists('app_config') ? app_config() : null;
        $base = $cfg['app']['base_url'] ?? '';
        return rtrim($base, '/');
    }

    /** مسیر مطلق را با پیشوند زبان مناسب برمی‌گرداند (fa بدون پیشوند). */
    public static function localizedPath($locale, $path)
    {
        $path = '/' . ltrim($path, '/');
        if ($path === '/') {
            $path = '';
        }
        if ($locale === 'fa' || !in_array($locale, ['en', 'ar'], true)) {
            return $path === '' ? '/' : $path;
        }
        return '/' . $locale . $path;
    }

    public static function renderHead(array $seo, $locale)
    {
        $html = '';
        $html .= '<title>' . htmlspecialchars($seo['title']) . "</title>\n";
        $html .= '<meta name="description" content="' . htmlspecialchars($seo['description']) . "\">\n";
        $html .= '<link rel="canonical" href="' . htmlspecialchars($seo['canonical']) . "\">\n";

        foreach ($seo['hreflangs'] as $loc => $url) {
            $html .= '<link rel="alternate" hreflang="' . htmlspecialchars($loc) . '" href="' . htmlspecialchars($url) . "\">\n";
        }
        $html .= '<link rel="alternate" hreflang="x-default" href="' . htmlspecialchars($seo['hreflangs']['fa']) . "\">\n";

        $html .= '<meta property="og:title" content="' . htmlspecialchars($seo['title']) . "\">\n";
        $html .= '<meta property="og:description" content="' . htmlspecialchars($seo['description']) . "\">\n";
        $html .= '<meta property="og:type" content="' . htmlspecialchars($seo['type']) . "\">\n";
        $html .= '<meta property="og:url" content="' . htmlspecialchars($seo['canonical']) . "\">\n";
        if (!empty($seo['image'])) {
            $html .= '<meta property="og:image" content="' . htmlspecialchars($seo['image']) . "\">\n";
        }
        $html .= '<meta name="twitter:card" content="' . (!empty($seo['image']) ? 'summary_large_image' : 'summary') . "\">\n";

        if (!empty($seo['jsonld'])) {
            $html .= '<script type="application/ld+json">'
                . json_encode($seo['jsonld'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                . "</script>\n";
        }

        return $html;
    }

    public static function organizationJsonLd($locale)
    {
        $settings = ContentRepo::siteSettings(['org_phone', 'org_email', 'org_address', 'org_logo_url']);
        $data = [
            '@context' => 'https://schema.org',
            '@type' => 'Organization',
            'name' => I18n::t('site_name', $locale),
            'url' => self::baseUrl() . self::localizedPath($locale, '/'),
        ];
        if (!empty($settings['org_logo_url'])) {
            $data['logo'] = $settings['org_logo_url'];
        }
        if (!empty($settings['org_phone']) || !empty($settings['org_email']) || !empty($settings['org_address'])) {
            $contact = ['@type' => 'ContactPoint'];
            if (!empty($settings['org_phone'])) {
                $contact['telephone'] = $settings['org_phone'];
            }
            if (!empty($settings['org_email'])) {
                $contact['email'] = $settings['org_email'];
            }
            $data['contactPoint'] = [$contact];
        }
        if (!empty($settings['org_address'])) {
            $data['address'] = $settings['org_address'];
        }
        return $data;
    }

    public static function articleJsonLd($title, $imageUrl, $publishedAt, $authorName, $locale, $path)
    {
        $data = [
            '@context' => 'https://schema.org',
            '@type' => 'Article',
            'headline' => $title,
            'mainEntityOfPage' => self::baseUrl() . self::localizedPath($locale, $path),
            'datePublished' => $publishedAt ? date('c', strtotime($publishedAt)) : null,
        ];
        if ($imageUrl) {
            $data['image'] = [$imageUrl];
        }
        if ($authorName) {
            $data['author'] = ['@type' => 'Person', 'name' => $authorName];
        }
        return array_filter($data, function ($v) {
            return $v !== null;
        });
    }
}
