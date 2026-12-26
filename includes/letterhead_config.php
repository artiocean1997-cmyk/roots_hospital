<?php
// Outputs the clinic letterhead config and the shared letterhead PDF/print script.
// Include once per page, after config/db.php (needs $conn and BASE_URL).
if (!function_exists('clinic_letterhead_config')) {
    function clinic_letterhead_config($conn)
    {
        static $cfg = null;
        if ($cfg !== null) {
            return $cfg;
        }
        // topMm / bottomMm: space reserved on each letterhead page for its printed header and footer.
        $cfg = ['url' => '', 'topMm' => 45, 'bottomMm' => 30, 'clinicName' => '', 'clinicPhone' => ''];
        $res = $conn ? @mysqli_query($conn, "SELECT * FROM clinic_settings ORDER BY id ASC LIMIT 1") : false;
        if ($res && ($c = mysqli_fetch_assoc($res))) {
            $cfg['clinicName'] = (string)($c['clinic_name'] ?? '');
            $cfg['clinicPhone'] = trim((string)($c['phone'] ?? ''));
            $file = basename((string)($c['letterhead'] ?? ''));
            if ($file !== '' && is_file(__DIR__ . '/../uploads/clinic/' . $file)) {
                $cfg['url'] = BASE_URL . '/uploads/clinic/' . rawurlencode($file);
            }
        }
        return $cfg;
    }
}
$letterheadJsFile = __DIR__ . '/../assets/js/letterhead-pdf.js';
?>
<script>window.CLINIC_LETTERHEAD = <?php echo json_encode(clinic_letterhead_config($conn ?? null)); ?>;</script>
<script src="<?php echo BASE_URL; ?>/assets/js/letterhead-pdf.js?v=<?php echo @filemtime($letterheadJsFile) ?: time(); ?>"></script>
