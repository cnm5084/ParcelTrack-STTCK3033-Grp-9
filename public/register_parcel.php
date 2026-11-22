<?php
declare(strict_types=1);
require_once __DIR__ . '/../src/bootstrap.php';
require_once __DIR__ . '/../src/auth.php';
$user = auth_require_role('seller');
$errors = [];
$values = ['name'=>'','phone'=>'','address'=>'','weight'=>''];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    foreach ($values as $key => $_) $values[$key] = field($_POST, $key);
    foreach (['name'=>100,'address'=>255] as $key=>$max) {
        if ($values[$key] === '' || !mb_check_encoding($values[$key], 'UTF-8') ||
            mb_strlen($values[$key]) > $max ||
            preg_match('/\p{C}/u', str_replace(["\r","\n","\t"], '', $values[$key]))) {
            $errors[] = 'Enter a valid ' . $key . ' (maximum ' . $max . ' characters).';
        }
    }
    $phone = preg_replace('/[\s()-]/', '', $values['phone']);
    if (!preg_match('/\A(?:0[1-9][0-9]{7,9}|\+60[1-9][0-9]{7,9})\z/', $phone)) {
        $errors[] = 'Enter a Malaysian phone number, for example 0123456789 or +60123456789.';
    }
    if (!preg_match('/\A[0-9]{1,3}(?:\.[0-9]{1,2})?\z/', $values['weight']) ||
        (float)$values['weight'] <= 0 || (float)$values['weight'] > 999.99) {
        $errors[] = 'Weight must be 0.01 to 999.99 kg with up to two decimal places.';
    }

    if (!$errors) {
        $pdo = db();
        $createdId = null;
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $tracking = 'KC' . strtoupper(bin2hex(random_bytes(6)));
            try {
                $pdo->beginTransaction();
                $stmt = $pdo->prepare(
                    'INSERT INTO parcels(tracking_no,seller_id,recipient_name,recipient_phone,recipient_address,weight_kg)
                     VALUES(?,?,?,?,?,?)'
                );
                $stmt->execute([$tracking, (int)$user['user_id'], $values['name'], $phone, $values['address'], $values['weight']]);
                $createdId = (int)$pdo->lastInsertId();
                $stmt = $pdo->prepare("INSERT INTO parcel_status_history(parcel_id,status,changed_by) VALUES(?,'Registered',?)");
                $stmt->execute([$createdId, (int)$user['user_id']]);
                audit('PARCEL_REGISTERED', (int)$user['user_id'], $createdId);
                $pdo->commit();
                break;
            } catch (PDOException $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                if (($e->errorInfo[1] ?? 0) === 1062 && $attempt < 4) continue;
                throw $e;
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                throw $e;
            }
        }
        if ($createdId === null) throw new RuntimeException('Could not allocate a tracking number.');
        header('Location: ' . app_url('parcel_details.php?id=' . $createdId), true, 303);
        exit;
    }
}
top('Register parcel');
foreach ($errors as $error) echo '<p class="error">' . esc($error) . '</p>';
?>
<form method="post">
  <input type="hidden" name="csrf_token" value="<?=esc(csrf())?>">
  <label>Recipient name<input name="name" maxlength="100" required value="<?=esc($values['name'])?>"></label>
  <label>Recipient phone<input name="phone" maxlength="20" required value="<?=esc($values['phone'])?>"></label>
  <label>Recipient address<textarea name="address" maxlength="255" required><?=esc($values['address'])?></textarea></label>
  <label>Weight in kg<input name="weight" type="number" min="0.01" max="999.99" step="0.01" required value="<?=esc($values['weight'])?>"></label>
  <button type="submit">Register parcel</button>
</form>
<?php bottom(); ?>
