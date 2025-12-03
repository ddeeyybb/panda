<?php
// php/user_management.php (Main Viewer)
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
    header("Location: $dashboardLink");
    exit();
}

$displayRole = 'Administrator';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>P and A Laboratory | User Management</title>

    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet" />

    <link rel="stylesheet"
             href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css"/>

    <!-- External CSS for global and local styles -->
    <link rel="stylesheet" href="../css/dashboard.css" />
    <link rel="stylesheet" href="../css/User_Management.css" /> 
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
                <a href="user_management.php" class="nav-item active">
                    <i class="fas fa-users-cog"></i>
                    <span>User Management</span>
                </a>
                <a href="Activity_Logs.php" class="nav-item">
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
                    <h1>User Management</h1>
                    <p>Manage all system users, roles, and access permissions.</p>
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

        <main class="content user-content">
            <!-- Controls and Filters -->
            <section class="user-control-strip">
                <div class="user-search-box">
                    <i class="fas fa-search"></i>
                    <input type="text" id="userSearchInput" placeholder="Search by name, username, or role">
                </div>

                <div class="user-actions">
                    <select id="userRoleFilter" class="user-filter-select">
                        <option value="ALL">All Roles</option>
                        <option value="admin">Admin</option>
                        <option value="lab_tech">Lab Technician</option>
                        <option value="staff">Staff</option>
                    </select>

                    <button id="addNewUserButton" class="btn-primary" type="button">
                        <i class="fas fa-user-plus"></i> Add New User
                    </button>
                </div>
            </section>

            <!-- User Table -->
            <section class="user-table-card">
                <div class="user-table-wrapper">
                    <table class="user-table">
                        <thead>
                            <tr>
                                <th>Name</th>
                                <th>Role</th>
                                <th>Status</th>
                                <th>Last Login</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody id="userTableBody">
                            <!-- User data loaded here by JavaScript -->
                            <tr>
                                <td colspan="6" style="text-align: center; color: #9ca3af; padding: 20px;">
                                    Loading user data...
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div id="userPagination" class="user-pagination">
                    <!-- Pagination controls loaded here -->
                </div>
            </section>
        </main>
    </div>
</div>

<!-- Add/Edit User Modal -->
<div id="userModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h2 id="modalTitle">Add New User</h2>
            <span class="close-button">&times;</span>
        </div>
        <form id="userForm">
            <input type="hidden" id="userId" name="user_id">
            
            <div class="form-group">
                <label for="fullName">Full Name</label>
                <input type="text" id="fullName" name="full_name" required>
            </div>

            <div class="form-group">
                <label for="email">Email</label>
                <input type="email" id="email" name="email" required>
            </div>

            <div class="form-group">
                <label for="role">Role</label>
                <select id="role" name="role" required>
                    <option value="staff">Staff</option>
                    <option value="lab_tech">Lab Technician</option>
                    <option value="admin">Admin</option>
                </select>
            </div>

            <div class="form-group">
                <label for="status">Status</label>
                <select id="status" name="status" required>
                    <option value="active">Active</option>
                    <option value="inactive">Inactive</option>
                    <option value="suspended">Suspended</option>
                </select>
            </div>
            
            <div class="form-group">
                <label for="password">Password (Leave blank to keep existing)</label>
                <input type="password" id="password" name="password">
            </div>

            <div id="formMessage" class="form-message"></div>

            <div class="form-actions">
                <button type="submit" id="modalSubmitButton" class="btn-primary">Save User</button>
                <button type="button" class="btn-secondary close-button">Cancel</button>
            </div>
        </form>
    </div>
</div>


<!-- JS dependencies for dynamic loading and filtering -->
<script src="../js/user_management.js"></script>
</body>
</html>