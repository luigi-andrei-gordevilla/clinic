<?php
require_once 'config.php';
requireLogin();

$id = (int)($_GET['id'] ?? 0);
if (!$id) {
    header("Location: billing.php?error=invalid_id");
    exit;
}

$transactionService = new TransactionService();
$txn = $transactionService->getTransaction($id);
if (!$txn) {
    header("Location: billing.php?error=not_found");
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Billing #<?= htmlspecialchars($txn['transaction_number']) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link rel="stylesheet" href="assets/style.css">
    <style>
        body { background: #f0f4f8; }
        .card { border-radius: 1rem; box-shadow: 0 2px 8px rgba(0,0,0,0.04); border: none; margin-bottom: 1.5rem; }
        .card-header { background: white; border-bottom: 1px solid #eef2f6; border-radius: 1rem 1rem 0 0 !important; font-weight: 600; color: #1e4a6e; }
        .badge-status { padding: 0.35rem 0.85rem; border-radius: 2rem; font-weight: 500; font-size: 0.85rem; }
        .badge-status.paid { background: #D1FAE5; color: #065F46; }
        .badge-status.partial { background: #FEF3C7; color: #92400E; }
        .badge-status.unpaid { background: #FEE2E2; color: #991B1B; }
        .badge-status.refunded { background: #E5E7EB; color: #6B7280; }
        .info-label { font-weight: 600; color: #4a6f8c; }
    </style>
</head>
<body>
    <?php include 'sidebar.php'; ?>
    <div class="main-content">
        <div class="container py-4">
            <!-- Header -->
            <div class="d-flex flex-wrap justify-content-between align-items-center pb-3 mb-4 border-bottom">
                <h1 class="h3"><i class="fas fa-edit me-2"></i>Edit Billing Details</h1>
                <div>
                    <a href="billing_view.php?id=<?= $id ?>" class="btn btn-outline-primary"><i class="fas fa-arrow-left me-1"></i>Back</a>
                </div>
            </div>

            <div class="row g-4">
                <!-- Left Panel: Billing Info (Read-only) -->
                <div class="col-md-6">
                    <div class="card">
                        <div class="card-header"><i class="fas fa-info-circle me-2"></i>Current Billing Information</div>
                        <div class="card-body">
                            <p><span class="info-label">Transaction #:</span> <?= htmlspecialchars($txn['transaction_number']) ?></p>
                            <p><span class="info-label">Date:</span> <?= date('F j, Y g:i A', strtotime($txn['transaction_date'])) ?></p>
                            <p><span class="info-label">Patient:</span> <?= htmlspecialchars($txn['patient_name'] ?? 'N/A') ?></p>
                            <p><span class="info-label">Doctor:</span> <?= htmlspecialchars($txn['doctor_name'] ?? 'N/A') ?></p>
                            <p><span class="info-label">Current Status:</span> <span class="badge-status <?= strtolower(str_replace(' ', '-', $txn['payment_status'])) ?>"><?= $txn['payment_status'] ?></span></p>
                            <p><span class="info-label">Current Paid:</span> ₱<?= number_format($txn['amount_paid'], 2) ?></p>
                            <p><span class="info-label">Remaining Balance:</span> ₱<?= number_format($txn['total_amount'] - $txn['amount_paid'], 2) ?></p>
                        </div>
                    </div>
                </div>

                <!-- Right Panel: Edit Form -->
                <div class="col-md-6">
                    <div class="card">
                        <div class="card-header"><i class="fas fa-pencil-alt me-2"></i>Edit Payment Details</div>
                        <div class="card-body">
                            <form action="billing_process_edit.php" method="POST">
                                <input type="hidden" name="csrf_token" value="<?= generateCsrfToken() ?>">
                                <input type="hidden" name="id" value="<?= $id ?>">

                                <div class="mb-3">
                                    <label class="form-label">Payment Method *</label>
                                    <select name="payment_method" class="form-select" required>
                                        <option value="Cash" <?= ($txn['payment_method'] == 'Cash') ? 'selected' : '' ?>>Cash</option>
                                        <option value="GCash" <?= ($txn['payment_method'] == 'GCash') ? 'selected' : '' ?>>GCash</option>
                                        <option value="Maya" <?= ($txn['payment_method'] == 'Maya') ? 'selected' : '' ?>>Maya</option>
                                        <option value="Bank Transfer" <?= ($txn['payment_method'] == 'Bank Transfer') ? 'selected' : '' ?>>Bank Transfer</option>
                                    </select>
                                </div>

                                <div class="mb-3">
                                    <label class="form-label">Amount Paid *</label>
                                    <div class="input-group">
                                        <span class="input-group-text">₱</span>
                                        <input type="number" name="amount_paid" class="form-control" step="0.01" min="0" required 
                                               value="<?= number_format($txn['amount_paid'], 2, '.', '') ?>"
                                               max="<?= $txn['total_amount'] ?>">
                                    </div>
                                    <div class="form-text">Max allowed: ₱<?= number_format($txn['total_amount'], 2) ?></div>
                                </div>

                                <div class="mb-3">
                                    <label class="form-label">Reference Number</label>
                                    <input type="text" name="reference_number" class="form-control" value="<?= htmlspecialchars($txn['reference_number'] ?? '') ?>" placeholder="For digital payments">
                                </div>

                                <div class="mb-3">
                                    <label class="form-label">Notes</label>
                                    <textarea name="notes" class="form-control" rows="3"><?= htmlspecialchars($txn['notes'] ?? '') ?></textarea>
                                </div>

                                <div class="d-flex gap-2">
                                    <button type="submit" class="btn btn-primary"><i class="fas fa-save me-1"></i>Save Changes</button>
                                    <a href="billing_view.php?id=<?= $id ?>" class="btn btn-secondary">Cancel</a>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Simple client-side validation to prevent overpayment
        document.querySelector('form').addEventListener('submit', function(e) {
            const amountPaid = parseFloat(document.querySelector('input[name="amount_paid"]').value);
            const totalAmount = parseFloat(document.querySelector('input[name="amount_paid"]').max);
            if (amountPaid > totalAmount) {
                alert('Amount Paid cannot exceed the Total Amount (₱' + totalAmount.toFixed(2) + ').');
                e.preventDefault();
                return false;
            }
            return true;
        });
    </script>
</body>
</html>