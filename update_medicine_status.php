<?php
require_once 'config.php';
requireLogin();

header('Content-Type: application/json');

$id = (int)($_GET['id'] ?? 0);
$status = $_GET['status'] ?? '';

// 🔄 MAP UI INPUT TO DATABASE VALUES
if ($status === 'Dispensed') {
    $status = 'Taken';
} elseif ($status === 'Not Dispensed') {
    $status = 'Not Taken';
}

if (!$id || !in_array($status, ['Not Taken', 'Taken'])) {
    echo json_encode(['success' => false, 'message' => 'Invalid parameters']);
    exit;
}

try {
    $pdo->beginTransaction();
    
    // Update medicine status
    $stmt = $pdo->prepare("UPDATE medicines SET status = ? WHERE medicine_id = ?");
    $stmt->execute([$status, $id]);
    
    // Get patient_id for this medicine
    $stmt = $pdo->prepare("SELECT patient_id FROM medicines WHERE medicine_id = ?");
    $stmt->execute([$id]);
    $patient_id = $stmt->fetchColumn();
    
    // Check if all medicines are taken and labs are complete
    if ($patient_id && $status == 'Taken') {
        $check = checkAppointmentCompletion($patient_id);
        
        if ($check['completed']) {
            // Find the latest pending appointment for this patient and mark it completed
            $stmt = $pdo->prepare("
                UPDATE appointments 
                SET status = 'Completed' 
                WHERE patient_id = ? AND status = 'Pending'
                ORDER BY appointment_date DESC 
                LIMIT 1
            ");
            $stmt->execute([$patient_id]);
            
            // ======= FIXED FOREIGN KEY =======
            // We use the currently logged-in Admin's user_id, not the patient_id
            $current_user_id = $_SESSION['user_logged']['user_id'];
            $url = 'patient_overview.php?patient_id=' . $patient_id;
            
            $stmt = $pdo->prepare("
                INSERT INTO notifications (user_id, type, message, url, is_read, created_at)
                VALUES (?, 'system', 'All tasks completed! Appointment automatically marked as Completed.', ?, 0, NOW())
            ");
            $stmt->execute([$current_user_id, $url]);
        }
    }
    
    $pdo->commit();
    echo json_encode(['success' => true]);
} catch (Exception $e) {
    $pdo->rollBack();
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
?>