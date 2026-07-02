# CLAUDE.md — راهنمای توسعه‌ی پروژه‌ی «تشکل قرآنی حافظان صادق»

> این فایل برای هر نشست (session) هوش مصنوعی که قرار است روی این پروژه کار کند نوشته شده است.
> هدف: هر توسعه‌دهنده/AI با خواندن این فایل بتواند بدون سردرگمی، معماری را بفهمد و به‌درستی توسعه بدهد.
> **قبل از هر تغییر، بخش «قواعد طلایی» و «تصمیم‌های معماری» را بخوان.** کد را در سبک موجود بنویس
> (کامنت‌های فارسی، شناسه‌های انگلیسی، بدون فریمورک، بدون وابستگی خارجی جدید).

---

## ۱. این پروژه چیست

پلتفرم فول‌استک برای یک تشکل قرآنی فارسی‌زبان:
- **سایت عمومی چندزبانه** (fa/en/ar) — رندر سمت‌سرور با PHP خام برای سئوی کامل.
- **پنل مدیریت** React (Vite) فارسی/راست‌به‌چپ.
- **API** REST نسخه‌دار (`/api/v1/...`) با پاسخ JSON استاندارد.
- قابلیت‌ها: احراز هویت نام‌کاربری/رمز، RBAC چهارنقشی، ساختار شعبه، گزارش‌های هفتگی قرآن‌آموز و مربی،
  CMS (خبر/اطلاعیه/رویداد/گالری/صفحات ثابت/صفحه اصلی)، بلاگ + تولید مقاله و تصویر با OpenAI،
  گزارش‌گیر هوشمند (چت با AI → جدول/نمودار/اکسل)، اعلان درون‌سیستمی، آدیت‌لاگ، سئو، مدیریت فونت،
  کپچا، نصاب وب مثل وردپرس.

**مخاطب استقرار: هاست اشتراکی cPanel لینوکسی.** این واقعیت همه‌ی تصمیم‌های معماری را شکل داده است.

---

## ۲. قواعد طلایی (نقض نکن)

1. **بک‌اند PHP خام است** — بدون Laravel/Symfony/هیچ فریمورک. بدون افزودن پکیج Composer (اصلاً از Composer
   استفاده نمی‌شود؛ autoload دستی در `app/bootstrap.php` است).
2. **سازگاری با PHP 7.4+** — از سینتکس انحصاری PHP 8 پرهیز کن (بدون `enum`، بدون constructor property
   promotion، بدون named arguments در فراخوانی‌های داخلی، بدون `match` اگر لازم نیست). `??`, spread,
   arrow functions مجازند.
3. **بدون هیچ وابستگی خارجی در زمان اجرا** — نه CDN، نه فونت/آیکون بیرونی، نه سرویس ثالث. هر چیزی
   (کپچا، اکسل، آیکون‌ها، فونت‌ها) خودمیزبان است. تنها تماس شبکه‌ای مجاز: OpenAI API (با کلید کاربر).
4. **همه‌ی کوئری‌ها با PDO + prepared statements** (`Database`/`QueryBuilder`). هرگز مقدار خام در SQL نگذار.
5. **زبان پنل و پیام‌های کاربر فارسی است.** پیام‌های خطا فارسیِ روشن.
6. **حذف نرم (soft delete)** با ستون `deleted_at` برای موجودیت‌های اصلی؛ رکورد واقعی پاک نکن مگر لازم.
7. **پیشوند جدول** — همه‌ی نام جدول‌ها از `Database::table('name')` می‌آیند و در migration ها `{{prefix}}`.
8. **پاسخ API همیشه پاکت استاندارد** دارد (بخش ۶). خروجی خام echo نکن.
9. **پوشه‌های حساس نباید عمومی باشند** — `.htaccess`های deny در `app/config/database/routes/cron/storage/private`
   و بلاک اجرای PHP در `storage/uploads`. هنگام افزودن پوشه‌ی حساس، `.htaccess` هم بگذار.
10. **فایل‌های تحویل نهایی نباید شامل** `config/config.php`، `config/installed.lock`، محتویات
    `storage/uploads/*` و لاگ‌ها باشند.

---

## ۳. ساختار مخزن

```
hazefan/
├─ CLAUDE.md                 ← همین فایل
├─ hazefan-quran-platform.zip← خروجی قابل‌آپلود (محتویات backend/ در ریشه‌ی زیپ)
├─ backend/                  ← کل چیزی که روی هاست آپلود می‌شود
│  ├─ index.php              ← نقطه ورود سایت عمومی (روتینگ web)
│  ├─ cron.php               ← اجرای صف AI از طریق HTTP توکن‌دار (?token=)
│  ├─ .htaccess              ← rewrite: /api → api/index.php ، /admin → SPA ، بقیه → index.php
│  ├─ api/index.php          ← نقطه ورود API
│  ├─ admin/                 ← خروجی build شده‌ی React (کپی از admin-frontend/dist)
│  ├─ assets/                ← CSS/JS سایت عمومی (site.css, site.js) — خودمیزبان
│  ├─ installer/index.php    ← نصاب وب (welcome→database→admin→done)
│  ├─ config/                ← config.php (ساخته‌ی نصاب) + config.sample.php
│  ├─ app/
│  │  ├─ bootstrap.php       ← autoload + session + app_config() + helperهای path
│  │  ├─ Core/               ← هسته‌ی فریمورک (زیر را ببین)
│  │  ├─ Http/Controllers/Api/V1/  ← کنترلرها (۳۱ عدد)
│  │  ├─ Services/           ← منطق دامنه (ثبت‌نام، AI، cron runner)
│  │  └─ Site/               ← رندر سایت عمومی PHP
│  ├─ routes/
│  │  ├─ api.php             ← گروه /v1 + require ماژول‌ها
│  │  ├─ web.php             ← مسیرهای سایت عمومی
│  │  └─ modules/*.php       ← مسیرهای هر ماژول (auth, users, cms, blog, ai, ...)
│  ├─ database/
│  │  ├─ migrations/*.sql    ← 001..011 (با {{prefix}})
│  │  └─ seeders/seed_initial_data.php
│  └─ storage/
│     ├─ private/            ← logs, cache, sessions (deny-all)
│     └─ uploads/            ← فایل‌های عمومی (tajweed, gallery, media, ai_images, fonts)
└─ admin-frontend/           ← سورس React (فقط برای build؛ روی هاست آپلود نمی‌شود)
   └─ src/  (App.jsx, api/, context/, layouts/, components/, pages/, styles/)
```

---

## ۴. معماری بک‌اند (`app/Core`)

جریان یک درخواست API: `api/index.php` → `bootstrap.php` (autoload, session) → `Database::boot()`
→ `Router` (از `routes/api.php`) → صف middleware → متد کنترلر → `Response::json`.

کلاس‌های هسته:
- **`Database`** — wrapper استاتیک PDO. `boot($cfg)`, `table($n)`, `fetchAll/fetchOne/query/insertGetId`,
  `transaction(fn)`, `testConnection()` (برای نصاب). buffered queries روشن است.
- **`QueryBuilder`** — سازنده‌ی سبک: `make($table)->where()->whereIn()->whereLike()->orderBy()->paginate()`.
  متدهای استاتیک `insert/update/softDelete/restore/find`. به‌صورت پیش‌فرض `deleted_at IS NULL` را اعمال
  می‌کند مگر `withTrashed()`.
- **`Router`** — regex بر پایه‌ی پارامتر `__route` (از .htaccess). `group(['prefix'=>..,'middleware'=>[]])`,
  و متدهای get/post/put/patch/delete. middleware می‌تواند کلاس (interface `Middleware`) یا Closure باشد.
- **`Mw`** — سازنده‌های middleware به‌شکل Closure (به‌جای کلاس با پارامتر):
  `Mw::auth()` (ورود+تاییدشده+CSRF برای متدهای mutating)، `Mw::authAny()` (فقط ورود)،
  `Mw::role('organization_manager', ...)`، `Mw::permission('slug')`، `Mw::csrf()`.
  **نکته:** `auth()`/`authAny()` خودشان CSRF متدهای غیر-GET را بررسی می‌کنند.
- **`Request`/`Response`** — `Request`: `input/query/param/file/hasFile/header/bearerToken/ip/userAgent`،
  `routePath()`. `Response`: `success($data,$msg,$status,$meta)` و `error($msg,$status,$errors,$code)`
  و `json/html/redirect`. **این متدها `exit` می‌کنند.**
- **`Auth`** — احراز هویت مبتنی بر نشست سرور + جدول `sessions` (برای ابطال واقعی). `attempt/logout/user/
  check/id/hasRole/can/activeRoleSlug/switchActiveRole`. `user()` نقش‌ها و permissionها را ضمیمه می‌کند.
- **`BranchScope`** — `isOrgManager($u)`, `canAccessBranch`, `assertCanAccessBranch`, `applyScope($qb,$u)`
  (مسئول تشکل همه‌ی شعب؛ بقیه فقط شعبه‌ی خودشان).
- **`Validator`** — قوانین رشته‌ای: `required|string|numeric|integer|email|min|max|in|regex|confirmed|
  unique:table,col[,ignoreId]|exists:table,col|date|nullable`. پیام‌ها فارسی.
- **`PasswordHasher`** — Argon2id در صورت وجود، وگرنه bcrypt. `validateStrength()`.
- **`Captcha`** — کپچای تصویری GD، پاسخ در نشست. `generate()→{token,image(dataURI)}`, `verify($token,$ans)`,
  `isAvailable()`. کنترل فعال بودن: setting کلید `captcha_enabled` (پیش‌فرض روشن) via `CaptchaController::isEnabled()`.
- **`Uploader`** — آپلود امن با دسته‌بندی: `tajweed|gallery_image|gallery_video|media|font`. اعتبارسنجی
  پسوند + MIME واقعی (finfo)؛ نام تصادفی؛ ذخیره در `storage/uploads/<dir>/<Y>/<m>/`؛ درج در `media_files`.
  `handle($file,$cat,$uid)`, `saveRawImage()` (برای تصاویر AI), `toUrl($path)`.
- **`MigrationRunner`** — همه‌ی `*.sql` را (idempotent، بر اساس جدول `migrations`) اجرا می‌کند؛ `{{prefix}}`
  را جایگزین می‌کند؛ چندجمله‌ای را با `;\n` می‌شکند و کامنت‌های ابتدای بلوک را رد می‌کند.
- سایر: `AuditLogger::log()`, `Notifier::send/sendToMany/sendToRole`, `JalaliDate` (تبدیل شمسی↔میلادی
  بدون کتابخانه)، `SimpleXlsxWriter` (xlsx واقعی فقط با ZipArchive)، `IranValidation` (چک‌سام کد ملی)،
  `Str` (slugify + ensureUniqueSlug)، `Csrf`, `RateLimiter` (محدودسازی ورود بر پایه‌ی `login_attempts`).

### `app/Services`
- `UserRegistrationService` — منطق ثبت‌نام (خودکار/توسط مدیر)، اعتبارسنجی کدملی/FIDA، شعبه، تجوید.
- `OpenAiClient` — کلاینت HTTP (cURL) سازگار با OpenAI. `loadSettings()`, `chatComplete($messages)`,
  `generateImage($prompt)`. base_url/api_key/model/تنظیمات از جدول `ai_settings`.
- `AiArticleGenerationService::process($jobId)` — تولید مقاله؛ **برای هر زبانِ هدفِ topic یک فراخوانی
  جدا** انجام می‌دهد (تولید هم‌زمان چندزبانه)، زبان اول مقاله+تصاویر را می‌سازد، بقیه فقط ترجمه.
- `AiJobRunner::run($batch)` — اجرای صف با flock (ضد overlap)؛ توسط `cron/run_ai_jobs.php` (CLI) و
  `cron.php` (HTTP توکن‌دار) صدا زده می‌شود.
- `AiReportChatService` — گزارش‌گیر هوشمند: AI یک نوع گزارشِ whitelist‌شده + فیلترها انتخاب می‌کند،
  بک‌اند کوئری پارامتری اجرا می‌کند و جدول/داده‌ی نمودار برمی‌گرداند (امن در برابر SQL دلخواه).

### `app/Site` (سایت عمومی)
- `Layout::render($locale,$seo,$content,$activeNav)` — قالب کامل (head/header/nav/footer) + تزریق
  `Theme::styleTag()` (فونت‌ها) و لوگو/فاویکون و دکمه ورود.
- `Pages` — رندر هر صفحه: `home` (بخش‌های `homepage_sections`)، news/blog list+detail، gallery، static.
- `ContentRepo` — خواندن ترجمه با fallback به fa، `mediaUrl`, `siteSetting(s)`, `seoSettings`.
- `I18n` — رشته‌های ثابت UI (fa/en/ar) + `dir()`. `Seo` — متا/OG/JSON-LD/sitemap. `Num` — اعداد فارسی
  (کلید setting `persian_numerals`). `Theme` — ساخت `@font-face` و متغیرهای فونت هر زبان از `custom_fonts`.

---

## ۵. معماری فرانت‌اند (`admin-frontend`)

- **Vite، `base: '/admin/'`، `BrowserRouter basename="/admin"`.** خروجی build در `dist/` → کپی به `backend/admin/`.
- `api/client.js` — axios؛ `BASE_URL='/api/v1'`؛ پاکت را باز می‌کند (`res.data.data`)؛ CSRF را از
  `/auth/csrf-token` می‌گیرد و در هدر `X-CSRF-Token` می‌فرستد و روی 419 یک‌بار retry می‌کند؛ خطا را به
  `ApiError{message,errors,status,code}` تبدیل می‌کند. متدها: `api.get/post/put/patch/delete/download`.
- `context/AuthContext.jsx` — `login(username,password,captcha)`, `logout`, `switchRole`, `hasPermission`,
  `hasRole`, `activeRoleSlug`، وضعیت pending/forcePasswordChange.
- `context/SiteSettingsContext.jsx` — hook `useSiteSettings()` (لوگو/فاویکون/نام/فونت/اعداد فارسی)؛
  فونت‌های سفارشی را به‌صورت `@font-face` تزریق و فونت پنل را اعمال می‌کند؛ helper صادرشده `faNum(value)`.
- `components/Icon.jsx` — آیکون‌های SVG خطی (به‌جای ایموجی). `<Icon name="..." size=.. />`.
- `components/` — `DataTable, FormField, FileUploadField, JalaliDatePicker, CaptchaField, ConfirmDialog,
  EmptyState, ErrorBoundary, LoadingSpinner, RequireAuth/RequirePermission`.
- `pages/` — همه‌ی صفحات (users, branches, reports/{learner,teacher}, assignments, cms/*, blog/*,
  notifications, audit, AiChatReports, Dashboard, Login, Register, Profile, ...). مسیرها در `App.jsx`
  با `React.lazy` + گاردهای permission.

---

## ۶. قراردادها (Conventions)

**پاکت پاسخ موفق:** `{ "ok": true, "message": string|null, "data": any, "meta"?: {page,per_page,total,total_pages} }`
**پاکت خطا:** `{ "ok": false, "message": string, "errors": {field:[msg,...]}, "code": string|null }`
کدهای پرکاربرد: `unauthenticated(401)`, `forbidden(403)`, `account_pending/inactive/rejected`, `csrf_mismatch(419)`,
`captcha_failed(422)`, `not_installed(503)`, `branch_forbidden`.

- **چندزبانه:** جدول اصلی + جدول `<entity>_translations` با ستون `locale` (fa/en/ar) + `<fk>_id`. خواندن
  با fallback به fa (`ContentRepo::translation(s)For`).
- **تنظیمات:** جدول `site_settings` کلید-مقدار. کلیدهای مهم: `org_logo_media_id`, `org_favicon_media_id`,
  `persian_numerals`('1'/'0'), `captcha_enabled`, `font_family_default|fa|en|ar`, `org_phone/email/address`,
  `social_*`, `footer_text`. کنترلر `SettingController` مقادیر `*_url` را از `media_id` می‌سازد.
- **تاریخ:** ذخیره میلادی (استاندارد) در DB؛ نمایش شمسی در UI (JalaliDatePicker در فرم‌ها، `JalaliDate`/`Num` در سرور).
- **RBAC:** نقش‌ها `organization_manager, branch_manager, teacher, quran_learner`. permissionها در
  `001_roles_permissions.sql` + seeder. کاربر چندنقشی، نقش فعال قابل‌سوییچ.

---

## ۷. نگاشت مهاجرت‌های دیتابیس

`001` نقش/دسترسی · `002` شعبه/کاربر/نشست/login_attempts/media_files · `003` گزارش‌ها/تخصیص ·
`004` گالری · `005` خبر/اطلاعیه/رویداد/صفحه‌ی ثابت (+translations) · `006` بلاگ (دسته/تگ/مقاله/صف موضوع) ·
`007` AI (ai_settings, ai_generation_jobs, ai_generation_images, ai_prompt_templates) · `008` homepage_sections/
site_settings/seo_settings · `009` notifications/audit_logs/installer_state · `010` افزودن `chat_model` به
ai_settings · `011` custom_fonts.

**افزودن migration:** فایل جدید `0NN_name.sql` با `{{prefix}}` بساز. چون idempotent است، روی نصب‌های
موجود از طریق حالت «اتصال به دیتابیس موجود» نصاب امن اجرا می‌شود (بدون از دست رفتن داده). فقط ستون/جدول
**اضافه** کن؛ تغییر مخرب روی داده‌ی موجود نده.

---

## ۸. نصاب (Installer)

`installer/index.php` مستقل و تک‌فایل: مراحل welcome → database → admin → done.
- دو حالت: **fresh** (migration + seeder + ساخت حساب مسئول تشکل) و **existing** (فقط تست اتصال +
  اجرای migrationهای جدید + نوشتن config؛ بدون seed/بدون پاک‌کردن داده).
- در پایان، `config/config.php` (شامل `app_key` و `cron_token`) و `config/installed.lock` نوشته می‌شوند و
  نصاب قفل می‌شود. دستور آماده‌ی Cron (CLI و URL توکن‌دار) روی صفحه‌ی done نمایش داده می‌شود و تلاش می‌شود
  Cron خودکار با `crontab` ثبت شود (روی اغلب هاست‌ها به‌خاطر disable شدن `exec` ناموفق → دستی).

---

## ۹. محیط تست محلی (این ماشین PHP/MySQL سراسری ندارد)

روی این ویندوز، PHP و MySQL به‌صورت سراسری نصب نیستند؛ فقط Node موجود است. برای تست بک‌اند، در نشست‌های
قبلی از نسخه‌های **portable در پوشه‌ی scratchpad** استفاده شد:
- `php.exe` (PHP 7.4 portable) با `php.ini` که اکستنشن‌های `gd, zip, pdo_mysql, fileinfo, mbstring` روشن‌اند.
- MariaDB portable روی پورت `33061`.

روش تستی که کار می‌کند (اگر ابزارها موجود بودند):
1. `mysqld` را بالا بیاور، یک دیتابیس تست بساز.
2. `php -S 127.0.0.1:PORT` در `backend/`.
3. نصب را با curl انجام بده (POST به `installer/index.php` با `step=database` سپس `step=admin`).
4. API را با curl تست کن: اول `GET /api/index.php?__route=v1/auth/csrf-token` (کوکی نگه‌دار)، سپس
   درخواست‌های mutating با هدر `X-CSRF-Token`. برای ورود، اگر `captcha_enabled` روشن است یا کپچا را در DB
   خاموش کن یا از سناریوی مناسب استفاده کن.
5. لینت کل بک‌اند: روی همه‌ی `*.php` دستور `php -l` بزن (باید هر ۸۶+ فایل clean باشد).

> اگر ابزار portable در scratchpad نبود (نشست جدید = scratchpad خالی)، یا از کاربر بخواه نسخه‌ی PHP/MySQL
> فراهم کند، یا صرفاً به `php -l` و بازبینی کد اکتفا کن و تغییرات را واضح مستند کن.

فرانت‌اند: `cd admin-frontend && npm install && npm run build` (Node موجود است) — این واقعاً کامپایل می‌کند.

---

## ۱۰. دستور ساخت و بسته‌بندی خروجی

```bash
# 1) build فرانت
cd admin-frontend && npm run build
# 2) کپی به بک‌اند
rm -rf ../backend/admin && mkdir -p ../backend/admin && cp -r dist/. ../backend/admin/
# 3) پاکسازی artifactهای تست از بک‌اند
cd ../backend
rm -f config/config.php config/installed.lock
rm -rf storage/uploads/*/20*        # آپلودهای تست
rm -f storage/private/sessions/sess_* storage/private/cache/*.lock storage/private/logs/*.log
# 4) زیپ (محتویات backend در ریشه‌ی زیپ، نه خود پوشه)
cd ../backend && zip -r -X ../hazefan-quran-platform.zip . -x ".git/*"
```
**همیشه بعد از زیپ:** آن را در یک پوشه‌ی تازه extract کن و نصب از صفر + چند تست دود (login, admin, homepage)
را اجرا کن تا مطمئن شوی خود فایل تحویلی سالم است.

---

## ۱۱. استقرار و به‌روزرسانی روی cPanel

- **نصب تازه:** محتویات زیپ در `public_html`، ساخت دیتابیس، باز کردن `/installer/`، طی مراحل، تنظیم Cron.
- **به‌روزرسانی بدون از دست رفتن داده:** ابتدا Export دیتابیس + بکاپ فایل‌ها. فایل‌ها را **merge/overwrite**
  کن (نه delete-all؛ زیپ شامل config/installed.lock/uploads نیست پس داده حفظ می‌شود). سپس فقط
  `config/installed.lock` را حذف کن، `/installer/` → «اتصال به دیتابیس دارای داده قبلی».
- جزئیات کامل در `backend/README-DEPLOY.md`.

---

## ۱۲. دستور کارها (Recipes)

**افزودن endpoint API:** کنترلر در `app/Http/Controllers/Api/V1/` (extends `Controller`) → متد که
`Response::success/error` صدا می‌زند → مسیر در `routes/modules/<module>.php` با middleware مناسب
(`Mw::auth()`, `Mw::permission('...')`). اگر ماژول جدید است، در `routes/api.php` require کن.

**افزودن جدول/فیلد:** فایل migration جدید با `{{prefix}}` (فقط additive). در صورت نیاز seeder را به‌روز کن.

**افزودن صفحه‌ی ادمین:** کامپوننت در `pages/` → `lazy import` و `<Route>` در `App.jsx` (با
`RequirePermission` در صورت لزوم) → لینک در `NAV_ITEMS` در `layouts/AdminLayout.jsx` (با `icon` از `Icon.jsx`).
از `api` client و کامپوننت‌های موجود (`DataTable/FormField/...`) و برای اعداد از `faNum()` استفاده کن.

**افزودن بخش صفحه‌ی اصلی عمومی:** نوع را در `Pages::renderHomeSection()` هندل کن و در seeder یک ردیف
`homepage_sections` اضافه کن؛ ترجمه‌ها در `homepage_section_translations`.

**افزودن تنظیم جدید:** فقط با کلید جدید در `site_settings` (از طریق `PUT /settings`). اگر باید در UI باشد،
در `pages/cms/SiteSettings.jsx` فیلد اضافه کن و در `knownKeys` بگذار تا به‌عنوان «کلید سفارشی» نمایش داده نشود.

**افزودن دسته‌ی آپلود:** یک entry در `Uploader::RULES` (پسوند/MIME/حجم/پوشه/type).

---

## ۱۳. تصمیم‌های معماری و دلیلشان (تغییر نده مگر با دلیل قوی)

- **سایت عمومی PHP رندر سمت‌سرور، نه Next.js/SPA** — چون هاست اشتراکی cPanel معمولاً Node/SSR ندارد؛
  این تنها راه سئوی کامل + استقرار بی‌دردسر است. (کاربر صراحتاً Next را رد کرد.)
- **خروجی «PDF» کارت گزارش = صفحه‌ی HTML آماده‌ی چاپ (Print→Save as PDF)** — کتابخانه‌های PDF فارسی روی
  هاست اشتراکی پرریسک/سنگین‌اند.
- **کپچای خودمیزبان GD** به‌جای reCAPTCHA/Turnstile — بدون نیاز به کلید خارجی، آفلاین کار می‌کند.
- **فونت‌های B Nazanin/B Yekan داخل بسته نیستند** (مجوز تجاری) — قابلیت «آپلود فونت» راه‌حل قانونی است؛
  پشته‌ی پیش‌فرض CSS این دو را ترجیح می‌دهد و در نبودشان به Vazirmatn/Tahoma سقوط می‌کند.
- **صف AI با DB + flock + cron** (بدون Redis/worker) — چون هاست اشتراکی این‌ها را ندارد؛ دکمه‌ی «تولید
  الان» هم مسیر همزمانِ بدون‌cron است. `cron.php` توکن‌دار برای هاست‌هایی که فقط URL صدا می‌زنند.
- **گزارش‌گیر هوشمند فقط کوئری‌های whitelist‌شده اجرا می‌کند** — AI هرگز SQL دلخواه تولید/اجرا نمی‌کند (امنیت).

---

## ۱۴. تله‌ها (Gotchas)

- `Response::*` و `Mw::*` با `exit`/توقف کار می‌کنند؛ بعد از آن‌ها کد ننویس.
- روتر از `__route` استفاده می‌کند (نه `PATH_INFO`)؛ لینک‌های تست باید `?__route=v1/...` باشند وقتی
  rewrite در دسترس نیست (php -S).
- MIME فونت‌ها ناپایدار است؛ `Uploader` برای دسته‌ی `font` عمداً `application/octet-stream` را می‌پذیرد
  (فقط نقش قابل‌اعتماد آپلود می‌کند و اجرای PHP در uploads بلاک است).
- `slugify` برای متن فارسی/عربی به شناسه‌ی تصادفی سقوط می‌کند (طبیعی است؛ فقط باید یکتا/معتبر باشد).
- تغییر `admin-frontend` تا وقتی build نشود و به `backend/admin` کپی نشود در خروجی دیده نمی‌شود.
- در نشست جدید، ابزارهای portable در scratchpad وجود ندارند (scratchpad اختصاصیِ هر نشست است).

---

## ۱۵. ایده‌های توسعه‌ی آینده (اختیاری)

پرداخت/شهریه، خروجی PDF واقعی با فونت امبد، جستجوی سراسری، نسخه‌ی PWA پنل، ورود دو‌مرحله‌ای اختیاری،
گزارش‌های نموداری بیشتر در گزارش‌گیر هوشمند، صفحه‌ی مدیریت `ai_prompt_templates` در UI (route بک‌اند
موجود است ولی صفحه‌ی اختصاصی UI ندارد).
