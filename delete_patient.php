<?php
require_once 'config.php';
requireAdmin();

header('Content-Type: application/json');

$pid = (int)($_GET['patient_id'] ?? 0);
if (!$pid) {
    echo json_encode(['success' => false, 'message' => 'Invalid patient ID']);
    exit;
}

try {
    $patientService = new PatientService();
    $patient = $patientService->getById($pid);
    
    if (!$patient) {
        echo json_encode(['success' => false, 'message' => 'Patient not found']);
        exit;
    }
    
    // Soft delete – archive the patient
    $result = $patientService->archive($pid);
    
    if ($result) {
        echo json_encode([
            'success' => true, 
            'message' => 'Patient archived successfully.',
            'archived' => true
        ]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Archive failed']);
    }
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
?>