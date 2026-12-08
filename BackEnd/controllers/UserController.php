<?php

require_once __DIR__ . '/../models/User.php';

class UserController
{
    private $db;
    private $userModel;

    public function __construct($db)
    {
        $this->db = $db;
        $this->userModel = new User($db);
    }

    /**
     * Add a new user account (Admin only)
     */
    public function addUser()
    {
        $input = json_decode(file_get_contents('php://input'), true);
        if (!$input) {
            $input = $_POST;
        }

        $fname = trim($input['fname'] ?? '');
        $lname = trim($input['lname'] ?? '');
        $email = strtolower(trim($input['email'] ?? ''));
        $username = $email; // Email is the username across all accounts
        $password = trim($input['password'] ?? '');
        if (empty($password)) {
            $password = '1234uniguard'; // Default password for all newly created accounts
        }
        $role = trim($input['role'] ?? 'User');
        $status = trim($input['status'] ?? 'Active');
        $metaData = $input['meta_data'] ?? null;

        // Validation (Password is defaulted to 1234uniguard if not provided)
        if (empty($fname) || empty($email)) {
            http_response_code(400);
            echo json_encode([
                'status' => 'error',
                'message' => 'First Name and Email are required.'
            ]);
            return;
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            http_response_code(400);
            echo json_encode([
                'status' => 'error',
                'message' => 'Invalid email address format.'
            ]);
            return;
        }

        if ($this->userModel->emailExists($email)) {
            http_response_code(409);
            echo json_encode([
                'status' => 'error',
                'message' => 'An account with this email address is already registered.'
            ]);
            return;
        }

        // Hash password securely
        $hashedPassword = password_hash($password, PASSWORD_BCRYPT);

        $userId = $this->userModel->create($fname, $lname, $email, $username, $hashedPassword, $role, $status, $metaData);

        if ($userId) {
            http_response_code(201);
            echo json_encode([
                'status' => 'success',
                'message' => 'User account created successfully.',
                'user_id' => $userId
            ]);
        } else {
            http_response_code(500);
            echo json_encode([
                'status' => 'error',
                'message' => 'Failed to create user account.'
            ]);
        }
    }

    /**
     * Get all users (Admin only)
     */
    public function getUsers()
    {
        $users = $this->userModel->getAll();

        http_response_code(200);
        echo json_encode([
            'status' => 'success',
            'data' => $users
        ]);
    }

    /**
     * Update an existing user account
     */
    public function updateUser()
    {
        $input = json_decode(file_get_contents('php://input'), true);
        if (!$input) {
            $input = $_POST;
        }

        $id = intval($input['id'] ?? 0);
        $fname = trim($input['fname'] ?? '');
        $lname = trim($input['lname'] ?? '');
        $email = strtolower(trim($input['email'] ?? ''));
        $username = $email; // Email is username
        $role = trim($input['role'] ?? '');
        $originalRole = trim($input['original_role'] ?? $role);
        $status = trim($input['status'] ?? 'Active');
        $password = trim($input['password'] ?? '');
        $metaData = $input['meta_data'] ?? null;

        if (!$id || empty($fname) || empty($email)) {
            http_response_code(400);
            echo json_encode([
                'status' => 'error',
                'message' => 'User ID, First Name, and Email are required.'
            ]);
            return;
        }

        if ($this->userModel->emailExists($email, $id, $originalRole)) {
            http_response_code(409);
            echo json_encode([
                'status' => 'error',
                'message' => 'Email is already taken by another account.'
            ]);
            return;
        }

        // Check if role changed
        if (!empty($originalRole) && strtolower(trim($originalRole)) !== strtolower(trim($role))) {
            // Role changed: remove from old role table and insert into new role table
            $this->userModel->delete($id, $originalRole);
            $hashedPassword = !empty($password) ? password_hash($password, PASSWORD_BCRYPT) : password_hash('1234uniguard', PASSWORD_BCRYPT);
            $newId = $this->userModel->create($fname, $lname, $email, $username, $hashedPassword, $role, $status, $metaData);
            $success = (bool)$newId;
        } else {
            $success = $this->userModel->update($id, $fname, $lname, $email, $username, $role, $status, !empty($password) ? $password : null, $metaData);
        }

        if ($success) {
            http_response_code(200);
            echo json_encode([
                'status' => 'success',
                'message' => 'User updated successfully.'
            ]);
        } else {
            http_response_code(500);
            echo json_encode([
                'status' => 'error',
                'message' => 'Failed to update user.'
            ]);
        }
    }

    /**
     * Toggle User Account Status (Soft Delete / Deactivate / Reactivate)
     * Admin only. Never permanently wipes accounts to preserve audit trails.
     */
    public function toggleUserStatus()
    {
        $input = json_decode(file_get_contents('php://input'), true) ?? $_REQUEST;
        $id = intval($input['id'] ?? 0);
        $role = trim($input['role'] ?? '');
        $status = trim($input['status'] ?? '');

        if (!$id) {
            http_response_code(400);
            echo json_encode([
                'status' => 'error',
                'message' => 'Valid User ID is required.'
            ]);
            return;
        }

        // If status not specified, toggle based on current user status
        if (empty($status)) {
            $existing = $this->userModel->findById($id, !empty($role) ? $role : null);
            $currentStatus = $existing['status'] ?? 'Active';
            $status = (strtolower($currentStatus) === 'active') ? 'Deactivated' : 'Active';
        }

        $success = $this->userModel->updateStatus($id, $status, !empty($role) ? $role : null);

        if ($success) {
            http_response_code(200);
            echo json_encode([
                'status' => 'success',
                'new_status' => $status,
                'message' => ($status === 'Deactivated')
                    ? 'User account has been safely deactivated. Login access is disabled while audit records remain preserved.'
                    : 'User account has been reactivated successfully.'
            ]);
        } else {
            http_response_code(500);
            echo json_encode([
                'status' => 'error',
                'message' => 'Failed to update user account status.'
            ]);
        }
    }

    /**
     * Delete user route: delegates to Soft Delete (Deactivation) to preserve audit trails.
     */
    public function deleteUser()
    {
        $input = json_decode(file_get_contents('php://input'), true) ?? $_REQUEST;
        $input['status'] = 'Deactivated';
        $_REQUEST['status'] = 'Deactivated';
        $this->toggleUserStatus();
    }

    /**
     * Get Profile of the currently logged-in user (or specified by id/role)
     */
    public function getProfile()
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        $reqRole = trim($_GET['role'] ?? '');
        $reqEmail = trim($_GET['email'] ?? '');
        $sessionUser = $_SESSION['user'] ?? null;
        $sessionRole = trim($sessionUser['role'] ?? '');

        $userId = isset($_GET['id']) ? intval($_GET['id']) : 0;
        $role = !empty($reqRole) ? $reqRole : $sessionRole;

        // Use session user ID only if no explicit ID/email was passed and role matches (or no role requested)
        if (!$userId && empty($reqEmail) && $sessionUser && !empty($sessionUser['id'])) {
            $sessionMatchesRole = empty($reqRole)
                || ($this->userModel->getTableForRole($reqRole) === $this->userModel->getTableForRole($sessionRole));
            if ($sessionMatchesRole) {
                $userId = intval($sessionUser['id']);
                $role = $sessionRole;
            }
        }

        // Lookup by explicit email if provided and no userId
        if (!$userId && !empty($reqEmail)) {
            $foundByEmail = $this->userModel->findByUsernameOrEmail($reqEmail, !empty($role) ? $role : null);
            if ($foundByEmail) {
                $userId = intval($foundByEmail['id']);
                $role = $foundByEmail['role'] ?? $role;
            }
        }

        // If still no user specified in session or params, fall back to first active user for requested role
        if (!$userId) {
            $rLow = strtolower($role);
            if (in_array($rLow, ['student', 'students'])) {
                $stuQuery = $this->db->query("SELECT id FROM `students` WHERE status = 'Active' ORDER BY id ASC LIMIT 1");
                if ($stuQuery && $stuRow = $stuQuery->fetch(PDO::FETCH_ASSOC)) {
                    $userId = intval($stuRow['id']);
                    $role = 'Student';
                }
            } elseif (in_array($rLow, ['staff'])) {
                $stfQuery = $this->db->query("SELECT id FROM `staff` WHERE status = 'Active' ORDER BY id ASC LIMIT 1");
                if ($stfQuery && $stfRow = $stfQuery->fetch(PDO::FETCH_ASSOC)) {
                    $userId = intval($stfRow['id']);
                    $role = 'Staff';
                }
            } elseif (in_array($rLow, ['jso', 'junior security officer', 'security officer'])) {
                $jsoQuery = $this->db->query("SELECT id FROM `jsos` WHERE status = 'Active' ORDER BY id ASC LIMIT 1");
                if ($jsoQuery && $jsoRow = $jsoQuery->fetch(PDO::FETCH_ASSOC)) {
                    $userId = intval($jsoRow['id']);
                    $role = 'JSO';
                }
            } elseif (in_array($rLow, ['oic', 'officer in charge'])) {
                $oicQuery = $this->db->query("SELECT id FROM `oics` WHERE status = 'Active' ORDER BY id ASC LIMIT 1");
                if ($oicQuery && $oicRow = $oicQuery->fetch(PDO::FETCH_ASSOC)) {
                    $userId = intval($oicRow['id']);
                    $role = 'OIC';
                }
            } elseif (in_array($rLow, ['university management', 'university_management', 'um'])) {
                $umQuery = $this->db->query("SELECT id FROM `university_management` WHERE status = 'Active' ORDER BY id ASC LIMIT 1");
                if ($umQuery && $umRow = $umQuery->fetch(PDO::FETCH_ASSOC)) {
                    $userId = intval($umRow['id']);
                    $role = 'University Management';
                }
            } elseif ($rLow === 'visitor') {
                $visQuery = $this->db->query("SELECT id FROM `visitors` WHERE status = 'Active' ORDER BY id ASC LIMIT 1");
                if ($visQuery && $visRow = $visQuery->fetch(PDO::FETCH_ASSOC)) {
                    $userId = intval($visRow['id']);
                    $role = 'Visitor';
                }
            } else {
                $csoQuery = $this->db->query("SELECT id FROM `csos` WHERE status = 'Active' ORDER BY id ASC LIMIT 1");
                if ($csoQuery && $csoRow = $csoQuery->fetch(PDO::FETCH_ASSOC)) {
                    $userId = intval($csoRow['id']);
                    $role = 'CSO';
                }
            }
        }

        if (!$userId) {
            http_response_code(401);
            echo json_encode([
                'status' => 'error',
                'message' => 'No active user session or user ID found.'
            ]);
            return;
        }

        $user = $this->userModel->findById($userId, !empty($role) ? $role : null);
        if (!$user) {
            http_response_code(404);
            echo json_encode([
                'status' => 'error',
                'message' => 'User profile not found.'
            ]);
            return;
        }

        // Enrich JSO profile with reporting OIC details from DB if supervisor_oic is blank
        if (strtolower(trim($user['role'] ?? '')) === 'jso') {
            $reportingOic = trim($user['supervisor_oic'] ?? '');
            if (empty($reportingOic)) {
                try {
                    $sector = trim($user['assigned_sector'] ?? '');
                    $oicRow = null;
                    if (!empty($sector)) {
                        $oicStmt = $this->db->prepare("SELECT fname, lname, badge_id FROM `oics` WHERE status = 'Active' AND assigned_sector = :sector ORDER BY id ASC LIMIT 1");
                        $oicStmt->execute([':sector' => $sector]);
                        $oicRow = $oicStmt->fetch(PDO::FETCH_ASSOC);
                    }
                    if (!$oicRow) {
                        $oicStmt = $this->db->query("SELECT fname, lname, badge_id FROM `oics` WHERE status = 'Active' ORDER BY id ASC LIMIT 1");
                        $oicRow = $oicStmt ? $oicStmt->fetch(PDO::FETCH_ASSOC) : null;
                    }
                    if ($oicRow) {
                        $oicName = trim(($oicRow['fname'] ?? '') . ' ' . ($oicRow['lname'] ?? ''));
                        $oicBadge = trim($oicRow['badge_id'] ?? '');
                        $reportingOic = $oicBadge ? "{$oicName} ({$oicBadge})" : $oicName;
                    }
                } catch (Exception $e) {}
            }
            $user['reporting_oic'] = $reportingOic ?: 'Assigned Sector OIC';
        }

        unset($user['password']);

        http_response_code(200);
        echo json_encode([
            'status' => 'success',
            'data' => $user
        ]);
    }

    /**
     * Update Profile and Profile Picture of the user
     */
    public function updateProfile()
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        $input = $_POST;
        if (empty($input)) {
            $rawInput = file_get_contents('php://input');
            $input = json_decode($rawInput, true) ?? [];
        }

        $reqRole = trim($input['role'] ?? '');
        $sessionUser = $_SESSION['user'] ?? null;
        $sessionRole = trim($sessionUser['role'] ?? '');

        $userId = intval($input['id'] ?? 0);
        $role = !empty($reqRole) ? $reqRole : (!empty($sessionRole) ? $sessionRole : 'CSO');

        // Use session user ID only if role matches (or no explicit role was passed)
        if (!$userId && $sessionUser && !empty($sessionUser['id'])) {
            $sessionMatchesRole = empty($reqRole)
                || ($this->userModel->getTableForRole($reqRole) === $this->userModel->getTableForRole($sessionRole));
            if ($sessionMatchesRole) {
                $userId = intval($sessionUser['id']);
                $role = $sessionRole;
            }
        }

        // Fallback for dev if no session exists: find active user
        if (!$userId) {
            $rLow = strtolower($role);
            if (in_array($rLow, ['student', 'students'])) {
                $stuQuery = $this->db->query("SELECT id FROM `students` WHERE status = 'Active' ORDER BY id ASC LIMIT 1");
                if ($stuQuery && $stuRow = $stuQuery->fetch(PDO::FETCH_ASSOC)) {
                    $userId = intval($stuRow['id']);
                    $role = 'Student';
                }
            } elseif (in_array($rLow, ['staff'])) {
                $stfQuery = $this->db->query("SELECT id FROM `staff` WHERE status = 'Active' ORDER BY id ASC LIMIT 1");
                if ($stfQuery && $stfRow = $stfQuery->fetch(PDO::FETCH_ASSOC)) {
                    $userId = intval($stfRow['id']);
                    $role = 'Staff';
                }
            } elseif (in_array($rLow, ['jso', 'junior security officer', 'security officer'])) {
                $jsoQuery = $this->db->query("SELECT id FROM `jsos` WHERE status = 'Active' ORDER BY id ASC LIMIT 1");
                if ($jsoQuery && $jsoRow = $jsoQuery->fetch(PDO::FETCH_ASSOC)) {
                    $userId = intval($jsoRow['id']);
                    $role = 'JSO';
                }
            } elseif (in_array($rLow, ['oic', 'officer in charge'])) {
                $oicQuery = $this->db->query("SELECT id FROM `oics` WHERE status = 'Active' ORDER BY id ASC LIMIT 1");
                if ($oicQuery && $oicRow = $oicQuery->fetch(PDO::FETCH_ASSOC)) {
                    $userId = intval($oicRow['id']);
                    $role = 'OIC';
                }
            } elseif (in_array($rLow, ['university management', 'university_management', 'um'])) {
                $umQuery = $this->db->query("SELECT id FROM `university_management` WHERE status = 'Active' ORDER BY id ASC LIMIT 1");
                if ($umQuery && $umRow = $umQuery->fetch(PDO::FETCH_ASSOC)) {
                    $userId = intval($umRow['id']);
                    $role = 'University Management';
                }
            } elseif ($rLow === 'visitor') {
                $visQuery = $this->db->query("SELECT id FROM `visitors` WHERE status = 'Active' ORDER BY id ASC LIMIT 1");
                if ($visQuery && $visRow = $visQuery->fetch(PDO::FETCH_ASSOC)) {
                    $userId = intval($visRow['id']);
                }
            } else {
                $csoQuery = $this->db->query("SELECT id FROM `csos` WHERE status = 'Active' ORDER BY id ASC LIMIT 1");
                if ($csoQuery && $csoRow = $csoQuery->fetch(PDO::FETCH_ASSOC)) {
                    $userId = intval($csoRow['id']);
                    $role = 'CSO';
                }
            }
        }

        if (!$userId) {
            http_response_code(400);
            echo json_encode([
                'status' => 'error',
                'message' => 'User ID is required.'
            ]);
            return;
        }

        $currentUser = $this->userModel->findById($userId, !empty($role) ? $role : null);
        if (!$currentUser) {
            http_response_code(404);
            echo json_encode([
                'status' => 'error',
                'message' => 'User account not found.'
            ]);
            return;
        }

        // Handle full name parsing if provided
        $fullName = trim($input['pFullName'] ?? $input['fullName'] ?? $input['name'] ?? '');
        $fname = trim($input['fname'] ?? '');
        $lname = trim($input['lname'] ?? '');

        if (empty($fname) && !empty($fullName)) {
            $parts = explode(' ', $fullName, 2);
            $fname = $parts[0];
            $lname = $parts[1] ?? '';
        }

        if (empty($fname)) {
            $fname = $currentUser['fname'] ?? 'Visitor';
        }
        if (empty($lname) && isset($currentUser['lname'])) {
            $lname = $currentUser['lname'];
        }

        $email = strtolower(trim($input['pEmail'] ?? $input['email'] ?? ($currentUser['email'] ?? '')));
        if (empty($email) && isset($currentUser['email'])) {
            $email = strtolower(trim($currentUser['email']));
        }
        $username = $email;
        $phone = trim($input['pContact'] ?? $input['phone'] ?? $input['contact_phone'] ?? ($currentUser['contact_phone'] ?? ($currentUser['phone'] ?? '')));

        // Password update handling
        $password = null;
        $newPassword = trim($input['newPassword'] ?? $input['password'] ?? '');
        $confirmPassword = trim($input['confirmPassword'] ?? '');
        $currentPassword = trim($input['currentPassword'] ?? $input['oldPassword'] ?? '');

        if (!empty($newPassword)) {
            if (strlen($newPassword) < 8) {
                http_response_code(400);
                echo json_encode([
                    'status' => 'error',
                    'message' => 'New password must be at least 8 characters long.'
                ]);
                return;
            }

            if (!empty($confirmPassword) && $newPassword !== $confirmPassword) {
                http_response_code(400);
                echo json_encode([
                    'status' => 'error',
                    'message' => 'New password and confirm password do not match.'
                ]);
                return;
            }

            if (!empty($currentUser['password'])) {
                if (empty($currentPassword)) {
                    http_response_code(400);
                    echo json_encode([
                        'status' => 'error',
                        'message' => 'Current password is required to change password.'
                    ]);
                    return;
                }
                if (!password_verify($currentPassword, $currentUser['password'])) {
                    http_response_code(400);
                    echo json_encode([
                        'status' => 'error',
                        'message' => 'Current password is incorrect. Please try again.'
                    ]);
                    return;
                }
                if ($currentPassword === $newPassword) {
                    http_response_code(400);
                    echo json_encode([
                        'status' => 'error',
                        'message' => 'New password must be different from your current password.'
                    ]);
                    return;
                }
            }
            $password = $newPassword;
        }

        if (empty($fname)) {
            http_response_code(400);
            echo json_encode([
                'status' => 'error',
                'message' => 'First Name is required.'
            ]);
            return;
        }

        if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            http_response_code(400);
            echo json_encode([
                'status' => 'error',
                'message' => 'A valid email address is required.'
            ]);
            return;
        }

        // Verify email uniqueness only if email is being changed
        if ($email !== strtolower(trim($currentUser['email'] ?? ''))) {
            if ($this->userModel->emailExists($email, $userId, $role)) {
                http_response_code(409);
                echo json_encode([
                    'status' => 'error',
                    'message' => 'The email address is already taken by another account.'
                ]);
                return;
            }
        }

        $nic = trim($input['pNic'] ?? $input['nic'] ?? ($currentUser['nic'] ?? ($currentUser['nic_passport'] ?? '')));
        $address = trim($input['pAddress'] ?? $input['address'] ?? ($currentUser['address'] ?? ''));
        $eName = trim($input['eName'] ?? $input['emergency_name'] ?? ($currentUser['emergency_name'] ?? ''));
        $eRelation = trim($input['eRelation'] ?? $input['emergency_relation'] ?? ($currentUser['emergency_relation'] ?? ''));
        $ePhone = trim($input['ePhone'] ?? $input['emergency_phone'] ?? ($currentUser['emergency_phone'] ?? ''));

        // Self-heal table schema if visitor columns are missing
        if (strtolower($role) === 'visitor') {
            try {
                $cols = $this->db->query("DESCRIBE `visitors`")->fetchAll(PDO::FETCH_COLUMN);
                $missing = [
                    'nic' => "VARCHAR(50) DEFAULT NULL",
                    'contact_phone' => "VARCHAR(50) DEFAULT NULL",
                    'address' => "TEXT DEFAULT NULL",
                    'emergency_name' => "VARCHAR(150) DEFAULT NULL",
                    'emergency_relation' => "VARCHAR(50) DEFAULT NULL",
                    'emergency_phone' => "VARCHAR(50) DEFAULT NULL",
                    'profile_picture' => "MEDIUMTEXT DEFAULT NULL"
                ];
                foreach ($missing as $colName => $colDef) {
                    if (!in_array($colName, $cols)) {
                        $this->db->exec("ALTER TABLE `visitors` ADD COLUMN `{$colName}` {$colDef}");
                    }
                }
                // Ensure profile_picture allows large text/base64 without truncating
                $this->db->exec("ALTER TABLE `visitors` MODIFY COLUMN `profile_picture` MEDIUMTEXT DEFAULT NULL");
            } catch (Exception $e) {}
        }

        try {
            $this->db->exec("ALTER TABLE `students` MODIFY COLUMN `profile_picture` MEDIUMTEXT DEFAULT NULL");
            $this->db->exec("ALTER TABLE `staff` MODIFY COLUMN `profile_picture` MEDIUMTEXT DEFAULT NULL");
            $this->db->exec("ALTER TABLE `jsos` MODIFY COLUMN `profile_picture` MEDIUMTEXT DEFAULT NULL");
        } catch (Exception $e) {}

        $extraData = [
            'phone' => $phone,
            'contact_phone' => $phone,
            'office_phone' => $phone,
            'designation' => trim($input['pDesignation'] ?? $input['designation'] ?? ($currentUser['designation'] ?? '')),
            'department' => trim($input['pDept'] ?? $input['department'] ?? ($currentUser['department'] ?? '')),
            'faculty' => trim($input['pFaculty'] ?? $input['faculty'] ?? ($currentUser['faculty'] ?? '')),
            'programme' => trim($input['pProgramme'] ?? $input['programme'] ?? ($currentUser['programme'] ?? '')),
            'index_number' => trim($input['pIndexNumber'] ?? $input['index_number'] ?? ($currentUser['index_number'] ?? '')),
            'employee_id' => trim($input['pEmployeeId'] ?? $input['employee_id'] ?? ($currentUser['employee_id'] ?? '')),
            'nic' => $nic,
            'nic_passport' => $nic,
            'address' => $address,
            'emergency_name' => $eName,
            'emergency_relation' => $eRelation,
            'emergency_phone' => $ePhone
        ];

        // 1. Check for uploaded file via $_FILES
        $uploadDir = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'profiles';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0777, true);
        }

        $uploadedPicUrl = null;
        if (isset($_FILES['profile_picture']) && $_FILES['profile_picture']['error'] === UPLOAD_ERR_OK) {
            $file = $_FILES['profile_picture'];
            $allowedExtensions = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
            $fileExt = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

            if (!in_array($fileExt, $allowedExtensions)) {
                http_response_code(400);
                echo json_encode([
                    'status' => 'error',
                    'message' => 'Invalid image format. Allowed formats: JPG, PNG, WEBP, GIF.'
                ]);
                return;
            }

            if ($file['size'] > 5 * 1024 * 1024) {
                http_response_code(400);
                echo json_encode([
                    'status' => 'error',
                    'message' => 'Profile picture size must not exceed 5MB.'
                ]);
                return;
            }

            $safeRole = preg_replace('/[^a-zA-Z0-9]/', '', strtolower($role ?: 'user'));
            $fileName = "avatar_{$safeRole}_{$userId}_" . time() . '_' . bin2hex(random_bytes(4)) . '.' . $fileExt;
            $destination = $uploadDir . DIRECTORY_SEPARATOR . $fileName;

            if (move_uploaded_file($file['tmp_name'], $destination)) {
                $uploadedPicUrl = "/Uniguard/uploads/profiles/" . $fileName;
                $extraData['profile_picture'] = $uploadedPicUrl;
            } else {
                http_response_code(500);
                echo json_encode([
                    'status' => 'error',
                    'message' => 'Failed to save uploaded profile picture on server.'
                ]);
                return;
            }
        } else {
            // Check for base64 or direct image URL in JSON/POST payload
            $base64Pic = $input['profile_picture_base64'] ?? $input['profile_picture'] ?? $input['avatar'] ?? '';
            if (!empty($base64Pic) && strpos($base64Pic, 'data:image/') === 0) {
                $dataParts = explode(',', $base64Pic, 2);
                if (count($dataParts) === 2) {
                    $meta = $dataParts[0];
                    $base64Data = base64_decode($dataParts[1]);
                    $ext = 'png';
                    if (strpos($meta, 'jpeg') !== false || strpos($meta, 'jpg') !== false) $ext = 'jpg';
                    elseif (strpos($meta, 'webp') !== false) $ext = 'webp';
                    elseif (strpos($meta, 'gif') !== false) $ext = 'gif';

                    $safeRole = preg_replace('/[^a-zA-Z0-9]/', '', strtolower($role ?: 'user'));
                    $fileName = "avatar_{$safeRole}_{$userId}_" . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
                    $destination = $uploadDir . DIRECTORY_SEPARATOR . $fileName;

                    if (file_put_contents($destination, $base64Data) !== false) {
                        $uploadedPicUrl = "/Uniguard/uploads/profiles/" . $fileName;
                        $extraData['profile_picture'] = $uploadedPicUrl;
                    } else {
                        // Direct base64 storage fallback
                        $extraData['profile_picture'] = $base64Pic;
                        $uploadedPicUrl = $base64Pic;
                    }
                }
            } elseif (!empty($base64Pic) && (strpos($base64Pic, 'http') === 0 || strpos($base64Pic, '/Uniguard/') === 0)) {
                $extraData['profile_picture'] = trim($base64Pic);
                $uploadedPicUrl = trim($base64Pic);
            }
        }

        $status = $currentUser['status'] ?? 'Active';
        $updateSuccess = $this->userModel->update(
            $userId,
            $fname,
            $lname,
            $email,
            $username,
            $role,
            $status,
            !empty($password) ? $password : null,
            $extraData
        );

        if (!$updateSuccess) {
            http_response_code(500);
            echo json_encode([
                'status' => 'error',
                'message' => 'Database update failed.'
            ]);
            return;
        }

        $freshUser = $this->userModel->findById($userId, !empty($role) ? $role : null);
        if ($freshUser) {
            unset($freshUser['password']);
        }

        $savedPic = $uploadedPicUrl ?? ($freshUser['profile_picture'] ?? ($freshUser['meta_data']['profile_picture'] ?? null));

        // Update session only if it belongs to this same user and role
        if (isset($_SESSION['user'])) {
            $sessRole = $_SESSION['user']['role'] ?? '';
            $sameTable = $this->userModel->getTableForRole($sessRole) === $this->userModel->getTableForRole($role);
            if ($sameTable && intval($_SESSION['user']['id'] ?? 0) === $userId) {
                $_SESSION['user']['fname'] = $freshUser['fname'] ?? $fname;
                $_SESSION['user']['lname'] = $freshUser['lname'] ?? $lname;
                $_SESSION['user']['email'] = $freshUser['email'] ?? $email;
                if ($savedPic) {
                    $_SESSION['user']['profile_picture'] = $savedPic;
                }
            }
        }

        http_response_code(200);
        echo json_encode([
            'status' => 'success',
            'message' => !empty($password) ? 'Password updated successfully!' : 'Profile updated successfully!',
            'profile_picture' => $savedPic,
            'user' => $freshUser
        ]);
    }

    /**
     * Verify Staff or Student ID for JSO Barcode Scanner (Real-time DB)
     */
    public function verifyPersonnel()
    {
        $identifier = trim($_GET['identifier'] ?? $_GET['id'] ?? $_GET['code'] ?? '');
        if (empty($identifier)) {
            http_response_code(400);
            echo json_encode([
                'status' => 'error',
                'message' => 'Identifier parameter is required.'
            ]);
            return;
        }

        // 1. Search in Staff
        try {
            $stmt = $this->db->prepare("
                SELECT id, fname, lname, email, nic, employee_id, faculty, department, designation, status, profile_picture 
                FROM staff 
                WHERE employee_id = :id 
                   OR REPLACE(employee_id, ' ', '') = REPLACE(:id, ' ', '')
                   OR nic = :id 
                   OR email = :id 
                   OR LOWER(username) = LOWER(:id) 
                   OR CONCAT('STF-', id) = :id 
                   OR (employee_id IS NOT NULL AND employee_id != '' AND LOWER(employee_id) = LOWER(:id))
                LIMIT 1
            ");
            $stmt->execute([':id' => $identifier]);
            $staff = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($staff) {
                $fullName = trim(($staff['fname'] ?? '') . ' ' . ($staff['lname'] ?? ''));
                if (empty($fullName)) $fullName = $staff['email'];
                $isAuthorized = (strtolower(trim($staff['status'] ?? '')) === 'active');
                $photo = !empty($staff['profile_picture']) ? $staff['profile_picture'] : ("https://ui-avatars.com/api/?name=" . urlencode($fullName) . "&background=2563eb&color=fff");
                $empId = !empty($staff['employee_id']) ? $staff['employee_id'] : ('STF-' . $staff['id']);

                http_response_code(200);
                echo json_encode([
                    'status' => 'success',
                    'authorized' => $isAuthorized,
                    'category' => 'STAFF',
                    'message' => $isAuthorized ? 'Staff ID verified and active.' : ('Staff account is ' . ($staff['status'] ?? 'Inactive')),
                    'data' => [
                        'category' => 'STAFF',
                        'type' => (!empty($staff['designation']) ? $staff['designation'] : 'University Staff'),
                        'name' => $fullName,
                        'id' => 'Staff ID: ' . $empId,
                        'identifier' => $empId,
                        'destination' => trim(($staff['department'] ?? 'Department') . (!empty($staff['faculty']) ? ' • ' . $staff['faculty'] : '')),
                        'validDate' => $isAuthorized ? 'Active Staff' : ('Inactive (' . ($staff['status'] ?? 'Disabled') . ')'),
                        'photo' => $photo,
                        'status' => $staff['status'] ?? 'Active',
                        'nic' => $staff['nic'] ?? '',
                        'email' => $staff['email'] ?? '',
                        'department' => $staff['department'] ?? '',
                        'faculty' => $staff['faculty'] ?? ''
                    ]
                ]);
                return;
            }
        } catch (Exception $e) {}

        // 2. Search in Students
        try {
            $stmt = $this->db->prepare("
                SELECT id, fname, lname, email, nic, index_number, faculty, department, programme, status, profile_picture 
                FROM students 
                WHERE index_number = :id 
                   OR REPLACE(index_number, ' ', '') = REPLACE(:id, ' ', '')
                   OR nic = :id 
                   OR email = :id 
                   OR LOWER(username) = LOWER(:id) 
                   OR CONCAT('STU-', id) = :id 
                   OR (index_number IS NOT NULL AND index_number != '' AND LOWER(index_number) = LOWER(:id))
                LIMIT 1
            ");
            $stmt->execute([':id' => $identifier]);
            $student = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($student) {
                $fullName = trim(($student['fname'] ?? '') . ' ' . ($student['lname'] ?? ''));
                if (empty($fullName)) $fullName = $student['email'];
                $isAuthorized = (strtolower(trim($student['status'] ?? '')) === 'active');
                $photo = !empty($student['profile_picture']) ? $student['profile_picture'] : ("https://ui-avatars.com/api/?name=" . urlencode($fullName) . "&background=2563eb&color=fff");
                $stuId = !empty($student['index_number']) ? $student['index_number'] : ('STU-' . $student['id']);

                http_response_code(200);
                echo json_encode([
                    'status' => 'success',
                    'authorized' => $isAuthorized,
                    'category' => 'STUDENT',
                    'message' => $isAuthorized ? 'Student ID verified and active.' : ('Student account is ' . ($student['status'] ?? 'Inactive')),
                    'data' => [
                        'category' => 'STUDENT',
                        'type' => 'Student ID Pass',
                        'name' => $fullName,
                        'id' => 'Student ID: ' . $stuId,
                        'identifier' => $stuId,
                        'destination' => trim(($student['faculty'] ?? 'Faculty of Science') . ' • ' . ($student['programme'] ?? $student['department'] ?? 'UCSC')),
                        'validDate' => $isAuthorized ? 'Active Student' : ('Inactive (' . ($student['status'] ?? 'Disabled') . ')'),
                        'photo' => $photo,
                        'status' => $student['status'] ?? 'Active',
                        'nic' => $student['nic'] ?? '',
                        'email' => $student['email'] ?? '',
                        'faculty' => $student['faculty'] ?? '',
                        'department' => $student['department'] ?? ''
                    ]
                ]);
                return;
            }
        } catch (Exception $e) {}

        http_response_code(404);
        echo json_encode([
            'status' => 'not_found',
            'message' => 'No registered student or staff record found matching "' . $identifier . '".'
        ]);
    }

    /**
     * Get live on-duty Campus Security emergency contacts (CSOs & OICs) from DB
     */
    public function getEmergencyContacts()
    {
        $officers = [];

        try {
            $csoStmt = $this->db->query("SELECT id, fname, lname, phone, email, badge_id FROM `csos` WHERE status = 'Active' ORDER BY id ASC LIMIT 3");
            if ($csoStmt) {
                while ($row = $csoStmt->fetch(PDO::FETCH_ASSOC)) {
                    $name = trim(($row['fname'] ?? '') . ' ' . ($row['lname'] ?? ''));
                    if ($name && !empty($row['phone'])) {
                        $officers[] = [
                            'name' => $name,
                            'role' => 'Chief Security Officer (CSO)',
                            'sector' => 'Security Headquarters',
                            'phone' => trim($row['phone']),
                            'email' => trim($row['email'] ?? ''),
                            'badge_id' => trim($row['badge_id'] ?? '')
                        ];
                    }
                }
            }
        } catch (Exception $e) {}

        try {
            $oicStmt = $this->db->query("SELECT id, fname, lname, phone, email, badge_id, assigned_sector FROM `oics` WHERE status = 'Active' ORDER BY id ASC LIMIT 6");
            if ($oicStmt) {
                while ($row = $oicStmt->fetch(PDO::FETCH_ASSOC)) {
                    $name = trim(($row['fname'] ?? '') . ' ' . ($row['lname'] ?? ''));
                    if ($name && !empty($row['phone'])) {
                        $officers[] = [
                            'name' => $name,
                            'role' => 'Officer in Charge (OIC)',
                            'sector' => trim($row['assigned_sector'] ?? 'Campus Sector'),
                            'phone' => trim($row['phone']),
                            'email' => trim($row['email'] ?? ''),
                            'badge_id' => trim($row['badge_id'] ?? '')
                        ];
                    }
                }
            }
        } catch (Exception $e) {}

        http_response_code(200);
        echo json_encode([
            'status' => 'success',
            'count' => count($officers),
            'data' => $officers
        ]);
    }
}
