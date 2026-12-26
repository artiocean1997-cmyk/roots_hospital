<?php
// C:\xampp\htdocs\roots_hospital\modules\settings\practice_growth\package\index.php
require_once __DIR__ . '/../../../../config/db.php';
check_auth();

$pageTitle = "Package List";

// Status Filter: Active, All, Inactive
$statusFilter = isset($_GET['status']) ? clean_input($conn, $_GET['status']) : 'Active';
$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$perPage = list_per_page(10);
$offset = ($page - 1) * $perPage;

$whereSql = "WHERE 1=1";
if ($statusFilter === 'Active') {
    $whereSql .= " AND p.is_active = 1";
} elseif ($statusFilter === 'Inactive') {
    $whereSql .= " AND p.is_active = 0";
}

$countRes = mysqli_query($conn, "SELECT COUNT(*) AS total FROM packages p $whereSql");
$totalCount = mysqli_fetch_assoc($countRes)['total'] ?? 0;

$query = "SELECT p.*, 
                 (SELECT GROUP_CONCAT(CONCAT(t.name, ' (₹', pt.charges, ')') SEPARATOR ', ') 
                  FROM package_treatments pt 
                  LEFT JOIN treatments t ON pt.treatment_id = t.id 
                  WHERE pt.package_id = p.id) AS treatment_names 
          FROM packages p 
          $whereSql 
          ORDER BY p.id DESC LIMIT $offset, $perPage";
$res = mysqli_query($conn, $query);
$packages = [];
if ($res) {
    while ($row = mysqli_fetch_assoc($res)) {
        $packages[] = $row;
    }
}
$count = $totalCount;
require_once __DIR__ . '/../../../../includes/pagination.php';

// Fetch Active Treatments with categories for Modal Dropdown
$treatmentsRes = mysqli_query($conn, "SELECT t.id, t.name, t.default_charges, tc.id AS cat_id, COALESCE(tc.name, 'General') AS cat_name 
                                     FROM treatments t 
                                     LEFT JOIN treatment_categories tc ON t.treatment_category_id = tc.id 
                                     WHERE t.is_active = 1 AND t.status = 'Active' 
                                     ORDER BY tc.name ASC, t.name ASC");
$treatmentsByCategory = [];
$allTreatments = [];
if ($treatmentsRes) {
    while ($t = mysqli_fetch_assoc($treatmentsRes)) {
        $cat = !empty($t['cat_name']) ? $t['cat_name'] : 'General';
        if (!isset($treatmentsByCategory[$cat])) {
            $treatmentsByCategory[$cat] = [];
        }
        $treatmentsByCategory[$cat][] = $t;
        $allTreatments[$t['id']] = $t;
    }
}

require_once __DIR__ . '/../../../../includes/header.php';
?>

<div class="operatory-page-container">
    <!-- Filter & Action Bar -->
    <div class="operatory-filter-bar">
        <!-- Left Filter: Status dropdown, View button, Reset button -->
        <form method="GET" action="<?php echo BASE_URL; ?>/packages" class="operatory-filter-left">
            <div class="operatory-status-wrap">
                <span class="outline-floating-label">Status</span>
                <select name="status" class="operatory-status-select">
                    <option value="Active" <?php echo ($statusFilter === 'Active') ? 'selected' : ''; ?>>Active</option>
                    <option value="All" <?php echo ($statusFilter === 'All') ? 'selected' : ''; ?>>All</option>
                    <option value="Inactive" <?php echo ($statusFilter === 'Inactive') ? 'selected' : ''; ?>>Inactive</option>
                </select>
            </div>
            <button type="submit" class="btn-operatory-view">View</button>
            <a href="<?php echo BASE_URL; ?>/packages" class="btn-operatory-reset">Reset</a>
        </form>

        <!-- Right Action Buttons: + New, Excel icon, PDF icon, Print icon -->
        <div class="operatory-filter-right">
            <button type="button" class="btn-operatory-new" onclick="openPackageModal()">
                + New
            </button>
            <a href="<?php echo BASE_URL; ?>/packages/export.php?type=excel&status=<?php echo urlencode($statusFilter); ?>" class="export-icon-btn export-excel" title="Export Excel">
                <i class="fa-solid fa-file-excel"></i>
            </a>
            <a href="javascript:void(0);" onclick="downloadTableAsPDF('.package-table-box', 'Package_List.pdf', 'Package List')" class="export-icon-btn export-pdf" title="Download PDF">
                <i class="fa-solid fa-file-pdf"></i>
            </a>
            <a href="javascript:void(0);" onclick="printTableAsPDF('.package-table-box', 'Package_List.pdf', 'Package List')" class="export-icon-btn export-print" title="Print">
                <i class="fa-solid fa-print"></i>
            </a>
        </div>
    </div>

    <!-- Package Table Box -->
    <div class="operatory-table-box printable-area package-table-box table-responsive">
        <div class="print-only-title d-none">
            <h3>Roots Dental Clinic - Package List</h3>
        </div>
        <table class="operatory-table treatment-table">
            <thead>
                <tr>
                    <th>
                        PACKAGE NAME
                        <i class="fa-solid fa-arrow-down-up-across-line ms-1 text-secondary opacity-50"></i>
                    </th>
                    <th>
                        TREATMENTS
                        <i class="fa-solid fa-arrow-down-up-across-line ms-1 text-secondary opacity-50"></i>
                    </th>
                    <th>TOTAL CHARGES (₹)</th>
                    <th>NOTES</th>
                    <th>STATUS</th>
                    <th class="no-print text-end" style="width: 45px;"></th>
                </tr>
            </thead>
            <tbody>
                <?php if (!empty($packages)): ?>
                    <?php foreach ($packages as $item): ?>
                        <tr>
                            <td>
                                <span class="fw-semibold text-dark"><?php echo htmlspecialchars($item['package_name']); ?></span>
                            </td>
                            <td>
                                <span class="text-secondary"><?php echo htmlspecialchars($item['treatment_names'] ?? '-'); ?></span>
                            </td>
                            <td>
                                <span class="fw-bold text-primary">₹<?php echo number_format($item['charges'], 2); ?></span>
                            </td>
                            <td>
                                <span class="text-muted small"><?php echo htmlspecialchars($item['notes'] ?? '-'); ?></span>
                            </td>
                            <td>
                                <label class="ios-switch">
                                    <input type="checkbox" <?php echo !empty($item['is_active']) ? 'checked' : ''; ?> onchange="toggleRecordStatus('packages', <?php echo $item['id']; ?>, this)">
                                    <span class="ios-slider"></span>
                                </label>
                            </td>
                            <td class="no-print text-end">
                                <div class="dropdown">
                                    <span class="operatory-row-actions" data-bs-toggle="dropdown" aria-expanded="false">
                                        <i class="fa-solid fa-ellipsis-vertical"></i>
                                    </span>
                                    <ul class="dropdown-menu dropdown-menu-end shadow-sm border py-1">
                                        <li>
                                            <a class="dropdown-item" href="javascript:void(0);" onclick="editPackage(<?php echo $item['id']; ?>)">
                                                <i class="fa-solid fa-pen-to-square me-2 text-primary"></i> Edit
                                            </a>
                                        </li>
                                        <li>
                                            <a class="dropdown-item text-danger" href="javascript:void(0);" onclick="deletePackage(<?php echo $item['id']; ?>, '<?php echo htmlspecialchars(addslashes($item['package_name'])); ?>')">
                                                <i class="fa-solid fa-trash me-2"></i> Delete
                                            </a>
                                        </li>
                                    </ul>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="6" class="text-center py-4 text-muted">No packages found. Click "+ New" to add one.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>

        <!-- Table Pagination Footer -->
        <?php render_pagination($count, $page, $perPage, BASE_URL . '/packages', ['status' => $statusFilter]); ?>
    </div>
</div>

<!-- ================= MODAL: ADD / EDIT PACKAGE (Exact Replica of User's Screenshot) ================= -->
<div id="packageModal" class="custom-modal-backdrop d-none">
    <div class="custom-modal-dialog category-modal-dialog" style="max-width: 820px; width: 95%;">
        <div class="modal-header-bestosys category-modal-header">
            <h5 class="modal-title-text" id="packageModalTitle">Add Package</h5>
            <button type="button" class="modal-close-icon" onclick="closePackageModal()"><i class="fa-solid fa-xmark"></i></button>
        </div>

        <form id="packageForm" class="series-modal-body package-modal-body p-4">
            <input type="hidden" name="form_action" id="pkg_form_action" value="create_package">
            <input type="hidden" name="package_id" id="pkg_package_id" value="">

            <!-- Row 1: Package Label & Package Name Input (Screenshot Match) -->
            <div class="series-form-row">
                <div class="series-row-label">
                    <span>Package</span>
                </div>
                <div class="series-row-content">
                    <div class="outline-field-wrap mb-0">
                        <span class="outline-floating-label">Package Name<span class="required-star">*</span></span>
                        <input type="text" name="package_name" id="pkg_package_name" class="outline-input" required placeholder="Package Name">
                    </div>
                </div>
            </div>

            <!-- Row 2: Treatment Label & Dynamic Multi-Treatment Rows with Category Grouping & Exclusion -->
            <div class="series-form-row">
                <div class="series-row-label">
                    <span>Treatment</span>
                </div>
                <div class="series-row-content">
                    <div id="packageTreatmentsContainer">
                        <!-- Dynamic Treatment Rows Injected Here -->
                    </div>
                </div>
            </div>

            <!-- Row 3: Notes Label & Textarea (Screenshot Match) -->
            <div class="series-form-row">
                <div class="series-row-label">
                    <span>Notes</span>
                </div>
                <div class="series-row-content">
                    <div class="outline-field-wrap mb-2">
                        <textarea name="notes" id="pkg_notes" class="outline-textarea category-notes-textarea" placeholder="Notes"></textarea>
                    </div>
                    <div>
                        <label class="custom-radio-item mb-0">
                            <input type="checkbox" name="is_active" id="pkg_is_active" value="1" checked> Active
                        </label>
                    </div>
                </div>
            </div>

            <!-- Bottom Actions: CANCEL and SAVE (Exact match) -->
            <div class="d-flex align-items-center justify-content-end gap-3 pt-3 border-top mt-4">
                <button type="button" class="btn-form-cancel" onclick="closePackageModal()">CANCEL</button>
                <button type="submit" class="btn-form-save">SAVE</button>
            </div>
        </form>
    </div>
</div>

<script>
    // Treatments dataset grouped by category
    const treatmentsGrouped = <?php echo json_encode($treatmentsByCategory, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;
    const allTreatmentsMap = <?php echo json_encode($allTreatments, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;

    /**
     * Builds the inner HTML for <select> options with <optgroup> for each Treatment Category
     * Excludes already selected treatment IDs except the current row's selectedId
     */
    function buildTreatmentOptionsHTML(selectedId = '') {
        const selectedIdStr = String(selectedId || '');
        const selectedIdsInOtherRows = getSelectedTreatmentIds();

        let html = '<option value="">Select Treatment</option>';

        for (const [categoryName, treatments] of Object.entries(treatmentsGrouped)) {
            let groupOptions = '';
            treatments.forEach(tr => {
                const trIdStr = String(tr.id);
                // If treatment is already selected in another row, exclude it from dropdown
                if (trIdStr !== selectedIdStr && selectedIdsInOtherRows.has(trIdStr)) {
                    return;
                }

                const isSelected = (trIdStr === selectedIdStr) ? 'selected' : '';
                groupOptions += `<option value="${tr.id}" data-charges="${tr.default_charges || 0}" ${isSelected}>${escapeHtml(tr.name)}</option>`;
            });

            if (groupOptions !== '') {
                html += `<optgroup label="${escapeHtml(categoryName)}">${groupOptions}</optgroup>`;
            }
        }
        return html;
    }

    /**
     * Helper to get Set of all currently selected treatment IDs across rows
     */
    function getSelectedTreatmentIds() {
        const selects = document.querySelectorAll('.pkg-treatment-select');
        const selectedSet = new Set();
        selects.forEach(sel => {
            if (sel.value && sel.value !== '') {
                selectedSet.add(String(sel.value));
            }
        });
        return selectedSet;
    }

    /**
     * Re-renders options in all selects to maintain uniqueness (if selected once, cannot be selected in another row)
     */
    function syncTreatmentDropdowns() {
        const rows = document.querySelectorAll('.package-treatment-row');
        rows.forEach(row => {
            const select = row.querySelector('.pkg-treatment-select');
            const currentVal = select.value;
            select.innerHTML = buildTreatmentOptionsHTML(currentVal);
            select.value = currentVal;
        });
    }

    /**
     * Appends a new Treatment Row (either prefilled or blank selector)
     */
    function addTreatmentRow(treatmentId = '', chargesVal = '') {
        const container = document.getElementById('packageTreatmentsContainer');
        const rowDiv = document.createElement('div');
        rowDiv.className = 'package-treatment-row';

        const isFilled = (treatmentId !== '' && String(treatmentId) !== '0');
        const chargesDisplay = (chargesVal !== '') ? parseFloat(chargesVal).toFixed(2) : '';

        rowDiv.innerHTML = `
            <div class="package-treatment-col-select">
                <div class="outline-field-wrap mb-0">
                    <span class="outline-floating-label">Treatment<span class="required-star">*</span></span>
                    <select name="treatment_ids[]" class="outline-select pkg-treatment-select" onchange="onRowTreatmentChange(this)">
                        ${buildTreatmentOptionsHTML(treatmentId)}
                    </select>
                </div>
            </div>
            <div class="package-treatment-col-charges">
                <div class="outline-field-wrap mb-0">
                    <span class="outline-floating-label">Charges<span class="required-star">*</span></span>
                    <input type="number" step="0.01" min="0" name="treatment_charges[]" class="outline-input pkg-charges-input" placeholder="Charges" value="${chargesDisplay}">
                </div>
            </div>
            <div class="package-treatment-col-action">
                <button type="button" class="package-btn-remove-row" title="Remove Treatment" onclick="removeTreatmentRow(this)" style="display: ${isFilled ? 'inline-flex' : 'none'};">
                    <i class="fa-regular fa-trash-can"></i>
                </button>
            </div>
        `;

        container.appendChild(rowDiv);
        if (typeof initSearchableSelects === 'function') {
            initSearchableSelects();
        }
        syncTreatmentDropdowns();
    }

    /**
     * Handler when user selects a treatment in any row
     */
    function onRowTreatmentChange(selectElem) {
        const row = selectElem.closest('.package-treatment-row');
        const chargesInput = row.querySelector('.pkg-charges-input');
        const removeBtn = row.querySelector('.package-btn-remove-row');
        const selectedVal = selectElem.value;

        if (selectedVal && selectedVal !== '') {
            const selectedOpt = selectElem.options[selectElem.selectedIndex];
            const defCharges = selectedOpt ? selectedOpt.getAttribute('data-charges') : '0.00';
            chargesInput.value = parseFloat(defCharges || 0).toFixed(2);
            removeBtn.style.display = 'inline-flex';

            // Check if there is already an empty row at the bottom. If not, add a fresh one (per user screenshot)
            const allRows = document.querySelectorAll('.package-treatment-row');
            let hasEmptyRow = false;
            allRows.forEach(r => {
                const s = r.querySelector('.pkg-treatment-select');
                if (!s.value || s.value === '') {
                    hasEmptyRow = true;
                }
            });

            if (!hasEmptyRow) {
                addTreatmentRow('', '');
            }
        } else {
            chargesInput.value = '';
            removeBtn.style.display = 'none';
        }

        syncTreatmentDropdowns();
    }

    /**
     * Removes a treatment row and syncs remaining dropdown options
     */
    function removeTreatmentRow(btn) {
        const row = btn.closest('.package-treatment-row');
        const container = document.getElementById('packageTreatmentsContainer');
        row.remove();

        // Ensure there is at least one blank row to select
        const remainingRows = container.querySelectorAll('.package-treatment-row');
        if (remainingRows.length === 0) {
            addTreatmentRow('', '');
        } else {
            let hasEmpty = false;
            remainingRows.forEach(r => {
                const s = r.querySelector('.pkg-treatment-select');
                if (!s.value || s.value === '') hasEmpty = true;
            });
            if (!hasEmpty) {
                addTreatmentRow('', '');
            }
        }

        syncTreatmentDropdowns();
    }

    function escapeHtml(text) {
        if (!text) return '';
        return text.replace(/&/g, '&amp;')
                   .replace(/</g, '&lt;')
                   .replace(/>/g, '&gt;')
                   .replace(/"/g, '&quot;')
                   .replace(/'/g, '&#039;');
    }

    // Modal open/close
    function openPackageModal() {
        document.getElementById('packageForm').reset();
        document.getElementById('packageModalTitle').innerText = 'Add Package';
        document.getElementById('pkg_form_action').value = 'create_package';
        document.getElementById('pkg_package_id').value = '';
        document.getElementById('pkg_is_active').checked = true;

        const container = document.getElementById('packageTreatmentsContainer');
        container.innerHTML = '';
        addTreatmentRow('', '');

        document.getElementById('packageModal').classList.remove('d-none');
    }

    function closePackageModal() {
        document.getElementById('packageModal').classList.add('d-none');
    }

    function editPackage(packageId) {
        document.getElementById('packageForm').reset();
        document.getElementById('packageModalTitle').innerText = 'Edit Package';
        document.getElementById('pkg_form_action').value = 'update_package';
        document.getElementById('pkg_package_id').value = packageId;

        const formData = new FormData();
        formData.append('form_action', 'get_package_details');
        formData.append('package_id', packageId);

        fetch('<?php echo BASE_URL; ?>/packages/store.php', {
            method: 'POST',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            body: formData
        })
        .then(res => res.json())
        .then(data => {
            if (data.status === 'success') {
                const pkg = data.package;
                const trList = data.treatments || [];

                document.getElementById('pkg_package_name').value = pkg.package_name || '';
                document.getElementById('pkg_notes').value = pkg.notes || '';
                document.getElementById('pkg_is_active').checked = (pkg.is_active == 1);

                const container = document.getElementById('packageTreatmentsContainer');
                container.innerHTML = '';

                if (trList.length > 0) {
                    trList.forEach(item => {
                        addTreatmentRow(item.treatment_id, item.charges);
                    });
                }
                // Add one empty row at the bottom to allow adding more treatments (per screenshot)
                addTreatmentRow('', '');

                document.getElementById('packageModal').classList.remove('d-none');
            } else {
                showToast(data.message || 'Failed to fetch package details!', 'error');
            }
        })
        .catch(err => {
            showToast('Server error while loading package details!', 'error');
        });
    }

    // AJAX Form Submission
    document.getElementById('packageForm').addEventListener('submit', function(e) {
        e.preventDefault();
        const saveBtn = this.querySelector('.btn-form-save');
        const originalText = saveBtn.innerText;
        saveBtn.innerText = 'SAVING...';
        saveBtn.disabled = true;

        const formData = new FormData(this);

        fetch('<?php echo BASE_URL; ?>/packages/store.php', {
                method: 'POST',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: formData
            })
            .then(res => res.json())
            .then(data => {
                saveBtn.innerText = originalText;
                saveBtn.disabled = false;

                if (data.status === 'success') {
                    closePackageModal();
                    showToast(data.message, 'success');
                    setTimeout(() => {
                        window.location.reload();
                    }, 800);
                } else {
                    showToast(data.message || 'Something went wrong!', 'error');
                }
            })
            .catch(err => {
                saveBtn.innerText = originalText;
                saveBtn.disabled = false;
                showToast('Server error while saving package!', 'error');
            });
    });

    // AJAX Delete Package
    function deletePackage(id, name) {
        if (!confirm(`Are you sure you want to delete package "${name}"?`)) {
            return;
        }

        const formData = new FormData();
        formData.append('form_action', 'delete_package');
        formData.append('package_id', id);

        fetch('<?php echo BASE_URL; ?>/packages/store.php', {
                method: 'POST',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: formData
            })
            .then(res => res.json())
            .then(data => {
                if (data.status === 'success') {
                    showToast(data.message, 'success');
                    setTimeout(() => {
                        window.location.reload();
                    }, 800);
                } else {
                    showToast(data.message || 'Failed to delete package!', 'error');
                }
            })
            .catch(err => {
                showToast('Server error while deleting package!', 'error');
            });
    }
</script>

<?php require_once __DIR__ . '/../../../../includes/footer.php'; ?>
