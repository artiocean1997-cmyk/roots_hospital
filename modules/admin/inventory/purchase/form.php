<?php
// C:\xampp\htdocs\roots_hospital\modules\admin\inventory\purchase\form.php
// Shared purchase form. Set $ipEditMode = true before including to render it for editing (loaded via window.ipLoadPurchase).
$ipEditMode = !empty($ipEditMode);

$clinicRes = mysqli_query($conn, "SELECT clinic_name, center_name FROM clinic_settings LIMIT 1");
$clinic = $clinicRes ? (mysqli_fetch_assoc($clinicRes) ?: []) : [];
$ipCenterName = trim($clinic['center_name'] ?? '') ?: trim($clinic['clinic_name'] ?? '');

$ipVendors = [];
$res = mysqli_query($conn, "SELECT id, organization_name FROM inventory_vendors WHERE is_active = 1 ORDER BY organization_name ASC");
while ($res && ($r = mysqli_fetch_assoc($res))) {
    $ipVendors[] = ['id' => intval($r['id']), 'name' => $r['organization_name']];
}

$ipItems = [];
$res = mysqli_query($conn, "SELECT id, item_name, uom_code FROM inventory_items WHERE is_active = 1 ORDER BY item_name ASC");
while ($res && ($r = mysqli_fetch_assoc($res))) {
    $ipItems[] = ['id' => intval($r['id']), 'name' => $r['item_name'] . (!empty($r['uom_code']) ? ' (' . $r['uom_code'] . ')' : '')];
}

$ipLastPrices = [];
$res = mysqli_query($conn, "SELECT pi.item_id, pi.price FROM inventory_purchase_items pi
    JOIN inventory_purchases p ON p.id = pi.purchase_id
    ORDER BY p.bill_date ASC, pi.id ASC");
while ($res && ($r = mysqli_fetch_assoc($res))) {
    $ipLastPrices[intval($r['item_id'])] = floatval($r['price']);
}
?>
<style>
    .ip-field { position: relative; border: 1px solid #cbd5e1; border-radius: 4px; background: #fff; }
    .ip-field:focus-within { border-color: var(--theme-primary); }
    .ip-field > .ip-label { position: absolute; top: -7px; left: 8px; padding: 0 3px; background: #fff; font-size: 0.62rem; color: #64748b; line-height: 1; z-index: 1; }
    .ip-field .form-control, .ip-field .form-select { border: 0; box-shadow: none; font-size: 0.8rem; padding: 6px 10px; background-color: transparent; }
    .ip-field .form-control[readonly] { color: #94a3b8; }
    .ip-req { color: #dc2626; }
    .ip-head { display: grid; grid-template-columns: 2fr 1fr 1fr 1fr; gap: 12px; margin-bottom: 22px; }
    .ip-grid { display: grid; grid-template-columns: 18px minmax(160px, 2.4fr) repeat(7, minmax(62px, 1fr)) minmax(150px, 2.4fr) 24px; gap: 8px; align-items: center; }
    .ip-cols { font-size: 0.72rem; color: #dc2626; margin-bottom: 8px; }
    .ip-cols a { color: #dc2626; text-decoration: none; }
    .ip-row { margin-bottom: 10px; }
    .ip-row .ip-no { font-size: 0.78rem; color: #334155; }
    .ip-row .form-control, .ip-row .form-select { font-size: 0.8rem; padding: 5px 8px; border-color: #cbd5e1; }
    .ip-row .form-control[readonly] { background: #fff; color: #94a3b8; }
    .ip-del, .ip-add { border: 0; background: none; color: #64748b; padding: 0; }
    .ip-del:hover { color: #dc2626; }
    .ip-add { font-size: 1.05rem; color: #334155; }
    .ip-totals { font-size: 0.72rem; color: #475569; margin: 10px 0 14px; }
    .ip-totals > div { text-align: center; }
    .ip-upload { border: 1px solid #e2e8f0; border-radius: 10px; padding: 22px 16px 12px; text-align: center; }
    .ip-upload-btn { background: #f1f5f9; border: 1px solid #e2e8f0; border-radius: 6px; font-size: 0.82rem; color: #334155; padding: 7px 14px; }
    .ip-upload-btn:hover { background: #e2e8f0; }
    .ip-upload-hint { font-size: 0.66rem; color: #94a3b8; margin-top: 6px; }
    .ip-files { display: flex; flex-wrap: wrap; gap: 6px; justify-content: center; margin-top: 10px; }
    .ip-file { display: inline-flex; align-items: center; gap: 6px; background: #eef2ff; border-radius: 12px; padding: 2px 10px; font-size: 0.72rem; color: #334155; }
    .ip-file span, .ip-file a { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; max-width: 200px; color: inherit; }
    .ip-file button { border: 0; background: none; padding: 0; color: #64748b; line-height: 1; }
    .btn.ip-save { background: var(--theme-primary); border-color: var(--theme-primary); color: #fff; font-size: 0.78rem; font-weight: 600; padding: 5px 18px; }
    .btn.ip-save:hover, .btn.ip-save:focus, .btn.ip-save:active, .btn.ip-save:disabled { background: var(--theme-primary); border-color: var(--theme-primary); color: #fff; }
    .btn.ip-reset { border: 1px solid #cbd5e1; color: #94a3b8; font-size: 0.72rem; padding: 5px 16px; background: #fff; }
    .ip-scroll { overflow-x: auto; }
    .ip-scroll > div { min-width: 1050px; }
</style>

<form id="ipForm" autocomplete="off" novalidate enctype="multipart/form-data">
    <input type="hidden" name="form_action" value="<?php echo $ipEditMode ? 'update_purchase' : 'save_purchase'; ?>">
    <input type="hidden" name="purchase_id" value="">
    <input type="hidden" name="center_name" value="<?php echo htmlspecialchars($ipCenterName); ?>">

    <div class="ip-head">
        <div class="ip-field">
            <span class="ip-label">Vendor<span class="ip-req">*</span></span>
            <select name="vendor_id" id="ipVendor" class="form-select">
                <option value="">Select Vendor</option>
                <?php foreach ($ipVendors as $v): ?>
                    <option value="<?php echo $v['id']; ?>"><?php echo htmlspecialchars($v['name']); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="ip-field">
            <span class="ip-label">Delivery Date<span class="ip-req">*</span></span>
            <input type="date" name="delivery_date" class="form-control" value="<?php echo date('Y-m-d'); ?>">
        </div>
        <div class="ip-field">
            <span class="ip-label">Bill No</span>
            <input type="text" id="ipBillNo" class="form-control" value="<?php echo $ipEditMode ? '' : htmlspecialchars(next_inventory_purchase_bill_no($conn)); ?>" readonly tabindex="-1">
        </div>
        <div class="ip-field">
            <span class="ip-label">Bill Date<span class="ip-req">*</span></span>
            <input type="date" name="bill_date" class="form-control" value="<?php echo date('Y-m-d'); ?>">
        </div>
    </div>

    <div class="ip-scroll">
        <div>
            <div class="ip-grid ip-cols">
                <div></div>
                <div>Item <a href="<?php echo BASE_URL; ?>/inventory-items" target="_blank" title="Add Inventory Item">[+]</a></div>
                <div>Last Price</div>
                <div>Price<span class="ip-req">*</span></div>
                <div>Qty<span class="ip-req">*</span></div>
                <div>Disc</div>
                <div>Net</div>
                <div>Tax Amount</div>
                <div>Total<span class="ip-req">*</span></div>
                <div>Notes</div>
                <div class="text-end"><button type="button" class="ip-add" id="ipAddRow" title="Add Row"><i class="fa-solid fa-plus"></i></button></div>
            </div>

            <div id="ipRows"></div>

            <div class="ip-grid mb-2">
                <div></div><div></div><div></div><div></div><div></div><div></div><div></div><div></div>
                <div class="ip-field">
                    <span class="ip-label">Others</span>
                    <input type="number" name="others_amount" id="ipOthers" class="form-control" value="0" min="0" step="0.01">
                </div>
                <div class="ip-field">
                    <input type="text" name="others_particulars" class="form-control" placeholder="Particulars" maxlength="255">
                </div>
                <div></div>
            </div>

            <div class="ip-grid ip-totals">
                <div></div><div></div>
                <div id="tLast">0.00</div>
                <div id="tPrice">0.00</div>
                <div id="tQty">0</div>
                <div id="tDisc">0.00</div>
                <div id="tNet">0.00</div>
                <div id="tTax">0.00</div>
                <div id="tTotal" class="fw-semibold">0.00</div>
                <div></div><div></div>
            </div>
        </div>
    </div>

    <div class="ip-field mb-3">
        <input type="text" name="notes" class="form-control" placeholder="Notes">
    </div>

    <div class="ip-upload mb-4">
        <input type="file" id="ipFileInput" class="d-none" multiple accept=".jpg,.jpeg,.png,.webp,.gif,.pdf,.doc,.docx,.xls,.xlsx">
        <button type="button" class="ip-upload-btn" id="ipUploadBtn"><i class="fa-solid fa-arrow-up-from-bracket me-2"></i>Upload your Files</button>
        <div class="ip-upload-hint">Maximum file size allowed is 3 MB</div>
        <div class="ip-files" id="ipFiles"></div>
    </div>

    <div class="text-center mt-4">
        <?php if ($ipEditMode): ?>
            <button type="button" class="btn ip-reset me-3" data-bs-dismiss="modal">CANCEL</button>
            <button type="submit" class="btn ip-save" id="ipSaveBtn">UPDATE</button>
        <?php else: ?>
            <button type="button" class="btn ip-reset me-3" id="ipResetBtn">RESET</button>
            <button type="submit" class="btn ip-save" id="ipSaveBtn">SAVE</button>
        <?php endif; ?>
    </div>
</form>

<template id="ipRowTpl">
    <div class="ip-grid ip-row">
        <div class="ip-no"></div>
        <select name="item_id[]" class="form-select" data-f="item">
            <option value="">Select Inventory Item</option>
            <?php foreach ($ipItems as $it): ?>
                <option value="<?php echo $it['id']; ?>"><?php echo htmlspecialchars($it['name']); ?></option>
            <?php endforeach; ?>
        </select>
        <input type="text" class="form-control" data-f="last" value="0.00" readonly tabindex="-1">
        <input type="number" name="price[]" class="form-control" data-f="price" value="0.00" min="0" step="0.01">
        <input type="number" name="qty[]" class="form-control" data-f="qty" value="1" min="0" step="any">
        <input type="number" name="discount[]" class="form-control" data-f="disc" value="0.00" min="0" step="0.01">
        <input type="text" class="form-control" data-f="net" value="0.00" readonly tabindex="-1">
        <input type="number" name="tax_amount[]" class="form-control" data-f="tax" value="0.00" min="0" step="0.01">
        <input type="text" class="form-control" data-f="total" value="0.00" readonly tabindex="-1">
        <input type="text" name="item_notes[]" class="form-control" placeholder="Notes" maxlength="255">
        <button type="button" class="ip-del" title="Remove"><i class="fa-solid fa-trash"></i></button>
    </div>
</template>

<script>
    (function() {
        const lastPrices = <?php echo json_encode((object)$ipLastPrices); ?>;
        const storeUrl = <?php echo json_encode(BASE_URL . '/inventory-purchase/store.php'); ?>;
        const uploadsUrl = <?php echo json_encode(BASE_URL . '/uploads/inventory_purchases/'); ?>;
        const editMode = <?php echo $ipEditMode ? 'true' : 'false'; ?>;
        const maxFileSize = 3 * 1024 * 1024;
        const form = document.getElementById('ipForm');
        const rowsWrap = document.getElementById('ipRows');
        const tpl = document.getElementById('ipRowTpl');
        const othersEl = document.getElementById('ipOthers');
        const fileInput = document.getElementById('ipFileInput');
        const filesWrap = document.getElementById('ipFiles');
        const saveBtn = document.getElementById('ipSaveBtn');
        const escapeHtml = s => String(s || '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
        const toast = (msg, type) => { if (typeof showToast === 'function') showToast(msg, type); else alert(msg); };
        const num = v => { const n = parseFloat(v); return isFinite(n) ? n : 0; };
        const fmt = n => n.toFixed(2);
        let files = [];
        let keptAttachments = [];

        function addRow() {
            const row = tpl.content.firstElementChild.cloneNode(true);
            rowsWrap.appendChild(row);
            renumber();
            recalc();
            return row;
        }

        function renumber() {
            rowsWrap.querySelectorAll('.ip-row').forEach((row, i) => row.querySelector('.ip-no').textContent = i + 1);
            syncItemOptions();
        }

        function syncItemOptions() {
            const selects = Array.from(rowsWrap.querySelectorAll('[data-f="item"]'));
            const taken = selects.map(s => s.value).filter(Boolean);
            selects.forEach(sel => {
                Array.from(sel.options).forEach(opt => {
                    opt.disabled = opt.value !== '' && opt.value !== sel.value && taken.includes(opt.value);
                });
            });
        }

        function recalc() {
            const t = { last: 0, price: 0, qty: 0, disc: 0, net: 0, tax: 0, total: 0 };
            rowsWrap.querySelectorAll('.ip-row').forEach(row => {
                const f = name => row.querySelector(`[data-f="${name}"]`);
                const price = num(f('price').value), qty = num(f('qty').value), disc = num(f('disc').value), tax = num(f('tax').value);
                const net = Math.max(0, price * qty - disc);
                const total = net + tax;
                f('net').value = fmt(net);
                f('total').value = fmt(total);
                t.last += num(f('last').value);
                t.price += price; t.qty += qty; t.disc += disc; t.net += net; t.tax += tax; t.total += total;
            });
            t.total += num(othersEl.value);
            document.getElementById('tLast').textContent = fmt(t.last);
            document.getElementById('tPrice').textContent = fmt(t.price);
            document.getElementById('tQty').textContent = +t.qty.toFixed(2);
            document.getElementById('tDisc').textContent = fmt(t.disc);
            document.getElementById('tNet').textContent = fmt(t.net);
            document.getElementById('tTax').textContent = fmt(t.tax);
            document.getElementById('tTotal').textContent = fmt(t.total);
        }

        rowsWrap.addEventListener('input', recalc);
        rowsWrap.addEventListener('change', e => {
            if (e.target.dataset.f !== 'item') return;
            const row = e.target.closest('.ip-row');
            const last = lastPrices[e.target.value];
            row.querySelector('[data-f="last"]').value = fmt(num(last));
            const priceEl = row.querySelector('[data-f="price"]');
            if (last !== undefined && num(priceEl.value) === 0) priceEl.value = fmt(num(last));
            syncItemOptions();
            recalc();
        });
        rowsWrap.addEventListener('click', e => {
            if (!e.target.closest('.ip-del')) return;
            e.target.closest('.ip-row').remove();
            if (!rowsWrap.querySelector('.ip-row')) addRow();
            renumber();
            recalc();
        });
        document.getElementById('ipAddRow').addEventListener('click', addRow);
        othersEl.addEventListener('input', recalc);

        function renderFiles() {
            filesWrap.innerHTML = keptAttachments.map((a, i) => `<span class="ip-file"><a href="${uploadsUrl + encodeURIComponent(a.file)}" target="_blank" title="${escapeHtml(a.name || a.file)}">${escapeHtml(a.name || a.file)}</a><button type="button" data-kept="${i}" aria-label="Remove"><i class="fa-solid fa-xmark"></i></button></span>`).join('')
                + files.map((f, i) => `<span class="ip-file"><span title="${escapeHtml(f.name)}">${escapeHtml(f.name)}</span><button type="button" data-idx="${i}" aria-label="Remove"><i class="fa-solid fa-xmark"></i></button></span>`).join('');
        }
        document.getElementById('ipUploadBtn').addEventListener('click', () => fileInput.click());
        fileInput.addEventListener('change', () => {
            Array.from(fileInput.files).forEach(f => {
                if (f.size > maxFileSize) toast(`"${f.name}" is larger than 3 MB.`, 'error');
                else files.push(f);
            });
            fileInput.value = '';
            renderFiles();
        });
        filesWrap.addEventListener('click', e => {
            const btn = e.target.closest('button[data-idx], button[data-kept]');
            if (!btn) return;
            if (btn.dataset.kept !== undefined) keptAttachments.splice(parseInt(btn.dataset.kept, 10), 1);
            else files.splice(parseInt(btn.dataset.idx, 10), 1);
            renderFiles();
        });

        function resetForm() {
            const keepCenter = form.center_name.value;
            const billNoEl = document.getElementById('ipBillNo');
            const keepBillNo = billNoEl.value;
            form.reset();
            form.center_name.value = keepCenter;
            billNoEl.value = keepBillNo;
            rowsWrap.innerHTML = '';
            files = [];
            keptAttachments = [];
            renderFiles();
            addRow();
        }
        if (!editMode) document.getElementById('ipResetBtn').addEventListener('click', resetForm);

        const ensureOption = (sel, value, label) => {
            if (!Array.from(sel.options).some(o => o.value === String(value))) sel.add(new Option(label || ('#' + value), value));
            sel.value = String(value);
        };

        window.ipLoadPurchase = function(p) {
            form.reset();
            rowsWrap.innerHTML = '';
            files = [];
            form.purchase_id.value = p.id;
            document.getElementById('ipBillNo').value = p.bill_no;
            ensureOption(form.vendor_id, p.vendor_id, p.vendor_name);
            form.delivery_date.value = p.delivery_date;
            form.bill_date.value = p.bill_date;
            othersEl.value = fmt(num(p.others_amount));
            form.others_particulars.value = p.others_particulars || '';
            form.notes.value = p.notes || '';
            (p.items || []).forEach(it => {
                const row = addRow();
                const f = name => row.querySelector(`[data-f="${name}"]`);
                ensureOption(f('item'), it.item_id, it.item_name);
                f('last').value = fmt(num(lastPrices[it.item_id]));
                f('price').value = fmt(num(it.price));
                f('qty').value = +num(it.qty).toFixed(2);
                f('disc').value = fmt(num(it.discount));
                f('tax').value = fmt(num(it.tax_amount));
                row.querySelector('[name="item_notes[]"]').value = it.notes || '';
            });
            if (!rowsWrap.querySelector('.ip-row')) addRow();
            keptAttachments = (p.attachments || []).slice();
            renderFiles();
            renumber();
            recalc();
        };

        form.addEventListener('submit', async e => {
            e.preventDefault();
            if (!form.vendor_id.value) return toast('Please select a Vendor.', 'error');
            if (!form.delivery_date.value) return toast('Please select a Delivery Date.', 'error');
            if (!form.bill_date.value) return toast('Please select a Bill Date.', 'error');
            const rows = Array.from(rowsWrap.querySelectorAll('.ip-row'));
            const seenItems = new Set();
            for (let i = 0; i < rows.length; i++) {
                const f = name => rows[i].querySelector(`[data-f="${name}"]`);
                if (!f('item').value) return toast(`Please select an Inventory Item in row ${i + 1}.`, 'error');
                if (seenItems.has(f('item').value)) return toast(`Inventory Item in row ${i + 1} is already selected.`, 'error');
                seenItems.add(f('item').value);
                if (!(num(f('price').value) > 0)) return toast(`Please enter a valid Price in row ${i + 1}.`, 'error');
                if (!(num(f('qty').value) > 0)) return toast(`Please enter a valid Qty in row ${i + 1}.`, 'error');
                if (!(num(f('total').value) > 0)) return toast(`Total must be greater than 0 in row ${i + 1}.`, 'error');
            }

            const fd = new FormData(form);
            files.forEach(f => fd.append('attachments[]', f));
            keptAttachments.forEach(a => fd.append('keep_attachments[]', a.file));
            saveBtn.disabled = true;
            try {
                const res = await fetch(storeUrl, { method: 'POST', body: fd });
                const data = await res.json();
                if (data.status !== 'success') throw new Error(data.message || 'Unable to save purchase.');
                toast(data.message, 'success');
                if (editMode) {
                    document.dispatchEvent(new CustomEvent('ip:saved', { detail: data }));
                    return;
                }
                rows.forEach(row => {
                    const itemId = row.querySelector('[data-f="item"]').value;
                    lastPrices[itemId] = num(row.querySelector('[data-f="price"]').value);
                });
                if (data.next_bill_no) document.getElementById('ipBillNo').value = data.next_bill_no;
                resetForm();
            } catch (err) {
                toast(err.message || 'Unable to save purchase.', 'error');
            } finally {
                saveBtn.disabled = false;
            }
        });

        addRow();
    })();
</script>
