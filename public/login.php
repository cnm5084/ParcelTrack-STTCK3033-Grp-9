<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';

/*
|--------------------------------------------------------------------------
| Login Rate Limiting
|--------------------------------------------------------------------------
| Maximum 10 attempts per email and IP address within 60 seconds.
*/

function login_rate_allowed(string $email): bool
{
    $pdo = db();

    $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';

    $identifier = hash(
        'sha256',
        strtolower($email) . '|' . $ip
    );

    $lockName = 'pt-login-' . substr($identifier, 0, 40);

    $stmt = $pdo->prepare('SELECT GET_LOCK(?, 3)');
    $stmt->execute([$lockName]);

    if ((int) $stmt->fetchColumn() !== 1) {
        return false;
    }

    try {
        $stmt = $pdo->prepare(
            "SELECT COUNT(*)
             FROM rate_limits
             WHERE scope = 'login'
             AND identifier = ?
             AND attempted_at > UTC_TIMESTAMP() - INTERVAL 60 SECOND"
        );

        $stmt->execute([$identifier]);

        if ((int) $stmt->fetchColumn() >= 10) {
            return false;
        }

        $stmt = $pdo->prepare(
            "INSERT INTO rate_limits (scope, identifier)
             VALUES ('login', ?)"
        );

        $stmt->execute([$identifier]);

        return true;

    } finally {
        $stmt = $pdo->prepare('SELECT RELEASE_LOCK(?)');
        $stmt->execute([$lockName]);
    }
}

/*
|--------------------------------------------------------------------------
| Login Processing
|--------------------------------------------------------------------------
*/

$error = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    check_csrf();

    $email = strtolower(field($_POST, 'email'));

    $password = (
        isset($_POST['password']) &&
        is_string($_POST['password'])
    ) ? $_POST['password'] : '';

    if (
        strlen($email) > 254 ||
        !filter_var($email, FILTER_VALIDATE_EMAIL) ||
        $password === '' ||
        strlen($password) > 1024
    ) {
        $error = 'Enter a valid email address and password.';

    } elseif (!login_rate_allowed($email)) {

        audit('LOGIN_LOCKED');

        http_response_code(429);

        $error = 'Too many login attempts. Please wait one minute.';

    } else {

        $stmt = db()->prepare(
            'SELECT
                user_id,
                full_name,
                email,
                password_hash,
                role,
                is_active,
                failed_attempts,
                locked_until,
                must_change_pwd
             FROM users
             WHERE email = ?
             LIMIT 1'
        );

        $stmt->execute([$email]);

        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        /*
        |--------------------------------------------------------------------------
        | Invalid Account
        |--------------------------------------------------------------------------
        */

        if (
            !$user ||
            (int) $user['is_active'] !== 1
        ) {
            audit('LOGIN_FAILED');

            $error = 'Email or password is incorrect.';

        /*
        |--------------------------------------------------------------------------
        | Account Lock Check
        |--------------------------------------------------------------------------
        */

        } elseif (
            $user['locked_until'] !== null &&
            strtotime($user['locked_until'] . ' UTC') > time()
        ) {
            audit(
                'LOGIN_LOCKED',
                (int) $user['user_id']
            );

            $error = 'This account is temporarily locked. Please try again later.';

        /*
        |--------------------------------------------------------------------------
        | Password Verification
        |--------------------------------------------------------------------------
        */

        } elseif (
            !password_verify(
                $password,
                $user['password_hash']
            )
        ) {
            $failed = (int) $user['failed_attempts'] + 1;

            if ($failed >= 5) {

                $update = db()->prepare(
                    'UPDATE users
                     SET failed_attempts = 0,
                         locked_until = DATE_ADD(
                             UTC_TIMESTAMP(),
                             INTERVAL 15 MINUTE
                         )
                     WHERE user_id = ?'
                );

                $update->execute([
                    (int) $user['user_id']
                ]);

                audit(
                    'LOGIN_LOCKED',
                    (int) $user['user_id']
                );

                $error = 'Too many incorrect attempts. This account is locked for 15 minutes.';

            } else {

                $update = db()->prepare(
                    'UPDATE users
                     SET failed_attempts = ?
                     WHERE user_id = ?'
                );

                $update->execute([
                    $failed,
                    (int) $user['user_id']
                ]);

                audit(
                    'LOGIN_FAILED',
                    (int) $user['user_id']
                );

                $error = 'Email or password is incorrect.';
            }

        /*
        |--------------------------------------------------------------------------
        | Successful Login
        |--------------------------------------------------------------------------
        */

        } else {

            $update = db()->prepare(
                'UPDATE users
                 SET failed_attempts = 0,
                     locked_until = NULL,
                     last_login_at = UTC_TIMESTAMP()
                 WHERE user_id = ?'
            );

            $update->execute([
                (int) $user['user_id']
            ]);

            // Prevent session fixation.
            session_regenerate_id(true);

            $_SESSION = [
                'user_id' => (int) $user['user_id']
            ];

            audit(
                'LOGIN_SUCCESS',
                (int) $user['user_id']
            );

            // Redirect according to the user's role.
            if ((int) $user['must_change_pwd'] === 1) {

                header(
                    'Location: ' . app_url('change_password.php'),
                    true,
                    303
                );

            } elseif ($user['role'] === 'admin') {

                header(
                    'Location: ' . app_url('admin/create_rider.php'),
                    true,
                    303
                );

            } elseif ($user['role'] === 'seller') {

                header(
                    'Location: ' . app_url('my_parcels.php'),
                    true,
                    303
                );

            } elseif ($user['role'] === 'rider') {

                header(
                    'Location: ' . app_url('index.php'),
                    true,
                    303
                );

            } else {

                stop(403, 'Access denied.');
            }

            exit;
        }
    }
}

/*
|--------------------------------------------------------------------------
| Login Page
|--------------------------------------------------------------------------
*/

top('Login');

if ($error !== '') {
    echo '<p class="error">' . esc($error) . '</p>';
}
?>

<form
    method="post"
    action="<?= esc(app_url('login.php')) ?>"
    autocomplete="on"
>
    <input
        type="hidden"
        name="csrf_token"
        value="<?= esc(csrf()) ?>"
    >

    <label>
        Email address
        <input
            type="email"
            name="email"
            maxlength="254"
            required
            autocomplete="username"
            value="<?= esc($email) ?>"
        >
    </label>

    <label>
        Password
        <input
            type="password"
            name="password"
            maxlength="1024"
            required
            autocomplete="current-password"
        >
    </label>

    <button type="submit">Login</button>
</form>

<p>
    New seller?
    <a href="<?= esc(app_url('register.php')) ?>">
        Create an account
    </a>.
</p>

<?php bottom(); ?>
