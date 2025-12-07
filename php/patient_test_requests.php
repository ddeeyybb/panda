<?php
// php/patient_test_requests.php
session_start();
require_once 'db_connect.php';

// Redirect if not logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: ../html/login.html");
    exit();
}

// Get role and dashboard link
$role          = $_SESSION['role']     ?? '';
$fullname      = $_SESSION['fullname'] ?? 'User';
$dashboardLink = '../php/dashboard.php';

// ROLE DISPLAY FORMAT
$displayRole = $role;
if ($role === 'admin') {
    $displayRole = 'Administrator';
} elseif ($role === 'staff') {
    $displayRole = 'Staff';
}

// SUMMARY STATS
$totalRequests   = 0;
$pendingToday    = 0;
$completedToday  = 0;

// Total requests
$statTotal = $conn->query("SELECT COUNT(*) AS c FROM patient_test_requests");
if ($statTotal && $statTotal->num_rows > 0) {
    $totalRequests = (int)$statTotal->fetch_assoc()['c'];
}

// Pending today
$statPending = $conn->query("
    SELECT COUNT(*) AS c 
    FROM patient_test_requests 
    WHERE status = 'Pending' AND DATE(request_datetime) = CURDATE()
");
if ($statPending && $statPending->num_rows > 0) {
    $pendingToday = (int)$statPending->fetch_assoc()['c'];
}

// Completed today
$statCompleted = $conn->query("
    SELECT COUNT(*) AS c 
    FROM patient_test_requests 
    WHERE status = 'Completed' AND DATE(request_datetime) = CURDATE()
");
if ($statCompleted && $statCompleted->num_rows > 0) {
    $completedToday = (int)$statCompleted->fetch_assoc()['c'];
}

// FETCH REQUESTS - MODIFIED FOR DATE FILTERING
$dateRange = $_GET['date_range'] ?? '';
$whereClauses = [];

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
    // default: no filter applied
}

$whereSql = '';
if (!empty($whereClauses)) {
    $whereSql = ' WHERE ' . implode(' AND ', $whereClauses);
}

$reqSql = "
    SELECT *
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
    <title>P and A Laboratory | Patient Test Requests</title>

    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet" />

    <link rel="stylesheet"
             href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css"/>

    <link rel="stylesheet" href="../css/dashboard.css" />
    <link rel="stylesheet" href="../css/patient_test_requests.css" />

    <style>
        /* --- TABLE COLUMN WIDTH FIX (One Line, Full Text, Scroll Enabled) --- */
        .ptr-table {
            /* CRITICAL FIX: REMOVE table-layout: fixed; to allow AUTO-sizing based on content */
            /* table-layout: fixed; */
            width: 100%;
            /* Setting a minimum width ensures content is not crammed on small screens, enabling scroll */
            min-width: 1200px; 
        }
        .ptr-table th, .ptr-table td {
            padding: 10px;
            /* CRITICAL FIX: Retain nowrap to force content onto a single line */
            white-space: nowrap; 
            
            /* TRUNCATION REMOVED to see full text */
            overflow: visible; /* Ensure content is not hidden */
            text-overflow: clip; /* Ensure no ellipsis */
            max-width: none; /* Ensure no width limit on content */
            
            vertical-align: middle; 
            line-height: 1.4; 
        }
        
        /* Adjusted widths to guide the auto-layout (these are minimum sizes now) */
        .ptr-table th:nth-child(1), .ptr-table td:nth-child(1) { min-width: 110px; width: 110px; } /* REQUEST CODE */
        .ptr-table th:nth-child(2), .ptr-table td:nth-child(2) { min-width: 120px; width: 120px; } /* PATIENT */
        .ptr-table th:nth-child(3), .ptr-table td:nth-child(3) { min-width: 50px; width: 50px; }  /* AGE */
        .ptr-table th:nth-child(4), .ptr-table td:nth-child(4) { min-width: 250px; width: 250px; } /* TEST / PACKAGE (This column must expand if content is > 250px) */
        .ptr-table th:nth-child(5), .ptr-table td:nth-child(5) { min-width: 120px; width: 120px; } /* DEPARTMENT */
        .ptr-table th:nth-child(6), .ptr-table td:nth-child(6) { min-width: 70px; width: 70px; }  /* PRIORITY */
        .ptr-table th:nth-child(7), .ptr-table td:nth-child(7) { min-width: 80px; width: 80px; }  /* STATUS */
        .ptr-table th:nth-child(8), .ptr-table td:nth-child(8) { min-width: 140px; width: 140px; } /* REQUEST DATE/TIME */
        .ptr-table th:nth-child(9), .ptr-table td:nth-child(9) { min-width: 80px; width: 80px; }  /* TOTAL (₱) */
        .ptr-table th:nth-child(10), .ptr-table td:nth-child(10) { min-width: 110px; width: 110px; } /* ORDERED BY */
        
        /* Actions column is kept compact */
        .ptr-table th:nth-child(11), .ptr-table td:nth-child(11) { 
            width: 110px; 
            white-space: nowrap; /* Keep the buttons together */
        }

        /* --- ACTION BUTTONS (COMPACT AND COLORED) --- */
        .ptr-table td.actions-cell {
            text-align: center;
        }
        .action-buttons {
            display: flex;
            gap: 4px; 
            justify-content: center;
            align-items: center;
        }
        .action-btn {
            border: none;
            background: none;
            cursor: pointer;
            padding: 0;
            width: 28px; 
            height: 28px; 
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: background-color 0.2s, box-shadow 0.2s;
            font-size: 13px; 
            line-height: 1; 
        }

        /* Colors (Matching Inventory/Desired Scheme) */
        .download-btn { color: #059669; background-color: #ecfdf5; border: 1px solid #d1fae5; }
        .upload-btn { color: #ef4444; background-color: #fef2f2; border: 1px solid #fee2e2; }
        .edit-btn { color: #3b82f6; background-color: #eff6ff; border: 1px solid #dbeafe; }
        .delete-btn { color: #ef4444; background-color: #fef2f2; border: 1px solid #fee2e2; }
        .action-btn:hover {
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -2px rgba(0, 0, 0, 0.1);
            transform: translateY(-1px);
        }
    </style>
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
    <a href="patient_test_requests.php" class="nav-item active">
        <i class="fas fa-file-invoice-dollar"></i>
        <span>Patient Test Request</span>
    </a>
    
    <a href="laboratory_test_results.php" class="nav-item">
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
                    <h1>Patient Test Requests</h1>
                    <p>Manage patient test orders and package promos.</p>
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

        <main class="content ptr-content">
            <section class="ptr-summary-grid">
                <article class="ptr-summary-card">
                    <p class="ptr-summary-label">Total Requests</p>
                    <p class="ptr-summary-value"><?php echo $totalRequests; ?></p>
                </article>

                <article class="ptr-summary-card">
                    <p class="ptr-summary-label">Pending Today</p>
                    <p class="ptr-summary-value pending"><?php echo $pendingToday; ?></p>
                </article>

                <article class="ptr-summary-card">
                    <p class="ptr-summary-label">Completed Today</p>
                    <p class="ptr-summary-value completed"><?php echo $completedToday; ?></p>
                </article>
            </section>

            <section class="ptr-filter-strip">
                <div class="ptr-search-box">
                    <i class="fas fa-search"></i>
                    <input type="text" id="filterSearchBox" placeholder="Search by patient, test, or ID">
                </div>

                <div class="ptr-filter-actions">
                    
                    <select id="dateRangeFilter" class="ptr-filter-select">
                        <option value="">All Dates</option>
                        <option value="today" <?php echo $dateRange === 'today' ? 'selected' : ''; ?>>Today</option>
                        <option value="last_week" <?php echo $dateRange === 'last_week' ? 'selected' : ''; ?>>Last 7 Days</option>
                        <option value="this_year" <?php echo $dateRange === 'this_year' ? 'selected' : ''; ?>>This Year</option>
                    </select>

                    <select id="departmentFilter" class="ptr-filter-select">
                        <option value="">All Departments</option>
                        <?php foreach ($departments as $deptName): ?>
                            <option value="<?php echo htmlspecialchars($deptName); ?>">
                                <?php echo htmlspecialchars($deptName); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>

                    <select id="statusFilter" class="ptr-filter-select">
                        <option value="">All Status</option>
                        <option value="Pending">Pending</option>
                        <option value="Processing">Processing</option>
                        <option value="Completed">Completed</option>
                    </select>

                    <?php if ($role === 'admin'): ?>
                    <button id="resetFilters" class="btn-secondary" type="button">
                        Reset
                    </button>
                    <?php endif; ?>

                    <button class="btn-primary" type="button" id="btnNewRequest">
                        <i class="fas fa-plus"></i>
                        New Request
                    </button>
                </div>
            </section>

            <section class="ptr-table-card">
                <div class="ptr-table-wrapper">
                    <table class="ptr-table" id="testRequestsTable">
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
                            <th>ORDERED BY</th>
                            <th>ACTIONS</th> 
                        </tr>
                        </thead>
                        <tbody id="testRequestsBody">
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
                                    <td><?php echo htmlspecialchars($row['ordered_by']); ?></td>
                                    
                                    

<td class="actions-cell">
                                        <div class="action-buttons">
                                            
                                            <button class="action-btn edit-btn" data-id="<?php echo $row['id']; ?>" title="Edit Request">
                                                <i class="fas fa-pen"></i>
                                            </button>

                                            <button class="action-btn delete-btn" data-id="<?php echo $row['id']; ?>" title="Delete Request">
                                                <i class="fas fa-trash"></i>
                                            </button>
                                        </div>
                                    </td>
                                    
                                    

</tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="11">No test requests yet. Click “New Request” to add one.</td> 

</tr>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>
        </main>
    </div>
</div>

<div class="modal-overlay" id="ptrModal">
    <div class="modal-content">
        <div class="modal-header">
            <h2 id="modalTitle">New Test Request</h2> 

<button class="modal-close" id="ptrModalClose" type="button">
                <i class="fas fa-times"></i>
            </button>
        </div>

        <form id="ptrForm">
            
            <input type="hidden" name="request_id" id="ptrRequestId" value=""> 
            
            <input type="hidden" name="action" id="ptrAction" value="save_request">

            <div class="form-row">
                <label>
                    Request Date &amp; Time
                    <input type="datetime-local" name="request_datetime" id="ptrRequestDatetime" required>
                </label>
                <label>
                    Patient Name
                    <input type="text" name="patient_name" id="ptrPatientName" required>
                </label>
                <label>
                    Age
                    <input type="number" min="0" name="patient_age" id="ptrPatientAge" required>
                </label>
            </div>

            <div class="form-row">
                <label>
                    Department
                    <input type="text" name="department" id="department" placeholder="e.g. Hematology, Serology" required>
                </label>
                <label>
                    Priority
                    <select name="priority" id="ptrPriority" required>
                        <option value="">Select priority</option>
                        <option value="High">High</option>
                        <option value="Medium">Medium</option>
                        <option value="Low">Low</option>
                    </select>
                </label>
                <label>
                    Status
                    <select name="status" id="ptrStatus" required>
                        <option value="Pending">Pending</option>
                        <option value="Processing">Processing</option>
                        <option value="Completed">Completed</option>
                    </select>
                </label>
            </div>

            <div class="form-row">
                <label>
                    Test Requested
                    <select name="test_type" id="ptrTestType" required>
                        <option value="">Select test</option>
                        <option value="FBS">FBS (₱150.00)</option>
                        <option value="SERUM URIC ACID">Serum Uric Acid (₱250.00)</param>
                        <option value="CREATININE">Creatinine (₱350.00)</option>
                        <option value="TRIGLYCERIDES">Triglycerides (₱350.00)</option>
                        <option value="HDL">HDL (₱300.00)</option>
                        <option value="LDL">LDL (₱250.00)</option>
                        <option value="SGPT">SGPT (₱300.00)</param>
                        <option value="SGOT">SGOT (₱300.00)</param>
                        <option value="BUN">BUN (₱250.00)</param>
                        <option value="TSH">TSH (₱700.00)</param>
                        <option value="T3">T3 (₱700.00)</param>
                        <option value="T4">T4 (₱700.00)</param>
                        <option value="FT4">FT4 (₱800.00)</param>
                        <option value="FT3">FT3 (₱800.00)</param>
                        <option value="HbA1c">HbA1c (₱1000.00)</param>
                        <option value="PSA">PSA (₱1100.00)</param>
                        <option value="OTHERS">OTHERS</option>
                    </select>
                </label>
                <label>
                    Test Price (₱)
                    <input type="number" step="0.01" min="0" name="test_price" id="ptrTestPrice" required>
                </label>
                <label>
                    Ordered By
                    <input type="text" name="ordered_by" id="ptrOrderedBy"
                               value="<?php echo htmlspecialchars($fullname); ?>" required>
                </label>
            </div>

            <div class="form-row" id="ptrOthersRow" style="display:none;">
                <label>
                    Other Test Name
                    <input type="text" name="other_test_name" id="ptrOtherTestName">
                </label>
                <label>
                    Other Test Price (₱)
                    <input type="number" step="0.01" min="0" name="other_test_price" id="ptrOtherTestPrice">
                </label>
            </div>

            <div class="form-row">
                <label>
                    Package Promo
                    <select name="package_name" id="ptrPackageName">
                        <option value="NONE">None</option>
                        <option value="EXECUTIVE TEST PACKAGE">Executive Test Package (₱1200.00)</option>
                        <option value="DIABETIC TEST PACKAGE">Diabetic Test Package (₱1900.00)</option>
                    </select>
                </label>
                <label>
                    Package Price (₱)
                    <input type="number" step="0.01" min="0" name="package_price" id="ptrPackagePrice" readonly>
                </label>
                <label>
                    Total Amount (₱)
                    <input type="number" step="0.01" min="0" name="total_amount" id="ptrTotalAmount" required>
                </label>
            </div>

            <div class="ptr-package-details" id="ptrExecutiveDetails" style="display:none;">
                <p><strong>Executive Test Package - ₱1,200.00</strong></p>
                <p>Includes FBS, Uric Acid, Creatinine, Lipid Profile (Total Chole, Triglycerides, HDL, LDL) + FREE Urinalysis.</p>
                <label class="checkbox-inline">
                    <input type="checkbox" id="ptrExecAddon" name="exec_addon" value="1">
                    Add SGPT, ECG, CBC, PLT (+₱200.00)
                </label>
            </div>

            <div class="ptr-package-details" id="ptrDiabeticDetails" style="display:none;">
                <p><strong>Diabetic Test Package - ₱1,900.00</strong></p>
                <p>Includes HbA1c, CBC, Creatinine, Lipid Profile (Total Chole, Triglycerides, HDL, LDL) + FREE Urinalysis.</p>
                <label class="checkbox-inline">
                    <input type="checkbox" id="ptrDiabAddon" name="diab_addon" value="1">
                    Add SGPT (+₱200.00)
                </label>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn-secondary" id="ptrModalCancel">Cancel</button>
                <button type="submit" class="btn-primary" id="ptrFormSubmitBtn">Save Request</button>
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


<script>
    const CURRENT_USER_NAME = <?php echo json_encode($fullname); ?>;
</script>
<script src="../js/patient_test_requests.js"></script>
</body>
</html>