<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';
require_once __DIR__ . '/../src/auth.php';

$user = auth_current_user();

top('Welcome to ParcelTrack Lite');
?>

<p>Register parcels, manage your account and check delivery progress from one place.</p>

<div class="cards">

    <section class="card">
        <h2>Public tracking</h2>
        <p>Check parcel status using a tracking number. Recipient contact details are not shown.</p>
        <a class="button-link" href="<?= esc(app_url('track.php')) ?>">
            Track a parcel
        </a>
    </section>

    <?php if (!$user): ?>

        <section class="card">
            <h2>Seller account</h2>
            <p>Log in to register parcels and view parcels belonging to your account.</p>
            <a class="button-link" href="<?= esc(app_url('login.php')) ?>">Login</a>
            <a href="<?= esc(app_url('register.php')) ?>">Create seller account</a>
        </section>

    <?php elseif ($user['role'] === 'seller'): ?>

        <section class="card">
            <h2>Seller workspace</h2>
            <p>Register a new parcel or view your existing parcels.</p>
            <a class="button-link" href="<?= esc(app_url('register_parcel.php')) ?>">Register parcel</a>
            <a href="<?= esc(app_url('my_parcels.php')) ?>">My parcels</a>
        </section>

    <?php elseif ($user['role'] === 'admin'): ?>

        <section class="card">
            <h2>Admin workspace</h2>
            <p>Create rider accounts for the delivery team.</p>
            <a class="button-link" href="<?= esc(app_url('admin/create_rider.php')) ?>">Create rider</a>
        </section>

    <?php else: ?>

        <section class="card">
            <h2>Rider account</h2>
            <p>Your account is active. Rider delivery-update functions are outside this combined M1 + M2 implementation.</p>
        </section>

    <?php endif; ?>

</div>

<?php bottom(); ?>
