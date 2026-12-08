<?php
// C:\xampp\htdocs\roots_hospital\modules\settings\patient_profile\dental_conditions\index.php
require_once __DIR__ . '/../../../../config/db.php';
check_auth();

$pageTitle = "Dental Condition";

$query = "SELECT * FROM patient_dental_conditions ORDER BY id DESC";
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
    <!-- Top Header Bar matching Medical Condition style -->
    <div class="medical-condition-header-bar">
        <h4 class="medical-condition-title">Dental Condition</h4>
        <button type="button" class="btn-operatory-new" onclick="openConditionModal()">
            + New
        </button>
    </div>

    <!-- Chips / Tag List matching Medical Condition style -->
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
            <div class="medical-empty-alert" id="emptyAlert">No dental conditions added yet.</div>
        <?php endif; ?>
    </div>

    <!-- Save / Cancel Action Bar (shown when any cross is clicked) -->
    <div class="medical-condition-save-bar d-none" id="saveActionBar">
        <button type="button" class="btn-form-cancel" onclick="cancelPendingRemovals()">CANCEL</button>
        <button type="button" class="btn-form-save" onclick="savePendingRemovals()">SAVE</button>
    </div>
</div>

<!-- Add Dental Condition Modal -->
<div id="conditionModal" class="custom-modal-backdrop d-none">
    <div class="custom-modal-dialog category-modal-dialog" style="max-width: 680px;">
        <div class="modal-header-bestosys category-modal-header">
            <div class="d-flex align-items-center gap-2">
                <h5 class="modal-title-text" id="conditionModalTitle">Add Dental Condition</h5>
            </div>
            <button type="button" class="modal-close-icon" onclick="closeConditionModal()"><i class="fa-solid fa-xmark"></i></button>
        </div>

        <form id="conditionForm" class="series-modal-body" autocomplete="off">
            <input type="hidden" name="form_action" value="create_condition">

            <div class="series-form-row">
                <div class="series-row-label">
                    <span>Dental Condition</span>
                </div>
                <div class="series-row-content">
                    <div class="outline-field-wrap mb-0">
                        <input type="text" name="name" id="condition_input_name" class="outline-input" placeholder="Dental Condition*" required>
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

    fetch('<?php echo BASE_URL; ?>/dental-conditions/store.php', {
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
                container.innerHTML = '<div class="medical-empty-alert" id="emptyAlert">No dental conditions added yet.</div>';
            }
        } else {
            alert(data.message || 'Error updating dental conditions');
        }
    })
    .catch(err => {
        console.error(err);
        saveBtn.innerText = originalText;
        saveBtn.disabled = false;
        alert('Something went wrong while saving.');
    });
}

function openConditionModal() {
    document.getElementById('condition_input_name').value = '';
    document.getElementById('conditionModal').classList.remove('d-none');
    document.getElementById('condition_input_name').focus();
}

function closeConditionModal() {
    document.getElementById('conditionModal').classList.add('d-none');
}

document.getElementById('conditionForm').addEventListener('submit', function(e) {
    e.preventDefault();

    const saveBtn = this.querySelector('.btn-form-save');
    const originalText = saveBtn.innerText;
    saveBtn.innerText = 'SAVING...';
    saveBtn.disabled = true;

    const formData = new FormData(this);

    fetch('<?php echo BASE_URL; ?>/dental-conditions/store.php', {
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
            window.location.reload();
        } else {
            alert(data.message || 'Error adding dental condition');
        }
    })
    .catch(err => {
        console.error(err);
        saveBtn.innerText = originalText;
        saveBtn.disabled = false;
        alert('Something went wrong while adding condition.');
    });
});
</script>

<?php require_once __DIR__ . '/../../../../includes/footer.php'; ?>
