<?php
require_once 'config.php';
requireLogin();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>QR Code Scanner</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link rel="stylesheet" href="assets/style.css">
    <style>
        body { background: #f0f4f8; }
        .card { border-radius: 1.25rem; border: none; box-shadow: 0 4px 16px rgba(0,0,0,0.04); }
        .card-header { background: transparent; border-bottom: 1px solid rgba(0,0,0,0.03); padding: 1.25rem 1.5rem; }
        #qr-reader { width: 100%; max-width: 500px; margin: 0 auto; }
        #qr-reader video { border-radius: 1rem; }
        .btn-primary {
            background: linear-gradient(135deg, #0EA5E9, #2563EB);
            border: none;
            border-radius: 2rem;
            padding: 0.5rem 1.2rem;
            font-weight: 600;
            color: white;
            box-shadow: 0 4px 12px rgba(37, 99, 235, 0.25);
            transition: all 0.25s;
        }
        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 24px rgba(37, 99, 235, 0.35);
            color: white;
        }
        .btn-danger { border-radius: 2rem; }
        .btn-outline-primary {
            border: 1px solid #2563EB;
            color: #2563EB;
            border-radius: 2rem;
            padding: 0.4rem 1.2rem;
            transition: 0.2s;
        }
        .btn-outline-primary:hover { background: #2563EB; color: white; }
        .patient-card {
            background: white;
            border-radius: 1rem;
            padding: 1.5rem;
            box-shadow: 0 2px 8px rgba(0,0,0,0.04);
            border-left: 4px solid #2563EB;
        }
        .patient-card .label { font-weight: 600; color: #4a6f8c; }
        .patient-card .value { color: #1f2937; }
        .patient-card .row { margin-bottom: 0.5rem; }
        .scan-result { display: none; }
        .scan-result.show { display: block; }
        .scanner-controls { margin-top: 1rem; }
        .badge-status { padding: 0.35rem 0.85rem; border-radius: 2rem; font-size: 0.8rem; font-weight: 500; }
        .badge-status.pending { background: #FEF3C7; color: #92400E; }
        .badge-status.completed { background: #D1FAE5; color: #065F46; }
        .badge-status.cleared { background: #DBEAFE; color: #1E40AF; }
        .avatar-icon { font-size: 4rem; color: #2563EB; }
    </style>
</head>
<body>
    <?php include 'sidebar.php'; ?>
    <div class="main-content">
        <div class="container-fluid py-4">
            <div class="d-flex flex-wrap justify-content-between align-items-center pb-3 mb-4 border-bottom">
                <h1 class="h3"><i class="fas fa-qrcode me-2 text-primary"></i>QR Code Scanner</h1>
                <div>
                    <a href="dashboard.php" class="btn btn-outline-primary"><i class="fas fa-arrow-left me-1"></i>Back</a>
                </div>
            </div>

            <!-- Scanner & Results -->
            <div class="card">
                <div class="card-header">
                    <i class="fas fa-camera me-2"></i>Scan Patient QR Code
                </div>
                <div class="card-body text-center py-4">
                    <!-- Camera View -->
                    <div id="qr-reader"></div>

                    <!-- Scanner Controls -->
                    <div class="scanner-controls">
                        <button id="start-scan" class="btn btn-primary mt-3" onclick="startScanner()">
                            <i class="fas fa-play me-1"></i>Start Scanning
                        </button>
                        <button id="stop-scan" class="btn btn-danger mt-3" style="display:none;" onclick="stopScanner()">
                            <i class="fas fa-stop me-1"></i>Stop Scanning
                        </button>
                    </div>

                    <!-- Patient Info Result -->
                    <div id="scan-result" class="scan-result mt-4 text-start">
                        <div class="patient-card">
                            <div class="d-flex align-items-center gap-3 mb-3">
                                <div class="avatar-icon"><i class="fas fa-user-circle"></i></div>
                                <div>
                                    <h4 class="mb-0" id="patientName">Patient Name</h4>
                                    <span class="badge-status cleared" id="patientStatus">Status</span>
                                </div>
                            </div>
                            <div class="row">
                                <div class="col-md-6"><span class="label">Patient ID:</span> <span class="value" id="patientId">-</span></div>
                                <div class="col-md-6"><span class="label">Age:</span> <span class="value" id="patientAge">-</span></div>
                                <div class="col-md-6"><span class="label">Gender:</span> <span class="value" id="patientGender">-</span></div>
                                <div class="col-md-6"><span class="label">Contact:</span> <span class="value" id="patientContact">-</span></div>
                                <div class="col-12"><span class="label">Address:</span> <span class="value" id="patientAddress">-</span></div>
                                <div class="col-12"><span class="label">Email:</span> <span class="value" id="patientEmail">-</span></div>
                            </div>
                            <div class="mt-3 d-flex gap-2">
                                <a href="#" id="viewRecordBtn" class="btn btn-primary btn-sm">
                                    <i class="fas fa-eye me-1"></i>View Full Record
                                </a>
                                <button onclick="startScanner()" class="btn btn-secondary btn-sm">
                                    <i class="fas fa-sync me-1"></i>Scan Another
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- How to Use -->
            <div class="card mt-4">
                <div class="card-header">
                    <i class="fas fa-info-circle me-2"></i>How to Use
                </div>
                <div class="card-body">
                    <ul>
                        <li>Click <strong>"Start Scanning"</strong> to activate your camera.</li>
                        <li>Hold a patient's QR code in front of the camera.</li>
                        <li>The system will automatically detect the patient and show their full information.</li>
                        <li>Click <strong>"View Full Record"</strong> to see all medical history.</li>
                        <li>To generate a QR code for a patient, go to <strong>Patient List</strong> and click the QR icon.</li>
                    </ul>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/html5-qrcode@2.3.8/html5-qrcode.min.js"></script>
    <script>
        let html5QrCode = null;
        let isScanning = false;

        // DOM elements
        const scanResult = document.getElementById('scan-result');
        const patientName = document.getElementById('patientName');
        const patientId = document.getElementById('patientId');
        const patientAge = document.getElementById('patientAge');
        const patientGender = document.getElementById('patientGender');
        const patientContact = document.getElementById('patientContact');
        const patientAddress = document.getElementById('patientAddress');
        const patientEmail = document.getElementById('patientEmail');
        const patientStatus = document.getElementById('patientStatus');
        const viewRecordBtn = document.getElementById('viewRecordBtn');

        function startScanner() {
            if (isScanning) return;
            
            const readerElement = document.getElementById('qr-reader');
            // Hide previous result
            scanResult.classList.remove('show');

            html5QrCode = new Html5Qrcode("qr-reader");

            const config = {
                fps: 10,
                qrbox: { width: 250, height: 250 }
            };

            html5QrCode.start(
                { facingMode: "environment" },
                config,
                onScanSuccess,
                onScanError
            );

            isScanning = true;
            document.getElementById('start-scan').style.display = 'none';
            document.getElementById('stop-scan').style.display = 'inline-block';
        }

        function stopScanner() {
            if (html5QrCode) {
                html5QrCode.stop().then(() => {
                    isScanning = false;
                    document.getElementById('start-scan').style.display = 'inline-block';
                    document.getElementById('stop-scan').style.display = 'none';
                });
            }
        }

        function onScanSuccess(decodedText, decodedResult) {
            // Extract patient ID from URL
            const urlParams = new URLSearchParams(decodedText.split('?')[1]);
            const patientIdValue = urlParams.get('patient_id');

            if (patientIdValue) {
                // Stop scanning
                stopScanner();

                // Fetch patient info
                fetch(`billing_ajax.php?action=get_patient_info&patient_id=${patientIdValue}`)
                    .then(res => res.json())
                    .then(data => {
                        if (data.success) {
                            const p = data.data.patient;
                            // Populate patient info
                            patientName.textContent = p.fullname || 'N/A';
                            patientId.textContent = p.patient_id || '-';
                            patientAge.textContent = p.age || '-';
                            patientGender.textContent = p.gender || 'N/A';
                            patientContact.textContent = p.contact_number || 'N/A';
                            patientAddress.textContent = p.address || 'N/A';
                            patientEmail.textContent = p.email || 'N/A';
                            
                            // Determine status (cleared or not) - we'll check from appointment/lab/payment?
                            // For simplicity, we'll just show "Patient" status
                            patientStatus.textContent = 'Active';
                            patientStatus.className = 'badge-status cleared';
                            
                            // Set view record link
                            viewRecordBtn.href = `patient_overview.php?patient_id=${patientIdValue}`;
                            
                            // Show result
                            scanResult.classList.add('show');
                        } else {
                            alert('Patient not found!');
                            startScanner(); // restart scanning
                        }
                    })
                    .catch(err => {
                        alert('Error fetching patient info');
                        startScanner();
                    });
            } else {
                alert('Invalid QR code. Please scan a patient QR code.');
                startScanner();
            }
        }

        function onScanError(errorMessage) {
            // Ignore – this is normal when scanning
        }
    </script>
</body>
</html>