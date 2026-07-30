<?php
require_once 'config.php';
requireLogin();

if ($_SESSION["user_logged"]["role"] !== "Admin" && $_SESSION["user_logged"]["role"] !== "LabStaff") {
    header("Location: dashboard.php?error=access_denied");
    exit;
}

// Handle AJAX requests
if (isset($_GET['ajax'])) {
    header('Content-Type: application/json');
    $action = $_GET['ajax'] ?? '';

    if ($action === 'update_status') {
        $lab_id = (int)$_GET['lab_id'];
        $status = $_GET['status'] ?? '';
        if (!in_array($status, ['Not Yet Taken', 'Ongoing', 'Completed', 'Cancelled'])) {
            echo json_encode(['success' => false, 'message' => 'Invalid status']);
            exit;
        }
        try {
            $stmt = $pdo->prepare("UPDATE laboratory SET status = ? WHERE lab_id = ?");
            $stmt->execute([$status, $lab_id]);
            echo json_encode(['success' => true]);
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        }
        exit;
    }

    if ($action === 'toggle_payment') {
        $lab_id = (int)$_GET['lab_id'];
        try {
            $stmt = $pdo->prepare("UPDATE laboratory SET payment_status = IF(payment_status = 'Unpaid', 'Paid', 'Unpaid') WHERE lab_id = ?");
            $stmt->execute([$lab_id]);
            $newStatus = $stmt->rowCount() ? ($stmt->fetchColumn() ? 'Paid' : 'Unpaid') : 'Unpaid';
            echo json_encode(['success' => true, 'new_status' => $newStatus]);
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        }
        exit;
    }

    if ($action === 'add_result') {
        $lab_id = (int)$_GET['lab_id'];
        $result = trim($_GET['result'] ?? '');
        if (!$result) {
            echo json_encode(['success' => false, 'message' => 'Result cannot be empty']);
            exit;
        }
        try {
            $pdo->beginTransaction();
            $stmt = $pdo->prepare("UPDATE laboratory SET result = ?, status = 'Completed' WHERE lab_id = ?");
            $stmt->execute([$result, $lab_id]);
            $pdo->commit();
            echo json_encode(['success' => true]);
        } catch (Exception $e) {
            $pdo->rollBack();
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        }
        exit;
    }

    if ($action === 'search') {
        $search = trim($_GET['search'] ?? '');
        $status_filter = $_GET['status'] ?? '';
        $has_appt = isset($_GET['has_appointment']) ? (int)$_GET['has_appointment'] : -1;

        $where = "1=1";
        $params = [];

        if ($search) {
            $like = '%' . $search . '%';
            $where .= " AND (p.fullname LIKE ? OR d.doctor_name LIKE ? OR l.procedure_name LIKE ? OR l.laboratory_type LIKE ? OR l.lab_id = ?)";
            $params[] = $like; $params[] = $like; $params[] = $like; $params[] = $like;
            if (is_numeric($search)) $params[] = (int)$search; else $params[] = -1;
        }

        if ($status_filter) {
            $where .= " AND l.status = ?";
            $params[] = $status_filter;
        }

        if ($has_appt === 1) {
            $where .= " AND l.appointment_id IS NOT NULL";
        } elseif ($has_appt === 0) {
            $where .= " AND l.appointment_id IS NULL";
        }

        $sql = "
            SELECT l.*, p.fullname AS patient_name, d.doctor_name
            FROM laboratory l
            LEFT JOIN patients p ON l.patient_id = p.patient_id
            LEFT JOIN doctors d ON l.doctor_id = d.doctor_id
            WHERE $where
            ORDER BY l.appointment_date DESC, l.appointment_time DESC
        ";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $records = $stmt->fetchAll();
        echo json_encode(['success' => true, 'records' => $records]);
        exit;
    }
}

// Handle bulk update (POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['bulk_update'])) {
    $lab_ids = $_POST['lab_ids'] ?? [];
    $status = $_POST['bulk_status'] ?? '';
    if (!empty($lab_ids) && $status) {
        $placeholders = implode(',', array_fill(0, count($lab_ids), '?'));
        $stmt = $pdo->prepare("UPDATE laboratory SET status = ? WHERE lab_id IN ($placeholders)");
        $stmt->execute(array_merge([$status], $lab_ids));
        $success = "Updated " . count($lab_ids) . " records.";
    }
}

// Initial records for display
$search = trim($_GET['search'] ?? '');
$filter_status = $_GET['status'] ?? '';
$filter_has_appointment = isset($_GET['has_appointment']) ? (int)$_GET['has_appointment'] : -1;

$where = "1=1";
$params = [];

if ($search) {
    $like = '%' . $search . '%';
    $where .= " AND (p.fullname LIKE ? OR d.doctor_name LIKE ? OR l.procedure_name LIKE ? OR l.laboratory_type LIKE ? OR l.lab_id = ?)";
    $params[] = $like; $params[] = $like; $params[] = $like; $params[] = $like;
    if (is_numeric($search)) $params[] = (int)$search; else $params[] = -1;
}
if ($filter_status) {
    $where .= " AND l.status = ?";
    $params[] = $filter_status;
}
if ($filter_has_appointment === 1) {
    $where .= " AND l.appointment_id IS NOT NULL";
} elseif ($filter_has_appointment === 0) {
    $where .= " AND l.appointment_id IS NULL";
}

$sql = "
    SELECT l.*, p.fullname AS patient_name, d.doctor_name
    FROM laboratory l
    LEFT JOIN patients p ON l.patient_id = p.patient_id
    LEFT JOIN doctors d ON l.doctor_id = d.doctor_id
    WHERE $where
    ORDER BY l.appointment_date DESC, l.appointment_time DESC
";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$records = $stmt->fetchAll();

$doctors = $pdo->query("SELECT doctor_id, doctor_name FROM doctors ORDER BY doctor_name")->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Laboratory Records</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link rel="stylesheet" href="assets/style.css">
    <style>
        body { background: #f0f4f8; }
        .card { border-radius: 1.25rem; border: none; box-shadow: 0 4px 16px rgba(0,0,0,0.04); }
        .card-header { background: transparent; border-bottom: 1px solid rgba(0,0,0,0.03); padding: 1.25rem 1.5rem; font-weight: 600; color: #1e4a6e; }
        .badge-status { padding: 0.35rem 0.85rem; border-radius: 2rem; font-weight: 500; font-size: 0.75rem; cursor: pointer; transition: 0.2s; }
        .badge-status:hover { opacity: 0.8; }
        .badge-status.not-yet-taken { background: #FEF3C7; color: #92400E; }
        .badge-status.ongoing { background: #DBEAFE; color: #1E40AF; }
        .badge-status.completed { background: #D1FAE5; color: #065F46; }
        .badge-status.cancelled { background: #FEE2E2; color: #991B1B; }
        .badge-payment { padding: 0.35rem 0.85rem; border-radius: 2rem; font-weight: 500; font-size: 0.75rem; cursor: pointer; transition: 0.2s; }
        .badge-payment.unpaid { background: #FEE2E2; color: #991B1B; }
        .badge-payment.paid { background: #D1FAE5; color: #065F46; }
        .badge-payment:hover { opacity: 0.7; }
        .btn-sm-action { border-radius: 2rem; padding: 0.2rem 0.8rem; font-size: 0.7rem; }
        .status-dropdown { display: inline-block; }
        .status-dropdown select { border-radius: 2rem; padding: 0.15rem 0.6rem; font-size: 0.7rem; border: 1px solid #d1d5db; background: white; cursor: pointer; }
        .status-dropdown select:focus { outline: none; border-color: #2563EB; }
        .btn-primary { background: linear-gradient(135deg, #0EA5E9, #2563EB); border: none; border-radius: 2rem; padding: 0.5rem 1.2rem; font-weight: 600; color: white; box-shadow: 0 4px 12px rgba(37,99,235,0.25); transition: all 0.25s; }
        .btn-primary:hover { transform: translateY(-2px); box-shadow: 0 8px 24px rgba(37,99,235,0.35); color: white; }
        .quick-filters .btn { border-radius: 2rem; padding: 0.25rem 1rem; font-size: 0.8rem; border: 1px solid #e2e8f0; background: white; color: #4a6f8c; transition: 0.2s; }
        .quick-filters .btn.active { background: #2563EB; color: white; border-color: #2563EB; }
        .search-box { position: relative; }
        .search-box .form-control { border-radius: 2rem; padding-left: 2.5rem; border: 2px solid #e2e8f0; }
        .search-box .form-control:focus { border-color: #2563EB; box-shadow: 0 0 0 3px rgba(37,99,235,0.1); }
        .search-box .search-icon { position: absolute; left: 1rem; top: 50%; transform: translateY(-50%); color: #94a3b8; }
        .table th { font-weight: 600; color: #4a6f8c; border-bottom: 2px solid #e2e8f0; }
        .action-btn-group { display: flex; gap: 4px; flex-wrap: wrap; }
        .bulk-bar { background: #e2e8f0; border-radius: 0.75rem; padding: 0.5rem 1rem; display: none; align-items: center; gap: 1rem; margin-bottom: 1rem; }
        .bulk-bar.show { display: flex; }
        .row-selected { background: #DBEAFE !important; }
        .modal-content { border-radius: 1.25rem; }
        .result-textarea { min-height: 120px; }
        .toast-container { position: fixed; bottom: 20px; right: 20px; z-index: 9999; }
    </style>
</head>
<body>
    <?php include 'sidebar.php'; ?>
    <div class="main-content">
        <div class="container-fluid py-4">
            <!-- Header -->
            <div class="d-flex flex-wrap justify-content-between align-items-center pb-3 mb-4 border-bottom">
                <h1 class="h3"><i class="fas fa-flask me-2"></i>Laboratory Records</h1>
                <div>
                    <a href="?export=1&<?= http_build_query($_GET) ?>" class="btn btn-success btn-sm"><i class="fas fa-file-csv me-1"></i>Export CSV</a>
                    <a href="dashboard.php" class="btn btn-outline-primary btn-sm"><i class="fas fa-arrow-left me-1"></i>Back</a>
                </div>
            </div>

            <!-- Search & Filters -->
            <div class="card mb-4">
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-md-8">
                            <div class="search-box">
                                <i class="fas fa-search search-icon"></i>
                                <input type="text" id="smartSearch" class="form-control" placeholder="🔍 Search by patient name, doctor, procedure, or Lab ID..." value="<?= htmlspecialchars($search) ?>">
                            </div>
                            <div class="search-stats mt-1">
                                <span id="resultCount"><?= count($records) ?></span> record(s) found
                                <?php if ($search): ?>
                                    <span class="text-muted">| searching for "<strong><?= htmlspecialchars($search) ?></strong>"</span>
                                    <a href="javascript:void(0)" class="text-danger ms-2" onclick="clearAllFilters()"><i class="fas fa-times"></i> Clear</a>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="quick-filters">
                                <button class="btn <?= !$filter_status ? 'active' : '' ?>" data-status="" onclick="setFilter('status', '')">All</button>
                                <button class="btn <?= $filter_status == 'Not Yet Taken' ? 'active' : '' ?>" data-status="Not Yet Taken" onclick="setFilter('status', 'Not Yet Taken')">Pending</button>
                                <button class="btn <?= $filter_status == 'Ongoing' ? 'active' : '' ?>" data-status="Ongoing" onclick="setFilter('status', 'Ongoing')">Ongoing</button>
                                <button class="btn <?= $filter_status == 'Completed' ? 'active' : '' ?>" data-status="Completed" onclick="setFilter('status', 'Completed')">Completed</button>
                            </div>
                        </div>
                    </div>
                    <div class="filter-toggles mt-2">
                        <div class="form-check form-check-inline">
                            <input class="form-check-input" type="checkbox" id="hasAppt" <?= $filter_has_appointment === 1 ? 'checked' : '' ?> onchange="applyFilters()">
                            <label class="form-check-label" for="hasAppt">Only with Appointment</label>
                        </div>
                        <div class="form-check form-check-inline">
                            <input class="form-check-input" type="checkbox" id="noAppt" <?= $filter_has_appointment === 0 ? 'checked' : '' ?> onchange="applyFilters()">
                            <label class="form-check-label" for="noAppt">Only without Appointment</label>
                        </div>
                        <span id="loadingIndicator" class="text-muted ms-2" style="display:none;"><i class="fas fa-spinner fa-spin"></i> Searching...</span>
                    </div>
                </div>
            </div>

            <!-- Bulk Action Bar -->
            <div class="bulk-bar" id="bulkBar">
                <span class="fw-bold" id="selectedCount">0</span> selected
                <select id="bulkStatus" class="form-select form-select-sm" style="width:150px;">
                    <option value="">Change Status...</option>
                    <option value="Ongoing">Ongoing</option>
                    <option value="Completed">Completed</option>
                    <option value="Cancelled">Cancelled</option>
                </select>
                <button class="btn btn-primary btn-sm" id="bulkUpdateBtn"><i class="fas fa-check"></i> Apply</button>
                <button class="btn btn-secondary btn-sm" id="bulkClearBtn"><i class="fas fa-times"></i> Clear</button>
            </div>

            <!-- Records Table -->
            <div class="card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span><i class="fas fa-list me-2"></i>All Laboratory Records</span>
                    <span class="badge bg-primary rounded-pill" id="recordCount"><?= count($records) ?></span>
                </div>
                <div class="card-body table-responsive">
                    <form method="POST" id="bulkForm">
                        <input type="hidden" name="bulk_update" value="1">
                        <table class="table table-hover align-middle" id="labTable">
                            <thead>
                                <tr>
                                    <th><input type="checkbox" id="selectAll"></th>
                                    <th>ID</th>
                                    <th>Appt ID</th>
                                    <th>Patient</th>
                                    <th>Doctor</th>
                                    <th>Procedure</th>
                                    <th>Date</th>
                                    <th>Status</th>
                                    <th>Payment</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody id="tableBody">
                                <?php if (empty($records)): ?>
                                    <tr><td colspan="10" class="text-center text-muted py-4" id="noRecordsMsg">No laboratory records found.</td></tr>
                                <?php else: ?>
                                    <?php foreach ($records as $r): ?>
                                        <tr id="row-<?= $r['lab_id'] ?>">
                                            <td><input type="checkbox" class="row-checkbox" value="<?= $r['lab_id'] ?>"></td>
                                            <td><?= $r['lab_id'] ?></td>
                                            <td><?= $r['appointment_id'] ?? '—' ?></td>
                                            <td><strong><?= htmlspecialchars($r['patient_name'] ?? '') ?></strong></td>
                                            <td><?= htmlspecialchars($r['doctor_name'] ?? '') ?></td>
                                            <td><?= htmlspecialchars($r['procedure_name'] ?? $r['laboratory_type'] ?? '') ?></td>
                                            <td><?= isset($r['appointment_date']) && $r['appointment_date'] ? date('M j, Y', strtotime($r['appointment_date'])) : '—' ?></td>
                                            <td>
                                                <span class="status-dropdown">
                                                    <select class="form-select form-select-sm status-select" data-lab-id="<?= $r['lab_id'] ?>" style="width:auto; display:inline-block; border-radius:2rem; padding:0.2rem 0.8rem;">
                                                        <option value="Not Yet Taken" <?= ($r['status'] ?? 'Not Yet Taken') == 'Not Yet Taken' ? 'selected' : '' ?>>Not Yet Taken</option>
                                                        <option value="Ongoing" <?= ($r['status'] ?? '') == 'Ongoing' ? 'selected' : '' ?>>Ongoing</option>
                                                        <option value="Completed" <?= ($r['status'] ?? '') == 'Completed' ? 'selected' : '' ?>>Completed</option>
                                                        <option value="Cancelled" <?= ($r['status'] ?? '') == 'Cancelled' ? 'selected' : '' ?>>Cancelled</option>
                                                    </select>
                                                </span>
                                            </td>
                                            <td>
                                                <span class="badge-payment <?= ($r['payment_status'] ?? 'Unpaid') == 'Paid' ? 'paid' : 'unpaid' ?>" data-lab-id="<?= $r['lab_id'] ?>" onclick="togglePayment(<?= $r['lab_id'] ?>, this)">
                                                    <?= ($r['payment_status'] ?? 'Unpaid') ?>
                                                </span>
                                            </td>
                                            <td>
                                                <div class="action-btn-group">
                                                    <button class="btn btn-sm btn-primary" onclick="openResultModal(<?= $r['lab_id'] ?>, '<?= htmlspecialchars($r['patient_name'] ?? '') ?>')" title="Add Result"><i class="fas fa-edit"></i></button>
                                                    <a href="lab_print_request.php?lab_id=<?= $r['lab_id'] ?>" target="_blank" class="btn btn-sm btn-secondary" title="Print Request"><i class="fas fa-print"></i></a>
                                                    <a href="lab_print_report.php?lab_id=<?= $r['lab_id'] ?>" target="_blank" class="btn btn-sm btn-info" title="Print Report"><i class="fas fa-file-medical"></i></a>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <!-- Result Modal -->
    <div class="modal fade" id="resultModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-file-medical me-2"></i>Add Lab Result</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p><strong>Patient:</strong> <span id="resultPatientName"></span></p>
                    <input type="hidden" id="resultLabId">
                    <div class="mb-3">
                        <label class="form-label">Result / Findings</label>
                        <textarea id="resultText" class="form-control result-textarea" rows="4" placeholder="Enter lab result details..."></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-primary" onclick="saveResult()"><i class="fas fa-save me-1"></i>Save & Complete</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Quick Add Modal (optional) -->
    <div class="modal fade" id="quickAddModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-plus-circle me-2"></i>Quick Lab Record</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <form action="lab_process.php" method="POST">
                        <div class="mb-3">
                            <label class="form-label">Patient ID *</label>
                            <input type="number" name="patient_id" id="quick_patient_id" class="form-control" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Patient Name</label>
                            <input type="text" id="quick_patient_name" class="form-control" readonly>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Doctor</label>
                            <select name="doctor_id" class="form-select">
                                <option value="">Select Doctor</option>
                                <?php foreach ($doctors as $d): ?>
                                    <option value="<?= $d['doctor_id'] ?>"><?= htmlspecialchars($d['doctor_name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Procedure *</label>
                            <input type="text" name="laboratory_type" class="form-control" required placeholder="e.g., CBC, X-ray">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Status</label>
                            <select name="status" class="form-select">
                                <option value="Not Yet Taken">Not Yet Taken</option>
                                <option value="Ongoing">Ongoing</option>
                                <option value="Completed">Completed</option>
                            </select>
                        </div>
                        <button type="submit" class="btn btn-primary w-100"><i class="fas fa-save me-1"></i>Add Record</button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <!-- Toast Container -->
    <div class="toast-container" id="toastContainer"></div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // ===== TOAST NOTIFICATION =====
        function showToast(message, type = 'success') {
            const container = document.getElementById('toastContainer');
            const toast = document.createElement('div');
            toast.className = `alert alert-${type} alert-dismissible fade show`;
            toast.style.borderRadius = '1rem';
            toast.style.boxShadow = '0 8px 24px rgba(0,0,0,0.1)';
            toast.innerHTML = `
                <i class="fas ${type === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle'} me-2"></i>
                ${message}
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            `;
            container.appendChild(toast);
            setTimeout(() => { toast.remove(); }, 4000);
        }

        // ===== LIVE SEARCH =====
        let searchTimer = null;
        const searchInput = document.getElementById('smartSearch');
        const tableBody = document.getElementById('tableBody');
        const resultCount = document.getElementById('resultCount');
        const recordCount = document.getElementById('recordCount');
        const loadingIndicator = document.getElementById('loadingIndicator');

        function performLiveSearch() {
            const query = searchInput.value.trim();
            const status = document.querySelector('.quick-filters .btn.active')?.dataset?.status || '';
            const hasAppt = document.getElementById('hasAppt').checked;
            const noAppt = document.getElementById('noAppt').checked;

            loadingIndicator.style.display = 'inline';

            let url = 'laboratory.php?ajax=search&search=' + encodeURIComponent(query);
            if (status) url += '&status=' + encodeURIComponent(status);
            if (hasAppt) url += '&has_appointment=1';
            if (noAppt) url += '&has_appointment=0';

            fetch(url)
                .then(res => res.json())
                .then(data => {
                    loadingIndicator.style.display = 'none';
                    if (data.success) {
                        if (data.records && data.records.length > 0) {
                            let html = '';
                            data.records.forEach(r => {
                                const statusClass = (r.status || 'Not Yet Taken').toLowerCase().replace(' ', '-');
                                const paymentClass = (r.payment_status || 'Unpaid') == 'Paid' ? 'paid' : 'unpaid';
                                html += `
                                    <tr id="row-${r.lab_id}">
                                        <td><input type="checkbox" class="row-checkbox" value="${r.lab_id}"></td>
                                        <td>${r.lab_id}</td>
                                        <td>${r.appointment_id || '—'}</td>
                                        <td><strong>${r.patient_name || ''}</strong></td>
                                        <td>${r.doctor_name || ''}</td>
                                        <td>${r.procedure_name || r.laboratory_type || ''}</td>
                                        <td>${r.appointment_date ? new Date(r.appointment_date).toLocaleDateString('en-US', {month:'short', day:'numeric', year:'numeric'}) : '—'}</td>
                                        <td>
                                            <span class="status-dropdown">
                                                <select class="form-select form-select-sm status-select" data-lab-id="${r.lab_id}" style="width:auto; display:inline-block; border-radius:2rem; padding:0.2rem 0.8rem;">
                                                    <option value="Not Yet Taken" ${(r.status || 'Not Yet Taken') == 'Not Yet Taken' ? 'selected' : ''}>Not Yet Taken</option>
                                                    <option value="Ongoing" ${(r.status || '') == 'Ongoing' ? 'selected' : ''}>Ongoing</option>
                                                    <option value="Completed" ${(r.status || '') == 'Completed' ? 'selected' : ''}>Completed</option>
                                                    <option value="Cancelled" ${(r.status || '') == 'Cancelled' ? 'selected' : ''}>Cancelled</option>
                                                </select>
                                            </span>
                                        </td>
                                        <td>
                                            <span class="badge-payment ${paymentClass}" data-lab-id="${r.lab_id}" onclick="togglePayment(${r.lab_id}, this)">
                                                ${r.payment_status || 'Unpaid'}
                                            </span>
                                        </td>
                                        <td>
                                            <div class="action-btn-group">
                                                <button class="btn btn-sm btn-primary" onclick="openResultModal(${r.lab_id}, '${r.patient_name || ''}')" title="Add Result"><i class="fas fa-edit"></i></button>
                                                <a href="lab_print_request.php?lab_id=${r.lab_id}" target="_blank" class="btn btn-sm btn-secondary" title="Print Request"><i class="fas fa-print"></i></a>
                                                <a href="lab_print_report.php?lab_id=${r.lab_id}" target="_blank" class="btn btn-sm btn-info" title="Print Report"><i class="fas fa-file-medical"></i></a>
                                            </div>
                                        </td>
                                    </tr>
                                `;
                            });
                            tableBody.innerHTML = html;
                            resultCount.textContent = data.records.length;
                            recordCount.textContent = data.records.length;
                            // Re-attach event listeners for status changes
                            attachStatusListeners();
                        } else {
                            tableBody.innerHTML = '<tr><td colspan="10" class="text-center text-muted py-4">No laboratory records found matching your search.</td></tr>';
                            resultCount.textContent = '0';
                            recordCount.textContent = '0';
                        }
                    }
                })
                .catch(err => {
                    loadingIndicator.style.display = 'none';
                    console.error('Search error:', err);
                });
        }

        searchInput?.addEventListener('input', function() {
            clearTimeout(searchTimer);
            searchTimer = setTimeout(() => { performLiveSearch(); }, 300);
        });

        // ===== STATUS DROPDOWN CHANGE =====
        function attachStatusListeners() {
            document.querySelectorAll('.status-select').forEach(select => {
                select.removeEventListener('change', handleStatusChange);
                select.addEventListener('change', handleStatusChange);
            });
        }

        function handleStatusChange(e) {
            const labId = this.dataset.labId;
            const status = this.value;
            fetch(`laboratory.php?ajax=update_status&lab_id=${labId}&status=${encodeURIComponent(status)}`)
                .then(res => res.json())
                .then(data => {
                    if (data.success) {
                        showToast('Status updated to ' + status);
                        // Update the badge color (optional, but we already changed select)
                    } else {
                        showToast('Failed: ' + data.message, 'danger');
                        // Revert select to previous value? We'll reload search.
                        performLiveSearch();
                    }
                })
                .catch(() => showToast('Network error', 'danger'));
        }

        // Initial attach
        attachStatusListeners();

        // ===== TOGGLE PAYMENT =====
        function togglePayment(labId, element) {
            fetch(`laboratory.php?ajax=toggle_payment&lab_id=${labId}`)
                .then(res => res.json())
                .then(data => {
                    if (data.success) {
                        const newStatus = data.new_status || 'Unpaid';
                        element.textContent = newStatus;
                        element.className = 'badge-payment ' + (newStatus == 'Paid' ? 'paid' : 'unpaid');
                        showToast('Payment status updated to ' + newStatus);
                    } else {
                        showToast('Failed: ' + data.message, 'danger');
                    }
                })
                .catch(() => showToast('Network error', 'danger'));
        }

        // ===== RESULT MODAL =====
        function openResultModal(labId, patientName) {
            document.getElementById('resultLabId').value = labId;
            document.getElementById('resultPatientName').textContent = patientName;
            document.getElementById('resultText').value = '';
            new bootstrap.Modal(document.getElementById('resultModal')).show();
        }

        function saveResult() {
            const labId = document.getElementById('resultLabId').value;
            const result = document.getElementById('resultText').value.trim();
            if (!result) {
                showToast('Please enter a result.', 'danger');
                return;
            }
            fetch(`laboratory.php?ajax=add_result&lab_id=${labId}&result=${encodeURIComponent(result)}`)
                .then(res => res.json())
                .then(data => {
                    if (data.success) {
                        bootstrap.Modal.getInstance(document.getElementById('resultModal')).hide();
                        showToast('Result saved and marked as Completed.');
                        performLiveSearch(); // refresh table
                    } else {
                        showToast('Failed: ' + data.message, 'danger');
                    }
                })
                .catch(() => showToast('Network error', 'danger'));
        }

        // ===== FILTER FUNCTIONS =====
        function setFilter(type, value) {
            if (type === 'status') {
                document.querySelectorAll('.quick-filters .btn').forEach(btn => {
                    btn.classList.remove('active');
                    if (btn.dataset.status === value) btn.classList.add('active');
                });
                performLiveSearch();
            }
        }

        function applyFilters() {
            performLiveSearch();
        }

        function clearAllFilters() {
            searchInput.value = '';
            document.querySelectorAll('.quick-filters .btn').forEach(btn => btn.classList.remove('active'));
            document.querySelector('.quick-filters .btn[data-status=""]')?.classList.add('active');
            document.getElementById('hasAppt').checked = false;
            document.getElementById('noAppt').checked = false;
            performLiveSearch();
        }

        document.getElementById('hasAppt')?.addEventListener('change', function() {
            if (this.checked) document.getElementById('noAppt').checked = false;
            applyFilters();
        });
        document.getElementById('noAppt')?.addEventListener('change', function() {
            if (this.checked) document.getElementById('hasAppt').checked = false;
            applyFilters();
        });

        // ===== BULK SELECT =====
        document.getElementById('selectAll')?.addEventListener('change', function() {
            const checked = this.checked;
            document.querySelectorAll('.row-checkbox').forEach(cb => cb.checked = checked);
            updateBulkBar();
        });

        document.querySelectorAll('.row-checkbox').forEach(cb => {
            cb.addEventListener('change', updateBulkBar);
        });

        function updateBulkBar() {
            const checked = document.querySelectorAll('.row-checkbox:checked');
            const count = checked.length;
            const bulkBar = document.getElementById('bulkBar');
            const selectedCount = document.getElementById('selectedCount');
            if (count > 0) {
                bulkBar.classList.add('show');
                selectedCount.textContent = count;
            } else {
                bulkBar.classList.remove('show');
            }
        }

        document.getElementById('bulkUpdateBtn')?.addEventListener('click', function() {
            const checked = document.querySelectorAll('.row-checkbox:checked');
            const status = document.getElementById('bulkStatus').value;
            if (!status) { alert('Please select a status.'); return; }
            if (!checked.length) { alert('No records selected.'); return; }
            if (!confirm('Update ' + checked.length + ' records to "' + status + '"?')) return;
            const ids = Array.from(checked).map(cb => cb.value);
            const form = document.getElementById('bulkForm');
            ids.forEach(id => {
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = 'lab_ids[]';
                input.value = id;
                form.appendChild(input);
            });
            const statusInput = document.createElement('input');
            statusInput.type = 'hidden';
            statusInput.name = 'bulk_status';
            statusInput.value = status;
            form.appendChild(statusInput);
            form.submit();
        });

        document.getElementById('bulkClearBtn')?.addEventListener('click', function() {
            document.querySelectorAll('.row-checkbox').forEach(cb => cb.checked = false);
            updateBulkBar();
        });

        // ===== QUICK ADD PATIENT NAME AUTO-FILL =====
        document.getElementById('quick_patient_id')?.addEventListener('blur', function() {
            const pid = this.value.trim();
            if (pid) {
                fetch(`billing_ajax.php?action=get_patient_info&patient_id=${pid}`)
                    .then(res => res.json())
                    .then(data => {
                        if (data.success) {
                            document.getElementById('quick_patient_name').value = data.data.patient.fullname;
                        } else {
                            document.getElementById('quick_patient_name').value = 'Patient not found';
                        }
                    })
                    .catch(() => document.getElementById('quick_patient_name').value = 'Error');
            } else {
                document.getElementById('quick_patient_name').value = '';
            }
        });

        // ===== KEYBOARD SHORTCUTS =====
        document.addEventListener('keydown', function(e) {
            if ((e.ctrlKey || e.metaKey) && e.key === 'f') {
                e.preventDefault();
                document.getElementById('smartSearch').focus();
            }
            if (e.key === 'Escape') {
                const modal = bootstrap.Modal.getInstance(document.getElementById('resultModal'));
                if (modal) modal.hide();
            }
        });
    </script>
</body>
</html>