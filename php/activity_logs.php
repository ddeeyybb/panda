<?php
// php/Activity_Logs.php (Main Viewer)
session_start();
require_once 'db_connect.php'; // Assumed connection file

// Redirect if not logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: ../html/login.html");
    exit();
}

// ========== USER INFO & ROLE CHECK ==========
$role     = $_SESSION['role']     ?? '';
$fullname = $_SESSION['fullname'] ?? ($_SESSION['username'] ?? 'User');
$dashboardLink = '../php/dashboard.php';

// Only allow Admins to access this page
if ($role !== 'admin') {
    // Redirect non-admins back to dashboard or show an error
    header("Location: $dashboardLink");
    exit();
}

$displayRole = 'Administrator'; // Confirmed admin role here

// --- Define possible action types for the filter dropdown ---
$actionTypes = [
    'ALL',
    'LOGIN_SUCCESS',
    'REQUEST_SAVED',
    'REQUEST_DELETED',
    'INVENTORY_UPDATE',
    'USER_EDITED',
    'LOGOUT'
];

// --- Define date range shortcuts for the filter dropdown ---
$dateRanges = [
    'ALL' => 'All Time',
    'TODAY' => 'Today',
    'YESTERDAY' => 'Yesterday',
    'LAST_7_DAYS' => 'Last 7 Days (Last Week)',
    'LAST_30_DAYS' => 'Last 30 Days (1 Month)',
];

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>P and A Laboratory | Activity Logs</title>

    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet" />

    <link rel="stylesheet"
             href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css"/>

    <!-- External CSS for global and local styles -->
    <link rel="stylesheet" href="../css/dashboard.css" />
    <link rel="stylesheet" href="../css/Activity_Logs.css" /> 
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

            <a href="laboratory_test_results.php" class="nav-item">
                <i class="fas fa-flask"></i>
                <span>Laboratory Test Results</span>
            </a>
            <a href="#" class="nav-item">
                <i class="fas fa-chart-pie"></i>
                <span>Transactions Management</span>
            </a>

            <?php if ($role === 'admin'): ?>
                <a href="user_management.php" class="nav-item">
                    <i class="fas fa-users-cog"></i>
                    <span>User Management</span>
                </a>
                <!-- NOTE: Corrected typo in href from activiy_logs.php to Activity_Logs.php -->
                <a href="Activity_Logs.php" class="nav-item active">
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
                    <h1>System Activity Logs</h1>
                    <p>Audit trail of all critical user actions and system events.</p>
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

        <main class="content log-content">
            <!-- Filter Strip for Logs (Controlled by JS) -->
            <section class="log-filter-strip">
                <div class="log-search-box">
                    <i class="fas fa-search"></i>
                    <input type="text" id="logSearchInput" placeholder="Search...">
                </div>

                <div class="log-filter-actions">
                    <select id="logActionFilter" class="log-filter-select">
                        <?php foreach ($actionTypes as $type): ?>
                            <option value="<?php echo htmlspecialchars($type); ?>">
                                <?php echo htmlspecialchars($type === 'ALL' ? 'All Actions' : str_replace('_', ' ', $type)); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    
                    <!-- NEW DATE RANGE SELECTOR -->
                    <select id="logDateRangeFilter" class="log-filter-select">
                        <?php foreach ($dateRanges as $value => $label): ?>
                            <option value="<?php echo htmlspecialchars($value); ?>">
                                <?php echo htmlspecialchars($label); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>

                    <input type="date" id="logDateInput" class="log-date-input">

                </div>
            </section>

            <section class="log-table-card">
                <div class="log-table-wrapper">
                    <table class="log-table">
                        <thead>
                            <tr>
                                <th>User</th>
                                <th>Timestamp</th>
                                <th>Role</th>
                                <th>Status</th> 
                                <th>Action Type</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody id="activityLogsTableBody">
                            <!-- Logs will be loaded here by JavaScript (activity_logs.js) -->
                            <tr>
                                <td colspan="8" style="text-align: center; color: #9ca3af; padding: 20px;">
                                    Loading activity logs...
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
        </main>
    </div>
</div>
<!-- JS dependencies for dynamic loading and filtering -->
<script src="../js/activity_logs.js"></script>
</body>
</html>