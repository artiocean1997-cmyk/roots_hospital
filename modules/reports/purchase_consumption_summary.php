<?php
require_once __DIR__ . '/../../config/db.php';
check_report_access('inventory');
ensure_inventory_purchase_tables($conn);
ensure_inventory_consume_tables($conn);

$pageTitle = 'Purchase & Consumption Summary';

$isValidDate = fn($d) => (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $d);
$fromDate = trim($_GET['from_date'] ?? date('Y-m-01'));
$toDate = trim($_GET['to_date'] ?? date('Y-m-d'));
if (!$isValidDate($fromDate)) $fromDate = date('Y-m-01');
if (!$isValidDate($toDate)) $toDate = date('Y-m-d');
if ($fromDate > $toDate) [$fromDate, $toDate] = [$toDate, $fromDate];
$presetOptions = ['today' => 'Today', 'yesterday' => 'Yesterday', 'this_month' => 'This Month', 'last_month' => 'Last Month', 'this_year' => 'This Year'];
$datePreset = isset($presetOptions[$_GET['date_preset'] ?? '']) ? $_GET['date_preset'] : '';

$clinicTitle = 'Roots dental clinic';
$clinicPhone = '';
$clinicRes = @mysqli_query($conn, "SELECT clinic_name, phone FROM clinic_settings ORDER BY id ASC LIMIT 1");
if ($clinicRes && ($c = mysqli_fetch_assoc($clinicRes))) {
    $clinicTitle = $c['clinic_name'] ?: $clinicTitle;
    $clinicPhone = trim($c['phone'] ?? '');
}

$fromEsc = clean_input($conn, $fromDate);
$toEsc = clean_input($conn, $toDate);

$summary = [];
$pRes = @mysqli_query($conn, "SELECT pi.item_id, SUM(pi.total_amount) AS amount, SUM(pi.qty) AS qty,
                                     GROUP_CONCAT(DISTINCT v.organization_name ORDER BY v.organization_name SEPARATOR ', ') AS vendors
                              FROM inventory_purchase_items pi
                              INNER JOIN inventory_purchases p ON p.id = pi.purchase_id
                              LEFT JOIN inventory_vendors v ON v.id = p.vendor_id
                              WHERE p.bill_date BETWEEN '$fromEsc' AND '$toEsc'
                              GROUP BY pi.item_id");
while ($pRes && ($r = mysqli_fetch_assoc($pRes))) {
    $summary[intval($r['item_id'])] = ['amount' => floatval($r['amount']), 'purchase' => floatval($r['qty']), 'consume' => 0.0, 'vendors' => trim($r['vendors'] ?? '')];
}
$cRes = @mysqli_query($conn, "SELECT ci.item_id, SUM(ci.qty) AS qty
                              FROM inventory_consumption_items ci
                              INNER JOIN inventory_consumptions c ON c.id = ci.consumption_id
                              WHERE c.consume_date BETWEEN '$fromEsc' AND '$toEsc'
                              GROUP BY ci.item_id");
while ($cRes && ($r = mysqli_fetch_assoc($cRes))) {
    $iId = intval($r['item_id']);
    $summary[$iId] = $summary[$iId] ?? ['amount' => 0.0, 'purchase' => 0.0, 'consume' => 0.0, 'vendors' => ''];
    $summary[$iId]['consume'] = floatval($r['qty']);
}

$groups = [];
$totals = ['items' => 0, 'amount' => 0.0, 'purchase' => 0.0, 'consume' => 0.0, 'transfer' => 0.0, 'stock' => 0.0];
if ($summary) {
    $idList = implode(',', array_keys($summary));
    $iRes = @mysqli_query($conn, "SELECT i.id, i.item_name, i.uom_code, i.stock_count, c.category_name
                                  FROM inventory_items i
                                  LEFT JOIN inventory_categories c ON c.id = i.category_id
                                  WHERE i.id IN ($idList)
                                  ORDER BY (c.category_name IS NULL), c.category_name ASC, i.item_name ASC");
    while ($iRes && ($it = mysqli_fetch_assoc($iRes))) {
        $s = $summary[intval($it['id'])];
        $row = [
            'name' => trim($it['item_name'] ?? '') . (!empty($it['uom_code']) ? ' (' . $it['uom_code'] . ')' : ''),
            'amount' => $s['amount'],
            'purchase' => $s['purchase'],
            'consume' => $s['consume'],
            'transfer' => 0.0,
            'stock' => floatval($it['stock_count']),
            'vendors' => $s['vendors'],
        ];
        $groups[trim($it['category_name'] ?? '') ?: 'Uncategorized'][] = $row;
        $totals['items']++;
        foreach (['amount', 'purchase', 'consume', 'transfer', 'stock'] as $k) $totals[$k] += $row[$k];
    }
}

$fmt = fn($n) => number_format($n, 2);
$fmtQty = fn($n) => rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.') ?: '0';
$fmtConsume = fn($n) => $n ? '-' . $fmtQty($n) : '0';

if (($_GET['export'] ?? '') === 'excel') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="Purchase_Consumption_Summary_' . date('Ymd', strtotime($fromDate)) . '_' . date('Ymd', strtotime($toDate)) . '.csv"');
    header('Pragma: no-cache');
    header('Expires: 0');
    $output = fopen('php://output', 'w');
    fputs($output, "\xEF\xBB\xBF");
    fputcsv($output, ['CATEGORY', 'ITEM NAME', 'PURCHASE AMOUNT', 'PURCHASE QTY', 'CONSUME QTY', 'TRANSFER QTY', 'CURRENT STOCK', 'VENDOR']);
    foreach ($groups as $category => $rows) {
        foreach ($rows as $r) {
            fputcsv($output, [$category, $r['name'], number_format($r['amount'], 2, '.', ''), $fmtQty($r['purchase']), $fmtConsume($r['consume']),
                $fmtQty($r['transfer']), $fmtQty($r['stock']), $r['vendors']]);
        }
    }
    fputcsv($output, ['Total: ' . $totals['items'], '', number_format($totals['amount'], 2, '.', ''), $fmtQty($totals['purchase']), $fmtConsume($totals['consume']),
        $fmtQty($totals['transfer']), '', '']);
    fclose($output);
    exit();
}

$baseQuery = ['from_date' => $fromDate, 'to_date' => $toDate, 'date_preset' => $datePreset];
$pageUrl = BASE_URL . '/purchase-consumption-summary-report';

require_once __DIR__ . '/../../includes/header.php';
?>
<style>
    .pcs-filter-row { display: flex; flex-wrap: wrap; align-items: flex-end; gap: 10px; }
    .pcs-filter-row .form-label { font-size: 0.7rem; color: #334155; margin-bottom: 2px; }
    .pcs-filter-row .form-select { min-width: 120px; }
    .pcs-filter-row .pcs-sep { font-size: 0.85rem; color: #334155; padding-bottom: 5px; }
    .pcs-table th { white-space: nowrap; font-size: 0.66rem; padding: 8px 14px; }
    .pcs-table td { font-size: 0.78rem; padding: 6px 14px; white-space: nowrap; }
    .pcs-table th.pcs-narrow, .pcs-table td.pcs-narrow { width: 28px; padding-left: 6px; padding-right: 6px; text-align: center; }
    .pcs-table td.pcs-vendor { white-space: normal; min-width: 120px; max-width: 260px; }
    .pcs-table tr.pcs-group td { background: #f1f5f9; color: #334155; font-weight: 500; }
    .pcs-table tfoot td { background: #e5e7eb; font-weight: 500; }
    .pcs-toggle { background: none; border: 0; padding: 0 4px; color: #334155; cursor: pointer; }
    .pcs-toggle.collapsed i { transform: rotate(-90deg); }
    .pcs-print-header { display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; }
    .pcs-print-clinic { text-align: right; color: var(--theme-primary); font-size: 0.9rem; }
    @media print {
        @page { size: A4 portrait; margin: 10mm; }
        .pcs-table tr.pcs-item { display: table-row !important; }
    }
</style>

<div class="container-fluid py-3">
    <div class="d-flex align-items-start justify-content-between mb-3">
        <div>
            <h4 class="mb-2 fw-semibold text-primary">Purchase &amp; Consumption Summary</h4>
            <form method="GET" action="" class="pcs-filter-row no-print">
                <span class="pcs-sep">From</span>
                <div>
                    <input type="date" name="from_date" id="pcsFromDate" class="form-control form-control-sm" value="<?php echo htmlspecialchars($fromDate); ?>" required>
                </div>
                <span class="pcs-sep">to</span>
                <div>
                    <input type="date" name="to_date" id="pcsToDate" class="form-control form-control-sm" value="<?php echo htmlspecialchars($toDate); ?>" required>
                </div>
                <div>
                    <label class="form-label d-block">Date</label>
                    <select name="date_preset" id="pcsDatePreset" class="form-select form-select-sm">
                        <option value="">Select</option>
                        <?php foreach ($presetOptions as $pKey => $pLabel): ?>
                            <option value="<?php echo $pKey; ?>" <?php echo $datePreset === $pKey ? 'selected' : ''; ?>><?php echo $pLabel; ?></option>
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
            <a href="javascript:void(0);" onclick="downloadTableAsPDF('.pcs-table-box', 'Purchase_Consumption_Summary.pdf', 'Purchase & Consumption Summary (<?php echo date('d M Y', strtotime($fromDate)) . ' - ' . date('d M Y', strtotime($toDate)); ?>)')" class="export-icon-btn export-pdf" title="Download PDF">
                <i class="fa-solid fa-file-pdf"></i>
            </a>
            <a href="javascript:void(0);" onclick="printTableAsPDF('.pcs-table-box', 'Purchase_Consumption_Summary.pdf', 'Purchase & Consumption Summary (<?php echo date('d M Y', strtotime($fromDate)) . ' - ' . date('d M Y', strtotime($toDate)); ?>)')" class="export-icon-btn export-print" title="Print">
                <i class="fa-solid fa-print"></i>
            </a>
            <?php endif; ?>
        </div>
    </div>

    <div class="pcs-table-box printable-area">
        <div class="print-only-title d-none">
            <div class="pcs-print-header">
                <div>
                    <h3>Purchase &amp; Consumption Summary</h3>
                    <div class="small text-muted">
                        <?php echo date('d/m/Y', strtotime($fromDate)) . ' to ' . date('d/m/Y', strtotime($toDate)); ?>
                    </div>
                </div>
                <div class="pcs-print-clinic">
                    <div class="fw-bold"><?php echo htmlspecialchars($clinicTitle); ?></div>
                    <?php if ($clinicPhone !== ''): ?><div class="text-dark"><?php echo htmlspecialchars($clinicPhone); ?></div><?php endif; ?>
                </div>
            </div>
        </div>

        <div class="operatory-table-box table-responsive mb-0">
            <table class="operatory-table pcs-table" id="pcsTable">
                <thead>
                    <tr>
                        <th class="no-print pcs-narrow"></th>
                        <th>ITEM NAME</th>
                        <th class="text-end">PURCHASE AMOUNT</th>
                        <th class="text-end">PURCHASE QTY</th>
                        <th class="text-end">CONSUME QTY</th>
                        <th class="text-end">TRANSFER QTY</th>
                        <th class="text-end">CURRENT STOCK</th>
                        <th>VENDOR</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($groups)): ?>
                        <tr><td colspan="8" class="text-center text-muted py-4">No purchases or consumption found for the selected filters.</td></tr>
                    <?php endif; ?>
                    <?php $gIdx = 0; foreach ($groups as $category => $rows): $gIdx++; ?>
                        <tr class="pcs-group" data-group="<?php echo $gIdx; ?>">
                            <td class="no-print pcs-narrow">
                                <button type="button" class="pcs-toggle" title="Expand/Collapse"><i class="fa-solid fa-chevron-down"></i></button>
                            </td>
                            <td colspan="7">Category : <?php echo htmlspecialchars($category); ?> - <?php echo count($rows); ?></td>
                        </tr>
                        <?php foreach ($rows as $r): ?>
                            <tr class="pcs-item" data-group="<?php echo $gIdx; ?>">
                                <td class="no-print pcs-narrow"></td>
                                <td><?php echo htmlspecialchars($r['name']); ?></td>
                                <td class="text-end"><?php echo $fmt($r['amount']); ?></td>
                                <td class="text-end"><?php echo $fmtQty($r['purchase']); ?></td>
                                <td class="text-end"><?php echo $fmtConsume($r['consume']); ?></td>
                                <td class="text-end"><?php echo $fmtQty($r['transfer']); ?></td>
                                <td class="text-end"><?php echo $fmtQty($r['stock']); ?></td>
                                <td class="pcs-vendor"><?php echo $r['vendors'] !== '' ? htmlspecialchars($r['vendors']) : '-'; ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endforeach; ?>
                </tbody>
                <?php if (!empty($groups)): ?>
                    <tfoot>
                        <tr>
                            <td class="no-print pcs-narrow"></td>
                            <td>Total: <?php echo $totals['items']; ?></td>
                            <td class="text-end"><?php echo $fmt($totals['amount']); ?></td>
                            <td class="text-end"><?php echo $fmtQty($totals['purchase']); ?></td>
                            <td class="text-end"><?php echo $fmtConsume($totals['consume']); ?></td>
                            <td class="text-end"><?php echo $fmtQty($totals['transfer']); ?></td>
                            <td colspan="2"></td>
                        </tr>
                    </tfoot>
                <?php endif; ?>
            </table>
        </div>
    </div>
</div>

<script>
    (function() {
        const fromEl = document.getElementById('pcsFromDate');
        const toEl = document.getElementById('pcsToDate');
        const presetEl = document.getElementById('pcsDatePreset');
        const pad = n => String(n).padStart(2, '0');
        const fmtDate = d => d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate());

        presetEl.addEventListener('change', function() {
            const now = new Date();
            const ranges = {
                today: [now, now],
                yesterday: [new Date(now.getFullYear(), now.getMonth(), now.getDate() - 1), new Date(now.getFullYear(), now.getMonth(), now.getDate() - 1)],
                this_month: [new Date(now.getFullYear(), now.getMonth(), 1), new Date(now.getFullYear(), now.getMonth() + 1, 0)],
                last_month: [new Date(now.getFullYear(), now.getMonth() - 1, 1), new Date(now.getFullYear(), now.getMonth(), 0)],
                this_year: [new Date(now.getFullYear(), 0, 1), new Date(now.getFullYear(), 11, 31)],
            };
            if (!ranges[this.value]) return;
            fromEl.value = fmtDate(ranges[this.value][0]);
            toEl.value = fmtDate(ranges[this.value][1]);
        });
        [fromEl, toEl].forEach(el => el.addEventListener('change', () => { presetEl.value = ''; }));

        document.querySelectorAll('#pcsTable .pcs-toggle').forEach(btn => {
            btn.addEventListener('click', () => {
                const gid = btn.closest('tr').dataset.group;
                const collapsed = !btn.classList.contains('collapsed');
                btn.classList.toggle('collapsed', collapsed);
                document.querySelectorAll('#pcsTable tr.pcs-item[data-group="' + gid + '"]').forEach(tr => { tr.style.display = collapsed ? 'none' : ''; });
            });
        });
    })();
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
