<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';

$errors = [];

$name = '';
$email = '';
$phone = '';

/*
|--------------------------------------------------------------------------
| Seller Registration
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    check_csrf();

    $name = field($_POST, 'full_name');
    $email = strtolower(field($_POST, 'email'));
    $phone = field($_POST, 'phone');

    $password = (
        isset($_POST['password']) &&
        is_string($_POST['password'])
    ) ? $_POST['password'] : '';

    $confirm = (
        isset($_POST['confirm_password']) &&
        is_string($_POST['confirm_password'])
    ) ? $_POST['confirm_password'] : '';

    // Validate full name.
    if (
        $name === '' ||
        !mb_check_encoding($name, 'UTF-8') ||
        mb_strlen($name, 'UTF-8') > 100 ||
        preg_match('/\p{C}/u', $name)
    ) {
        $errors[] = 'Enter a valid name (maximum 100 characters).';
    }

    // Validate email.
    if (
        !filter_var($email, FILTER_VALIDATE_EMAIL) ||
        strlen($email) > 254
    ) {
        $errors[] = 'Enter a valid email address.';
    }

    // Validate phone number.
    if (
        $phone !== '' &&
        !preg_match('/\A[0-9+()\s-]{7,20}\z/', $phone)
    ) {
        $errors[] = 'Enter a valid phone number.';
    }

    // Validate password length.
    if (mb_strlen($password, 'UTF-8') < 10) {
        $errors[] = 'Password must contain at least 10 characters.';
    }

    // Limit password size for PASSWORD_DEFAULT compatibility.
    if (strlen($password) > 72) {
        $errors[] = 'Password must not exceed 72 bytes.';
    }

    // Validate uppercase letter.
    if (!preg_match('/[A-Z]/', $password)) {
        $errors[] = 'Password must contain at least one uppercase letter.';
    }

    // Validate lowercase letter.
    if (!preg_match('/[a-z]/', $password)) {
        $errors[] = 'Password must contain at least one lowercase letter.';
    }

    // Validate number.
    if (!preg_match('/[0-9]/', $password)) {
        $errors[] = 'Password must contain at least one number.';
    }

    // Validate special symbol.
    if (!preg_match('/[^A-Za-z0-9]/', $password)) {
        $errors[] = 'Password must contain at least one special symbol.';
    }

    // Confirm password.
    if ($password !== $confirm) {
        $errors[] = 'Password confirmation does not match.';
    }

    /*
    |--------------------------------------------------------------------------
    | Insert Seller Account
    |--------------------------------------------------------------------------
    */

    if (!$errors) {

        try {

            $pdo = db();

            $stmt = $pdo->prepare(
                "INSERT INTO users
                (
                    full_name,
                    email,
                    phone,
                    password_hash,
                    role,
                    is_active
                )
                VALUES (?, ?, ?, ?, 'seller', 1)"
            );

            $stmt->execute([
                $name,
                $email,
                $phone !== '' ? $phone : null,
                password_hash($password, PASSWORD_DEFAULT)
            ]);

            $userId = (int) $pdo->lastInsertId();

            // Record seller registration in audit logs.
            audit('USER_CREATED', $userId);

            // Redirect to login after successful registration.
            header(
                'Location: ' . app_url('login.php?registered=1'),
                true,
                303
            );

            exit;

        } catch (PDOException $e) {

            // Handle duplicate email.
            if (($e->errorInfo[1] ?? 0) === 1062) {

                $errors[] = 'An account with this email already exists.';

            } else {

                throw $e;
            }
        }
    }
}

/*
|--------------------------------------------------------------------------
| Registration Form
|--------------------------------------------------------------------------
*/

top('Seller Registration');

foreach ($errors as $error) {
    echo '<p class="error">' . esc($error) . '</p>';
}
?>

<form method="post" action="<?= esc(app_url('register.php')) ?>" autocomplete="on">

    <input
        type="hidden"
        name="csrf_token"
        value="<?= esc(csrf()) ?>"
    >

    <label>
        Full Name
        <input
            type="text"
            name="full_name"
            maxlength="100"
            required
            value="<?= esc($name) ?>"
            autocomplete="name"
        >
    </label>

    <label>
        Email
        <input
            type="email"
            name="email"
            maxlength="254"
            required
            value="<?= esc($email) ?>"
            autocomplete="email"
        >
    </label>

    <label>
        Phone (Optional)
        <input
            type="text"
            name="phone"
            maxlength="20"
            value="<?= esc($phone) ?>"
            autocomplete="tel"
        >
    </label>

    <label>
        Password
        <input
            type="password"
            id="password"
            name="password"
            minlength="10"
            maxlength="72"
            required
            autocomplete="new-password"
        >
    </label>

    <div class="password-requirements">
        <p>Password requirements:</p>
        <ul>
            <li id="req-length">
                <span>✗</span> At least 10 characters
            </li>
            <li id="req-upper">
                <span>✗</span> At least one uppercase letter (A-Z)
            </li>
            <li id="req-lower">
                <span>✗</span> At least one lowercase letter (a-z)
            </li>
            <li id="req-number">
                <span>✗</span> At least one number (0-9)
            </li>
            <li id="req-symbol">
                <span>✗</span> At least one special symbol (!@#$%)
            </li>
        </ul>
    </div>

    <label>
        Confirm Password
        <input
            type="password"
            name="confirm_password"
            minlength="10"
            maxlength="72"
            required
            autocomplete="new-password"
        >
    </label>

    <button type="submit">
        Create Seller Account
    </button>

</form>

cks and keep only this one:

<script src="<?= esc(app_url('js/password-requirements.js')) ?>" defer></script>

<?php bottom(); ?>