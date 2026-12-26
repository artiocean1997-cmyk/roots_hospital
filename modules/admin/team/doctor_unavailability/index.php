<?php
// C:\xampp\htdocs\roots_hospital\modules\admin\team\doctor_unavailability\index.php
require_once __DIR__ . '/../../../../config/db.php';
check_admin_module_access('team', 'view');
ensure_doctor_unavailability_table($conn);
require_once __DIR__ . '/query.php';

$pageTitle = 'Doctor Unavailability';
$canEdit = has_admin_module_access('team', 'entry');

$filters = du_list_filters();
$rows = du_fetch_rows($conn, $filters);

$doctors = [];
$res = mysqli_query($conn, "SELECT id, title, first_name, middle_name, surname FROM doctors WHERE is_active = 1 AND (role IS NULL OR role != 'Staff') ORDER BY first_name ASC, surname ASC");
while ($res && ($r = mysqli_fetch_assoc($res))) {
    $doctors[] = ['id' => intval($r['id']), 'name' => preg_replace('/\s+/', ' ', trim(($r['title'] ?? '') . ' ' . ($r['first_name'] ?? '') . ' ' . ($r['middle_name'] ?? '') . ' ' . ($r['surname'] ?? '')))];
}

$baseUrl = BASE_URL . '/doctor-unavailability';
$sortLink = function ($col) use ($filters, $baseUrl) {
    $dir = ($filters['sort'] === $col && $filters['dir'] === 'asc') ? 'desc' : 'asc';
    return $baseUrl . '?' . http_build_query(array_merge($_GET, ['sort' => $col, 'dir' => $dir]));
};
$sortIcon = function ($col) use ($filters) {
    if ($filters['sort'] !== $col) {
        return 'fa-sort text-muted';
    }
    return $filters['dir'] === 'asc' ? 'fa-sort-up' : 'fa-sort-down';
};
$exportQuery = http_build_query(array_merge($_GET, ['type' => 'excel']));

require_once __DIR__ . '/../../../../includes/header.php';
?>
<style>
    .du-filter { display: flex; align-items: flex-end; gap: 8px; flex-wrap: wrap; }
    .du-filter label { display: block; font-size: 0.62rem; color: #64748b; margin-bottom: 2px; }
    .du-filter .form-select { font-size: 0.78rem; padding: 4px 28px 4px 8px; min-width: 110px; border-color: #cbd5e1; }
    .du-filter .btn { font-size: 0.72rem; font-weight: 600; padding: 5px 18px; }
    .du-btn-view { background: var(--theme-primary); color: #fff; border: 1px solid var(--theme-primary); }
    .du-btn-view:hover { color: #fff; opacity: .9; }
    .du-btn-reset { background: #cbd5e1; color: #fff; border: 1px solid #cbd5e1; }
    .du-sort { color: inherit; text-decoration: none; display: inline-flex; align-items: center; gap: 6px; }
    .du-count { font-size: 0.72rem; color: #64748b; padding: 8px 12px; border-top: 1px solid #e2e8f0; }

    .du-doctor-select { position: relative; }
    .du-doctor-toggle { cursor: pointer; min-height: 38px; display: flex; flex-wrap: wrap; gap: 4px; align-items: center; }
    .du-doctor-toggle .du-placeholder { color: #94a3b8; }
    .du-chip { background: #eef2ff; color: var(--theme-primary); border-radius: 12px; padding: 1px 8px; font-size: 0.72rem; }
    .du-doctor-menu { position: absolute; left: 0; right: 0; top: calc(100% + 2px); background: #fff; border: 1px solid #cbd5e1; border-radius: 4px; box-shadow: 0 6px 18px rgba(15, 23, 42, .12); z-index: 20; max-height: 240px; overflow-y: auto; }
    .du-doctor-menu input[type="search"] { border: 0; border-bottom: 1px solid #e2e8f0; width: 100%; padding: 6px 10px; font-size: 0.78rem; outline: none; }
    .du-doctor-option { display: flex; align-items: center; gap: 8px; padding: 6px 10px; font-size: 0.8rem; cursor: pointer; margin: 0; }
    .du-doctor-option:hover { background: #f1f5f9; }
    .du-datetime-wrap { display: flex; gap: 12px; }
    .du-datetime-wrap > div { flex: 1; }
</style>

<div class="operatory-page-container">
    <div class="operatory-filter-bar">
        <div>
            <h4 class="operatory-title mb-2">Doctor Unavailability</h4>
            <form method="get" action="<?php echo $baseUrl; ?>" class="du-filter">
                <div>
                    <label for="du_f_doctor">Doctor</label>
                    <select name="doctor_id" id="du_f_doctor" class="form-select">
                        <option value="">All</option>
                        <?php foreach ($doctors as $d): ?>
                            <option value="<?php echo $d['id']; ?>" <?php echo $filters['doctor_id'] === $d['id'] ? 'selected' : ''; ?>><?php echo htmlspecialchars($d['name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label for="du_f_status">Status</label>
                    <select name="status" id="du_f_status" class="form-select">
                        <?php foreach (['Active', 'Inactive', 'All'] as $st): ?>
                            <option value="<?php echo $st; ?>" <?php echo $filters['status'] === $st ? 'selected' : ''; ?>><?php echo $st; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <button type="submit" class="btn du-btn-view">View</button>
                <a href="<?php echo $baseUrl; ?>" class="btn du-btn-reset">Reset</a>
            </form>
        </div>

        <div class="operatory-filter-right">
            <?php if ($canEdit): ?>
            <button type="button" class="btn-operatory-new" onclick="openUnavailabilityModal()">+ New</button>
            <?php endif; ?>
            <a href="<?php echo $baseUrl; ?>/export.php?<?php echo htmlspecialchars($exportQuery); ?>" class="export-icon-btn export-excel" title="Export Excel">
                <i class="fa-solid fa-file-excel"></i>
            </a>
            <a href="javascript:void(0);" onclick="downloadTableAsPDF('.du-table-box', 'Doctor_Unavailability.pdf', 'Doctor Unavailability')" class="export-icon-btn export-pdf" title="Download PDF">
                <i class="fa-solid fa-file-pdf"></i>
            </a>
            <a href="javascript:void(0);" onclick="printTableAsPDF('.du-table-box', 'Doctor_Unavailability.pdf', 'Doctor Unavailability')" class="export-icon-btn export-print" title="Print">
                <i class="fa-solid fa-print"></i>
            </a>
        </div>
    </div>

    <div class="operatory-table-box printable-area du-table-box">
        <div class="print-only-title d-none">
            <h3><?php echo htmlspecialchars($clinicBrandName); ?> - Doctor Unavailability</h3>
        </div>
        <table class="operatory-table">
            <thead>
                <tr>
                    <th class="no-print" style="width: 30px;"></th>
                    <th><a class="du-sort" href="<?php echo htmlspecialchars($sortLink('doctor')); ?>">DOCTOR <i class="fa-solid <?php echo $sortIcon('doctor'); ?>"></i></a></th>
                    <th><a class="du-sort" href="<?php echo htmlspecialchars($sortLink('from')); ?>">ABSENT FROM <i class="fa-solid <?php echo $sortIcon('from'); ?>"></i></a></th>
                    <th><a class="du-sort" href="<?php echo htmlspecialchars($sortLink('to')); ?>">UP TO <i class="fa-solid <?php echo $sortIcon('to'); ?>"></i></a></th>
                    <th>REASON</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!empty($rows)): ?>
                    <?php foreach ($rows as $item): ?>
                        <?php
                            $jsItem = [
                                'id' => intval($item['id']),
                                'doctor_id' => intval($item['doctor_id']),
                                'from_datetime' => date('Y-m-d\TH:i', strtotime($item['from_datetime'])),
                                'to_datetime' => date('Y-m-d\TH:i', strtotime($item['to_datetime'])),
                                'reason' => $item['reason'],
                            ];
                        ?>
                        <tr>
                            <td class="no-print">
                                <?php if ($canEdit): ?>
                                <div class="dropdown">
                                    <span class="operatory-row-actions" data-bs-toggle="dropdown" aria-expanded="false">
                                        <i class="fa-solid fa-ellipsis-vertical"></i>
                                    </span>
                                    <ul class="dropdown-menu table-action-dropdown-menu shadow-sm border">
                                        <li>
                                            <a class="dropdown-item" href="javascript:void(0);" onclick='editUnavailability(<?php echo json_encode($jsItem, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>)'>
                                                <i class="fa-regular fa-pen-to-square me-2 text-primary"></i> Edit
                                            </a>
                                        </li>
                                        <li>
                                            <a class="dropdown-item text-danger" href="javascript:void(0);" onclick="deleteUnavailability(<?php echo intval($item['id']); ?>)">
                                                <i class="fa-regular fa-trash-can me-2"></i> Delete
                                            </a>
                                        </li>
                                    </ul>
                                </div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="text-dark"><?php echo htmlspecialchars($item['doctor_name'] ?: 'Deleted Doctor'); ?></span>
                            </td>
                            <td><span class="text-secondary"><?php echo du_format_datetime($item['from_datetime']); ?></span></td>
                            <td><span class="text-secondary"><?php echo du_format_datetime($item['to_datetime']); ?></span></td>
                            <td><span class="text-secondary"><?php echo nl2br(htmlspecialchars($item['reason'])); ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="5" class="text-center py-4 text-muted">No unavailability found.<?php echo $canEdit ? ' Click "+ New" to add one.' : ''; ?></td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
        <div class="du-count">Count: <?php echo count($rows); ?></div>
    </div>
</div>

<?php if ($canEdit): ?>
<div id="unavailabilityModal" class="custom-modal-backdrop d-none">
    <div class="custom-modal-dialog category-modal-dialog" style="max-width: 760px;">
        <div class="modal-header-bestosys category-modal-header">
            <div class="d-flex align-items-center gap-2">
                <h5 class="modal-title-text" id="duModalTitle">Add Unavailability</h5>
            </div>
            <button type="button" class="modal-close-icon" onclick="closeUnavailabilityModal()"><i class="fa-solid fa-xmark"></i></button>
        </div>

        <form id="unavailabilityForm" class="series-modal-body" autocomplete="off" novalidate>
            <input type="hidden" name="form_action" id="du_form_action" value="create_unavailability">
            <input type="hidden" name="unavailability_id" id="du_id" value="">

            <div class="series-form-row">
                <div class="series-row-label"><span>Doctor</span></div>
                <div class="series-row-content">
                    <div class="du-doctor-select" id="duDoctorSelect">
                        <div class="outline-field-wrap mb-0">
                            <div class="outline-input du-doctor-toggle" id="duDoctorToggle" tabindex="0">
                                <span class="du-placeholder">Select Doctor(s)</span>
                            </div>
                        </div>
                        <div class="du-doctor-menu d-none" id="duDoctorMenu">
                            <input type="search" id="duDoctorSearch" placeholder="Search doctor...">
                            <?php foreach ($doctors as $d): ?>
                                <label class="du-doctor-option" data-name="<?php echo htmlspecialchars(strtolower($d['name'])); ?>">
                                    <input type="checkbox" name="doctor_ids[]" value="<?php echo $d['id']; ?>" data-label="<?php echo htmlspecialchars($d['name']); ?>">
                                    <?php echo htmlspecialchars($d['name']); ?>
                                </label>
                            <?php endforeach; ?>
                            <?php if (empty($doctors)): ?>
                                <div class="text-muted small p-2">No active doctors found.</div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>

            <div class="series-form-row mt-4">
                <div class="series-row-label"><span>Unavailability</span></div>
                <div class="series-row-content du-datetime-wrap">
                    <div class="outline-field-wrap mb-0">
                        <span class="outline-floating-label">From<span class="required-star">*</span></span>
                        <input type="datetime-local" name="from_datetime" id="du_from" class="outline-input" required>
                    </div>
                    <div class="outline-field-wrap mb-0">
                        <span class="outline-floating-label">To<span class="required-star">*</span></span>
                        <input type="datetime-local" name="to_datetime" id="du_to" class="outline-input" required>
                    </div>
                </div>
            </div>

            <div class="series-form-row mt-4">
                <div class="series-row-label"><span>Reason</span></div>
                <div class="series-row-content">
                    <div class="outline-field-wrap mb-0">
                        <span class="outline-floating-label">Reason<span class="required-star">*</span></span>
                        <textarea name="reason" id="du_reason" class="outline-textarea category-notes-textarea" placeholder="Reason" maxlength="100" required></textarea>
                    </div>
                </div>
            </div>

            <div class="d-flex align-items-center justify-content-center gap-3 pt-3 mt-4">
                <button type="button" class="btn-form-cancel" onclick="closeUnavailabilityModal()">CANCEL</button>
                <button type="submit" class="btn-form-save">SAVE</button>
            </div>
        </form>
    </div>
</div>

<script>
(function () {
    const storeUrl = window.appUrl('doctor-unavailability/store.php');
    const modal = document.getElementById('unavailabilityModal');
    const form = document.getElementById('unavailabilityForm');
    const toggle = document.getElementById('duDoctorToggle');
    const menu = document.getElementById('duDoctorMenu');
    const search = document.getElementById('duDoctorSearch');
    const boxes = Array.from(menu.querySelectorAll('input[name="doctor_ids[]"]'));
    let singleDoctor = false;

    function renderChips() {
        const picked = boxes.filter(b => b.checked);
        toggle.innerHTML = '';
        if (!picked.length) {
            toggle.innerHTML = '<span class="du-placeholder">Select Doctor(s)</span>';
            return;
        }
        picked.forEach(b => {
            const chip = document.createElement('span');
            chip.className = 'du-chip';
            chip.textContent = b.dataset.label;
            toggle.appendChild(chip);
        });
    }

    function setDoctors(ids) {
        boxes.forEach(b => { b.checked = ids.includes(parseInt(b.value, 10)); });
        renderChips();
    }

    function resetForm(title, action) {
        form.reset();
        document.getElementById('duModalTitle').innerText = title;
        document.getElementById('du_form_action').value = action;
        document.getElementById('du_id').value = '';
        search.value = '';
        menu.querySelectorAll('.du-doctor-option').forEach(o => o.classList.remove('d-none'));
        menu.classList.add('d-none');
    }

    toggle.addEventListener('click', () => {
        menu.classList.toggle('d-none');
        if (!menu.classList.contains('d-none')) search.focus();
    });
    document.addEventListener('click', e => {
        if (!document.getElementById('duDoctorSelect').contains(e.target)) menu.classList.add('d-none');
    });
    search.addEventListener('input', () => {
        const q = search.value.trim().toLowerCase();
        menu.querySelectorAll('.du-doctor-option').forEach(o => o.classList.toggle('d-none', q && !o.dataset.name.includes(q)));
    });
    boxes.forEach(b => b.addEventListener('change', () => {
        if (singleDoctor && b.checked) {
            boxes.forEach(o => { if (o !== b) o.checked = false; });
            menu.classList.add('d-none');
        }
        renderChips();
    }));

    window.openUnavailabilityModal = function () {
        resetForm('Add Unavailability', 'create_unavailability');
        singleDoctor = false;
        setDoctors([]);
        modal.classList.remove('d-none');
    };

    window.closeUnavailabilityModal = function () {
        modal.classList.add('d-none');
    };

    window.editUnavailability = function (item) {
        resetForm('Edit Unavailability', 'update_unavailability');
        singleDoctor = true;
        document.getElementById('du_id').value = item.id;
        setDoctors([item.doctor_id]);
        document.getElementById('du_from').value = item.from_datetime;
        document.getElementById('du_to').value = item.to_datetime;
        document.getElementById('du_reason').value = item.reason;
        modal.classList.remove('d-none');
    };

    function post(formData) {
        return fetch(storeUrl, {
            method: 'POST',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            body: formData
        }).then(res => res.json());
    }

    window.duPost = function (action, id) {
        const fd = new FormData();
        fd.append('form_action', action);
        fd.append('unavailability_id', id);
        post(fd).then(data => {
            showToast(data.message || 'Something went wrong!', data.status === 'success' ? 'success' : 'error');
            if (data.status === 'success') setTimeout(() => window.location.reload(), 700);
        }).catch(() => showToast('Server error!', 'error'));
    };

    window.deleteUnavailability = function (id) {
        if (confirm('Are you sure you want to delete this unavailability?')) {
            duPost('delete_unavailability', id);
        }
    };

    form.addEventListener('submit', function (e) {
        e.preventDefault();
        if (!boxes.some(b => b.checked)) return showToast('Please select at least one doctor!', 'error');
        const from = document.getElementById('du_from').value;
        const to = document.getElementById('du_to').value;
        if (!from || !to) return showToast('From and To date/time are required!', 'error');
        if (to <= from) return showToast('"To" must be after "From"!', 'error');
        if (!document.getElementById('du_reason').value.trim()) return showToast('Please enter a reason!', 'error');

        const saveBtn = form.querySelector('.btn-form-save');
        saveBtn.innerText = 'SAVING...';
        saveBtn.disabled = true;
        post(new FormData(form)).then(data => {
            saveBtn.innerText = 'SAVE';
            saveBtn.disabled = false;
            if (data.status === 'success') {
                closeUnavailabilityModal();
                showToast(data.message, 'success');
                setTimeout(() => window.location.reload(), 700);
            } else {
                showToast(data.message || 'Something went wrong!', 'error');
            }
        }).catch(() => {
            saveBtn.innerText = 'SAVE';
            saveBtn.disabled = false;
            showToast('Server error while saving!', 'error');
        });
    });
})();
</script>
<?php endif; ?>

<?php require_once __DIR__ . '/../../../../includes/footer.php'; ?>
