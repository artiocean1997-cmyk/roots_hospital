<?php
require 'C:/xampp/htdocs/roots_hospital/config/database.php';
$res = mysqli_query($conn, "SELECT id, name, treatment_category_id FROM appointment_series_templates");
if ($res) {
    while($r = mysqli_fetch_assoc($res)) {
        echo $r['id'] . ' - ' . $r['name'] . ' - cat: ' . $r['treatment_category_id'] . PHP_EOL;
    }
}
$cRes = mysqli_query($conn, "SELECT id, name FROM treatment_categories");
if ($cRes) {
    while($c = mysqli_fetch_assoc($cRes)) {
        echo 'Cat: ' . $c['id'] . ' - ' . $c['name'] . PHP_EOL;
    }
}
unlink(__FILE__);
