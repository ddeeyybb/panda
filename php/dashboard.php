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

$hasTestsTable = tableExists($conn, 'patient_test_requests');  // future module
$hasTxnTable   = tableExists($conn, 'transactions');           // future module
$hasInvTable   = tableExists($conn, 'inventory_items');

// ========== SUMMARY CARDS DATA ==========

// 1) Total Test Requests (by selected range)
$totalTests = 0;
if ($hasTestsTable) {
    $cond = buildDateCondition('created_at', $range, $specificDate); // adjust column name later if needed
    $sql  = "SELECT COUNT(*) AS c FROM patient_test_requests WHERE $cond";
    if ($res = $conn->query($sql)) {
        if ($row = $res->fetch_assoc()) {
            $totalTests = (int)$row['c'];
        }
    }
}

// 2) Total Revenue (by selected range)
$totalRevenue = 0.00;
if ($hasTxnTable) {
    $cond = buildDateCondition('txn_date', $range, $specificDate); // adjust column name later if needed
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
    $cond = buildDateCondition('created_at', $range, $specificDate);
    $sql = "SELECT id, request_code, patient_name, status, total_amount
            FROM patient_test_requests
            WHERE $cond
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
        // Hourly for the chosen day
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
            if ($hasTxnTable) {
                $daySafe = $conn->real_escape_string($dateForRange);
                $sql = "SELECT SUM(amount) AS total
                        FROM transactions
                        WHERE DATE(txn_date) = '$daySafe'
                          AND HOUR(txn_date) = $h";
                if ($res = $conn->query($sql)) {
                    if ($row = $res->fetch_assoc() && $row['total'] !== null) {
                        $revSum = (float)$row['total'];
                    }
                }
            }
            $revenueChartValues[] = $revSum;
        }
        break;

    case 'week':
        // This week: Mon–Sun
        $monday = new DateTime();
        $monday->modify('monday this week');
        for ($i = 0; $i < 7; $i++) {
            $d = clone $monday;
            $d->modify("+$i day");
            $day = $d->format('Y-m-d');
            $label = $d->format('D'); // Mon, Tue, ...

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
            if ($hasTxnTable) {
                $daySafe = $conn->real_escape_string($day);
                $sql = "SELECT SUM(amount) AS total
                        FROM transactions
                        WHERE DATE(txn_date) = '$daySafe'";
                if ($res = $conn->query($sql)) {
                    if ($row = $res->fetch_assoc() && $row['total'] !== null) {
                        $revSum = (float)$row['total'];
                    }
                }
            }
            $revenueChartValues[] = $revSum;
        }
        break;

    case 'month':
        // Current month: 1..days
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
            if ($hasTxnTable) {
                $daySafe = $conn->real_escape_string($dayString);
                $sql = "SELECT SUM(amount) AS total
                        FROM transactions
                        WHERE DATE(txn_date) = '$daySafe'";
                if ($res = $conn->query($sql)) {
                    if ($row = $res->fetch_assoc() && $row['total'] !== null) {
                        $revSum = (float)$row['total'];
                    }
                }
            }
            $revenueChartValues[] = $revSum;
        }
        break;

    case 'year':
        // Current year: Jan..Dec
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
            if ($hasTxnTable) {
                $sql = "SELECT SUM(amount) AS total
                        FROM transactions
                        WHERE YEAR(txn_date) = $currentYear
                          AND MONTH(txn_date) = $m";
                if ($res = $conn->query($sql)) {
                    if ($row = $res->fetch_assoc() && $row['total'] !== null) {
                        $revSum = (float)$row['total'];
                    }
                }
            }
            $revenueChartValues[] = $revSum;
        }
        break;

    default:
        // fallback: behave like "today" hourly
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

    <!-- Google Font -->
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet" />

    <!-- Font Awesome -->
    <link
        rel="stylesheet"
        href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css"
    />

    <!-- Custom CSS -->
    <link rel="stylesheet" href="../css/dashboard.css" />
</head>
<body>
<div class="app">

    <!-- SIDEBAR -->
    <aside class="sidebar">
        <div class="sidebar-header">
            <div class="logo-circle">
                <img src="../src/img/panda2.png" alt="pandalogo">
            </div>
        </div>

        <nav class="nav-menu">
            <!-- Single dashboard for both roles -->
            <a href="dashboard.php" class="nav-item active">
                <i class="fas fa-chart-line"></i>
                <span>Dashboard</span>
            </a>

            <!-- Common for admin + staff -->
            <a href="inventory_view.php" class="nav-item">
                <i class="fas fa-boxes-stacked"></i>
                <span>Inventory</span>
            </a>
            <a href="patient_test_requests.php" class="nav-item">
                <i class="fas fa-file-invoice-dollar"></i>
                <span>Patient Test Request</span>
            </a>
            <a href="#" class="nav-item">
                <i class="fas fa-flask"></i>
                <span>Laboratory Test Results</span>
            </a>
            <a href="#" class="nav-item">
                <i class="fas fa-chart-pie"></i>
                <span>Transactions Management</span>
            </a>

            <!-- Admin-only items -->
            <?php if ($role === 'admin'): ?>
                <a href="#" class="nav-item">
                    <i class="fas fa-users-cog"></i>
                    <span>User Management</span>
                </a>
                <a href="#" class="nav-item">
                    <i class="fas fa-list-check"></i>
                    <span>Activity Logs</span>
                </a>
            <?php endif; ?>

            <!-- Logout -->
            <a href="logout.php" class="nav-item logout-item">
                <i class="fas fa-right-from-bracket"></i>
                <span>Logout</span>
            </a>
        </nav>
    </aside>

    <!-- MAIN AREA -->
    <div class="main">

        <!-- TOPBAR -->
        <header class="topbar">
            <div class="topbar-left">
                <!-- Sidebar toggle button -->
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
                        <!-- Full name + role from session -->
                        <div class="user-name"><?php echo htmlspecialchars($fullname); ?></div>
                        <div class="user-role"><?php echo htmlspecialchars($displayRole); ?></div>
                    </div>
                </div>
            </div>
        </header>

        <!-- CONTENT -->
        <main class="content">
            <!-- Page title -->
            <section class="page-header">
                <h1>Dashboard</h1>
                <p>Welcome back! Here’s what’s happening in P and A Laboratory today.</p>
            </section>

            <!-- GLOBAL RANGE + DATE PICKER -->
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

            <!-- SUMMARY KPI CARDS (3 cards row) -->
            <section class="summary-grid">
                <!-- Total Test Requests -->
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

                <!-- Total Revenue -->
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
                            <i class="fas fa-arrow-trend-up"></i>
                            <span>+8%</span>
                        </div>
                    </div>
                    <div class="summary-icon summary-icon-green">
                        <i class="fas fa-dollar-sign"></i>
                    </div>
                </article>

                <!-- Low Stock Items -->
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

            <!-- CHARTS / DIAGRAMS SUMMARY -->
            <section class="charts-grid">
                <!-- Line chart for tests -->
                <div class="panel chart-panel">
                    <div class="panel-header">
                        <span class="panel-title">Test Requests Trend</span>
                    </div>
                    <canvas id="testsChart"></canvas>
                </div>

                <!-- Revenue trend chart -->
                <div class="panel chart-panel">
                    <div class="panel-header">
                        <span class="panel-title">Revenue</span>
                    </div>
                    <canvas id="revenueChart"></canvas>
                </div>
            </section>

            <!-- BOTTOM GRID: Recent Test Requests (left) + Low Stock Alerts (right) -->
            <section class="bottom-grid">
                <!-- Recent Test Requests -->
                <div class="panel panel-recent">
                    <div class="panel-header">
                        <span class="panel-title">Recent Test Requests</span>
                    </div>

                    <div id="recentRequestsContainer">
                        <?php if (!empty($recentRequests)): ?>
                            <?php foreach ($recentRequests as $req): ?>
                                <a
                                    href="../php/patient_test_request.php?id=<?php echo (int)$req['id']; ?>"
                                    class="request-card-link"
                                >
                                    <div class="request-card">
                                        <div>
                                            <div class="request-top-row">
                                                <span class="request-id">
                                                    TR-<?php echo str_pad($req['id'], 3, '0', STR_PAD_LEFT); ?>
                                                </span>
                                                <span class="status-chip <?php echo ($req['status'] === 'completed') ? 'status-completed' : 'status-pending'; ?>">
                                                    <?php echo htmlspecialchars($req['status']); ?>
                                                </span>
                                            </div>
                                            <p class="request-name"><?php echo htmlspecialchars($req['patient_name']); ?></p>
                                            <p class="request-test"><?php echo htmlspecialchars($req['test_name']); ?></p>
                                        </div>
                                        <div class="request-amount">
                                            ₱<?php echo number_format((float)$req['total_amount'], 2); ?>
                                        </div>
                                    </div>
                                </a>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <!-- Original static design as fallback -->
                            <div class="request-card">
                                <div>
                                    <div class="request-top-row">
                                        <span class="request-id">TR-001</span>
                                        <span class="status-chip status-completed">completed</span>
                                    </div>
                                    <p class="request-name">Juan Dela Cruz</p>
                                    <p class="request-test">Hematology - CBC</p>
                                </div>
                                <div class="request-amount">₱350</div>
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
                                <div class="request-amount">₱180</div>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Low Stock Alerts (right side) -->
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
                            <!-- Original static samples as fallback -->
                            <div class="small-stock-card">
                                <h4>Blood Collection Tubes</h4>
                                <div class="small-stock-row">
                                    <span class="small-stock-label">Current: 25 pcs</span>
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

<!-- Pass chart data from PHP to JS -->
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

<!-- Chart.js CDN -->
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<!-- Custom JS -->
<script src="../js/dashboard.js"></script>
</body>
</html>

