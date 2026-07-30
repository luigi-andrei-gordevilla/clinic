<?php
require_once 'config.php';
requireLogin();
require_once 'config_email.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: dashboard.php");
    exit;
}

if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
    header("Location: dashboard.php?error=invalid_request");
    exit;
}

$patient_id = (int)$_POST['patient_id'];
$doctor_id = (int)$_POST['doctor_id'];
$appointment_datetime = $_POST['appointment_datetime'] ?? '';
$lab_required = $_POST['laboratory_required'] ?? 'No';
$lab_tests = $_POST['lab_tests'] ?? '';
$lab_fee_total = (float)($_POST['lab_fee_total'] ?? 0);

// Parse lab tests (from hidden field or array)
$selected_tests = [];
if (!empty($_POST['lab_tests_array'])) {
    $selected_tests = json_decode($_POST['lab_tests_array'], true);
} elseif (!empty($lab_tests) && is_string($lab_tests)) {
    $selected_tests = array_map('trim', explode(',', $lab_tests));
} elseif (isset($_POST['lab_tests']) && is_array($_POST['lab_tests'])) {
    $selected_tests = $_POST['lab_tests'];
}

// Define standard test fees (can be moved to settings)
$test_fees = [
    'Complete Blood Count (CBC)' => 500,
    'Urinalysis' => 300,
    'Blood Chemistry' => 800,
    'Fasting Blood Sugar (FBS)' => 400,
    'Lipid Profile' => 600,
];

// Validation
if (!$patient_id || !$doctor_id || empty($appointment_datetime)) {
    header("Location: dashboard.php?error=missing_fields");
    exit;
}

$timestamp = strtotime($appointment_datetime);
if ($timestamp === false) {
    header("Location: dashboard.php?error=invalid_datetime");
    exit;
}
$datetime = date('Y-m-d H:i:s', $timestamp);

try {
    $pdo->beginTransaction();

    // 1. Insert appointment
    $stmt = $pdo->prepare("
        INSERT INTO appointments 
        (patient_id, doctor_id, appointment_date, status, lab_required, lab_tests, lab_fee_total)
        VALUES (?, ?, ?, 'Pending', ?, ?, ?)
    ");
    $lab_tests_string = is_array($selected_tests) ? implode(', ', $selected_tests) : $lab_tests;
    $stmt->execute([$patient_id, $doctor_id, $datetime, $lab_required, $lab_tests_string, $lab_fee_total]);
    $appointment_id = $pdo->lastInsertId();

    // 2. If lab required, insert each test into laboratory
    if ($lab_required === 'Yes' && !empty($selected_tests)) {
        $lab_stmt = $pdo->prepare("
            INSERT INTO laboratory (
                patient_id, doctor_id, appointment_id,
                procedure_name, procedure_fee,
                appointment_date, appointment_time,
                status
            ) VALUES (?, ?, ?, ?, ?, ?, ?, 'Not Yet Taken')
        ");

        $date = date('Y-m-d', $timestamp);
        $time = date('H:i:s', $timestamp);

        foreach ($selected_tests as $test_name) {
            $fee = $test_fees[$test_name] ?? 0;
            $lab_stmt->execute([
                $patient_id,
                $doctor_id,
                $appointment_id,
                $test_name,
                $fee,
                $date,
                $time
            ]);
        }
    }

    // 3. Create transaction (billing) record
    $consultation_fee = 500.00; // Default consultation fee – can be fetched from settings
    $total = $consultation_fee + $lab_fee_total;
    $user_id = $_SESSION['user_logged']['user_id'];
    $transaction_number = 'TRX-' . date('Ymd') . '-' . str_pad($appointment_id, 4, '0', STR_PAD_LEFT);

    $txn_stmt = $pdo->prepare("
        INSERT INTO transactions (
            transaction_number, patient_id, doctor_id, appointment_id, user_id,
            consultation_fee, lab_fee, total_amount, amount_paid,
            payment_status, transaction_date
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0, 'Unpaid', NOW())
    ");
    $txn_stmt->execute([
        $transaction_number,
        $patient_id,
        $doctor_id,
        $appointment_id,
        $user_id,
        $consultation_fee,
        $lab_fee_total,
        $total
    ]);

    // 4. Send email confirmation (unchanged)
    $stmt = $pdo->prepare("
        SELECT p.email, p.fullname, d.doctor_name 
        FROM patients p, doctors d 
        WHERE p.patient_id = ? AND d.doctor_id = ?
    ");
    $stmt->execute([$patient_id, $doctor_id]);
    $patient = $stmt->fetch();

    if ($patient && !empty($patient['email'])) {
        $subject = "Appointment Confirmation #APT-" . $appointment_id;
        $date_formatted = date('F j, Y', $timestamp);
        $time_formatted = date('g:i A', $timestamp);
        $body = getAppointmentConfirmationEmail(
            $patient['fullname'],
            $patient['doctor_name'],
            $date_formatted,
            $time_formatted,
            $appointment_id
        );
        sendEmail($patient['email'], $subject, $body);
    }

    $pdo->commit();
    header("Location: dashboard.php?success=appointment_created");
} catch (Exception $e) {
    $pdo->rollBack();
    error_log("Appointment error: " . $e->getMessage());
    header("Location: dashboard.php?error=appointment_failed");
}
exit;
?>