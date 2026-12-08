<?php
// C:\xampp\htdocs\roots_hospital\modules\inventory\index.php
$pageTitle = "Inventory & Dental Consumables";
require_once __DIR__ . '/../../includes/header.php';

$error = '';
$success = '';

// Handle add item
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add') {
    $item_name = clean_input($conn, $_POST['item_name'] ?? '');
    $category = clean_input($conn, $_POST['category'] ?? 'Consumable');
    $sku = clean_input($conn, $_POST['sku'] ?? '');
    $current_stock = intval($_POST['current_stock'] ?? 0);
    $min_stock_alert = intval($_POST['min_stock_alert'] ?? 5);
    $unit = clean_input($conn, $_POST['unit'] ?? 'pcs');
    $cost_per_unit = floatval($_POST['cost_per_unit'] ?? 0);
    $supplier = clean_input($conn, $_POST['supplier'] ?? '');
    $expiry_date = clean_input($conn, $_POST['expiry_date'] ?? '');

    if (!empty($item_name)) {
        $expSql = !empty($expiry_date) ? "'$expiry_date'" : "NULL";
        $sql = "INSERT INTO inventory (item_name, category, sku, current_stock, min_stock_alert, unit, cost_per_unit, supplier, expiry_date) 
                VALUES ('$item_name', '$category', '$sku', $current_stock, $min_stock_alert, '$unit', $cost_per_unit, '$supplier', $expSql)";
        if (mysqli_query($conn, $sql)) {
            $success = "Item <strong>$item_name</strong> added to dental stock!";
        } else {
            $error = "Error: " . mysqli_error($conn);
        }
    }
}

// Handle quick stock update (+ / -)
if (isset($_GET['update_stock']) && isset($_GET['id'])) {
    $itemId = intval($_GET['id']);
    $qtyChange = intval($_GET['update_stock']);
    mysqli_query($conn, "UPDATE inventory SET current_stock = GREATEST(0, current_stock + ($qtyChange)) WHERE id = $itemId");
    header("Location: " . BASE_URL . "/inventory");
    exit();
}

$inventoryRes = mysqli_query($conn, "SELECT * FROM inventory ORDER BY id DESC");
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h4 class="fw-bold mb-1 text-dark">Dental Inventory & Materials Store</h4>
        <p class="text-muted small mb-0">Track composite resins, needles, gloves, implants, burs and low-stock alerts.</p>
    </div>
    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addItemModal">
        <i class="fa-solid fa-plus me-1"></i> Add Material / Item
    </button>
</div>

<?php if (!empty($success)): ?>
    <div class="alert alert-success py-2 small mb-4"><?php echo $success; ?></div>
<?php endif; ?>
<?php if (!empty($error)): ?>
    <div class="alert alert-danger py-2 small mb-4"><?php echo $error; ?></div>
<?php endif; ?>

<div class="content-card">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr class="small text-muted text-uppercase">
                    <th>Material / Item Name</th>
                    <th>Category</th>
                    <th>In Stock</th>
                    <th>Unit Cost</th>
                    <th>Supplier</th>
                    <th>Expiry Date</th>
                    <th>Stock Status</th>
                    <th class="text-end">Quick Adjust</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($inventoryRes && mysqli_num_rows($inventoryRes) > 0): ?>
                    <?php while ($row = mysqli_fetch_assoc($inventoryRes)): ?>
                        <tr>
                            <td>
                                <div class="fw-bold text-dark"><?php echo htmlspecialchars($row['item_name']); ?></div>
                                <small class="text-muted">SKU: <?php echo htmlspecialchars($row['sku'] ?: 'NA'); ?></small>
                            </td>
                            <td>
                                <span class="badge bg-light text-secondary border"><?php echo htmlspecialchars($row['category']); ?></span>
                            </td>
                            <td>
                                <strong class="fs-6"><?php echo $row['current_stock']; ?></strong> <small class="text-muted"><?php echo htmlspecialchars($row['unit']); ?></small>
                            </td>
                            <td>
                                ₹<?php echo number_format($row['cost_per_unit'], 2); ?>
                            </td>
                            <td class="small text-muted">
                                <?php echo htmlspecialchars($row['supplier'] ?: '-'); ?>
                            </td>
                            <td class="small">
                                <?php if (!empty($row['expiry_date'])): ?>
                                    <span class="<?php echo (strtotime($row['expiry_date']) < time()) ? 'text-danger fw-bold' : 'text-dark'; ?>">
                                        <?php echo date('M Y', strtotime($row['expiry_date'])); ?>
                                    </span>
                                <?php else: ?>
                                    <span class="text-muted">-</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($row['current_stock'] <= $row['min_stock_alert']): ?>
                                    <span class="badge bg-danger-subtle text-danger border border-danger-subtle">
                                        <i class="fa-solid fa-triangle-exclamation me-1"></i> Low Stock
                                    </span>
                                <?php else: ?>
                                    <span class="badge bg-success-subtle text-success">Adequate</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end">
                                <div class="btn-group btn-group-sm">
                                    <a href="<?php echo BASE_URL; ?>/inventory?id=<?php echo $row['id']; ?>&update_stock=-1" class="btn btn-outline-danger" title="Consume 1">
                                        <i class="fa-solid fa-minus"></i>
                                    </a>
                                    <a href="<?php echo BASE_URL; ?>/inventory?id=<?php echo $row['id']; ?>&update_stock=1" class="btn btn-outline-success" title="Restock 1">
                                        <i class="fa-solid fa-plus"></i>
                                    </a>
                                </div>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="8" class="text-center py-5 text-muted">No materials found in inventory. Click "Add Material / Item" to add stock items.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Modal: Add Item -->
<div class="modal fade" id="addItemModal" tabindex="-1">
    <div class="modal-dialog">
        <form method="POST" action="" class="modal-content">
            <input type="hidden" name="action" value="add">
            <div class="modal-header">
                <h5 class="modal-title fw-bold">Add Dental Stock Item</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Item Name <span class="text-danger">*</span></label>
                    <input type="text" name="item_name" class="form-control" placeholder="e.g. 3M Filtek Z250 Composite Shade A2" required>
                </div>
                <div class="row g-2 mb-3">
                    <div class="col-6">
                        <label class="form-label small fw-semibold">Category</label>
                        <select name="category" class="form-select">
                            <option value="Consumable">Consumable</option>
                            <option value="Restorative">Restorative</option>
                            <option value="Endodontic">Endodontic</option>
                            <option value="Surgical">Surgical</option>
                            <option value="Equipment">Equipment / Tools</option>
                        </select>
                    </div>
                    <div class="col-6">
                        <label class="form-label small fw-semibold">SKU / Code</label>
                        <input type="text" name="sku" class="form-control" placeholder="e.g. CMP-3M-A2">
                    </div>
                </div>
                <div class="row g-2 mb-3">
                    <div class="col-4">
                        <label class="form-label small fw-semibold">Opening Stock</label>
                        <input type="number" name="current_stock" class="form-control" value="10" min="0">
                    </div>
                    <div class="col-4">
                        <label class="form-label small fw-semibold">Alert Minimum</label>
                        <input type="number" name="min_stock_alert" class="form-control" value="5" min="1">
                    </div>
                    <div class="col-4">
                        <label class="form-label small fw-semibold">Unit</label>
                        <input type="text" name="unit" class="form-control" value="pcs">
                    </div>
                </div>
                <div class="row g-2 mb-3">
                    <div class="col-6">
                        <label class="form-label small fw-semibold">Cost Per Unit (₹)</label>
                        <input type="number" step="0.01" name="cost_per_unit" class="form-control" value="150.00">
                    </div>
                    <div class="col-6">
                        <label class="form-label small fw-semibold">Expiry Date</label>
                        <input type="date" name="expiry_date" class="form-control">
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Supplier / Vendor</label>
                    <input type="text" name="supplier" class="form-control" placeholder="e.g. Rajkot Dental Supply Corp">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Save to Stock</button>
            </div>
        </form>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
