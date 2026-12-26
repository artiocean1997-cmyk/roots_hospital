<?php
require_once __DIR__ . '/../../config/db.php';
check_report_access('inventory');
ensure_inventory_purchase_tables($conn);

$pageTitle = 'Inventory Purchases';

$isValidDate = fn($d) => (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $d);
$fromDate = trim($_GET['from_date'] ?? date('Y-m-01'));
$toDate = trim($_GET['to_date'] ?? date('Y-m-d'));
if (!$isValidDate($fromDate)) $fromDate = date('Y-m-01');
if (!$isValidDate($toDate)) $toDate = date('Y-m-d');
if ($fromDate > $toDate) [$fromDate, $toDate] = [$toDate, $fromDate];
$presetOptions = ['today' => 'Today', 'yesterday' => 'Yesterday', 'this_month' => 'This Month', 'last_month' => 'Last Month', 'this_year' => 'This Year'];
$datePreset = isset($presetOptions[$_GET['date_preset'] ?? '']) ? $_GET['date_preset'] : '';

$vendors = [];
$vRes = @mysqli_query($conn, "SELECT id, organization_name FROM inventory_vendors ORDER BY organization_name ASC");
while ($vRes && ($v = mysqli_fetch_assoc($vRes))) {
    $vendors[intval($v['id'])] = trim($v['organization_name'] ?? '');
}
$vendorFilter = intval($_GET['vendor_id'] ?? 0);
if (!isset($vendors[$vendorFilter])) $vendorFilter = 0;

$clinicTitle = 'Roots dental clinic';
$clinicPhone = '';
$clinicRes = @mysqli_query($conn, "SELECT clinic_name, phone FROM clinic_settings ORDER BY id ASC LIMIT 1");
if ($clinicRes && ($c = mysqli_fetch_assoc($clinicRes))) {
    $clinicTitle = $c['clinic_name'] ?: $clinicTitle;
    $clinicPhone = trim($c['phone'] ?? '');
}

$fromEsc = clean_input($conn, $fromDate);
$toEsc = clean_input($conn, $toDate);
$where = "WHERE p.bill_date BETWEEN '$fromEsc' AND '$toEsc'";
if ($vendorFilter > 0) $where .= " AND p.vendor_id = $vendorFilter";

$purchases = [];
$pRes = @mysqli_query($conn, "SELECT p.*, v.organization_name AS vendor_name
                              FROM inventory_purchases p
                              LEFT JOIN inventory_vendors v ON v.id = p.vendor_id
                              $where
                              ORDER BY p.bill_date ASC, p.id ASC");
while ($pRes && ($p = mysqli_fetch_assoc($pRes))) {
    $purchases[intval($p['id'])] = [
        'id' => intval($p['id']),
        'bill_no' => trim($p['bill_no'] ?? ''),
        'vendor' => trim($p['vendor_name'] ?? ''),
        'date' => $p['bill_date'],
        'net' => round(floatval($p['sub_total']) - floatval($p['discount_total']), 2),
        'tax' => round(floatval($p['tax_total']), 2),
        'total' => round(floatval($p['total_amount']), 2),
        'attachments' => json_decode($p['attachments'] ?? '', true) ?: [],
        'items' => [],
    ];
}

$totals = ['gross' => 0.0, 'discount' => 0.0, 'net' => 0.0, 'tax' => 0.0, 'total' => 0.0];
if ($purchases) {
    $idList = implode(',', array_keys($purchases));
    $iRes = @mysqli_query($conn, "SELECT pi.*, i.item_name, i.uom_code
                                  FROM inventory_purchase_items pi
                                  LEFT JOIN inventory_items i ON i.id = pi.item_id
                                  WHERE pi.purchase_id IN ($idList)
                                  ORDER BY pi.id ASC");
    while ($iRes && ($it = mysqli_fetch_assoc($iRes))) {
        $line = [
            'name' => trim($it['item_name'] ?? '') . (!empty($it['uom_code']) ? ' (' . $it['uom_code'] . ')' : ''),
            'qty' => floatval($it['qty']),
            'gross' => round(floatval($it['price']) * floatval($it['qty']), 2),
            'discount' => round(floatval($it['discount']), 2),
            'net' => round(floatval($it['net_amount']), 2),
            'tax' => round(floatval($it['tax_amount']), 2),
            'total' => round(floatval($it['total_amount']), 2),
            'notes' => trim($it['notes'] ?? ''),
        ];
        $purchases[intval($it['purchase_id'])]['items'][] = $line;
        foreach ($totals as $k => $_) $totals[$k] += $line[$k];
    }
}

$hasNotes = false;
foreach ($purchases as $p) {
    foreach ($p['items'] as $it) {
        if ($it['notes'] !== '') { $hasNotes = true; break 2; }
    }
}
$notesCls = $hasNotes ? '' : ' no-print';

$fmt = fn($n) => number_format($n, 2);
$fmtQty = fn($n) => rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.');
$totalCount = count($purchases);
$perPage = list_per_page(10);
$page = min(max(1, intval($_GET['page'] ?? 1)), max(1, (int) ceil($totalCount / $perPage)));
$pagePurchases = array_slice($purchases, ($page - 1) * $perPage, $perPage);

if (($_GET['export'] ?? '') === 'excel') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="Inventory_Purchases_' . date('Ymd', strtotime($fromDate)) . '_' . date('Ymd', strtotime($toDate)) . '.csv"');
    header('Pragma: no-cache');
    header('Expires: 0');
    $output = fopen('php://output', 'w');
    fputs($output, "\xEF\xBB\xBF");
    fputcsv($output, ['BILL NO', 'DATE', 'VENDOR', 'ITEM', 'QUANTITY', 'GROSS AMOUNT', 'DISCOUNT', 'NET AMOUNT', 'TAX', 'TOTAL AMOUNT', 'NOTES']);
    foreach ($purchases as $p) {
        foreach ($p['items'] as $it) {
            fputcsv($output, [$p['bill_no'], date('d-m-Y', strtotime($p['date'])), $p['vendor'], $it['name'], $fmtQty($it['qty']),
                number_format($it['gross'], 2, '.', ''), number_format($it['discount'], 2, '.', ''), number_format($it['net'], 2, '.', ''),
                number_format($it['tax'], 2, '.', ''), number_format($it['total'], 2, '.', ''), $it['notes']]);
        }
    }
    fputcsv($output, ['Total: ' . $totalCount, '', '', '', '', number_format($totals['gross'], 2, '.', ''), number_format($totals['discount'], 2, '.', ''),
        number_format($totals['net'], 2, '.', ''), number_format($totals['tax'], 2, '.', ''), number_format($totals['total'], 2, '.', '')]);
    fclose($output);
    exit();
}

$baseQuery = ['from_date' => $fromDate, 'to_date' => $toDate, 'date_preset' => $datePreset, 'vendor_id' => $vendorFilter];
$pageUrl = BASE_URL . '/inventory-purchase-report';

require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/pagination.php';
?>
<style>
    .ipr-filter-row { display: flex; flex-wrap: wrap; align-items: flex-end; gap: 10px; }
    .ipr-filter-row .form-label { font-size: 0.7rem; color: #334155; margin-bottom: 2px; }
    .ipr-filter-row .form-select { min-width: 120px; }
    .ipr-filter-row .ipr-sep { font-size: 0.85rem; color: #334155; padding-bottom: 5px; }
    .ipr-table th { white-space: nowrap; font-size: 0.66rem; padding: 8px 14px; }
    .ipr-table td { font-size: 0.78rem; padding: 6px 14px; white-space: nowrap; }
    .ipr-table th.ipr-narrow, .ipr-table td.ipr-narrow { width: 28px; padding-left: 6px; padding-right: 6px; text-align: center; }
    .ipr-table td.ipr-item-name { min-width: 160px; padding-left: 28px; }
    .ipr-table td.ipr-notes { white-space: normal; min-width: 80px; max-width: 220px; }
    .ipr-table tr.ipr-group td { background: #f1f5f9; color: #334155; }
    .ipr-table tr.ipr-group td { font-weight: 500; }
    .ipr-table tr.ipr-group .ipr-bill-no { font-weight: 700; margin-right: 6px; }
    .ipr-table tr.ipr-group .ipr-label { color: #64748b; font-weight: 400; font-size: 0.7rem; margin-right: 4px; }
    .ipr-table tfoot td { background: #e5e7eb; font-weight: 500; }
    .ipr-toggle { background: none; border: 0; padding: 0 4px; color: #334155; cursor: pointer; }
    .ipr-toggle.collapsed i { transform: rotate(-90deg); }
    .ipr-col-btn { background: none; border: 0; padding: 0 0 0 6px; color: #334155; font-size: 0.75rem; cursor: pointer; }
    .ipr-col-btn.active { color: var(--theme-primary); }
    .ipr-filter-pop { position: absolute; z-index: 20; background: #fff; border: 1px solid #e2e8f0; border-radius: 6px; padding: 8px; box-shadow: 0 6px 16px rgba(15, 23, 42, .12); min-width: 180px; }
    .ipr-print-header { display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; }
    .ipr-print-clinic { text-align: right; color: var(--theme-primary); font-size: 0.9rem; }
    @media print {
        @page { size: A4 landscape; margin: 10mm; }
        .ipr-col-btn, .ipr-menu, .ipr-toggle { display: none !important; }
        .ipr-table tr.ipr-item { display: table-row !important; }
        .ipr-table .ipr-label { display: none !important; }
        .ipr-table tr.ipr-group td { font-weight: 600; white-space: nowrap; }
        .ipr-table td.ipr-item-name { padding-left: 22px !important; }
        .ipr-table td.text-end, .ipr-table th.text-end { white-space: nowrap !important; }
    }
</style>

<div class="container-fluid py-3">
    <div class="d-flex align-items-start justify-content-between mb-3">
        <div>
            <h4 class="mb-2 fw-semibold text-primary">Inventory Purchases</h4>
            <form method="GET" action="" class="ipr-filter-row no-print">
                <span class="ipr-sep">From</span>
                <div>
                    <input type="date" name="from_date" id="iprFromDate" class="form-control form-control-sm" value="<?php echo htmlspecialchars($fromDate); ?>" required>
                </div>
                <span class="ipr-sep">to</span>
                <div>
                    <input type="date" name="to_date" id="iprToDate" class="form-control form-control-sm" value="<?php echo htmlspecialchars($toDate); ?>" required>
                </div>
                <div>
                    <label class="form-label d-block">Date</label>
                    <select name="date_preset" id="iprDatePreset" class="form-select form-select-sm">
                        <option value="">Select</option>
                        <?php foreach ($presetOptions as $pKey => $pLabel): ?>
                            <option value="<?php echo $pKey; ?>" <?php echo $datePreset === $pKey ? 'selected' : ''; ?>><?php echo $pLabel; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="form-label d-block">Vendors</label>
                    <select name="vendor_id" class="form-select form-select-sm" style="min-width: 180px;">
                        <option value="0">All</option>
                        <?php foreach ($vendors as $vId => $vName): ?>
                            <option value="<?php echo $vId; ?>" <?php echo $vendorFilter === $vId ? 'selected' : ''; ?>><?php echo htmlspecialchars($vName); ?></option>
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
            <a href="javascript:void(0);" onclick="LetterheadPdf.download('.ipr-table-box', 'Inventory_Purchases.pdf', { mode: 'table', printCss: true })" class="export-icon-btn export-pdf" title="Download PDF">
                <i class="fa-solid fa-file-pdf"></i>
            </a>
            <a href="javascript:void(0);" onclick="LetterheadPdf.print('.ipr-table-box', { mode: 'table', printCss: true })" class="export-icon-btn export-print" title="Print">
                <i class="fa-solid fa-print"></i>
            </a>
            <?php endif; ?>
        </div>
    </div>

    <div class="ipr-table-box printable-area">
        <div class="print-only-title d-none">
            <div class="ipr-print-header">
                <div>
                    <h3>Inventory Purchases</h3>
                    <div class="small text-muted">
                        <?php echo date('d/m/Y', strtotime($fromDate)) . ' to ' . date('d/m/Y', strtotime($toDate)); ?>
                        | Vendor: <?php echo htmlspecialchars($vendorFilter ? $vendors[$vendorFilter] : 'All'); ?>
                    </div>
                </div>
                <div class="ipr-print-clinic">
                    <div class="fw-bold"><?php echo htmlspecialchars($clinicTitle); ?></div>
                    <?php if ($clinicPhone !== ''): ?><div class="text-dark"><?php echo htmlspecialchars($clinicPhone); ?></div><?php endif; ?>
                </div>
            </div>
        </div>

        <div class="operatory-table-box table-responsive mb-0">
            <table class="operatory-table ipr-table" id="iprTable">
                <thead>
                    <tr>
                        <th class="no-print ipr-narrow"></th>
                        <th class="no-print ipr-narrow"></th>
                        <th>ITEM<button type="button" class="ipr-col-btn" data-filter-key="item" title="Filter"><i class="fa-solid fa-filter"></i></button></th>
                        <th class="text-end">QUANTITY</th>
                        <th class="text-end">GROSS AMOUNT</th>
                        <th class="text-end">DISCOUNT</th>
                        <th class="text-end">NET AMOUNT</th>
                        <th class="text-end">TAX</th>
                        <th class="text-end">TOTAL AMOUNT</th>
                        <th class="no-print">FILES</th>
                        <th class="<?php echo trim($notesCls); ?>">NOTES</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($purchases)): ?>
                        <tr><td colspan="11" class="text-center text-muted py-4">No inventory purchases found for the selected filters.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($pagePurchases as $p): ?>
                        <tr class="ipr-group" data-group="<?php echo $p['id']; ?>">
                            <td class="no-print ipr-narrow">
                                <button type="button" class="ipr-toggle" title="Expand/Collapse"><i class="fa-solid fa-chevron-down"></i></button>
                            </td>
                            <td class="no-print ipr-narrow">
                                <div class="dropdown ipr-menu">
                                    <a href="#" class="text-muted px-1" data-bs-toggle="dropdown"><i class="fa-solid fa-ellipsis-vertical"></i></a>
                                    <ul class="dropdown-menu dropdown-menu-sm">
                                        <li><a class="dropdown-item small ipr-edit" href="#" data-id="<?php echo $p['id']; ?>"><i class="fa-solid fa-pen-to-square me-2"></i>Edit</a></li>
                                        <li><a class="dropdown-item small text-danger ipr-delete" href="#" data-id="<?php echo $p['id']; ?>" data-bill="<?php echo htmlspecialchars($p['bill_no']); ?>"><i class="fa-solid fa-trash me-2"></i>Delete</a></li>
                                        <li><a class="dropdown-item small" href="<?php echo BASE_URL; ?>/inventory-purchase">Open Purchases</a></li>
                                    </ul>
                                </div>
                            </td>
                            <td colspan="4">
                                <span class="ipr-bill-no"><?php echo htmlspecialchars($p['bill_no']); ?>:</span>
                                From <?php echo htmlspecialchars($p['vendor']); ?> on <?php echo date('j M, Y', strtotime($p['date'])); ?>
                            </td>
                            <td class="text-end"><span class="ipr-label">Net Amount :</span><?php echo $fmt($p['net']); ?></td>
                            <td class="text-end"><span class="ipr-label">Tax :</span><?php echo $fmt($p['tax']); ?></td>
                            <td class="text-end"><span class="ipr-label">Total Amount :</span><?php echo $fmt($p['total']); ?></td>
                            <td class="no-print"></td>
                            <td class="<?php echo trim($notesCls); ?>"></td>
                        </tr>
                        <?php foreach ($p['items'] as $idx => $it): ?>
                            <tr class="ipr-item" data-group="<?php echo $p['id']; ?>" data-item="<?php echo htmlspecialchars(strtolower($it['name'])); ?>">
                                <td class="no-print ipr-narrow"></td>
                                <td class="no-print ipr-narrow"></td>
                                <td class="ipr-item-name"><?php echo htmlspecialchars($it['name']); ?></td>
                                <td class="text-end"><?php echo $fmtQty($it['qty']); ?></td>
                                <td class="text-end"><?php echo $fmt($it['gross']); ?></td>
                                <td class="text-end"><?php echo $fmt($it['discount']); ?></td>
                                <td class="text-end"><?php echo $fmt($it['net']); ?></td>
                                <td class="text-end"><?php echo $fmt($it['tax']); ?></td>
                                <td class="text-end"><?php echo $fmt($it['total']); ?></td>
                                <td class="no-print">
                                    <?php if ($idx === 0): ?>
                                        <?php foreach ($p['attachments'] as $a): ?>
                                            <a href="<?php echo BASE_URL; ?>/uploads/inventory_purchases/<?php echo rawurlencode($a['file'] ?? ''); ?>" target="_blank" title="<?php echo htmlspecialchars($a['name'] ?? $a['file'] ?? ''); ?>"><i class="fa-solid fa-paperclip"></i></a>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </td>
                                <td class="ipr-notes<?php echo $notesCls; ?>"><?php echo htmlspecialchars($it['notes']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endforeach; ?>
                </tbody>
                <?php if (!empty($purchases)): ?>
                    <tfoot>
                        <tr>
                            <td class="no-print ipr-narrow"></td>
                            <td class="no-print ipr-narrow"></td>
                            <td colspan="2">Total: <?php echo $totalCount; ?></td>
                            <td class="text-end"><?php echo $fmt($totals['gross']); ?></td>
                            <td class="text-end"><?php echo $fmt($totals['discount']); ?></td>
                            <td class="text-end"><?php echo $fmt($totals['net']); ?></td>
                            <td class="text-end"><?php echo $fmt($totals['tax']); ?></td>
                            <td class="text-end"><?php echo $fmt($totals['total']); ?></td>
                            <td class="no-print"></td>
                            <td class="<?php echo trim($notesCls); ?>"></td>
                        </tr>
                    </tfoot>
                <?php endif; ?>
            </table>
            <div class="no-print">
                <?php render_pagination($totalCount, $page, $perPage, $pageUrl, $baseQuery); ?>
            </div>
        </div>
    </div>
</div>

<div class="modal fade no-print" id="iprEditModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header py-2">
                <h6 class="modal-title fw-semibold">Edit Inventory Purchase</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body pt-4">
                <?php $ipEditMode = true; require __DIR__ . '/../admin/inventory/purchase/form.php'; ?>
            </div>
        </div>
    </div>
</div>

<script>
    (function() {
        const storeUrl = <?php echo json_encode(BASE_URL . '/inventory-purchase/store.php'); ?>;
        const toast = (msg, type) => { if (typeof showToast === 'function') showToast(msg, type); else alert(msg); };
        const modalEl = document.getElementById('iprEditModal');
        const post = async (action, id) => {
            const fd = new FormData();
            fd.append('form_action', action);
            fd.append('purchase_id', id);
            const res = await fetch(storeUrl, { method: 'POST', body: fd });
            const data = await res.json();
            if (data.status !== 'success') throw new Error(data.message || 'Request failed.');
            return data;
        };

        document.querySelectorAll('.ipr-edit').forEach(a => a.addEventListener('click', async e => {
            e.preventDefault();
            try {
                const data = await post('get_purchase', a.dataset.id);
                window.ipLoadPurchase(data.purchase);
                bootstrap.Modal.getOrCreateInstance(modalEl).show();
            } catch (err) {
                toast(err.message, 'error');
            }
        }));

        document.querySelectorAll('.ipr-delete').forEach(a => a.addEventListener('click', async e => {
            e.preventDefault();
            if (!confirm('Are you sure you want to delete purchase "' + a.dataset.bill + '"? Stock of its items will be reduced.')) return;
            try {
                const data = await post('delete_purchase', a.dataset.id);
                toast(data.message, 'success');
                setTimeout(() => location.reload(), 600);
            } catch (err) {
                toast(err.message, 'error');
            }
        }));

        document.addEventListener('ip:saved', () => {
            bootstrap.Modal.getOrCreateInstance(modalEl).hide();
            setTimeout(() => location.reload(), 600);
        });
    })();
</script>

<script>
    (function() {
        const fromEl = document.getElementById('iprFromDate');
        const toEl = document.getElementById('iprToDate');
        const presetEl = document.getElementById('iprDatePreset');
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

        const tbody = document.querySelector('#iprTable tbody');
        const collapsed = {};
        const filters = {};
        let openPop = null;

        function refreshRows() {
            tbody.querySelectorAll('tr.ipr-group').forEach(groupRow => {
                const gid = groupRow.dataset.group;
                let matches = 0;
                tbody.querySelectorAll('tr.ipr-item[data-group="' + gid + '"]').forEach(tr => {
                    const show = Object.entries(filters).every(([key, text]) => !text || (tr.dataset[key] || '').includes(text));
                    if (show) matches++;
                    tr.style.display = show && !collapsed[gid] ? '' : 'none';
                });
                groupRow.style.display = matches ? '' : 'none';
            });
        }

        tbody.querySelectorAll('.ipr-toggle').forEach(btn => {
            btn.addEventListener('click', () => {
                const gid = btn.closest('tr').dataset.group;
                collapsed[gid] = !collapsed[gid];
                btn.classList.toggle('collapsed', collapsed[gid]);
                refreshRows();
            });
        });

        document.querySelectorAll('#iprTable [data-filter-key]').forEach(btn => {
            btn.addEventListener('click', e => {
                e.stopPropagation();
                const wasOpenFor = openPop && openPop.dataset.key;
                if (openPop) { openPop.remove(); openPop = null; }
                const key = btn.dataset.filterKey;
                if (wasOpenFor === key) return;
                const pop = document.createElement('div');
                pop.className = 'ipr-filter-pop';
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
