<?php
session_start();
// The script relies on 'db_connect.php' existing and initializing a $conn object.

header('Content-Type: application/json'); // Respond in JSON format

// --- CRITICAL CONNECTION AND SESSION CHECKS ---
try {
    require_once 'db_connect.php'; 
    
    // Check if $conn object exists and is connected (prevents "Network error" if db_connect fails)
    if (!isset($conn) || $conn->connect_error) {
        throw new Exception("Database connection failed: " . ($conn->connect_error ?? 'Connection object not initialized.'));
    }

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => 'Server Configuration Error: Could not establish database connection.', 'error_detail' => $e->getMessage()]);
    exit();
}

// Check if logged in
if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['status' => 'error', 'message' => 'User not logged in.']);
    exit();
}

// --- ACTION HANDLING ---
$action = $_POST['action'] ?? $_GET['action'] ?? '';
$user_id = $_SESSION['user_id'];
$user_role = $_SESSION['role'];

// Only allow Admins to access the logs fetching page and associated actions
if (($action === 'fetch_logs' || $action === '') && $user_role !== 'admin') {
     http_response_code(403);
     echo json_encode(['status' => 'error', 'message' => 'Access denied. Administrator privileges required.']);
     exit();
}


// Helper function to insert an activity log.
function logActivity($conn, $user_id, $action_type, $details, $log_datetime = null) {
    $log_user_id = $user_id ?? 0;
    $log_datetime = $log_datetime ?? date('Y-m-d H:i:s'); 
    
    $stmt = $conn->prepare("INSERT INTO activity_log (user_id, action_type, description, log_datetime) VALUES (?, ?, ?, ?)");
    $stmt->bind_param("isss", $log_user_id, $action_type, $details, $log_datetime);
    $stmt->execute();
    $stmt->close();
}

// --- START ACTION SWITCH ---
switch ($action) {
    
    case 'fetch_logs':
        // LOGIC TO FETCH AND RETURN LOGS WITH USER DETAILS
        $filters = [
            'search' => $_GET['search'] ?? '',
            'action_type' => $_GET['action_type'] ?? '',
            'date' => $_GET['date'] ?? '',
        ];
        
        $whereClauses = [];
        $params = [];
        $types = '';

        // Search filter (description, IP Address, and Fullname)
        if (!empty($filters['search'])) {
            $search = '%' . $filters['search'] . '%';
            $whereClauses[] = "(AL.description LIKE ? OR AL.ip_address LIKE ? OR U.fullname LIKE ?)";
            $params[] = $search;
            $params[] = $search;
            $params[] = $search;
            $types .= 'sss';
        }
        
        // Action Type filter
        if (!empty($filters['action_type']) && $filters['action_type'] !== 'ALL') {
            $whereClauses[] = "AL.action_type = ?";
            $params[] = $filters['action_type'];
            $types .= 's';
        }

        // Date filter
        if (!empty($filters['date'])) {
            $whereClauses[] = "DATE(AL.log_datetime) = ?";
            $params[] = $filters['date'];
            $types .= 's';
        }

        $whereSql = count($whereClauses) > 0 ? " WHERE " . implode(' AND ', $whereClauses) : "";
        
        $logSql = "
            SELECT 
                AL.log_datetime, AL.user_id, AL.action_type, AL.description, AL.ip_address,
                COALESCE(U.fullname, 'System/Unknown') AS fullname, 
                COALESCE(U.role, 'N/A') AS role, 
                COALESCE(U.status, 'N/A') AS status
            FROM activity_log AL
            LEFT JOIN users U ON AL.user_id = U.user_id 
            $whereSql
            ORDER BY AL.log_datetime DESC
            LIMIT 200
        ";

        // --- START DIAGNOSTIC CODE ---
        // 1. Prepare SQL by replacing ? with parameters for inspection
        $debug_sql = $logSql;
        $debug_params = $params;
        
        foreach ($debug_params as $param) {
            $value = is_string($param) ? "'" . $conn->real_escape_string($param) . "'" : $param;
            $debug_sql = preg_replace('/\?/', $value, $debug_sql, 1);
        }

        // 2. Output the raw query instead of executing it
        echo json_encode(['status' => 'debug', 'query' => $debug_sql, 'note' => 'Copy this query and run it in phpMyAdmin to check for errors or zero results.']);
        exit();
        // --- END DIAGNOSTIC CODE ---

        // The try-catch block below remains but is currently bypassed by the exit() above.
        try {
            // ... (Original database execution logic)
        } catch (Exception $e) {
            http_response_code(500);
            echo json_encode(['status' => 'error', 'message' => 'Database query failed.', 'error_detail' => $e->getMessage()]);
        }
        break;
        
    case 'save_movement':
        // ... (save_movement logic remains the same)
        $mode            = $_POST['mode'] ?? ''; 
        $item_id         = (int)($_POST['item_id'] ?? 0);
        $category_name   = trim($_POST['category_name'] ?? '');
        $item_name       = trim($_POST['item_name'] ?? '');
        $supplier        = trim($_POST['supplier'] ?? '');
        $lot_number      = trim($_POST['lot_number'] ?? '');
        $expiration_date = $_POST['expiration_date'] ?? null;
        $unit            = trim($_POST['unit'] ?? 'pcs');
        $price_per_unit  = (float)($_POST['price_per_unit'] ?? 0.00);
        $quantity        = (int)($_POST['quantity'] ?? 0);
        $total_price     = (float)($_POST['total_price'] ?? 0.00);
        $movement_action = trim($_POST['movement_action'] ?? null); 
        $movement_date   = $_POST['movement_date'] ?? date('Y-m-d H:i:s');
        $notes           = trim($_POST['notes'] ?? '');
        
        // --- 1. Find or Create Category ---
        $cat_id = 0;
        $stmt = $conn->prepare("SELECT id FROM inventory_categories WHERE name = ?");
        $stmt->bind_param("s", $category_name);
        $stmt->execute();
        $res = $stmt->get_result();
        if ($res->num_rows > 0) {
            $cat_id = $res->fetch_assoc()['id'];
        } else {
            $stmt_insert = $conn->prepare("INSERT INTO inventory_categories (name) VALUES (?)");
            $stmt_insert->bind_param("s", $category_name);
            $stmt_insert->execute();
            $cat_id = $stmt_insert->insert_id;
            $stmt_insert->close();
            // LOG: CATEGORY_ADD
            logActivity($conn, $user_id, 'CATEGORY_ADD', "New category '{$category_name}' added.", date('Y-m-d H:i:s'));
        }
        $stmt->close();

        // --- 2. Add New Item if mode is 'add' or item_id is 0 ---
        if ($mode === 'add' || $item_id === 0) {
            $stmt = $conn->prepare("INSERT INTO inventory_items 
                (item_name, category_id, supplier, lot_number, expiration_date, price_per_unit, unit, remarks, total_quantity) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("sisssdssi", 
                $item_name, $cat_id, $supplier, $lot_number, $expiration_date, 
                $price_per_unit, $unit, $notes, $quantity); 
            
            if ($stmt->execute()) {
                $item_id = $stmt->insert_id;
                $stmt->close();
                $mode = 'in'; 
            } else {
                echo json_encode(['success' => false, 'message' => 'Error adding new item: ' . $conn->error]);
                exit();
            }
        }
        
        // --- 3. Process Movement (IN/OUT) ---
        $movement_type = ($mode === 'in' || $mode === 'add') ? 'IN' : 'OUT';
        $quantity_effect = $movement_type === 'IN' ? $quantity : -$quantity;
        
        if ($quantity <= 0) {
             echo json_encode(['success' => false, 'message' => 'Quantity must be greater than zero.']);
             exit();
        }

        // Insert into inventory_movements
        $stmt_mv = $conn->prepare("INSERT INTO inventory_movements 
            (item_id, movement_type, quantity, unit, price_per_unit, total_price, lot_number, expiration_date, action_reason, notes, user_id, movement_date) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt_mv->bind_param("isidddssssis", 
            $item_id, $movement_type, $quantity, $unit, $price_per_unit, $total_price, 
            $lot_number, $expiration_date, $movement_action, $notes, $user_id, $movement_date);

        if ($stmt_mv->execute()) {
            
            // Update total_quantity in inventory_items
            $update_sql = "UPDATE inventory_items SET total_quantity = total_quantity + ? WHERE id = ?";
            $stmt_upd = $conn->prepare($update_sql);
            $stmt_upd->bind_param("ii", $quantity_effect, $item_id);
            $stmt_upd->execute();
            $stmt_upd->close();

            // LOG: ITEM_MOVEMENT_IN or ITEM_MOVEMENT_OUT - using the form's $movement_date
            logActivity($conn, $user_id, "ITEM_MOVEMENT_{$movement_type}", 
                "Item ID: {$item_id}, Qty: {$quantity_effect}, Lot: {$lot_number}", $movement_date);
            
            echo json_encode(['success' => true, 'message' => "Supply {$movement_type} recorded successfully."]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Error recording movement: ' . $conn->error]);
        }
        $stmt_mv->close();
        break;

    case 'edit_item':
        // ... (edit_item logic remains the same)
        $item_id         = (int)($_POST['item_id'] ?? 0);
        $category_name   = trim($_POST['category_name'] ?? '');
        $item_name       = trim($_POST['item_name'] ?? '');
        $supplier        = trim($_POST['supplier'] ?? '');
        $lot_number      = trim($_POST['lot_number'] ?? '');
        $expiration_date = $_POST['expiration_date'] ?? null;
        $unit            = trim($_POST['unit'] ?? 'pcs');
        $total_quantity  = (int)($_POST['new_total'] ?? 0); 
        $price_per_unit  = (float)($_POST['price_per_unit'] ?? 0.00);
        $remarks         = trim($_POST['notes'] ?? ''); 

        if ($item_id === 0) {
            echo json_encode(['success' => false, 'message' => 'Invalid Item ID.']);
            exit();
        }

        // Find Category ID first 
        $cat_id = 0;
        $stmt = $conn->prepare("SELECT id FROM inventory_categories WHERE name = ?");
        $stmt->bind_param("s", $category_name);
        $stmt->execute();
        $res = $stmt->get_result();
        if ($res->num_rows > 0) {
            $cat_id = $res->fetch_assoc()['id'];
        } else {
            echo json_encode(['success' => false, 'message' => 'Invalid Category Name.']);
            exit();
        }
        $stmt->close();
        
        $update_sql = "UPDATE inventory_items SET 
            item_name = ?, category_id = ?, supplier = ?, lot_number = ?, 
            expiration_date = ?, price_per_unit = ?, unit = ?, total_quantity = ?, remarks = ?
            WHERE id = ?";
            
        $stmt = $conn->prepare($update_sql);
        $stmt->bind_param("sisssdssii", 
            $item_name, $cat_id, $supplier, $lot_number, 
            $expiration_date, $price_per_unit, $unit, $total_quantity, $remarks, $item_id);

        if ($stmt->execute()) {
            // LOG: ITEM_UPDATE - using system time
            logActivity($conn, $user_id, 'ITEM_UPDATE', "Item ID: {$item_id} updated details.", date('Y-m-d H:i:s'));
            echo json_encode(['success' => true, 'message' => 'Item updated successfully.']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Error updating item: ' . $conn->error]);
        }
        $stmt->close();
        break;

    case 'delete_item':
        // ... (delete_item logic remains the same)
        if ($user_role !== 'admin') {
            echo json_encode(['success' => false, 'message' => 'Access denied. Only Administrators can delete items.']);
            exit();
        }
        
        $item_id = (int)($_POST['item_id'] ?? 0);

        if ($item_id === 0) {
            echo json_encode(['success' => false, 'message' => 'Invalid Item ID.']);
            exit();
        }
        
        $conn->begin_transaction();
        try {
            // Delete related movements first
            $stmt_mv = $conn->prepare("DELETE FROM inventory_movements WHERE item_id = ?");
            $stmt_mv->bind_param("i", $item_id);
            $stmt_mv->execute();
            $stmt_mv->close();

            // Delete the item
            $stmt_item = $conn->prepare("DELETE FROM inventory_items WHERE id = ?");
            $stmt_item->bind_param("i", $item_id);
            $stmt_item->execute();
            $stmt_item->close();

            $conn->commit();
            // LOG: ITEM_DELETE - using system time
            logActivity($conn, $user_id, 'ITEM_DELETE', "Item ID: {$item_id} deleted.", date('Y-m-d H:i:s'));
            echo json_encode(['success' => true, 'message' => 'Item and all associated movements deleted successfully.']);
        } catch (Exception $e) {
            $conn->rollback();
            echo json_encode(['success' => false, 'message' => 'Transaction failed: ' . $e->getMessage()]);
        }
        break;

    default:
        http_response_code(400); // Set status code to Bad Request
        echo json_encode(['status' => 'error', 'message' => 'Invalid or missing action specified.']);
        break;
}

$conn->close();
?>