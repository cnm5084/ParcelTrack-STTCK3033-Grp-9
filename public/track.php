<?php
declare(strict_types=1);
require_once __DIR__ . '/../src/bootstrap.php';
require_once __DIR__ . '/../src/auth.php';
$token = '';
$message = '';
$rows = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    if (!tracking_limit()) {
        audit('TRACKING_RATE_LIMITED', null, null);
        header('Retry-After: 60');
        stop(429, 'Too many tracking requests. Please wait one minute.');
    }
    $token = strtoupper(field($_POST, 'tracking_no'));
    if (!preg_match('/\AKC[A-F0-9]{12}\z/', $token)) {
        $message = 'Enter KC followed by 12 hexadecimal characters.';
    } else {
        $stmt = db()->prepare('SELECT status,changed_at FROM v_public_tracking WHERE tracking_no=? ORDER BY changed_at');
        $stmt->execute([$token]);
        $rows = $stmt->fetchAll();
        if (!$rows) $message = 'Tracking information not found.';
    }
}
top('Public parcel tracking');
?>
<p>Enter the parcel tracking number. Public tracking displays status and time only.</p>
<form method="post">
  <input type="hidden" name="csrf_token" value="<?=esc(csrf())?>">
  <label>Tracking number<input name="tracking_no" maxlength="14" required value="<?=esc($token)?>"></label>
  <button type="submit">Track parcel</button>
</form>
<?php if ($message !== ''): ?><p class="error"><?=esc($message)?></p><?php endif; ?>
<?php if ($rows): ?><h2>Delivery history for <?=esc($token)?></h2><ol>
<?php foreach ($rows as $row): ?><li><?=esc($row['status'])?> — <?=esc(local_time($row['changed_at']))?></li><?php endforeach; ?>
</ol><small>Times are displayed in Malaysia time.</small><?php endif; ?>
<?php bottom(); ?>
