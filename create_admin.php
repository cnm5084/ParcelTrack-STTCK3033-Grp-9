<?php
declare(strict_types=1);

require_once __DIR__ . '/src/bootstrap.php';

// Initial admin account details
$fullName = 'System Administrator';
$email = 'admin@parceltrack.com';
$password = 'AdminTemp123!';

// Check whether this admin account already exists
$check = db()->prepare(
    'SELECT user_id FROM users WHERE email = ? LIMIT 1'
);
$check->execute([$email]);

if ($check->fetch()) {
    exit('An account with this email already exists.');
}

// Hash the temporary password
$passwordHash = password_hash($password, PASSWORD_DEFAULT);

if ($passwordHash === false) {
    exit('Unable to generate password hash.');
}

// Create the admin account
$stmt = db()->prepare(
    "INSERT INTO users (
        full_name,
        email,
        password_hash,
        role,
        is_active,
        must_change_pwd
    ) VALUES (?, ?, ?, 'admin', 1, 1)"
);

$stmt->execute([
    $fullName,
    $email,
    $passwordHash
]);

echo 'Admin account created successfully.';
echo '<br>Email: ' . htmlspecialchars($email, ENT_QUOTES, 'UTF-8');
echo '<br>Temporary password: ' . htmlspecialchars($password, ENT_QUOTES, 'UTF-8');
echo '<br>Please log in and change your password immediately.';
