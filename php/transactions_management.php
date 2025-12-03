<?php
session_start();
require_once 'db_connect.php'; // Ensure this path is correct

// Redirect if not logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: ../html/login.html");
    exit();
}

// Get user info
$role        = $_SESSION['role'] ?? '';
$fullname    = $_SESSION['fullname'] ?? 'User';
$dashboardLink = '../php/dashboard.php';

// ROLE DISPLAY FORMAT
$displayRole = $role;
if ($role === 'admin') {
    $displayRole = 'Administrator';
} elseif ($role === 'staff') {
    $displayRole = 'Staff';
}

// --- DATA FETCHING ---

// 1. FETCH CATEGORIES (for filter and modal)
$categories = [];
$catSql  = "SELECT id, name FROM inventory_categories ORDER BY name";
$catRes  = $conn->query($catSql);
if ($catRes) {
    while ($row = $catRes->fetch_assoc()) {
        $categories[] = $row;
    }
}

// 2. FETCH CURRENT INVENTORY ITEMS (for the main table)
$itemSql = "SELECT i.*, c.name AS category_name
            FROM inventory_items i
            LEFT JOIN inventory_categories c ON i.category_id = c.id
            ORDER BY c.name, i.item_name";
$result = $conn->query($itemSql);

// 3. FETCH RECENT INVENTORY MOVEMENTS (for the history log)
$movementSql = "SELECT 
    m.*, 
    i.item_name, 
    u.fullname AS user_name
FROM 
    inventory_movements m
LEFT JOIN 
    inventory_items i ON m.item_id = i.id
LEFT JOIN
    users u ON m.user_id = u.user_id /* Assumes users PK is user_id */
ORDER BY m.movement_date DESC
LIMIT 50";
$movementsResult = $conn->query($movementSql);


// 4. SUMMARY STATS & FINANCIALS
$totalItems      = 0;
$lowStockItems   = 0;
$categoryCount   = 0;
$totalRevenue    = 0.00;
$totalStockValue = 0.00; // Final computed value of inventory on hand

// --- Calculation Section ---

// Total items count
$statTotalRes = $conn->query("SELECT COUNT(*) AS c FROM inventory_items");
if ($statTotalRes && $statTotalRes->num_rows > 0) {
    $totalItems = (int)$statTotalRes->fetch_assoc()['c'];
}

// Low stock items count
$LOW_STOCK_THRESHOLD = 5;
$statLowRes = $conn->query(
    "SELECT COUNT(*) AS c 
    FROM inventory_items 
    WHERE total_quantity <= $LOW_STOCK_THRESHOLD"
);
if ($statLowRes && $statLowRes->num_rows > 0) {
    $lowStockItems = (int)$statLowRes->fetch_assoc()['c'];
}

// Categories count
$statCatRes = $conn->query("SELECT COUNT(*) AS c FROM inventory_categories");
if ($statCatRes && $statCatRes->num_rows > 0) {
    $categoryCount = (int)$statCatRes->fetch_assoc()['c'];
}

// Total Revenue from completed/processing test requests
$revenueSql = "SELECT SUM(total_amount) AS revenue FROM patient_test_requests WHERE status IN ('Completed', 'Processing')";
$revenueRes = $conn->query($revenueSql);
if ($revenueRes && $revenueRes->num_rows > 0) {
    $totalRevenue = (float)($revenueRes->fetch_assoc()['revenue'] ?? 0.00);
}

// Recalculate total stock value needed for the summary card (must run after $result fetch)
if ($result && $result->num_rows > 0) {
    $result->data_seek(0); // Rewind the main result set to recalculate total stock value accurately
    while ($row = $result->fetch_assoc()) {
        $itemIdForAgg = (int)$row['id'];
        $totalQty = (int)($row['total_quantity'] ?? 0);
        
        $mvSql = "
            SELECT 
                SUM(CASE WHEN movement_type = 'IN' THEN quantity ELSE 0 END) AS in_qty,
                SUM(CASE WHEN movement_type = 'IN' THEN total_price ELSE 0 END) AS in_value
            FROM inventory_movements
            WHERE item_id = $itemIdForAgg
        ";
        $mvRes = $conn->query($mvSql);
        $avgPrice = (float)($row['price_per_unit'] ?? 0);
        
        if ($mvRes && $mvRes->num_rows > 0) {
            $mvRow    = $mvRes->fetch_assoc();
            $inQty    = (int)($mvRow['in_qty'] ?? 0);
            $inValue  = (float)($mvRow['in_value'] ?? 0);
            if ($inQty > 0 && $inValue > 0) {
                $avgPrice = $inValue / $inQty; // Weighted average cost
            }
        }
        $totalStockValue += ($totalQty * $avgPrice);
    }
    $result->data_seek(0); // Rewind the main result set again before displaying the table
}


// --- HTML START ---
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <title>P and A Laboratory | Transactions Management</title>

    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet" />

    <link rel="stylesheet"
        href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css"/>

    <link rel="stylesheet" href="../css/dashboard.css" />
    <link rel="stylesheet" href="../css/transactions_management.css" /> 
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
            <a href="transactions_management.php" class="nav-item active">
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

        <main class="content inventory-content">
            
            <section class="inventory-header">
                <div>
                    <h1>Transaction Management</h1>
                    <p>Overview of inventory value and financial transactions.</p>
                </div>

                <button id="btnAddItem" class="inv-add-btn" type="button">
                    <i class="fas fa-plus"></i>
                    Add New Item
                </button>
            </section>
            
            <hr>

            <section class="inv-summary-grid">
                <article class="inv-summary-card">
                    <p class="inv-summary-label">Total Items</p>
                    <p class="inv-summary-value"><?php echo $totalItems; ?></p>
                </article>

                <article class="inv-summary-card">
                    <p class="inv-summary-label">Total Revenue (Completed/Processing)</p>
                    <p class="inv-summary-value financial">₱ <?php echo number_format($totalRevenue, 2); ?></p>
                </article>

                <article class="inv-summary-card">
                    <p class="inv-summary-label">Total Stock Value (Cost)</p>
                    <p class="inv-summary-value financial">₱ <?php echo number_format($totalStockValue, 2); ?></p>
                </article>

                <article class="inv-summary-card">
                    <p class="inv-summary-label">Low Stock Items</p>
                    <p class="inv-summary-value low"><?php echo $lowStockItems; ?></p>
                </article>

                <article class="inv-summary-card">
                    <p class="inv-summary-label">Categories</p>
                    <p class="inv-summary-value"><?php echo $categoryCount; ?></p>
                </article>
            </section>
            
            <hr>
            
            <section class="inv-search-strip">
                <div class="inv-search-box">
                    <i class="fas fa-search"></i>
                    <input type="text" id="inventorySearch" placeholder="Search item or lot number">
                </div>

                <div class="inv-search-actions">
                    <div class="inv-filter-wrapper">
                        <i class="fas fa-filter"></i>
                        <select id="categoryFilter">
                            <option value="all">All Categories</option>
                            <?php foreach ($categories as $cat): ?>
                                <option value="<?php echo htmlspecialchars($cat['name']); ?>">
                                    <?php echo htmlspecialchars($cat['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <button class="btn-secondary inv-export-btn" type="button">
                        <i class="fas fa-download"></i>
                        Export
                    </button>
                </div>
            </section>

            <section class="inv-table-card">
                <div class="inv-table-header-row">
                    <div>
                        <h2>Current Stock Status</h2>
                        <p>Inventory on hand, ready for supply movements (IN/OUT).</p>
                    </div>
                </div>

                <div class="inventory-table-wrapper" style="overflow-x:auto;">
                    <table class="inventory-table">
                        <thead>
                        <tr>
                            <th>Item Name</th>
                            <th>Category</th>
                            <th>Supplier</th>
                            <th>Lot #</th>
                            <th>Expiration</th>
                            <th>Total Supply Left</th>
                            <th>Unit</th>
                            <th>Avg. Unit Cost (₱)</th>
                            <th>Total Value (₱)</th>
                            <th>Remarks</th>
                            <th>Actions</th>
                        </tr>
                        </thead>
                        <tbody id="inventoryBody">
                        <?php if ($result && $result->num_rows > 0): ?>
                            <?php while ($row = $result->fetch_assoc()): ?>
                                <?php
                                // Re-calculate average price and total value for display consistency
                                $pricePerUnit = (float)($row['price_per_unit'] ?? 0); 
                                $totalQty     = (int)($row['total_quantity'] ?? 0);

                                $itemIdForAgg = (int)$row['id'];
                                $mvSql = "
                                    SELECT 
                                        SUM(CASE WHEN movement_type = 'IN' THEN quantity ELSE 0 END) AS in_qty,
                                        SUM(CASE WHEN movement_type = 'IN' THEN total_price ELSE 0 END) AS in_value
                                    FROM inventory_movements
                                    WHERE item_id = $itemIdForAgg
                                ";
                                $mvRes = $conn->query($mvSql);
                                $avgPrice = $pricePerUnit; 
                                if ($mvRes && $mvRes->num_rows > 0) {
                                    $mvRow    = $mvRes->fetch_assoc();
                                    $inQty    = (int)($mvRow['in_qty'] ?? 0);
                                    $inValue  = (float)($mvRow['in_value'] ?? 0);
                                    if ($inQty > 0 && $inValue > 0) {
                                        $avgPrice = $inValue / $inQty; 
                                    }
                                }
                                $itemTotalValue = $totalQty * $avgPrice;
                                $unitValue  = $row['unit'] ?? 'pcs';
                                
                                $rowClass = ($totalQty <= $LOW_STOCK_THRESHOLD) ? 'low-stock' : '';
                                ?>
                                <tr
                                    class="<?php echo $rowClass; ?>"
                                    data-item-id="<?php echo $row['id']; ?>"
                                    data-category-name="<?php echo htmlspecialchars($row['category_name'] ?? ''); ?>"
                                    data-category-id="<?php echo $row['category_id'] ?? ''; ?>"
                                    data-item-name="<?php echo htmlspecialchars($row['item_name'] ?? ''); ?>"
                                    data-supplier="<?php echo htmlspecialchars($row['supplier'] ?? ''); ?>"
                                    data-lot="<?php echo htmlspecialchars($row['lot_number'] ?? ''); ?>"
                                    data-expiration="<?php echo $row['expiration_date'] ?? ''; ?>"
                                    data-remarks="<?php echo htmlspecialchars($row['remarks'] ?? ''); ?>"
                                    data-total="<?php echo $totalQty; ?>"
                                    data-price="<?php echo $pricePerUnit; ?>"
                                    data-unit="<?php echo htmlspecialchars($unitValue); ?>"
                                >
                                    <td>
                                        <div class="inv-item-name">
                                            <span class="main-name"><?php echo htmlspecialchars($row['item_name'] ?? 'N/A'); ?></span>
                                        </div>
                                    </td>
                                    <td><?php echo htmlspecialchars($row['category_name'] ?? 'N/A'); ?></td>
                                    <td><?php echo htmlspecialchars($row['supplier'] ?? ''); ?></td>
                                    <td><?php echo htmlspecialchars($row['lot_number'] ?? ''); ?></td>
                                    <td><?php echo htmlspecialchars($row['expiration_date'] ?? ''); ?></td>
                                    <td><?php echo $totalQty; ?></td>
                                    <td><?php echo htmlspecialchars($unitValue); ?></td>
                                    <td><?php echo number_format($avgPrice, 2); ?></td>
                                    <td><?php echo number_format($itemTotalValue, 2); ?></td>
                                    <td><?php echo htmlspecialchars($row['remarks'] ?? ''); ?></td>
                                    <td class="inventory-actions-col">
                                        <button class="btn-mini btn-in" data-action="in" type="button" title="Supply In">
                                            <i class="fas fa-arrow-down"></i>
                                        </button>
                                        <button class="btn-mini btn-out" data-action="out" type="button" title="Supply Out">
                                            <i class="fas fa-arrow-up"></i>
                                        </button>
                                        <button class="btn-mini btn-edit" data-action="edit" type="button" title="Edit Item Details">
                                            <i class="fas fa-pen"></i>
                                        </button>
                                        <?php if ($role === 'admin'): ?>
                                            <button class="btn-mini btn-delete" data-action="delete" type="button" title="Delete Item">
                                                <i class="fas fa-trash"></i>
                                            </button>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr><td colspan="11">No items yet. Click “Add New Item” to start.</td></tr>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>

            <hr>
            
            <section class="inv-table-card">
                <div class="inv-table-header-row">
                    <div>
                        <h2>Recent Movement History</h2>
                        <p>A log of the last 50 supply transactions (in or out).</p>
                    </div>
                </div>

                <div class="inventory-table-wrapper" style="overflow-x:auto;">
                    <table class="inventory-table">
                        <thead>
                            <tr>
                                <th>Date/Time</th>
                                <th>Item Name</th>
                                <th>Type</th>
                                <th>Quantity</th>
                                <th>Lot #</th>
                                <th>Unit Cost (₱)</th>
                                <th>Total Paid (₱)</th>
                                <th>Reason / Notes</th>
                                <th>Recorded By</th>
                            </tr>
                        </thead>
                        <tbody id="movementBody">
                        <?php if ($movementsResult && $movementsResult->num_rows > 0): ?>
                            <?php while ($mv = $movementsResult->fetch_assoc()): ?>
                                <tr>
                                    <td><?php echo date('Y-m-d H:i', strtotime($mv['movement_date'])); ?></td>
                                    <td><?php echo htmlspecialchars($mv['item_name'] ?? 'N/A'); ?></td>
                                    <td>
                                        <span class="movement-type movement-<?php echo strtolower($mv['movement_type'] ?? 'unknown'); ?>">
                                            <?php echo $mv['movement_type'] ?? 'N/A'; ?>
                                        </span>
                                    </td>
                                    <td><?php echo ($mv['quantity'] ?? 0) . ' ' . ($mv['unit'] ?? 'pcs'); ?></td>
                                    <td><?php echo htmlspecialchars($mv['lot_number'] ?? ''); ?></td>
                                    <td><?php echo number_format($mv['price_per_unit'] ?? 0, 2); ?></td>
                                    <td><?php echo number_format($mv['total_price'] ?? 0, 2); ?></td>
                                    <td><?php echo htmlspecialchars($mv['action_reason'] ?? $mv['notes'] ?? ''); ?></td>
                                    <td><?php echo htmlspecialchars($mv['user_name'] ?? 'System/Unknown'); ?></td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr><td colspan="9">No movements recorded yet.</td></tr>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>
        </main>
    </div>
</div>

<div class="modal-overlay" id="inventoryModal">
    <div class="modal-content">
        <div class="modal-header">
            <h2 id="modalTitle">Supply In</h2>
            <button class="modal-close" id="modalClose" type="button">
                <i class="fas fa-times"></i>
            </button>
        </div>

        <form id="inventoryForm">
            <input type="hidden" name="action" value="save_movement">
            <input type="hidden" name="mode" id="formMode">
            <input type="hidden" name="item_id" id="formItemId">

            <div class="form-row" id="rowCategoryItem">
                <label>
                    Category
                    <input list="categoryList" name="category_name" id="formCategoryName" required>
                    <datalist id="categoryList">
                        <?php foreach ($categories as $cat): ?>
                            <option value="<?php echo htmlspecialchars($cat['name']); ?>"></option>
                        <?php endforeach; ?>
                    </datalist>
                </label>
                <label>
                    Reagent / Item
                    <input type="text" name="item_name" id="formItemName" required>
                </label>
                <label>
                    Supplier
                    <input type="text" name="supplier" id="formSupplier" required>
                </label>
            </div>

            <div class="form-row" id="quantityRow">
                <label id="movementDateLabel">
                    Date
                    <input type="datetime-local" name="movement_date" id="formMovementDate" required>
                </label>
                <label>
                    Quantity
                    <input type="number" min="1" name="quantity" id="formQuantity">
                </label>
                <label>
                    Unit
                    <input type="text" name="unit" id="formUnit" placeholder="pcs, box, bottle" required>
                </label>
            </div>

            <div class="form-row">
                <label>
                    Lot #
                    <input type="text" name="lot_number" id="formLot" required>
                </label>
                <label>
                    Expiration Date
                    <input type="date" name="expiration_date" id="formExpiration" required>
                </label>
                <label>
                    Total Supply Left
                    <input type="number" min="0" name="new_total" id="formNewTotal">
                </label>
            </div>

            <div class="form-row">
                <label id="outActionLabel" style="display:none;">
                    Reason of Supply Out
                    <input type="text" name="movement_action" id="formMovementAction" placeholder="e.g., Used for Patient X, Spoiled/Expired">
                </label>
                <label>
                    Price per Unit (₱)
                    <input type="number" name="price_per_unit" id="formPrice" step="0.01" min="0.01" required>
                </label>
                <label>
                    Total Paid Value (₱)
                    <input type="number" name="total_price" id="formMoveTotal" step="0.01" min="0">
                </label>
            </div>

            <div class="form-row">
                <label>
                    Notes
                    <input type="text" name="notes" id="formNotes" placeholder="Optional extra details/supplier invoice #">
                </label>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn-secondary" id="modalCancel">Cancel</button>
                <button type="submit" class="btn-primary" id="modalSubmitBtn">Save</button>
            </div>
        </form>
    </div>
</div>

<script src="../js/transactions_management.js"></script>
</body>
</html>