<?php
require_once __DIR__ . '/includes/header.php';
$q = mysqli_query($conn, "SELECT id, name, visits_json FROM appointment_series_templates");
while ($r = mysqli_fetch_assoc($q)) {
    echo $r['id'] . ': ' . $r['name'] . ' -> ' . $r['visits_json'] . PHP_EOL;
}
unlink(__FILE__);
