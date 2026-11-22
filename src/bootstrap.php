<?php
declare(strict_types=1);

// Hide PHP errors from website visitors.
ini_set('display_errors', '0');
error_reporting(E_ALL);

date_default_timezone_set('UTC');

// Handle unexpected errors safely.
set_exception_handler(function (Throwable $e): void {
    error_log('ParcelTrack error: ' . get_class($e) . ' | Message: ' . $e->getMessage() . ' | File: ' . $e->getFile() . ' | Line: ' . $e->getLine());
    if (!headers_sent()) {
        http_response_code(503);
    }
    echo 'Service temporarily unavailable. Please try again later.';
});

/*
|--------------------------------------------------------------------------
| Session and Security Headers
|--------------------------------------------------------------------------
*/

if (PHP_SAPI !== 'cli') {

    header('Content-Type: text/html; charset=UTF-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: no-referrer');

    header(
        "Content-Security-Policy: default-src 'self'; " .
        "style-src 'self'; " .
        "form-action 'self'; " .
        "frame-ancestors 'none'; " .
        "base-uri 'none'"
    );

    if (session_status() !== PHP_SESSION_ACTIVE) {

        session_start([
            'use_strict_mode' => 1,
            'cookie_httponly' => true,
            'cookie_samesite' => 'Lax',
            'cookie_secure' => !empty($_SERVER['HTTPS'])
                && $_SERVER['HTTPS'] !== 'off'
        ]);
    }
}

/*
|--------------------------------------------------------------------------
| Application Configuration
|--------------------------------------------------------------------------
*/

function app_config(): array
{
    static $config = null;

    if ($config !== null) {
        return $config;
    }

    $path = getenv('PARCELTRACK_CONFIG');

    if ($path === false || $path === '') {
        $path = 'C:\xampp\parceltrack-private\config.ini';
    }

    if (!is_file($path)) {
        throw new RuntimeException(
            'Configuration file not found.',
            1001
        );
    }

    $config = parse_ini_file(
        $path,
        true,
        INI_SCANNER_RAW
    );

    if (
        !is_array($config) ||
        !isset($config['database']) ||
        !is_array($config['database'])
    ) {
        throw new RuntimeException(
            'Invalid configuration file.',
            1001
        );
    }

    return $config;
}

/*
|--------------------------------------------------------------------------
| Database Connection
|--------------------------------------------------------------------------
*/

function db(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $config = app_config();
    $c = $config['database'];

    foreach (
        ['host', 'port', 'name', 'user', 'password']
        as $key
    ) {
        if (!array_key_exists($key, $c)) {
            throw new RuntimeException(
                'Database configuration is incomplete.',
                1001
            );
        }
    }

    foreach (['host', 'port', 'name', 'user'] as $key) {
        if (!is_string($c[$key]) || $c[$key] === '') {
            throw new RuntimeException(
                'Invalid database configuration.',
                1001
            );
        }
    }

    $dsn = "mysql:host={$c['host']};" .
           "port={$c['port']};" .
           "dbname={$c['name']};" .
           "charset=utf8mb4";

    $pdo = new PDO(
        $dsn,
        (string) $c['user'],
        (string) $c['password'],
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
        ]
    );

    $pdo->exec("SET time_zone = '+00:00'");

    return $pdo;
}

/*
|--------------------------------------------------------------------------
| Output and Input Helpers
|--------------------------------------------------------------------------
*/

// Escape output to prevent HTML injection and XSS.
function esc(mixed $value): string
{
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

// Safely retrieve a string from an input array.
function field(array $source, string $key): string
{
    if (
        !isset($source[$key]) ||
        !is_string($source[$key])
    ) {
        return '';
    }

    return trim($source[$key]);
}

// Stop execution with a safe error message.
function stop(int $status, string $message): never
{
    http_response_code($status);
    exit(esc($message));
}

/*
|--------------------------------------------------------------------------
| Audit Logging
|--------------------------------------------------------------------------
*/

function audit(
    string $event,
    ?int $userId = null,
    ?int $parcelId = null
): void {

    $stmt = db()->prepare(
        'INSERT INTO audit_logs
        (user_id, event_type, parcel_id, ip_address)
        VALUES (?, ?, ?, ?)'
    );

    $stmt->execute([
        $userId,
        $event,
        $parcelId,
        $_SERVER['REMOTE_ADDR'] ?? null
    ]);
}

/*
|--------------------------------------------------------------------------
| CSRF Protection
|--------------------------------------------------------------------------
*/

function csrf(): string
{
    if (!isset($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf'];
}

function check_csrf(): void
{
    $token = field($_POST, 'csrf_token');

    if ($token === '') {
        $token = field($_POST, 'csrf');
    }

    if (
        $token === '' ||
        !hash_equals(csrf(), $token)
    ) {
        stop(
            403,
            'Form expired. Reload the page and try again.'
        );
    }
}

/*
|--------------------------------------------------------------------------
| Malaysian Local Time
|--------------------------------------------------------------------------
*/

function local_time(string $time): string
{
    return (
        new DateTimeImmutable(
            $time,
            new DateTimeZone('UTC')
        )
    )
    ->setTimezone(
        new DateTimeZone('Asia/Kuala_Lumpur')
    )
    ->format('d M Y H:i:s');
}

/*
|--------------------------------------------------------------------------
| Page Layout
|--------------------------------------------------------------------------
*/

// Determine the application URL prefix.
// Supports pages inside nested folders such as /admin/.
function app_url(string $path = ''): string
{
    $script = str_replace(
        '\\',
        '/',
        $_SERVER['SCRIPT_NAME'] ?? ''
    );

    $publicPosition = strpos($script, '/public/');

    if ($publicPosition !== false) {
        $base = substr($script, 0, $publicPosition + 7);
    } else {
        $base = rtrim(dirname($script), '/');
    }

    if ($base === '') {
        $base = '/public';
    }

    return rtrim($base, '/') . '/' . ltrim($path, '/');
}



function top(string $title): void
{
    require_once __DIR__ . '/auth.php';

    $user = null;

    if (isset($_SESSION['user_id'])) {
        $user = auth_current_user();
    }

    echo '<!doctype html>';
    echo '<html lang="en">';
    echo '<head>';
    echo '<meta charset="UTF-8">';
    echo '<meta name="viewport" content="width=device-width, initial-scale=1">';
    echo '<title>' . esc($title) . ' - ParcelTrack</title>';

    echo '<link rel="stylesheet" href="' .
        esc(app_url('assets/style.css')) . '">';

    echo '</head>';
    echo '<body>';
    echo '<main>';

    // Main website banner
    echo '<header class="site-header">';

    // Branding on the left
    echo '<div class="brand-section">';
    echo '<div class="brand-icon">PT</div>';
    echo '<div>';
    echo '<div class="brand-name">ParcelTrack</div>';
    echo '<div class="brand-description">Parcel Delivery Management System</div>';
    echo '</div>';
    echo '</div>';

    // Right side of the banner
    if ($user !== null) {
        $role = ucfirst((string) $user['role']);

        echo '<div class="user-banner">';

        echo '<div class="user-information">';
        echo '<span class="welcome-text">Welcome, ' .
            esc($user['full_name']) . '</span>';

        echo '<span class="user-email">' .
            esc($user['email']) . '</span>';

        echo '</div>';

        echo '<span class="role-badge role-' .
            esc($user['role']) . '">' .
            esc($role) .
            '</span>';

        echo '</div>';

    } else {
        echo '<div class="header-actions">';

        echo '<a class="header-button login-button" href="' .
            esc(app_url('login.php')) . '">Login</a>';

        echo '<a class="header-button register-button" href="' .
            esc(app_url('register.php')) . '">Register</a>';

        echo '</div>';
    }

    echo '</header>';

    // Navigation
    echo '<nav class="main-navigation">';

    echo '<a href="' . esc(app_url('index.php')) . '">Home</a>';
    echo '<a href="' . esc(app_url('track.php')) . '">Public Tracking</a>';

    if ($user !== null) {

        if ($user['role'] === 'seller') {
            echo '<a href="' .
                esc(app_url('my_parcels.php')) .
                '">My Parcels</a>';

            echo '<a href="' .
                esc(app_url('register_parcel.php')) .
                '">Register Parcel</a>';
        }

        if ($user['role'] === 'admin') {
            echo '<a href="' .
                esc(app_url('admin/create_rider.php')) .
                '">Create Accounts</a>';
        }

        echo '<a href="' .
            esc(app_url('change_password.php')) .
            '">Change Password</a>';

        echo '<form method="post" action="' .
            esc(app_url('logout.php')) .
            '" class="logout-form">';

        echo '<input type="hidden" name="csrf_token" value="' .
            esc(csrf()) . '">';

        echo '<button type="submit">Logout</button>';

        echo '</form>';
    }

    echo '</nav>';

    echo '<h1>' . esc($title) . '</h1>';
}



function bottom(): void
{
    echo '</main>';
    echo '</body>';
    echo '</html>';
}

/*
|--------------------------------------------------------------------------
| Seller Authentication Helper
|--------------------------------------------------------------------------
| This helper is retained for compatibility with the M2 parcel pages.
| It checks the session against the database on every request.
*/

function seller(): array
{
    $id = $_SESSION['user_id'] ?? null;

    if (
        !is_scalar($id) ||
        !ctype_digit((string) $id) ||
        (int) $id < 1
    ) {
        stop(
            401,
            'Please log in through Module 1 first.'
        );
    }

    $stmt = db()->prepare(
        'SELECT user_id, full_name, role, is_active,
                must_change_pwd
         FROM users
         WHERE user_id = ?'
    );

    $stmt->execute([(int) $id]);

    $user = $stmt->fetch();

    if (!$user) {
        stop(401, 'Please log in again.');
    }

    if (
        $user['role'] !== 'seller' ||
        (int) $user['is_active'] !== 1 ||
        (int) $user['must_change_pwd'] === 1
    ) {
        audit('ACCESS_DENIED', (int) $user['user_id']);

        stop(403, 'Access denied.');
    }

    return $user;
}

/*
|--------------------------------------------------------------------------
| Public Tracking Rate Limiting
|--------------------------------------------------------------------------
| Maximum 20 tracking attempts per IP within 60 seconds.
*/

function tracking_limit(): bool
{
    $pdo = db();

    $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';

    $lock = 'pt:' . substr(
        hash('sha256', $ip),
        0,
        50
    );

    $stmt = $pdo->prepare(
        'SELECT GET_LOCK(?, 3)'
    );

    $stmt->execute([$lock]);

    if ((int) $stmt->fetchColumn() !== 1) {
        throw new RuntimeException(
            'Tracking limiter is busy.',
            1002
        );
    }

    try {

        $stmt = $pdo->prepare(
            "SELECT COUNT(*)
             FROM rate_limits
             WHERE scope = 'tracking'
             AND identifier = ?
             AND attempted_at >
                 UTC_TIMESTAMP() - INTERVAL 60 SECOND"
        );

        $stmt->execute([$ip]);

        if ((int) $stmt->fetchColumn() >= 20) {
            return false;
        }

        $stmt = $pdo->prepare(
            "INSERT INTO rate_limits
             (scope, identifier)
             VALUES ('tracking', ?)"
        );

        $stmt->execute([$ip]);

        return true;

    } finally {

        $stmt = $pdo->prepare(
            'SELECT RELEASE_LOCK(?)'
        );

        $stmt->execute([$lock]);
    }
}