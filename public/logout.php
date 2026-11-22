<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';

// Direct access should redirect to login.
// Logging out must use POST.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . app_url('login.php'), true, 302);
    exit;
}

// Verify the CSRF token.
check_csrf();

// Record logout without depending on auth_current_user().
$userId = $_SESSION['user_id'] ?? null;

if (
    is_scalar($userId) &&
    ctype_digit((string) $userId) &&
    (int) $userId > 0
) {
    audit('LOGOUT', (int) $userId);
}

// Clear all session data.
$_SESSION = [];

// Remove the session cookie.
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();

    setcookie(
        session_name(),
        '',
        [
            'expires' => time() - 42000,
            'path' => $params['path'],
            'domain' => $params['domain'],
            'secure' => $params['secure'],
            'httponly' => $params['httponly'],
            'samesite' => $params['samesite'] ?? 'Lax'
        ]
    );
}

// Destroy the session.
session_destroy();

// Redirect to login after successful logout.
header('Location: ' . app_url('login.php'), true, 303);
exit;
