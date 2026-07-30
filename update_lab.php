<?php
require_once 'config.php';
requireLogin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: laboratory.php");
    exit;
}

$lab_id = (int)$_POST['lab_id'];
$patient_id = (int)$_POST['patient_id'];
$doctor_id = !empty($_POST['doctor_id']) ? (int)$_POST['doctor_id'] : null;
$lab_type = trim($_POST['laboratory_type']);
$status = trim($_POST['status']);
$result = trim($_POST['result'] ?? '');

// Basic validation
if (!$lab_id || !$patient_id || !$lab_type || !$status) {
    header("Location: edit_lab.php?id=$lab_id&error=Missing+required+fields");
    exit;
}

try {
    $stmt = $pdo->prepare("UPDATE laboratory SET patient_id = ?, doctor_id = ?, laboratory_type = ?, status = ?, result = ? WHERE lab_id = ?");
    $stmt->execute([$patient_id, $doctor_id, $lab_type, $status, $result, $lab_id]);
    header("Location: laboratory.php?success=updated");
} catch (PDOException $e) {
    error_log("Lab update error: " . $e->getMessage());
    header("Location: edit_lab.php?id=$lab_id&error=Database+error");
}
exit;
?>