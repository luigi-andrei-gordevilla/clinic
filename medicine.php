<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once 'config.php';
requireLogin();

if ($_SESSION["user_logged"]["role"] !== "Admin") {
    header("Location: dashboard.php?error=access_denied");
    exit;
}

$doctors = $pdo->query("SELECT doctor_id, doctor_name, specialization FROM doctors ORDER BY doctor_name")->fetchAll();

// Get filter values from URL
$filter_patient_id = isset($_GET['patient_id']) ? (int)$_GET['patient_id'] : 0;
$filter_doctor_id = isset($_GET['doctor_id']) ? (int)$_GET['doctor_id'] : 0;
$filter_search = trim($_GET['search'] ?? '');

// Build query with filters
$where = "1=1";
$params = [];

if ($filter_patient_id > 0) {
    $where .= " AND m.patient_id = ?";
    $params[] = $filter_patient_id;
}
if ($filter_doctor_id > 0) {
    $where .= " AND m.patient_id IN (SELECT DISTINCT patient_id FROM appointments WHERE doctor_id = ?)";
    $params[] = $filter_doctor_id;
}
if ($filter_search) {
    $searchTerm = '%' . $filter_search . '%';
    $where .= " AND (p.fullname LIKE ? OR m.medicine_name LIKE ?)";
    $params[] = $searchTerm;
    $params[] = $searchTerm;
}

$sql = "
    SELECT m.*, p.fullname, p.patient_id as pid
    FROM medicines m
    JOIN patients p ON m.patient_id = p.patient_id AND p.is_archived = 0
    WHERE $where
    ORDER BY m.medicine_id DESC
";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$medicines = $stmt->fetchAll();

// ===== HANDLE PRESCRIPTION SUBMISSION =====
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_prescription'])) {
    $patient_id = (int)$_POST['patient_id'];
    $doctor_id = (int)$_POST['doctor_id'];
    $selected_meds = $_POST['selected_meds'] ?? [];

    if ($patient_id <= 0) {
        $error = "Please select a valid patient.";
    } elseif (empty($selected_meds)) {
        $error = "No medicines were selected.";
    } else {
        try {
            $pdo->beginTransaction();

            $total_medicine_fee = 0;
            $count = 0;

            // Insert each medicine and accumulate total fee
            foreach ($selected_meds as $med_json) {
                $med = json_decode($med_json, true);
                if (!$med) continue;
                $name = trim($med['name'] ?? '');
                $dosage = trim($med['dosage'] ?? '');
                $frequency = trim($med['frequency'] ?? '');
                $duration = trim($med['duration'] ?? '');
                $price = (float)($med['price'] ?? 0);
                if (empty($name)) continue;

                $stmt2 = $pdo->prepare("
                    INSERT INTO medicines (patient_id, medicine_name, dosage, frequency, duration, status, price)
                    VALUES (?, ?, ?, ?, ?, 'Not Taken', ?)
                ");
                $stmt2->execute([$patient_id, $name, $dosage, $frequency, $duration, $price]);
                $total_medicine_fee += $price;
                $count++;
            }

            if ($count > 0) {
                // ===== CHECK FOR UNPAID TRANSACTION =====
                $txn_stmt = $pdo->prepare("
                    SELECT id, medicine_fee, total_amount 
                    FROM transactions 
                    WHERE patient_id = ? AND payment_status = 'Unpaid' AND deleted_at IS NULL
                    ORDER BY transaction_date DESC 
                    LIMIT 1
                ");
                $txn_stmt->execute([$patient_id]);
                $txn = $txn_stmt->fetch();

                $user_id = $_SESSION['user_logged']['user_id'];

                if ($txn) {
                    // Update existing transaction
                    $new_medicine_fee = $txn['medicine_fee'] + $total_medicine_fee;
                    $new_total = $txn['total_amount'] + $total_medicine_fee;
                    $update_stmt = $pdo->prepare("
                        UPDATE transactions 
                        SET medicine_fee = ?, total_amount = ? 
                        WHERE id = ?
                    ");
                    $update_stmt->execute([$new_medicine_fee, $new_total, $txn['id']]);
                    $success = "$count medicine(s) prescribed. Added ₱" . number_format($total_medicine_fee, 2) . " to existing transaction #" . $txn['id'];
                } else {
                    // Create a new transaction for medicines only
                    $transaction_number = 'TRX-MED-' . date('Ymd') . '-' . str_pad($patient_id, 4, '0', STR_PAD_LEFT) . '-' . time();
                    $insert_stmt = $pdo->prepare("
                        INSERT INTO transactions (
                            transaction_number, patient_id, user_id,
                            medicine_fee, total_amount, amount_paid,
                            payment_status, transaction_date
                        ) VALUES (?, ?, ?, ?, ?, 0, 'Unpaid', NOW())
                    ");
                    $insert_stmt->execute([
                        $transaction_number,
                        $patient_id,
                        $user_id,
                        $total_medicine_fee,
                        $total_medicine_fee
                    ]);
                    $success = "$count medicine(s) prescribed. New transaction created: $transaction_number";
                }

                $pdo->commit();

                // Refresh the list
                $stmt = $pdo->prepare($sql);
                $stmt->execute($params);
                $medicines = $stmt->fetchAll();
            } else {
                $error = "No valid medicines were found.";
            }
        } catch (Exception $e) {
            $pdo->rollBack();
            $error = "Database error: " . $e->getMessage() . " (File: " . $e->getFile() . " Line: " . $e->getLine() . ")";
            error_log("Prescription error: " . $e->getMessage());
        }
    }
}

$filter_patient_name = '';
if ($filter_patient_id > 0) {
    $stmt = $pdo->prepare("SELECT fullname FROM patients WHERE patient_id = ?");
    $stmt->execute([$filter_patient_id]);
    $filter_patient_name = $stmt->fetchColumn() ?: '';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Medicines</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link rel="stylesheet" href="assets/style.css">
    <style>
        body { background: #f0f4f8; }
        .card { border-radius: 1.25rem; border: none; box-shadow: 0 2px 8px rgba(0,0,0,0.04); }
        .card-header { background: white; border-bottom: 1px solid #eef2f6; border-radius: 1.25rem 1.25rem 0 0 !important; font-weight: 600; color: #1e4a6e; padding: 1rem 1.25rem; }
        .btn-primary { background: linear-gradient(135deg, #1e6f9f, #155d85); border: none; border-radius: 2rem; }
        .btn-primary:hover { background: linear-gradient(135deg, #155d85, #0f4a6e); }
        .btn-outline-primary { border-radius: 2rem; }
        .form-label { font-weight: 500; color: #2c5f8a; font-size: 0.9rem; }
        .badge-status { padding: 0.35rem 0.75rem; border-radius: 2rem; font-weight: 500; }
        .badge-status.taken { background: #e0f2e9; color: #1e6f3f; }
        .badge-status.not-taken { background: #f0f0f0; color: #5b7f9c; }
        .btn-sm { border-radius: 2rem; padding: 0.2rem 0.8rem; }
        .medicine-name { font-weight: 500; }
        .dosage-info { font-size: 0.85rem; color: #5b7f9c; }
        #suggestions-panel { display: none; }
        .suggestion-item { padding: 0.4rem 0; border-bottom: 1px solid #f0f2f5; }
        .suggestion-item:last-child { border-bottom: none; }
        .suggestion-item .form-check { margin-bottom: 0; }
        .suggestion-item .form-check-input { margin-top: 0.15rem; }
        .suggestion-item .med-details { font-size: 0.85rem; color: #6b7280; }
        .suggestion-item .med-details span { margin-right: 0.5rem; }
        .custom-container { display: none; margin-top: 0.5rem; }
        .custom-container.show { display: flex; }
        .table th { font-weight: 600; color: #4a6f8c; border-bottom: 2px solid #e2e8f0; }
        .select-all-row { display: flex; gap: 0.5rem; flex-wrap: wrap; align-items: center; margin-top: 0.75rem; }
        .note-text { color: #6c757d; font-size: 0.85rem; font-style: italic; margin-top: 0.5rem; }
        .action-buttons { display: flex; gap: 4px; flex-wrap: wrap; }
        .search-stats { font-size: 0.85rem; color: #6b7280; }
    </style>
</head>
<body>
    <?php include 'sidebar.php'; ?>
    <div class="main-content">
        <div class="container-fluid py-4">
            <div class="d-flex flex-wrap justify-content-between align-items-center pb-3 mb-4 border-bottom">
                <h1 class="h3"><i class="fas fa-pills me-2"></i>Medicines</h1>
                <a href="dashboard.php" class="btn btn-outline-primary"><i class="fas fa-arrow-left me-1"></i>Back to Dashboard</a>
            </div>

            <?php if (isset($success)): ?>
                <div class="alert alert-success">✅ <?= htmlspecialchars($success) ?></div>
            <?php endif; ?>
            <?php if (isset($error)): ?>
                <div class="alert alert-danger">❌ <?= htmlspecialchars($error) ?></div>
            <?php endif; ?>

            <!-- Search Bar -->
            <div class="card mb-4">
                <div class="card-header"><i class="fas fa-search me-2"></i>Search Patient</div>
                <div class="card-body">
                    <div class="row g-3 align-items-end">
                        <div class="col-md-3">
                            <label class="form-label">Patient ID</label>
                            <input type="number" id="filterPatientId" class="form-control" placeholder="Enter Patient ID" value="<?= $filter_patient_id ? $filter_patient_id : '' ?>">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Patient Name</label>
                            <input type="text" id="filterPatientName" class="form-control" readonly value="<?= htmlspecialchars($filter_patient_name) ?>">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Select Doctor (for Prescription)</label>
                            <select id="filterDoctor" class="form-select">
                                <option value="">Select Doctor</option>
                                <?php foreach ($doctors as $d): ?>
                                    <option value="<?= $d['doctor_id'] ?>" data-specialty="<?= htmlspecialchars($d['specialization']) ?>">
                                        <?= htmlspecialchars($d['doctor_name']) ?> (<?= htmlspecialchars($d['specialization']) ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-3 d-flex gap-2">
                            <button class="btn btn-primary w-50" onclick="applyFilters()"><i class="fas fa-search me-1"></i>Search</button>
                            <button class="btn btn-secondary w-50" onclick="clearFilters()"><i class="fas fa-times me-1"></i>Clear</button>
                        </div>
                    </div>
                    <div class="search-stats mt-2">
                        <span id="resultCount"><?= count($medicines) ?></span> record(s) found
                    </div>
                </div>
            </div>

            <!-- Prescribe Form -->
            <div class="card mb-4">
                <div class="card-header"><i class="fas fa-prescription me-2"></i>Prescribe Medicines</div>
                <div class="card-body">
                    <form method="POST" id="prescriptionForm">
                        <input type="hidden" name="save_prescription" value="1">
                        <input type="hidden" name="patient_id" id="prescribe_patient_id" value="">
                        <input type="hidden" name="doctor_id" id="prescribe_doctor_id" value="">

                        <div id="suggestions-panel" class="mt-3">
                            <div class="card bg-light">
                                <div class="card-header bg-white fw-bold d-flex justify-content-between align-items-center">
                                    <span><i class="fas fa-list-ul me-2 text-primary"></i>Suggested Medications</span>
                                    <span id="suggestion-note" class="text-muted small"></span>
                                </div>
                                <div class="card-body">
                                    <div id="suggestion-list">
                                        <p class="text-muted my-2">Please select a Doctor above to load suggested medications.</p>
                                    </div>
                                    <div class="select-all-row mt-3">
                                        <button type="button" class="btn btn-sm btn-outline-primary" id="select-all-meds"><i class="fas fa-check-double me-1"></i>Select All</button>
                                        <button type="button" class="btn btn-sm btn-outline-secondary" id="clear-all-meds"><i class="fas fa-times me-1"></i>Clear All</button>
                                        <span class="mx-2 text-muted">|</span>
                                        <button type="button" class="btn btn-sm btn-secondary" id="add-custom-medicine"><i class="fas fa-plus me-1"></i>Add Custom</button>
                                        <div id="custom-container" class="custom-container">
                                            <div class="input-group input-group-sm" style="width:320px;">
                                                <input type="text" id="custom-medicine-input" class="form-control" placeholder="Medicine name">
                                                <input type="number" id="custom-price-input" class="form-control" placeholder="Price" step="0.01" style="max-width:100px;">
                                                <button class="btn btn-primary" type="button" id="add-custom-btn"><i class="fas fa-plus"></i></button>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="mt-3 text-center">
                                        <button type="submit" class="btn btn-primary" id="save-prescription-btn"><i class="fas fa-save me-1"></i>Save Prescription</button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Medicine Records Table -->
            <div class="card">
                <div class="card-header"><i class="fas fa-table me-2"></i>Medicine Records</div>
                <div class="card-body table-responsive">
                    <table class="table table-hover align-middle" id="medicineTable">
                        <thead>
                            <tr>
                                <th>Patient</th>
                                <th>Medicine</th>
                                <th>Dosage</th>
                                <th>Frequency</th>
                                <th>Duration</th>
                                <th>Price</th>
                                <th>Status</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody id="tableBody">
                            <?php if (empty($medicines)): ?>
                                <tr><td colspan="8" class="text-center text-muted py-4">No medicine records found.</td></tr>
                            <?php else: ?>
                                <?php foreach ($medicines as $m): 
                                    $price = (float)($m['price'] ?? 0);
                                    $status = $m['status'] ?? 'Not Taken';
                                    $statusClass = strtolower(str_replace(' ', '-', $status));
                                    $displayStatus = ($status === 'Taken') ? 'Dispensed' : 'Not Dispensed';
                                ?>
                                    <tr id="row-<?= $m['medicine_id'] ?>">
                                        <td><strong><?= htmlspecialchars($m['fullname'] ?? '') ?></strong></td>
                                        <td><?= htmlspecialchars($m['medicine_name'] ?? '') ?></td>
                                        <td><?= htmlspecialchars($m['dosage'] ?? '') ?></td>
                                        <td><?= htmlspecialchars($m['frequency'] ?? '') ?></td>
                                        <td><?= htmlspecialchars($m['duration'] ?? '') ?></td>
                                        <td>₱<?= number_format($price, 2) ?></td>
                                        <td><span class="badge-status <?= $statusClass ?>" id="status-<?= $m['medicine_id'] ?>"><?= $displayStatus ?></span></td>
                                        <td>
                                            <?php if ($status === 'Not Taken'): ?>
                                                <button class="btn btn-sm btn-success" onclick="markDispensed(<?= $m['medicine_id'] ?>, this)"><i class="fas fa-check me-1"></i>Mark Dispensed</button>
                                            <?php else: ?>
                                                <button class="btn btn-sm btn-secondary" disabled><i class="fas fa-check-circle me-1"></i>Dispensed ✓</button>
                                            <?php endif; ?>
                                            <a href="patient_overview.php?patient_id=<?= $m['patient_id'] ?>" class="btn btn-sm btn-primary" title="View"><i class="fas fa-eye"></i></a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Patient ID lookup
        const filterPatientId = document.getElementById('filterPatientId');
        const filterPatientName = document.getElementById('filterPatientName');
        const filterDoctor = document.getElementById('filterDoctor');

        filterPatientId?.addEventListener('blur', function() {
            const pid = this.value.trim();
            if (pid) {
                fetch(`billing_ajax.php?action=get_patient_info&patient_id=${pid}`)
                    .then(res => res.json())
                    .then(data => {
                        if (data.success) filterPatientName.value = data.data.patient.fullname;
                        else filterPatientName.value = 'Patient not found';
                    })
                    .catch(() => filterPatientName.value = 'Error');
            } else filterPatientName.value = '';
        });

        function applyFilters() {
            const patientId = filterPatientId.value.trim();
            const doctorId = filterDoctor.value;
            const tableBody = document.getElementById('tableBody');
            tableBody.innerHTML = '<tr><td colspan="8" class="text-center py-4"><i class="fas fa-spinner fa-spin me-2"></i> Searching...</td></tr>';
            fetch('medicine_ajax.php?action=filter&' + new URLSearchParams({patient_id: patientId, doctor_id: doctorId}))
                .then(res => res.json())
                .then(data => {
                    if (data.success && data.records) {
                        let html = '';
                        data.records.forEach(m => {
                            const status = m.status || 'Not Taken';
                            const statusClass = status.toLowerCase().replace(' ', '-');
                            const displayStatus = status === 'Taken' ? 'Dispensed' : 'Not Dispensed';
                            const price = parseFloat(m.price || 0);
                            html += `
                                <tr id="row-${m.medicine_id}">
                                    <td><strong>${m.fullname || ''}</strong></td>
                                    <td>${m.medicine_name || ''}</td>
                                    <td>${m.dosage || ''}</td>
                                    <td>${m.frequency || ''}</td>
                                    <td>${m.duration || ''}</td>
                                    <td>₱${price.toFixed(2)}</td>
                                    <td><span class="badge-status ${statusClass}" id="status-${m.medicine_id}">${displayStatus}</span></td>
                                    <td>
                                        ${status === 'Not Taken' ? 
                                            `<button class="btn btn-sm btn-success" onclick="markDispensed(${m.medicine_id}, this)"><i class="fas fa-check me-1"></i>Mark Dispensed</button>` : 
                                            `<button class="btn btn-sm btn-secondary" disabled><i class="fas fa-check-circle me-1"></i>Dispensed ✓</button>`
                                        }
                                        <a href="patient_overview.php?patient_id=${m.patient_id}" class="btn btn-sm btn-primary" title="View"><i class="fas fa-eye"></i></a>
                                    </td>
                                </tr>
                            `;
                        });
                        tableBody.innerHTML = html;
                        document.getElementById('resultCount').textContent = data.records.length;
                    } else {
                        tableBody.innerHTML = '<tr><td colspan="8" class="text-center text-muted py-4">No medicine records found.</td></tr>';
                        document.getElementById('resultCount').textContent = '0';
                    }
                })
                .catch(() => {
                    tableBody.innerHTML = '<tr><td colspan="8" class="text-center text-danger py-4">Error loading records.</td></tr>';
                });
        }

        function clearFilters() {
            filterPatientId.value = '';
            filterPatientName.value = '';
            filterDoctor.value = '';
            document.getElementById('suggestions-panel').style.display = 'none';
            applyFilters();
        }

        // SUGGESTIONS
        const suggestionPanel = document.getElementById('suggestions-panel');
        const suggestionList = document.getElementById('suggestion-list');

        function renderSuggestionItems(items, note) {
            suggestionList.innerHTML = '';
            if (items && items.length) {
                items.forEach((item, index) => {
                    const price = parseFloat(item.price || 0);
                    const div = document.createElement('div');
                    div.className = 'suggestion-item';
                    div.innerHTML = `
                        <div class="form-check">
                            <input class="form-check-input suggestion-checkbox" type="checkbox" name="selected_meds[]" value='${JSON.stringify({name: item.name, dosage: item.dosage || '', frequency: item.frequency || '', duration: item.duration || '', price: price})}' id="med_${index}">
                            <label class="form-check-label" for="med_${index}">
                                <strong>${item.name}</strong>
                                ${item.dosage ? `<span class="med-details">${item.dosage}</span>` : ''}
                                ${item.frequency ? `<span class="med-details">${item.frequency}</span>` : ''}
                                ${item.duration ? `<span class="med-details">${item.duration}</span>` : ''}
                                <span class="badge bg-info">₱${price.toFixed(2)}</span>
                            </label>
                        </div>
                    `;
                    suggestionList.appendChild(div);
                });
            } else {
                suggestionList.innerHTML = '<p class="text-muted my-2">No suggestions for this specialty.</p>';
            }
            document.getElementById('suggestion-note').textContent = note || '';
            suggestionPanel.style.display = 'block';
        }

        filterDoctor.addEventListener('change', function() {
            const specialty = this.options[this.selectedIndex]?.getAttribute('data-specialty');
            if (!specialty) { suggestionPanel.style.display = 'none'; return; }
            fetch(`recommendation_ajax.php?action=get_medications&specialty=${encodeURIComponent(specialty)}`)
                .then(res => res.json())
                .then(data => {
                    if (data.success) renderSuggestionItems(data.medications, data.note);
                    else suggestionPanel.style.display = 'none';
                })
                .catch(() => suggestionPanel.style.display = 'none');
        });

        document.getElementById('select-all-meds').addEventListener('click', () => document.querySelectorAll('.suggestion-checkbox').forEach(cb => cb.checked = true));
        document.getElementById('clear-all-meds').addEventListener('click', () => document.querySelectorAll('.suggestion-checkbox').forEach(cb => cb.checked = false));

        document.getElementById('add-custom-medicine').addEventListener('click', function() {
            document.getElementById('custom-container').classList.toggle('show');
        });

        document.getElementById('add-custom-btn').addEventListener('click', function() {
            const nameInput = document.getElementById('custom-medicine-input');
            const priceInput = document.getElementById('custom-price-input');
            const name = nameInput.value.trim();
            const price = parseFloat(priceInput.value) || 0;
            if (!name) return alert('Please enter a medicine name.');
            const div = document.createElement('div');
            div.className = 'suggestion-item';
            const id = 'custom_' + Date.now();
            div.innerHTML = `
                <div class="form-check">
                    <input class="form-check-input suggestion-checkbox" type="checkbox" name="selected_meds[]" value='${JSON.stringify({name: name, dosage: '', frequency: '', duration: '', price: price})}' id="${id}" checked>
                    <label class="form-check-label" for="${id}">
                        <strong>${name}</strong>
                        <span class="med-details"><span class="text-muted">(Custom)</span></span>
                        <span class="badge bg-info">₱${price.toFixed(2)}</span>
                    </label>
                </div>
                <button type="button" class="btn btn-sm btn-danger remove-custom" style="float:right;"><i class="fas fa-times"></i></button>
            `;
            suggestionList.appendChild(div);
            div.querySelector('.remove-custom').addEventListener('click', () => div.remove());
            nameInput.value = '';
            priceInput.value = '';
            document.getElementById('custom-container').classList.remove('show');
        });

        // SAVE PRESCRIPTION
        document.getElementById('prescriptionForm').addEventListener('submit', function(e) {
            const patientId = filterPatientId.value.trim();
            const doctorId = filterDoctor.value;
            const checkboxes = document.querySelectorAll('.suggestion-checkbox:checked');
            if (!patientId) {
                e.preventDefault();
                alert('Please search and select a Patient ID first.');
                return false;
            }
            if (!checkboxes.length) {
                e.preventDefault();
                alert('Please select at least one medication.');
                return false;
            }
            document.getElementById('prescribe_patient_id').value = patientId;
            document.getElementById('prescribe_doctor_id').value = doctorId;
            return true;
        });

        // MARK DISPENSED
        function markDispensed(id, btn) {
            if (!confirm('Mark this medicine as Dispensed?')) return;
            fetch(`update_medicine_status.php?id=${id}&status=Dispensed`)
                .then(res => res.json())
                .then(data => {
                    if (data.success) {
                        const row = btn.closest('tr');
                        const badge = row.querySelector('.badge-status');
                        badge.textContent = 'Dispensed';
                        badge.className = 'badge-status taken';
                        btn.outerHTML = '<button class="btn btn-sm btn-secondary" disabled><i class="fas fa-check-circle me-1"></i> Dispensed ✓</button>';
                    } else alert('Failed: ' + data.message);
                })
                .catch(() => alert('Network error.'));
        }
    </script>
</body>
</html>