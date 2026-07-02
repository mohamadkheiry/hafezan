<?php

namespace App\Site;

/**
 * قالب مشترک صفحات (header/nav/footer) + تزریق تگ‌های SEO.
 * فقط HTML خام برمی‌گرداند - خروج/echo نهایی در routes/web.php انجام می‌شود.
 */
class Layout
{
    /**
     * @param string $locale fa|en|ar
     * @param array $seo خروجی Seo::build()
     * @param string $content بدنه HTML صفحه (از قبل escape‌شده در جای لازم)
     * @param array $activeNav کلید منوی فعال برای هایلایت، مثل 'news'
     */
    public static function render($locale, array $seo, $content, $activeNav = '')
    {
        $dir = I18n::dir($locale);
        $lang = $locale;
        $head = Seo::renderHead($seo, $locale);
        $nav = self::nav($locale, $activeNav);
        $langSwitcher = self::langSwitcher($locale);
        $footer = self::footer($locale);
        $assetsUrl = self::assetUrl();
        $jsUrl = self::jsUrl();
        $homeHref = htmlspecialchars(Seo::localizedPath($locale, '/'));
        $menuLabel = htmlspecialchars(I18n::t('menu_toggle', $locale));

        $siteName = htmlspecialchars(I18n::t('site_name', $locale));

        $logoUrl = ContentRepo::mediaUrl(ContentRepo::siteSetting('org_logo_media_id'));
        $brandMark = $logoUrl
            ? '<img class="brand-logo" src="' . htmlspecialchars($logoUrl) . '" alt="' . $siteName . '">'
            : '<svg viewBox="0 0 48 48" width="34" height="34"><path d="M24 3 L44 15 V33 L24 45 L4 33 V15 Z" fill="none" stroke="#d4af37" stroke-width="2"/><circle cx="24" cy="24" r="9" fill="#d4af37"/></svg>';

        $faviconUrl = ContentRepo::mediaUrl(ContentRepo::siteSetting('org_favicon_media_id'));
        $faviconTag = $faviconUrl ? '<link rel="icon" href="' . htmlspecialchars($faviconUrl) . '">' : '';

        $loginLabel = htmlspecialchars(I18n::t('login', $locale));
        $themeTag = Theme::styleTag($locale);

        return <<<HTML
<!doctype html>
<html lang="{$lang}" dir="{$dir}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
{$head}
{$faviconTag}
<link rel="stylesheet" href="{$assetsUrl}">
{$themeTag}
</head>
<body>
<header class="site-header">
  <div class="container header-inner">
    <a class="brand" href="{$homeHref}">
      <span class="brand-mark" aria-hidden="true">
        {$brandMark}
      </span>
      <span class="brand-text">{$siteName}</span>
    </a>
    <button class="nav-toggle" type="button" aria-label="{$menuLabel}" aria-expanded="false">
      <span></span><span></span><span></span>
    </button>
    <nav class="main-nav" id="main-nav">
      {$nav}
      <a class="btn btn-primary nav-login-btn" href="/admin/">{$loginLabel}</a>
    </nav>
    <div class="lang-switcher">
      {$langSwitcher}
    </div>
  </div>
</header>
<main>
{$content}
</main>
{$footer}
<script src="{$jsUrl}"></script>
</body>
</html>
HTML;
    }

    private static function jsUrl()
    {
        $base = rtrim(app_config()['app']['base_url'] ?? '', '/');
        return $base . '/assets/site.js';
    }

    public static function assetUrl()
    {
        $base = rtrim(app_config()['app']['base_url'] ?? '', '/');
        return $base . '/assets/site.css';
    }

    private static function navLink($locale, $path, $labelKey, $activeKey, $active)
    {
        $href = htmlspecialchars(Seo::localizedPath($locale, $path));
        $label = htmlspecialchars(I18n::t($labelKey, $locale));
        $class = 'nav-link' . ($active === $activeKey ? ' is-active' : '');
        return "<a class=\"$class\" href=\"$href\">$label</a>";
    }

    private static function nav($locale, $active)
    {
        $items = [
            ['/', 'nav_home', 'home'],
            ['/news', 'nav_news', 'news'],
            ['/announcements', 'nav_announcements', 'announcements'],
            ['/blog', 'nav_blog', 'blog'],
            ['/gallery', 'nav_gallery', 'gallery'],
            ['/about', 'nav_about', 'about'],
            ['/contact', 'nav_contact', 'contact'],
        ];
        $html = '';
        foreach ($items as $item) {
            $html .= self::navLink($locale, $item[0], $item[1], $item[2], $active);
        }
        return $html;
    }

    private static function langSwitcher($current)
    {
        $labels = ['fa' => 'فا', 'en' => 'EN', 'ar' => 'عر'];
        $html = '<button type="button" class="lang-current" aria-haspopup="true" aria-expanded="false">'
            . htmlspecialchars($labels[$current] ?? $current)
            . ' <svg width="10" height="6" viewBox="0 0 10 6" aria-hidden="true"><path d="M0 0 L5 6 L10 0 Z" fill="currentColor"/></svg>'
            . '</button>';
        $html .= '<ul class="lang-menu">';
        foreach (['fa', 'en', 'ar'] as $loc) {
            $url = Seo::localizedPath($loc, self::currentPathWithoutLocale());
            $isCurrent = $loc === $current;
            $html .= '<li><a href="' . htmlspecialchars($url) . '"'
                . ($isCurrent ? ' class="is-current" aria-current="true"' : '')
                . '>' . htmlspecialchars(I18n::localeName($loc)) . '</a></li>';
        }
        $html .= '</ul>';
        return $html;
    }

    /** مسیر فعلی بدون پیشوند زبان، برای ساخت لینک تعویض زبان. */
    private static function currentPathWithoutLocale()
    {
        $uri = $_SERVER['REQUEST_URI'] ?? '/';
        $path = parse_url($uri, PHP_URL_PATH);
        if ($path === null || $path === false) {
            $path = '/';
        }
        $path = preg_replace('#^/(en|ar)(/|$)#', '/', $path);
        return $path === '' ? '/' : $path;
    }

    private static function footer($locale)
    {
        $siteName = htmlspecialchars(I18n::t('site_name', $locale));
        $rights = htmlspecialchars(I18n::t('footer_rights', $locale));
        $year = Num::localize(date('Y'), $locale);
        $motif = '<div class="footer-motif"><svg viewBox="0 0 60 30" width="70" height="34" aria-hidden="true">'
            . '<g fill="none" stroke="#d4af37" stroke-width="1.2"><path d="M30 4 L44 15 L30 26 L16 15 Z"/><circle cx="30" cy="15" r="4"/>'
            . '<path d="M2 15 H14"/><path d="M46 15 H58"/></g></svg></div>';
        return <<<HTML
<footer class="site-footer">
  <div class="container footer-inner">
    {$motif}
    <div class="footer-brand">{$siteName}</div>
    <p>&copy; {$year} — {$rights}</p>
  </div>
</footer>
HTML;
    }

    public static function notFoundPage($locale)
    {
        $title = htmlspecialchars(I18n::t('not_found_title', $locale));
        $body = htmlspecialchars(I18n::t('not_found_body', $locale));
        $backLabel = htmlspecialchars(I18n::t('back_home', $locale));
        $backHref = htmlspecialchars(Seo::localizedPath($locale, '/'));
        return <<<HTML
<section class="container not-found">
  <h1>404 — {$title}</h1>
  <p>{$body}</p>
  <a class="btn btn-primary" href="{$backHref}">{$backLabel}</a>
</section>
HTML;
    }
}
