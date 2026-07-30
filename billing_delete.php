<?php
require_once 'config.php';
requireAdmin();

header('Content-Type: application/json');

$id = (int)($_GET['id'] ?? 0);
if (!$id) {
    echo json_encode(['success' => false, 'message' => 'Invalid ID']);
    exit;
}

$service = new TransactionService();
$result = $service->deleteTransaction($id);

echo json_encode(['success' => $result]);
exit;
?>