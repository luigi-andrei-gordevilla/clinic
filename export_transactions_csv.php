<?php
require_once 'config.php';
requireAdmin();

header('Content-Type: text/csv');
header('Content-Disposition: attachment; filename="transactions_export.csv"');

$output = fopen('php://output', 'w');
fputcsv($output, ['Transaction #', 'Patient', 'Doctor', 'Total', 'Paid', 'Balance', 'Method', 'Status', 'Date', 'Cashier']);

$service = new TransactionService();
$txns = $service->getTransactions([]);

foreach ($txns as $t) {
    fputcsv($output, [
        $t['transaction_number'],
        $t['patient_name'] ?? 'N/A',
        $t['doctor_name'] ?? 'N/A',
        $t['total_amount'],
        $t['amount_paid'],
        $t['total_amount'] - $t['amount_paid'],
        $t['payment_method'],
        $t['payment_status'],
        '="' . date('m/d/Y H:i:s', strtotime($t['transaction_date'])) . '"',
        $t['cashier_name'] ?? 'N/A'
    ]);
}
fclose($output);
exit;
?>