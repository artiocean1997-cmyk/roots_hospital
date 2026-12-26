<?php
require_once __DIR__ . '/../../config/db.php';
check_report_access('inventory');
ensure_inventory_consume_tables($conn);

$pageTitle = 'Inventory Consumption';

$isValidDate = fn($d) => (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $d);
$fromDate = trim($_GET['from_date'] ?? date('Y-m-d'));
$toDate = trim($_GET['to_date'] ?? date('Y-m-d'));
if (!$isValidDate($fromDate)) $fromDate = date('Y-m-d');
if (!$isValidDate($toDate)) $toDate = date('Y-m-d');
if ($fromDate > $toDate) [$fromDate, $toDate] = [$toDate, $fromDate];
$presetOptions = ['today' => 'Today', 'yesterday' => 'Yesterday', 'this_month' => 'This Month', 'last_month' => 'Last Month', 'this_year' => 'This Year'];
$datePreset = isset($presetOptions[$_GET['date_preset'] ?? '']) ? $_GET['date_preset'] : (isset($_GET['from_date']) ? '' : 'today');

$doctors = get_active_doctors($conn);
$doctorNames = [];
$dRes = @mysqli_query($conn, "SELECT id, title, first_name, middle_name, surname, short_name FROM doctors");
while ($dRes && ($d = mysqli_fetch_assoc($dRes))) {
    $doctorNames[intval($d['id'])] = format_doctor_display_name($d);
}
$doctorFilter = intval($_GET['doctor_id'] ?? 0);

$sortOptions = ['date' => 'c.consume_date', 'item' => 'i.item_name'];
$sort = isset($sortOptions[$_GET['sort'] ?? '']) ? $_GET['sort'] : 'date';
$dir = ($_GET['dir'] ?? 'asc') === 'desc' ? 'desc' : 'asc';

$clinicTitle = 'Roots dental clinic';
$clinicPhone = '';
$clinicRes = @mysqli_query($conn, "SELECT clinic_name, phone FROM clinic_settings ORDER BY id ASC LIMIT 1");
if ($clinicRes && ($c = mysqli_fetch_assoc($clinicRes))) {
    $clinicTitle = $c['clinic_name'] ?: $clinicTitle;
    $clinicPhone = trim($c['phone'] ?? '');
}

$fromEsc = clean_input($conn, $fromDate);
$toEsc = clean_input($conn, $toDate);
$where = "WHERE c.consume_date BETWEEN '$fromEsc' AND '$toEsc'";
if ($doctorFilter > 0) $where .= " AND c.doctor_id = $doctorFilter";

$rows = [];
$res = @mysqli_query($conn, "SELECT ci.id AS line_id, ci.item_id, c.consume_date, c.doctor_id, ci.qty, ci.notes, i.item_name, i.uom_code
                             FROM inventory_consumption_items ci
                             INNER JOIN inventory_consumptions c ON c.id = ci.consumption_id
                             LEFT JOIN inventory_items i ON i.id = ci.item_id
                             $where
                             ORDER BY {$sortOptions[$sort]} $dir, c.id ASC, ci.id ASC");
while ($res && ($r = mysqli_fetch_assoc($res))) {
    $rows[] = [
        'line_id' => intval($r['line_id']),
        'item_id' => intval($r['item_id']),
        'doctor_id' => intval($r['doctor_id']),
        'date' => $r['consume_date'],
        'item' => trim($r['item_name'] ?? '') . (!empty($r['uom_code']) ? ' (' . $r['uom_code'] . ')' : ''),
        'qty' => intval($r['qty']),
        'doctor' => $doctorNames[intval($r['doctor_id'])] ?? '',
        'notes' => trim($r['notes'] ?? ''),
    ];
}

$items = [];
$iRes = @mysqli_query($conn, "SELECT id, item_name, uom_code, stock_count FROM inventory_items WHERE is_active = 1 ORDER BY item_name ASC");
while ($iRes && ($it = mysqli_fetch_assoc($iRes))) {
    $items[intval($it['id'])] = ['name' => $it['item_name'] . (!empty($it['uom_code']) ? ' (' . $it['uom_code'] . ')' : ''), 'stock' => intval($it['stock_count'])];
}

$totalCount = count($rows);
$perPage = list_per_page(20);
$page = min(max(1, intval($_GET['page'] ?? 1)), max(1, (int) ceil($totalCount / $perPage)));
$pageRows = array_slice($rows, ($page - 1) * $perPage, $perPage);

if (($_GET['export'] ?? '') === 'excel') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="Inventory_Consumption_' . date('Ymd', strtotime($fromDate)) . '_' . date('Ymd', strtotime($toDate)) . '.csv"');
    header('Pragma: no-cache');
    header('Expires: 0');
    $output = fopen('php://output', 'w');
    fputs($output, "\xEF\xBB\xBF");
    fputcsv($output, ['CONSUMPTION DATE', 'ITEM NAME', 'QUANTITY', 'DOCTOR', 'NOTE']);
    foreach ($rows as $r) {
        fputcsv($output, [date('d-m-Y', strtotime($r['date'])), $r['item'], $r['qty'], $r['doctor'], $r['notes']]);
    }
    fputcsv($output, ['Count: ' . $totalCount]);
    fclose($output);
    exit();
}

$baseQuery = ['from_date' => $fromDate, 'to_date' => $toDate, 'date_preset' => $datePreset, 'doctor_id' => $doctorFilter ?: '', 'sort' => $sort, 'dir' => $dir];
$pageUrl = BASE_URL . '/inventory-consumption-report';
$sortUrl = function ($key) use ($baseQuery, $sort, $dir, $pageUrl) {
    $nextDir = ($sort === $key && $dir === 'asc') ? 'desc' : 'asc';
    return $pageUrl . '?' . http_build_query(array_merge($baseQuery, ['sort' => $key, 'dir' => $nextDir]));
};
$sortIcon = fn($key) => $sort !== $key ? 'fa-sort' : ($dir === 'asc' ? 'fa-sort-up' : 'fa-sort-down');

require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/pagination.php';
?>
<style>
    .icr-filter-row { display: flex; flex-wrap: wrap; align-items: flex-end; gap: 10px; }
    .icr-filter-row .form-label { font-size: 0.7rem; color: #334155; margin-bottom: 2px; }
    .icr-filter-row .form-select { min-width: 120px; }
    .icr-filter-row .icr-sep { font-size: 0.85rem; color: #334155; padding-bottom: 5px; }
    .icr-table th { white-space: nowrap; font-size: 0.66rem; padding: 8px 14px; }
    .icr-table td { font-size: 0.78rem; padding: 6px 14px; white-space: nowrap; }
    .icr-table td.icr-date { font-style: italic; font-weight: 600; color: #64748b; }
    .icr-table td.icr-notes { white-space: normal; min-width: 80px; max-width: 260px; }
    .icr-table tfoot td { background: #e5e7eb; font-weight: 500; }
    .icr-table th.icr-narrow, .icr-table td.icr-narrow { width: 28px; padding-left: 6px; padding-right: 6px; text-align: center; }
    .icr-sort { color: inherit; text-decoration: none; }
    .icr-sort i { margin-left: 4px; color: #64748b; }
    .icr-col-btn { background: none; border: 0; padding: 0 0 0 6px; color: #334155; font-size: 0.75rem; cursor: pointer; }
    .icr-col-btn.active { color: var(--theme-primary); }
    .icr-filter-pop { position: absolute; z-index: 20; background: #fff; border: 1px solid #e2e8f0; border-radius: 6px; padding: 8px; box-shadow: 0 6px 16px rgba(15, 23, 42, .12); min-width: 180px; }
    .icr-print-header { display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; }
    .icr-print-clinic { text-align: right; color: var(--theme-primary); font-size: 0.9rem; }
    @media print {
        @page { size: A4 portrait; margin: 10mm; }
        .icr-col-btn, .icr-sort i { display: none !important; }
    }
</style>

<div class="container-fluid py-3">
    <div class="d-flex align-items-start justify-content-between mb-3">
        <div>
            <h4 class="mb-2 fw-semibold text-primary">Inventory Consumption</h4>
            <form method="GET" action="" class="icr-filter-row no-print">
                <span class="icr-sep">From</span>
                <div>
                    <input type="date" name="from_date" id="icrFromDate" class="form-control form-control-sm" value="<?php echo htmlspecialchars($fromDate); ?>" required>
                </div>
                <span class="icr-sep">to</span>
                <div>
                    <input type="date" name="to_date" id="icrToDate" class="form-control form-control-sm" value="<?php echo htmlspecialchars($toDate); ?>" required>
                </div>
                <div>
                    <label class="form-label d-block">Date</label>
                    <select name="date_preset" id="icrDatePreset" class="form-select form-select-sm">
                        <option value="">Select</option>
                        <?php foreach ($presetOptions as $pKey => $pLabel): ?>
                            <option value="<?php echo $pKey; ?>" <?php echo $datePreset === $pKey ? 'selected' : ''; ?>><?php echo $pLabel; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="form-label d-block">Doctor</label>
                    <select name="doctor_id" class="form-select form-select-sm" style="min-width: 160px;">
                        <option value="">All</option>
                        <?php foreach ($doctors as $d): ?>
                            <option value="<?php echo $d['id']; ?>" <?php echo $doctorFilter === $d['id'] ? 'selected' : ''; ?>><?php echo htmlspecialchars($d['name']); ?></option>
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
            <a href="javascript:void(0);" onclick="downloadTableAsPDF('.icr-table-box', 'Inventory_Consumption.pdf', 'Inventory Consumption (<?php echo date('d M Y', strtotime($fromDate)) . ' - ' . date('d M Y', strtotime($toDate)); ?>)')" class="export-icon-btn export-pdf" title="Download PDF">
                <i class="fa-solid fa-file-pdf"></i>
            </a>
            <a href="javascript:void(0);" onclick="printTableAsPDF('.icr-table-box', 'Inventory_Consumption.pdf', 'Inventory Consumption (<?php echo date('d M Y', strtotime($fromDate)) . ' - ' . date('d M Y', strtotime($toDate)); ?>)')" class="export-icon-btn export-print" title="Print">
                <i class="fa-solid fa-print"></i>
            </a>
            <?php endif; ?>
        </div>
    </div>

    <div class="icr-table-box printable-area">
        <div class="print-only-title d-none">
            <div class="icr-print-header">
                <div>
                    <h3>Inventory Consumption</h3>
                    <div class="small text-muted">
                        <?php echo date('d/m/Y', strtotime($fromDate)) . ' to ' . date('d/m/Y', strtotime($toDate)); ?>
                        | Doctor: <?php echo htmlspecialchars($doctorFilter ? ($doctorNames[$doctorFilter] ?? 'All') : 'All'); ?>
                    </div>
                </div>
                <div class="icr-print-clinic">
                    <div class="fw-bold"><?php echo htmlspecialchars($clinicTitle); ?></div>
                    <?php if ($clinicPhone !== ''): ?><div class="text-dark"><?php echo htmlspecialchars($clinicPhone); ?></div><?php endif; ?>
                </div>
            </div>
        </div>

        <div class="operatory-table-box table-responsive mb-0">
            <table class="operatory-table icr-table w-100" id="icrTable">
                <thead>
                    <tr>
                        <th class="no-print icr-narrow"></th>
                        <th><a href="<?php echo htmlspecialchars($sortUrl('date')); ?>" class="icr-sort">CONSUMPTION DATE<i class="fa-solid <?php echo $sortIcon('date'); ?>"></i></a></th>
                        <th>
                            <a href="<?php echo htmlspecialchars($sortUrl('item')); ?>" class="icr-sort">ITEM NAME<i class="fa-solid <?php echo $sortIcon('item'); ?>"></i></a>
                            <button type="button" class="icr-col-btn" data-filter-key="item" title="Filter"><i class="fa-solid fa-filter"></i></button>
                        </th>
                        <th class="text-end">QUANTITY</th>
                        <th>DOCTOR</th>
                        <th>NOTE</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($rows)): ?>
                        <tr><td colspan="6" class="text-center text-muted py-4">No inventory consumption found for the selected filters.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($pageRows as $r): ?>
                        <tr class="icr-row" data-item="<?php echo htmlspecialchars(strtolower($r['item'])); ?>">
                            <td class="no-print icr-narrow">
                                <div class="dropdown">
                                    <a href="#" class="text-muted px-1" data-bs-toggle="dropdown"><i class="fa-solid fa-ellipsis-vertical"></i></a>
                                    <ul class="dropdown-menu dropdown-menu-sm">
                                        <li><a class="dropdown-item small icr-edit" href="#" data-line="<?php echo htmlspecialchars(json_encode(['line_id' => $r['line_id'], 'consume_date' => $r['date'], 'doctor_id' => $r['doctor_id'], 'item_id' => $r['item_id'], 'qty' => $r['qty'], 'item_notes' => $r['notes']])); ?>"><i class="fa-solid fa-pen-to-square me-2"></i>Edit</a></li>
                                        <li><a class="dropdown-item small text-danger icr-delete" href="#" data-id="<?php echo $r['line_id']; ?>" data-item="<?php echo htmlspecialchars($r['item']); ?>"><i class="fa-solid fa-trash me-2"></i>Delete</a></li>
                                    </ul>
                                </div>
                            </td>
                            <td class="icr-date"><?php echo date('d M, Y', strtotime($r['date'])); ?></td>
                            <td><?php echo htmlspecialchars($r['item']); ?></td>
                            <td class="text-end"><?php echo $r['qty']; ?></td>
                            <td><?php echo htmlspecialchars($r['doctor']); ?></td>
                            <td class="icr-notes"><?php echo htmlspecialchars($r['notes']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
                <?php if (!empty($rows)): ?>
                    <tfoot>
                        <tr><td class="no-print icr-narrow"></td><td colspan="5">Count: <?php echo $totalCount; ?></td></tr>
                    </tfoot>
                <?php endif; ?>
            </table>
            <div class="no-print">
                <?php render_pagination($totalCount, $page, $perPage, $pageUrl, $baseQuery); ?>
            </div>
        </div>
    </div>
</div>

<div class="modal fade no-print" id="icrEditModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form class="modal-content" id="icrEditForm" autocomplete="off" novalidate>
            <div class="modal-header py-2">
                <h6 class="modal-title fw-semibold">Edit Inventory Consumption</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" name="form_action" value="update_item">
                <input type="hidden" name="line_id">
                <div class="row g-3">
                    <div class="col-6">
                        <label class="form-label small mb-1">Consumption Date <span class="text-danger">*</span></label>
                        <input type="date" name="consume_date" class="form-control form-control-sm" max="<?php echo date('Y-m-d'); ?>" required>
                    </div>
                    <div class="col-6">
                        <label class="form-label small mb-1">Doctor <span class="text-danger">*</span></label>
                        <select name="doctor_id" class="form-select form-select-sm" required>
                            <option value="">Select Doctor</option>
                            <?php foreach ($doctors as $d): ?>
                                <option value="<?php echo $d['id']; ?>"><?php echo htmlspecialchars($d['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-8">
                        <label class="form-label small mb-1">Inventory Item <span class="text-danger">*</span></label>
                        <select name="item_id" class="form-select form-select-sm" required>
                            <option value="">Select Inventory Item</option>
                            <?php foreach ($items as $iId => $it): ?>
                                <option value="<?php echo $iId; ?>"><?php echo htmlspecialchars($it['name']); ?> (Stock: <?php echo $it['stock']; ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-4">
                        <label class="form-label small mb-1">Quantity <span class="text-danger">*</span></label>
                        <input type="number" name="qty" class="form-control form-control-sm" min="1" step="1" required>
                    </div>
                    <div class="col-12">
                        <label class="form-label small mb-1">Note</label>
                        <input type="text" name="item_notes" class="form-control form-control-sm" maxlength="255">
                    </div>
                </div>
                <div class="small text-muted mt-2">Date and Doctor apply to every item saved in the same consumption entry.</div>
            </div>
            <div class="modal-footer py-2">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary btn-sm px-4" id="icrSaveBtn">Save</button>
            </div>
        </form>
    </div>
</div>

<script>
    (function() {
        const storeUrl = <?php echo json_encode(BASE_URL . '/inventory-consume/store.php'); ?>;
        const toast = (msg, type) => { if (typeof showToast === 'function') showToast(msg, type); else alert(msg); };
        const modalEl = document.getElementById('icrEditModal');
        const form = document.getElementById('icrEditForm');
        const saveBtn = document.getElementById('icrSaveBtn');
        const send = async fd => {
            const res = await fetch(storeUrl, { method: 'POST', body: fd });
            const data = await res.json();
            if (data.status !== 'success') throw new Error(data.message || 'Request failed.');
            return data;
        };

        document.querySelectorAll('.icr-edit').forEach(a => a.addEventListener('click', e => {
            e.preventDefault();
            const line = JSON.parse(a.dataset.line);
            Object.entries(line).forEach(([k, v]) => { if (form.elements[k]) form.elements[k].value = v || ''; });
            bootstrap.Modal.getOrCreateInstance(modalEl).show();
        }));

        form.addEventListener('submit', async e => {
            e.preventDefault();
            if (!form.consume_date.value) return toast('Please select a Consumption Date.', 'error');
            if (!form.doctor_id.value) return toast('Please select a Doctor.', 'error');
            if (!form.item_id.value) return toast('Please select an Inventory Item.', 'error');
            if (!(Number(form.qty.value) >= 1 && Number.isInteger(Number(form.qty.value)))) return toast('Please enter a valid Quantity.', 'error');
            saveBtn.disabled = true;
            try {
                const data = await send(new FormData(form));
                toast(data.message, 'success');
                bootstrap.Modal.getOrCreateInstance(modalEl).hide();
                setTimeout(() => location.reload(), 600);
            } catch (err) {
                toast(err.message, 'error');
            } finally {
                saveBtn.disabled = false;
            }
        });

        document.querySelectorAll('.icr-delete').forEach(a => a.addEventListener('click', async e => {
            e.preventDefault();
            if (!confirm('Are you sure you want to delete consumption of "' + a.dataset.item + '"? Its quantity will be added back to stock.')) return;
            const fd = new FormData();
            fd.append('form_action', 'delete_item');
            fd.append('line_id', a.dataset.id);
            try {
                const data = await send(fd);
                toast(data.message, 'success');
                setTimeout(() => location.reload(), 600);
            } catch (err) {
                toast(err.message, 'error');
            }
        }));
    })();
</script>

<script>
    (function() {
        const fromEl = document.getElementById('icrFromDate');
        const toEl = document.getElementById('icrToDate');
        const presetEl = document.getElementById('icrDatePreset');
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
        let openPop = null;

        function refreshRows() {
            document.querySelectorAll('#icrTable tbody tr.icr-row').forEach(tr => {
                const show = Object.entries(filters).every(([key, text]) => !text || (tr.dataset[key] || '').includes(text));
                tr.style.display = show ? '' : 'none';
            });
        }

        document.querySelectorAll('#icrTable [data-filter-key]').forEach(btn => {
            btn.addEventListener('click', e => {
                e.stopPropagation();
                const wasOpenFor = openPop && openPop.dataset.key;
                if (openPop) { openPop.remove(); openPop = null; }
                const key = btn.dataset.filterKey;
                if (wasOpenFor === key) return;
                const pop = document.createElement('div');
                pop.className = 'icr-filter-pop';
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
