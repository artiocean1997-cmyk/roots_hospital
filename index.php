<?php
// C:\xampp\htdocs\roots_hospital\index.php
$pageTitle = "Dashboard";
require_once __DIR__ . '/includes/header.php';

require __DIR__ . '/modules/reports/daily_activity_data.php';
$daResetUrl = BASE_URL . '/dashboard';
$daLimit = 10;
?>

<div class="dashboard-container">

    <!-- Section 1: Daily Activity Details -->
    <div class="section-card">
        <?php require __DIR__ . '/modules/reports/daily_activity_view.php'; ?>
    </div>

    <!-- Section 2: Things that need your attention -->
    <div class="section-card">
        <?php require __DIR__ . '/modules/reports/dashboard_attention.php'; ?>
    </div>

</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
