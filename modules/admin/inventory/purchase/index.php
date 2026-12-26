<?php
// C:\xampp\htdocs\roots_hospital\modules\admin\inventory\purchase\index.php
require_once __DIR__ . '/../../../../config/db.php';
check_admin_module_access('inventory', 'view');
ensure_inventory_purchase_tables($conn);

$pageTitle = 'Inventory Purchase';

require_once __DIR__ . '/../../../../includes/header.php';
?>
<div class="container-fluid py-3">
    <h6 class="mb-4 fw-semibold text-dark">Inventory Purchase</h6>
    <?php require __DIR__ . '/form.php'; ?>
</div>

<?php require_once __DIR__ . '/../../../../includes/footer.php'; ?>
