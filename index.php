<?php
// C:\xampp\htdocs\roots_hospital\index.php
$pageTitle = "Dashboard";
require_once __DIR__ . '/includes/header.php';

// Filter parameter for Birthday / Anniversary tab
$eventTab = isset($_GET['event_tab']) ? clean_input($conn, $_GET['event_tab']) : 'birthday';
$eventDays = isset($_GET['event_days']) ? intval($_GET['event_days']) : 30; // Next 30 days default
$eventDays = isset($_GET['event_days']) ? intval($_GET['event_days']) : 30; // Next 30 days default

// Fetch upcoming birthdays
// MySQL logic: check if birthday falls in the next X days regardless of year
$upcomingBirthdays = [];
$bQuery = "SELECT id, patient_code, name, phone, dob,
           DATE_ADD(dob, INTERVAL (YEAR(CURDATE()) - YEAR(dob)) + IF(DAYOFYEAR(CURDATE()) > DAYOFYEAR(dob), 1, 0) YEAR) AS next_birthday,
           DATEDIFF(DATE_ADD(dob, INTERVAL (YEAR(CURDATE()) - YEAR(dob)) + IF(DAYOFYEAR(CURDATE()) > DAYOFYEAR(dob), 1, 0) YEAR), CURDATE()) AS days_left
           FROM patients 
           WHERE dob IS NOT NULL AND dob != '0000-00-00'
           HAVING days_left >= 0 AND days_left <= $eventDays
           ORDER BY days_left ASC";
$bRes = mysqli_query($conn, $bQuery);
if ($bRes) {
    while ($row = mysqli_fetch_assoc($bRes)) {
        $upcomingBirthdays[] = $row;
    }
}

// Fetch upcoming anniversaries
$upcomingAnniversaries = [];
$aQuery = "SELECT id, patient_code, name, phone, anniversary_date,
           DATE_ADD(anniversary_date, INTERVAL (YEAR(CURDATE()) - YEAR(anniversary_date)) + IF(DAYOFYEAR(CURDATE()) > DAYOFYEAR(anniversary_date), 1, 0) YEAR) AS next_anniversary,
           DATEDIFF(DATE_ADD(anniversary_date, INTERVAL (YEAR(CURDATE()) - YEAR(anniversary_date)) + IF(DAYOFYEAR(CURDATE()) > DAYOFYEAR(anniversary_date), 1, 0) YEAR), CURDATE()) AS days_left
           FROM patients 
           WHERE anniversary_date IS NOT NULL AND anniversary_date != '0000-00-00'
           HAVING days_left >= 0 AND days_left <= $eventDays
           ORDER BY days_left ASC";
$aRes = mysqli_query($conn, $aQuery);
if ($aRes) {
    while ($row = mysqli_fetch_assoc($aRes)) {
        $upcomingAnniversaries[] = $row;
    }
}
?>

<div class="dashboard-container">

    <!-- Section 1: Practice Summary (Graph Area) -->
    <div class="section-card">
        <div class="d-flex justify-content-between align-items-start">
            <div>
                <div class="section-title">Practice Summary</div>
                <div class="section-subtitle">Gross, Discount, Lab expense & Consultation</div>
            </div>
            <div class="d-flex align-items-center gap-2">
                <select class="select-sm-custom">
                    <option>Daily</option>
                    <option>Weekly</option>
                    <option>Monthly</option>
                </select>
                <select class="select-sm-custom">
                    <option>All</option>
                </select>
            </div>
        </div>

        <!-- Legend list -->
        <div class="chart-legend">
            <span class="legend-item"><span class="legend-dot dot-green"></span> Net Amount</span>
            <span class="legend-item"><span class="legend-triangle"></span> Discount</span>
            <span class="legend-item"><span class="legend-dot dot-red"></span> Lab charges</span>
            <span class="legend-item"><span class="legend-dot dot-purple"></span> Dr compensation</span>
            <span class="legend-item"><span class="legend-dot dot-cyan"></span> No. of treatments</span>
        </div>

        <!-- Chart Container -->
        <div class="chart-wrapper mt-2">
            <canvas id="practiceSummaryChart"></canvas>
        </div>
    </div>

    <!-- Section 2: Things that need your attention -->
    <div class="section-card">
        <div class="section-title">Things that need your attention</div>
        
        <div class="section-subtabs mt-2">
            <span class="section-subtab active">Inventory</span>
            <span class="section-subtab">Lab Order</span>
            <span class="section-subtab">Tasks</span>
            <span class="section-subtab">Payment Due</span>
        </div>

        <div class="d-flex align-items-center gap-2 mb-3">
            <span class="status-label">Status:</span>
            <select class="select-sm-custom select-status-width">
                <option>Active</option>
                <option>All</option>
            </select>
        </div>

        <!-- Empty state placeholder exactly like screenshot -->
        <div class="empty-state-box">
            Looks like there's nothing to show here
        </div>
    </div>

    <!-- Section 3: Upcoming Patient's Birthdays & Anniversaries -->
    <div class="section-card">
        <div class="section-title">Upcoming Patient's Birthdays & Anniversaries</div>

        <!-- Tabs: Birthday & Anniversary (Clickable with active state) -->
        <div class="section-subtabs mt-2">
            <a href="<?php echo BASE_URL; ?>/dashboard?event_tab=birthday" class="section-subtab <?php echo ($eventTab !== 'anniversary') ? 'active' : ''; ?>">
                Birthday (<?php echo count($upcomingBirthdays); ?>)
            </a>
            <a href="<?php echo BASE_URL; ?>/dashboard?event_tab=anniversary" class="section-subtab <?php echo ($eventTab === 'anniversary') ? 'active' : ''; ?>">
                Anniversary (<?php echo count($upcomingAnniversaries); ?>)
            </a>
        </div>

        <!-- Filter Row -->
        <form method="GET" action="<?php echo BASE_URL; ?>/dashboard" class="d-flex align-items-center gap-2 mb-3">
            <input type="hidden" name="event_tab" value="<?php echo htmlspecialchars($eventTab); ?>">
            <span class="status-label">Status:</span>
            <select name="event_days" class="select-sm-custom">
                <option value="30" <?php echo $eventDays == 30 ? 'selected' : ''; ?>>Next 30 Days</option>
                <option value="7" <?php echo $eventDays == 7 ? 'selected' : ''; ?>>Next 7 Days</option>
                <option value="90" <?php echo $eventDays == 90 ? 'selected' : ''; ?>>Next 3 Months</option>
            </select>
            <button type="submit" class="action-btn-sm btn-primary-dark">View</button>
            <a href="<?php echo BASE_URL; ?>/dashboard?event_tab=<?php echo htmlspecialchars($eventTab); ?>" class="action-btn-sm text-decoration-none">Reset</a>
        </form>

        <!-- Display Data depending on active tab -->
        <?php if ($eventTab === 'birthday'): ?>
            <?php if (!empty($upcomingBirthdays)): ?>
                <div class="table-responsive">
                    <table class="event-table">
                        <thead>
                            <tr>
                                <th>Patient Name</th>
                                <th>UHID</th>
                                <th>Contact</th>
                                <th>Birthday Date</th>
                                <th>Due In</th>
                                <th class="text-end">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($upcomingBirthdays as $pt): ?>
                                <tr>
                                    <td>
                                        <a href="<?php echo BASE_URL; ?>/patients/view?id=<?php echo $pt['id']; ?>" class="fw-semibold text-dark text-decoration-none">
                                            <i class="fa-solid fa-cake-candles text-primary me-2"></i><?php echo htmlspecialchars($pt['name']); ?>
                                        </a>
                                    </td>
                                    <td><span class="badge bg-light text-secondary border"><?php echo htmlspecialchars(!empty($pt['patient_code']) ? $pt['patient_code'] : '-'); ?></span></td>
                                    <td><span class="text-muted"><?php echo htmlspecialchars($pt['phone']); ?></span></td>
                                    <td><span class="fw-medium text-dark"><?php echo date('d M', strtotime($pt['next_birthday'])); ?></span></td>
                                    <td>
                                        <?php if ($pt['days_left'] == 0): ?>
                                            <span class="event-badge-days event-badge-today"><i class="fa-solid fa-gift me-1"></i> Today!</span>
                                        <?php elseif ($pt['days_left'] == 1): ?>
                                            <span class="event-badge-days">Tomorrow</span>
                                        <?php else: ?>
                                            <span class="event-badge-days">In <?php echo $pt['days_left']; ?> days</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-end">
                                        <a href="https://api.whatsapp.com/send?phone=91<?php echo preg_replace('/[^0-9]/', '', $pt['phone']); ?>&text=Dear%20<?php echo urlencode($pt['name']); ?>,%20Root%20Dental%20wishes%20you%20a%20very%20Happy%20Birthday!%20%F0%9F%8E%82" target="_blank" class="btn btn-sm btn-outline-success py-0 px-2" title="Send WhatsApp Wish">
                                            <i class="fa-brands fa-whatsapp me-1"></i> Wish
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="empty-state-box empty-state-compact">
                    No upcoming birthdays found
                </div>
            <?php endif; ?>

        <?php else: ?>
            <!-- Anniversary Tab -->
            <?php if (!empty($upcomingAnniversaries)): ?>
                <div class="table-responsive">
                    <table class="event-table">
                        <thead>
                            <tr>
                                <th>Patient Name</th>
                                <th>UHID</th>
                                <th>Contact</th>
                                <th>Anniversary Date</th>
                                <th>Due In</th>
                                <th class="text-end">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($upcomingAnniversaries as $pt): ?>
                                <tr>
                                    <td>
                                        <a href="<?php echo BASE_URL; ?>/patients/view?id=<?php echo $pt['id']; ?>" class="fw-semibold text-dark text-decoration-none">
                                            <i class="fa-solid fa-heart text-danger me-2"></i><?php echo htmlspecialchars($pt['name']); ?>
                                        </a>
                                    </td>
                                    <td><span class="badge bg-light text-secondary border"><?php echo htmlspecialchars(!empty($pt['patient_code']) ? $pt['patient_code'] : '-'); ?></span></td>
                                    <td><span class="text-muted"><?php echo htmlspecialchars($pt['phone']); ?></span></td>
                                    <td><span class="fw-medium text-dark"><?php echo date('d M', strtotime($pt['next_anniversary'])); ?></span></td>
                                    <td>
                                        <?php if ($pt['days_left'] == 0): ?>
                                            <span class="event-badge-days event-badge-today"><i class="fa-solid fa-gift me-1"></i> Today!</span>
                                        <?php elseif ($pt['days_left'] == 1): ?>
                                            <span class="event-badge-days">Tomorrow</span>
                                        <?php else: ?>
                                            <span class="event-badge-days">In <?php echo $pt['days_left']; ?> days</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-end">
                                        <a href="https://api.whatsapp.com/send?phone=91<?php echo preg_replace('/[^0-9]/', '', $pt['phone']); ?>&text=Dear%20<?php echo urlencode($pt['name']); ?>,%20Root%20Dental%20wishes%20you%20a%20very%20Happy%20Wedding%20Anniversary!%20%F0%9F%8E%89" target="_blank" class="btn btn-sm btn-outline-success py-0 px-2" title="Send WhatsApp Wish">
                                            <i class="fa-brands fa-whatsapp me-1"></i> Wish
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="empty-state-box empty-state-compact">
                    No upcoming anniversaries found
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>

</div>

<!-- Chart.js CDN for Practice Summary Graph -->
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
    document.addEventListener("DOMContentLoaded", function() {
        const ctx = document.getElementById('practiceSummaryChart');
        if (ctx) {
            new Chart(ctx, {
                type: 'line',
                data: {
                    labels: ['1', '2', '3', '4', '5', '6', '7', '8', '9', '10', '11', '12', '13', '14', '15', '16', '17', '18', '19', '20'],
                    datasets: [
                        {
                            label: 'Net Amount',
                            data: [0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0],
                            borderColor: '#10b981',
                            borderWidth: 1.5,
                            fill: false,
                            tension: 0.1
                        },
                        {
                            label: 'Discount',
                            data: [0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0],
                            borderColor: '#f59e0b',
                            borderWidth: 1.5,
                            fill: false,
                            tension: 0.1
                        }
                    ]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            display: false
                        }
                    },
                    scales: {
                        y: {
                            beginAtZero: true,
                            suggestedMax: 5,
                            ticks: {
                                stepSize: 1,
                                font: { size: 10 }
                            },
                            title: {
                                display: true,
                                text: 'Amount',
                                font: { size: 10 }
                            },
                            grid: {
                                color: '#f1f5f9'
                            }
                        },
                        y1: {
                            position: 'right',
                            beginAtZero: true,
                            suggestedMax: 5,
                            ticks: {
                                stepSize: 1,
                                font: { size: 10 }
                            },
                            title: {
                                display: true,
                                text: 'Treatments',
                                font: { size: 10 }
                            },
                            grid: {
                                drawOnChartArea: false
                            }
                        },
                        x: {
                            grid: {
                                color: '#f8fafc'
                            },
                            ticks: {
                                font: { size: 10 }
                            }
                        }
                    }
                }
            });
        }
    });
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
