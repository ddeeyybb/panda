<?php
// php/laboratory_test_results.php
session_start();
require_once 'db_connect.php'; 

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
$totalResults = 0;
$statTotal = $conn->query("SELECT COUNT(*) AS c FROM patient_test_requests WHERE status IN ('Processing', 'Completed')");
if ($statTotal && $statTotal->num_rows > 0) {
    $totalResults = (int)$statTotal->fetch_assoc()['c'];
}

$resultsUploadedToday = 0;
$statCompleted = $conn->query("
    SELECT COUNT(*) AS c 
    FROM patient_test_requests 
    WHERE status = 'Completed' AND DATE(completion_datetime) = CURDATE()
");
if ($statCompleted && $statCompleted->num_rows > 0) {
    $resultsUploadedToday = (int)$statCompleted->fetch_assoc()['c'];
}

$processingCount = 0;
$statProcessing = $conn->query("
    SELECT COUNT(*) AS c 
    FROM patient_test_requests 
    WHERE status = 'Processing' OR status = 'Pending'
");
if ($statProcessing && $statProcessing->num_rows > 0) {
    $processingCount = (int)$statProcessing->fetch_assoc()['c'];
}

// --- FILTERING LOGIC ---
$dateRange = $_GET['date_range'] ?? '';
$whereClauses = ["status IN ('Processing', 'Completed')"];

switch ($dateRange) {
    case 'today':
        $whereClauses[] = "DATE(request_datetime) = CURDATE()";
        break;
    case 'last_week':
        $whereClauses[] = "request_datetime >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)";
        break;
    case 'this_year':
        $whereClauses[] = "YEAR(request_datetime) = YEAR(CURDATE())";
        break;
}

$whereSql = '';
if (!empty($whereClauses)) {
    $whereSql = ' WHERE ' . implode(' AND ', $whereClauses);
}


// FETCH REQUESTS FOR RESULTS MANAGEMENT
$reqSql = "
    SELECT id, request_code, patient_name, patient_age, test_type, other_test_name, package_name, department, priority, status, request_datetime, total_amount, ordered_by, result_file_name
    FROM patient_test_requests
    {$whereSql}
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
    <a href="dashboard.php" class="nav-item">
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

    <a href="login.php" class="nav-item logout-item">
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
                    <select id="dateRangeFilter" class="ltr-filter-select">
                        <option value="">All Dates</option>
                        <option value="today" <?php echo $dateRange === 'today' ? 'selected' : ''; ?>>Today</option>
                        <option value="last_week" <?php echo $dateRange === 'last_week' ? 'selected' : ''; ?>>Last 7 Days</option>
                        <option value="this_year" <?php echo $dateRange === 'this_year' ? 'selected' : ''; ?>>This Year</option>
                    </select>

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

                    <?php if ($role === 'admin'): ?>
                    <button id="resetFilters" class="btn-secondary" type="button">
                        Reset
                    </button>
                    <?php endif; ?>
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
                                $statusClass = strtolower($row['status']);
                                ?>
                                <tr
                                    data-patient="<?php echo strtolower(htmlspecialchars($row['patient_name'])); ?>"
                                    data-test="<?php echo strtolower(htmlspecialchars($row['test_type'])); ?>"
                                    data-dept="<?php echo strtolower(htmlspecialchars($row['department'])); ?>"
                                    data-status="<?php echo strtolower(htmlspecialchars($row['status'])); ?>"
                                    data-id="<?php echo $row['id']; ?>" 
                                >
                                    <td>
                                        <a href="#" class="request-code-link" data-id="<?php echo $row['id']; ?>">
                                            <?php echo htmlspecialchars($displayCode); ?>
                                        </a>
                                    </td>
                                    <td><?php echo htmlspecialchars($row['patient_name']); ?></td>
                                    <td><?php echo htmlspecialchars($row['patient_age']); ?></td>
                                    <td><?php echo htmlspecialchars($testLabel); ?></td>
                                    <td><?php echo htmlspecialchars($row['department']); ?></td>
                                    <td><?php echo htmlspecialchars($row['priority']); ?></td>
                                    <td>
                                        <span class="status-badge status-<?php echo $statusClass; ?>">
                                            <?php echo htmlspecialchars($row['status']); ?>
                                        </span>
                                    </td>
                                    <td><?php echo htmlspecialchars($row['request_datetime']); ?></td>
                                    <td><?php echo number_format((float)$row['total_amount'], 2); ?></td>
                                    
                                    <td class="actions-cell">
                                        <div class="action-buttons">
                                            <button class="action-btn view-edit-btn" data-id="<?php echo $row['id']; ?>" title="View/Manage Status">
                                                <i class="fas fa-file-pen"></i>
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

<div class="modal-overlay" id="detailsModal" style="display:none;">
    <div class="modal-content large-modal compact-content-fix"> 
        <div class="modal-header">
            <h2 id="detailsModalTitle">View Test Result Details</h2> 
            <button class="modal-close" id="detailsModalClose" type="button">
                <i class="fas fa-times"></i>
            </button>
        </div>

        <form id="detailsForm">
            <input type="hidden" name="request_id" id="detailsRequestId" value=""> 
            <input type="hidden" name="action" id="detailsAction" value="update_result_status"> 

            <h3 style="font-weight: 600; font-size: 1.1em; margin-bottom: 10px;">Request Information</h3>
            <div class="form-row form-row-3col">
                <label>
                    Request Date &amp; Time
                    <input type="text" id="detailsRequestDatetime" readonly>
                </label>
                <label>
                    Patient Name
                    <input type="text" id="detailsPatientName" readonly>
                </label>
                <label>
                    Age
                    <input type="number" id="detailsPatientAge" readonly>
                </label>
            </div>

            <div class="form-row form-row-3col">
                <label>
                    Department
                    <input type="text" id="detailsDepartment" readonly>
                </label>
                <label>
                    Priority
                    <input type="text" id="detailsPriority" readonly>
                </label>
                <label>
                    Ordered By
                    <input type="text" id="detailsOrderedBy" readonly>
                </label>
            </div>
            
            <hr style="margin-top: 15px; margin-bottom: 15px;">

            <h3 style="font-weight: 600; font-size: 1.1em; margin-bottom: 10px;">Test & Status</h3>
            <div class="form-row form-row-3col">
                <label>
                    Test / Package
                    <input type="text" id="detailsTestPackage" readonly>
                </label>
                <label>
                    Total Amount (₱)
                    <input type="text" id="detailsTotalAmount" readonly>
                </label>
                <label>
                    Current Status
                    <select name="status" id="detailsStatus" required>
                        <option value="Processing">Processing</option>
                        <option value="Completed">Completed</option>
                    </select>
                </label>
            </div>
            
            <hr style="margin-top: 25px; margin-bottom: 15px;">

            <div class="modal-footer">
                <button type="button" class="btn-secondary" id="detailsModalCancel">Cancel</button>
                <button type="submit" class="btn-primary" id="detailsFormSubmitBtn">Update Status</button>
            </div>
        </form>
    </div>
</div>

<div class="modal-overlay" id="invoiceModal" style="display:none;">
    <div class="modal-content invoice-content">
        <div class="modal-header">
            <h2 id="invoiceModalTitle">Invoice/Receipt</h2> 
            <button class="modal-close" id="invoiceModalClose" type="button">
                <i class="fas fa-times"></i>
            </button>
        </div>
        <div class="modal-body">
            <div id="invoiceContent" style="padding: 10px 0;">
                <p style="text-align: center;">Loading invoice...</p>
            </div>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn-primary" id="invoicePrintBtn">
                <i class="fas fa-print"></i> Print
            </button>
        </div>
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


<script>
    const API_ACTION_URL = '../php/laboratory_test_results_actions.php';
    const CURRENT_USER_NAME = '<?php echo htmlspecialchars($fullname); ?>';
</script>
<script src="../js/laboratory_test_results.js"></script>
</body>
</html>