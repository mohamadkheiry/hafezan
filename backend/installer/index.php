<?php

define('APP_ROOT', dirname(__DIR__));
define('APP_CONFIG_FILE', APP_ROOT . '/config/config.php');
define('APP_INSTALL_LOCK', APP_ROOT . '/config/installed.lock');

spl_autoload_register(function ($class) {
    $prefix = 'App\\';
    if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
        return;
    }
    $relative = substr($class, strlen($prefix));
    $path = APP_ROOT . '/app/' . str_replace('\\', '/', $relative) . '.php';
    if (is_file($path)) {
        require $path;
    }
});

function base_path($path = '')
{
    return APP_ROOT . ($path ? '/' . ltrim($path, '/') : '');
}
function storage_path($path = '')
{
    return base_path('storage' . ($path ? '/' . ltrim($path, '/') : ''));
}

error_reporting(E_ALL);
ini_set('display_errors', '0');

if (session_status() === PHP_SESSION_NONE) {
    session_name('hzf_install_session');
    session_start();
}

use App\Core\Database;
use App\Core\MigrationRunner;
use App\Core\PasswordHasher;
use App\Core\IranValidation;

// --- محافظت: بعد از نصب کامل، نصاب کاملا غیرفعال می‌شود ---
if (is_file(APP_INSTALL_LOCK)) {
    render_layout('نصب شده است', '<div class="alert alert-info">
        <h2>سیستم قبلا نصب شده است</h2>
        <p>برای امنیت، دسترسی به نصاب پس از تکمیل نصب مسدود می‌شود.</p>
        <p>در صورت نیاز واقعی به نصب مجدد، باید به صورت دستی از طریق File Manager هاست خود
        فایل <code>config/installed.lock</code> را حذف کنید (این کار فقط برای محیط‌های تازه توصیه می‌شود).</p>
        <p><a class="btn" href="/">بازگشت به سایت</a></p>
    </div>');
    exit;
}

$step = $_POST['step'] ?? $_GET['step'] ?? 'welcome';
$errors = [];

switch ($step) {
    case 'welcome':
        render_welcome_step();
        break;

    case 'database':
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $installMode = ($_POST['install_mode'] ?? 'fresh') === 'existing' ? 'existing' : 'fresh';
            $db = [
                'host' => trim($_POST['db_host'] ?? ''),
                'port' => trim($_POST['db_port'] ?? '3306'),
                'name' => trim($_POST['db_name'] ?? ''),
                'user' => trim($_POST['db_user'] ?? ''),
                'pass' => (string) ($_POST['db_pass'] ?? ''),
                'prefix' => preg_replace('/[^a-zA-Z0-9_]/', '', trim($_POST['db_prefix'] ?? 'hzf_')),
                'charset' => 'utf8mb4',
            ];
            $app = [
                'site_name' => trim($_POST['site_name'] ?? 'تشکل قرآنی حافظان صادق'),
                'base_url' => rtrim(trim($_POST['base_url'] ?? ''), '/'),
                'default_locale' => in_array($_POST['default_locale'] ?? 'fa', ['fa', 'en', 'ar'], true) ? $_POST['default_locale'] : 'fa',
            ];

            if ($db['host'] === '' || $db['name'] === '' || $db['user'] === '') {
                $errors[] = 'همه فیلدهای اتصال به پایگاه داده الزامی است.';
            }
            if ($app['base_url'] === '' || !filter_var($app['base_url'], FILTER_VALIDATE_URL)) {
                $errors[] = 'آدرس پایه سایت (Base URL) معتبر نیست. مثال: https://example.com';
            }

            $pdo = null;
            if (empty($errors)) {
                try {
                    $pdo = Database::testConnection($db);
                    $pdo->query('SELECT 1')->fetch();
                } catch (\Throwable $e) {
                    $errors[] = 'اتصال به پایگاه داده ناموفق بود: ' . $e->getMessage();
                }
            }

            if (empty($errors) && $installMode === 'existing') {
                $usersTable = $db['prefix'] . 'users';
                try {
                    $pdo->query("SELECT 1 FROM `$usersTable` LIMIT 1");
                } catch (\Throwable $e) {
                    $errors[] = 'با این پیشوند جدول، هیچ داده‌ی نصب‌شده‌ی قبلی در این دیتابیس پیدا نشد '
                        . '(جدول ' . htmlspecialchars($usersTable) . ' وجود ندارد). اگر این یک نصب تازه است، '
                        . 'گزینه «نصب تازه» را انتخاب کنید؛ اگر داده‌ی قبلی دارید، پیشوند جدول را بررسی کنید.';
                }
            }

            if (empty($errors) && $installMode === 'existing') {
                try {
                    // اجرای migration ها امن است: هر فایل فقط یک‌بار (بر اساس رکورد در جدول migrations)
                    // اجرا می‌شود، پس روی دیتابیس موجود فقط جدول‌ها/ستون‌های *جدید* (که در نسخه‌های
                    // بعدی این سیستم اضافه شده باشند) ساخته می‌شوند؛ هیچ داده‌ای دست‌کاری/حذف نمی‌شود.
                    // seed (نقش‌ها/تنظیمات پیش‌فرض) و ساخت حساب مدیر عمدا اجرا نمی‌شوند تا داده قبلی حفظ شود.
                    MigrationRunner::run($db);
                    $config = write_config_file($db, $app);
                    file_put_contents(APP_INSTALL_LOCK, 'installed_at=' . date('c') . " (existing-data reconnect)\n");
                    @chmod(APP_INSTALL_LOCK, 0644);
                    $cron = attempt_cron_autosetup($config['app']['cron_token'], $app['base_url']);
                    render_done_step(null, true, $cron);
                    break;
                } catch (\Throwable $e) {
                    $errors[] = 'به‌روزرسانی ساختار دیتابیس با خطا مواجه شد: ' . $e->getMessage();
                }
            }

            if (empty($errors)) {
                $_SESSION['install_db'] = $db;
                $_SESSION['install_app'] = $app;
                render_admin_step();
                break;
            }
        }
        render_database_step($errors);
        break;

    case 'admin':
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $admin = [
                'username' => trim($_POST['username'] ?? ''),
                'password' => (string) ($_POST['password'] ?? ''),
                'password_confirmation' => (string) ($_POST['password_confirmation'] ?? ''),
                'first_name' => trim($_POST['first_name'] ?? ''),
                'last_name' => trim($_POST['last_name'] ?? ''),
                'mobile' => trim($_POST['mobile'] ?? ''),
            ];

            if (!preg_match('/^[a-zA-Z0-9_.]{4,30}$/', $admin['username'])) {
                $errors[] = 'نام کاربری باید بین ۴ تا ۳۰ کاراکتر و فقط شامل حروف انگلیسی، عدد، نقطه و زیرخط باشد.';
            }
            $pwErrors = PasswordHasher::validateStrength($admin['password']);
            $errors = array_merge($errors, $pwErrors);
            if ($admin['password'] !== $admin['password_confirmation']) {
                $errors[] = 'رمز عبور و تکرار آن مطابقت ندارند.';
            }
            if ($admin['first_name'] === '' || $admin['last_name'] === '') {
                $errors[] = 'نام و نام خانوادگی الزامی است.';
            }
            if (!preg_match('/^[0-9+]{8,15}$/', $admin['mobile'])) {
                $errors[] = 'شماره موبایل معتبر نیست.';
            }
            if (empty($_SESSION['install_db'])) {
                $errors[] = 'ابتدا مرحله اتصال به پایگاه داده را تکمیل کنید.';
            }

            if (empty($errors)) {
                $_SESSION['install_admin'] = $admin;
                run_installation();
                break;
            }
        }
        render_admin_step($errors);
        break;

    default:
        render_welcome_step();
}

// ==================================================================
// توابع رندر و منطق نصب
// ==================================================================

function render_layout($title, $body)
{
    ?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>نصب - <?php echo htmlspecialchars($title); ?></title>
<style>
  * { box-sizing: border-box; }
  body { font-family: Tahoma, "Segoe UI", sans-serif; background: #0f3d2e; margin: 0; padding: 0; color: #222; }
  .wrap { max-width: 720px; margin: 40px auto; background: #fff; border-radius: 14px; overflow: hidden; box-shadow: 0 10px 40px rgba(0,0,0,.25); }
  .header { background: linear-gradient(135deg,#12543e,#1f7a5c); color: #f5e6c8; padding: 28px 32px; }
  .header h1 { margin: 0; font-size: 20px; }
  .header p { margin: 6px 0 0; opacity: .85; font-size: 13px; }
  .content { padding: 28px 32px; }
  .steps { display:flex; gap:6px; padding: 14px 32px 0; background:#fff; }
  .steps span { flex:1; text-align:center; font-size:11px; padding:6px 0; border-bottom:3px solid #e5e5e5; color:#999; }
  .steps span.active { border-color:#1f7a5c; color:#12543e; font-weight:bold; }
  label { display:block; margin: 14px 0 6px; font-size: 13px; font-weight: bold; color:#333; }
  input, select { width:100%; padding: 10px 12px; border: 1px solid #ccc; border-radius: 8px; font-size: 14px; font-family: inherit; }
  input:focus, select:focus { outline: none; border-color:#1f7a5c; }
  .row { display:flex; gap:12px; }
  .row > div { flex:1; }
  .btn { display:inline-block; background:#1f7a5c; color:#fff; border:none; padding:12px 22px; border-radius:8px; font-size:14px; cursor:pointer; text-decoration:none; margin-top:20px; }
  .btn:hover { background:#12543e; }
  .alert { padding: 12px 16px; border-radius: 8px; margin-bottom: 16px; font-size: 13px; }
  .alert-error { background:#fdecea; color:#c0392b; border:1px solid #f5c6cb; }
  .alert-info { background:#eaf5ee; color:#12543e; border:1px solid #bfe3cf; }
  .alert ul { margin: 6px 0 0; padding-right: 18px; }
  table.req { width:100%; border-collapse: collapse; font-size: 13px; margin-top: 10px;}
  table.req td { padding: 8px 6px; border-bottom: 1px solid #eee; }
  .ok { color: #1f7a5c; font-weight:bold; }
  .fail { color: #c0392b; font-weight:bold; }
  .hint { font-size: 12px; color: #777; margin-top: 4px; }
  code { background:#f3f3f3; padding: 2px 6px; border-radius: 4px; }
  .install-mode-choice { display: flex; flex-direction: column; gap: 10px; margin-top: 8px; }
  .mode-option { display: flex; align-items: flex-start; gap: 10px; border: 1px solid #ddd; border-radius: 10px; padding: 12px 14px; cursor: pointer; font-weight: normal; }
  .mode-option input { width: auto; margin-top: 4px; }
  .mode-option:has(input:checked) { border-color: #1f7a5c; background: #f3faf6; }
</style>
</head>
<body>
  <div class="wrap">
    <div class="header">
      <h1>نصب تشکل قرآنی حافظان صادق</h1>
      <p>راه‌انداز نصب اولیه سیستم</p>
    </div>
    <?php echo $body; ?>
  </div>
</body>
</html>
    <?php
}

function step_indicator($current)
{
    $steps = ['welcome' => 'بررسی سیستم', 'database' => 'پایگاه داده', 'admin' => 'حساب مدیر', 'done' => 'اتمام'];
    $html = '<div class="steps">';
    foreach ($steps as $key => $label) {
        $cls = $key === $current ? 'active' : '';
        $html .= "<span class=\"$cls\">$label</span>";
    }
    $html .= '</div>';
    return $html;
}

function render_welcome_step()
{
    $checks = [
        'نسخه PHP >= 7.4' => version_compare(PHP_VERSION, '7.4.0', '>='),
        'افزونه pdo_mysql' => extension_loaded('pdo_mysql'),
        'افزونه mbstring' => extension_loaded('mbstring'),
        'افزونه json' => extension_loaded('json'),
        'افزونه fileinfo' => extension_loaded('fileinfo'),
        'افزونه zip (خروجی اکسل)' => extension_loaded('zip'),
        'افزونه gd (پردازش تصویر)' => extension_loaded('gd'),
        'افزونه curl (اتصال به OpenAI)' => extension_loaded('curl'),
        'قابل نوشتن: config/' => is_writable(base_path('config')),
        'قابل نوشتن: storage/' => is_writable(storage_path()),
    ];
    $allOk = !in_array(false, $checks, true);

    $rows = '';
    foreach ($checks as $label => $ok) {
        $badge = $ok ? '<span class="ok">✔ موجود است</span>' : '<span class="fail">✘ موجود نیست</span>';
        $rows .= "<tr><td>$label</td><td>$badge</td></tr>";
    }

    $body = step_indicator('welcome') . '<div class="content">';
    $body .= '<p>پیش از شروع نصب، سیستم بررسی زیر را روی هاست شما انجام می‌دهد:</p>';
    $body .= "<table class=\"req\">$rows</table>";
    if (!$allOk) {
        $body .= '<div class="alert alert-error" style="margin-top:16px">برخی موارد بالا فعال/قابل‌نوشتن نیستند. لطفا از بخش تنظیمات PHP در cPanel یا با تیم پشتیبانی هاست خود این موارد را برطرف کنید و صفحه را دوباره بارگذاری کنید.</div>';
    }
    $body .= '<form method="get"><input type="hidden" name="step" value="database">
        <button class="btn" type="submit"' . (!$allOk ? '' : '') . '>ادامه</button>
    </form>';
    $body .= '</div>';
    render_layout('بررسی سیستم', $body);
}

function render_database_step($errors = [])
{
    $db = $_SESSION['install_db'] ?? [];
    $app = $_SESSION['install_app'] ?? [];
    $errHtml = '';
    if ($errors) {
        $errHtml = '<div class="alert alert-error"><strong>خطا:</strong><ul>';
        foreach ($errors as $e) {
            $errHtml .= '<li>' . htmlspecialchars($e) . '</li>';
        }
        $errHtml .= '</ul></div>';
    }
    $v = function ($val) { return htmlspecialchars((string) $val); };

    $mode = $_POST['install_mode'] ?? 'fresh';

    $body = step_indicator('database') . '<div class="content">' . $errHtml . '
    <form method="post">
      <input type="hidden" name="step" value="database">

      <label>نوع نصب</label>
      <div class="install-mode-choice">
        <label class="mode-option">
          <input type="radio" name="install_mode" value="fresh"' . ($mode !== 'existing' ? ' checked' : '') . '>
          <div><strong>نصب تازه</strong><div class="hint">دیتابیس خالی است؛ جدول‌ها ساخته می‌شوند و حساب مسئول تشکل از شما گرفته می‌شود.</div></div>
        </label>
        <label class="mode-option">
          <input type="radio" name="install_mode" value="existing"' . ($mode === 'existing' ? ' checked' : '') . '>
          <div><strong>اتصال به دیتابیس دارای داده قبلی</strong><div class="hint">این دیتابیس قبلا توسط همین سیستم نصب و پر شده (مثلا بازیابی از بک‌آپ)؛ فقط اتصال تست می‌شود و هیچ داده‌ای تغییر/حذف نمی‌شود. حساب‌های قبلی (از جمله مسئول تشکل) دست‌نخورده باقی می‌مانند.</div></div>
        </label>
      </div>
      <hr style="margin:20px 0;border:none;border-top:1px solid #eee">

      <label>نام سایت</label>
      <input name="site_name" value="' . $v($app['site_name'] ?? 'تشکل قرآنی حافظان صادق') . '" required>

      <label>آدرس پایه سایت (Base URL)</label>
      <input name="base_url" placeholder="https://example.com" value="' . $v($app['base_url'] ?? '') . '" required>
      <div class="hint">دقیقا همان آدرسی که سایت روی آن منتشر می‌شود، بدون / انتهایی.</div>

      <label>زبان پیش‌فرض</label>
      <select name="default_locale">
        <option value="fa"' . (($app['default_locale'] ?? 'fa') === 'fa' ? ' selected' : '') . '>فارسی</option>
        <option value="en"' . (($app['default_locale'] ?? '') === 'en' ? ' selected' : '') . '>English</option>
        <option value="ar"' . (($app['default_locale'] ?? '') === 'ar' ? ' selected' : '') . '>العربية</option>
      </select>

      <hr style="margin:24px 0;border:none;border-top:1px solid #eee">
      <label>هاست دیتابیس (DB Host)</label>
      <input name="db_host" value="' . $v($db['host'] ?? 'localhost') . '" required>

      <div class="row">
        <div>
          <label>پورت</label>
          <input name="db_port" value="' . $v($db['port'] ?? '3306') . '">
        </div>
        <div>
          <label>پیشوند جدول‌ها (Prefix)</label>
          <input name="db_prefix" value="' . $v($db['prefix'] ?? 'hzf_') . '">
        </div>
      </div>

      <label>نام دیتابیس</label>
      <input name="db_name" value="' . $v($db['name'] ?? '') . '" required>

      <label>نام کاربری دیتابیس</label>
      <input name="db_user" value="' . $v($db['user'] ?? '') . '" required>

      <label>رمز عبور دیتابیس</label>
      <input type="password" name="db_pass" value="">

      <button class="btn" type="submit">تست اتصال و ادامه</button>
    </form>
    </div>';
    render_layout('اطلاعات پایگاه داده', $body);
}

function render_admin_step($errors = [])
{
    $admin = $_SESSION['install_admin'] ?? [];
    $errHtml = '';
    if ($errors) {
        $errHtml = '<div class="alert alert-error"><strong>خطا:</strong><ul>';
        foreach ($errors as $e) {
            $errHtml .= '<li>' . htmlspecialchars($e) . '</li>';
        }
        $errHtml .= '</ul></div>';
    }
    $v = function ($val) { return htmlspecialchars((string) $val); };

    $body = step_indicator('admin') . '<div class="content">' . $errHtml . '
    <p>حساب <strong>مسئول تشکل</strong> (دسترسی کامل به سیستم) را بسازید:</p>
    <form method="post">
      <input type="hidden" name="step" value="admin">
      <div class="row">
        <div><label>نام</label><input name="first_name" value="' . $v($admin['first_name'] ?? '') . '" required></div>
        <div><label>نام خانوادگی</label><input name="last_name" value="' . $v($admin['last_name'] ?? '') . '" required></div>
      </div>
      <label>شماره موبایل</label>
      <input name="mobile" value="' . $v($admin['mobile'] ?? '') . '" required>

      <label>نام کاربری</label>
      <input name="username" value="' . $v($admin['username'] ?? '') . '" required>
      <div class="hint">۴ تا ۳۰ کاراکتر، فقط حروف انگلیسی/عدد/نقطه/زیرخط.</div>

      <div class="row">
        <div><label>رمز عبور</label><input type="password" name="password" required></div>
        <div><label>تکرار رمز عبور</label><input type="password" name="password_confirmation" required></div>
      </div>
      <div class="hint">حداقل ۸ کاراکتر، شامل حرف و عدد.</div>

      <button class="btn" type="submit">شروع نصب</button>
    </form>
    </div>';
    render_layout('حساب مدیر تشکل', $body);
}

function run_installation()
{
    $db = $_SESSION['install_db'];
    $app = $_SESSION['install_app'];
    $admin = $_SESSION['install_admin'];

    try {
        Database::boot($db);

        require base_path('database/seeders/seed_initial_data.php');

        MigrationRunner::run($db);
        seed_initial_data();

        $usersTable = Database::table('users');
        $rolesTable = Database::table('roles');
        $orgRole = Database::fetchOne("SELECT id FROM `$rolesTable` WHERE slug = 'organization_manager' LIMIT 1");

        $passwordHash = PasswordHasher::hash($admin['password']);
        $userId = Database::insertGetId(
            "INSERT INTO `$usersTable`
             (username, password_hash, first_name, last_name, mobile, nationality, status, active_role_id, password_changed_at)
             VALUES (:u, :p, :fn, :ln, :m, 'iranian', 'approved', :role, NOW())",
            [
                'u' => $admin['username'], 'p' => $passwordHash, 'fn' => $admin['first_name'],
                'ln' => $admin['last_name'], 'm' => $admin['mobile'], 'role' => $orgRole['id'],
            ]
        );
        $userRolesTable = Database::table('user_roles');
        Database::query("INSERT INTO `$userRolesTable` (user_id, role_id) VALUES (:u, :r)", ['u' => $userId, 'r' => $orgRole['id']]);

        $installerTable = Database::table('installer_state');
        Database::query("UPDATE `$installerTable` SET is_installed = 1, installed_at = NOW() WHERE id = 1");

        $config = write_config_file($db, $app);

        file_put_contents(APP_INSTALL_LOCK, 'installed_at=' . date('c') . "\n");
        @chmod(APP_INSTALL_LOCK, 0644);

        $cron = attempt_cron_autosetup($config['app']['cron_token'], $app['base_url']);

        unset($_SESSION['install_db'], $_SESSION['install_app'], $_SESSION['install_admin']);

        render_done_step($admin['username'], false, $cron);
    } catch (\Throwable $e) {
        render_admin_step(['نصب با خطا مواجه شد: ' . $e->getMessage()]);
    }
}

function write_config_file($db, $app)
{
    // اگر کانفیگ قبلی وجود دارد (حالت اتصال مجدد)، کلیدهای امنیتی موجود حفظ می‌شوند
    $existing = is_file(APP_CONFIG_FILE) ? (require APP_CONFIG_FILE) : [];
    $appKey = $existing['app']['app_key'] ?? bin2hex(random_bytes(32));
    $cronToken = $existing['app']['cron_token'] ?? bin2hex(random_bytes(16));

    $config = [
        'db' => $db,
        'app' => [
            'site_name' => $app['site_name'],
            'base_url' => $app['base_url'],
            'default_locale' => $app['default_locale'],
            'supported_locales' => ['fa', 'en', 'ar'],
            'app_key' => $appKey,
            'cron_token' => $cronToken,
            'installed' => true,
            'timezone' => 'Asia/Tehran',
            'debug' => false,
        ],
    ];
    $php = "<?php\n\nreturn " . var_export($config, true) . ";\n";
    if (file_put_contents(APP_CONFIG_FILE, $php) === false) {
        throw new \RuntimeException('نوشتن فایل config/config.php ممکن نشد. مجوز پوشه config را بررسی کنید.');
    }
    @chmod(APP_CONFIG_FILE, 0640);
    return $config;
}

/**
 * تلاش بهترین-کوشش برای ثبت خودکار Cron از طریق دستور crontab.
 * روی اغلب هاست‌های اشتراکی exec غیرفعال است و این تابع با شکست بی‌خطر برمی‌گردد؛
 * در آن صورت کاربر باید Cron را دستی از cPanel اضافه کند (دستور آماده نمایش داده می‌شود).
 */
function attempt_cron_autosetup($cronToken, $baseUrl)
{
    $cliScript = base_path('cron/run_ai_jobs.php');
    $cliCommand = 'php ' . $cliScript;
    $httpUrl = rtrim($baseUrl, '/') . '/cron.php?token=' . $cronToken;
    $httpCommand = 'curl -s "' . $httpUrl . '" > /dev/null 2>&1';

    $result = [
        'auto_added' => false,
        'cli_command' => $cliCommand,
        'http_command' => $httpCommand,
        'http_url' => $httpUrl,
    ];

    $disabled = array_map('trim', explode(',', (string) ini_get('disable_functions')));
    if (!function_exists('exec') || in_array('exec', $disabled, true)) {
        return $result;
    }

    try {
        $cronLine = '*/5 * * * * ' . $cliCommand . ' > /dev/null 2>&1';
        $current = [];
        @exec('crontab -l 2>/dev/null', $current);
        $joined = implode("\n", $current);
        if (strpos($joined, $cliScript) !== false) {
            $result['auto_added'] = true; // از قبل ثبت شده
            return $result;
        }
        $newCron = trim($joined . "\n" . $cronLine) . "\n";
        $tmp = tempnam(sys_get_temp_dir(), 'cron');
        file_put_contents($tmp, $newCron);
        $out = [];
        $ret = 1;
        @exec('crontab ' . escapeshellarg($tmp) . ' 2>&1', $out, $ret);
        @unlink($tmp);
        $result['auto_added'] = ($ret === 0);
    } catch (\Throwable $e) {
        // بی‌خطر: صرفاً حالت دستی باقی می‌ماند
    }
    return $result;
}

function render_done_step($username, $existingReconnect = false, $cron = null)
{
    if ($existingReconnect) {
        $message = '<p>اتصال به دیتابیس موجود با موفقیت برقرار شد. هیچ داده‌ای تغییر یا حذف نشد و حساب‌های '
            . 'کاربری قبلی (از جمله مسئول تشکل) دست‌نخورده باقی ماندند.</p>';
    } else {
        $message = '<p>حساب مسئول تشکل با نام کاربری <code>' . htmlspecialchars($username) . '</code> ساخته شد.</p>';
    }

    $cronHtml = '';
    if ($cron !== null) {
        if (!empty($cron['auto_added'])) {
            $cronStatus = '<div class="alert alert-info"><strong><span class="ok">✔</span> Cron به‌صورت خودکار تنظیم شد</strong> '
                . '(هر ۵ دقیقه یک‌بار). نیازی به اقدام دیگری نیست.</div>';
        } else {
            $cronStatus = '<div class="alert" style="background:#fff7e6;border:1px solid #f0c36d">'
                . '<strong>تنظیم خودکار Cron روی این هاست ممکن نشد</strong> (طبیعی است؛ روی اغلب هاست‌های اشتراکی '
                . '<code>exec</code> غیرفعال است). لطفاً یکی از دو دستور زیر را در بخش <b>Cron Jobs</b> در cPanel '
                . 'با بازه‌ی هر ۵ دقیقه اضافه کنید:</div>';
        }
        $cronHtml = '<div style="margin-top:18px">
          <h3>تنظیم پردازش خودکار مقالات هوش مصنوعی (Cron)</h3>
          ' . $cronStatus . '
          <p style="margin-bottom:4px"><b>گزینه ۱ (توصیه‌شده) — اجرای مستقیم PHP:</b></p>
          <pre dir="ltr" style="background:#0d1117;color:#e6edf3;padding:12px;border-radius:8px;overflow:auto">' . htmlspecialchars($cron['cli_command']) . '</pre>
          <p style="margin-bottom:4px"><b>گزینه ۲ — فراخوانی از طریق آدرس (اگر هاست فقط URL می‌پذیرد):</b></p>
          <pre dir="ltr" style="background:#0d1117;color:#e6edf3;padding:12px;border-radius:8px;overflow:auto">' . htmlspecialchars($cron['http_command']) . '</pre>
          <p style="color:#666;font-size:13px">توجه: حتی بدون Cron هم می‌توانید از دکمه‌ی «تولید» در پنل، مقاله‌ها را به‌صورت دستی و لحظه‌ای بسازید؛ Cron فقط برای پردازش خودکار صف است.</p>
        </div>';
    }

    $body = step_indicator('done') . '<div class="content">
    <div class="alert alert-info">
      <h2 style="margin-top:0"><span class="ok">✔</span> نصب با موفقیت انجام شد</h2>
      ' . $message . '
      <p>برای امنیت، دسترسی به این نصاب از این پس مسدود است.</p>
    </div>
    ' . $cronHtml . '
    <div style="margin-top:18px">
      <a class="btn" href="/admin/">ورود به پنل مدیریت</a>
      <a class="btn" style="background:#555" href="/">مشاهده سایت</a>
    </div>
    </div>';
    render_layout('اتمام نصب', $body);
}
