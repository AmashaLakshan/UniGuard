<?php

require_once __DIR__ . '/../models/VehiclePass.php';

class VehiclePassController
{
    private $vehiclePassModel;
    private $db;

    public function __construct($db)
    {
        $this->db = $db;
        $this->vehiclePassModel = new VehiclePass($db);
    }

    /**
     * Submit a new vehicle pass request (Student or Staff)
     */
    public function requestPass()
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        $input = json_decode(file_get_contents('php://input'), true);
        if (!$input) {
            $input = $_POST;
        }

        $user = $_SESSION['user'] ?? null;

        $requesterName = trim($input['requester_name'] ?? ($user ? ($user['name'] ?? trim(($user['fname'] ?? '') . ' ' . ($user['lname'] ?? ''))) : ''));
        $requesterRole = trim($input['requester_role'] ?? ($user['role'] ?? 'student'));
        $requesterEmail = trim($input['requester_email'] ?? ($user['email'] ?? ''));
        $requesterPhone = trim($input['requester_phone'] ?? ($user['phone'] ?? ''));
        $regStaffId = trim($input['reg_staff_id'] ?? ($user['index_number'] ?? ($user['employee_id'] ?? '')));
        $vehicleNumber = trim($input['vehicle_number'] ?? '');
        $vehicleType = trim($input['vehicle_type'] ?? 'Car');
        $purpose = trim($input['purpose'] ?? 'Daily Academic/Administrative Travel');
        $passType = trim($input['pass_type'] ?? 'standard');
        $sector = trim($input['sector'] ?? '');
        $nightDate = trim($input['night_date'] ?? '');
        $nightStartTimeRaw = trim($input['night_start_time'] ?? '');
        $nightEndTimeRaw = trim($input['night_end_time'] ?? '');
        $userId = $user['id'] ?? ($input['user_id'] ?? null);

        // Validation
        if (empty($vehicleNumber)) {
            http_response_code(400);
            echo json_encode([
                'status' => 'error',
                'message' => 'Vehicle number is required.'
            ]);
            return;
        }

        if (empty($requesterName)) {
            http_response_code(400);
            echo json_encode([
                'status' => 'error',
                'message' => 'Requester name is required.'
            ]);
            return;
        }

        // Night Pass specific validation: Sector is mandatory
        $nightStartDatetime = null;
        $nightEndDatetime = null;

        if ($passType === 'night') {
            if (empty($sector)) {
                http_response_code(400);
                echo json_encode([
                    'status' => 'error',
                    'message' => 'Target Sector / Location is mandatory for Night Vehicle Pass requests.'
                ]);
                return;
            }

            // Parse night date/time
            date_default_timezone_set('Asia/Colombo');
            $datePart = !empty($nightDate) ? $nightDate : date('Y-m-d');
            $startTimePart = !empty($nightStartTimeRaw) ? $nightStartTimeRaw : '20:00';
            $endTimePart = !empty($nightEndTimeRaw) ? $nightEndTimeRaw : '06:00';

            // Check if full datetime was provided or separate parts
            if (strpos($nightStartTimeRaw, ' ') !== false) {
                $nightStartDatetime = date('Y-m-d H:i:s', strtotime($nightStartTimeRaw));
            } else {
                $nightStartDatetime = date('Y-m-d H:i:s', strtotime("{$datePart} {$startTimePart}"));
            }

            if (strpos($nightEndTimeRaw, ' ') !== false) {
                $nightEndDatetime = date('Y-m-d H:i:s', strtotime($nightEndTimeRaw));
            } else {
                // If end time is earlier or equal to start time, cross midnight into next day
                if (strtotime("{$datePart} {$endTimePart}") <= strtotime("{$datePart} {$startTimePart}")) {
                    $nextDay = date('Y-m-d', strtotime("{$datePart} +1 day"));
                    $nightEndDatetime = date('Y-m-d H:i:s', strtotime("{$nextDay} {$endTimePart}"));
                } else {
                    $nightEndDatetime = date('Y-m-d H:i:s', strtotime("{$datePart} {$endTimePart}"));
                }
            }

            // NIGHT PASS EXPIRY DATE (STRICT MAXIMUM 3 DAYS)
            $startDate = date('Y-m-d', strtotime($nightStartDatetime));
            $maxExpireDate = date('Y-m-d', strtotime("{$startDate} +3 days"));
            $requestedExpireDate = trim($input['expire_date'] ?? $input['night_expire_date'] ?? '');

            if (!empty($requestedExpireDate) && $requestedExpireDate >= $startDate && $requestedExpireDate <= $maxExpireDate) {
                $expireDate = $requestedExpireDate;
            } else {
                $expireDate = $maxExpireDate;
            }

            // Cap nightEndDatetime so it does not exceed the 3-day max window
            $maxEndDatetime = date('Y-m-d 23:59:59', strtotime("{$startDate} +3 days"));
            if (strtotime($nightEndDatetime) > strtotime($maxEndDatetime)) {
                $nightEndDatetime = $maxEndDatetime;
            }
        } else {
            $startDate = date('Y-m-d');
            $expireDate = date('Y-m-d', strtotime('+1 year'));
        }

        // Clean vehicle number format
        $cleanVno = strtoupper(trim(preg_replace('/\s+/', ' ', $vehicleNumber)));

        // Duplicate check: Disallow duplicate passes for the vehicle number
        $existingPass = $this->vehiclePassModel->getActiveOrPendingByVehicle($cleanVno);
        if ($existingPass) {
            http_response_code(409);
            $existingStatus = htmlspecialchars($existingPass['status']);
            $existingCode = htmlspecialchars($existingPass['pass_code']);
            $existingType = htmlspecialchars($existingPass['pass_type'] ?? 'vehicle');
            echo json_encode([
                'status' => 'error',
                'message' => "Duplicate Vehicle Number: An active or pending {$existingType} pass already exists for vehicle {$cleanVno} (Pass Code: {$existingCode}, Status: {$existingStatus}). Duplicate vehicle passes are not permitted."
            ]);
            return;
        }

        // Generate unique pass code
        $randomCode = strtoupper(bin2hex(random_bytes(3)));
        $prefix = ($passType === 'night') ? 'NVP-' : 'VP-';
        $passCode = $prefix . date('Y') . '-' . $randomCode;

        // Unique barcode string
        $barcodePrefix = ($passType === 'night') ? 'UGNP-' : 'UGVP-';
        $barcode = $barcodePrefix . date('y') . '-' . $randomCode;

        $passData = [
            'pass_code' => $passCode,
            'user_id' => $userId,
            'requester_name' => $requesterName,
            'requester_role' => strtolower($requesterRole),
            'requester_email' => $requesterEmail,
            'requester_phone' => $requesterPhone,
            'reg_staff_id' => $regStaffId,
            'vehicle_number' => $cleanVno,
            'vehicle_type' => $vehicleType,
            'purpose' => $purpose,
            'pass_type' => $passType,
            'sector' => !empty($sector) ? $sector : null,
            'night_start_time' => $nightStartDatetime,
            'night_end_time' => $nightEndDatetime,
            'issued_date' => $startDate,
            'expire_date' => $expireDate,
            'barcode' => $barcode,
            'review_remarks' => null
        ];

        try {
            $insertId = $this->vehiclePassModel->create($passData);
            if ($insertId) {
                $created = $this->vehiclePassModel->getById($insertId);
                http_response_code(201);
                echo json_encode([
                    'status' => 'success',
                    'message' => 'Vehicle pass request submitted successfully. It is now awaiting review by University Management.',
                    'data' => $created
                ]);
            } else {
                throw new Exception('Failed to insert vehicle pass request.');
            }
        } catch (Exception $e) {
            http_response_code(500);
            echo json_encode([
                'status' => 'error',
                'message' => 'Failed to submit vehicle pass request: ' . $e->getMessage()
            ]);
        }
    }

    /**
     * Get list of passes (with filters for UM, or scoped to requester for Student/Staff)
     */
    public function getPasses()
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        $user = $_SESSION['user'] ?? null;
        $userRole = strtolower($user['role'] ?? '');

        $filters = [];

        // Check query params
        if (isset($_GET['status']) && $_GET['status'] !== 'all') {
            $filters['status'] = $_GET['status'];
        }
        if (isset($_GET['role']) && $_GET['role'] !== 'all') {
            $filters['role'] = $_GET['role'];
        }
        if (isset($_GET['pass_type']) && $_GET['pass_type'] !== 'all') {
            $filters['pass_type'] = $_GET['pass_type'];
        }
        if (isset($_GET['sector']) && $_GET['sector'] !== 'all') {
            $filters['sector'] = $_GET['sector'];
        }
        if (isset($_GET['search']) && !empty($_GET['search'])) {
            $filters['search'] = trim($_GET['search']);
        }

        // Scope passes for student/staff unless UM/admin/cso
        $elevatedRoles = ['university management', 'admin', 'cso', 'oic'];
        $isElevated = in_array($userRole, $elevatedRoles);

        if (!$isElevated) {
            if ($user) {
                if (!empty($user['email'])) {
                    $filters['requester_email'] = $user['email'];
                } elseif (!empty($user['id'])) {
                    $filters['user_id'] = $user['id'];
                }
            } elseif (isset($_GET['email'])) {
                $filters['requester_email'] = trim($_GET['email']);
            } elseif (isset($_GET['user_id'])) {
                $filters['user_id'] = intval($_GET['user_id']);
            }
        } else {
            // For UM, if they specifically want to filter by user_id/email
            if (!empty($_GET['user_id'])) {
                $filters['user_id'] = intval($_GET['user_id']);
            }
            if (!empty($_GET['email'])) {
                $filters['requester_email'] = trim($_GET['email']);
            }
        }

        try {
            $passes = $this->vehiclePassModel->getAll($filters);
            echo json_encode([
                'status' => 'success',
                'count' => count($passes),
                'data' => $passes
            ]);
        } catch (Exception $e) {
            http_response_code(500);
            echo json_encode([
                'status' => 'error',
                'message' => 'Failed to fetch vehicle passes: ' . $e->getMessage()
            ]);
        }
    }

    /**
     * Get UM dashboard vehicle pass statistics
     */
    public function getStats()
    {
        try {
            $stats = $this->vehiclePassModel->getStats();
            echo json_encode([
                'status' => 'success',
                'data' => $stats
            ]);
        } catch (Exception $e) {
            http_response_code(500);
            echo json_encode([
                'status' => 'error',
                'message' => 'Failed to load stats: ' . $e->getMessage()
            ]);
        }
    }

    /**
     * Get OIC Night Vehicle Pass statistics
     */
    public function getNightStats()
    {
        $sector = $_GET['sector'] ?? null;
        try {
            $stats = $this->vehiclePassModel->getNightStats($sector);
            echo json_encode([
                'status' => 'success',
                'data' => $stats
            ]);
        } catch (Exception $e) {
            http_response_code(500);
            echo json_encode([
                'status' => 'error',
                'message' => 'Failed to load night stats: ' . $e->getMessage()
            ]);
        }
    }

    /**
     * Review vehicle pass (Approve or Decline) by University Management or Sector OIC
     */
    public function reviewPass()
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        $user = $_SESSION['user'] ?? null;
        $userRole = strtolower($user['role'] ?? '');

        // Default reviewer fallback if not signed in or in dev mode
        $defaultReviewer = ($userRole === 'oic') ? 'Officer In Charge' : 'University Management';
        $reviewerName = $user ? ($user['name'] ?? trim(($user['fname'] ?? '') . ' ' . ($user['lname'] ?? ''))) : $defaultReviewer;

        $input = json_decode(file_get_contents('php://input'), true);
        if (!$input) {
            $input = $_POST;
        }

        $passId = intval($input['pass_id'] ?? 0);
        $action = trim(strtolower($input['review_action'] ?? $input['action'] ?? ''));
        $remarks = trim($input['remarks'] ?? $input['review_remarks'] ?? '');
        $expireDate = !empty($input['expire_date']) ? trim($input['expire_date']) : null;

        if (!$passId) {
            http_response_code(400);
            echo json_encode([
                'status' => 'error',
                'message' => 'Pass ID is required.'
            ]);
            return;
        }

        $pass = $this->vehiclePassModel->getById($passId);
        if (!$pass) {
            http_response_code(404);
            echo json_encode([
                'status' => 'error',
                'message' => 'Vehicle pass record not found.'
            ]);
            return;
        }

        $status = ($action === 'approve' || $action === 'approved') ? 'Approved' : 'Rejected';

        // For night passes, enforce strict max 3-day expiry date
        if ($pass['pass_type'] === 'night') {
            $baseStart = !empty($pass['night_start_time']) 
                ? date('Y-m-d', strtotime($pass['night_start_time'])) 
                : (!empty($pass['issued_date']) ? $pass['issued_date'] : date('Y-m-d'));
            $maxExpire = date('Y-m-d', strtotime("{$baseStart} +3 days"));

            if (empty($expireDate) || $expireDate > $maxExpire || $expireDate < $baseStart) {
                $expireDate = (!empty($pass['expire_date']) && $pass['expire_date'] <= $maxExpire) 
                    ? $pass['expire_date'] 
                    : $maxExpire;
            }
        } elseif (empty($expireDate)) {
            $expireDate = date('Y-m-d', strtotime('+1 year'));
        }

        // If approving, check if another active pass was somehow approved for this vehicle
        if ($status === 'Approved') {
            $activeOther = $this->vehiclePassModel->getActiveOrPendingByVehicle($pass['vehicle_number'], null, $passId);
            if ($activeOther && $activeOther['status'] === 'Approved') {
                http_response_code(409);
                echo json_encode([
                    'status' => 'error',
                    'message' => "Duplicate Vehicle Number: Another active approved pass ({$activeOther['pass_code']}) already exists for vehicle {$pass['vehicle_number']}."
                ]);
                return;
            }
        }

        $success = $this->vehiclePassModel->updateReview($passId, $status, $reviewerName, $remarks, $expireDate);

        if ($success) {
            $updated = $this->vehiclePassModel->getById($passId);
            echo json_encode([
                'status' => 'success',
                'message' => "Vehicle pass {$updated['pass_code']} has been successfully {$status}.",
                'data' => $updated
            ]);
        } else {
            http_response_code(500);
            echo json_encode([
                'status' => 'error',
                'message' => 'Failed to update vehicle pass status.'
            ]);
        }
    }

    /**
     * Get single vehicle pass details
     */
    public function getPass()
    {
        $id = intval($_GET['id'] ?? 0);
        $code = trim($_GET['pass_code'] ?? '');

        if ($id) {
            $pass = $this->vehiclePassModel->getById($id);
        } elseif (!empty($code)) {
            $pass = $this->vehiclePassModel->getByPassCode($code);
        } else {
            http_response_code(400);
            echo json_encode([
                'status' => 'error',
                'message' => 'Vehicle pass ID or pass_code is required.'
            ]);
            return;
        }

        if ($pass) {
            echo json_encode([
                'status' => 'success',
                'data' => $pass
            ]);
        } else {
            http_response_code(404);
            echo json_encode([
                'status' => 'error',
                'message' => 'Vehicle pass not found.'
            ]);
        }
    }

    /**
     * Verify vehicle pass by vehicle number, barcode, or pass code (JSO Terminal)
     * Supports both standard daytime passes and time-windowed Night Vehicle Passes
     */
    public function verifyVehiclePass()
    {
        $query = trim($_GET['vehicle_no'] ?? $_GET['pass_id'] ?? $_GET['code'] ?? $_GET['q'] ?? $_POST['vehicle_no'] ?? $_POST['pass_id'] ?? $_POST['code'] ?? $_POST['q'] ?? '');
        if (empty($query)) {
            $input = json_decode(file_get_contents('php://input'), true);
            $query = trim($input['vehicle_no'] ?? $input['pass_id'] ?? $input['code'] ?? $input['q'] ?? '');
        }

        if (empty($query)) {
            http_response_code(400);
            echo json_encode([
                'status' => 'error',
                'authorized' => false,
                'message' => 'Vehicle number or barcode is required.'
            ]);
            return;
        }

        $allPasses = $this->vehiclePassModel->findAllByVehicleOrCode($query);

        if (empty($allPasses)) {
            http_response_code(404);
            echo json_encode([
                'status' => 'not_found',
                'authorized' => false,
                'message' => "Unregistered Vehicle. No vehicle permit found matching '{$query}'."
            ]);
            return;
        }

        date_default_timezone_set('Asia/Colombo');
        $now = date('Y-m-d H:i:s');
        $today = date('Y-m-d');

        // Look for approved night pass, pending night pass, approved standard pass, etc.
        $approvedNight = null;
        $pendingNight = null;
        $rejectedNight = null;
        $approvedStandard = null;
        $pendingStandard = null;
        $rejectedStandard = null;

        foreach ($allPasses as $p) {
            if ($p['pass_type'] === 'night') {
                if ($p['status'] === 'Approved' && !$approvedNight) $approvedNight = $p;
                elseif ($p['status'] === 'Pending' && !$pendingNight) $pendingNight = $p;
                elseif ($p['status'] === 'Rejected' && !$rejectedNight) $rejectedNight = $p;
            } else {
                if ($p['status'] === 'Approved' && !$approvedStandard) $approvedStandard = $p;
                elseif ($p['status'] === 'Pending' && !$pendingStandard) $pendingStandard = $p;
                elseif ($p['status'] === 'Rejected' && !$rejectedStandard) $rejectedStandard = $p;
            }
        }

        // Check if query is explicitly a night pass barcode/code
        $isExplicitNightQuery = (stripos($query, 'UGNP-') === 0 || stripos($query, 'NVP-') === 0);

        // Decide which record to prioritize
        $isAuthorized = false;
        $isNightPass = false;
        $isWithinWindow = false;
        $isNightExpired = false;
        $message = '';
        $chosen = null;

        // 1. If an approved night pass exists, check its strict 3-day expiry & time period
        if ($approvedNight) {
            $startTime = $approvedNight['night_start_time'];
            $endTime = $approvedNight['night_end_time'];
            $expireDate = $approvedNight['expire_date'] ?? null;
            $issuedDate = $approvedNight['issued_date'] ?? null;

            // Maximum allowed expiry is strictly 3 days from start/issued date
            $baseStart = !empty($startTime) ? date('Y-m-d', strtotime($startTime)) : (!empty($issuedDate) ? $issuedDate : date('Y-m-d', strtotime($approvedNight['created_at'])));
            $maxAllowedExpire = date('Y-m-d', strtotime("{$baseStart} +3 days"));

            if (empty($expireDate) || $expireDate > $maxAllowedExpire) {
                $expireDate = $maxAllowedExpire;
            }

            // Expiration check:
            // 1) Status in DB is already 'Expired'
            // 2) Current date is past expireDate ($today > $expireDate)
            // 3) OR current time is past night_end_time ($now > $endTime)
            // 4) OR current time is past 3 days from baseStart
            if ($approvedNight['status'] === 'Expired' || $today > $expireDate || ($endTime && $now > $endTime) || (strtotime($now) > strtotime("{$baseStart} +3 days 23:59:59"))) {
                $isNightExpired = true;
                $expireFormatted = date('d M Y', strtotime($expireDate));

                // Auto-mark as Expired in database if it was Approved
                if ($approvedNight['status'] === 'Approved') {
                    $this->vehiclePassModel->markExpired($approvedNight['id'], $expireDate);
                    $approvedNight['status'] = 'Expired';
                }
                $approvedNight['expire_date'] = $expireDate;
            }

            if ($isNightExpired) {
                // Night pass is EXPIRED: CANNOT be verified as an active night pass!
                $isAuthorized = false;
                $isNightPass = true;
                $isWithinWindow = false;
                $chosen = $approvedNight;
                $expireFormatted = date('d M Y', strtotime($expireDate));
                $message = "Access Denied - Night Vehicle Pass is EXPIRED (Expired on {$expireFormatted}). All night vehicle passes are strictly valid for a maximum of 3 days and cannot be verified after expiration.";
            } else {
                // Not expired! Check whether currently within allowed hours window
                $isCurrentlyWithin = true;
                if ($startTime && $now < $startTime) {
                    $isCurrentlyWithin = false;
                }
                if ($endTime && $now > $endTime) {
                    $isCurrentlyWithin = false;
                }

                if ($isCurrentlyWithin) {
                    // Currently in the requested night period!
                    $isAuthorized = true;
                    $isNightPass = true;
                    $isWithinWindow = true;
                    $chosen = $approvedNight;
                    $chosen['expire_date'] = $expireDate;
                    $startFormatted = $startTime ? date('h:i A', strtotime($startTime)) : 'Night Start';
                    $endFormatted = $endTime ? date('d M Y, h:i A', strtotime($endTime)) : 'Night End';
                    $message = "Access Authorized - ACTIVE NIGHT VEHICLE PASS for {$approvedNight['sector']}. Valid until {$endFormatted} (Expires: {$expireDate}).";
                } elseif ($isExplicitNightQuery || !$approvedStandard) {
                    // Outside window and no approved standard pass to fall back on
                    $isAuthorized = false;
                    $isNightPass = true;
                    $isWithinWindow = false;
                    $chosen = $approvedNight;
                    $chosen['expire_date'] = $expireDate;

                    if ($startTime && $now < $startTime) {
                        $startFormatted = date('d M Y, h:i A', strtotime($startTime));
                        $message = "Night Pass Inactive - Requested night period has not started yet. Permitted from {$startFormatted} in {$approvedNight['sector']}.";
                    } else {
                        $endFormatted = date('d M Y, h:i A', strtotime($endTime));
                        $message = "Night Pass Expired - Night vehicle pass expired on {$endFormatted} for {$approvedNight['sector']}.";
                    }
                }
            }
        }

        // 2. If not an explicit night pass query and night pass was not expired or we can fall back to standard
        if (!$isAuthorized && !$isExplicitNightQuery && $approvedStandard) {
            $expireDate = $approvedStandard['expire_date'] ?? null;
            if ($expireDate && $expireDate < $today) {
                $isAuthorized = false;
                $message = "Access Denied - Standard Vehicle Pass Expired on {$expireDate}.";
                $chosen = $approvedStandard;
            } else {
                $isAuthorized = true;
                $chosen = $approvedStandard;
                if ($isNightExpired) {
                    $message = "Access Authorized (General Vehicle Pass). Note: Night Vehicle Permit EXPIRED on " . date('d M Y', strtotime($approvedNight['expire_date'])) . " (Night access is NOT authorized).";
                } else {
                    $message = "Access Authorized. Standard Vehicle Pass is active.";
                }
            }
        }

        // 3. If still not resolved, check pending or rejected
        if (!$chosen) {
            if ($isExplicitNightQuery) {
                $chosen = $pendingNight ?? $rejectedNight ?? $allPasses[0];
            } else {
                $chosen = $pendingNight ?? $pendingStandard ?? $rejectedNight ?? $rejectedStandard ?? $allPasses[0];
            }

            $isNightPass = ($chosen['pass_type'] === 'night');
            if ($chosen['status'] === 'Pending') {
                $reviewerRole = $isNightPass ? 'Sector OIC' : 'University Management';
                $message = "Access Denied - " . ($isNightPass ? "Night vehicle pass" : "Vehicle pass") . " is currently pending {$reviewerRole} approval.";
            } elseif ($chosen['status'] === 'Rejected') {
                $reviewerRole = $isNightPass ? 'Sector OIC' : 'University Management';
                $message = "Access Denied - " . ($isNightPass ? "Night vehicle pass" : "Vehicle pass") . " was rejected by {$reviewerRole}" . (!empty($chosen['review_remarks']) ? ": " . $chosen['review_remarks'] : ".");
            }
        }

        // Check current gate presence status (Inside vs Outside)
        $vehicleNumber = trim($chosen['vehicle_number'] ?? '');
        $passCode = trim($chosen['pass_code'] ?? '');
        $presence = [
            'is_inside' => false,
            'entry_state' => 0, // 0 = outside, 1 = inside
            'last_movement' => null,
            'last_movement_time' => null,
            'last_gate' => null,
            'can_record_entry' => true,
            'can_record_exit' => false
        ];

        try {
            $stmtPres = $this->db->prepare("SELECT movement_type, gate_name, created_at FROM gate_logs 
                                            WHERE (identifier = :vno OR identifier = :pcode) 
                                              AND movement_type IN ('ENTRY', 'EXIT') 
                                            ORDER BY id DESC LIMIT 1");
            $stmtPres->execute([':vno' => $vehicleNumber, ':pcode' => $passCode]);
            $lastMove = $stmtPres->fetch(PDO::FETCH_ASSOC);

            if ($lastMove && $lastMove['movement_type'] === 'ENTRY') {
                $presence['is_inside'] = true;
                $presence['entry_state'] = 1;
                $presence['last_movement'] = 'ENTRY';
                $presence['last_movement_time'] = $lastMove['created_at'];
                $presence['last_gate'] = $lastMove['gate_name'];
                $presence['can_record_entry'] = false;
                $presence['can_record_exit'] = true;
            } elseif ($lastMove && $lastMove['movement_type'] === 'EXIT') {
                $presence['is_inside'] = false;
                $presence['entry_state'] = 0;
                $presence['last_movement'] = 'EXIT';
                $presence['last_movement_time'] = $lastMove['created_at'];
                $presence['last_gate'] = $lastMove['gate_name'];
                $presence['can_record_entry'] = true;
                $presence['can_record_exit'] = false;
            }
        } catch (Exception $e) {
            // Silently fall back to outside
        }

        http_response_code(200);
        echo json_encode([
            'status' => 'success',
            'category' => 'VEHICLE',
            'authorized' => $isAuthorized,
            'is_night_pass' => ($chosen['pass_type'] === 'night'),
            'is_within_window' => $isWithinWindow,
            'is_expired' => ($isNightExpired || ($chosen['status'] ?? '') === 'Expired'),
            'message' => $message,
            'presence' => $presence,
            'data' => $chosen,
            'night_pass' => $approvedNight,
            'standard_pass' => $approvedStandard,
            'all_passes' => $allPasses
        ]);
    }
}
