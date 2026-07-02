<?php

namespace App\Site;

/**
 * رشته‌های ثابت رابط کاربری (منو، دکمه‌ها، برچسب‌ها) برای fa/en/ar.
 * محتوای واقعی دیتابیس (news/blog/...) از طریق جداول *_translations می‌آید،
 * نه از این کلاس.
 */
class I18n
{
    /** @var array<string,array<string,string>> */
    private static $strings = [
        'site_name' => [
            'fa' => 'تشکل قرآنی حافظان صادق',
            'en' => 'Sadegh Quran Memorizers Organization',
            'ar' => 'تشكل قرآني حافظان صادق',
        ],
        'nav_home' => ['fa' => 'خانه', 'en' => 'Home', 'ar' => 'الرئيسية'],
        'nav_news' => ['fa' => 'اخبار', 'en' => 'News', 'ar' => 'الأخبار'],
        'nav_announcements' => ['fa' => 'اطلاعیه‌ها', 'en' => 'Announcements', 'ar' => 'الإعلانات'],
        'nav_blog' => ['fa' => 'مقالات', 'en' => 'Blog', 'ar' => 'المقالات'],
        'nav_gallery' => ['fa' => 'گالری', 'en' => 'Gallery', 'ar' => 'المعرض'],
        'nav_about' => ['fa' => 'درباره ما', 'en' => 'About Us', 'ar' => 'من نحن'],
        'nav_contact' => ['fa' => 'تماس با ما', 'en' => 'Contact Us', 'ar' => 'اتصل بنا'],
        'login' => ['fa' => 'ورود', 'en' => 'Login', 'ar' => 'تسجيل الدخول'],
        'menu_toggle' => ['fa' => 'باز کردن منو', 'en' => 'Toggle menu', 'ar' => 'فتح القائمة'],
        'lang_switch' => ['fa' => 'زبان', 'en' => 'Language', 'ar' => 'اللغة'],
        'read_more' => ['fa' => 'ادامه مطلب', 'en' => 'Read more', 'ar' => 'اقرأ أكثر'],
        'view_all' => ['fa' => 'مشاهده همه', 'en' => 'View all', 'ar' => 'عرض الكل'],
        'section_news' => ['fa' => 'آخرین اخبار', 'en' => 'Latest News', 'ar' => 'آخر الأخبار'],
        'section_blog' => ['fa' => 'مقالات', 'en' => 'Articles', 'ar' => 'المقالات'],
        'section_gallery' => ['fa' => 'گالری تصاویر', 'en' => 'Photo Gallery', 'ar' => 'معرض الصور'],
        'section_services' => ['fa' => 'خدمات ما', 'en' => 'Our Services', 'ar' => 'خدماتنا'],
        'section_stats' => ['fa' => 'آماری از فعالیت‌ها', 'en' => 'Our Numbers', 'ar' => 'إحصائيات'],
        'section_contact' => ['fa' => 'تماس با ما', 'en' => 'Contact Us', 'ar' => 'اتصل بنا'],
        'section_about' => ['fa' => 'درباره ما', 'en' => 'About Us', 'ar' => 'من نحن'],
        'footer_rights' => [
            'fa' => 'همه حقوق محفوظ است.',
            'en' => 'All rights reserved.',
            'ar' => 'جميع الحقوق محفوظة.',
        ],
        'not_found_title' => [
            'fa' => 'صفحه مورد نظر یافت نشد',
            'en' => 'Page Not Found',
            'ar' => 'الصفحة غير موجودة',
        ],
        'not_found_body' => [
            'fa' => 'متاسفانه محتوایی که به دنبال آن بودید یافت نشد یا منتشر نشده است.',
            'en' => 'Sorry, the content you are looking for could not be found or is not published.',
            'ar' => 'عذرا، المحتوى الذي تبحث عنه غير موجود أو لم يتم نشره.',
        ],
        'back_home' => ['fa' => 'بازگشت به خانه', 'en' => 'Back to home', 'ar' => 'العودة إلى الرئيسية'],
        'published_at' => ['fa' => 'تاریخ انتشار', 'en' => 'Published on', 'ar' => 'تاريخ النشر'],
        'category' => ['fa' => 'دسته‌بندی', 'en' => 'Category', 'ar' => 'التصنيف'],
        'all_categories' => ['fa' => 'همه دسته‌ها', 'en' => 'All categories', 'ar' => 'جميع التصنيفات'],
        'no_items' => [
            'fa' => 'در حال حاضر محتوایی برای نمایش وجود ندارد.',
            'en' => 'There is no content to display right now.',
            'ar' => 'لا يوجد محتوى للعرض حاليا.',
        ],
        'page_prev' => ['fa' => 'قبلی', 'en' => 'Previous', 'ar' => 'السابق'],
        'page_next' => ['fa' => 'بعدی', 'en' => 'Next', 'ar' => 'التالي'],
        'contact_info' => ['fa' => 'اطلاعات تماس', 'en' => 'Contact Information', 'ar' => 'معلومات الاتصال'],
        'contact_phone' => ['fa' => 'تلفن', 'en' => 'Phone', 'ar' => 'الهاتف'],
        'contact_email' => ['fa' => 'ایمیل', 'en' => 'Email', 'ar' => 'البريد الإلكتروني'],
        'contact_address' => ['fa' => 'آدرس', 'en' => 'Address', 'ar' => 'العنوان'],
        'contact_social' => ['fa' => 'شبکه‌های اجتماعی', 'en' => 'Social Media', 'ar' => 'وسائل التواصل الاجتماعي'],
        'home' => ['fa' => 'خانه', 'en' => 'Home', 'ar' => 'الرئيسية'],
    ];

    public static function t($key, $locale)
    {
        $locale = in_array($locale, ['fa', 'en', 'ar'], true) ? $locale : 'fa';
        if (isset(self::$strings[$key][$locale])) {
            return self::$strings[$key][$locale];
        }
        if (isset(self::$strings[$key]['fa'])) {
            return self::$strings[$key]['fa'];
        }
        return $key;
    }

    public static function dir($locale)
    {
        // فارسی و عربی هر دو راست‌به‌چپ هستند، فقط انگلیسی چپ‌به‌راست است
        return $locale === 'en' ? 'ltr' : 'rtl';
    }

    public static function localeName($locale)
    {
        $names = ['fa' => 'فارسی', 'en' => 'English', 'ar' => 'العربية'];
        return $names[$locale] ?? $locale;
    }
}
