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
        <div class="section-title">Things that need your attention</div>
        
        <div class="section-subtabs mt-2">
            <span class="section-subtab active">Inventory</span>
            <span class="section-subtab">Lab Order</span>
            <span class="section-subtab">Tasks</span>
            <span class="section-subtab">Payment Due</span>
        </div>

        <div class="d-flex align-items-center gap-2 mb-3">
            <span class="status-label">Status:</span>
            <select class="select-sm-custom select-status-width">
                <option>Active</option>
                <option>All</option>
            </select>
        </div>

        <!-- Empty state placeholder exactly like screenshot -->
        <div class="empty-state-box">
            Looks like there's nothing to show here
        </div>
    </div>

</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
