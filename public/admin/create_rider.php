<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/bootstrap.php';
require_once __DIR__ . '/../../src/auth.php';

$admin = auth_require_role('admin');

$errors = [];

$name = '';
$email = '';
$phone = '';
$role = 'rider';

$temporaryPassword = '';
$createdRole = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();

    $name = field($_POST, 'full_name');
    $email = strtolower(field($_POST, 'email'));
    $phone = field($_POST, 'phone');
    $role = field($_POST, 'role');

    // Validate name
    if (
        $name === '' ||
        !mb_check_encoding($name, 'UTF-8') ||
        mb_strlen($name) > 100 ||
        preg_match('/\p{C}/u', $name)
    ) {
        $errors[] = 'Enter a valid name (maximum 100 characters).';
    }

    // Validate email
    if (
        !filter_var($email, FILTER_VALIDATE_EMAIL) ||
        strlen($email) > 254
    ) {
        $errors[] = 'Enter a valid email address.';
    }

    // Validate phone
    if (
        $phone !== '' &&
        !preg_match('/\A[0-9+()\s-]{7,20}\z/', $phone)
    ) {
        $errors[] = 'Enter a valid phone number.';
    }

    // Only allow Rider or Admin creation
    if (!in_array($role, ['rider', 'admin'], true)) {
        $errors[] = 'Invalid account role selected.';
    }

    if (!$errors) {
        $temporaryPassword = rtrim(
            strtr(base64_encode(random_bytes(18)), '+/', '-_'),
            '='
        );

        $passwordHash = password_hash(
            $temporaryPassword,
            PASSWORD_DEFAULT
        );

        if ($passwordHash === false) {
            throw new RuntimeException(
                'Unable to generate password hash.'
            );
        }

        try {
            $stmt = db()->prepare(
                "INSERT INTO users (
                    full_name,
                    email,
                    phone,
                    password_hash,
                    role,
                    is_active,
                    must_change_pwd,
                    created_by
                ) VALUES (?, ?, ?, ?, ?, 1, 1, ?)"
            );

            $stmt->execute([
                $name,
                $email,
                $phone !== '' ? $phone : null,
                $passwordHash,
                $role,
                (int) $admin['user_id']
            ]);

            // Record account creation
            audit(
                'USER_CREATED',
                (int) $admin['user_id']
            );

            $createdRole = ucfirst($role);

            // Clear form values
            $name = '';
            $email = '';
            $phone = '';
            $role = 'rider';

        } catch (PDOException $e) {
            $temporaryPassword = '';

            if (($e->errorInfo[1] ?? 0) === 1062) {
                $errors[] = 'An account with this email already exists.';
            } else {
                throw $e;
            }
        }
    }
}

top('Create User Account');

foreach ($errors as $error) {
    echo '<p class="error">' . esc($error) . '</p>';
}

if ($temporaryPassword !== '') {
    echo '<div class="notice">';

    echo '<strong>' . esc($createdRole) .
        ' account created successfully.</strong>';

    echo '<p>Temporary password (copy it now):</p>';

    echo '<code>' . esc($temporaryPassword) . '</code>';

    echo '<p>The user must change this password at first login.</p>';

    echo '</div>';
}
?>

<form method="post">

    <input
        type="hidden"
        name="csrf_token"
        value="<?= esc(csrf()) ?>"
    >

    <fieldset class="role-fieldset">
        <legend>Account Role</legend>

        <div class="role-options">

            <label class="role-option">
                <input
                    type="radio"
                    name="role"
                    value="rider"
                    required
                    <?= $role === 'rider' ? 'checked' : '' ?>
                >
                <span>Rider</span>
            </label>

            <label class="role-option">
                <input
                    type="radio"
                    name="role"
                    value="admin"
                    required
                    <?= $role === 'admin' ? 'checked' : '' ?>
                >
                <span>Admin</span>
            </label>

        </div>
    </fieldset>

    <label>
        Full Name

        <input
            type="text"
            name="full_name"
            maxlength="100"
            required
            value="<?= esc($name) ?>"
        >
    </label>

    <label>
        Email Address

        <input
            type="email"
            name="email"
            maxlength="254"
            required
            value="<?= esc($email) ?>"
        >
    </label>

    <label>
        Phone (optional)

        <input
            type="text"
            name="phone"
            maxlength="20"
            value="<?= esc($phone) ?>"
        >
    </label>

    <button type="submit">Create Account</button>

</form>

<?php bottom(); ?>
