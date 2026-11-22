<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';
require_once __DIR__ . '/../src/auth.php';

// Require login for seller, rider and admin.
$user = auth_require_login();

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Verify CSRF token.
    check_csrf();

    $current = isset($_POST['current_password'])
        && is_string($_POST['current_password'])
        ? $_POST['current_password']
        : '';

    $new = isset($_POST['new_password'])
        && is_string($_POST['new_password'])
        ? $_POST['new_password']
        : '';

    $confirm = isset($_POST['confirm_password'])
        && is_string($_POST['confirm_password'])
        ? $_POST['confirm_password']
        : '';

    // Retrieve the current password hash.
    $stmt = db()->prepare(
        'SELECT password_hash
         FROM users
         WHERE user_id = ?
         LIMIT 1'
    );

    $stmt->execute([(int) $user['user_id']]);

    $hash = $stmt->fetchColumn();

    if (!is_string($hash) || !password_verify($current, $hash)) {
        $errors[] = 'Current password is incorrect.';
    }

   // Validate new password.
if (mb_strlen($new, 'UTF-8') < 10) {
    $errors[] = 'New password must contain at least 10 characters.';
}

if (strlen($new) > 72) {
    $errors[] = 'New password must not exceed 72 bytes.';
}

if (!preg_match('/[A-Z]/', $new)) {
    $errors[] = 'New password must contain at least one uppercase letter.';
}

if (!preg_match('/[a-z]/', $new)) {
    $errors[] = 'New password must contain at least one lowercase letter.';
}

if (!preg_match('/[0-9]/', $new)) {
    $errors[] = 'New password must contain at least one number.';
}

if (!preg_match('/[^A-Za-z0-9]/', $new)) {
    $errors[] = 'New password must contain at least one special symbol.';
}

    // Confirm password.
    if ($new !== $confirm) {
        $errors[] = 'New password confirmation does not match.';
    }

    // Prevent reusing the current password.
    if (
        is_string($hash) &&
        $new !== '' &&
        password_verify($new, $hash)
    ) {
        $errors[] = 'Choose a password different from your current password.';
    }

    if (!$errors) {

        // Generate a secure password hash.
        $newHash = password_hash($new, PASSWORD_DEFAULT);

        if ($newHash === false) {
            $errors[] = 'Unable to update password. Please try again.';
        } else {

            // Update password and reset forced password change.
            $stmt = db()->prepare(
                'UPDATE users
                 SET password_hash = ?,
                     must_change_pwd = 0,
                     password_changed_at = UTC_TIMESTAMP()
                 WHERE user_id = ?'
            );

            $stmt->execute([
                $newHash,
                (int) $user['user_id']
            ]);

            // Regenerate session ID.
            session_regenerate_id(true);

            // Rotate CSRF token.
            unset($_SESSION['csrf']);

            // Record password change.
            audit(
                'PASSWORD_CHANGE',
                (int) $user['user_id']
            );

            // Redirect after successful password change.
            header(
                'Location: ' . app_url('index.php?password_changed=1'),
                true,
                303
            );
            exit;
        }
    }
}

// Display page.
top('Change password');

foreach ($errors as $error) {
    echo '<p class="error">' . esc($error) . '</p>';
}
?>

<form method="post">
    <input
        type="hidden"
        name="csrf_token"
        value="<?= esc(csrf()) ?>"
    >

    <label>
        Current password
        <input
            type="password"
            name="current_password"
            required
            autocomplete="current-password"
        >
    </label>

    <label>
    New password
    <input
        type="password"
        id="new_password"
        name="new_password"
        minlength="10"
        maxlength="72"
        required
        autocomplete="new-password"
    >
</label>

<div class="password-requirements">
    <p>Password requirements:</p>
    <ul>
        <li id="req-new-length"><span>✗</span> At least 10 characters</li>
        <li id="req-new-upper"><span>✗</span> At least one uppercase letter (A-Z)</li>
        <li id="req-new-lower"><span>✗</span> At least one lowercase letter (a-z)</li>
        <li id="req-new-number"><span>✗</span> At least one number (0-9)</li>
        <li id="req-new-symbol"><span>✗</span> At least one special symbol (!@#$%)</li>
    </ul>
</div>

    <label>
        Confirm new password
        <input
            type="password"
            name="confirm_password"
            minlength="10"
            maxlength="72"
            required
            autocomplete="new-password"
        >
    </label>

    <button type="submit">Update password</button>
</form>
<script src="<?= esc(app_url('js/change-password-requirements.js')) ?>" defer></script>
<?php bottom(); ?>
