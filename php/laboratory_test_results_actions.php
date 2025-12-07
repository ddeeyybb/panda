<?php
// php/laboratory_test_results_actions.php
session_start();
require_once 'db_connect.php'; // Ensure this path is correct

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] !== 'admin' && $_SESSION['role'] !== 'staff')) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Unauthorized access.']);
    exit();
}

$action = $_POST['action'] ?? $_GET['action'] ?? '';
$response = ['success' => false, 'message' => 'Invalid request.'];
$user_id = $_SESSION['user_id'];
$fullname = $_SESSION['fullname'];
$uploadDir = '../uploads/results/'; // IMPORTANT: Make sure this directory exists and is writable!


// Helper function for logging activity (assuming you have an 'activity_log' table)
function logActivity($conn, $user_id, $activity_type, $description) {
    // Note: activity_log table structure is assumed from the SQL dump
    $stmt = $conn->prepare("INSERT INTO activity_log (user_id, action_type, description) VALUES (?, ?, ?)");
    $stmt->bind_param("iss", $user_id, $activity_type, $description);
    $stmt->execute();
    $stmt->close();
}

// Helper function to fetch request details by ID
function fetch_request_details($conn, $id) {
    $sql = "SELECT id, request_code, request_datetime, patient_name, patient_age, department, priority, status, test_type, other_test_name, package_name, total_amount, ordered_by, result_file_name FROM patient_test_requests WHERE id = ?";
    $stmt = $conn->prepare($sql);
    if ($stmt) {
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $result = $stmt->get_result();
        $request = $result->fetch_assoc();
        $stmt->close();
        return $request;
    }
    return null;
}


switch ($action) {
    
    // ACTION 1: Fetch request details for the View Modal (GET)
    case 'fetch_request_details':
        $id = $_GET['request_id'] ?? null;
        if ($id) {
            $request = fetch_request_details($conn, $id);
            if ($request) {
                echo json_encode(['success' => true, 'request' => $request]);
                exit;
            } else {
                echo json_encode(['success' => false, 'message' => 'Request not found.']);
                exit;
            }
        }
        $response['message'] = 'Invalid request ID.';
        break;

    // ACTION 2: Update status only from the details modal (POST)
    case 'update_result_status':
        $request_id = (int)($_POST['request_id'] ?? 0);
        $status = $_POST['status'] ?? '';
        
        if ($request_id === 0 || empty($status)) {
            $response['message'] = 'Missing request ID or status.';
            break;
        }

        // Only update completion_datetime if status is set to 'Completed'
        $completionSql = $status === 'Completed' ? ', completion_datetime = NOW()' : '';

        $sql = "UPDATE patient_test_requests SET status = ? {$completionSql}, updated_at = NOW() WHERE id = ?";
        $stmt = $conn->prepare($sql);
        
        if ($stmt === false) {
            $response['message'] = 'Database error: ' . $conn->error;
            break;
        }

        $stmt->bind_param("si", $status, $request_id);
        
        if ($stmt->execute()) {
            $response['success'] = true;
            $response['message'] = "Status updated to {$status} successfully!";
            logActivity($conn, $user_id, 'Result Status Update', "Updated status for request ID: {$request_id} to {$status}");
        } else {
            $response['message'] = 'Failed to update database: ' . $stmt->error;
        }
        $stmt->close();
        break;

    // ACTION 3: Upload/Replace result file (POST)
    case 'upload_result':
        // Check for required fields
        $request_id = (int)($_POST['request_id'] ?? 0);
        $completion_status = $_POST['completion_status'] ?? '';

        if ($request_id === 0 || !isset($_FILES['result_file'])) {
            $response['message'] = 'Missing required parameters or file.';
            break;
        }

        $file = $_FILES['result_file'];
        
        // File validation
        $allowedTypes = ['application/pdf', 'image/jpeg', 'image/png'];
        $maxFileSize = 5 * 1024 * 1024; // 5MB

        if (!in_array($file['type'], $allowedTypes)) {
            $response['message'] = 'Invalid file type. Only PDF, JPG, and PNG are allowed.';
            break;
        }
        if ($file['size'] > $maxFileSize) {
            $response['message'] = 'File size exceeds 5MB limit.';
            break;
        }
        
        // Sanitize file name and create a unique one
        $fileExt = pathinfo($file['name'], PATHINFO_EXTENSION);
        $baseName = 'result_' . $request_id . '_' . time();
        $fileName = $baseName . '.' . $fileExt;
        $uploadFile = $uploadDir . $fileName;

        // Fetch old file name for deletion if replacing
        $stmt = $conn->prepare("SELECT result_file_name FROM patient_test_requests WHERE id = ?");
        $stmt->bind_param("i", $request_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $oldFileName = '';
        if ($row = $result->fetch_assoc()) {
            $oldFileName = $row['result_file_name'];
        }
        $stmt->close();


        if (move_uploaded_file($file['tmp_name'], $uploadFile)) {
            // Update the request record
            $sql = "UPDATE patient_test_requests SET result_file_name = ?, ";
            $params = [$fileName];
            $types = "s";
            
            // Optionally update status
            if (!empty($completion_status)) {
                $sql .= "status = ?, completion_datetime = NOW(), ";
                $params[] = $completion_status;
                $types .= "s";
            } else {
                // If status is not changed, prevent the final comma
                $sql = rtrim($sql, ', ');
            }

            $sql .= " updated_at = NOW() WHERE id = ?";
            $params[] = $request_id;
            $types .= "i";
            
            $stmt = $conn->prepare($sql);
            if ($stmt === false) {
                // Log and delete uploaded file if DB update fails
                unlink($uploadFile);
                $response['message'] = 'Database error: ' . $conn->error;
                break;
            }

            $stmt->bind_param($types, ...$params);
            
            if ($stmt->execute()) {
                $response['success'] = true;
                $response['message'] = 'Result file uploaded successfully!';
                
                // Log activity
                logActivity($conn, $user_id, 'Result Upload', "Uploaded/Replaced result for request ID: $request_id. File: $fileName");
                
                // Delete old file if a new one was uploaded
                if (!empty($oldFileName) && $oldFileName !== $fileName && file_exists($uploadDir . $oldFileName)) {
                     unlink($uploadDir . $oldFileName);
                }

            } else {
                // Log and delete uploaded file if DB update fails
                unlink($uploadFile);
                $response['message'] = 'Failed to update database: ' . $stmt->error;
            }
            $stmt->close();
        } else {
            $response['message'] = 'Failed to move uploaded file.';
        }
        break;

    // ACTION 4: Delete result file (POST, Admin only)
    case 'delete_result':
        $request_id = (int)($_POST['request_id'] ?? 0);
        
        if ($request_id === 0) {
            $response['message'] = 'Missing request ID.';
            break;
        }

        // 1. Get the filename
        $stmt = $conn->prepare("SELECT result_file_name FROM patient_test_requests WHERE id = ?");
        $stmt->bind_param("i", $request_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();
        $stmt->close();

        if ($row && !empty($row['result_file_name'])) {
            $fileName = $row['result_file_name'];
            $filePath = $uploadDir . $fileName;

            // 2. Delete the file from the server
            if (file_exists($filePath)) {
                if (!unlink($filePath)) {
                    $response['message'] = 'Failed to delete file from server. Permissions issue?';
                    break;
                }
            } else {
                // Still proceed, file link should be removed even if file is missing
            }

            // 3. Update the database record
            $stmt = $conn->prepare("UPDATE patient_test_requests SET result_file_name = NULL, status = 'Processing' WHERE id = ?");
            $stmt->bind_param("i", $request_id);
            
            if ($stmt->execute()) {
                $response['success'] = true;
                $response['message'] = 'Result file deleted and status set to Processing.';
                logActivity($conn, $user_id, 'Result Deletion', "Deleted result for request ID: $request_id. File: $fileName");
            } else {
                $response['message'] = 'Failed to update database after file deletion.';
            }
            $stmt->close();
        } else {
            $response['message'] = 'No result file found for this request.';
        }
        break;

    // ACTION 5: Download result file (GET)
    case 'download_result':
        $request_id = (int)($_GET['request_id'] ?? 0);

        if ($request_id === 0) {
            $response['message'] = 'Missing request ID.';
            break;
        }

        // Get the filename
        $stmt = $conn->prepare("SELECT result_file_name, patient_name, test_type FROM patient_test_requests WHERE id = ?");
        $stmt->bind_param("i", $request_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();
        $stmt->close();

        if ($row && !empty($row['result_file_name'])) {
            $fileName = $row['result_file_name'];
            $filePath = $uploadDir . $fileName;

            if (file_exists($filePath)) {
                // Determine file type
                $mimeType = mime_content_type($filePath);
                $ext = pathinfo($fileName, PATHINFO_EXTENSION);
                
                // Create a clean, user-friendly download name
                $downloadName = 'Result_' . str_replace(' ', '_', $row['patient_name']) . '_' . str_replace(' ', '_', $row['test_type']) . '.' . $ext;
                
                // Send file headers
                header('Content-Description: File Transfer');
                header('Content-Type: ' . $mimeType);
                header('Content-Disposition: attachment; filename="' . $downloadName . '"');
                header('Expires: 0');
                header('Cache-Control: must-revalidate');
                header('Pragma: public');
                header('Content-Length: ' . filesize($filePath));
                
                // Output file content
                readfile($filePath);
                
                logActivity($conn, $user_id, 'Result Download', "Downloaded result for request ID: $request_id. File: $fileName");
                exit; // Stop further PHP execution

            } else {
                $response['message'] = 'Result file not found on the server.';
            }
        } else {
            $response['message'] = 'No result file associated with this request.';
        }
        break;
        
    // ACTION 6: Get file link for viewer (GET)
    case 'view_result_link':
        $request_id = (int)($_GET['request_id'] ?? 0);
        
        if ($request_id === 0) {
            $response['message'] = 'Missing request ID.';
            break;
        }
        
        $stmt = $conn->prepare("SELECT result_file_name FROM patient_test_requests WHERE id = ?");
        $stmt->bind_param("i", $request_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();
        $stmt->close();

        if ($row && !empty($row['result_file_name'])) {
            $response['success'] = true;
            // Provide a link to the file. IMPORTANT: Remove '..' for the URL path
            $response['file_url'] = str_replace('..', '', $uploadDir) . $row['result_file_name']; 
            $response['message'] = 'File URL retrieved.';
        } else {
            $response['message'] = 'No result file found.';
        }
        break;

    default:
        $response['message'] = 'Unknown action.';
        break;
}

header('Content-Type: application/json');
echo json_encode($response);
?>