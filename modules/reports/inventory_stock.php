<?php
require_once __DIR__ . '/../../config/db.php';
check_report_access('inventory');
ensure_inventory_purchase_tables($conn);
ensure_inventory_item_reorder_columns($conn);

$pageTitle = 'Center Inventory Items';

$statusOptions = ['Active' => 'Active', 'Inactive' => 'Inactive', 'All' => 'All'];
$status = isset($statusOptions[$_GET['status'] ?? '']) ? $_GET['status'] : 'Active';
$reorderOnly = !empty($_GET['reorder_only']);

$clinicTitle = 'Roots dental clinic';
$clinicPhone = '';
$centerName = '';
$clinicRes = @mysqli_query($conn, "SELECT clinic_name, center_name, phone FROM clinic_settings ORDER BY id ASC LIMIT 1");
if ($clinicRes && ($c = mysqli_fetch_assoc($clinicRes))) {
    $clinicTitle = $c['clinic_name'] ?: $clinicTitle;
    $clinicPhone = trim($c['phone'] ?? '');
    $centerName = trim($c['center_name'] ?? '');
}
$centerName = $centerName ?: $clinicTitle;

$lastPrice = [];
$pRes = @mysqli_query($conn, "SELECT pi.item_id, pi.price FROM inventory_purchase_items pi
                              INNER JOIN inventory_purchases p ON p.id = pi.purchase_id
                              ORDER BY p.bill_date ASC, p.id ASC, pi.id ASC");
while ($pRes && ($r = mysqli_fetch_assoc($pRes))) {
    $lastPrice[intval($r['item_id'])] = floatval($r['price']);
}

$where = ['1=1'];
if ($status === 'Active') $where[] = 'i.is_active = 1';
if ($status === 'Inactive') $where[] = 'i.is_active = 0';
if ($reorderOnly) $where[] = 'i.reorder_level IS NOT NULL AND i.stock_count <= i.reorder_level';

$rows = [];
$iRes = @mysqli_query($conn, "SELECT i.id, i.item_name, i.uom_code, i.stock_count, i.reorder_level, i.reorder_qty, c.category_name
                              FROM inventory_items i
                              LEFT JOIN inventory_categories c ON c.id = i.category_id
                              WHERE " . implode(' AND ', $where) . "
                              ORDER BY i.item_name ASC");
while ($iRes && ($it = mysqli_fetch_assoc($iRes))) {
    $id = intval($it['id']);
    $rows[] = [
        'id' => $id,
        'name' => trim($it['item_name'] ?? ''),
        'category' => trim($it['category_name'] ?? ''),
        'stock' => intval($it['stock_count']),
        'rol' => $it['reorder_level'] === null ? null : intval($it['reorder_level']),
        'roq' => $it['reorder_qty'] === null ? null : intval($it['reorder_qty']),
        'last_purchase' => $lastPrice[$id] ?? null,
    ];
}

$fmtOpt = fn($n) => $n === null ? '-' : (string) $n;
$fmtPrice = fn($n) => $n === null ? '-' : number_format($n, 1, '.', '');

if (($_GET['export'] ?? '') === 'excel') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="Inventory_Stock_' . date('Ymd') . '.csv"');
    header('Pragma: no-cache');
    header('Expires: 0');
    $output = fopen('php://output', 'w');
    fputs($output, "\xEF\xBB\xBF");
    fputcsv($output, ['ITEM NAME', 'CATEGORY', 'CURRENT STOCK', 'ROL', 'ROQ', 'LAST PURCHASE']);
    foreach ($rows as $r) {
        fputcsv($output, [$r['name'], $r['category'], $r['stock'], $fmtOpt($r['rol']), $fmtOpt($r['roq']), $fmtPrice($r['last_purchase'])]);
    }
    fputcsv($output, ['Total: ' . count($rows)]);
    fclose($output);
    exit();
}

$baseQuery = ['status' => $status, 'reorder_only' => $reorderOnly ? 1 : null];
$pageUrl = BASE_URL . '/inventory-stock-report';

require_once __DIR__ . '/../../includes/header.php';
?>
<style>
    .isr-filter-row { display: flex; flex-wrap: wrap; align-items: flex-end; gap: 12px; }
    .isr-filter-row .form-label { font-size: 0.7rem; color: #334155; margin-bottom: 2px; }
    .isr-filter-row .form-select { min-width: 120px; }
    .isr-filter-row .isr-check { font-size: 0.8rem; color: #334155; padding-bottom: 5px; display: flex; align-items: center; gap: 8px; margin: 0; cursor: pointer; }
    .isr-table-box { max-width: 760px; }
    .isr-table th { white-space: nowrap; font-size: 0.66rem; padding: 8px 14px; }
    .isr-table td { font-size: 0.78rem; padding: 6px 14px; white-space: nowrap; }
    .isr-table th.isr-narrow, .isr-table td.isr-narrow { width: 40px; padding-left: 6px; padding-right: 6px; text-align: center; }
    .isr-table th.isr-sortable { cursor: pointer; user-select: none; }
    .isr-table th.isr-sortable i { margin-left: 6px; color: #94a3b8; }
    .isr-table th.isr-sortable.asc i, .isr-table th.isr-sortable.desc i { color: #334155; }
    .isr-table tfoot td { background: #e5e7eb; font-weight: 500; }
    .isr-print-header { display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; }
    .isr-print-clinic { text-align: right; color: var(--theme-primary); font-size: 0.9rem; }
    @media print {
        @page { size: A4 portrait; margin: 10mm; }
    }
</style>

<div class="container-fluid py-3">
    <div class="d-flex align-items-start justify-content-between mb-3">
        <div>
            <h4 class="mb-2 fw-semibold text-primary">Center Inventory Items</h4>
            <form method="GET" action="" class="isr-filter-row no-print">
                <label class="isr-check">
                    Show Reorder Item Only
                    <input type="checkbox" name="reorder_only" value="1" class="form-check-input m-0" <?php echo $reorderOnly ? 'checked' : ''; ?>>
                </label>
                <div>
                    <label class="form-label d-block">Center</label>
                    <select class="form-select form-select-sm" style="min-width: 180px;">
                        <option selected><?php echo htmlspecialchars($centerName); ?></option>
                    </select>
                </div>
                <div>
                    <label class="form-label d-block">Status</label>
                    <select name="status" class="form-select form-select-sm">
                        <?php foreach ($statusOptions as $sKey => $sLabel): ?>
                            <option value="<?php echo $sKey; ?>" <?php echo $status === $sKey ? 'selected' : ''; ?>><?php echo $sLabel; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <button type="submit" class="btn btn-primary btn-sm px-4">View</button>
                <a href="<?php echo htmlspecialchars($pageUrl); ?>" class="btn btn-secondary btn-sm px-4">Reset</a>
            </form>
        </div>
        <div class="d-flex gap-2 no-print">
            <?php if (can_export_report()): ?>
            <a href="<?php echo htmlspecialchars($pageUrl . '?' . http_build_query(array_merge($baseQuery, ['export' => 'excel']))); ?>" class="export-icon-btn export-excel" title="Export Excel">
                <i class="fa-solid fa-file-excel"></i>
            </a>
            <a href="javascript:void(0);" onclick="downloadTableAsPDF('.isr-table-box', 'Inventory_Stock.pdf', 'Center Inventory Items')" class="export-icon-btn export-pdf" title="Download PDF">
                <i class="fa-solid fa-file-pdf"></i>
            </a>
            <a href="javascript:void(0);" onclick="printTableAsPDF('.isr-table-box', 'Inventory_Stock.pdf', 'Center Inventory Items')" class="export-icon-btn export-print" title="Print">
                <i class="fa-solid fa-print"></i>
            </a>
            <?php endif; ?>
        </div>
    </div>

    <div class="isr-table-box printable-area">
        <div class="print-only-title d-none">
            <div class="isr-print-header">
                <div>
                    <h3>Center Inventory Items</h3>
                    <div class="small text-muted">
                        Center: <?php echo htmlspecialchars($centerName); ?> | Status: <?php echo $statusOptions[$status]; ?><?php echo $reorderOnly ? ' | Reorder items only' : ''; ?>
                    </div>
                </div>
                <div class="isr-print-clinic">
                    <div class="fw-bold"><?php echo htmlspecialchars($clinicTitle); ?></div>
                    <?php if ($clinicPhone !== ''): ?><div class="text-dark"><?php echo htmlspecialchars($clinicPhone); ?></div><?php endif; ?>
                </div>
            </div>
        </div>

        <div class="operatory-table-box table-responsive mb-0">
            <table class="operatory-table isr-table" id="isrTable">
                <thead>
                    <tr>
                        <th class="no-print isr-narrow">ACTION</th>
                        <th class="isr-sortable" data-col="1">ITEM NAME<i class="fa-solid fa-sort"></i></th>
                        <th class="isr-sortable" data-col="2">CATEGORY<i class="fa-solid fa-sort"></i></th>
                        <th class="text-end">CURRENT<br>STOCK</th>
                        <th class="text-end">ROL</th>
                        <th class="text-end">ROQ</th>
                        <th class="text-end">LAST PURCHASE</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($rows)): ?>
                        <tr><td colspan="7" class="text-center text-muted py-4">No inventory items found for the selected filters.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($rows as $r): ?>
                        <tr>
                            <td class="no-print isr-narrow">
                                <div class="dropdown">
                                    <a href="#" class="text-muted px-1" data-bs-toggle="dropdown"><i class="fa-solid fa-ellipsis-vertical"></i></a>
                                    <ul class="dropdown-menu dropdown-menu-sm">
                                        <li><a class="dropdown-item small" href="<?php echo BASE_URL; ?>/item-purchase-consumption-report?<?php echo http_build_query(['item_id' => $r['id'], 'from_date' => date('Y-m-01'), 'to_date' => date('Y-m-t')]); ?>">Item Purchase &amp; Consumption</a></li>
                                    </ul>
                                </div>
                            </td>
                            <td><?php echo htmlspecialchars($r['name']); ?></td>
                            <td><?php echo $r['category'] !== '' ? htmlspecialchars($r['category']) : '-'; ?></td>
                            <td class="text-end"><?php echo $r['stock']; ?></td>
                            <td class="text-end"><?php echo $fmtOpt($r['rol']); ?></td>
                            <td class="text-end"><?php echo $fmtOpt($r['roq']); ?></td>
                            <td class="text-end"><?php echo $fmtPrice($r['last_purchase']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot>
                    <tr>
                        <td class="no-print isr-narrow"></td>
                        <td colspan="6">Total: <?php echo count($rows); ?></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>
</div>

<script>
    (function() {
        const table = document.getElementById('isrTable');
        const tbody = table.tBodies[0];
        table.querySelectorAll('th.isr-sortable').forEach(th => {
            th.addEventListener('click', () => {
                const col = Number(th.dataset.col);
                const dir = th.classList.contains('asc') ? 'desc' : 'asc';
                table.querySelectorAll('th.isr-sortable').forEach(h => h.classList.remove('asc', 'desc'));
                th.classList.add(dir);
                const rows = Array.from(tbody.rows).filter(tr => tr.cells.length > 1);
                rows.sort((a, b) => {
                    const cmp = a.cells[col].textContent.trim().localeCompare(b.cells[col].textContent.trim(), undefined, { sensitivity: 'base' });
                    return dir === 'asc' ? cmp : -cmp;
                });
                rows.forEach(tr => tbody.appendChild(tr));
            });
        });
    })();
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
