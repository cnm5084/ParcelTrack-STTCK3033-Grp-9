<?php
declare(strict_types=1);

function auth_current_user(): ?array
{
    static $loaded = false;
    static $current = null;

    if ($loaded) {
        return $current;
    }

    $loaded = true;

    $id = $_SESSION['user_id'] ?? null;

    if (
        !is_scalar($id) ||
        !ctype_digit((string) $id) ||
        (int) $id < 1
    ) {
        return null;
    }

    $stmt = db()->prepare(
        'SELECT user_id, full_name, email, phone, role,
                is_active, must_change_pwd
         FROM users
         WHERE user_id = ?
         LIMIT 1'
    );

    $stmt->execute([(int) $id]);
    $user = $stmt->fetch();

    if (!$user || (int) $user['is_active'] !== 1) {
        $_SESSION = [];
        return null;
    }

    $current = $user;

    return $current;
}

function auth_require_login(): array
{
    $user = auth_current_user();

    if (!$user) {
        header('Location: ' . app_url('login.php'), true, 302);
        exit;
    }

    $page = basename($_SERVER['SCRIPT_NAME'] ?? '');

    if (
        (int) $user['must_change_pwd'] === 1 &&
        !in_array(
            $page,
            ['change_password.php', 'logout.php'],
            true
        )
    ) {
        header(
            'Location: ' . app_url('change_password.php'),
            true,
            302
        );
        exit;
    }

    return $user;
}

function auth_require_role(string $requiredRole): array
{
    $user = auth_require_login();

    if ($user['role'] !== $requiredRole) {
        audit('ACCESS_DENIED', (int) $user['user_id']);

        stop(
            403,
            'You do not have permission to access this page.'
        );
    }

    return $user;
}
