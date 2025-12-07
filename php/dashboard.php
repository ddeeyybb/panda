<?php
session_start();
require_once __DIR__ . '/db_connect.php';

// Redirect if not logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: ../html/login.html");
    exit();
}

// ========== USER INFO ==========
$role     = $_SESSION['role']     ?? '';
$fullname = $_SESSION['fullname'] ?? ($_SESSION['username'] ?? 'User');

// Nice label for role
$displayRole = $role;
if ($role === 'admin') {
    $displayRole = 'Administrator';
} elseif ($role === 'staff') {
    $displayRole = 'Staff';
}

// ========== RANGE FILTER (GLOBAL FOR CARDS + CHARTS) ==========
$validRanges = ['today', 'week', 'month', 'year', 'date'];
$range = $_GET['range'] ?? 'today';
if (!in_array($range, $validRanges)) {
    $range = 'today';
}

$specificDate = '';
if ($range === 'date') {
    $inputDate = $_GET['date'] ?? '';
    $dt = DateTime::createFromFormat('Y-m-d', $inputDate);
    if ($dt) {
        $specificDate = $dt->format('Y-m-d');
    } else {
        // fallback to today if invalid / empty
        $specificDate = date('Y-m-d');
    }
}

function buildDateCondition(string $column, string $range, string $specificDate = ''): string {
    switch ($range) {
        case 'today':
            // CRITICAL FIX: Use DATE() comparison for current date
            return "DATE($column) = CURDATE()";
        case 'week':
            return "YEARWEEK($column, 1) = YEARWEEK(CURDATE(), 1)";
        case 'month':
            return "YEAR($column) = YEAR(CURDATE()) AND MONTH($column) = MONTH(CURDATE())";
        case 'year':
            return "YEAR($column) = YEAR(CURDATE())";
        case 'date':
            if ($specificDate !== '') {
                return "DATE($column) = '" . $specificDate . "'";
            }
            return "1=1";
        default:
            return "1=1";
    }
}

function rangeLabel(string $range, string $specificDate = ''): string {
    switch ($range) {
        case 'today':
            return 'Today';
        case 'week':
            return 'This Week';
        case 'month':
            return 'This Month';
            return 'This Month';
        case 'year':
            return 'This Year';
        case 'date':
            if ($specificDate) {
                $dt = new DateTime($specificDate);
                return $dt->format('M d, Y');
            }
            return 'Specific Date';
        default:
            return 'Today';
    }
}
$rangeLabel = rangeLabel($range, $specificDate);

// Helper: check if table exists
function tableExists(mysqli $conn, string $tableName): bool {
    $safe = $conn->real_escape_string($tableName);
    $res  = $conn->query("SHOW TABLES LIKE '$safe'");
    return ($res && $res->num_rows > 0);
}

$hasTestsTable = tableExists($conn, 'patient_test_requests');
$hasTxnTable   = tableExists($conn, 'transactions');          
$hasInvTable   = tableExists($conn, 'inventory_items');

// ========== SUMMARY CARDS DATA ==========

// 1) Total Test Requests (by selected range)
$totalTests = 0;
if ($hasTestsTable) {
    // Using created_at for total tests
    $cond = buildDateCondition('created_at', $range, $specificDate);
    $sql  = "SELECT COUNT(*) AS c FROM patient_test_requests WHERE $cond";
    if ($res = $conn->query($sql)) {
        if ($row = $res->fetch_assoc()) {
            $totalTests = (int)$row['c'];
        }
    }
}

// 2) Total Revenue (by selected range)
$totalRevenue = 0.00;
if ($hasTestsTable) {
    // Using request_datetime for revenue
    $cond = buildDateCondition('request_datetime', $range, $specificDate); 
    $sql  = "SELECT SUM(total_amount) AS total FROM patient_test_requests WHERE $cond AND status IN ('Completed', 'Processing')";
    if ($res = $conn->query($sql)) {
        if ($row = $res->fetch_assoc()) {
            if ($row['total'] !== null) {
                $totalRevenue = (float)$row['total'];
            }
        }
    }
} else if ($hasTxnTable) { 
    // Fallback if dedicated transactions table is used
    $cond = buildDateCondition('txn_date', $range, $specificDate);
    $sql  = "SELECT SUM(amount) AS total FROM transactions WHERE $cond";
    if ($res = $conn->query($sql)) {
        if ($row = $res->fetch_assoc()) {
            if ($row['total'] !== null) {
                $totalRevenue = (float)$row['total'];
            }
        }
    }
}


// 3) Low Stock Items (inventory_items)
$LOW_STOCK_THRESHOLD = 5;
$lowStockItems = 0;
if ($hasInvTable) {
    $sql = "SELECT COUNT(*) AS c 
            FROM inventory_items 
            WHERE total_quantity <= $LOW_STOCK_THRESHOLD";
    if ($res = $conn->query($sql)) {
        if ($row = $res->fetch_assoc()) {
            $lowStockItems = (int)$row['c'];
        }
    }
}

// ========== RECENT TEST REQUESTS (bottom-left panel) ==========
$recentRequests = [];
if ($hasTestsTable) {
    // FIX: Show 5 MOST recent requests GLOBALLY, ignoring the Range filter
    $sql = "SELECT id, request_code, patient_name, status, total_amount, test_type, other_test_name, package_name, request_datetime, ordered_by, patient_age, department, priority, exec_addon, diab_addon, test_price, package_price
            FROM patient_test_requests
            ORDER BY created_at DESC
            LIMIT 5";
    if ($res = $conn->query($sql)) {
        while ($row = $res->fetch_assoc()) {
            $recentRequests[] = $row;
        }
    }
}



// ========== LOW STOCK ALERTS (bottom-right) ==========
$lowStockList = [];
if ($hasInvTable) {
    $sql = "SELECT item_name, total_quantity 
            FROM inventory_items
            WHERE total_quantity <= $LOW_STOCK_THRESHOLD
            ORDER BY total_quantity ASC
            LIMIT 3";
    if ($res = $conn->query($sql)) {
        while ($row = $res->fetch_assoc()) {
            $lowStockList[] = $row;
        }
    }
}

// ========== CHART DATA (depends on range) ==========

$testsChartLabels   = [];
$testsChartValues   = [];
$revenueChartLabels = [];
$revenueChartValues = [];

$today = new DateTime();
$currentYear  = (int)$today->format('Y');
$currentMonth = (int)$today->format('m');

switch ($range) {
    case 'today':
    case 'date':
        $dateForRange = ($range === 'date' && $specificDate)
            ? $specificDate
            : $today->format('Y-m-d');

        for ($h = 0; $h < 24; $h++) {
            $label = sprintf('%02d:00', $h);
            $testsChartLabels[]   = $label;
            $revenueChartLabels[] = $label;

            $testsCount = 0;
            if ($hasTestsTable) {
                $daySafe = $conn->real_escape_string($dateForRange);
                $sql = "SELECT COUNT(*) AS c
                        FROM patient_test_requests
                        WHERE DATE(created_at) = '$daySafe'
                          AND HOUR(created_at) = $h";
                if ($res = $conn->query($sql)) {
                    if ($row = $res->fetch_assoc()) {
                        $testsCount = (int)$row['c'];
                    }
                }
            }
            $testsChartValues[] = $testsCount;

            $revSum = 0;
            if ($hasTestsTable) {
                $daySafe = $conn->real_escape_string($dateForRange);
                $sql = "SELECT SUM(total_amount) AS total
                        FROM patient_test_requests
                        WHERE DATE(request_datetime) = '$daySafe'
                          AND HOUR(request_datetime) = $h
                          AND status IN ('Completed', 'Processing')";
                if ($res = $conn->query($sql)) {
                    if ($row = $res->fetch_assoc()) {
                        if (isset($row['total']) && $row['total'] !== null) { 
                            $revSum = (float)$row['total'];
                        }
                    }
                }
            } else if ($hasTxnTable) {
                $daySafe = $conn->real_escape_string($dateForRange);
                $sql = "SELECT SUM(amount) AS total
                        FROM transactions
                        WHERE DATE(txn_date) = '$daySafe'
                          AND HOUR(txn_date) = $h";
                if ($res = $conn->query($sql)) {
                    if ($row = $res->fetch_assoc()) {
                        if (isset($row['total']) && $row['total'] !== null) { 
                            $revSum = (float)$row['total'];
                        }
                    }
                }
            }
            $revenueChartValues[] = $revSum;
        }
        break;

    case 'week':
        $monday = new DateTime();
        $monday->modify('monday this week');
        for ($i = 0; $i < 7; $i++) {
            $d = clone $monday;
            $d->modify("+$i day");
            $day = $d->format('Y-m-d');
            $label = $d->format('D');

            $testsChartLabels[]   = $label;
            $revenueChartLabels[] = $label;

            $testsCount = 0;
            if ($hasTestsTable) {
                $daySafe = $conn->real_escape_string($day);
                $sql = "SELECT COUNT(*) AS c
                        FROM patient_test_requests
                        WHERE DATE(created_at) = '$daySafe'";
                if ($res = $conn->query($sql)) {
                    if ($row = $res->fetch_assoc()) {
                        $testsCount = (int)$row['c'];
                    }
                }
            }
            $testsChartValues[] = $testsCount;

            $revSum = 0;
            if ($hasTestsTable) {
                $daySafe = $conn->real_escape_string($day);
                $sql = "SELECT SUM(total_amount) AS total
                        FROM patient_test_requests
                        WHERE DATE(request_datetime) = '$daySafe'
                        AND status IN ('Completed', 'Processing')";
                if ($res = $conn->query($sql)) {
                    if ($row = $res->fetch_assoc()) {
                        if (isset($row['total']) && $row['total'] !== null) { 
                            $revSum = (float)$row['total'];
                        }
                    }
                }
            } else if ($hasTxnTable) {
                $daySafe = $conn->real_escape_string($day);
                $sql = "SELECT SUM(amount) AS total
                        FROM transactions
                        WHERE DATE(txn_date) = '$daySafe'";
                if ($res = $conn->query($sql)) {
                    if ($row = $res->fetch_assoc()) {
                        if (isset($row['total']) && $row['total'] !== null) { 
                            $revSum = (float)$row['total'];
                        }
                    }
                }
            }
            $revenueChartValues[] = $revSum;
        }
        break;

    case 'month':
        $daysInMonth = (int)$today->format('t');
        for ($d = 1; $d <= $daysInMonth; $d++) {
            $label = (string)$d;
            $dayString = sprintf('%04d-%02d-%02d', $currentYear, $currentMonth, $d);

            $testsChartLabels[]   = $label;
            $revenueChartLabels[] = $label;

            $testsCount = 0;
            if ($hasTestsTable) {
                $daySafe = $conn->real_escape_string($dayString);
                $sql = "SELECT COUNT(*) AS c
                        FROM patient_test_requests
                        WHERE DATE(created_at) = '$daySafe'";
                if ($res = $conn->query($sql)) {
                    if ($row = $res->fetch_assoc()) {
                        $testsCount = (int)$row['c'];
                    }
                }
            }
            $testsChartValues[] = $testsCount;

            $revSum = 0;
            if ($hasTestsTable) {
                $daySafe = $conn->real_escape_string($dayString);
                $sql = "SELECT SUM(total_amount) AS total
                        FROM patient_test_requests
                        WHERE DATE(request_datetime) = '$daySafe'
                        AND status IN ('Completed', 'Processing')";
                if ($res = $conn->query($sql)) {
                    if ($row = $res->fetch_assoc()) {
                        if (isset($row['total']) && $row['total'] !== null) { 
                            $revSum = (float)$row['total'];
                        }
                    }
                }
            } else if ($hasTxnTable) {
                $daySafe = $conn->real_escape_string($dayString);
                $sql = "SELECT SUM(amount) AS total
                        FROM transactions
                        WHERE DATE(txn_date) = '$daySafe'";
                if ($res = $conn->query($sql)) {
                    if ($row = $res->fetch_assoc()) {
                        if (isset($row['total']) && $row['total'] !== null) { 
                            $revSum = (float)$row['total'];
                        }
                    }
                }
            }
            $revenueChartValues[] = $revSum;
        }
        break;

    case 'year':
        $monthNames = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];
        for ($m = 1; $m <= 12; $m++) {
            $label = $monthNames[$m - 1];

            $testsChartLabels[]   = $label;
            $revenueChartLabels[] = $label;

            $testsCount = 0;
            if ($hasTestsTable) {
                $sql = "SELECT COUNT(*) AS c
                        FROM patient_test_requests
                        WHERE YEAR(created_at) = $currentYear
                          AND MONTH(created_at) = $m";
                if ($res = $conn->query($sql)) {
                    if ($row = $res->fetch_assoc()) {
                        $testsCount = (int)$row['c'];
                    }
                }
            }
            $testsChartValues[] = $testsCount;

            $revSum = 0;
            if ($hasTestsTable) {
                $sql = "SELECT SUM(total_amount) AS total
                        FROM patient_test_requests
                        WHERE YEAR(request_datetime) = $currentYear
                          AND MONTH(request_datetime) = $m
                          AND status IN ('Completed', 'Processing')";
                if ($res = $conn->query($sql)) {
                    if ($row = $res->fetch_assoc()) {
                        if (isset($row['total']) && $row['total'] !== null) { 
                            $revSum = (float)$row['total'];
                        }
                    }
                }
            } else if ($hasTxnTable) {
                $sql = "SELECT SUM(amount) AS total
                        FROM transactions
                        WHERE YEAR(txn_date) = $currentYear
                          AND MONTH(txn_date) = $m";
                if ($res = $conn->query($sql)) {
                    if ($row = $res->fetch_assoc()) {
                        if (isset($row['total']) && $row['total'] !== null) { 
                            $revSum = (float)$row['total'];
                        }
                    }
                }
            }
            $revenueChartValues[] = $revSum;
        }
        break;

    default:
        $dateForRange = $today->format('Y-m-d');
        for ($h = 0; $h < 24; $h++) {
            $label = sprintf('%02d:00', $h);
            $testsChartLabels[]   = $label;
            $revenueChartLabels[] = $label;
            $testsChartValues[]   = 0;
            $revenueChartValues[] = 0;
        }
}

// ======== END CHART DATA ========
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <title>P and A Laboratory | Dashboard</title>

    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet" />

    <link
        rel="stylesheet"
        href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css"
    />

    <link rel="stylesheet" href="../css/dashboard.css" />
    <style>
        /* CSS ADDITION for Dashboard Request Card Icon */
        .request-card {
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .request-card > div:first-child {
            /* Allows the left side (details) to expand */
            flex-grow: 1; 
            cursor: default; /* Remove pointer cursor from this area */
        }
        .request-actions-container {
            display: flex;
            align-items: center;
            gap: 8px;
            /* Ensures amount and icon stay together on the right */
            flex-shrink: 0;
            padding-left: 10px;
            /* FIX for Vertical display of date/amount */
            flex-direction: column; 
            align-items: flex-end; 
            gap: 2px;
        }
        .request-amount-row {
            display: flex; /* Keep price and icon side-by-side */
            align-items: center;
            gap: 5px;
        }
        .request-amount {
            font-weight: 600;
        }
        .request-date-small {
            font-size: 10px;
            color: #9ca3af;
        }
        .btn-info-view {
            background: none;
            border: none;
            color: #3b82f6; /* Blue icon color */
            cursor: pointer;
            font-size: 16px;
            padding: 5px;
            border-radius: 4px;
            transition: background-color 0.2s;
        }
        .btn-info-view:hover {
            background-color: #eff6ff;
        }
        
        /* Invoice Modal CSS */
        .modal-overlay {
            position: fixed; /* Anchor to viewport */
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.5);
            display: none; 
            justify-content: center;
            align-items: center;
            z-index: 10000;
        }
        .modal-overlay.open {
            display: flex !important; /* Force modal visible when open */
        }
        .modal-content.invoice-content {
            max-width: 450px; 
            padding: 0;
            overflow: hidden;
        }
        #invoiceContent {
            padding: 20px;
            overflow-y: auto;
            max-height: 80vh;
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
    <a href="dashboard.php" class="nav-item active">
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

                <div class="search-box">
                    <i class="fas fa-search"></i>
                    <input
                        type="text"
                        id="globalSearch"
                        placeholder="Search"
                    />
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

        <main class="content">
            <section class="page-header">
                <h1>Dashboard</h1>
                <p>Welcome back! Here’s what’s happening in P and A Laboratory today.</p>
            </section>

            <section class="range-row">
                <label>
                    Range:
                    <select id="rangeSelect" class="range-select">
                        <option value="today" <?php if($range==='today') echo 'selected'; ?>>Today</option>
                        <option value="week"  <?php if($range==='week')  echo 'selected'; ?>>This Week</option>
                        <option value="month" <?php if($range==='month') echo 'selected'; ?>>This Month</option>
                        <option value="year"  <?php if($range==='year')  echo 'selected'; ?>>This Year</option>
                        <option value="date"  <?php if($range==='date')  echo 'selected'; ?>>Specific Date</option>
                    </select>
                </label>
                <label>
                    Specific date:
                    <input
                        type="date"
                        id="globalDate"
                        value="<?php echo ($range === 'date' ? htmlspecialchars($specificDate) : ''); ?>"
                    />
                </label>
            </section>

            <section class="summary-grid">
                <article class="summary-card">
                    <div class="summary-text">
                        <p class="summary-label">
                            Total Test Requests
                            <br>
                            <small style="font-size:11px; color:#6b7280;">
                                (<?php echo htmlspecialchars($rangeLabel); ?>)
                            </small>
                        </p>
                        <p class="summary-value">
                            <?php echo (int)$totalTests; ?>
                        </p>
                        <div class="summary-trend positive">
                            <i class="fas fa-arrow-trend-up"></i>
                            <span>+12%</span>
                        </div>
                    </div>
                    <div class="summary-icon summary-icon-blue">
                        <i class="far fa-file-lines"></i>
                    </div>
                </article>

                <article class="summary-card">
                    <div class="summary-text">
                        <p class="summary-label">
                            Total Revenue
                            <br>
                            <small style="font-size:11px; color:#6b7280;">
                                (<?php echo htmlspecialchars($rangeLabel); ?>)
                            </small>
                        </p>
                        <p class="summary-value">
                            ₱<?php echo number_format($totalRevenue, 2); ?>
                        </p>
                        <div class="summary-trend positive">
                            <i class="fas fa-peso-sign"></i>
                        </div>
                    </div>
                    <div class="summary-icon summary-icon-green">
                        <i class="fas fa-peso-sign"></i>
                    </div>
                </article>

                <article class="summary-card">
                    <div class="summary-text">
                        <p class="summary-label">
                            Low Stock<br>Items
                        </p>
                        <p class="summary-value">
                            <?php echo (int)$lowStockItems; ?>
                        </p>
                        <div class="summary-trend negative">
                            <i class="fas fa-arrow-trend-down"></i>
                            <span>+3</span>
                        </div>
                    </div>
                    <div class="summary-icon summary-icon-orange">
                        <i class="fas fa-box"></i>
                    </div>
                </article>
            </section>

            <section class="charts-grid">
                <div class="panel chart-panel">
                    <div class="panel-header">
                        <span class="panel-title">Test Requests Trend</span>
                    </div>
                    <canvas id="testsChart"></canvas>
                </div>

                <div class="panel chart-panel">
                    <div class="panel-header">
                        <span class="panel-title">Revenue</span>
                    </div>
                    <canvas id="revenueChart"></canvas>
                </div>
            </section>

            <section class="bottom-grid">
                <div class="panel panel-recent">
                    <div class="panel-header">
                        <span class="panel-title">Recent Test Requests</span>
                    </div>

                    <div id="recentRequestsContainer">
                        <?php if (!empty($recentRequests)): ?>
                            <?php foreach ($recentRequests as $req): 
                                $testDisplay = htmlspecialchars($req['test_type'] ?? 'Test');
                                if ($req['test_type'] === 'OTHERS' && !empty($req['other_test_name'])) {
                                    $testDisplay = htmlspecialchars($req['other_test_name']);
                                }
                                if (!empty($req['package_name']) && $req['package_name'] !== 'NONE') {
                                    $testDisplay .= ' + ' . htmlspecialchars($req['package_name']);
                                }
                                $displayDate = (new DateTime($req['request_datetime']))->format('M d, Y');
                            ?>
                                <div class="request-card view-info-card" data-id="<?php echo (int)$req['id']; ?>">
                                    <div>
                                        <div class="request-top-row">
                                            <span class="request-id" style="color: #0ea5e9;">
                                                REQ-<?php echo str_pad($req['id'], 3, '0', STR_PAD_LEFT); ?>
                                            </span>
                                            <span class="status-chip <?php echo (strtolower($req['status']) === 'completed') ? 'status-completed' : 'status-pending'; ?>">
                                                <?php echo htmlspecialchars($req['status']); ?>
                                            </span>
                                        </div>
                                        <p class="request-name"><?php echo htmlspecialchars($req['patient_name']); ?></p>
                                        
                                        <p class="request-test"><?php echo $testDisplay; ?></p>
                                    </div>
                                    
                                    <div class="request-actions-container">
                                        <div class="request-amount-row">
                                            <div class="request-amount">
                                                ₱<?php echo number_format((float)$req['total_amount'], 2); ?>
                                            </div>
                                            <button class="btn-info-view" data-id="<?php echo (int)$req['id']; ?>" title="View Details/Receipt">
                                                <i class="fas fa-eye"></i>
                                            </button>
                                        </div>
                                        <span class="request-date-small">
                                            <?php echo htmlspecialchars($displayDate); ?>
                                        </span>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <div class="request-card">
                                <div>
                                    <div class="request-top-row">
                                        <span class="request-id">TR-001</span>
                                        <span class="status-chip status-completed">completed</span>
                                    </div>
                                    <p class="request-name">Juan Dela Cruz</p>
                                    <p class="request-test">Hematology - CBC</p>
                                </div>
                                <div class="request-actions-container">
                                    <div class="request-amount-row">
                                        <div class="request-amount">₱350</div>
                                        <button class="btn-info-view" disabled title="View Details/Receipt"><i class="fas fa-eye"></i></button>
                                    </div>
                                    <span class="request-date-small">Dec 01, 2025</span>
                                </div>
                            </div>

                            <div class="request-card">
                                <div>
                                    <div class="request-top-row">
                                        <span class="request-id">TR-002</span>
                                        <span class="status-chip status-pending">pending</span>
                                    </div>
                                    <p class="request-name">Maria Santos</p>
                                    <p class="request-test">Clinical Chemistry - FBS</p>
                                </div>
                                <div class="request-actions-container">
                                    <div class="request-amount-row">
                                        <div class="request-amount">₱180</div>
                                        <button class="btn-info-view" disabled title="View Details/Receipt"><i class="fas fa-eye"></i></button>
                                    </div>
                                    <span class="request-date-small">Dec 01, 2025</span>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <aside class="panel panel-lowstock-small">
                    <div class="panel-header">
                        <div class="panel-header-left">
                            <span class="panel-icon-outline warn">
                                <i class="fas fa-triangle-exclamation"></i>
                            </span>
                            <span class="panel-title">Low Stock Alerts</span>
                        </div>
                    </div>

                    <div id="lowStockContainer">
                        <?php if (!empty($lowStockList)): ?>
                            <?php foreach ($lowStockList as $item): ?>
                                <div class="small-stock-card">
                                    <h4><?php echo htmlspecialchars($item['item_name']); ?></h4>
                                    <div class="small-stock-row">
                                        <span class="small-stock-label">
                                            Current: <?php echo (int)$item['total_quantity']; ?> units
                                        </span>
                                        <span class="small-stock-min">Min: <?php echo $LOW_STOCK_THRESHOLD; ?></span>
                                    </div>
                                    <div class="small-progress-bar">
                                        <?php
                                        $percent = 0;
                                        if ($LOW_STOCK_THRESHOLD > 0) {
                                            $percent = min(100, round(($item['total_quantity'] / $LOW_STOCK_THRESHOLD) * 100));
                                        }
                                        ?>
                                        <div class="small-progress-fill" style="width: <?php echo $percent; ?>%;"></div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <div class="small-stock-card">
                                <h4>Blood Collection Tubes</h4>
                                <div class="small-stock-row">
                                    <span class="small-stock-label">Current: 25 pcs</span>
                                    <span class="small-stock-min">Min: 50</span>
                                    <span class="small-stock-min">Min: 50</span>
                                </div>
                                <div class="small-progress-bar">
                                    <div class="small-progress-fill" style="width: 50%;"></div>
                                </div>
                            </div>

                            <div class="small-stock-card">
                                <h4>Reagent - Glucose</h4>
                                <div class="small-stock-row">
                                    <span class="small-stock-label">Current: 2 bottles</span>
                                    <span class="small-stock-min">Min: 5</span>
                                </div>
                                <div class="small-progress-bar">
                                    <div class="small-progress-fill" style="width: 40%;"></div>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                </aside>
            </section>
        </main>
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

<script>
    window.testsChartData = {
        labels: <?php echo json_encode($testsChartLabels); ?>,
        data:   <?php echo json_encode($testsChartValues); ?>
    };
    window.revenueChartData = {
        labels: <?php echo json_encode($revenueChartLabels); ?>,
        data:   <?php echo json_encode($revenueChartValues); ?>
    };
</script>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script src="../js/dashboard.js"></script>
</body>
</html>