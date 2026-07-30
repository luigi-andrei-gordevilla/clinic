<?php
require_once 'config.php';
requireLogin();

header('Content-Type: application/json');

$id = (int)($_GET['id'] ?? 0);

if (!$id) {
    echo json_encode(['success' => false, 'message' => 'Invalid ID']);
    exit;
}

try {
    $pdo->beginTransaction();

    // 1. Get patient_id from this appointment
    $stmt = $pdo->prepare("SELECT patient_id, appointment_date FROM appointments WHERE appointment_id = ?");
    $stmt->execute([$id]);
    $appt = $stmt->fetch();

    if (!$appt) {
        echo json_encode(['success' => false, 'message' => 'Appointment not found']);
        exit;
    }

    $patient_id = $appt['patient_id'];
    $appt_date = date('Y-m-d', strtotime($appt['appointment_date']));

    // 2. Update the appointment status to Completed
    $stmt = $pdo->prepare("UPDATE appointments SET status = 'Completed' WHERE appointment_id = ? AND status != 'Cancelled'");
    $stmt->execute([$id]);

    // 3. (Optional) Auto-mark lab tests from this appointment as Completed
    $pdo->prepare("
        UPDATE laboratory 
        SET status = 'Completed' 
        WHERE appointment_id = ? AND status != 'Completed'
    ")->execute([$id]);

    // 4. (Optional) Auto-mark medicines prescribed today as Taken
    $pdo->prepare("
        UPDATE medicines 
        SET status = 'Taken' 
        WHERE patient_id = ? AND DATE(prescription_date) = ?
    ")->execute([$patient_id, $appt_date]);

    // 5. Check if all items are now complete
    $check = checkAppointmentCompletion($patient_id);
    if ($check['completed']) {
        // Optionally, mark any other pending appointments as completed
        $pdo->prepare("
            UPDATE appointments 
            SET status = 'Completed' 
            WHERE patient_id = ? AND status = 'Pending' 
            ORDER BY appointment_date DESC LIMIT 1
        ")->execute([$patient_id]);
    }

    $pdo->commit();
    echo json_encode(['success' => true]);
} catch (Exception $e) {
    $pdo->rollBack();
    error_log("Mark appointment done error: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Could not update appointment']);
}
?>