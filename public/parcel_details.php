<?php
declare(strict_types=1);
require_once __DIR__ . '/../src/bootstrap.php';
require_once __DIR__ . '/../src/auth.php';
$user = auth_require_role('seller');
$id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
if (!$id) stop(400, 'Invalid parcel reference.');
$stmt = db()->prepare('SELECT * FROM parcels WHERE parcel_id=? AND seller_id=? LIMIT 1');
$stmt->execute([(int)$id, (int)$user['user_id']]);
$parcel = $stmt->fetch();
if (!$parcel) {
    audit('ACCESS_DENIED', (int)$user['user_id'], (int)$id, 'Parcel ownership check failed');
    stop(404, 'Parcel unavailable.');
}
$stmt = db()->prepare('SELECT status,changed_at FROM parcel_status_history WHERE parcel_id=? ORDER BY changed_at,history_id');
$stmt->execute([(int)$id]);
$history = $stmt->fetchAll();
top('Parcel details');
?>
<dl>
<?php foreach ([
  'tracking_no'=>'Tracking number','recipient_name'=>'Recipient','recipient_phone'=>'Phone',
  'recipient_address'=>'Address','weight_kg'=>'Weight in kg','current_status'=>'Current status'
] as $key=>$label): ?>
<dt><?=esc($label)?></dt><dd><?=nl2br(esc($parcel[$key]))?></dd>
<?php endforeach; ?>
</dl>
<h2>Delivery history</h2>
<?php if ($history): ?><ol>
<?php foreach ($history as $item): ?><li><?=esc($item['status'])?> — <?=esc(local_time($item['changed_at']))?></li><?php endforeach; ?>
</ol><?php else: ?><p>No delivery history is available.</p><?php endif; ?>
<p><small>Times are displayed in Malaysia time.</small></p>
<p><a href="<?=esc(app_url('my_parcels.php'))?>">Back to my parcels</a></p>
<?php bottom(); ?>