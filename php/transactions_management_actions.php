<?php
session_start();
require_once 'db_connect.php'; // Your database connection file

header('Content-Type: application/json'); // Respond in JSON format

// Check if logged in
if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'message' => 'User not logged in.']);
    exit();
}

$action = $_POST['action'] ?? '';
$user_id = $_SESSION['user_id'];
$user_role = $_SESSION['role'];

// Helper function to insert an activity log
function logActivity($conn, $user_id, $action, $details) {
    $log_user_id = $user_id ?? 0; 
    $stmt = $conn->prepare("INSERT INTO activity_logs (user_id, action, details) VALUES (?, ?, ?)");
    $stmt->bind_param("iss", $log_user_id, $action, $details);
    $stmt->execute();
    $stmt->close();
}

switch ($action) {
    case 'save_movement':
        // Handles "Supply In", "Supply Out", and "Add New Item"
        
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
            logActivity($conn, $user_id, 'CATEGORY_ADD', "New category '{$category_name}' added.");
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

            // Log activity
            logActivity($conn, $user_id, "ITEM_MOVEMENT_{$movement_type}", 
                "Item ID: {$item_id}, Qty: {$quantity_effect}, Lot: {$lot_number}");
            
            echo json_encode(['success' => true, 'message' => "Supply {$movement_type} recorded successfully."]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Error recording movement: ' . $conn->error]);
        }
        $stmt_mv->close();
        break;

    case 'edit_item':
        // Handles editing item details (not movement)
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
            logActivity($conn, $user_id, 'ITEM_UPDATE', "Item ID: {$item_id} updated details.");
            echo json_encode(['success' => true, 'message' => 'Item updated successfully.']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Error updating item: ' . $conn->error]);
        }
        $stmt->close();
        break;

    case 'delete_item':
        // Only allow admin to delete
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
            logActivity($conn, $user_id, 'ITEM_DELETE', "Item ID: {$item_id} deleted.");
            echo json_encode(['success' => true, 'message' => 'Item and all associated movements deleted successfully.']);
        } catch (Exception $e) {
            $conn->rollback();
            echo json_encode(['success' => false, 'message' => 'Transaction failed: ' . $e->getMessage()]);
        }
        break;

    default:
        echo json_encode(['success' => false, 'message' => 'Invalid action specified.']);
        break;
}

$conn->close();
?>