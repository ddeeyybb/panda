<?php
// php/laboratory_test_results.php
session_start();
require_once 'db_connect.php'; // Ensure this path is correct for your setup

// Redirect if not logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: ../html/login.html");
    exit();
}

// Get role and dashboard link
$role          = $_SESSION['role']   ?? '';
$fullname      = $_SESSION['fullname'] ?? 'User';
$dashboardLink = '../php/dashboard.php';

// ROLE DISPLAY FORMAT
$displayRole = $role;
if ($role === 'admin') {
    $displayRole = 'Administrator';
} elseif ($role === 'staff') {
    $displayRole = 'Staff';
}

// --- RESULTS SUMMARY STATS ---
// Total requests with results (Completed/Processing are likely)
$totalResults = 0;
$statTotal = $conn->query("SELECT COUNT(*) AS c FROM patient_test_requests WHERE status IN ('Processing', 'Completed')");
if ($statTotal && $statTotal->num_rows > 0) {
    $totalResults = (int)$statTotal->fetch_assoc()['c'];
}

// Results uploaded today
$resultsUploadedToday = 0;
// Note: This relies on a separate table or a proper 'result_upload_datetime' field in patient_test_requests
// Assuming for now a simple check on 'status' change to 'Completed' today.
$statCompleted = $conn->query("
    SELECT COUNT(*) AS c 
    FROM patient_test_requests 
    WHERE status = 'Completed' AND DATE(completion_datetime) = CURDATE()
");
if ($statCompleted && $statCompleted->num_rows > 0) {
    $resultsUploadedToday = (int)$statCompleted->fetch_assoc()['c'];
}

// Requests still processing (Processing/Pending)
$processingCount = 0;
$statProcessing = $conn->query("
    SELECT COUNT(*) AS c 
    FROM patient_test_requests 
    WHERE status = 'Processing' OR status = 'Pending'
");
if ($statProcessing && $statProcessing->num_rows > 0) {
    $processingCount = (int)$statProcessing->fetch_assoc()['c'];
}

// FETCH REQUESTS FOR RESULTS MANAGEMENT
// Only fetch requests that are 'Processing' or 'Completed'
$reqSql = "
    SELECT id, request_code, patient_name, patient_age, test_type, other_test_name, package_name, department, priority, status, request_datetime, total_amount, ordered_by, result_file_name
    FROM patient_test_requests
    WHERE status IN ('Processing', 'Completed')
    ORDER BY request_datetime DESC
";
$requestsRes = $conn->query($reqSql);

// FETCH DEPARTMENTS FOR FILTER DROPDOWN
$departments = [];
$deptRes = $conn->query("SELECT department_name FROM lab_departments ORDER BY department_name");
if ($deptRes) {
    while ($row = $deptRes->fetch_assoc()) {
        $departments[] = $row['department_name'];
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <title>P and A Laboratory | Laboratory Test Results</title>

    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet" />
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css"/>
    <link rel="stylesheet" href="../css/dashboard.css" />
    <link rel="stylesheet" href="../css/laboratory_test_results.css" />
</head>
<body>
<div class="app">

    <aside class="sidebar">
        <div class="sidebar-header">
            <div class="logo-circle">
                <img src="../src/img/panda2.png" alt="pandalogo">
            </div>
        </div>

      <nav class="nav-menu">
        <a href="<?php echo $dashboardLink; ?>" class="nav-item">
            <i class="fas fa-chart-line"></i>
            <span>Dashboard</span>
        </a>

        <a href="inventory_view.php" class="nav-item">
            <i class="fas fa-boxes-stacked"></i>
            <span>Inventory</span>
        </a>

        <a href="patient_test_requests.php" class="nav-item">
            <i class="fas fa-file-invoice-dollar"></i>
            <span>Patient Test Request</span>
        </a>

        <a href="laboratory_test_results.php" class="nav-item active">
            <i class="fas fa-flask"></i>
            <span>Laboratory Test Results</span>
        </a>
        <a href="transactions_management.php" class="nav-item">
            <i class="fas fa-chart-pie"></i>
            <span>Transactions Management</span>
        </a>

        <?php if ($role === 'admin'): ?>
            <a href="user_management.php" class="nav-item">
                <i class="fas fa-users-cog"></i>
                <span>User Management</span>
            </a>
            <a href="activity_logs.php" class="nav-item">
                <i class="fas fa-list-check"></i>
                <span>Activity Logs</span>
            </a>
        <?php endif; ?>

        <a href="../php/logout.php" class="nav-item logout-item">
            <i class="fas fa-right-from-bracket"></i>
            <span>Logout</span>
        </a>
    </nav>
    </aside>

    <div class="main">
        <header class="topbar">
            <div class="topbar-left">
                <button id="sidebarToggle" class="sidebar-toggle" aria-label="Toggle sidebar">
                    <i class="fas fa-angle-left"></i>
                </button>
                <div class="page-header">
                    <h1>Laboratory Test Results</h1>
                    <p>Manage and upload patient lab results.</p>
                </div>
            </div>

            <div class="topbar-right">
                <div class="user-info">
                    <div class="avatar-circle">
                        <i class="fas fa-user-md"></i>
                    </div>
                    <div class="user-text">
                        <div class="user-name"><?php echo htmlspecialchars($fullname); ?></div>
                        <div class="user-role"><?php echo htmlspecialchars($displayRole); ?></div>
                    </div>
                </div>
            </div>
        </header>

        <main class="content ltr-content">
            <section class="ltr-summary-grid">
                <article class="ltr-summary-card">
                    <p class="ltr-summary-label">Total Requests (with results)</p>
                    <p class="ltr-summary-value"><?php echo $totalResults; ?></p>
                </article>

                <article class="ltr-summary-card">
                    <p class="ltr-summary-label">Results Uploaded Today</p>
                    <p class="ltr-summary-value completed"><?php echo $resultsUploadedToday; ?></p>
                </article>

                <article class="ltr-summary-card">
                    <p class="ltr-summary-label">Still Processing</p>
                    <p class="ltr-summary-value pending"><?php echo $processingCount; ?></p>
                </article>
            </section>

            <section class="ltr-filter-strip">
                <div class="ltr-search-box">
                    <i class="fas fa-search"></i>
                    <input type="text" id="filterSearchBox" placeholder="Search by patient, test, or ID">
                </div>

                <div class="ltr-filter-actions">
                    <select id="departmentFilter" class="ltr-filter-select">
                        <option value="">All Departments</option>
                        <?php foreach ($departments as $deptName): ?>
                            <option value="<?php echo htmlspecialchars($deptName); ?>">
                                <?php echo htmlspecialchars($deptName); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>

                    <select id="statusFilter" class="ltr-filter-select">
                        <option value="">All Status</option>
                        <option value="Processing">Processing</option>
                        <option value="Completed">Completed</option>
                    </select>

                    <button id="resetFilters" class="btn-secondary" type="button">
                        Reset
                    </button>
                    </div>
            </section>

            <section class="ltr-table-card">
                <div class="ltr-table-wrapper">
                    <table class="ltr-table" id="testResultsTable">
                        <thead>
                        <tr>
                            <th>REQUEST CODE</th>
                            <th>PATIENT</th>
                            <th>AGE</th>
                            <th>TEST / PACKAGE</th>
                            <th>DEPARTMENT</th>
                            <th>PRIORITY</th>
                            <th>STATUS</th>
                            <th>REQUEST DATE/TIME</th>
                            <th>TOTAL (₱)</th>
                            <th>ACTIONS</th> 
                        </tr>
                        </thead>
                        <tbody id="testResultsBody">
                        <?php if ($requestsRes && $requestsRes->num_rows > 0): ?>
                            <?php while ($row = $requestsRes->fetch_assoc()): ?>
                                <?php
                                $testLabel = $row['test_type'];
                                if ($row['test_type'] === 'OTHERS' && !empty($row['other_test_name'])) {
                                    $testLabel = 'Others: ' . $row['other_test_name'];
                                }
                                if (!empty($row['package_name']) && $row['package_name'] !== 'NONE') {
                                    $testLabel .= ' + ' . $row['package_name'];
                                }
                                $displayCode = $row['request_code'] ?? ('PT-' . str_pad($row['id'], 5, '0', STR_PAD_LEFT));
                                $hasResult = !empty($row['result_file_name']); // Check if a result file is linked
                                ?>
                                <tr
                                    data-patient="<?php echo strtolower(htmlspecialchars($row['patient_name'])); ?>"
                                    data-test="<?php echo strtolower(htmlspecialchars($row['test_type'])); ?>"
                                    data-dept="<?php echo strtolower(htmlspecialchars($row['department'])); ?>"
                                    data-status="<?php echo strtolower(htmlspecialchars($row['status'])); ?>"
                                    data-id="<?php echo $row['id']; ?>" 
                                >
                                    <td><?php echo htmlspecialchars($displayCode); ?></td>
                                    <td><?php echo htmlspecialchars($row['patient_name']); ?></td>
                                    <td><?php echo htmlspecialchars($row['patient_age']); ?></td>
                                    <td><?php echo htmlspecialchars($testLabel); ?></td>
                                    <td><?php echo htmlspecialchars($row['department']); ?></td>
                                    <td><?php echo htmlspecialchars($row['priority']); ?></td>
                                    <td><?php echo htmlspecialchars($row['status']); ?></td>
                                    <td><?php echo htmlspecialchars($row['request_datetime']); ?></td>
                                    <td><?php echo number_format((float)$row['total_amount'], 2); ?></td>
                                    
                                    <td class="actions-cell">
                                        <div class="action-buttons">
                                            <button class="action-btn upload-btn" data-id="<?php echo $row['id']; ?>" title="<?php echo $hasResult ? 'Replace Result File' : 'Upload Result File'; ?>">
                                                <i class="fas fa-file-arrow-up"></i>
                                            </button>

                                            <button class="action-btn view-btn" data-id="<?php echo $row['id']; ?>" title="View Result Details/File" <?php echo $hasResult ? '' : 'disabled'; ?>>
                                                <i class="fas fa-eye"></i>
                                            </button>
                                            
                                            <button class="action-btn download-btn" data-id="<?php echo $row['id']; ?>" title="Download Result" <?php echo $hasResult ? '' : 'disabled'; ?>>
                                                <i class="fas fa-download"></i>
                                            </button>

                                            <button class="action-btn delete-btn" data-id="<?php echo $row['id']; ?>" title="Delete Result File" <?php echo $hasResult ? '' : 'disabled'; ?>>
                                                <i class="fas fa-trash-can"></i>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="10">No Processing or Completed test requests found.</td> 
                            </tr>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>
        </main>
    </div>
</div>

<div class="modal-overlay" id="uploadModal">
    <div class="modal-content">
        <div class="modal-header">
            <h2 id="uploadModalTitle">Upload Test Result</h2> 
            <button class="modal-close" id="uploadModalClose" type="button">
                <i class="fas fa-times"></i>
            </button>
        </div>

        <form id="uploadForm" enctype="multipart/form-data">
            <input type="hidden" name="request_id" id="uploadRequestId" value=""> 
            <input type="hidden" name="action" value="upload_result">

            <div class="form-row" style="display: block;">
                <label for="resultFile">Select Result File (PDF/Image only, max 5MB)</label>
                <input type="file" name="result_file" id="resultFile" accept=".pdf, .jpg, .jpeg, .png" required>
            </div>
            
            <div class="form-row" style="display: block; margin-top: 15px;">
                <label for="completionStatus">Update Status (Optional)</label>
                <select name="completion_status" id="completionStatus">
                    <option value="">Keep Current Status</option>
                    <option value="Processing">Processing</option>
                    <option value="Completed">Completed</option>
                </select>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn-secondary" id="uploadModalCancel">Cancel</button>
                <button type="submit" class="btn-primary" id="uploadFormSubmitBtn">Upload Result</button>
            </div>
        </form>
    </div>
</div>

<div class="modal-overlay" id="messageBoxOverlay" style="display:none;">
    <div class="modal-content message-box">
        <h3 id="messageBoxTitle"></h3>
        <p id="messageBoxText"></p>
        <div class="modal-footer" id="messageBoxFooter">
            </div>
    </div>
</div>


<script src="../js/laboratory_test_results.js"></script>
</body>
</html>