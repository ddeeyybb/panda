<?php
// php/activity_logs_results.php (Backend Action Handler)
session_start();
header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['status' => 'error', 'message' => 'Not authorized']);
    exit;
}

require_once 'db_connect.php';

// Only allow Admins to access the backend actions for logs
if (($_SESSION['role'] ?? '') !== 'admin') {
    echo json_encode(['status' => 'error', 'message' => 'Access denied.']);
    exit;
}

// --- Helper Functions ---

function tableExists(mysqli $conn, string $tableName): bool {
    $safe = $conn->real_escape_string($tableName);
    $res  = $conn->query("SHOW TABLES LIKE '$safe'");
    return ($res && $res->num_rows > 0);
}

// --- Action: Fetch Logs ---

$action = $_GET['action'] ?? 'fetch_logs';

if ($action === 'fetch_logs') {
    $filters = [
        'search' => $_GET['search'] ?? '',
        'action_type' => $_GET['action_type'] ?? '',
        'date' => $_GET['date'] ?? '',
    ];
    
    $whereClauses = [];
    $params = [];
    $types = '';

    // Search filter (description and IP Address)
    if (!empty($filters['search'])) {
        $search = '%' . $filters['search'] . '%';
        // Searching description OR ip_address for user convenience
        $whereClauses[] = "(description LIKE ? OR ip_address LIKE ?)";
        $params[] = $search;
        $params[] = $search;
        $types .= 'ss';
    }
    
    // Action Type filter
    if (!empty($filters['action_type']) && $filters['action_type'] !== 'ALL') {
        $whereClauses[] = "action_type = ?";
        $params[] = $filters['action_type'];
        $types .= 's';
    }

    // Date filter
    if (!empty($filters['date'])) {
        $whereClauses[] = "DATE(log_datetime) = ?";
        $params[] = $filters['date'];
        $types .= 's';
    }

    $logData = [];
    
    // Check if the actual table exists before attempting a query
    if (tableExists($conn, 'activity_log')) {
        $whereSql = count($whereClauses) > 0 ? " WHERE " . implode(' AND ', $whereClauses) : "";
        $logSql = "
            SELECT log_datetime, user_id, action_type, description, ip_address 
            FROM activity_log 
            $whereSql
            ORDER BY log_datetime DESC
            LIMIT 200
        ";

        // Use prepared statements only if parameters are present
        if (!empty($params)) {
             $stmt = $conn->prepare($logSql);
             if ($stmt) {
                 // We must dynamically unpack the parameters for bind_param
                 $bindParams = array_merge([$types], $params);
                 $refParams = [];
                 foreach ($bindParams as $key => $value) {
                     $refParams[$key] = &$bindParams[$key];
                 }
                 
                 if (count($params) === strlen($types)) {
                    call_user_func_array([$stmt, 'bind_param'], $refParams);
                    $stmt->execute();
                    $result = $stmt->get_result();
                    while ($row = $result->fetch_assoc()) {
                        $logData[] = $row;
                    }
                    $stmt->close();
                 } 
             }
        } else {
            // Safe query execution if no filters are applied
            $logRes = $conn->query($logSql);
            if ($logRes) {
                while ($row = $logRes->fetch_assoc()) {
                    $logData[] = $row;
                }
            }
        }
    } else {
        // Simulated Data (Applied filters mimic the actual database logic)
        $simulatedLogs = [
            ['log_datetime' => date('Y-m-d H:i:s', strtotime('-1 hour')), 'user_id' => 1, 'action_type' => 'LOGIN_SUCCESS', 'description' => 'User (Admin) logged in successfully.', 'ip_address' => '192.168.1.10'],
            ['log_datetime' => date('Y-m-d H:i:s', strtotime('-30 minutes')), 'user_id' => 5, 'action_type' => 'REQUEST_SAVED', 'description' => 'New Patient Test Request (PT-00105) saved by Staff.', 'ip_address' => '192.168.1.12'],
            ['log_datetime' => date('Y-m-d H:i:s', strtotime('-15 minutes')), 'user_id' => 5, 'action_type' => 'INVENTORY_UPDATE', 'description' => 'Updated stock for Blood Tubes (QTY: 500 -> 450).', 'ip_address' => '192.168.1.12'],
            ['log_datetime' => date('Y-m-d H:i:s', strtotime('-10 minutes')), 'user_id' => 1, 'action_type' => 'USER_EDITED', 'description' => 'Updated user role for User ID 5 to Analyst.', 'ip_address' => '192.168.1.10'],
            ['log_datetime' => date('Y-m-d H:i:s', strtotime('-5 minutes')), 'user_id' => 5, 'action_type' => 'REQUEST_DELETED', 'description' => 'Deleted Patient Test Request (PT-00099).', 'ip_address' => '192.168.1.12'],
            ['log_datetime' => date('Y-m-d H:i:s', strtotime('-2 minutes')), 'user_id' => 1, 'action_type' => 'LOGOUT', 'description' => 'User (Admin) logged out.', 'ip_address' => '192.168.1.10'],
        ];

        // Apply filters to simulated data
        foreach ($simulatedLogs as $log) {
            $match = true;
            $search = strtolower($filters['search']);
            $actionTypeFilter = $filters['action_type'];

            // 1. Search Filter (Description OR IP)
            if (!empty($search)) {
                $descriptionMatch = stripos($log['description'], $search) !== false;
                $ipMatch = stripos($log['ip_address'], $search) !== false;
                if (!$descriptionMatch && !$ipMatch) {
                    $match = false;
                }
            }

            // 2. Action Type filter
            if ($match && !empty($actionTypeFilter) && $actionTypeFilter !== 'ALL' && $log['action_type'] !== $actionTypeFilter) {
                $match = false;
            }
            
            // 3. Date filter
            if ($match && !empty($filters['date']) && str_starts_with($log['log_datetime'], $filters['date']) === false) {
                 $match = false;
            }
            
            if ($match) {
                $logData[] = $log;
            }
        }
    }
    
    echo json_encode(['status' => 'success', 'logs' => $logData]);
    exit;
}

echo json_encode(['status' => 'error', 'message' => 'Unknown action.']);
?>