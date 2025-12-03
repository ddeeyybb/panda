<?php
// php/User_management_actions.php
// Handles CRUD operations for User Management using MySQLi Prepared Statements.

session_start();
require_once 'db_connect.php'; 
header('Content-Type: application/json');

// --- Security Check ---
// Only allow logged-in administrators to access this endpoint
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] !== 'admin')) {
    http_response_code(403);
    echo json_encode(['status' => 'error', 'message' => 'Access Denied: Administrator privileges required.']);
    exit();
}

// Get the request method and attempt to read JSON input
$method = $_SERVER['REQUEST_METHOD'];
$input = json_decode(file_get_contents('php://input'), true);
$action = $input['action'] ?? $_GET['action'] ?? null; 

// --- Utility Functions ---

/**
 * Validates and sanitizes data for user creation/update.
 */
function validate_input($data, $is_new = false) {
    $errors = [];

    if (empty($data['full_name'])) { $errors[] = 'Full name is required.'; }
    if (empty($data['email']) || !filter_var($data['email'], FILTER_VALIDATE_EMAIL)) { $errors[] = 'Valid email is required.'; }
    
    $allowed_roles = ['admin', 'lab_tech', 'staff'];
    if (empty($data['role']) || !in_array($data['role'], $allowed_roles)) { $errors[] = 'Invalid user role specified.'; }
    
    $allowed_statuses = ['active', 'inactive', 'suspended'];
    if (empty($data['status']) || !in_array($data['status'], $allowed_statuses)) { $errors[] = 'Invalid status specified.'; }

    if ($is_new && empty($data['password'])) {
        $errors[] = 'Password is required for new users.';
    } elseif (!empty($data['password']) && strlen($data['password']) < 8) {
        $errors[] = 'Password must be at least 8 characters long.';
    }

    return $errors;
}

// --- Action Handler ---

switch ($action) {
    
    case 'get_users':
        // Read (Fetch/Filter Users with Pagination)
        $search = $conn->real_escape_string($_GET['search'] ?? '');
        $role_filter = $conn->real_escape_string($_GET['role'] ?? 'ALL');
        $page = intval($_GET['page'] ?? 1);
        $limit = 10; 
        $offset = ($page - 1) * $limit;

        // Build the dynamic WHERE clause
        $where_clauses = ["1=1"];
        $param_types = "";
        $bind_params = [];

        if ($role_filter !== 'ALL') {
            $where_clauses[] = "role = ?";
            $param_types .= "s";
            $bind_params[] = &$role_filter;
        }

        if (!empty($search)) {
            $search_term = "%{$search}%";
            $where_clauses[] = "(full_name LIKE ? OR username LIKE ? OR email LIKE ?)";
            $param_types .= "sss";
            $bind_params[] = &$search_term;
            $bind_params[] = &$search_term;
            $bind_params[] = &$search_term;
        }
        $where_sql = implode(' AND ', $where_clauses);


        try {
            // 1. Total count query
            $count_sql = "SELECT COUNT(*) AS total FROM users WHERE $where_sql";
            $stmt_count = $conn->prepare($count_sql);

            if (!empty($bind_params)) {
                $stmt_count->bind_param($param_types, ...$bind_params);
            }
            $stmt_count->execute();
            $total_users = $stmt_count->get_result()->fetch_assoc()['total'];
            $stmt_count->close();
            
            // 2. Fetch users for the current page
            $fetch_sql = "SELECT id, full_name, username, email, role, status, last_login 
                          FROM users 
                          WHERE $where_sql 
                          ORDER BY full_name ASC 
                          LIMIT ?, ?";
            
            // Add LIMIT/OFFSET parameters (always integers)
            $param_types .= "ii";
            $bind_params[] = &$limit;
            $bind_params[] = &$offset; 

            $stmt_fetch = $conn->prepare($fetch_sql);
            
            // The first two parameters in bind_param must be the type string, followed by the variables
            $stmt_fetch->bind_param($param_types, ...$bind_params);

            // Need to fix the limit/offset binding: MySQLi limit/offset MUST come AFTER all other parameters
            // Due to the complexity of dynamic parameter binding in mysqli, we must ensure order.
            
            // Reset bind_params and param_types to include LIMIT/OFFSET at the end
            $bind_params = [];
            $param_types = "";

            if ($role_filter !== 'ALL') {
                $param_types .= "s";
                $bind_params[] = $role_filter;
            }

            if (!empty($search)) {
                $search_term_db = "%{$search}%";
                $param_types .= "sss";
                $bind_params[] = $search_term_db;
                $bind_params[] = $search_term_db;
                $bind_params[] = $search_term_db;
            }
            
            // LIMIT and OFFSET are bound in reverse order here due to how bind_param works with LIMIT
            $param_types .= "ii";
            $bind_params[] = $offset;
            $bind_params[] = $limit; 
            
            $final_fetch_sql = "SELECT id, full_name, username, email, role, status, last_login 
                                FROM users 
                                WHERE $where_sql 
                                ORDER BY full_name ASC 
                                LIMIT ?, ?";
                                
            $stmt_fetch = $conn->prepare($final_fetch_sql);
            
            if ($stmt_fetch) {
                 // Prepend type string to binding array
                 array_unshift($bind_params, $param_types);
                 call_user_func_array([$stmt_fetch, 'bind_param'], $bind_params);
                 
                 $stmt_fetch->execute();
                 $result = $stmt_fetch->get_result();
                 $users = $result->fetch_all(MYSQLI_ASSOC);
                 $stmt_fetch->close();

                 echo json_encode([
                    'status' => 'success',
                    'users' => $users,
                    'total_users' => $total_users,
                    'total_pages' => ceil($total_users / $limit),
                    'current_page' => $page
                ]);
            } else {
                throw new Exception('Failed to prepare fetch statement: ' . $conn->error);
            }

        } catch (Exception $e) {
            http_response_code(500);
            echo json_encode(['status' => 'error', 'message' => 'Database error during fetch.', 'error' => $e->getMessage()]);
        }
        break;

    case 'add_user':
        // Create (Add New User)
        $data = $input;
        $errors = validate_input($data, true);

        if (!empty($errors)) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => 'Validation failed.', 'errors' => $errors]);
            exit();
        }

        try {
            $base_username = strtolower(str_replace(' ', '_', $data['full_name']));
            // Note: In a real system, you must check for unique username/email before insertion.
            $username = $base_username . rand(100, 999); 
            $hashed_password = password_hash($data['password'], PASSWORD_DEFAULT);
            $date_created = date('Y-m-d H:i:s');

            $sql = "INSERT INTO users (full_name, username, email, role, status, password, date_created) 
                    VALUES (?, ?, ?, ?, ?, ?, ?)";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("sssssss", 
                $data['full_name'], $username, $data['email'], $data['role'], $data['status'], 
                $hashed_password, $date_created
            );

            $stmt->execute();
            $new_user_id = $conn->insert_id;
            $stmt->close();

            http_response_code(201); // Created
            echo json_encode(['status' => 'success', 'message' => "New user '{$username}' created successfully.", 'id' => $new_user_id, 'username' => $username]);
        } catch (mysqli_sql_exception $e) {
            if ($e->getCode() == 1062) { // MySQL error code for Duplicate entry
                http_response_code(409); // Conflict
                echo json_encode(['status' => 'error', 'message' => 'Email or username already exists.']);
            } else {
                http_response_code(500);
                echo json_encode(['status' => 'error', 'message' => 'Database error during creation.', 'error' => $e->getMessage()]);
            }
        }
        break;

    case 'update_user':
        // Update (Edit Existing User)
        $data = $input;
        $user_id = $data['user_id'] ?? null;
        if (empty($user_id)) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => 'User ID is missing for update.']);
            exit();
        }

        $errors = validate_input($data);
        if (!empty($errors)) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => 'Validation failed.', 'errors' => $errors]);
            exit();
        }

        try {
            $sql = "UPDATE users SET full_name = ?, email = ?, role = ?, status = ?";
            $param_types = "ssss";
            $bind_params = [
                &$data['full_name'], &$data['email'], &$data['role'], &$data['status']
            ];

            // Only update password if a new password was provided
            if (!empty($data['password'])) {
                $hashed_password = password_hash($data['password'], PASSWORD_DEFAULT);
                $sql .= ", password = ?";
                $param_types .= "s";
                $bind_params[] = &$hashed_password;
            }

            $sql .= " WHERE id = ?";
            $param_types .= "i";
            $bind_params[] = &$user_id;

            $stmt = $conn->prepare($sql);
            
            array_unshift($bind_params, $param_types);
            call_user_func_array([$stmt, 'bind_param'], $bind_params);

            $stmt->execute();
            $stmt->close();

            http_response_code(200);
            echo json_encode(['status' => 'success', 'message' => 'User ID ' . $user_id . ' updated successfully.', 'id' => $user_id]);
        } catch (mysqli_sql_exception $e) {
             if ($e->getCode() == 1062) { 
                http_response_code(409); 
                echo json_encode(['status' => 'error', 'message' => 'Email or username already exists.']);
            } else {
                http_response_code(500);
                echo json_encode(['status' => 'error', 'message' => 'Database error during update.', 'error' => $e->getMessage()]);
            }
        }
        break;

    case 'delete_user':
        // Delete User
        $user_id = $input['user_id'] ?? null;
        if (empty($user_id)) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => 'User ID is missing for deletion.']);
            exit();
        }

        try {
            $sql = "DELETE FROM users WHERE id = ?";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("i", $user_id);
            $stmt->execute();

            if ($conn->affected_rows > 0) {
                http_response_code(200);
                echo json_encode(['status' => 'success', 'message' => 'User ID ' . $user_id . ' deleted successfully.']);
            } else {
                http_response_code(404);
                echo json_encode(['status' => 'error', 'message' => 'User not found.']);
            }
            $stmt->close();
        } catch (Exception $e) {
            http_response_code(500);
            echo json_encode(['status' => 'error', 'message' => 'Database error during deletion.', 'error' => $e->getMessage()]);
        }
        break;

    default:
        http_response_code(400);
        echo json_encode(['status' => 'error', 'message' => 'Invalid or missing action parameter.']);
        break;
}

// NOTE: Connection closing is implicitly handled if the script finishes successfully, 
// but it's good practice to close it if you were using procedural approach.
// Since we are using an action file that exits via echo json_encode, we skip explicit close here.
?>