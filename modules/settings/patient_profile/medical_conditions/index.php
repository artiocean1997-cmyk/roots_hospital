<?php
// C:\xampp\htdocs\roots_hospital\modules\settings\patient_profile\medical_conditions\index.php
require_once __DIR__ . '/../../../../config/db.php';
check_auth();

$pageTitle = "Medical Condition";

$query = "SELECT * FROM patient_medical_conditions ORDER BY id DESC";
$res = mysqli_query($conn, $query);
$conditions = [];
if ($res) {
    while ($row = mysqli_fetch_assoc($res)) {
        $conditions[] = $row;
    }
}

require_once __DIR__ . '/../../../../includes/header.php';
?>

<div class="medical-conditions-container">
    <!-- Top Header Bar matching 1st screenshot -->
    <div class="medical-condition-header-bar">
        <h4 class="medical-condition-title">Medical Condition</h4>
        <button type="button" class="btn-operatory-new" onclick="openConditionModal()">
            + New
        </button>
    </div>

    <!-- Chips / Tag List matching 1st & 3rd screenshots -->
    <div class="medical-chips-list-wrap" id="chipsContainer">
        <?php if (!empty($conditions)): ?>
            <?php foreach ($conditions as $item): ?>
                <div class="medical-tag-chip" id="chip_<?php echo $item['id']; ?>" data-id="<?php echo $item['id']; ?>">
                    <span class="medical-tag-text"><?php echo htmlspecialchars($item['name']); ?></span>
                    <span class="medical-tag-close" onclick="stageRemoveCondition(<?php echo $item['id']; ?>)" title="Remove">
                        <i class="fa-solid fa-xmark"></i>
                    </span>
                </div>
            <?php endforeach; ?>
        <?php else: ?>
            <div class="medical-empty-alert" id="emptyAlert">No medical conditions added yet.</div>
        <?php endif; ?>
    </div>

    <!-- Save / Cancel Action Bar matching 3rd screenshot (shown when any cross is clicked) -->
    <div class="medical-condition-save-bar d-none" id="saveActionBar">
        <button type="button" class="btn-form-cancel" onclick="cancelPendingRemovals()">CANCEL</button>
        <button type="button" class="btn-form-save" onclick="savePendingRemovals()">SAVE</button>
    </div>
</div>

<!-- Add Medical Condition Modal -->
<div id="conditionModal" class="custom-modal-backdrop d-none">
    <div class="custom-modal-dialog category-modal-dialog" style="max-width: 680px;">
        <div class="modal-header-bestosys category-modal-header">
            <div class="d-flex align-items-center gap-2">
                <h5 class="modal-title-text" id="conditionModalTitle">Add Medical Condition</h5>
            </div>
            <button type="button" class="modal-close-icon" onclick="closeConditionModal()"><i class="fa-solid fa-xmark"></i></button>
        </div>

        <form id="conditionForm" class="series-modal-body" autocomplete="off">
            <input type="hidden" name="form_action" value="create_condition">

            <div class="series-form-row">
                <div class="series-row-label">
                    <span>Medical Condition</span>
                </div>
                <div class="series-row-content">
                    <div class="outline-field-wrap mb-0">
                        <input type="text" name="name" id="condition_input_name" class="outline-input" placeholder="Medical Condition*" required>
                    </div>
                </div>
            </div>

            <div class="custom-modal-footer">
                <button type="button" class="btn-form-cancel" onclick="closeConditionModal()">CANCEL</button>
                <button type="submit" class="btn-form-save">SAVE</button>
            </div>
        </form>
    </div>
</div>

<script>
// Array to track items marked for deletion until Save is clicked
let pendingRemovals = [];

function stageRemoveCondition(id) {
    const chip = document.getElementById('chip_' + id);
    if (!chip) return;

    const idx = pendingRemovals.indexOf(id);
    if (idx === -1) {
        // Mark for deletion: visually fade out & line-through
        pendingRemovals.push(id);
        chip.classList.add('tag-pending-delete');
    } else {
        // Toggle back if clicked again
        pendingRemovals.splice(idx, 1);
        chip.classList.remove('tag-pending-delete');
    }

    updateSaveBarVisibility();
}

function updateSaveBarVisibility() {
    const bar = document.getElementById('saveActionBar');
    if (pendingRemovals.length > 0) {
        bar.classList.remove('d-none');
    } else {
        bar.classList.add('d-none');
    }
}

function cancelPendingRemovals() {
    pendingRemovals.forEach(id => {
        const chip = document.getElementById('chip_' + id);
        if (chip) chip.classList.remove('tag-pending-delete');
    });
    pendingRemovals = [];
    updateSaveBarVisibility();
}

function savePendingRemovals() {
    if (pendingRemovals.length === 0) return;

    const saveBtn = document.querySelector('#saveActionBar .btn-form-save');
    const originalText = saveBtn.innerText;
    saveBtn.innerText = 'SAVING...';
    saveBtn.disabled = true;

    const formData = new FormData();
    formData.append('form_action', 'save_batch_conditions');
    pendingRemovals.forEach(id => {
        formData.append('removed_ids[]', id);
    });

    fetch('<?php echo BASE_URL; ?>/medical-conditions/store.php', {
        method: 'POST',
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
        body: formData
    })
    .then(res => res.json())
    .then(data => {
        saveBtn.innerText = originalText;
        saveBtn.disabled = false;

        if (data.status === 'success') {
            // Remove elements from DOM
            pendingRemovals.forEach(id => {
                const chip = document.getElementById('chip_' + id);
                if (chip) chip.remove();
            });
            pendingRemovals = [];
            updateSaveBarVisibility();

            const container = document.getElementById('chipsContainer');
            if (container.querySelectorAll('.medical-tag-chip').length === 0) {
                container.innerHTML = '<div class="medical-empty-alert" id="emptyAlert">No medical conditions added yet.</div>';
            }

            showToast(data.message, 'success');
        } else {
            showToast(data.message || 'Failed to save changes.', 'error');
        }
    })
    .catch(err => {
        saveBtn.innerText = originalText;
        saveBtn.disabled = false;
        showToast('Server error while saving changes!', 'error');
    });
}

// Modal handling
function openConditionModal() {
    document.getElementById('conditionForm').reset();
    document.getElementById('conditionModal').classList.remove('d-none');
    setTimeout(() => {
        document.getElementById('condition_input_name').focus();
    }, 100);
}

function closeConditionModal() {
    document.getElementById('conditionModal').classList.add('d-none');
}

// Add new condition form submission
document.getElementById('conditionForm').addEventListener('submit', function(e) {
    e.preventDefault();
    const saveBtn = this.querySelector('.btn-form-save');
    const originalText = saveBtn.innerText;
    saveBtn.innerText = 'SAVING...';
    saveBtn.disabled = true;

    const formData = new FormData(this);

    fetch('<?php echo BASE_URL; ?>/medical-conditions/store.php', {
        method: 'POST',
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
        body: formData
    })
    .then(res => res.json())
    .then(data => {
        saveBtn.innerText = originalText;
        saveBtn.disabled = false;

        if (data.status === 'success') {
            closeConditionModal();
            showToast(data.message, 'success');
            setTimeout(() => {
                window.location.reload();
            }, 700);
        } else {
            showToast(data.message || 'Something went wrong!', 'error');
        }
    })
    .catch(err => {
        saveBtn.innerText = originalText;
        saveBtn.disabled = false;
        showToast('Server error while adding medical condition!', 'error');
    });
});
</script>

<?php require_once __DIR__ . '/../../../../includes/footer.php'; ?>
