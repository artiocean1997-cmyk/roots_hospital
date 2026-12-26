<?php
require_once __DIR__ . '/../../config/db.php';
check_report_access('inventory');
ensure_inventory_purchase_tables($conn);
ensure_inventory_consume_tables($conn);

$pageTitle = 'Purchase & Consumption Detail';

$isValidDate = fn($d) => (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $d);
$fromDate = trim($_GET['from_date'] ?? date('Y-m-d'));
$toDate = trim($_GET['to_date'] ?? date('Y-m-d'));
if (!$isValidDate($fromDate)) $fromDate = date('Y-m-d');
if (!$isValidDate($toDate)) $toDate = date('Y-m-d');
if ($fromDate > $toDate) [$fromDate, $toDate] = [$toDate, $fromDate];
$presetOptions = ['today' => 'Today', 'yesterday' => 'Yesterday', 'this_month' => 'This Month', 'last_month' => 'Last Month', 'this_year' => 'This Year'];
$datePreset = isset($presetOptions[$_GET['date_preset'] ?? '']) ? $_GET['date_preset'] : (isset($_GET['from_date']) ? '' : 'today');
$dir = ($_GET['dir'] ?? 'asc') === 'desc' ? 'desc' : 'asc';

$clinicTitle = 'Roots dental clinic';
$clinicPhone = '';
$clinicRes = @mysqli_query($conn, "SELECT clinic_name, phone FROM clinic_settings ORDER BY id ASC LIMIT 1");
if ($clinicRes && ($c = mysqli_fetch_assoc($clinicRes))) {
    $clinicTitle = $c['clinic_name'] ?: $clinicTitle;
    $clinicPhone = trim($c['phone'] ?? '');
}

$doctorNames = [];
$dRes = @mysqli_query($conn, "SELECT id, title, first_name, middle_name, surname, short_name FROM doctors");
while ($dRes && ($d = mysqli_fetch_assoc($dRes))) {
    $doctorNames[intval($d['id'])] = format_doctor_display_name($d);
}

$fromEsc = clean_input($conn, $fromDate);
$toEsc = clean_input($conn, $toDate);
$itemLabel = fn($r) => trim($r['item_name'] ?? '') . (!empty($r['uom_code']) ? ' (' . $r['uom_code'] . ')' : '');

$vouchers = [];
$pRes = @mysqli_query($conn, "SELECT p.id, p.bill_date, p.bill_no, p.notes AS bill_notes, v.organization_name,
                                     pi.qty, pi.net_amount, pi.tax_amount, pi.total_amount, pi.notes, i.item_name, i.uom_code
                              FROM inventory_purchase_items pi
                              INNER JOIN inventory_purchases p ON p.id = pi.purchase_id
                              LEFT JOIN inventory_vendors v ON v.id = p.vendor_id
                              LEFT JOIN inventory_items i ON i.id = pi.item_id
                              WHERE p.bill_date BETWEEN '$fromEsc' AND '$toEsc'
                              ORDER BY p.id ASC, pi.id ASC");
while ($pRes && ($r = mysqli_fetch_assoc($pRes))) {
    $key = 'p' . $r['id'];
    $vouchers[$key] = $vouchers[$key] ?? ['date' => $r['bill_date'], 'type' => 'Purchase', 'voucher' => trim($r['bill_no'] ?? ''),
        'party' => trim($r['organization_name'] ?? ''), 'notes' => trim($r['bill_notes'] ?? ''), 'created' => intval($r['id']), 'lines' => []];
    $vouchers[$key]['lines'][] = ['item' => $itemLabel($r), 'qty' => floatval($r['qty']), 'net' => floatval($r['net_amount']),
        'tax' => floatval($r['tax_amount']), 'total' => floatval($r['total_amount']), 'notes' => trim($r['notes'] ?? '')];
}
$cRes = @mysqli_query($conn, "SELECT c.id, c.consume_date, c.doctor_id, c.notes AS entry_notes, ci.qty, ci.notes, i.item_name, i.uom_code
                              FROM inventory_consumption_items ci
                              INNER JOIN inventory_consumptions c ON c.id = ci.consumption_id
                              LEFT JOIN inventory_items i ON i.id = ci.item_id
                              WHERE c.consume_date BETWEEN '$fromEsc' AND '$toEsc'
                              ORDER BY c.id ASC, ci.id ASC");
while ($cRes && ($r = mysqli_fetch_assoc($cRes))) {
    $key = 'c' . $r['id'];
    $vouchers[$key] = $vouchers[$key] ?? ['date' => $r['consume_date'], 'type' => 'Consume', 'voucher' => '',
        'party' => $doctorNames[intval($r['doctor_id'])] ?? '', 'notes' => trim($r['entry_notes'] ?? ''), 'created' => intval($r['id']), 'lines' => []];
    $vouchers[$key]['lines'][] = ['item' => $itemLabel($r), 'qty' => -floatval($r['qty']), 'net' => null, 'tax' => null, 'total' => null,
        'notes' => trim($r['notes'] ?? '')];
}

uasort($vouchers, function ($a, $b) use ($dir) {
    $cmp = strcmp($a['date'], $b['date']) ?: strcmp($b['type'], $a['type']) ?: $a['created'] <=> $b['created'];
    return $dir === 'desc' ? -$cmp : $cmp;
});
foreach ($vouchers as &$v) {
    if ($v['notes'] !== '' && $v['lines'][0]['notes'] === '') $v['lines'][0]['notes'] = $v['notes'];
}
unset($v);
$totalLines = array_sum(array_map(fn($v) => count($v['lines']), $vouchers));

$fmt = fn($n) => $n === null ? '' : number_format($n, 2);
$fmtQty = fn($n) => rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.') ?: '0';

if (($_GET['export'] ?? '') === 'excel') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="Purchase_Consumption_Detail_' . date('Ymd', strtotime($fromDate)) . '_' . date('Ymd', strtotime($toDate)) . '.csv"');
    header('Pragma: no-cache');
    header('Expires: 0');
    $output = fopen('php://output', 'w');
    fputs($output, "\xEF\xBB\xBF");
    fputcsv($output, ['DATE', 'TYPE', 'VOUCHER ID', 'ITEM NAME', 'VENDOR / CENTER', 'QTY', 'NET', 'TAX', 'TOTAL', 'NOTES']);
    foreach ($vouchers as $v) {
        foreach ($v['lines'] as $l) {
            fputcsv($output, [date('d-m-Y', strtotime($v['date'])), $v['type'], $v['voucher'], $l['item'], $v['party'], $fmtQty($l['qty']),
                $l['net'] === null ? '' : number_format($l['net'], 2, '.', ''),
                $l['tax'] === null ? '' : number_format($l['tax'], 2, '.', ''),
                $l['total'] === null ? '' : number_format($l['total'], 2, '.', ''), $l['notes']]);
        }
    }
    fputcsv($output, ['Total: ' . $totalLines]);
    fclose($output);
    exit();
}

$baseQuery = ['from_date' => $fromDate, 'to_date' => $toDate, 'date_preset' => $datePreset, 'dir' => $dir];
$pageUrl = BASE_URL . '/purchase-consumption-detail-report';
$sortUrl = $pageUrl . '?' . http_build_query(array_merge($baseQuery, ['dir' => $dir === 'asc' ? 'desc' : 'asc']));

require_once __DIR__ . '/../../includes/header.php';
?>
<style>
    .pcd-filter-row { display: flex; flex-wrap: wrap; align-items: flex-end; gap: 10px; }
    .pcd-filter-row .form-label { font-size: 0.7rem; color: #334155; margin-bottom: 2px; }
    .pcd-filter-row .form-select { min-width: 120px; }
    .pcd-filter-row .pcd-sep { font-size: 0.85rem; color: #334155; padding-bottom: 5px; }
    .pcd-table th { white-space: nowrap; font-size: 0.66rem; padding: 8px 14px; }
    .pcd-table td { font-size: 0.78rem; padding: 6px 14px; white-space: nowrap; }
    .pcd-table td.pcd-notes { white-space: normal; min-width: 80px; max-width: 260px; }
    .pcd-table tr.pcd-cont td { border-top-color: transparent; }
    .pcd-table tr.pcd-cont .pcd-head > span { visibility: hidden; }
    .pcd-table tfoot td { background: #e5e7eb; font-weight: 500; }
    .pcd-sort { color: inherit; text-decoration: none; }
    .pcd-sort i { margin-left: 4px; color: #64748b; }
    .pcd-col-btn { background: none; border: 0; padding: 0 0 0 6px; color: #334155; font-size: 0.75rem; cursor: pointer; }
    .pcd-col-btn.active { color: var(--theme-primary); }
    .pcd-filter-pop { position: absolute; z-index: 20; background: #fff; border: 1px solid #e2e8f0; border-radius: 6px; padding: 8px; box-shadow: 0 6px 16px rgba(15, 23, 42, .12); min-width: 180px; }
    .pcd-print-header { display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; }
    .pcd-print-clinic { text-align: right; color: var(--theme-primary); font-size: 0.9rem; }
    @media print {
        @page { size: A4 landscape; margin: 10mm; }
        .pcd-col-btn, .pcd-sort i { display: none !important; }
    }
</style>

<div class="container-fluid py-3">
    <div class="d-flex align-items-start justify-content-between mb-3">
        <div>
            <h4 class="mb-2 fw-semibold text-primary">Purchase &amp; Consumption Detail</h4>
            <form method="GET" action="" class="pcd-filter-row no-print">
                <span class="pcd-sep">From</span>
                <div>
                    <input type="date" name="from_date" id="pcdFromDate" class="form-control form-control-sm" value="<?php echo htmlspecialchars($fromDate); ?>" required>
                </div>
                <span class="pcd-sep">to</span>
                <div>
                    <input type="date" name="to_date" id="pcdToDate" class="form-control form-control-sm" value="<?php echo htmlspecialchars($toDate); ?>" required>
                </div>
                <div>
                    <label class="form-label d-block">Date</label>
                    <select name="date_preset" id="pcdDatePreset" class="form-select form-select-sm">
                        <option value="">Select</option>
                        <?php foreach ($presetOptions as $pKey => $pLabel): ?>
                            <option value="<?php echo $pKey; ?>" <?php echo $datePreset === $pKey ? 'selected' : ''; ?>><?php echo $pLabel; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <input type="hidden" name="dir" value="<?php echo $dir; ?>">
                <button type="submit" class="btn btn-primary btn-sm px-4">View</button>
                <a href="<?php echo htmlspecialchars($pageUrl); ?>" class="btn btn-secondary btn-sm px-4">Reset</a>
            </form>
        </div>
        <div class="d-flex gap-2 no-print">
            <?php if (can_export_report()): ?>
            <a href="<?php echo htmlspecialchars($pageUrl . '?' . http_build_query(array_merge($baseQuery, ['export' => 'excel']))); ?>" class="export-icon-btn export-excel" title="Export Excel">
                <i class="fa-solid fa-file-excel"></i>
            </a>
            <a href="javascript:void(0);" onclick="downloadTableAsPDF('.pcd-table-box', 'Purchase_Consumption_Detail.pdf', 'Purchase & Consumption Detail (<?php echo date('d M Y', strtotime($fromDate)) . ' - ' . date('d M Y', strtotime($toDate)); ?>)')" class="export-icon-btn export-pdf" title="Download PDF">
                <i class="fa-solid fa-file-pdf"></i>
            </a>
            <a href="javascript:void(0);" onclick="printTableAsPDF('.pcd-table-box', 'Purchase_Consumption_Detail.pdf', 'Purchase & Consumption Detail (<?php echo date('d M Y', strtotime($fromDate)) . ' - ' . date('d M Y', strtotime($toDate)); ?>)')" class="export-icon-btn export-print" title="Print">
                <i class="fa-solid fa-print"></i>
            </a>
            <?php endif; ?>
        </div>
    </div>

    <div class="pcd-table-box printable-area">
        <div class="print-only-title d-none">
            <div class="pcd-print-header">
                <div>
                    <h3>Purchase &amp; Consumption Detail</h3>
                    <div class="small text-muted">
                        <?php echo date('d/m/Y', strtotime($fromDate)) . ' to ' . date('d/m/Y', strtotime($toDate)); ?>
                    </div>
                </div>
                <div class="pcd-print-clinic">
                    <div class="fw-bold"><?php echo htmlspecialchars($clinicTitle); ?></div>
                    <?php if ($clinicPhone !== ''): ?><div class="text-dark"><?php echo htmlspecialchars($clinicPhone); ?></div><?php endif; ?>
                </div>
            </div>
        </div>

        <div class="operatory-table-box table-responsive mb-0">
            <table class="operatory-table pcd-table w-100" id="pcdTable">
                <thead>
                    <tr>
                        <th><a href="<?php echo htmlspecialchars($sortUrl); ?>" class="pcd-sort">DATE<i class="fa-solid <?php echo $dir === 'asc' ? 'fa-sort-up' : 'fa-sort-down'; ?>"></i></a></th>
                        <th>TYPE<button type="button" class="pcd-col-btn" data-filter-key="type" title="Filter"><i class="fa-solid fa-filter"></i></button></th>
                        <th>VOUCHER ID</th>
                        <th>ITEM NAME<button type="button" class="pcd-col-btn" data-filter-key="item" title="Filter"><i class="fa-solid fa-filter"></i></button></th>
                        <th>VENDOR / CENTER<button type="button" class="pcd-col-btn" data-filter-key="party" title="Filter"><i class="fa-solid fa-filter"></i></button></th>
                        <th class="text-end">QTY</th>
                        <th class="text-end">NET</th>
                        <th class="text-end">TAX</th>
                        <th class="text-end">TOTAL</th>
                        <th>NOTES<button type="button" class="pcd-col-btn" data-filter-key="notes" title="Filter"><i class="fa-solid fa-filter"></i></button></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($vouchers)): ?>
                        <tr><td colspan="10" class="text-center text-muted py-4">No purchases or consumption found for the selected filters.</td></tr>
                    <?php endif; ?>
                    <?php $gIdx = 0; foreach ($vouchers as $v): $gIdx++; ?>
                        <?php foreach ($v['lines'] as $lIdx => $l): ?>
                            <tr class="pcd-row<?php echo $lIdx > 0 ? ' pcd-cont' : ''; ?>" data-group="<?php echo $gIdx; ?>"
                                data-type="<?php echo htmlspecialchars(strtolower($v['type'])); ?>"
                                data-item="<?php echo htmlspecialchars(strtolower($l['item'])); ?>"
                                data-party="<?php echo htmlspecialchars(strtolower($v['party'])); ?>"
                                data-notes="<?php echo htmlspecialchars(strtolower($l['notes'])); ?>">
                                <td class="pcd-head"><span><?php echo date('d M, Y', strtotime($v['date'])); ?></span></td>
                                <td class="pcd-head"><span><?php echo $v['type']; ?></span></td>
                                <td class="pcd-head"><span><?php echo htmlspecialchars($v['voucher']); ?></span></td>
                                <td><?php echo htmlspecialchars($l['item']); ?></td>
                                <td class="pcd-head"><span><?php echo htmlspecialchars($v['party']); ?></span></td>
                                <td class="text-end"><?php echo $fmtQty($l['qty']); ?></td>
                                <td class="text-end"><?php echo $fmt($l['net']); ?></td>
                                <td class="text-end"><?php echo $fmt($l['tax']); ?></td>
                                <td class="text-end"><?php echo $fmt($l['total']); ?></td>
                                <td class="pcd-notes"><?php echo htmlspecialchars($l['notes']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endforeach; ?>
                </tbody>
                <?php if (!empty($vouchers)): ?>
                    <tfoot>
                        <tr><td colspan="10">Total: <span id="pcdCount"><?php echo $totalLines; ?></span></td></tr>
                    </tfoot>
                <?php endif; ?>
            </table>
        </div>
    </div>
</div>

<script>
    (function() {
        const fromEl = document.getElementById('pcdFromDate');
        const toEl = document.getElementById('pcdToDate');
        const presetEl = document.getElementById('pcdDatePreset');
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

        const filters = {};
        const countEl = document.getElementById('pcdCount');
        let openPop = null;

        function refreshRows() {
            const seenGroups = new Set();
            let visible = 0;
            document.querySelectorAll('#pcdTable tbody tr.pcd-row').forEach(tr => {
                const show = Object.entries(filters).every(([key, text]) => !text || (tr.dataset[key] || '').includes(text));
                tr.style.display = show ? '' : 'none';
                if (!show) return;
                visible++;
                tr.classList.toggle('pcd-cont', seenGroups.has(tr.dataset.group));
                seenGroups.add(tr.dataset.group);
            });
            if (countEl) countEl.textContent = visible;
        }

        document.querySelectorAll('#pcdTable [data-filter-key]').forEach(btn => {
            btn.addEventListener('click', e => {
                e.stopPropagation();
                const wasOpenFor = openPop && openPop.dataset.key;
                if (openPop) { openPop.remove(); openPop = null; }
                const key = btn.dataset.filterKey;
                if (wasOpenFor === key) return;
                const pop = document.createElement('div');
                pop.className = 'pcd-filter-pop';
                pop.dataset.key = key;
                pop.innerHTML = '<input type="text" class="form-control form-control-sm" placeholder="Filter..."><div class="d-flex justify-content-end mt-2"><button type="button" class="btn btn-link btn-sm p-0">Clear</button></div>';
                const rect = btn.getBoundingClientRect();
                pop.style.top = (rect.bottom + window.scrollY + 4) + 'px';
                pop.style.left = (rect.left + window.scrollX) + 'px';
                document.body.appendChild(pop);
                openPop = pop;
                const input = pop.querySelector('input');
                input.value = filters[key] || '';
                input.focus();
                input.addEventListener('input', () => {
                    filters[key] = input.value.trim().toLowerCase();
                    btn.classList.toggle('active', !!filters[key]);
                    refreshRows();
                });
                pop.querySelector('button').addEventListener('click', () => {
                    input.value = '';
                    input.dispatchEvent(new Event('input'));
                });
                pop.addEventListener('click', ev => ev.stopPropagation());
            });
        });
        document.addEventListener('click', () => { if (openPop) { openPop.remove(); openPop = null; } });
    })();
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
