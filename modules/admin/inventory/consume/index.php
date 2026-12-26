<?php
// C:\xampp\htdocs\roots_hospital\modules\admin\inventory\consume\index.php
require_once __DIR__ . '/../../../../config/db.php';
check_admin_module_access('inventory', 'view');
ensure_inventory_consume_tables($conn);

$pageTitle = 'Inventory Consume';

$items = [];
$res = mysqli_query($conn, "SELECT id, item_name, uom_code, stock_count FROM inventory_items WHERE is_active = 1 ORDER BY item_name ASC");
while ($res && ($r = mysqli_fetch_assoc($res))) {
    $items[] = [
        'id' => intval($r['id']),
        'name' => $r['item_name'] . (!empty($r['uom_code']) ? ' (' . $r['uom_code'] . ')' : ''),
        'stock' => intval($r['stock_count'] ?? 0),
    ];
}

$doctors = [];
$res = mysqli_query($conn, "SELECT id, title, first_name, middle_name, surname FROM doctors WHERE is_active = 1 AND (role IS NULL OR role != 'Staff') ORDER BY first_name ASC, surname ASC");
while ($res && ($r = mysqli_fetch_assoc($res))) {
    $doctors[] = ['id' => intval($r['id']), 'name' => preg_replace('/\s+/', ' ', trim(($r['title'] ?? '') . ' ' . ($r['first_name'] ?? '') . ' ' . ($r['middle_name'] ?? '') . ' ' . ($r['surname'] ?? '')))];
}

require_once __DIR__ . '/../../../../includes/header.php';
?>
<style>
    .ic-field { position: relative; border: 1px solid #cbd5e1; border-radius: 4px; background: #fff; }
    .ic-field:focus-within { border-color: var(--theme-primary); }
    .ic-field > .ic-label { position: absolute; top: -7px; left: 8px; padding: 0 3px; background: #fff; font-size: 0.62rem; color: #64748b; line-height: 1; z-index: 1; }
    .ic-field .form-control, .ic-field .form-select { border: 0; box-shadow: none; font-size: 0.8rem; padding: 6px 10px; background-color: transparent; }
    .ic-req { color: #dc2626; }
    .ic-head { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-bottom: 22px; }
    .ic-grid { display: grid; grid-template-columns: minmax(200px, 3fr) 110px 110px minmax(160px, 3fr) 24px; gap: 12px; align-items: center; }
    .ic-cols { font-size: 0.68rem; color: #dc2626; margin-bottom: 8px; }
    .ic-cols a { color: #dc2626; text-decoration: none; }
    .ic-row { margin-bottom: 10px; }
    .ic-row .form-control, .ic-row .form-select { font-size: 0.78rem; padding: 5px 8px; border-color: #cbd5e1; }
    .ic-stock { font-size: 0.75rem; text-align: center; color: #94a3b8; }
    .ic-stock.ok { color: #16a34a; }
    .ic-stock.low { color: #dc2626; }
    .ic-del, .ic-add { border: 0; background: none; padding: 0; }
    .ic-del { color: #dc2626; font-size: 0.8rem; }
    .ic-add { font-size: 1.05rem; color: #16a34a; }
    .btn.ic-save { background: var(--theme-primary); border-color: var(--theme-primary); color: #fff; font-size: 0.78rem; font-weight: 600; padding: 5px 18px; }
    .btn.ic-save:hover, .btn.ic-save:focus, .btn.ic-save:active, .btn.ic-save:disabled { background: var(--theme-primary); border-color: var(--theme-primary); color: #fff; }
    .btn.ic-reset { border: 1px solid #cbd5e1; color: #94a3b8; font-size: 0.72rem; padding: 5px 16px; background: #fff; }
</style>

<div class="container-fluid py-3">
    <h6 class="mb-4 fw-semibold text-dark">Inventory Consume</h6>

    <form id="icForm" autocomplete="off" novalidate>
        <input type="hidden" name="form_action" value="save_consume">

        <div class="ic-head">
            <div class="ic-field">
                <span class="ic-label">Bill Consumption Date<span class="ic-req">*</span></span>
                <input type="date" name="consume_date" class="form-control" value="<?php echo date('Y-m-d'); ?>" max="<?php echo date('Y-m-d'); ?>">
            </div>
            <div class="ic-field">
                <span class="ic-label">Doctor<span class="ic-req">*</span></span>
                <select name="doctor_id" class="form-select">
                    <option value="">Select Doctor</option>
                    <?php foreach ($doctors as $d): ?>
                        <option value="<?php echo $d['id']; ?>"><?php echo htmlspecialchars($d['name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <div class="ic-grid ic-cols">
            <div>Inventory Item <a href="<?php echo BASE_URL; ?>/inventory-items" target="_blank" title="Add Inventory Item">[+]</a></div>
            <div class="text-center">Stock on hand</div>
            <div>Quantity</div>
            <div>Note</div>
            <div class="text-end"><button type="button" class="ic-add" id="icAddRow" title="Add Row"><i class="fa-solid fa-plus"></i></button></div>
        </div>

        <div id="icRows"></div>

        <div class="ic-field mt-4 mb-3">
            <span class="ic-label">Note</span>
            <textarea name="notes" class="form-control" rows="3" placeholder="Note"></textarea>
        </div>

        <div class="text-center mt-4">
            <button type="button" class="btn ic-reset me-3" id="icResetBtn">RESET</button>
            <button type="submit" class="btn ic-save" id="icSaveBtn">SAVE</button>
        </div>
    </form>
</div>

<template id="icRowTpl">
    <div class="ic-grid ic-row">
        <select name="item_id[]" class="form-select" data-f="item">
            <option value="">Select Inventory Item</option>
            <?php foreach ($items as $it): ?>
                <option value="<?php echo $it['id']; ?>"<?php echo $it['stock'] <= 0 ? ' disabled' : ''; ?>><?php echo htmlspecialchars($it['name']) . ($it['stock'] <= 0 ? ' - Out of stock' : ''); ?></option>
            <?php endforeach; ?>
        </select>
        <div class="ic-stock" data-f="stock">-</div>
        <input type="number" name="qty[]" class="form-control" data-f="qty" value="1" min="1" step="1">
        <input type="text" name="item_notes[]" class="form-control" placeholder="Notes" maxlength="255">
        <button type="button" class="ic-del" title="Remove"><i class="fa-solid fa-trash"></i></button>
    </div>
</template>

<script>
    (function() {
        const stock = <?php echo json_encode((object)array_column($items, 'stock', 'id')); ?>;
        const storeUrl = <?php echo json_encode(BASE_URL . '/inventory-consume/store.php'); ?>;
        const form = document.getElementById('icForm');
        const rowsWrap = document.getElementById('icRows');
        const tpl = document.getElementById('icRowTpl');
        const saveBtn = document.getElementById('icSaveBtn');
        const toast = (msg, type) => { if (typeof showToast === 'function') showToast(msg, type); else alert(msg); };
        const qtyOf = v => { const n = Number(v); return Number.isInteger(n) ? n : 0; };

        function addRow() {
            rowsWrap.appendChild(tpl.content.firstElementChild.cloneNode(true));
            syncItemOptions();
        }

        function syncItemOptions() {
            const selects = Array.from(rowsWrap.querySelectorAll('[data-f="item"]'));
            const taken = selects.map(s => s.value).filter(Boolean);
            selects.forEach(sel => {
                Array.from(sel.options).forEach(opt => {
                    if (opt.value === '') return;
                    const outOfStock = (stock[opt.value] ?? 0) <= 0;
                    opt.disabled = (outOfStock && opt.value !== sel.value) || (opt.value !== sel.value && taken.includes(opt.value));
                    opt.textContent = opt.textContent.replace(/ - Out of stock$/, '') + (outOfStock ? ' - Out of stock' : '');
                });
            });
        }

        function updateStock(row) {
            const itemId = row.querySelector('[data-f="item"]').value;
            const el = row.querySelector('[data-f="stock"]');
            const qty = qtyOf(row.querySelector('[data-f="qty"]').value);
            el.classList.remove('ok', 'low');
            if (!itemId) { el.textContent = '-'; return; }
            const onHand = stock[itemId] ?? 0;
            el.textContent = onHand;
            el.classList.add(onHand > 0 && qty <= onHand ? 'ok' : 'low');
        }

        rowsWrap.addEventListener('change', e => {
            if (e.target.dataset.f === 'item') syncItemOptions();
            updateStock(e.target.closest('.ic-row'));
        });
        rowsWrap.addEventListener('input', e => {
            if (e.target.dataset.f === 'qty') updateStock(e.target.closest('.ic-row'));
        });
        rowsWrap.addEventListener('click', e => {
            if (!e.target.closest('.ic-del')) return;
            e.target.closest('.ic-row').remove();
            if (!rowsWrap.querySelector('.ic-row')) addRow();
            syncItemOptions();
        });
        document.getElementById('icAddRow').addEventListener('click', addRow);

        function resetForm() {
            form.reset();
            rowsWrap.innerHTML = '';
            addRow();
        }
        document.getElementById('icResetBtn').addEventListener('click', resetForm);

        form.addEventListener('submit', async e => {
            e.preventDefault();
            if (!form.consume_date.value) return toast('Please select a Consumption Date.', 'error');
            if (!form.doctor_id.value) return toast('Please select a Doctor.', 'error');
            const rows = Array.from(rowsWrap.querySelectorAll('.ic-row'));
            for (let i = 0; i < rows.length; i++) {
                const itemId = rows[i].querySelector('[data-f="item"]').value;
                const qty = qtyOf(rows[i].querySelector('[data-f="qty"]').value);
                if (!itemId) return toast(`Please select an Inventory Item in row ${i + 1}.`, 'error');
                if ((stock[itemId] ?? 0) <= 0) return toast(`Item in row ${i + 1} is out of stock.`, 'error');
                if (qty <= 0) return toast(`Please enter a valid Quantity in row ${i + 1}.`, 'error');
                if (qty > (stock[itemId] ?? 0)) return toast(`Quantity in row ${i + 1} exceeds stock on hand (${stock[itemId] ?? 0}).`, 'error');
            }

            saveBtn.disabled = true;
            try {
                const res = await fetch(storeUrl, { method: 'POST', body: new FormData(form) });
                const data = await res.json();
                if (data.status !== 'success') throw new Error(data.message || 'Unable to save consumption.');
                toast(data.message, 'success');
                Object.assign(stock, data.stock || {});
                resetForm();
                syncItemOptions();
            } catch (err) {
                toast(err.message || 'Unable to save consumption.', 'error');
            } finally {
                saveBtn.disabled = false;
            }
        });

        addRow();
    })();
</script>

<?php require_once __DIR__ . '/../../../../includes/footer.php'; ?>
