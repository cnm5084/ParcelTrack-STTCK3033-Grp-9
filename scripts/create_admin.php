<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../src/bootstrap.php';

if ($argc < 3) {
    fwrite(STDERR, "Usage: php tools/create_admin.php \"Admin Name\" admin@example.com\n");
    exit(1);
}
$name = trim($argv[1]);
$email = strtolower(trim($argv[2]));
if ($name === '' || mb_strlen($name) > 100 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "Invalid name or email.\n");
    exit(1);
}
fwrite(STDOUT, "Enter initial admin password (minimum 10 characters): ");
$password = trim((string)fgets(STDIN));
if (strlen($password) < 10 || strlen($password) > 72) {
    fwrite(STDERR, "\nPassword must be 10 to 72 bytes.\n");
    exit(1);
}
$stmt = db()->prepare(
    "INSERT INTO users(full_name,email,password_hash,role,is_active)
     VALUES(?,?,?,'admin',1)"
);
$stmt->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT)]);
$id = (int)db()->lastInsertId();
audit('USER_CREATED', $id, null, 'Initial administrator account created by CLI');
fwrite(STDOUT, "\nAdmin account created. User ID: {$id}\n");
