<?php
require_once __DIR__ . '/../../config/db.php';
check_report_access('accounting');
ensure_payments_made_table($conn);
ensure_refunds_table($conn);
ensure_rate_card_payments_table($conn);

$pageTitle = 'Ledger';

$isValidDate = fn($d) => (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $d);
$fromDate = trim($_GET['from_date'] ?? date('Y-m-01'));
$toDate = trim($_GET['to_date'] ?? date('Y-m-d'));
if (!$isValidDate($fromDate)) $fromDate = date('Y-m-01');
if (!$isValidDate($toDate)) $toDate = date('Y-m-d');
if ($fromDate > $toDate) [$fromDate, $toDate] = [$toDate, $fromDate];
$datePreset = trim($_GET['date_preset'] ?? '');

$typeOptions = ['patient' => 'Patient', 'doctor' => 'Doctor', 'vendor' => 'Vendor', 'account' => 'Account/Ratecard/Wallet'];
$typeFilter = isset($typeOptions[$_GET['type'] ?? '']) ? $_GET['type'] : 'vendor';
$partyParam = trim($_GET['party'] ?? '');

$clinicTitle = 'Roots dental clinic';
$clinicPhone = '';
$clinicRes = @mysqli_query($conn, "SELECT clinic_name, phone FROM clinic_settings ORDER BY id ASC LIMIT 1");
if ($clinicRes && ($c = mysqli_fetch_assoc($clinicRes))) {
    $clinicTitle = $c['clinic_name'] ?: $clinicTitle;
    $clinicPhone = trim($c['phone'] ?? '');
}

$fullName = fn(array $r) => preg_replace('/\s+/', ' ', trim(($r['title'] ?? '') . ' ' . ($r['first_name'] ?? '') . ' ' . ($r['middle_name'] ?? '') . ' ' . ($r['surname'] ?? '')));

$partyOptions = ['patient' => [], 'doctor' => [], 'vendor' => [], 'account' => []];
$res = @mysqli_query($conn, "SELECT id, name, middle_name, surname, patient_code FROM patients WHERE is_active = 1 OR is_active IS NULL ORDER BY name ASC, surname ASC");
while ($res && ($r = mysqli_fetch_assoc($res))) {
    $code = trim($r['patient_code'] ?? '');
    $label = preg_replace('/\s+/', ' ', trim(($r['name'] ?? '') . ' ' . ($r['middle_name'] ?? '') . ' ' . ($r['surname'] ?? ''))) . ($code !== '' ? ' (' . $code . ')' : '');
    $partyOptions['patient'][] = ['value' => (string) $r['id'], 'label' => $label, 'group' => ''];
}
$res = @mysqli_query($conn, "SELECT id, title, first_name, middle_name, surname, role FROM doctors WHERE is_active = 1 ORDER BY first_name ASC, surname ASC");
while ($res && ($r = mysqli_fetch_assoc($res))) {
    $roleLabel = strcasecmp(trim($r['role'] ?? ''), 'Staff') === 0 ? 'Staff' : 'Doctor';
    $partyOptions['doctor'][] = ['value' => (string) $r['id'], 'label' => $fullName($r) . ' (' . $roleLabel . ')', 'group' => ''];
}
$res = @mysqli_query($conn, "SELECT id, organization_name FROM inventory_vendors WHERE is_active = 1 ORDER BY organization_name ASC");
while ($res && ($r = mysqli_fetch_assoc($res))) {
    $partyOptions['vendor'][] = ['value' => (string) $r['id'], 'label' => trim($r['organization_name'] ?? ''), 'group' => ''];
}
$res = @mysqli_query($conn, "SELECT id, account_name, account_group FROM accounts WHERE is_active = 1 ORDER BY account_group ASC, account_name ASC");
while ($res && ($r = mysqli_fetch_assoc($res))) {
    $partyOptions['account'][] = ['value' => 'acc:' . $r['id'], 'label' => trim($r['account_name'] ?? ''), 'group' => trim($r['account_group'] ?? '')];
}
$res = @mysqli_query($conn, "SELECT id, name FROM rate_cards WHERE is_active = 1 ORDER BY name ASC");
while ($res && ($r = mysqli_fetch_assoc($res))) {
    $partyOptions['account'][] = ['value' => 'rc:' . $r['id'], 'label' => trim($r['name'] ?? ''), 'group' => 'Rate Cards'];
}

$partyName = '';
$partyId = 0;
$partyKind = $typeFilter;
foreach ($partyOptions[$typeFilter] as $opt) {
    if ($opt['value'] === $partyParam) {
        $partyName = $opt['label'];
        break;
    }
}
if ($partyName !== '') {
    if ($typeFilter === 'account') {
        [$partyKind, $idPart] = explode(':', $partyParam, 2);
        $partyId = intval($idPart);
    } else {
        $partyId = intval($partyParam);
    }
}

$payModeText = fn(array $r) => implode(' - ', array_filter([trim($r['payment_mode'] ?? ''), trim($r['payment_account'] ?? '')], 'strlen'));
$pmVoucherNo = fn($id) => 'PM-' . str_pad($id, 5, '0', STR_PAD_LEFT);

// Every entry: date, sort key, voucher type/no, particular, debit, credit, notes.
$entries = [];
$addEntry = function ($date, $id, $vType, $vNo, $particular, $debit, $credit, $notes) use (&$entries) {
    $entries[] = [
        'date' => $date, 'id' => intval($id), 'vtype' => $vType, 'vno' => $vNo, 'particular' => trim((string) $particular),
        'debit' => round(floatval($debit), 2), 'credit' => round(floatval($credit), 2), 'notes' => trim((string) $notes),
    ];
};

if ($partyId > 0) {
    $toEsc = clean_input($conn, $toDate);
    if ($partyKind === 'patient') {
        $res = @mysqli_query($conn, "SELECT i.id, i.invoice_no, i.invoice_date, i.total_amount, i.notes,
                                            GROUP_CONCAT(ii.item_description ORDER BY ii.id SEPARATOR ', ') AS items
                                     FROM invoices i LEFT JOIN invoice_items ii ON ii.invoice_id = i.id
                                     WHERE i.patient_id = $partyId AND i.invoice_date <= '$toEsc' GROUP BY i.id");
        while ($res && ($r = mysqli_fetch_assoc($res))) {
            $addEntry($r['invoice_date'], $r['id'], 'Invoice', $r['invoice_no'], $r['items'] ?: 'Treatment', $r['total_amount'], 0, $r['notes']);
        }
        $res = @mysqli_query($conn, "SELECT id, payment_date, amount, payment_method, payment_account, notes FROM payments
                                     WHERE patient_id = $partyId AND payment_date <= '$toEsc'");
        while ($res && ($r = mysqli_fetch_assoc($res))) {
            $particular = implode(' - ', array_filter([trim($r['payment_method'] ?? '') ?: 'Cash', trim($r['payment_account'] ?? '')], 'strlen'));
            $addEntry($r['payment_date'], $r['id'], 'Receipt', 'Receipt #' . $r['id'], $particular, 0, $r['amount'], $r['notes']);
        }
        $res = @mysqli_query($conn, "SELECT rf.id, rf.refund_date, rf.amount, rf.refund_method, rf.reason, i.invoice_no
                                     FROM refunds rf LEFT JOIN invoices i ON i.id = rf.invoice_id
                                     WHERE rf.patient_id = $partyId AND rf.refund_date <= '$toEsc'");
        while ($res && ($r = mysqli_fetch_assoc($res))) {
            $particular = (trim($r['refund_method'] ?? '') ?: 'Cash') . ($r['invoice_no'] ? ' - Invoice ' . $r['invoice_no'] : '');
            $addEntry($r['refund_date'], $r['id'], 'Refund', 'Refund #' . $r['id'], $particular, $r['amount'], 0, $r['reason']);
        }
    } elseif ($partyKind === 'doctor' || $partyKind === 'vendor') {
        $where = $partyKind === 'doctor' ? "made_to = 'staff' AND doctor_id = $partyId" : "made_to = 'vendor' AND vendor_id = $partyId";
        $res = @mysqli_query($conn, "SELECT * FROM payments_made WHERE $where AND payment_date <= '$toEsc'");
        while ($res && ($r = mysqli_fetch_assoc($res))) {
            $addEntry($r['payment_date'], $r['id'], 'Payment', $pmVoucherNo($r['id']), $payModeText($r), $r['amount'], 0, $r['notes']);
        }
    } elseif ($partyKind === 'acc') {
        $res = @mysqli_query($conn, "SELECT pm.*, v.organization_name AS vendor_name, ea.account_name AS expense_name,
                                            TRIM(CONCAT_WS(' ', d.title, d.first_name, d.middle_name, d.surname)) AS doctor_name
                                     FROM payments_made pm
                                     LEFT JOIN inventory_vendors v ON v.id = pm.vendor_id
                                     LEFT JOIN doctors d ON d.id = pm.doctor_id
                                     LEFT JOIN accounts ea ON ea.id = pm.expense_account_id
                                     WHERE (pm.payment_account_id = $partyId OR pm.expense_account_id = $partyId) AND pm.payment_date <= '$toEsc'");
        while ($res && ($r = mysqli_fetch_assoc($res))) {
            $paidTo = ['vendor' => $r['vendor_name'], 'staff' => $r['doctor_name'], 'expense' => $r['expense_name']][$r['made_to']] ?? '';
            if (intval($r['payment_account_id']) === $partyId) {
                $addEntry($r['payment_date'], $r['id'], 'Payment', $pmVoucherNo($r['id']), $paidTo, 0, $r['amount'], $r['notes']);
            }
            if (intval($r['expense_account_id']) === $partyId) {
                $addEntry($r['payment_date'], $r['id'], 'Payment', $pmVoucherNo($r['id']), $payModeText($r), $r['amount'], 0, $r['notes']);
            }
        }
        $accNameEsc = clean_input($conn, $partyName);
        $res = @mysqli_query($conn, "SELECT p.id, p.payment_date, p.amount, p.notes, pt.name, pt.middle_name, pt.surname, pt.patient_code
                                     FROM payments p LEFT JOIN patients pt ON pt.id = p.patient_id
                                     WHERE p.payment_account = '$accNameEsc' AND p.payment_date <= '$toEsc'");
        while ($res && ($r = mysqli_fetch_assoc($res))) {
            $code = trim($r['patient_code'] ?? '');
            $patient = preg_replace('/\s+/', ' ', trim(($r['name'] ?? '') . ' ' . ($r['middle_name'] ?? '') . ' ' . ($r['surname'] ?? ''))) . ($code !== '' ? ' (' . $code . ')' : '');
            $addEntry($r['payment_date'], $r['id'], 'Receipt', 'Receipt #' . $r['id'], $patient, $r['amount'], 0, $r['notes']);
        }
    } elseif ($partyKind === 'rc') {
        $res = @mysqli_query($conn, "SELECT * FROM rate_card_payments WHERE rate_card_id = $partyId AND payment_date <= '$toEsc'");
        while ($res && ($r = mysqli_fetch_assoc($res))) {
            $particular = implode(' - ', array_filter([trim($r['payment_method'] ?? '') ?: 'Cash', trim($r['payment_account'] ?? '')], 'strlen'));
            $addEntry($r['payment_date'], $r['id'], 'Receipt', 'Receipt #' . $r['id'], $particular, 0, $r['amount'], $r['notes']);
        }
    }
}

usort($entries, fn($a, $b) => strcmp($a['date'], $b['date']) ?: strcmp($a['vtype'], $b['vtype']) ?: ($a['id'] <=> $b['id']));

$opening = 0.0;
$rows = [];
foreach ($entries as $e) {
    if ($e['date'] < $fromDate) {
        $opening += $e['debit'] - $e['credit'];
    } else {
        $rows[] = $e;
    }
}
$opening = round($opening, 2);
$totalDebit = ($opening > 0 ? $opening : 0) + array_sum(array_column($rows, 'debit'));
$totalCredit = ($opening < 0 ? -$opening : 0) + array_sum(array_column($rows, 'credit'));
$closing = round($totalDebit - $totalCredit, 2);
$fmt = fn($n) => number_format($n, 2);
$fmtDate = fn($d) => date('j M, Y', strtotime($d));

if (($_GET['export'] ?? '') === 'excel' && $partyId > 0) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="Ledger_' . date('Ymd', strtotime($fromDate)) . '_' . date('Ymd', strtotime($toDate)) . '.csv"');
    header('Pragma: no-cache');
    header('Expires: 0');
    $csvAmt = fn($n) => $n != 0 ? number_format($n, 2, '.', '') : '';
    $output = fopen('php://output', 'w');
    fputs($output, "\xEF\xBB\xBF");
    fputcsv($output, ['Ledger: ' . $partyName, $typeOptions[$typeFilter], date('d-m-Y', strtotime($fromDate)) . ' to ' . date('d-m-Y', strtotime($toDate))]);
    fputcsv($output, ['DATE', 'VOUCHER TYPE', 'VOUCHER NO', 'PARTICULAR', 'DEBIT AMOUNT', 'CREDIT AMOUNT', 'NOTES']);
    fputcsv($output, [date('d-m-Y', strtotime($fromDate)), 'Balance c/f', '', '', $csvAmt(max(0, $opening)), $csvAmt(max(0, -$opening)), '']);
    foreach ($rows as $r) {
        fputcsv($output, [date('d-m-Y', strtotime($r['date'])), $r['vtype'], $r['vno'], $r['particular'], $csvAmt($r['debit']), $csvAmt($r['credit']), $r['notes']]);
    }
    fputcsv($output, ['Total', '', '', '', number_format($totalDebit, 2, '.', ''), number_format($totalCredit, 2, '.', ''), '']);
    fputcsv($output, ['Closing Balance', '', '', '', $csvAmt(max(0, $closing)), $csvAmt(max(0, -$closing)), '']);
    fclose($output);
    exit();
}

$baseQuery = ['from_date' => $fromDate, 'to_date' => $toDate, 'date_preset' => $datePreset, 'type' => $typeFilter, 'party' => $partyParam];
$pageUrl = BASE_URL . '/ledger';

require_once __DIR__ . '/../../includes/header.php';
?>
<style>
    .ldg-filter-row { display: flex; flex-wrap: wrap; align-items: center; gap: 10px; }
    .ldg-filter-row .ldg-text { font-size: 0.82rem; color: #334155; }
    .ldg-field { position: relative; border: 1px solid #cbd5e1; border-radius: 4px; background: #fff; }
    .ldg-field:focus-within { border-color: var(--theme-primary); }
    .ldg-field > .ldg-label { position: absolute; top: -7px; left: 8px; padding: 0 3px; background: #fff; font-size: 0.62rem; color: #64748b; line-height: 1; z-index: 1; }
    .ldg-field .form-control, .ldg-field .form-select { border: 0; box-shadow: none; font-size: 0.8rem; padding: 6px 10px; background-color: transparent; }
    .ldg-field .form-select { padding-right: 30px; }
    .ldg-party { width: 280px; }
    .ldg-table { max-width: 1000px; }
    .ldg-table th { white-space: nowrap; font-size: 0.68rem; }
    .ldg-table td { font-size: 0.8rem; }
    .ldg-table tr.ldg-foot td { background: #e5e7eb; font-weight: 500; }
    .ldg-print-header { display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; }
    .ldg-print-clinic { text-align: right; color: var(--theme-primary); font-size: 0.9rem; }
    @media print {
        @page { size: A4 portrait; margin: 10mm; }
    }
</style>

<div class="container-fluid py-3">
    <div class="d-flex align-items-start justify-content-between mb-3">
        <div>
            <h4 class="mb-3 fw-semibold text-primary">Ledger</h4>
            <form method="GET" action="" class="ldg-filter-row no-print" id="ldgForm">
                <span class="ldg-text">From</span>
                <div class="ldg-field">
                    <input type="date" name="from_date" id="ldgFrom" class="form-control" value="<?php echo htmlspecialchars($fromDate); ?>" required>
                </div>
                <span class="ldg-text">to</span>
                <div class="ldg-field">
                    <input type="date" name="to_date" id="ldgTo" class="form-control" value="<?php echo htmlspecialchars($toDate); ?>" required>
                </div>
                <div class="ldg-field" style="min-width: 130px;">
                    <span class="ldg-label">Date</span>
                    <select name="date_preset" id="ldgPreset" class="form-select">
                        <option value="">Select</option>
                        <?php foreach (['today' => 'Today', 'yesterday' => 'Yesterday', 'this_month' => 'This Month', 'last_month' => 'Last Month', 'this_year' => 'This Year'] as $pKey => $pLabel): ?>
                            <option value="<?php echo $pKey; ?>" <?php echo $datePreset === $pKey ? 'selected' : ''; ?>><?php echo $pLabel; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="ldg-field" style="min-width: 160px;">
                    <span class="ldg-label">Type</span>
                    <select name="type" id="ldgType" class="form-select">
                        <?php foreach ($typeOptions as $tKey => $tLabel): ?>
                            <option value="<?php echo $tKey; ?>" <?php echo $typeFilter === $tKey ? 'selected' : ''; ?>><?php echo $tLabel; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="ldg-field ldg-party">
                    <span class="ldg-label" id="ldgPartyLabel"><?php echo htmlspecialchars($typeOptions[$typeFilter]); ?></span>
                    <select id="ldgPartySelect" class="form-select"></select>
                    <input type="hidden" name="party" id="ldgParty" value="<?php echo htmlspecialchars($partyParam); ?>">
                </div>
                <button type="submit" class="btn btn-primary btn-sm px-4">View</button>
                <a href="<?php echo htmlspecialchars($pageUrl); ?>" class="btn btn-secondary btn-sm px-4">Reset</a>
            </form>
        </div>
        <?php if ($partyId > 0): ?>
            <div class="d-flex gap-2 no-print">
                <?php if (can_export_report()): ?>
                <a href="<?php echo htmlspecialchars($pageUrl . '?' . http_build_query(array_merge($baseQuery, ['export' => 'excel']))); ?>" class="export-icon-btn export-excel" title="Export Excel">
                    <i class="fa-solid fa-file-excel"></i>
                </a>
                <a href="javascript:void(0);" onclick="downloadTableAsPDF('.ldg-table-box', 'Ledger.pdf', <?php echo htmlspecialchars(json_encode('Ledger - ' . $partyName), ENT_QUOTES); ?>)" class="export-icon-btn export-pdf" title="Download PDF">
                    <i class="fa-solid fa-file-pdf"></i>
                </a>
                <a href="javascript:void(0);" onclick="printTableAsPDF('.ldg-table-box', 'Ledger.pdf', <?php echo htmlspecialchars(json_encode('Ledger - ' . $partyName), ENT_QUOTES); ?>)" class="export-icon-btn export-print" title="Print">
                    <i class="fa-solid fa-print"></i>
                </a>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>

    <?php if ($partyId <= 0): ?>
        <div class="text-muted small py-4">Select a <?php echo htmlspecialchars(strtolower($typeOptions[$typeFilter])); ?> and click View to see the ledger.</div>
    <?php else: ?>
        <div class="ldg-table-box printable-area">
            <div class="print-only-title d-none">
                <div class="ldg-print-header">
                    <div>
                        <h3>Ledger - <?php echo htmlspecialchars($partyName); ?></h3>
                        <div class="small text-muted">
                            <?php echo date('d/m/Y', strtotime($fromDate)) . ' to ' . date('d/m/Y', strtotime($toDate)); ?>
                            | Type: <?php echo htmlspecialchars($typeOptions[$typeFilter]); ?>
                        </div>
                    </div>
                    <div class="ldg-print-clinic">
                        <div class="fw-bold"><?php echo htmlspecialchars($clinicTitle); ?></div>
                        <?php if ($clinicPhone !== ''): ?><div class="text-dark"><?php echo htmlspecialchars($clinicPhone); ?></div><?php endif; ?>
                    </div>
                </div>
            </div>

            <div class="operatory-table-box table-responsive mb-0 ldg-table">
                <table class="operatory-table" id="ldgTable">
                    <thead>
                        <tr>
                            <th>DATE</th>
                            <th>VOUCHER TYPE</th>
                            <th>VOUCHER NO</th>
                            <th>PARTICULAR</th>
                            <th class="text-end">DEBIT AMOUNT</th>
                            <th class="text-end">CREDIT AMOUNT</th>
                            <th>NOTES</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td class="text-nowrap"><?php echo $fmtDate($fromDate); ?></td>
                            <td>Balance c/f</td>
                            <td></td>
                            <td></td>
                            <td class="text-end"><?php echo $opening >= 0 ? $fmt($opening) : ''; ?></td>
                            <td class="text-end"><?php echo $opening < 0 ? $fmt(-$opening) : ''; ?></td>
                            <td></td>
                        </tr>
                        <?php foreach ($rows as $r): ?>
                            <tr>
                                <td class="text-nowrap"><?php echo $fmtDate($r['date']); ?></td>
                                <td><?php echo htmlspecialchars($r['vtype']); ?></td>
                                <td class="text-nowrap"><?php echo htmlspecialchars($r['vno']); ?></td>
                                <td><?php echo htmlspecialchars($r['particular']); ?></td>
                                <td class="text-end"><?php echo $r['debit'] != 0 ? $fmt($r['debit']) : ''; ?></td>
                                <td class="text-end"><?php echo $r['credit'] != 0 ? $fmt($r['credit']) : ''; ?></td>
                                <td><?php echo htmlspecialchars($r['notes']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                        <tr class="ldg-foot">
                            <td colspan="4">Total</td>
                            <td class="text-end"><?php echo $fmt($totalDebit); ?></td>
                            <td class="text-end"><?php echo $totalCredit != 0 ? $fmt($totalCredit) : ''; ?></td>
                            <td></td>
                        </tr>
                        <tr class="ldg-foot">
                            <td colspan="4">Closing Balance</td>
                            <td class="text-end"><?php echo $closing >= 0 ? $fmt($closing) : ''; ?></td>
                            <td class="text-end"><?php echo $closing < 0 ? $fmt(-$closing) : ''; ?></td>
                            <td></td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>
</div>

<script>
    (function() {
        const partyOptions = <?php echo json_encode($partyOptions); ?>;
        const typeLabels = <?php echo json_encode($typeOptions); ?>;
        const form = document.getElementById('ldgForm');
        const fromEl = document.getElementById('ldgFrom');
        const toEl = document.getElementById('ldgTo');
        const presetEl = document.getElementById('ldgPreset');
        const typeEl = document.getElementById('ldgType');
        const selectEl = document.getElementById('ldgPartySelect');
        const partyEl = document.getElementById('ldgParty');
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

        function renderParty(keepValue) {
            const type = typeEl.value;
            document.getElementById('ldgPartyLabel').textContent = typeLabels[type];
            if (!keepValue) partyEl.value = '';
            selectEl.innerHTML = '';
            selectEl.add(new Option('Select ' + typeLabels[type], ''));
            let group = null;
            let parent = selectEl;
            (partyOptions[type] || []).forEach(o => {
                if (o.group && o.group !== group) {
                    group = o.group;
                    parent = document.createElement('optgroup');
                    parent.label = group;
                    selectEl.appendChild(parent);
                }
                parent.appendChild(new Option(o.label, o.value));
            });
            selectEl.value = partyEl.value;
            if (selectEl.value !== partyEl.value) partyEl.value = '';
        }
        typeEl.addEventListener('change', () => renderParty(false));
        selectEl.addEventListener('change', () => { partyEl.value = selectEl.value; });
        renderParty(true);

        form.addEventListener('submit', e => {
            if (partyEl.value) return;
            e.preventDefault();
            const msg = 'Please select a ' + typeLabels[typeEl.value] + '.';
            if (typeof showToast === 'function') showToast(msg, 'error'); else alert(msg);
        });
    })();
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
