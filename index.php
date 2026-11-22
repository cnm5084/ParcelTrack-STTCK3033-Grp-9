<?php
declare(strict_types=1);

// Get the ParcelTrack project folder.
$scriptName = str_replace(
    '\\',
    '/',
    $_SERVER['SCRIPT_NAME'] ?? ''
);

$projectBase = rtrim(dirname($scriptName), '/');

if ($projectBase === '.') {
    $projectBase = '';
}

// Redirect directly to the public homepage.
header(
    'Location: ' . $projectBase . '/public/index.php',
    true,
    302
);

exit;
