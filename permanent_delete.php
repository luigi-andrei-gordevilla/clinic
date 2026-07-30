<?php
require_once 'config.php';
requireAdmin();

header('Content-Type: application/json');

// SECURITY FIX: Only accept POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method.']);
    exit;
}

// SECURITY FIX: Check for CSRF token
if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
    echo json_encode(['success' => false, 'message' => 'Invalid security token.']);
    exit;
}

$pid = (int)($_POST['patient_id'] ?? 0);
$confirm = $_POST['confirm'] ?? 'no';

if (!$pid) {
    echo json_encode(['success' => false, 'message' => 'Invalid patient ID']);
    exit;
}

if ($confirm !== 'yes') {
    echo json_encode(['success' => false, 'message' => 'Confirmation required']);
    exit;
}

try {
    $patientService = new PatientService();
    $result = $patientService->permanentlyDelete($pid);
    
    if ($result) {
        echo json_encode([
            'success' => true, 
            'message' => 'Patient permanently deleted.'
        ]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Deletion failed']);
    }
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
?>