<?php
require_once 'config.php';
require_once 'phpqrcode/qrlib.php';

$patient_id = (int)$_GET['id'] ?? 0;
if (!$patient_id) {
    die("Invalid patient ID");
}

$stmt = $pdo->prepare("SELECT fullname FROM patients WHERE patient_id = ?");
$stmt->execute([$patient_id]);
$patient = $stmt->fetch();
if (!$patient) {
    die("Patient not found");
}

// ============================================================
// FIXED: Dynamically generate the URL based on the current server IP
// ============================================================
$protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST']; // Automatically detects 192.168.x.x or localhost

// Build the full public URL to the patient overview page
$url = "$protocol://$host/Clinic-Appointment-System-main/patient_overview.php?patient_id=$patient_id";

// Generate the QR code
QRcode::png($url, false, 'L', 6);
exit;
?>