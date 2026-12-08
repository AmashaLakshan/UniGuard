<?php

require_once __DIR__ . '/../models/User.php';

class AuthController
{
    private $userModel;

    public function __construct($db)
    {
        $this->userModel = new User($db);
    }

    /**
     * Handle User Login
     */
    public function login()
    {
        // Receive request data (JSON or Form POST)
        $input = json_decode(file_get_contents('php://input'), true);
        if (!$input) {
            $input = $_POST;
        }

        $username = trim($input['username'] ?? '');
        $password = trim($input['password'] ?? '');

        if (empty($username) || empty($password)) {
            http_response_code(400);
            echo json_encode([
                'status' => 'error',
                'message' => 'Username/Email and Password are required.'
            ]);
            return;
        }

        $requiredRole = trim($input['required_role'] ?? '');

        // Search user by username or email (prioritizing required portal role if specified)
        $user = null;
        if (!empty($requiredRole)) {
            $user = $this->userModel->findByUsernameOrEmail($username, $requiredRole);
        }
        if (!$user) {
            $user = $this->userModel->findByUsernameOrEmail($username);
        }

        if (!$user || !password_verify($password, $user['password'])) {
            http_response_code(401);
            echo json_encode([
                'status' => 'error',
                'message' => 'Invalid email or password.'
            ]);
            return;
        }

        // Check account active status (Every user except System Admin cannot login if deactivated)
        $userRole = strtolower(trim($user['role'] ?? ''));
        $isAdminRole = in_array($userRole, ['admin', 'system admin']);

        if (!$isAdminRole && isset($user['status']) && strtolower(trim($user['status'])) === 'deactivated') {
            http_response_code(403);
            echo json_encode([
                'status' => 'error',
                'message' => 'Your Account is deactivated by the Admin'
            ]);
            return;
        }

        // Check role permission if required_role parameter is provided
        $requiredRole = trim($input['required_role'] ?? '');
        if (!empty($requiredRole) && !$this->isRoleMatch($user['role'], $requiredRole)) {
            http_response_code(403);
            echo json_encode([
                'status' => 'error',
                'message' => "Access denied. Your account role '{$user['role']}' is not authorized for {$requiredRole} login."
            ]);
            return;
        }

        // Start session and save authenticated user data
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        $userData = [
            'id' => $user['id'],
            'fname' => $user['fname'],
            'lname' => $user['lname'],
            'email' => $user['email'],
            'username' => $user['username'],
            'role' => $user['role'],
            'assigned_sector' => $user['assigned_sector'] ?? ($user['meta_data']['assigned_sector'] ?? ($user['department'] ?? '')),
            'badge_id' => $user['badge_id'] ?? ($user['meta_data']['badge_id'] ?? ''),
            'phone' => $user['phone'] ?? ($user['meta_data']['phone'] ?? '')
        ];

        $_SESSION['user'] = $userData;

        // Determine dashboard redirect URL based on role
        $redirectUrl = $this->getRedirectUrlForRole($user['role']);

        http_response_code(200);
        echo json_encode([
            'status' => 'success',
            'message' => 'Login successful.',
            'user' => $userData,
            'redirect' => $redirectUrl
        ]);
    }

    /**
     * Handle Visitor Account Registration
     */
    public function registerVisitor()
    {
        // Receive request data (JSON or Form POST)
        $input = json_decode(file_get_contents('php://input'), true);
        if (!$input) {
            $input = $_POST;
        }

        $fname = trim($input['fname'] ?? $input['firstName'] ?? $input['first_name'] ?? '');
        $lname = trim($input['lname'] ?? $input['lastName'] ?? $input['last_name'] ?? '');
        $email = strtolower(trim($input['email'] ?? ''));
        $password = trim($input['password'] ?? '');
        $confirmPassword = trim($input['confirm_password'] ?? $input['confirmPassword'] ?? '');

        // Validation
        if (empty($fname) || empty($email) || empty($password)) {
            http_response_code(400);
            echo json_encode([
                'status' => 'error',
                'message' => 'First name, email address, and password are required.'
            ]);
            return;
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            http_response_code(400);
            echo json_encode([
                'status' => 'error',
                'message' => 'Please provide a valid email address.'
            ]);
            return;
        }

        if (strlen($password) < 8) {
            http_response_code(400);
            echo json_encode([
                'status' => 'error',
                'message' => 'Password must contain at least 8 characters.'
            ]);
            return;
        }

        if (!empty($confirmPassword) && $password !== $confirmPassword) {
            http_response_code(400);
            echo json_encode([
                'status' => 'error',
                'message' => 'Passwords do not match.'
            ]);
            return;
        }

        // Check if email already registered across any portal account
        if ($this->userModel->emailExists($email)) {
            http_response_code(409);
            echo json_encode([
                'status' => 'error',
                'message' => 'An account with this email address already exists. Please log in instead.'
            ]);
            return;
        }

        // Hash password securely
        $hashedPassword = password_hash($password, PASSWORD_BCRYPT);
        $username = $email;

        $extraData = [
            'status' => 'Active'
        ];

        $userId = $this->userModel->create(
            $fname,
            $lname,
            $email,
            $username,
            $hashedPassword,
            'Visitor',
            'Active',
            $extraData
        );

        if ($userId) {
            http_response_code(201);
            echo json_encode([
                'status' => 'success',
                'message' => 'Visitor account created successfully. You can now log in.',
                'user_id' => $userId
            ]);
        } else {
            http_response_code(500);
            echo json_encode([
                'status' => 'error',
                'message' => 'Failed to create visitor account due to a database error. Please try again.'
            ]);
        }
    }

    /**
     * Handle User Logout
     */
    public function logout()
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        $_SESSION = array();

        if (ini_get("session.use_cookies")) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                time() - 42000,
                $params["path"],
                $params["domain"],
                $params["secure"],
                $params["httponly"]
            );
        }

        session_destroy();

        http_response_code(200);
        echo json_encode([
            'status' => 'success',
            'message' => 'Logout successful.'
        ]);
    }

    /**
     * Check active user session
     */
    public function checkAuth()
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        if (isset($_SESSION['user']) && !empty($_SESSION['user']['id'])) {
            $userRole = $_SESSION['user']['role'] ?? null;
            $freshUser = $this->userModel->findById($_SESSION['user']['id'], $userRole);
            $userData = $freshUser ? $freshUser : $_SESSION['user'];

            http_response_code(200);
            echo json_encode([
                'status' => 'success',
                'authenticated' => true,
                'user' => $userData
            ]);
        } else {
            http_response_code(401);
            echo json_encode([
                'status' => 'error',
                'authenticated' => false,
                'message' => 'User not authenticated.'
            ]);
        }
    }

    /**
     * Helper to map user role to dashboard view page
     */
    private function getRedirectUrlForRole($role)
    {
        $roleLower = strtolower(trim($role));

        switch ($roleLower) {
            case 'admin':
            case 'system admin':
                return '/Uniguard/FrontEnd/Member3/admin/dashboard/index.html';

            case 'cso':
            case 'chief security officer':
                return '/Uniguard/FrontEnd/Member1/cso/dashboard/index.html';

            case 'jso':
            case 'junior security officer':
            case 'security officer':
                return '/Uniguard/FrontEnd/Member1/jso/dashboard/index.html';

            case 'oic':
            case 'officer in charge':
                return '/Uniguard/FrontEnd/Member1/oic/dashboard/dashboard.html';

            case 'staff':
                return '/Uniguard/FrontEnd/Member3/staff/dashboard/index.html';

            case 'student':
                return '/Uniguard/FrontEnd/Member3/student/dashboard/index.html';

            case 'visitor':
                return '/Uniguard/FrontEnd/Member 2/Visitor/dashboard/dashboard.html';

            case 'university management':
            case 'university admin':
            case 'um':
                return '/Uniguard/FrontEnd/Member 2/UniversityManagement/dashboard/dashboard.html';

            case 'support agent':
            case 'support':
            case 'support account':
            case 'help centre':
            case 'help center staff':
                return '/Uniguard/FrontEnd/Member 4/dashboard.html';

            default:
                return '/Uniguard/FrontEnd/Member 2/UniversityManagement/dashboard/dashboard.html';
        }
    }

    /**
     * Helper to obtain DB connection and ensure password_resets table has OTP support
     */
    private function getDbConnection()
    {
        $connProperty = new ReflectionProperty($this->userModel, 'conn');
        $connProperty->setAccessible(true);
        $conn = $connProperty->getValue($this->userModel);
        $this->ensurePasswordResetsTable($conn);
        return $conn;
    }

    private function ensurePasswordResetsTable($conn)
    {
        $conn->exec("CREATE TABLE IF NOT EXISTS `password_resets` (
            `id` int(11) NOT NULL AUTO_INCREMENT,
            `user_id` int(11) NOT NULL,
            `role` varchar(50) NOT NULL,
            `email` varchar(150) NOT NULL,
            `otp_code` varchar(6) DEFAULT NULL,
            `token` varchar(64) DEFAULT NULL,
            `expires_at` datetime NOT NULL,
            `is_verified` tinyint(1) NOT NULL DEFAULT 0,
            `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            KEY `idx_email` (`email`),
            KEY `idx_otp` (`otp_code`),
            KEY `idx_token` (`token`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

        try {
            $cols = $conn->query("DESCRIBE password_resets")->fetchAll(PDO::FETCH_COLUMN);
            if (!in_array('otp_code', $cols)) {
                $conn->exec("ALTER TABLE password_resets ADD COLUMN otp_code VARCHAR(6) DEFAULT NULL AFTER email");
            }
            if (!in_array('is_verified', $cols)) {
                $conn->exec("ALTER TABLE password_resets ADD COLUMN is_verified TINYINT(1) NOT NULL DEFAULT 0 AFTER token");
            }
        } catch (Exception $e) {
            // Ignore if already altered
        }
    }

    /**
     * Request Password Reset:
     * Verifies NIC, Username, and Email match.
     * Generates a 6-digit OTP code and dispatches it via email with password criteria.
     * If mismatch: prompts user to contact support agent with link.
     */
    public function forgotPassword()
    {
        $input = json_decode(file_get_contents('php://input'), true);
        if (!$input) {
            $input = $_POST;
        }

        $nic = trim($input['nic'] ?? '');
        $email = trim($input['email'] ?? $input['username'] ?? '');

        if (empty($nic) || empty($email)) {
            http_response_code(400);
            echo json_encode([
                'status' => 'error',
                'matched' => false,
                'message' => 'NIC and Email Address are both required.',
                'support_email' => 'support@uniguard.lk'
            ]);
            return;
        }

        $user = $this->userModel->findByNicAndEmail($nic, $email);

        if (!$user) {
            http_response_code(404);
            echo json_encode([
                'status' => 'error',
                'matched' => false,
                'message' => 'The provided NIC and Email Address do not match our records. Please contact support via email at support@uniguard.lk.',
                'support_email' => 'support@uniguard.lk'
            ]);
            return;
        }

        // Account is matched! Create a 6-digit OTP and reset token
        try {
            $otpCode = str_pad((string)random_int(100000, 999999), 6, '0', STR_PAD_LEFT);
            $token = bin2hex(random_bytes(32));

            $conn = $this->getDbConnection();

            // Clean up old tokens for this email
            $delStmt = $conn->prepare("DELETE FROM password_resets WHERE email = :email");
            $delStmt->execute([':email' => $user['email']]);

            $insStmt = $conn->prepare("INSERT INTO password_resets (user_id, role, email, otp_code, token, expires_at, is_verified) VALUES (:uid, :role, :email, :otp, :token, DATE_ADD(NOW(), INTERVAL 10 MINUTE), 0)");
            $insStmt->execute([
                ':uid' => (int)$user['id'],
                ':role' => $user['role'],
                ':email' => $user['email'],
                ':otp' => $otpCode,
                ':token' => $token
            ]);

            // Construct Direct Reset Link as fallback/convenience
            $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? "https://" : "http://";
            $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
            $resetLink = "{$protocol}{$host}/Uniguard/FrontEnd/resetPassword.html?token={$token}";

            // Password Updating Criteria
            $criteria = [
                "Minimum 8 characters in length",
                "Contains at least one uppercase letter (A-Z)",
                "Contains at least one lowercase letter (a-z)",
                "Contains at least one number (0-9)",
                "Contains at least one special character (!@#$%^&*)"
            ];

            // Send notification email with OTP code & password criteria
            $subject = "UniGuard - Password Reset Verification Code: {$otpCode}";
            $to = $user['email'];
            $name = trim(($user['fname'] ?? '') . ' ' . ($user['lname'] ?? ''));
            if (empty($name)) {
                $name = $user['username'];
            }

            $emailBody = "Hello {$name},\n\n";
            $emailBody .= "We received a verified request to reset the password for your UniGuard account ({$user['username']}).\n\n";
            $emailBody .= "Your 6-Digit Email Verification Code (OTP) is:\n";
            $emailBody .= "====================================\n";
            $emailBody .= "            {$otpCode}              \n";
            $emailBody .= "====================================\n";
            $emailBody .= "This code is valid for 10 minutes.\n\n";
            $emailBody .= "Please update your password following these mandatory security criteria:\n";
            foreach ($criteria as $rule) {
                $emailBody .= " - {$rule}\n";
            }
            $emailBody .= "\nIf you prefer, you can also use this direct reset link:\n{$resetLink}\n\n";
            $emailBody .= "If you did not request this password reset, please contact campus security immediately.\n\n";
            $emailBody .= "UniGuard Security Management System\nUniversity of Colombo";

            $headers = "From: UniGuard Security <no-reply@uniguard.lk>\r\n" .
                       "Reply-To: support@uniguard.lk\r\n" .
                       "X-Mailer: PHP/" . phpversion();

            // Attempt mail() delivery (silently suppress if sendmail not setup locally)
            @mail($to, $subject, $emailBody, $headers);

            // Mask email for user privacy (e.g. j***e@domain.com)
            $parts = explode('@', $user['email']);
            $local = $parts[0];
            $domain = $parts[1] ?? '';
            $maskedLocal = (strlen($local) <= 2) ? $local . '***' : substr($local, 0, 1) . str_repeat('*', max(3, strlen($local) - 2)) . substr($local, -1);
            $maskedEmail = $maskedLocal . '@' . $domain;

            http_response_code(200);
            echo json_encode([
                'status' => 'success',
                'matched' => true,
                'message' => "Verification successful! A 6-digit OTP code has been dispatched to {$maskedEmail}.",
                'email_masked' => $maskedEmail,
                'email' => $user['email'],
                'user' => [
                    'username' => $user['username'],
                    'email' => $user['email'],
                    'role' => $user['role'],
                    'name' => $name
                ],
                'criteria' => $criteria,
                'reset_link' => $resetLink,
                'dev_otp' => $otpCode // Included for local test convenience without SMTP
            ]);
        } catch (Exception $e) {
            http_response_code(500);
            echo json_encode([
                'status' => 'error',
                'message' => 'Server error while generating OTP: ' . $e->getMessage()
            ]);
        }
    }

    /**
     * Verify 6-digit OTP code sent to user email
     */
    public function verifyOtp()
    {
        $input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
        $email = strtolower(trim($input['email'] ?? ''));
        $otp = trim($input['otp'] ?? '');

        if (empty($email) || empty($otp)) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => 'Email and 6-digit OTP code are required.']);
            return;
        }

        try {
            $conn = $this->getDbConnection();
            $stmt = $conn->prepare("SELECT * FROM password_resets WHERE LOWER(TRIM(email)) = :email AND otp_code = :otp AND expires_at > NOW() AND is_verified = 0 ORDER BY id DESC LIMIT 1");
            $stmt->execute([
                ':email' => $email,
                ':otp' => $otp
            ]);
            $record = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$record) {
                http_response_code(400);
                echo json_encode([
                    'status' => 'error',
                    'message' => 'Invalid or expired OTP code. Please double-check the code from your email or request a new one.'
                ]);
                return;
            }

            // Mark OTP as verified and grant a 15-minute window to set new password
            $upd = $conn->prepare("UPDATE password_resets SET is_verified = 1, expires_at = DATE_ADD(NOW(), INTERVAL 15 MINUTE) WHERE id = :id");
            $upd->execute([':id' => $record['id']]);

            http_response_code(200);
            echo json_encode([
                'status' => 'success',
                'message' => 'OTP verified successfully. You may now set your new password.',
                'token' => $record['token'],
                'email' => $record['email'],
                'role' => $record['role']
            ]);
        } catch (Exception $e) {
            http_response_code(500);
            echo json_encode(['status' => 'error', 'message' => 'Server error while verifying OTP: ' . $e->getMessage()]);
        }
    }

    /**
     * Resend a fresh 6-digit OTP code to the registered email
     */
    public function resendOtp()
    {
        $input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
        $email = strtolower(trim($input['email'] ?? ''));

        if (empty($email)) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => 'Email address is required.']);
            return;
        }

        try {
            $conn = $this->getDbConnection();
            $stmt = $conn->prepare("SELECT * FROM password_resets WHERE LOWER(TRIM(email)) = :email ORDER BY id DESC LIMIT 1");
            $stmt->execute([':email' => $email]);
            $record = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$record) {
                http_response_code(404);
                echo json_encode(['status' => 'error', 'message' => 'No active password reset session found for this email.']);
                return;
            }

            $newOtp = str_pad((string)random_int(100000, 999999), 6, '0', STR_PAD_LEFT);
            $upd = $conn->prepare("UPDATE password_resets SET otp_code = :otp, expires_at = DATE_ADD(NOW(), INTERVAL 10 MINUTE), is_verified = 0 WHERE id = :id");
            $upd->execute([':otp' => $newOtp, ':id' => $record['id']]);

            $subject = "UniGuard - New Verification Code: {$newOtp}";
            $to = $record['email'];
            $emailBody = "Hello,\n\nYour new UniGuard password reset code is: {$newOtp}\n\nValid for 10 minutes.\n\nUniGuard Security Management";
            $headers = "From: UniGuard Security <no-reply@uniguard.lk>\r\nReply-To: support@uniguard.lk\r\nX-Mailer: PHP/" . phpversion();
            @mail($to, $subject, $emailBody, $headers);

            http_response_code(200);
            echo json_encode([
                'status' => 'success',
                'message' => 'A fresh 6-digit code has been sent to your email.',
                'dev_otp' => $newOtp
            ]);
        } catch (Exception $e) {
            http_response_code(500);
            echo json_encode(['status' => 'error', 'message' => 'Server error while resending OTP: ' . $e->getMessage()]);
        }
    }

    /**
     * Verify Reset Token validity
     */
    public function verifyResetToken()
    {
        $input = json_decode(file_get_contents('php://input'), true) ?? $_GET;
        $token = trim($input['token'] ?? '');

        if (empty($token)) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => 'Token is required.']);
            return;
        }

        $connProperty = new ReflectionProperty($this->userModel, 'conn');
        $connProperty->setAccessible(true);
        $conn = $connProperty->getValue($this->userModel);

        $stmt = $conn->prepare("SELECT * FROM password_resets WHERE token = :token AND expires_at > NOW() LIMIT 1");
        $stmt->execute([':token' => $token]);
        $record = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$record) {
            http_response_code(400);
            echo json_encode([
                'status' => 'error',
                'message' => 'This password reset link is invalid or has expired. Please submit a new request.'
            ]);
            return;
        }

        http_response_code(200);
        echo json_encode([
            'status' => 'success',
            'email' => $record['email'],
            'role' => $record['role']
        ]);
    }

    /**
     * Reset Password using valid token
     */
    public function resetPassword()
    {
        $input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
        $token = trim($input['token'] ?? '');
        $newPassword = $input['new_password'] ?? '';
        $confirmPassword = $input['confirm_password'] ?? '';

        if (empty($token) || empty($newPassword)) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => 'Token and new password are required.']);
            return;
        }

        if ($newPassword !== $confirmPassword) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => 'Passwords do not match.']);
            return;
        }

        if (strlen($newPassword) < 8) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => 'Password must contain at least 8 characters.']);
            return;
        }

        if (!preg_match('/[A-Z]/', $newPassword) || !preg_match('/[a-z]/', $newPassword) || !preg_match('/[0-9]/', $newPassword)) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => 'Password must include uppercase, lowercase, and numeric characters.']);
            return;
        }

        $conn = $this->getDbConnection();

        $stmt = $conn->prepare("SELECT * FROM password_resets WHERE token = :token AND expires_at > NOW() LIMIT 1");
        $stmt->execute([':token' => $token]);
        $record = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$record) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => 'Reset link has expired or is invalid.']);
            return;
        }

        $updated = $this->userModel->updatePassword($record['user_id'], $record['role'], $newPassword);

        if ($updated) {
            // Delete used token
            $del = $conn->prepare("DELETE FROM password_resets WHERE token = :token");
            $del->execute([':token' => $token]);

            $loginRedirect = $this->getRedirectUrlForRole($record['role']);

            http_response_code(200);
            echo json_encode([
                'status' => 'success',
                'message' => 'Password has been updated successfully. You can now login with your new password.',
                'redirect' => $loginRedirect
            ]);
        } else {
            http_response_code(500);
            echo json_encode(['status' => 'error', 'message' => 'Failed to update password. Please try again.']);
        }
    }

    /**
     * Check if user role matches the required portal role
     */
    private function isRoleMatch($userRole, $requiredRole)
    {
        $u = strtolower(trim($userRole));
        $r = strtolower(trim($requiredRole));

        if ($u === $r) {
            return true;
        }

        $aliases = [
            'cso' => ['cso', 'chief security officer'],
            'jso' => ['jso', 'junior security officer', 'security officer'],
            'oic' => ['oic', 'officer in charge'],
            'admin' => ['admin', 'system admin'],
            'staff' => ['staff'],
            'student' => ['student'],
            'visitor' => ['visitor'],
            'university management' => ['university management', 'university admin', 'um'],
            'support agent' => ['support agent', 'support account', 'support', 'help centre', 'help center staff', 'user', 'user agent']
        ];

        foreach ($aliases as $key => $roleGroup) {
            if (in_array($r, $roleGroup) && in_array($u, $roleGroup)) {
                return true;
            }
        }

        return false;
    }
}
