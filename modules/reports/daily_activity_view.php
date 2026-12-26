<?php
// Expects the variables from daily_activity_data.php, plus optional $daResetUrl and $daLimit (0 = no limit).
$daResetUrl = $daResetUrl ?? (BASE_URL . '/daily-activity');
$daLimit = intval($daLimit ?? 0);
$daReportUrl = BASE_URL . '/daily-activity?' . http_build_query(['date' => $reportDate, 'doctor_id' => $doctorFilter, 'tab' => $activeTab]);
?>
<style>
    .da-tabs .nav-link { color: #64748b; font-weight: 600; font-size: 0.85rem; border: 0; border-bottom: 2px solid transparent; border-radius: 0; padding: 8px 16px; }
    .da-tabs .nav-link.active { color: var(--theme-primary); border-bottom-color: var(--theme-primary); background: none; }
    .da-tabs .badge { font-size: 0.7rem; }
    .da-pane { display: none; }
    .da-pane.active { display: block; }
    .da-table a { color: var(--theme-primary); font-weight: 500; }
    .da-extra { font-size: 0.72rem; color: #94a3b8; }
    .da-print-header { display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; }
    .da-print-clinic { text-align: right; color: var(--theme-primary); font-size: 0.9rem; }
    .da-print-clinic .da-print-phone { color: #334155; font-weight: 400; }
    @media print {
        @page { size: A4; margin: 10mm; }
        .da-print-clinic, .da-print-clinic * { color: var(--theme-primary) !important; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        .da-print-clinic .da-print-phone { color: #334155 !important; }
    }
</style>

<div class="container-fluid py-3">
    <div class="d-flex align-items-center justify-content-between mb-3">
        <h4 class="mb-0 fw-semibold text-primary">Daily Activity Details</h4>
        <div class="d-flex gap-2 no-print">
            <?php if (can_export_report('summary')): ?>
            <a href="#" id="daExcelBtn" class="export-icon-btn export-excel" title="Export Excel">
                <i class="fa-solid fa-file-excel"></i>
            </a>
            <a href="javascript:void(0);" onclick="printTableAsPDF('.da-printable-area', 'Daily_Activity.pdf', 'Daily Activity Details')" class="export-icon-btn export-print" title="Print">
                <i class="fa-solid fa-print"></i>
            </a>
            <?php endif; ?>
        </div>
    </div>

    <form method="GET" action="" id="daFilterForm" class="card border-0 shadow-sm mb-3 no-print">
        <input type="hidden" name="tab" id="daTabInput" value="<?php echo htmlspecialchars($activeTab); ?>">
        <div class="card-body py-3">
            <div class="row g-2 align-items-end">
                <div class="col-md-2 col-sm-6">
                    <label class="form-label small text-muted mb-1">Date<span class="text-danger">*</span></label>
                    <input type="date" name="date" class="form-control form-control-sm" value="<?php echo htmlspecialchars($reportDate); ?>" required>
                </div>
                <div class="col-md-3 col-sm-6">
                    <label class="form-label small text-muted mb-1">Doctor</label>
                    <select name="doctor_id" class="form-select form-select-sm">
                        <option value="0">All</option>
                        <?php foreach ($doctors as $d): ?>
                            <option value="<?php echo $d['id']; ?>" <?php echo $doctorFilter === $d['id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($d['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2 col-sm-6 d-flex gap-2">
                    <button type="submit" class="btn btn-primary btn-sm px-3">View</button>
                    <a href="<?php echo htmlspecialchars($daResetUrl); ?>" class="btn btn-secondary btn-sm px-3">Reset</a>
                </div>
                <div class="col-md-3 col-sm-6 ms-auto <?php echo $daLimit > 0 ? 'd-flex gap-2' : ''; ?>">
                    <input type="text" id="daSearch" class="form-control form-control-sm" placeholder="Search patient...">
                    <?php if ($daLimit > 0): ?>
                        <a href="<?php echo htmlspecialchars($daReportUrl); ?>" id="daViewReportBtn" class="btn btn-primary btn-sm px-3 text-nowrap">View</a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </form>

    <ul class="nav da-tabs border-bottom mb-2 no-print">
        <li class="nav-item">
            <button type="button" class="nav-link <?php echo $activeTab === 'appointment' ? 'active' : ''; ?>" data-tab="appointment">
                Appointment <span class="badge bg-light text-dark ms-1"><?php echo count($appointments); ?></span>
            </button>
        </li>
        <li class="nav-item">
            <button type="button" class="nav-link <?php echo $activeTab === 'plan' ? 'active' : ''; ?>" data-tab="plan">
                Treatment Plan <span class="badge bg-light text-dark ms-1"><?php echo count($planRows); ?></span>
            </button>
        </li>
        <li class="nav-item">
            <button type="button" class="nav-link <?php echo $activeTab === 'done' ? 'active' : ''; ?>" data-tab="done">
                Treatment Done <span class="badge bg-light text-dark ms-1"><?php echo count($doneRows); ?></span>
            </button>
        </li>
    </ul>

    <div class="printable-area da-printable-area">
    <div class="print-only-title d-none">
        <div class="da-print-header">
            <div>
                <h3>Daily Activity Details - <span id="daPrintTabLabel"><?php echo $tabLabels[$activeTab]; ?></span></h3>
                <div class="small text-muted">
                    Date: <?php echo date('d/m/Y', strtotime($reportDate)); ?>
                    | Doctor: <?php echo htmlspecialchars($doctorFilter > 0 ? ($doctorNames[$doctorFilter] ?? '-') : 'All'); ?>
                </div>
            </div>
            <div class="da-print-clinic">
                <div class="fw-bold"><?php echo htmlspecialchars($clinicTitle); ?></div>
                <?php if ($clinicPhone !== ''): ?>
                    <div class="da-print-phone"><?php echo htmlspecialchars($clinicPhone); ?></div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Appointment -->
    <div class="da-pane <?php echo $activeTab === 'appointment' ? 'active' : ''; ?>" data-pane="appointment">
        <div class="operatory-table-box table-responsive">
            <table class="operatory-table da-table">
                <thead>
                    <tr>
                        <th style="width: 50px;">#</th>
                        <th>PATIENT</th>
                        <th style="width: 16%;">TIME</th>
                        <th>PURPOSE</th>
                        <th style="width: 18%;">DOCTOR</th>
                        <th style="width: 12%;">STATUS</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($appointments)): ?>
                        <tr><td colspan="6" class="text-center text-muted py-4">No appointments found for this date.</td></tr>
                    <?php else: ?>
                        <?php foreach ($daLimit > 0 ? array_slice($appointments, 0, $daLimit) : $appointments as $i => $r): ?>
                            <tr class="da-row" data-name="<?php echo htmlspecialchars(strtolower($r['patient'])); ?>">
                                <td class="da-sr"><?php echo $i + 1; ?></td>
                                <td><a href="<?php echo BASE_URL; ?>/patients/view?id=<?php echo $r['patient_id']; ?>" class="text-decoration-none hover-underline"><?php echo htmlspecialchars($r['patient']); ?></a></td>
                                <td><?php echo htmlspecialchars($r['start'] . ($r['end'] !== '' ? ' - ' . $r['end'] : '')); ?></td>
                                <td><?php echo htmlspecialchars($r['purpose']); ?></td>
                                <td><?php echo htmlspecialchars($r['doctor']); ?></td>
                                <td><span class="badge <?php echo $statusBadges[$r['status']] ?? 'bg-light text-dark'; ?>"><?php echo htmlspecialchars($r['status']); ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
            <div class="operatory-table-footer">Total : <span class="da-count"><?php echo count($appointments); ?></span></div>
        </div>
    </div>

    <?php foreach (['plan' => [$planRows, $planTotal, 'No treatment plans found for this date.'], 'done' => [$doneRows, $doneTotal, 'No treatments done on this date.']] as $paneKey => [$paneRows, $paneTotal, $emptyMsg]): ?>
        <div class="da-pane <?php echo $activeTab === $paneKey ? 'active' : ''; ?>" data-pane="<?php echo $paneKey; ?>">
            <div class="operatory-table-box table-responsive">
                <table class="operatory-table da-table">
                    <thead>
                        <tr>
                            <th style="width: 50px;">#</th>
                            <th>PATIENT</th>
                            <th style="width: 9%;">TIME</th>
                            <th>TREATMENT</th>
                            <th style="width: 10%;">TOOTH</th>
                            <th style="width: 18%;">DOCTOR</th>
                            <th class="text-end" style="width: 12%;">AMOUNT</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($paneRows)): ?>
                            <tr><td colspan="7" class="text-center text-muted py-4"><?php echo $emptyMsg; ?></td></tr>
                        <?php else: ?>
                            <?php foreach ($daLimit > 0 ? array_slice($paneRows, 0, $daLimit) : $paneRows as $i => $r): ?>
                                <tr class="da-row" data-name="<?php echo htmlspecialchars(strtolower($r['patient'])); ?>" data-amount="<?php echo $r['amount']; ?>">
                                    <td class="da-sr"><?php echo $i + 1; ?></td>
                                    <td><a href="<?php echo BASE_URL; ?>/patients/view?id=<?php echo $r['patient_id']; ?>" class="text-decoration-none hover-underline"><?php echo htmlspecialchars($r['patient']); ?></a></td>
                                    <td><?php echo htmlspecialchars($r['time']); ?></td>
                                    <td>
                                        <?php echo htmlspecialchars($r['treatment']); ?>
                                        <?php if ($r['extra'] !== ''): ?>
                                            <div class="da-extra"><?php echo htmlspecialchars($r['extra']); ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td><?php echo $r['tooth'] !== '' ? htmlspecialchars($r['tooth']) : '-'; ?></td>
                                    <td><?php echo htmlspecialchars($r['doctor']); ?></td>
                                    <td class="text-end"><?php echo number_format($r['amount'], 2); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
                <div class="operatory-table-footer d-flex justify-content-between">
                    <span>Total : <span class="da-count"><?php echo count($paneRows); ?></span></span>
                    <span class="fw-semibold">Amount : <span class="da-amount"><?php echo number_format($paneTotal, 2); ?></span></span>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
    </div>
</div>

<script>
    (function() {
        const tabInput = document.getElementById('daTabInput');
        const searchInput = document.getElementById('daSearch');
        const excelBtn = document.getElementById('daExcelBtn');
        const tabLabels = <?php echo json_encode($tabLabels); ?>;
        const baseParams = <?php echo json_encode(['date' => $reportDate, 'doctor_id' => $doctorFilter]); ?>;
        const exportUrl = <?php echo json_encode(BASE_URL . '/daily-activity'); ?>;

        function setTab(tab) {
            document.querySelectorAll('.da-tabs .nav-link').forEach(b => b.classList.toggle('active', b.dataset.tab === tab));
            document.querySelectorAll('.da-pane').forEach(p => p.classList.toggle('active', p.dataset.pane === tab));
            tabInput.value = tab;
            document.getElementById('daPrintTabLabel').textContent = tabLabels[tab] || '';
            const url = new URL(window.location.href);
            url.searchParams.set('tab', tab);
            history.replaceState(null, '', url);
            const viewBtn = document.getElementById('daViewReportBtn');
            if (viewBtn) {
                const reportUrl = new URL(viewBtn.href);
                reportUrl.searchParams.set('tab', tab);
                viewBtn.href = reportUrl.toString();
            }
        }

        document.querySelectorAll('.da-tabs .nav-link').forEach(btn => {
            btn.addEventListener('click', () => setTab(btn.dataset.tab));
        });

        if (excelBtn) excelBtn.addEventListener('click', function(e) {
            e.preventDefault();
            const params = new URLSearchParams(Object.assign({}, baseParams, { tab: tabInput.value, export: 'excel' }));
            window.location.href = exportUrl + '?' + params.toString();
        });

        searchInput.addEventListener('input', function() {
            const q = searchInput.value.trim().toLowerCase();
            document.querySelectorAll('.da-pane').forEach(pane => {
                let count = 0, amount = 0;
                pane.querySelectorAll('tr.da-row').forEach(row => {
                    const show = !q || row.dataset.name.includes(q);
                    row.style.display = show ? '' : 'none';
                    if (show) {
                        count++;
                        row.querySelector('.da-sr').textContent = count;
                        amount += parseFloat(row.dataset.amount || 0);
                    }
                });
                const countEl = pane.querySelector('.da-count');
                const amountEl = pane.querySelector('.da-amount');
                if (countEl) countEl.textContent = count;
                if (amountEl) amountEl.textContent = amount.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            });
        });
    })();
</script>
