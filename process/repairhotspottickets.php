<?php
session_start();
error_reporting(0);
include_once(__DIR__ . '/../include/mikhmon_compat.php');

$result = mikhmon_repair_hotspot_ticket_expirations($API, isset($_SESSION['timezone']) ? $_SESSION['timezone'] : 'UTC');
$_SESSION['ticket_repair_result'] = $result;

echo "<script>window.location='./?hotspot=users&profile=all&session=" . $session . "'</script>";
?>
