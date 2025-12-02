<?php
// php/inventory_actions.php
session_start();
header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['status' => 'error', 'message' => 'Not authorized']);
    exit;
}

require_once 'db_connect.php';

$action = $_POST['action'] ?? '';
$role   = $_SESSION['role'] ?? 'staff'; // default staff if not set

/**
 * Resolve category_name to category_id.
 * If the category does not exist, it will be created.
 */
function getOrCreateCategoryId(mysqli $conn, string $categoryName): ?int {
    $categoryName = trim($categoryName);
    if ($categoryName === '') {
        return null;
    }

    $stmt = $conn->prepare("SELECT id FROM inventory_categories WHERE name = ? LIMIT 1");
    $stmt->bind_param("s", $categoryName);
    $stmt->execute();
    $res = $stmt->get_result();
    if ($res && $res->num_rows > 0) {
        $row = $res->fetch_assoc();
        $stmt->close();
        return (int)$row['id'];
    }
    $stmt->close();

    $stmtInsert = $conn->prepare("INSERT INTO inventory_categories (name) VALUES (?)");
    $stmtInsert->bind_param("s", $categoryName);
    if (!$stmtInsert->execute()) {
        $stmtInsert->close();
        return null;
    }
    $newId = $stmtInsert->insert_id;
    $stmtInsert->close();
    return (int)$newId;
}

if ($action === 'save_movement') {

    $mode             = $_POST['mode'] ?? '';
    $itemId           = isset($_POST['item_id']) ? (int)$_POST['item_id'] : 0;
    $categoryName     = trim($_POST['category_name'] ?? '');
    $itemName         = trim($_POST['item_name'] ?? '');
    $supplier         = trim($_POST['supplier'] ?? '');
    $lotNumber        = trim($_POST['lot_number'] ?? '');
    $expiration       = $_POST['expiration_date'] ?? null;
    $remarks          = trim($_POST['remarks'] ?? ''); // form no longer has this; will be used mainly for OUT reason
    $quantity         = isset($_POST['quantity']) && $_POST['quantity'] !== '' ? (int)$_POST['quantity'] : null;
    $movementDate     = $_POST['movement_date'] ?? '';
    $newTotal         = isset($_POST['new_total']) && $_POST['new_total'] !== '' ? (int)$_POST['new_total'] : null;
    $pricePerUnit     = isset($_POST['price_per_unit']) && $_POST['price_per_unit'] !== ''
                            ? (float)$_POST['price_per_unit']
                            : 0.00;
    $movementAction   = trim($_POST['movement_action'] ?? '');
    $manualTotalPrice = isset($_POST['total_price']) && $_POST['total_price'] !== ''
                            ? (float)$_POST['total_price']
                            : null;
    $unit             = trim($_POST['unit'] ?? '');
    $notes            = trim($_POST['notes'] ?? '');

    if ($movementDate === '') {
        $movementDate = date('Y-m-d H:i:s');
    } else {
        $movementDate = str_replace('T', ' ', $movementDate);
        if (strlen($movementDate) === 16) {
            $movementDate .= ':00';
        }
    }

    if ($expiration === '') {
        $expiration = null;
    }

    // ========== ADD NEW ITEM ==========
    if ($mode === 'add') {

        // Server-side validation for new item
        if (
            $categoryName === '' ||
            $itemName === ''   ||
            $supplier === ''   ||
            $lotNumber === ''  ||
            empty($expiration) ||
            $quantity === null || $quantity <= 0 ||
            $pricePerUnit <= 0 ||
            $unit === ''       ||
            $manualTotalPrice === null || $manualTotalPrice <= 0
        ) {
            echo json_encode([
                'status'  => 'error',
                'message' => 'Please fill Category, Item/Reagent, Supplier, Lot #, Expiration Date, Quantity, Unit, Price per Unit, and Total Paid Value.'
            ]);
            exit;
        }

        $categoryId = getOrCreateCategoryId($conn, $categoryName);
        if ($categoryId === null) {
            echo json_encode(['status' => 'error', 'message' => 'Unable to resolve category.']);
            exit;
        }

        $totalQty = $quantity;

        $stmt = $conn->prepare("INSERT INTO inventory_items
            (category_id, item_name, supplier, lot_number, expiration_date, remarks, total_quantity, price_per_unit, unit)
            VALUES (?,?,?,?,?,?,?,?,?)");
        $stmt->bind_param(
            "isssssids",
            $categoryId,
            $itemName,
            $supplier,
            $lotNumber,
            $expiration,
            $remarks,
            $totalQty,
            $pricePerUnit,
            $unit
        );

        if (!$stmt->execute()) {
            echo json_encode(['status' => 'error', 'message' => 'Error inserting item: ' . $conn->error]);
            exit;
        }
        $newItemId = $stmt->insert_id;
        $stmt->close();

        // Log IN movement (first stock)
        $movementTotal = $manualTotalPrice;
        $stmt2 = $conn->prepare("INSERT INTO inventory_movements
            (item_id, movement_type, quantity, unit, movement_date, remarks, unit_price, total_price, notes)
            VALUES (?, 'IN', ?, ?, ?, ?, ?, ?, ?)");
        $stmt2->bind_param(
            "iisssdds",
            $newItemId,
            $quantity,
            $unit,
            $movementDate,
            $remarks,
            $pricePerUnit,
            $movementTotal,
            $notes
        );

        $stmt2->execute();
        $stmt2->close();

        echo json_encode(['status' => 'success', 'message' => 'Item added successfully.']);
        exit;
    }

    // ========== IN / OUT / EDIT EXISTING ITEM ==========
    if (!in_array($mode, ['in', 'out', 'edit'], true) || $itemId === 0) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid mode or item ID.']);
        exit;
    }

    // Fetch current item details
    $res = $conn->query("SELECT * FROM inventory_items WHERE id = $itemId");
    if (!$res || $res->num_rows === 0) {
        echo json_encode(['status' => 'error', 'message' => 'Item not found.']);
        exit;
    }
    $itemRow = $res->fetch_assoc();

    $currQty        = (int)$itemRow['total_quantity'];
    $currentCatId   = (int)$itemRow['category_id'];
    $currentName    = $itemRow['item_name'];
    $currentSupp    = $itemRow['supplier'];
    $currentLot     = $itemRow['lot_number'];
    $currentExp     = $itemRow['expiration_date'];
    $currentRemarks = $itemRow['remarks'];
    $currPrice      = (float)$itemRow['price_per_unit'];
    $currentUnit    = $itemRow['unit'];

    if ($pricePerUnit <= 0) {
        $pricePerUnit = $currPrice;
    }

    if ($categoryName !== '') {
        $categoryId = getOrCreateCategoryId($conn, $categoryName);
        if ($categoryId === null) {
            echo json_encode(['status' => 'error', 'message' => 'Unable to resolve category.']);
            exit;
        }
    } else {
        $categoryId = $currentCatId;
    }

    // Remarks is mainly "Reason of Supply Out"
    if ($mode === 'out' && $movementAction !== '') {
        $remarks = 'Reason: ' . $movementAction;
    }

    $unitToUse = ($unit !== '') ? $unit : $currentUnit;
    if ($unitToUse === '') {
        $unitToUse = 'pcs';
    }

    $newQty = $currQty;

    if ($mode === 'in' || $mode === 'out') {
        if ($quantity === null || $quantity <= 0) {
            echo json_encode(['status' => 'error', 'message' => 'Quantity must be greater than zero.']);
            exit;
        }

        if ($mode === 'in') {
            $newQty = $currQty + $quantity;

            if ($manualTotalPrice === null || $manualTotalPrice <= 0) {
                echo json_encode(['status' => 'error', 'message' => 'Total Paid Value is required for Supply In.']);
                exit;
            }
        } else { // out
            if ($quantity > $currQty) {
                echo json_encode(['status' => 'error', 'message' => 'Cannot supply out more than available stock.']);
                exit;
            }
            $newQty = $currQty - $quantity;

            if ($manualTotalPrice === null || $manualTotalPrice <= 0) {
                $manualTotalPrice = $quantity * $pricePerUnit;
            }
        }
    }

    if ($mode === 'edit') {
        if ($newTotal !== null && $newTotal >= 0) {
            $newQty = $newTotal;
        }
    }

    $finalItemName = ($itemName   !== '') ? $itemName   : $currentName;
    $finalSupplier = ($supplier   !== '') ? $supplier   : $currentSupp;
    $finalLot      = ($lotNumber  !== '') ? $lotNumber  : $currentLot;
    $finalExp      = ($expiration !== null && $expiration !== '') ? $expiration : $currentExp;
    $finalRemarks  = ($remarks    !== '') ? $remarks    : $currentRemarks;
    $finalUnit     = $unitToUse;

    $stmtUpdate = $conn->prepare("UPDATE inventory_items
                            SET category_id = ?, item_name = ?, supplier = ?, lot_number = ?,
                                expiration_date = ?, remarks = ?, total_quantity = ?, price_per_unit = ?, unit = ?
                            WHERE id = ?");
    $stmtUpdate->bind_param(
        "isssssidsi",
        $categoryId,
        $finalItemName,
        $finalSupplier,
        $finalLot,
        $finalExp,
        $finalRemarks,
        $newQty,
        $pricePerUnit,
        $finalUnit,
        $itemId
    );

    if (!$stmtUpdate->execute()) {
        echo json_encode(['status' => 'error', 'message' => 'Error updating item: ' . $conn->error]);
        exit;
    }
    $stmtUpdate->close();

    // Log movement for IN / OUT
    if ($mode === 'in' || $mode === 'out') {
        $mType         = ($mode === 'in') ? 'IN' : 'OUT';
        $movementTotal = $manualTotalPrice ?? ($quantity * $pricePerUnit);

        $stmt2 = $conn->prepare("INSERT INTO inventory_movements
            (item_id, movement_type, quantity, unit, movement_date, remarks, unit_price, total_price, notes)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt2->bind_param(
            "isissddss",
            $itemId,
            $mType,
            $quantity,
            $unitToUse,
            $movementDate,
            $remarks,
            $pricePerUnit,
            $movementTotal,
            $notes
        );
        $stmt2->execute();
        $stmt2->close();
    }

    echo json_encode(['status' => 'success', 'message' => 'Inventory updated.']);
    exit;
}

// ========== DELETE ITEM ==========
if ($action === 'delete_item') {
    if ($role !== 'admin') {
        echo json_encode(['status' => 'error', 'message' => 'You are not allowed to delete items.']);
        exit;
    }

    $itemId = isset($_POST['item_id']) ? (int)$_POST['item_id'] : 0;
    if ($itemId === 0) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid item ID.']);
        exit;
    }

    $conn->query("DELETE FROM inventory_movements WHERE item_id = $itemId");
    $conn->query("DELETE FROM inventory_items WHERE id = $itemId");

    echo json_encode(['status' => 'success', 'message' => 'Item deleted.']);
    exit;
}

echo json_encode(['status' => 'error', 'message' => 'Unknown action.']);
