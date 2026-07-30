<?php
require_once 'config.php';
requireAdmin();

header('Content-Type: text/csv');
header('Content-Disposition: attachment; filename="billing_export.csv"');

$output = fopen('php://output', 'w');

// UTF-8 BOM for Excel compatibility
fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));

// Headers
fputcsv($output, [
    'Transaction #', 'Patient', 'Doctor', 'Consultation', 'Lab', 
    'Medicine', 'Other', 'Discount', 'Total', 'Paid', 'Balance', 
    'Method', 'Status', 'Date', 'Cashier'
]);

$transactionService = new TransactionService();
$transactions = $transactionService->getTransactions([]);

foreach ($transactions as $txn) {
    $balance = $txn['total_amount'] - $txn['amount_paid'];
    
    // Format date so Excel reads it properly
    $formattedDate = '="' . date('m/d/Y H:i:s', strtotime($txn['transaction_date'])) . '"';
    
    fputcsv($output, [
        $txn['transaction_number'],
        $txn['patient_name'] ?? 'N/A',
        $txn['doctor_name'] ?? 'N/A',
        $txn['consultation_fee'],
        $txn['lab_fee'],
        $txn['medicine_fee'],
        $txn['other_charges'] ?? 0,
        $txn['discount'],
        $txn['total_amount'],
        $txn['amount_paid'],
        $balance,
        $txn['payment_method'] ?? 'Cash',
        $txn['payment_status'],
        $formattedDate, // FIXED: Excel-friendly date
        $txn['cashier_name'] ?? 'N/A'
    ]);
}

fclose($output);
exit;
?>