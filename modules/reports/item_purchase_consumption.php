<?php
require_once __DIR__ . '/../../config/db.php';
check_report_access('inventory');
ensure_inventory_purchase_tables($conn);
ensure_inventory_consume_tables($conn);

$pageTitle = 'Item Purchase And Consumption';

$isValidDate = fn($d) => (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $d);
$fromDate = trim($_GET['from_date'] ?? date('Y-m-01'));
$toDate = trim($_GET['to_date'] ?? date('Y-m-t'));
if (!$isValidDate($fromDate)) $fromDate = date('Y-m-01');
if (!$isValidDate($toDate)) $toDate = date('Y-m-t');
if ($fromDate > $toDate) [$fromDate, $toDate] = [$toDate, $fromDate];

$items = [];
$iRes = @mysqli_query($conn, "SELECT id, item_name, uom_code, stock_count FROM inventory_items ORDER BY item_name ASC");
while ($iRes && ($it = mysqli_fetch_assoc($iRes))) {
    $items[intval($it['id'])] = [
        'name' => trim($it['item_name'] ?? '') . (!empty($it['uom_code']) ? ' (' . $it['uom_code'] . ')' : ''),
        'stock' => floatval($it['stock_count']),
    ];
}
$isAll = ($_GET['item_id'] ?? 'all') === 'all';
$itemId = $isAll ? 0 : intval($_GET['item_id'] ?? 0);
if (!$isAll && !isset($items[$itemId])) $itemId = 0;
$showReport = $isAll || $itemId > 0;

$doctorNames = [];
$dRes = @mysqli_query($conn, "SELECT id, title, first_name, middle_name, surname, short_name FROM doctors");
while ($dRes && ($d = mysqli_fetch_assoc($dRes))) {
    $doctorNames[intval($d['id'])] = format_doctor_display_name($d);
}

$clinicTitle = 'Roots dental clinic';
$clinicPhone = '';
$clinicRes = @mysqli_query($conn, "SELECT clinic_name, phone FROM clinic_settings ORDER BY id ASC LIMIT 1");
if ($clinicRes && ($c = mysqli_fetch_assoc($clinicRes))) {
    $clinicTitle = $c['clinic_name'] ?: $clinicTitle;
    $clinicPhone = trim($c['phone'] ?? '');
}

$rows = [];
$openingRows = [];
$totals = ['purchase' => 0.0, 'consumption' => 0.0];
$closing = 0.0;
$openingDate = date('Y-m-d', strtotime($fromDate . ' -1 day'));
if ($showReport) {
    $fromEsc = clean_input($conn, $fromDate);
    $toEsc = clean_input($conn, $toDate);
    $piItemWhere = $isAll ? '1=1' : "pi.item_id = $itemId";
    $ciItemWhere = $isAll ? '1=1' : "ci.item_id = $itemId";

    // Stock on hand is the running result of every purchase and consumption, so roll it back to the start of the period.
    $since = [];
    $sRes = @mysqli_query($conn, "SELECT pi.item_id, SUM(pi.qty) AS qty FROM inventory_purchase_items pi INNER JOIN inventory_purchases p ON p.id = pi.purchase_id
                                  WHERE $piItemWhere AND p.bill_date >= '$fromEsc' GROUP BY pi.item_id");
    while ($sRes && ($r = mysqli_fetch_assoc($sRes))) $since[intval($r['item_id'])] = ($since[intval($r['item_id'])] ?? 0) - floatval($r['qty']);
    $sRes = @mysqli_query($conn, "SELECT ci.item_id, SUM(ci.qty) AS qty FROM inventory_consumption_items ci INNER JOIN inventory_consumptions c ON c.id = ci.consumption_id
                                  WHERE $ciItemWhere AND c.consume_date >= '$fromEsc' GROUP BY ci.item_id");
    while ($sRes && ($r = mysqli_fetch_assoc($sRes))) $since[intval($r['item_id'])] = ($since[intval($r['item_id'])] ?? 0) + floatval($r['qty']);
    $balances = [];
    foreach ($isAll ? array_keys($items) : [$itemId] as $iId) {
        $balances[$iId] = $items[$iId]['stock'] + ($since[$iId] ?? 0);
    }

    $entries = [];
    $pRes = @mysqli_query($conn, "SELECT p.bill_date, p.bill_no, p.created_at, p.id, v.organization_name AS vendor_name, pi.item_id, pi.qty, pi.id AS line_id
                                  FROM inventory_purchase_items pi
                                  INNER JOIN inventory_purchases p ON p.id = pi.purchase_id
                                  LEFT JOIN inventory_vendors v ON v.id = p.vendor_id
                                  WHERE $piItemWhere AND p.bill_date BETWEEN '$fromEsc' AND '$toEsc'");
    while ($pRes && ($r = mysqli_fetch_assoc($pRes))) {
        $entries[] = [
            'type' => 'purchase',
            'date' => $r['bill_date'],
            'created' => $r['created_at'] ?? '',
            'line_id' => intval($r['line_id']),
            'item_id' => intval($r['item_id']),
            'vendor' => trim($r['vendor_name'] ?? ''),
            'doctor' => '',
            'bill_no' => trim($r['bill_no'] ?? ''),
            'purchase' => floatval($r['qty']),
            'consumption' => 0.0,
        ];
    }
    $cRes = @mysqli_query($conn, "SELECT c.consume_date, c.created_at, c.doctor_id, ci.item_id, ci.qty, ci.id AS line_id
                                  FROM inventory_consumption_items ci
                                  INNER JOIN inventory_consumptions c ON c.id = ci.consumption_id
                                  WHERE $ciItemWhere AND c.consume_date BETWEEN '$fromEsc' AND '$toEsc'");
    while ($cRes && ($r = mysqli_fetch_assoc($cRes))) {
        $entries[] = [
            'type' => 'consumption',
            'date' => $r['consume_date'],
            'created' => $r['created_at'] ?? '',
            'line_id' => intval($r['line_id']),
            'item_id' => intval($r['item_id']),
            'vendor' => '',
            'doctor' => $doctorNames[intval($r['doctor_id'])] ?? '',
            'bill_no' => '',
            'purchase' => 0.0,
            'consumption' => floatval($r['qty']),
        ];
    }
    usort($entries, fn($a, $b) => [$a['date'], $a['created'], $a['line_id']] <=> [$b['date'], $b['created'], $b['line_id']]);

    $activeItems = array_flip(array_column($entries, 'item_id'));
    foreach ($balances as $iId => $bal) {
        if ($isAll && abs($bal) < 0.0001 && !isset($activeItems[$iId])) continue;
        $openingRows[] = ['item' => $items[$iId]['name'] ?? '', 'qty' => $bal];
        $totals['purchase'] += $bal;
    }

    foreach ($entries as $e) {
        $balances[$e['item_id']] = ($balances[$e['item_id']] ?? 0) + $e['purchase'] - $e['consumption'];
        $e['balance'] = $balances[$e['item_id']];
        $e['item'] = $items[$e['item_id']]['name'] ?? '';
        $totals['purchase'] += $e['purchase'];
        $totals['consumption'] += $e['consumption'];
        $rows[] = $e;
    }
    $closing = array_sum($balances);
}

$fmtQty = fn($n) => rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.');
$itemName = $isAll ? 'All' : ($itemId ? $items[$itemId]['name'] : '');
$colCount = $isAll ? 9 : 8;

if (($_GET['export'] ?? '') === 'excel' && $showReport) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="Item_Purchase_Consumption_' . date('Ymd', strtotime($fromDate)) . '_' . date('Ymd', strtotime($toDate)) . '.csv"');
    header('Pragma: no-cache');
    header('Expires: 0');
    $output = fopen('php://output', 'w');
    fputs($output, "\xEF\xBB\xBF");
    fputcsv($output, ['Item: ' . $itemName]);
    $itemCol = fn($name) => $isAll ? [$name] : [];
    fputcsv($output, array_merge(['DATE'], $itemCol('ITEM NAME'), ['VENDOR NAME', 'DOCTOR NAME', 'BILL NO.', 'PURCHASE', 'CONSUMPTION', 'BALANCE']));
    foreach ($openingRows as $o) {
        fputcsv($output, array_merge([date('d-m-Y', strtotime($openingDate))], $itemCol($o['item']), ['Opening Balance', '', '', $fmtQty($o['qty']), '', $fmtQty($o['qty'])]));
    }
    foreach ($rows as $r) {
        fputcsv($output, array_merge([date('d-m-Y', strtotime($r['date']))], $itemCol($r['item']), [$r['vendor'], $r['doctor'], $r['bill_no'],
            $r['purchase'] ? $fmtQty($r['purchase']) : '', $r['consumption'] ? $fmtQty($r['consumption']) : '', $fmtQty($r['balance'])]));
    }
    fputcsv($output, array_merge(['Total:'], $itemCol(''), ['', '', '', $fmtQty($totals['purchase']), $fmtQty($totals['consumption']), '']));
    fputcsv($output, ['Closing Stock as on ' . date('d M, Y', strtotime($toDate)) . ' : ' . $fmtQty($closing)]);
    fclose($output);
    exit();
}

$baseQuery = ['from_date' => $fromDate, 'to_date' => $toDate, 'item_id' => $isAll ? 'all' : ($itemId ?: '')];
$pageUrl = BASE_URL . '/item-purchase-consumption-report';

require_once __DIR__ . '/../../includes/header.php';
?>
<style>
    .ipc-filter-row { display: flex; flex-wrap: wrap; align-items: flex-end; gap: 10px; }
    .ipc-filter-row .form-label { font-size: 0.7rem; color: #334155; margin-bottom: 2px; }
    .ipc-filter-row .ipc-sep { font-size: 0.85rem; color: #334155; padding-bottom: 5px; }
    .ipc-table th { white-space: nowrap; font-size: 0.66rem; padding: 8px 14px; }
    .ipc-table td { font-size: 0.78rem; padding: 6px 14px; white-space: nowrap; }
    .ipc-table th.ipc-narrow, .ipc-table td.ipc-narrow { width: 28px; padding-left: 6px; padding-right: 6px; text-align: center; }
    .ipc-table tfoot tr.ipc-total td { background: #e5e7eb; font-weight: 500; }
    .ipc-table tfoot tr.ipc-closing td { background: #fff; font-size: 0.75rem; color: #334155; }
    .ipc-print-header { display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; }
    .ipc-print-clinic { text-align: right; color: var(--theme-primary); font-size: 0.9rem; }
    @media print {
        @page { size: A4 portrait; margin: 10mm; }
    }
</style>

<div class="container-fluid py-3">
    <div class="d-flex align-items-start justify-content-between mb-3">
        <div>
            <h4 class="mb-2 fw-semibold text-primary">Item Purchase And Consumption</h4>
            <form method="GET" action="" class="ipc-filter-row no-print" id="ipcFilterForm">
                <span class="ipc-sep">From</span>
                <div>
                    <input type="date" name="from_date" class="form-control form-control-sm" value="<?php echo htmlspecialchars($fromDate); ?>" required>
                </div>
                <span class="ipc-sep">to</span>
                <div>
                    <input type="date" name="to_date" class="form-control form-control-sm" value="<?php echo htmlspecialchars($toDate); ?>" required>
                </div>
                <div>
                    <label class="form-label d-block">Inventory Item <span class="text-danger">*</span></label>
                    <select name="item_id" class="form-select form-select-sm" style="min-width: 220px;" required>
                        <option value="">Select Inventory Item</option>
                        <option value="all" <?php echo $isAll ? 'selected' : ''; ?>>All</option>
                        <?php foreach ($items as $iId => $it): ?>
                            <option value="<?php echo $iId; ?>" <?php echo $itemId === $iId ? 'selected' : ''; ?>><?php echo htmlspecialchars($it['name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <button type="submit" class="btn btn-primary btn-sm px-4">View</button>
                <a href="<?php echo htmlspecialchars($pageUrl); ?>" class="btn btn-secondary btn-sm px-4">Reset</a>
            </form>
        </div>
        <?php if ($showReport): ?>
            <div class="d-flex gap-2 no-print">
                <?php if (can_export_report()): ?>
                <a href="<?php echo htmlspecialchars($pageUrl . '?' . http_build_query(array_merge($baseQuery, ['export' => 'excel']))); ?>" class="export-icon-btn export-excel" title="Export Excel">
                    <i class="fa-solid fa-file-excel"></i>
                </a>
                <a href="javascript:void(0);" onclick="downloadTableAsPDF('.ipc-table-box', 'Item_Purchase_Consumption.pdf', <?php echo htmlspecialchars(json_encode('Item Purchase And Consumption - ' . $itemName . ' (' . date('d M Y', strtotime($fromDate)) . ' - ' . date('d M Y', strtotime($toDate)) . ')')); ?>)" class="export-icon-btn export-pdf" title="Download PDF">
                    <i class="fa-solid fa-file-pdf"></i>
                </a>
                <a href="javascript:void(0);" onclick="printTableAsPDF('.ipc-table-box', 'Item_Purchase_Consumption.pdf', <?php echo htmlspecialchars(json_encode('Item Purchase And Consumption - ' . $itemName . ' (' . date('d M Y', strtotime($fromDate)) . ' - ' . date('d M Y', strtotime($toDate)) . ')')); ?>)" class="export-icon-btn export-print" title="Print">
                    <i class="fa-solid fa-print"></i>
                </a>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>

    <?php if (!$showReport): ?>
        <div class="text-muted small">Select an inventory item and click View to see its purchases and consumption.</div>
    <?php else: ?>
        <div class="ipc-table-box printable-area">
            <div class="print-only-title d-none">
                <div class="ipc-print-header">
                    <div>
                        <h3>Item Purchase And Consumption</h3>
                        <div class="small text-muted">
                            <?php echo date('d/m/Y', strtotime($fromDate)) . ' to ' . date('d/m/Y', strtotime($toDate)); ?>
                            | Item: <?php echo htmlspecialchars($itemName); ?>
                        </div>
                    </div>
                    <div class="ipc-print-clinic">
                        <div class="fw-bold"><?php echo htmlspecialchars($clinicTitle); ?></div>
                        <?php if ($clinicPhone !== ''): ?><div class="text-dark"><?php echo htmlspecialchars($clinicPhone); ?></div><?php endif; ?>
                    </div>
                </div>
            </div>

            <div class="operatory-table-box table-responsive mb-0">
                <table class="operatory-table ipc-table">
                    <thead>
                        <tr>
                            <th class="no-print ipc-narrow"></th>
                            <th>DATE</th>
                            <?php if ($isAll): ?><th>ITEM NAME</th><?php endif; ?>
                            <th>VENDOR NAME</th>
                            <th>DOCTOR NAME</th>
                            <th>BILL NO.</th>
                            <th class="text-end">PURCHASE</th>
                            <th class="text-end">CONSUMPTION</th>
                            <th class="text-end">BALANCE</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($openingRows) && empty($rows)): ?>
                            <tr><td colspan="<?php echo $colCount; ?>" class="text-center text-muted py-4">No records found for the selected filters.</td></tr>
                        <?php endif; ?>
                        <?php foreach ($openingRows as $o): ?>
                            <tr>
                                <td class="no-print ipc-narrow"></td>
                                <td><?php echo date('d M, Y', strtotime($openingDate)); ?></td>
                                <?php if ($isAll): ?><td><?php echo htmlspecialchars($o['item']); ?></td><?php endif; ?>
                                <td>Opening Balance</td>
                                <td>-</td>
                                <td>-</td>
                                <td class="text-end"><?php echo $fmtQty($o['qty']); ?></td>
                                <td class="text-end">-</td>
                                <td class="text-end"><?php echo $fmtQty($o['qty']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                        <?php foreach ($rows as $r): ?>
                            <tr>
                                <td class="no-print ipc-narrow">
                                    <div class="dropdown">
                                        <a href="#" class="text-muted px-1" data-bs-toggle="dropdown"><i class="fa-solid fa-ellipsis-vertical"></i></a>
                                        <ul class="dropdown-menu dropdown-menu-sm">
                                            <?php if ($r['type'] === 'purchase'): ?>
                                                <li><a class="dropdown-item small" href="<?php echo BASE_URL; ?>/inventory-purchase-report?<?php echo http_build_query(['from_date' => $r['date'], 'to_date' => $r['date']]); ?>">View Purchase</a></li>
                                            <?php else: ?>
                                                <li><a class="dropdown-item small" href="<?php echo BASE_URL; ?>/inventory-consumption-report?<?php echo http_build_query(['from_date' => $r['date'], 'to_date' => $r['date']]); ?>">View Consumption</a></li>
                                            <?php endif; ?>
                                        </ul>
                                    </div>
                                </td>
                                <td><?php echo date('d M, Y', strtotime($r['date'])); ?></td>
                                <?php if ($isAll): ?><td><?php echo htmlspecialchars($r['item']); ?></td><?php endif; ?>
                                <td><?php echo $r['vendor'] !== '' ? htmlspecialchars($r['vendor']) : '-'; ?></td>
                                <td><?php echo $r['doctor'] !== '' ? htmlspecialchars($r['doctor']) : '-'; ?></td>
                                <td><?php echo $r['bill_no'] !== '' ? htmlspecialchars($r['bill_no']) : '-'; ?></td>
                                <td class="text-end"><?php echo $r['purchase'] ? $fmtQty($r['purchase']) : '-'; ?></td>
                                <td class="text-end"><?php echo $r['consumption'] ? $fmtQty($r['consumption']) : '-'; ?></td>
                                <td class="text-end"><?php echo $fmtQty($r['balance']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot>
                        <tr class="ipc-total">
                            <td class="no-print ipc-narrow"></td>
                            <td colspan="<?php echo $colCount - 4; ?>">Total:</td>
                            <td class="text-end"><?php echo $fmtQty($totals['purchase']); ?></td>
                            <td class="text-end"><?php echo $fmtQty($totals['consumption']); ?></td>
                            <td></td>
                        </tr>
                        <tr class="ipc-closing">
                            <td class="no-print ipc-narrow"></td>
                            <td colspan="<?php echo $colCount - 1; ?>">Closing Stock as on <?php echo date('d M, Y', strtotime($toDate)); ?> : <?php echo $fmtQty($closing); ?></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
