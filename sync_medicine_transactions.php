<?php
require_once 'config.php';
requireLogin();

// Only Admin can run this
if ($_SESSION['user_logged']['role'] !== 'Admin') {
    die("Access denied.");
}

// This script will find all patients who have medicines with price > 0
// and ensure they have an unpaid transaction that includes the total medicine fee.

try {
    $pdo->beginTransaction();

    // Get all patients with medicines that have a price, but have no transaction at all
    $patients = $pdo->query("
        SELECT DISTINCT patient_id 
        FROM medicines 
        WHERE price > 0 
        AND patient_id NOT IN (
            SELECT DISTINCT patient_id 
            FROM transactions 
            WHERE deleted_at IS NULL
        )
    ")->fetchAll();

    $count = 0;
    foreach ($patients as $row) {
        $patient_id = $row['patient_id'];
        
        // Calculate total medicine price for this patient
        $med_total = $pdo->prepare("SELECT SUM(price) FROM medicines WHERE patient_id = ?");
        $med_total->execute([$patient_id]);
        $total = (float)$med_total->fetchColumn();

        if ($total > 0) {
            // Check if there's already an unpaid transaction for this patient
            $txn_check = $pdo->prepare("SELECT id FROM transactions WHERE patient_id = ? AND payment_status = 'Unpaid' AND deleted_at IS NULL LIMIT 1");
            $txn_check->execute([$patient_id]);
            $existing = $txn_check->fetch();

            if ($existing) {
                // Update existing unpaid transaction by adding medicine fee
                $update = $pdo->prepare("
                    UPDATE transactions 
                    SET medicine_fee = medicine_fee + ?, 
                        total_amount = total_amount + ? 
                    WHERE id = ?
                ");
                $update->execute([$total, $total, $existing['id']]);
            } else {
                // Create a new transaction for medicine fees only
                $txn_number = 'TRX-MED-SYNC-' . date('Ymd') . '-' . str_pad($patient_id, 4, '0', STR_PAD_LEFT);
                $user_id = $_SESSION['user_logged']['user_id'];
                $insert = $pdo->prepare("
                    INSERT INTO transactions (
                        transaction_number, patient_id, user_id,
                        medicine_fee, total_amount, amount_paid,
                        payment_status, transaction_date
                    ) VALUES (?, ?, ?, ?, ?, 0, 'Unpaid', NOW())
                ");
                $insert->execute([$txn_number, $patient_id, $user_id, $total, $total]);
            }
            $count++;
        }
    }

    $pdo->commit();
    echo "✅ Synced $count patient(s). Medicine fees are now added to their transactions.";
} catch (Exception $e) {
    $pdo->rollBack();
    echo "❌ Error: " . $e->getMessage();
}
?>