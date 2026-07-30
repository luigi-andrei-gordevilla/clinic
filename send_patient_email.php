<?php
require_once 'config.php';
requireLogin();
require_once 'config_email.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: dashboard.php");
    exit;
}

$patient_id = (int)$_POST['patient_id'];
$subject = trim($_POST['subject']);
$message = trim($_POST['message']);

if (!$patient_id || empty($subject) || empty($message)) {
    header("Location: patient_overview.php?patient_id=$patient_id&error=All fields are required.");
    exit;
}

// Get patient info
$stmt = $pdo->prepare("SELECT email, fullname, age, gender, contact_number, address FROM patients WHERE patient_id = ?");
$stmt->execute([$patient_id]);
$patient = $stmt->fetch();

if (!$patient || empty($patient['email'])) {
    header("Location: patient_overview.php?patient_id=$patient_id&error=Patient has no email address on file.");
    exit;
}

// ===== FETCH LABORATORY RECORDS =====
$labStmt = $pdo->prepare("
    SELECT l.*, d.doctor_name 
    FROM laboratory l
    LEFT JOIN doctors d ON l.doctor_id = d.doctor_id
    WHERE l.patient_id = ? 
    ORDER BY l.created_at DESC 
    LIMIT 5
");
$labStmt->execute([$patient_id]);
$labRecords = $labStmt->fetchAll();

// ===== FETCH MEDICINES =====
$medStmt = $pdo->prepare("
    SELECT * FROM medicines 
    WHERE patient_id = ? 
    ORDER BY prescription_date DESC 
    LIMIT 5
");
$medStmt->execute([$patient_id]);
$medicines = $medStmt->fetchAll();

// ===== FETCH APPOINTMENTS =====
$apptStmt = $pdo->prepare("
    SELECT a.*, d.doctor_name 
    FROM appointments a
    JOIN doctors d ON a.doctor_id = d.doctor_id
    WHERE a.patient_id = ? AND a.status != 'Cancelled'
    ORDER BY a.appointment_date DESC 
    LIMIT 3
");
$apptStmt->execute([$patient_id]);
$appointments = $apptStmt->fetchAll();

// ===== BUILD THE FULL EMAIL BODY =====
$body = getFullPatientEmail(
    $patient['fullname'],
    $patient['age'],
    $patient['gender'],
    $patient['contact_number'],
    $patient['address'],
    $message,
    $labRecords,
    $medicines,
    $appointments
);

if (sendEmail($patient['email'], $subject, $body)) {
    header("Location: patient_overview.php?patient_id=$patient_id&success=Email sent successfully.");
} else {
    header("Location: patient_overview.php?patient_id=$patient_id&error=Failed to send email. Check your settings.");
}
exit;

// ============================================================
//  EMAIL TEMPLATE WITH LAB, MEDICINE, APPOINTMENT INFO
// ============================================================

function getFullPatientEmail($name, $age, $gender, $contact, $address, $customMessage, $labRecords, $medicines, $appointments) {
    // Build lab table
    $labHtml = '';
    if (!empty($labRecords)) {
        $labHtml .= '<h3 style="margin-top:20px;">🧪 Laboratory Records</h3>';
        $labHtml .= '<table style="width:100%;border-collapse:collapse;margin-bottom:15px;font-size:14px;">';
        $labHtml .= '<tr style="background:#f1f5f9;"><th style="padding:8px;text-align:left;border:1px solid #e2e8f0;">Test</th><th style="padding:8px;text-align:left;border:1px solid #e2e8f0;">Doctor</th><th style="padding:8px;text-align:left;border:1px solid #e2e8f0;">Status</th><th style="padding:8px;text-align:left;border:1px solid #e2e8f0;">Date</th></tr>';
        foreach ($labRecords as $lab) {
            $labHtml .= '<tr>';
            $labHtml .= '<td style="padding:8px;border:1px solid #e2e8f0;">' . htmlspecialchars($lab['laboratory_type'] ?? $lab['procedure_name'] ?? 'N/A') . '</td>';
            $labHtml .= '<td style="padding:8px;border:1px solid #e2e8f0;">' . htmlspecialchars($lab['doctor_name'] ?? 'N/A') . '</td>';
            $labHtml .= '<td style="padding:8px;border:1px solid #e2e8f0;">' . htmlspecialchars($lab['status'] ?? 'N/A') . '</td>';
            $labHtml .= '<td style="padding:8px;border:1px solid #e2e8f0;">' . date('M j, Y', strtotime($lab['created_at'])) . '</td>';
            $labHtml .= '</tr>';
        }
        $labHtml .= '</table>';
    }

    // Build medicine table
    $medHtml = '';
    if (!empty($medicines)) {
        $medHtml .= '<h3 style="margin-top:20px;">💊 Prescribed Medicines</h3>';
        $medHtml .= '<table style="width:100%;border-collapse:collapse;margin-bottom:15px;font-size:14px;">';
        $medHtml .= '<tr style="background:#f1f5f9;"><th style="padding:8px;text-align:left;border:1px solid #e2e8f0;">Medicine</th><th style="padding:8px;text-align:left;border:1px solid #e2e8f0;">Dosage</th><th style="padding:8px;text-align:left;border:1px solid #e2e8f0;">Frequency</th><th style="padding:8px;text-align:left;border:1px solid #e2e8f0;">Status</th></tr>';
        foreach ($medicines as $med) {
            $medHtml .= '<tr>';
            $medHtml .= '<td style="padding:8px;border:1px solid #e2e8f0;">' . htmlspecialchars($med['medicine_name']) . '</td>';
            $medHtml .= '<td style="padding:8px;border:1px solid #e2e8f0;">' . htmlspecialchars($med['dosage'] ?? 'N/A') . '</td>';
            $medHtml .= '<td style="padding:8px;border:1px solid #e2e8f0;">' . htmlspecialchars($med['frequency'] ?? 'N/A') . '</td>';
            $medHtml .= '<td style="padding:8px;border:1px solid #e2e8f0;">' . htmlspecialchars($med['status'] ?? 'Not Taken') . '</td>';
            $medHtml .= '</tr>';
        }
        $medHtml .= '</table>';
    }

    // Build appointments table
    $apptHtml = '';
    if (!empty($appointments)) {
        $apptHtml .= '<h3 style="margin-top:20px;">📅 Recent Appointments</h3>';
        $apptHtml .= '<table style="width:100%;border-collapse:collapse;margin-bottom:15px;font-size:14px;">';
        $apptHtml .= '<tr style="background:#f1f5f9;"><th style="padding:8px;text-align:left;border:1px solid #e2e8f0;">Doctor</th><th style="padding:8px;text-align:left;border:1px solid #e2e8f0;">Date</th><th style="padding:8px;text-align:left;border:1px solid #e2e8f0;">Status</th></tr>';
        foreach ($appointments as $appt) {
            $apptHtml .= '<tr>';
            $apptHtml .= '<td style="padding:8px;border:1px solid #e2e8f0;">' . htmlspecialchars($appt['doctor_name']) . '</td>';
            $apptHtml .= '<td style="padding:8px;border:1px solid #e2e8f0;">' . date('M j, Y g:i A', strtotime($appt['appointment_date'])) . '</td>';
            $apptHtml .= '<td style="padding:8px;border:1px solid #e2e8f0;">' . htmlspecialchars($appt['status']) . '</td>';
            $apptHtml .= '</tr>';
        }
        $apptHtml .= '</table>';
    }

    // Build the full email HTML
    return '
    <!DOCTYPE html>
    <html>
    <head>
        <meta charset="UTF-8">
        <style>
            body { font-family: Arial, sans-serif; line-height: 1.6; }
            .container { max-width: 700px; margin: 0 auto; padding: 20px; background: #ffffff; border-radius: 10px; }
            .header { background: #1e6f9f; color: white; padding: 20px; text-align: center; border-radius: 8px 8px 0 0; }
            .content { background: #f8fafc; padding: 25px; border-radius: 0 0 8px 8px; }
            .patient-info { background: #e8f0fe; padding: 15px; border-radius: 8px; margin-bottom: 15px; }
            .patient-info p { margin: 5px 0; }
            .message-box { background: #ffffff; padding: 15px; border-radius: 8px; border-left: 4px solid #1e6f9f; margin: 15px 0; }
            table { width: 100%; border-collapse: collapse; font-size: 14px; }
            th { background: #e2e8f0; padding: 10px; text-align: left; border: 1px solid #cbd5e1; }
            td { padding: 8px; border: 1px solid #cbd5e1; }
            .footer { text-align: center; margin-top: 25px; color: #6c757d; font-size: 0.9em; border-top: 1px solid #e2e8f0; padding-top: 15px; }
            .badge { display: inline-block; padding: 3px 10px; border-radius: 12px; font-size: 12px; font-weight: bold; }
            .badge-completed { background: #d1fae5; color: #065f46; }
            .badge-pending { background: #fef3c7; color: #92400e; }
            .badge-taken { background: #d1fae5; color: #065f46; }
            .badge-not-taken { background: #fee2e2; color: #991b1b; }
        </style>
    </head>
    <body>
        <div class="container">
            <div class="header">
                <h2>📩 Clinic Message</h2>
            </div>
            <div class="content">
                <!-- Patient Information -->
                <div class="patient-info">
                    <p><strong>Patient:</strong> ' . htmlspecialchars($name) . '</p>
                    <p><strong>Age:</strong> ' . $age . ' | <strong>Gender:</strong> ' . htmlspecialchars($gender) . '</p>
                    <p><strong>Contact:</strong> ' . htmlspecialchars($contact) . '</p>
                    <p><strong>Address:</strong> ' . htmlspecialchars($address) . '</p>
                </div>

                <!-- Custom Message -->
                <div class="message-box">
                    <h3>📋 Message from Clinic</h3>
                    <p>' . nl2br(htmlspecialchars($customMessage)) . '</p>
                </div>

                <!-- Appointments -->
                ' . $apptHtml . '

                <!-- Laboratory Records -->
                ' . $labHtml . '

                <!-- Medicines -->
                ' . $medHtml . '

                <!-- Quick Links -->
                <p style="margin-top:20px;">
                    <a href="http://localhost/Clinic-Appointment-System-main/patient_overview.php?patient_id=' . $patient_id . '" style="background:#1e6f9f;color:white;padding:10px 20px;border-radius:25px;text-decoration:none;display:inline-block;">
                        View Full Medical Record
                    </a>
                </p>

                <hr style="margin:20px 0;border:1px solid #e2e8f0;">
                <p style="font-size:0.9em; color:#6c757d;">
                    This message was sent via the clinic system. Please do not reply to this email directly.
                </p>
            </div>
            <div class="footer">
                <p>© ' . date('Y') . ' Clinic Management System</p>
            </div>
        </div>
    </body>
    </html>
    ';
}
?>