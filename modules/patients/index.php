<?php
// C:\xampp\htdocs\roots_hospital\modules\patients\index.php
require_once __DIR__ . '/../../config/db.php';
check_auth();

// Handle Patient Delete AJAX before any HTML output
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete_patient') {
    header('Content-Type: application/json');
    $delId = intval($_POST['patient_id'] ?? 0);
    if ($delId > 0) {
        $chkP = mysqli_query($conn, "SELECT registered_at FROM patients WHERE id = $delId LIMIT 1");
        $recDate = ($chkP && $pRow = mysqli_fetch_assoc($chkP)) ? substr($pRow['registered_at'], 0, 10) : date('Y-m-d');
        if (!has_permission('patient', 'delete', $recDate)) {
            echo json_encode(['status' => 'error', 'message' => 'You do not have permission to delete this patient!']);
            exit();
        }

        $delQ = mysqli_query($conn, "DELETE FROM patients WHERE id = $delId");
        if ($delQ) {
            echo json_encode(['status' => 'success', 'message' => 'Patient record deleted successfully!']);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Error deleting patient: ' . mysqli_error($conn)]);
        }
        exit();
    }
    echo json_encode(['status' => 'error', 'message' => 'Invalid patient id.']);
    exit();
}

$pageTitle = "Patients";
require_once __DIR__ . '/../../includes/header.php';

if (($_SESSION['user_role'] ?? '') !== 'admin' && !has_permission('patient', 'view')) {
    set_flash('danger', "You do not have permission to view patients!");
    echo '<script>window.location.href = ' . json_encode(BASE_URL . '/dashboard') . ';</script>';
    exit();
}

$clinicTitle = 'Roots dental clinic';
$clinicPhone = '';
$letterheadUrl = '';
$clinicRes = @mysqli_query($conn, "SELECT * FROM clinic_settings ORDER BY id ASC LIMIT 1");
if ($clinicRes && ($c = mysqli_fetch_assoc($clinicRes))) {
    $clinicTitle = $c['clinic_name'] ?: $clinicTitle;
    $clinicPhone = trim($c['phone'] ?? '');
    $letterheadFile = basename((string)($c['letterhead'] ?? ''));
    if ($letterheadFile !== '' && is_file(__DIR__ . '/../../uploads/clinic/' . $letterheadFile)) {
        $letterheadUrl = BASE_URL . '/uploads/clinic/' . rawurlencode($letterheadFile);
    }
}
// Space reserved on each letterhead page for its printed header and footer.
$letterheadTopMm = 45;
$letterheadBottomMm = 30;

$search = isset($_GET['search']) ? clean_input($conn, $_GET['search']) : '';
$statusFilter = isset($_GET['status']) ? clean_input($conn, $_GET['status']) : (isset($_GET['tab']) ? ($_GET['tab'] === 'all' ? 'All' : ucfirst($_GET['tab'])) : 'Active');

$where = "WHERE 1=1";
if (!empty($search)) {
    $where .= " AND (p.name LIKE '%$search%' OR p.phone LIKE '%$search%' OR p.patient_code LIKE '%$search%')";
}

if ($statusFilter === 'Active') {
    $where .= " AND (p.is_active = 1 OR p.is_active IS NULL)";
} elseif ($statusFilter === 'Inactive') {
    $where .= " AND p.is_active = 0";
}

$perPage = list_per_page(10);
$page = max(1, intval($_GET['page'] ?? 1));
$countRes = mysqli_query($conn, "SELECT COUNT(*) AS total FROM patients p $where");
$count = ($countRes && ($cRow = mysqli_fetch_assoc($countRes))) ? intval($cRow['total']) : 0;
$totalPages = max(1, (int)ceil($count / $perPage));
if ($page > $totalPages) {
    $page = $totalPages;
}
$offset = ($page - 1) * $perPage;
$exportAll = ($_GET['export'] ?? '') === 'all';
$limitSql = $exportAll ? '' : "LIMIT $offset, $perPage";
require_once __DIR__ . '/../../includes/pagination.php';

// Fetch invoice balances; unbilled completed treatments are added below.
$sql = "SELECT p.*,
        COALESCE(invoice_totals.total_amount, 0) as invoiced_total,
        COALESCE(invoice_totals.paid_amount, 0) as total_paid,
        COALESCE(invoice_totals.due_amount, 0) as invoiced_due
        FROM patients p 
        LEFT JOIN (
            SELECT patient_id, SUM(total_amount) as total_amount,
                   SUM(paid_amount) as paid_amount, SUM(due_amount) as due_amount
            FROM invoices
            GROUP BY patient_id
        ) invoice_totals ON invoice_totals.patient_id = p.id
        $where 
        ORDER BY p.id DESC $limitSql";
$result = mysqli_query($conn, $sql);
$patientsList = [];
if ($result) {
    while ($row = mysqli_fetch_assoc($result)) {
        $row['total_amount'] = floatval($row['invoiced_total']);
        $row['paid_amount'] = floatval($row['total_paid']);
        $row['pending_amount'] = floatval($row['invoiced_due']);
        $patientsList[] = $row;
    }
}

// Count completed treatment entries that have not yet been included in an invoice.
if (!empty($patientsList)) {
    $patientIds = array_map(function ($patient) {
        return intval($patient['id']);
    }, $patientsList);
    $patientIdList = implode(',', $patientIds);
    $visitsRes = mysqli_query($conn, "SELECT patient_id, treatment_done, package_details FROM patient_visits WHERE patient_id IN ($patientIdList)");
    if ($visitsRes) {
        $patientIndex = [];
        foreach ($patientsList as $index => $patient) {
            $patientIndex[intval($patient['id'])] = $index;
        }

        while ($visit = mysqli_fetch_assoc($visitsRes)) {
            $patientKey = intval($visit['patient_id']);
            if (!isset($patientIndex[$patientKey])) {
                continue;
            }

            $unbilledAmount = 0.0;
            $doneItems = json_decode($visit['treatment_done'] ?? '[]', true);
            if (is_array($doneItems)) {
                foreach ($doneItems as $item) {
                    if (!is_array($item) || empty($item['treatment_name']) || !empty($item['is_billed'])) {
                        continue;
                    }
                    $unbilledAmount += floatval($item['total'] ?? $item['charges'] ?? 0);
                }
            }

            $packageBlocks = json_decode($visit['package_details'] ?? '[]', true);
            if (is_array($packageBlocks)) {
                foreach ($packageBlocks as $package) {
                    $packageItems = $package['items'] ?? [];
                    if (!is_array($packageItems)) {
                        continue;
                    }
                    foreach ($packageItems as $item) {
                        if (!is_array($item) || empty($item['treatment_name']) || !empty($item['is_billed'])) {
                            continue;
                        }
                        $unbilledAmount += floatval($item['total'] ?? $item['price'] ?? 0);
                    }
                }
            }

            $patientRowIndex = $patientIndex[$patientKey];
            $patientsList[$patientRowIndex]['total_amount'] += $unbilledAmount;
            $patientsList[$patientRowIndex]['pending_amount'] += $unbilledAmount;
        }
    }

    $advRes = mysqli_query($conn, "SELECT patient_id, SUM(amount) AS adv FROM payments WHERE patient_id IN ($patientIdList) AND invoice_id IS NULL GROUP BY patient_id");
    while ($advRes && ($adv = mysqli_fetch_assoc($advRes))) {
        $patientRowIndex = array_search(intval($adv['patient_id']), $patientIds, true);
        if ($patientRowIndex === false) $patientRowIndex = null;
        if ($patientRowIndex === null) continue;
        $advAmt = floatval($adv['adv']);
        $patientsList[$patientRowIndex]['paid_amount'] += $advAmt;
        $patientsList[$patientRowIndex]['pending_amount'] = max(0.0, $patientsList[$patientRowIndex]['pending_amount'] - $advAmt);
    }
}
?>

<style>
    .patient-print-header { display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; }
    .patient-print-header h3 { margin: 0; font-size: 1.1rem; color: var(--theme-primary); }
    .patient-print-clinic { text-align: right; color: var(--theme-primary); font-size: 0.9rem; }
    @media print {
        @page { size: A4 portrait; margin: 10mm; }
        .patient-table-box .no-print,
        .patient-table-box .table-pagination-wrap { display: none !important; }
        .patient-table-box .operatory-table th,
        .patient-table-box .operatory-table td { padding: 6px 8px !important; font-size: 11px !important; }
    }
    .patient-pdf-render { width: 190mm; padding: 4mm; box-sizing: border-box; color: #0f172a; font-family: Arial, sans-serif; }
    .patient-pdf-render .patient-print-header { border-bottom: 1px solid #cbd5e1; padding-bottom: 8px; margin-bottom: 12px; }
    .patient-pdf-render table { width: 100% !important; min-width: 0 !important; table-layout: auto; border-collapse: collapse; }
    .patient-pdf-render th,
    .patient-pdf-render td { border: 1px solid #cbd5e1; padding: 5px 6px !important; font-size: 10px !important; color: #000; white-space: normal !important; word-break: break-word; letter-spacing: 0 !important; }
    .patient-pdf-render th { background: #f1f5f9; }
    .patient-pdf-render .patient-uid-badge { border: 0 !important; padding: 0; font-size: 11px; color: #000; background: none; }
</style>

<div class="operatory-page-container">
    <h4 class="operatory-title">Patients List</h4>

    <!-- Filter & Action Bar matching Owner & Doctor List standard design -->
    <div class="operatory-filter-bar">
        <!-- Left Filter: Status dropdown, View button, Reset button -->
        <form method="GET" action="<?php echo BASE_URL; ?>/patients" class="operatory-filter-left">
            <?php if (!empty($search)): ?>
                <input type="hidden" name="search" value="<?php echo htmlspecialchars($search); ?>">
            <?php endif; ?>
            <div class="operatory-status-wrap">
                <span class="outline-floating-label">Status</span>
                <select name="status" class="operatory-status-select no-search-select">
                    <option value="Active" <?php echo ($statusFilter === 'Active') ? 'selected' : ''; ?>>Active</option>
                    <option value="All" <?php echo ($statusFilter === 'All') ? 'selected' : ''; ?>>All</option>
                    <option value="Inactive" <?php echo ($statusFilter === 'Inactive') ? 'selected' : ''; ?>>Inactive</option>
                </select>
            </div>
            <button type="submit" class="btn-operatory-view">View</button>
            <a href="<?php echo BASE_URL; ?>/patients" class="btn-operatory-reset">Reset</a>
        </form>

        <!-- Right Action Buttons: + New, Excel icon, PDF icon, Print icon -->
        <div class="operatory-filter-right">
            <?php if (has_permission('patient', 'entry')): ?>
            <a href="<?php echo BASE_URL; ?>/patients/create" class="btn-operatory-new text-decoration-none">
                + New
            </a>
            <?php endif; ?>
            <a href="javascript:void(0);" onclick="exportPatientsTableToExcel()" class="export-icon-btn export-excel" title="Export Excel">
                <i class="fa-solid fa-file-excel"></i>
            </a>
            <a href="javascript:void(0);" onclick="downloadPatientsPdf()" class="export-icon-btn export-pdf" title="Download PDF">
                <i class="fa-solid fa-file-pdf"></i>
            </a>
            <a href="javascript:void(0);" onclick="printPatientsList()" class="export-icon-btn export-print" title="Print">
                <i class="fa-solid fa-print"></i>
            </a>
        </div>
    </div>

    <!-- Patients Standard Table Box matching Holiday List style -->
    <div class="operatory-table-box printable-area patient-table-box table-responsive">
        <div class="print-only-title d-none">
            <div class="patient-print-header">
                <div>
                    <h3>Patients List</h3>
                    <?php if ($search !== ''): ?><div class="small text-muted">Search: <?php echo htmlspecialchars($search); ?></div><?php endif; ?>
                </div>
                <div class="patient-print-clinic">
                    <div class="fw-bold"><?php echo htmlspecialchars($clinicTitle); ?></div>
                    <?php if ($clinicPhone !== ''): ?><div class="text-dark"><?php echo htmlspecialchars($clinicPhone); ?></div><?php endif; ?>
                </div>
            </div>
        </div>
        <table class="operatory-table treatment-table">
            <thead>
                <tr>
                    <th>PATIENT CODE</th>
                    <th>
                        NAME 
                        <i class="fa-solid fa-arrow-down-up-across-line ms-1 text-secondary opacity-50"></i>
                    </th>
                    <th>GENDER / AGE</th>
                    <th>CONTACT (WHATSAPP)</th>
                    <th>GROUP</th>
                    <th>TOTAL AMOUNT</th>
                    <th>PAID AMOUNT</th>
                    <th>PENDING AMOUNT</th>
                    <th class="no-print">STATUS</th>
                    <th class="no-print text-end" style="width: 45px;"></th>
                </tr>
            </thead>
            <tbody>
                <?php if (!empty($patientsList)): ?>
                    <?php foreach ($patientsList as $p): ?>
                        <?php 
                            $isActive = (!isset($p['is_active']) || $p['is_active'] == 1);
                            $pDate = !empty($p['registered_at']) ? substr($p['registered_at'], 0, 10) : date('Y-m-d');
                            $canViewP = has_permission('patient', 'view');
                            
                            $genderAge = htmlspecialchars($p['gender'] ?: '-');
                            if (!empty($p['age'])) {
                                $genderAge .= ' / ' . htmlspecialchars($p['age']) . ' yrs';
                            }
                        ?>
                        <tr>
                            <td>
                                <span class="patient-uid-badge badge border fw-bold font-size-80">
                                    <?php echo htmlspecialchars(!empty($p['patient_code']) ? $p['patient_code'] : '-'); ?>
                                </span>
                            </td>
                            <td>
                                <?php if ($canViewP): ?>
                                    <a href="<?php echo BASE_URL; ?>/patients/view?id=<?php echo $p['id']; ?>" class="fw-bold text-navy text-decoration-none hover-underline">
                                        <?php echo htmlspecialchars($p['name']); ?>
                                    </a>
                                <?php else: ?>
                                    <span class="fw-bold text-navy"><?php echo htmlspecialchars($p['name']); ?></span>
                                <?php endif; ?>
                            </td>
                            <td><?php echo $genderAge; ?></td>
                            <td>
                                <?php if (!empty($p['phone'])): ?>
                                    <span>+91 <?php echo htmlspecialchars($p['phone']); ?></span>
                                <?php else: ?>
                                    <span class="text-muted">-</span>
                                <?php endif; ?>
                            </td>
                            <td><?php echo htmlspecialchars($p['patient_group'] ?: '-'); ?></td>
                            <td><span class="fw-bold">₹<?php echo number_format($p['total_amount'], 2); ?></span></td>
                            <td><span class="text-success fw-bold">₹<?php echo number_format($p['paid_amount'], 2); ?></span></td>
                            <td>
                                <?php if ($p['pending_amount'] > 0): ?>
                                    <span class="text-danger fw-bold">₹<?php echo number_format($p['pending_amount'], 2); ?></span>
                                <?php else: ?>
                                    <span class="text-muted">₹0.00</span>
                                <?php endif; ?>
                            </td>
                            <td class="no-print">
                                <label class="ios-switch">
                                    <input type="checkbox" <?php echo $isActive ? 'checked' : ''; ?> onchange="toggleRecordStatus('patients', <?php echo $p['id']; ?>, this)">
                                    <span class="ios-slider"></span>
                                </label>
                            </td>
                            <td class="no-print text-end">
                                <div class="dropdown custom-kebab-menu">
                                    <button type="button" class="kebab-btn" data-bs-toggle="dropdown" aria-expanded="false" title="Actions">
                                        <i class="fa-solid fa-ellipsis-vertical"></i>
                                    </button>
                                    <ul class="dropdown-menu dropdown-menu-end shadow-sm border py-1">
                                        <?php 
                                        $canEditP = has_permission('patient', 'edit', $pDate);
                                        $canDeleteP = has_permission('patient', 'delete', $pDate);
                                        ?>
                                        <?php if ($canViewP): ?>
                                        <li>
                                            <a class="dropdown-item py-1" href="<?php echo BASE_URL; ?>/patients/view?id=<?php echo $p['id']; ?>">
                                                <i class="fa-regular fa-eye me-2 text-primary"></i> View
                                            </a>
                                        </li>
                                        <?php endif; ?>
                                        <?php if ($canEditP): ?>
                                        <li>
                                            <a class="dropdown-item py-1" href="<?php echo BASE_URL; ?>/patients/edit?id=<?php echo $p['id']; ?>">
                                                <i class="fa-regular fa-pen-to-square me-2 text-primary"></i> Edit
                                            </a>
                                        </li>
                                        <?php endif; ?>
                                        <?php if ($canDeleteP): ?>
                                        <li>
                                            <a class="dropdown-item py-1 text-danger" href="javascript:void(0);" onclick="deletePatientRecord(<?php echo $p['id']; ?>, '<?php echo htmlspecialchars(addslashes($p['name']), ENT_QUOTES); ?>')">
                                                <i class="fa-regular fa-trash-can me-2"></i> Delete
                                            </a>
                                        </li>
                                        <?php endif; ?>
                                        <?php if (!$canViewP && !$canEditP && !$canDeleteP): ?>
                                        <li><span class="dropdown-item py-1 text-muted small">No Actions</span></li>
                                        <?php endif; ?>
                                    </ul>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="10" class="text-center py-5 text-muted">
                            <i class="fa-regular fa-user fs-1 mb-2 text-secondary d-block"></i>
                            <div>No patients found.</div>
                            <a href="<?php echo BASE_URL; ?>/patients/create" class="btn btn-sm btn-primary mt-2">Add New Patient</a>
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
        <?php render_pagination($count, $page, $perPage, BASE_URL . '/patients', ['search' => $search, 'status' => $statusFilter]); ?>
    </div>
</div>

<script>
    function deletePatientRecord(id, name) {
        if (!confirm(`Are you sure you want to delete patient "${name}"? This will delete all clinical history for this patient.`)) {
            return;
        }

        const formData = new FormData();
        formData.append('action', 'delete_patient');
        formData.append('patient_id', id);

        fetch(<?php echo json_encode(BASE_URL . '/patients'); ?>, {
            method: 'POST',
            body: formData
        })
        .then(res => res.json())
        .then(data => {
            if (data.status === 'success') {
                showToast(data.message, 'success');
                setTimeout(() => window.location.reload(), 600);
            } else {
                showToast(data.message || 'Failed to delete patient!', 'error');
            }
        })
        .catch(err => {
            showToast('Server error while deleting patient.', 'error');
        });
    }

    const PATIENT_LETTERHEAD_URL = <?php echo json_encode($letterheadUrl); ?>;
    const PATIENT_LETTERHEAD_TOP_MM = <?php echo (int)$letterheadTopMm; ?>;
    const PATIENT_LETTERHEAD_BOTTOM_MM = <?php echo (int)$letterheadBottomMm; ?>;
    const PT_PER_MM = 72 / 25.4;

    function loadPdfLib() {
        if (window.PDFLib) return Promise.resolve(window.PDFLib);
        return new Promise((resolve, reject) => {
            const s = document.createElement('script');
            s.src = 'https://cdn.jsdelivr.net/npm/pdf-lib@1.17.1/dist/pdf-lib.min.js';
            s.onload = () => window.PDFLib ? resolve(window.PDFLib) : reject(new Error('pdf-lib failed to load'));
            s.onerror = () => reject(new Error('pdf-lib failed to load'));
            document.head.appendChild(s);
        });
    }

    const PATIENT_EXPORT_URL = <?php echo json_encode(BASE_URL . '/patients?' . http_build_query(['search' => $search, 'status' => $statusFilter, 'export' => 'all'])); ?>;
    const PX_PER_MM = 96 / 25.4;

    async function fetchAllPatientsTable() {
        const html = await fetch(PATIENT_EXPORT_URL, { credentials: 'same-origin' }).then(r => {
            if (!r.ok) throw new Error('Unable to load patients');
            return r.text();
        });
        const doc = new DOMParser().parseFromString(html, 'text/html');
        const source = doc.querySelector('.patient-table-box table');
        if (!source) throw new Error('Patients table not found');
        const table = document.importNode(source, true);
        table.querySelectorAll('.no-print, .ios-switch, .fa-arrow-down-up-across-line, .btn').forEach(el => el.remove());
        table.querySelectorAll('a').forEach(a => a.replaceWith(document.createTextNode(a.textContent.trim())));
        return table;
    }

    function buildPatientsHeader(withLetterhead) {
        const header = document.querySelector('.patient-table-box .print-only-title .patient-print-header');
        if (!header) return null;
        const clone = header.cloneNode(true);
        if (withLetterhead) clone.querySelectorAll('.patient-print-clinic').forEach(el => el.remove());
        return clone;
    }

    function createPatientsPage(withLetterhead, widthMm, thead, rows, breakBefore) {
        const page = document.createElement('div');
        page.className = 'patient-pdf-render' + (breakBefore ? ' patient-pdf-page-break' : '');
        page.style.width = widthMm + 'mm';
        const header = buildPatientsHeader(withLetterhead);
        if (header) page.appendChild(header);
        const table = document.createElement('table');
        if (thead) table.appendChild(thead.cloneNode(true));
        const tbody = document.createElement('tbody');
        rows.forEach(row => tbody.appendChild(row));
        table.appendChild(tbody);
        page.appendChild(table);
        return page;
    }

    // Splits rows by measured height so every PDF page repeats the title and column headings.
    async function buildPatientsPages(withLetterhead, widthMm, heightMm) {
        const table = await fetchAllPatientsTable();
        const thead = table.tHead;
        const rows = table.tBodies[0] ? Array.from(table.tBodies[0].rows) : [];

        const measure = createPatientsPage(withLetterhead, widthMm, thead, rows, false);
        const holder = document.createElement('div');
        holder.style.cssText = 'position:fixed;left:-10000px;top:0;';
        holder.appendChild(measure);
        document.body.appendChild(holder);
        const measureStyle = getComputedStyle(measure);
        const header = measure.querySelector('.patient-print-header');
        const headerH = header ? header.getBoundingClientRect().height + parseFloat(getComputedStyle(header).marginBottom || 0) : 0;
        const theadH = measure.querySelector('thead') ? measure.querySelector('thead').getBoundingClientRect().height : 0;
        const rowHeights = rows.map(row => row.getBoundingClientRect().height);
        const available = heightMm * PX_PER_MM
            - parseFloat(measureStyle.paddingTop) - parseFloat(measureStyle.paddingBottom)
            - headerH - theadH - 10;
        holder.remove();

        const chunks = [];
        let current = [];
        let used = 0;
        rows.forEach((row, i) => {
            if (current.length && used + rowHeights[i] > available) {
                chunks.push(current);
                current = [];
                used = 0;
            }
            current.push(row);
            used += rowHeights[i];
        });
        chunks.push(current);

        const container = document.createElement('div');
        chunks.forEach((chunk, i) => container.appendChild(createPatientsPage(withLetterhead, widthMm, thead, chunk, i > 0)));
        return container;
    }

    async function renderNodeToPdfBytes(node, formatMm, imageType) {
        const holder = document.createElement('div');
        holder.style.cssText = 'position:fixed;left:-10000px;top:0;';
        holder.appendChild(node);
        document.body.appendChild(holder);
        try {
            return await html2pdf().set({
                margin: 0,
                image: { type: imageType, quality: 0.98 },
                html2canvas: { scale: 2, useCORS: true, scrollX: 0, scrollY: 0, backgroundColor: imageType === 'png' ? null : '#ffffff' },
                jsPDF: { unit: 'mm', format: formatMm, orientation: 'portrait' },
                pagebreak: { mode: ['css'], before: '.patient-pdf-page-break' }
            }).from(node).outputPdf('arraybuffer');
        } finally {
            holder.remove();
        }
    }

    async function buildPatientsPdfBytes() {
        if (typeof html2pdf === 'undefined') throw new Error('html2pdf is not loaded');
        const PDFLib = await loadPdfLib();

        let lhDoc = null;
        let pageWPt = 595.28;
        let pageHPt = 841.89;
        let topMm = 10;
        let bottomMm = 8;
        if (PATIENT_LETTERHEAD_URL) {
            const lhBytes = await fetch(PATIENT_LETTERHEAD_URL, { credentials: 'same-origin' }).then(r => {
                if (!r.ok) throw new Error('Letterhead not found');
                return r.arrayBuffer();
            });
            lhDoc = await PDFLib.PDFDocument.load(lhBytes, { ignoreEncryption: true });
            ({ width: pageWPt, height: pageHPt } = lhDoc.getPage(0).getSize());
            topMm = PATIENT_LETTERHEAD_TOP_MM;
            bottomMm = PATIENT_LETTERHEAD_BOTTOM_MM;
        }

        const pageWMm = pageWPt / PT_PER_MM;
        const pageHMm = pageHPt / PT_PER_MM;
        const sideMm = 10;
        const bodyWMm = pageWMm - sideMm * 2;
        const bodyHMm = pageHMm - topMm - bottomMm;

        const pagesNode = await buildPatientsPages(!!lhDoc, bodyWMm, bodyHMm);
        const contentBytes = await renderNodeToPdfBytes(pagesNode, [bodyWMm, bodyHMm], lhDoc ? 'png' : 'jpeg');
        const contentDoc = await PDFLib.PDFDocument.load(contentBytes);

        const out = await PDFLib.PDFDocument.create();
        const letterheadPage = lhDoc ? await out.embedPage(lhDoc.getPage(0)) : null;
        const bodyPages = await out.embedPdf(contentBytes, contentDoc.getPageIndices());
        bodyPages.forEach(bodyPage => {
            const page = out.addPage([pageWPt, pageHPt]);
            if (letterheadPage) page.drawPage(letterheadPage, { x: 0, y: 0, width: pageWPt, height: pageHPt });
            page.drawPage(bodyPage, {
                x: sideMm * PT_PER_MM,
                y: bottomMm * PT_PER_MM,
                width: bodyWMm * PT_PER_MM,
                height: bodyHMm * PT_PER_MM
            });
        });
        return out.save();
    }

    async function downloadPatientsPdf() {
        showToast('Generating and downloading PDF...', 'success');
        try {
            const bytes = await buildPatientsPdfBytes();
            const url = URL.createObjectURL(new Blob([bytes], { type: 'application/pdf' }));
            const a = document.createElement('a');
            a.href = url;
            a.download = 'Patients_List.pdf';
            document.body.appendChild(a);
            a.click();
            a.remove();
            logActivity('pdf', { description: 'Downloaded PDF: Patients List' });
            setTimeout(() => URL.revokeObjectURL(url), 10000);
        } catch (err) {
            console.error(err);
            showToast('Unable to generate PDF.', 'error');
        }
    }

    async function printPatientsList() {
        showToast('Preparing print...', 'success');
        try {
            const bytes = await buildPatientsPdfBytes();
            const url = URL.createObjectURL(new Blob([bytes], { type: 'application/pdf' }));
            const frame = document.createElement('iframe');
            frame.style.cssText = 'position:fixed;right:0;bottom:0;width:0;height:0;border:0;';
            frame.onload = () => {
                setTimeout(() => {
                    try {
                        frame.contentWindow.focus();
                        frame.contentWindow.print();
                    } catch (e) {
                        window.open(url, '_blank');
                    }
                }, 300);
                setTimeout(() => { frame.remove(); URL.revokeObjectURL(url); }, 60000);
            };
            frame.src = url;
            document.body.appendChild(frame);
            logActivity('print', { description: 'Printed: Patients List' });
        } catch (err) {
            console.error(err);
            showToast('Unable to prepare print.', 'error');
        }
    }

    function exportPatientsTableToExcel() {
        const table = document.querySelector('.patient-table-box table');
        if (!table) return;
        
        let html = table.outerHTML;
        const blob = new Blob([html], { type: 'application/vnd.ms-excel' });
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = 'Patients_List.xls';
        document.body.appendChild(a);
        a.click();
        document.body.removeChild(a);
        logActivity('excel', { description: 'Exported Excel: Patients List' });
    }
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
