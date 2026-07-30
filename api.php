<?php
require_once 'config.php';
requireLogin();

header('Content-Type: application/json');

$action = $_GET['action'] ?? '';

if ($action === 'patient_name') {
    $id = (int)($_GET['id'] ?? 0);
    if ($id) {
        $stmt = $pdo->prepare("SELECT fullname FROM patients WHERE patient_id = ?");
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        echo json_encode(['fullname' => $row['fullname'] ?? '']);
    } else {
        echo json_encode(['fullname' => '']);
    }
    exit;
}

if ($action === 'availability') {
    $doctor_id = (int)($_GET['doctor_id'] ?? 0);
    $date = $_GET['date'] ?? '';
    if (!$doctor_id || !$date) {
        echo json_encode(['available' => false, 'reason' => 'Missing parameters']);
        exit;
    }
    // FIXED: USE EXISTING SERVICE
    $apptService = new AppointmentService();
    $result = $apptService->checkAvailability($doctor_id, $date);
    echo json_encode($result);
    exit;
}

if ($action === 'time_slots') {
    $doctor_id = (int)($_GET['doctor_id'] ?? 0);
    $date = $_GET['date'] ?? '';
    if (!$doctor_id || !$date) {
        echo json_encode([]);
        exit;
    }
    // FIXED: USE EXISTING SERVICE
    $apptService = new AppointmentService();
    $slots = $apptService->getAvailableTimeSlots($doctor_id, $date);
    echo json_encode($slots);
    exit;
}

if ($action === 'appointments_by_date') {
    $date = $_GET['date'] ?? '';
    if (!$date) {
        echo json_encode(['error' => 'Missing date']);
        exit;
    }
    $stmt = $pdo->prepare("
        SELECT a.*, p.fullname AS patient_name, d.doctor_name 
        FROM appointments a
        JOIN patients p ON a.patient_id = p.patient_id
        JOIN doctors d ON a.doctor_id = d.doctor_id
        WHERE DATE(a.appointment_date) = ?
        ORDER BY a.appointment_date ASC
    ");
    $stmt->execute([$date]);
    $rows = $stmt->fetchAll();
    echo json_encode($rows);
    exit;
}

if ($action === 'mark_read') {
    $id = (int)($_GET['id'] ?? 0);
    if ($id) {
        $stmt = $pdo->prepare("UPDATE notifications SET is_read = 1 WHERE id = ?");
        $stmt->execute([$id]);
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['success' => false]);
    }
    exit;
}

if ($action === 'unread_count') {
    $user_id = $_SESSION['user_logged']['user_id'];
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0");
    $stmt->execute([$user_id]);
    echo json_encode(['count' => $stmt->fetchColumn()]);
    exit;
}

echo json_encode(['error' => 'Invalid action']);
exit;
?>