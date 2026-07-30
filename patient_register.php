<?php
require_once 'config.php';
requireLogin();

// Helper validations
function validateNamePart($part, $fieldName) {
    if (empty($part)) return "$fieldName is required.";
    if (!preg_match('/^[\p{L}\s\-]+$/u', $part)) {
        return "$fieldName must contain only letters, spaces, and hyphens.";
    }
    return true;
}

function validateAge($age) {
    if (!is_numeric($age) || $age < 0 || $age > 150) {
        return "Age must be a number between 0 and 150.";
    }
    return true;
}

function validateContact($contact) {
    // Remove all non-digit characters
    $digits = preg_replace('/\D/', '', $contact);
    // Must be exactly 10 digits
    if (strlen($digits) !== 10) {
        return "Contact number must be exactly 10 digits (e.g., 9123456789).";
    }
    // Must start with 9
    if ($digits[0] !== '9') {
        return "Contact number must start with 9.";
    }
    return true;
}

function validateEmail($email) {
    if (!empty($email) && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return "Invalid email address.";
    }
    return true;
}

// Preserve submitted data for re-population
$submitted = [
    'first_name' => '',
    'middle_name' => '',
    'last_name' => '',
    'suffix' => '',
    'age' => '',
    'gender' => '',
    'address' => '',
    'contact_number' => '',
    'email' => '',
    'civil_status' => '',
    'citizenship' => '',
    'place_of_birth' => '',
];
$error_msg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Capture all submitted data
    $submitted = [
        'first_name' => trim($_POST['first_name'] ?? ''),
        'middle_name' => trim($_POST['middle_name'] ?? ''),
        'last_name' => trim($_POST['last_name'] ?? ''),
        'suffix' => trim($_POST['suffix'] ?? ''),
        'age' => trim($_POST['age'] ?? ''),
        'gender' => sanitize($_POST['gender'] ?? ''),
        'address' => sanitize($_POST['address'] ?? ''),
        'contact_number' => trim($_POST['contact_number'] ?? ''),
        'email' => trim($_POST['email'] ?? ''),
        'civil_status' => sanitize($_POST['civil_status'] ?? ''),
        'citizenship' => sanitize($_POST['citizenship'] ?? ''),
        'place_of_birth' => sanitize($_POST['place_of_birth'] ?? ''),
    ];
    $terms = isset($_POST['terms']) ? true : false;

    $errors = [];
    $fnCheck = validateNamePart($submitted['first_name'], 'First Name');
    if ($fnCheck !== true) $errors[] = $fnCheck;
    $lnCheck = validateNamePart($submitted['last_name'], 'Last Name');
    if ($lnCheck !== true) $errors[] = $lnCheck;
    if ($submitted['middle_name'] && !preg_match('/^[\p{L}\s\-]+$/u', $submitted['middle_name'])) {
        $errors[] = "Middle Name must contain only letters, spaces, and hyphens.";
    }
    if ($submitted['suffix'] && !preg_match('/^[A-Za-z\.\s]+$/', $submitted['suffix'])) {
        $errors[] = "Suffix must contain only letters, dots, and spaces.";
    }
    $ageCheck = validateAge($submitted['age']);
    if ($ageCheck !== true) $errors[] = $ageCheck;
    $contactCheck = validateContact($submitted['contact_number']);
    if ($contactCheck !== true) $errors[] = $contactCheck;
    $emailCheck = validateEmail($submitted['email']);
    if ($emailCheck !== true) $errors[] = $emailCheck;
    if (!$terms) $errors[] = "You must agree to the terms and conditions.";
    if (empty($submitted['gender'])) $errors[] = "Gender is required.";
    if (empty($submitted['address'])) $errors[] = "Address is required.";

    if (empty($errors)) {
        // Clean contact - only digits
        $contact_clean = preg_replace('/\D/', '', $submitted['contact_number']);
        
        // Build full name
        $fullname = $submitted['first_name'];
        if ($submitted['middle_name']) $fullname .= ' ' . $submitted['middle_name'];
        $fullname .= ' ' . $submitted['last_name'];
        if ($submitted['suffix']) $fullname .= ' ' . $submitted['suffix'];

        try {
            $pdo->beginTransaction();
            $stmt = $pdo->prepare("
                INSERT INTO patients (fullname, first_name, middle_name, last_name, suffix, age, gender, address, contact_number, email, civil_status, citizenship, place_of_birth) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([
                $fullname, $submitted['first_name'], $submitted['middle_name'], $submitted['last_name'], $submitted['suffix'],
                $submitted['age'], $submitted['gender'], $submitted['address'], $contact_clean,
                $submitted['email'], $submitted['civil_status'], $submitted['citizenship'], $submitted['place_of_birth']
            ]);
            $patient_id = $pdo->lastInsertId();
            $stmt2 = $pdo->prepare("INSERT INTO payments (patient_id, consultation_fee, laboratory_fee, amount_paid, total_amount) VALUES (?, 0, 0, 0, 0)");
            $stmt2->execute([$patient_id]);
            $pdo->commit();
            header("Location: dashboard.php?success=Patient registered successfully");
            exit;
        } catch (PDOException $e) {
            $pdo->rollBack();
            $error_msg = "Database error: " . $e->getMessage();
        }
    } else {
        $error_msg = implode("<br>", $errors);
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Register Patient</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link rel="stylesheet" href="assets/style.css">
    <style>
        body { background: #f0f4f8; }
        .card { border-radius: 1rem; border: none; }
        .form-label { font-weight: 500; color: #2c5f8a; }
        .btn-primary { background: #1e6f9f; border-color: #1e6f9f; border-radius: 2rem; }
        .btn-primary:hover { background: #155d85; }
        .form-text { font-size: 0.8rem; color: #6c757d; }
    </style>
</head>
<body>
    <?php include 'sidebar.php'; ?>
    <div class="main-content">
        <div class="container py-4">
            <header class="d-flex flex-wrap justify-content-between align-items-center pb-3 mb-4 border-bottom">
                <h1 class="h3"><i class="fas fa-user-plus me-2"></i>Register Patient</h1>
                <a href="dashboard.php" class="btn btn-outline-primary">← Back</a>
            </header>
            <div class="row justify-content-center">
                <div class="col-md-8 col-lg-6">
                    <div class="card shadow-sm">
                        <div class="card-body">
                            <?php if ($error_msg): ?>
                                <div class="alert alert-danger"><?= $error_msg ?></div>
                            <?php endif; ?>
                            <form method="POST" id="registerForm">
                                <div class="row">
                                    <div class="col-md-4 mb-3">
                                        <label class="form-label">First Name *</label>
                                        <input type="text" name="first_name" class="form-control" required pattern="[\p{L}\s\-]+" title="Only letters, spaces, and hyphens allowed." value="<?= htmlspecialchars($submitted['first_name']) ?>">
                                    </div>
                                    <div class="col-md-4 mb-3">
                                        <label class="form-label">Middle Name</label>
                                        <input type="text" name="middle_name" class="form-control" pattern="[\p{L}\s\-]*" title="Only letters, spaces, and hyphens allowed." value="<?= htmlspecialchars($submitted['middle_name']) ?>">
                                    </div>
                                    <div class="col-md-4 mb-3">
                                        <label class="form-label">Last Name *</label>
                                        <input type="text" name="last_name" class="form-control" required pattern="[\p{L}\s\-]+" title="Only letters, spaces, and hyphens allowed." value="<?= htmlspecialchars($submitted['last_name']) ?>">
                                    </div>
                                    <div class="col-md-4 mb-3">
                                        <label class="form-label">Suffix</label>
                                        <input type="text" name="suffix" class="form-control" pattern="[A-Za-z\.\s]*" placeholder="Jr., Sr., II, III, etc." value="<?= htmlspecialchars($submitted['suffix']) ?>">
                                    </div>
                                    <div class="col-md-4 mb-3">
                                        <label class="form-label">Age *</label>
                                        <input type="number" name="age" class="form-control" required min="0" max="150" value="<?= htmlspecialchars($submitted['age']) ?>">
                                    </div>
                                    <div class="col-md-4 mb-3">
                                        <label class="form-label">Gender *</label>
                                        <select name="gender" class="form-select" required>
                                            <option value="">Select...</option>
                                            <option value="Male" <?= $submitted['gender'] == 'Male' ? 'selected' : '' ?>>Male</option>
                                            <option value="Female" <?= $submitted['gender'] == 'Female' ? 'selected' : '' ?>>Female</option>
                                            <option value="Other" <?= $submitted['gender'] == 'Other' ? 'selected' : '' ?>>Other</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Address *</label>
                                    <textarea name="address" class="form-control" required><?= htmlspecialchars($submitted['address']) ?></textarea>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Contact Number *</label>
                                    <div class="input-group">
                                        <span class="input-group-text">+63</span>
                                        <input type="tel" name="contact_number" id="contact_number" class="form-control" required pattern="9[0-9]{9}" title="Exactly 10 digits starting with 9 (e.g., 9123456789)" placeholder="9123456789" value="<?= htmlspecialchars($submitted['contact_number']) ?>" maxlength="10">
                                    </div>
                                    <div class="form-text">Exactly 10 digits starting with 9 (e.g., <strong>9123456789</strong>). The +63 prefix is already provided.</div>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Email</label>
                                    <input type="email" name="email" class="form-control" value="<?= htmlspecialchars($submitted['email']) ?>">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Civil Status</label>
                                    <select name="civil_status" class="form-select">
                                        <option value="">Select...</option>
                                        <option value="Single" <?= $submitted['civil_status'] == 'Single' ? 'selected' : '' ?>>Single</option>
                                        <option value="Married" <?= $submitted['civil_status'] == 'Married' ? 'selected' : '' ?>>Married</option>
                                        <option value="Divorced" <?= $submitted['civil_status'] == 'Divorced' ? 'selected' : '' ?>>Divorced</option>
                                        <option value="Widowed" <?= $submitted['civil_status'] == 'Widowed' ? 'selected' : '' ?>>Widowed</option>
                                    </select>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Citizenship</label>
                                    <input type="text" name="citizenship" class="form-control" placeholder="Filipino" value="<?= htmlspecialchars($submitted['citizenship']) ?>">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Place of Birth</label>
                                    <input type="text" name="place_of_birth" class="form-control" placeholder="City, Province" value="<?= htmlspecialchars($submitted['place_of_birth']) ?>">
                                </div>
                                <div class="mb-3 form-check">
                                    <input type="checkbox" class="form-check-input" id="terms" name="terms" required <?= isset($_POST['terms']) ? 'checked' : '' ?>>
                                    <label class="form-check-label" for="terms">I agree to the <a href="#" data-bs-toggle="modal" data-bs-target="#termsModal">Terms and Conditions</a>.</label>
                                </div>
                                <button type="submit" class="btn btn-primary w-100"><i class="fas fa-save me-1"></i>Register Patient</button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Terms Modal -->
    <div class="modal fade" id="termsModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header"><h5>Terms and Conditions</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                <div class="modal-body">
                    <p>By registering, you agree to the clinic's policies regarding patient data privacy, appointment scheduling, and payment terms.</p>
                    <p>All information provided will be kept confidential and used solely for medical and administrative purposes.</p>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        document.getElementById('registerForm').addEventListener('submit', function(e) {
            const contact = document.getElementById('contact_number');
            const digits = contact.value.replace(/\D/g, '');
            
            if (digits.length !== 10) {
                alert('Contact number must be exactly 10 digits (e.g., 9123456789).');
                e.preventDefault();
                return false;
            }
            if (digits[0] !== '9') {
                alert('Contact number must start with 9.');
                e.preventDefault();
                return false;
            }
            return true;
        });

        // Prevent typing more than 10 digits
        document.getElementById('contact_number').addEventListener('input', function() {
            this.value = this.value.replace(/\D/g, '').slice(0, 10);
        });
    </script>
</body>
</html>