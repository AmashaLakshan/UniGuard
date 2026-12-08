<?php
/**
 * Lost & Found Controller - UniGuard
 */
require_once __DIR__ . '/../models/LostFound.php';

class LostFoundController
{
    private $db;
    private $model;

    public function __construct($db)
    {
        $this->db = $db;
        $this->model = new LostFound($db);
    }

    /**
     * Get active items visible on the public campus feed
     */
    public function getPublicFeed()
    {
        header('Content-Type: application/json');
        try {
            $filterType = $_GET['type'] ?? null;
            $search = $_GET['search'] ?? null;

            if ($filterType === 'all') {
                $filterType = null;
            }

            $items = $this->model->getPublicFeed($filterType, $search);

            // Format dates and time strings
            $now = time();
            foreach ($items as &$item) {
                $timeDiff = $now - strtotime($item['created_at']);
                if ($timeDiff < 60) {
                    $item['time_ago'] = 'Just now';
                } elseif ($timeDiff < 3600) {
                    $item['time_ago'] = floor($timeDiff / 60) . 'm ago';
                } elseif ($timeDiff < 86400) {
                    $item['time_ago'] = 'Today, ' . date('h:i A', strtotime($item['created_at']));
                } elseif ($timeDiff < 172800) {
                    $item['time_ago'] = 'Yesterday';
                } else {
                    $item['time_ago'] = floor($timeDiff / 86400) . ' days ago';
                }

                // Choose suitable FontAwesome icon based on category
                $item['icon'] = $this->getCategoryIcon($item['category'], $item['type']);
            }

            http_response_code(200);
            echo json_encode([
                'status' => 'success',
                'count' => count($items),
                'data' => $items
            ]);
        } catch (Exception $e) {
            http_response_code(500);
            echo json_encode([
                'status' => 'error',
                'message' => 'Failed to load public feed: ' . $e->getMessage()
            ]);
        }
    }

    /**
     * Get reports submitted by the logged-in student or staff member
     */
    public function getMyReports()
    {
        header('Content-Type: application/json');
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        try {
            $userId = isset($_GET['user_id']) ? intval($_GET['user_id']) : (isset($_SESSION['user']['id']) ? intval($_SESSION['user']['id']) : null);
            $contact = $_GET['contact'] ?? null;
            $email = $_GET['email'] ?? ($_SESSION['user']['email'] ?? null);

            $reports = $this->model->getMyReports($userId, $contact, $email);

            http_response_code(200);
            echo json_encode([
                'status' => 'success',
                'count' => count($reports),
                'data' => $reports
            ]);
        } catch (Exception $e) {
            http_response_code(500);
            echo json_encode([
                'status' => 'error',
                'message' => 'Failed to load personal reports: ' . $e->getMessage()
            ]);
        }
    }

    /**
     * Create a new Lost or Found Item report
     */
    public function createReport()
    {
        header('Content-Type: application/json');
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        $input = $_POST;
        if (empty($input)) {
            $rawInput = file_get_contents('php://input');
            $input = json_decode($rawInput, true) ?? [];
        }

        $itemName = trim($input['item_name'] ?? '');
        $category = trim($input['category'] ?? 'Other');
        $type = ucfirst(strtolower(trim($input['type'] ?? 'Lost')));
        $location = trim($input['location'] ?? '');
        $description = trim($input['description'] ?? '');
        $itemDate = trim($input['item_date'] ?? date('Y-m-d'));

        if (empty($itemName) || empty($location) || empty($description)) {
            http_response_code(400);
            echo json_encode([
                'status' => 'error',
                'message' => 'Item name, location, and description are required.'
            ]);
            return;
        }

        // Reporter identification
        $reportedById = !empty($input['reported_by_id']) ? intval($input['reported_by_id']) : ($_SESSION['user']['id'] ?? null);
        $reportedByRole = trim($input['reported_by_role'] ?? ($_SESSION['user']['role'] ?? 'Student'));
        $reportedByName = trim($input['reported_by_name'] ?? '');
        if (empty($reportedByName) && isset($_SESSION['user'])) {
            $u = $_SESSION['user'];
            $reportedByName = trim(($u['fname'] ?? '') . ' ' . ($u['lname'] ?? '')) ?: ($u['username'] ?? 'Anonymous');
        }
        if (empty($reportedByName)) {
            $reportedByName = 'Campus User';
        }

        $reportedByContact = trim($input['reported_by_contact'] ?? ($_SESSION['user']['email'] ?? ''));

        // Handle Photo (File upload or Base64 or URL)
        $photoUrl = null;
        if (isset($_FILES['photo']) && $_FILES['photo']['error'] === UPLOAD_ERR_OK) {
            $photoUrl = $this->handleFileUpload($_FILES['photo']);
        } elseif (!empty($input['photo'])) {
            if (strpos($input['photo'], 'data:image/') === 0) {
                $photoUrl = $this->handleBase64Image($input['photo']);
            } else {
                $photoUrl = trim($input['photo']);
            }
        }

        // Enforce role-based Lost & Found workflow:
        // - JSO can ONLY post Found items to the Public Feed
        // - Students and Staff can ONLY submit private Lost item reports to JSO
        $roleLower = strtolower($reportedByRole);
        if (in_array($roleLower, ['jso', 'junior security officer', 'security officer'])) {
            $reportedByRole = 'JSO';
            $type = 'Found';
            $isPublicFeed = 1;
            $status = 'Active';
        } else {
            $type = 'Lost';
            $isPublicFeed = 0;
            $status = 'Pending';
        }

        // Default placeholder photo if none provided
        if (empty($photoUrl)) {
            if ($type === 'Found') {
                $photoUrl = 'https://images.unsplash.com/photo-1524805444758-089113d48a6d?w=600&auto=format&fit=crop&q=80';
            } else {
                $photoUrl = null;
            }
        }

        try {
            $insertId = $this->model->createItem([
                'item_name' => $itemName,
                'category' => $category,
                'type' => $type,
                'status' => $status,
                'is_public_feed' => $isPublicFeed,
                'item_date' => $itemDate,
                'location' => $location,
                'description' => $description,
                'photo' => $photoUrl,
                'reported_by_id' => $reportedById,
                'reported_by_role' => $reportedByRole,
                'reported_by_name' => $reportedByName,
                'reported_by_contact' => $reportedByContact
            ]);

            $newItem = $this->model->getItemById($insertId);

            http_response_code(201);
            echo json_encode([
                'status' => 'success',
                'message' => ($reportedByRole === 'JSO')
                    ? 'Found item posted to the public campus feed.'
                    : 'Your lost item report has been sent to the Marshal Office / JSO for review.',
                'data' => $newItem
            ]);
        } catch (Exception $e) {
            http_response_code(500);
            echo json_encode([
                'status' => 'error',
                'message' => 'Failed to save report: ' . $e->getMessage()
            ]);
        }
    }

    /**
     * Withdraw a submitted report
     */
    public function withdrawReport()
    {
        header('Content-Type: application/json');
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        $input = $_POST;
        if (empty($input)) {
            $rawInput = file_get_contents('php://input');
            $input = json_decode($rawInput, true) ?? [];
        }

        $id = intval($input['id'] ?? ($_GET['id'] ?? 0));
        if (!$id) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => 'Report ID is required.']);
            return;
        }

        $userId = $_SESSION['user']['id'] ?? null;

        try {
            $success = $this->model->withdrawItem($id, $userId);
            if ($success) {
                http_response_code(200);
                echo json_encode([
                    'status' => 'success',
                    'message' => 'Report has been withdrawn.'
                ]);
            } else {
                http_response_code(404);
                echo json_encode(['status' => 'error', 'message' => 'Report not found or already closed.']);
            }
        } catch (Exception $e) {
            http_response_code(500);
            echo json_encode(['status' => 'error', 'message' => 'Failed to withdraw report: ' . $e->getMessage()]);
        }
    }

    /**
     * Delete a Lost & Found item from the feed and database (JSO action)
     */
    public function deleteItem()
    {
        header('Content-Type: application/json');
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        $input = $_POST;
        if (empty($input)) {
            $rawInput = file_get_contents('php://input');
            $input = json_decode($rawInput, true) ?? [];
        }

        $id = intval($input['id'] ?? $input['item_id'] ?? ($_GET['id'] ?? 0));
        if (!$id) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => 'Item ID is required.']);
            return;
        }

        try {
            $existing = $this->model->getItemById($id);
            if (!$existing) {
                http_response_code(404);
                echo json_encode(['status' => 'error', 'message' => 'Item not found or already deleted.']);
                return;
            }

            $deleted = $this->model->deleteItem($id);
            if ($deleted) {
                // Clean up local uploaded photo if stored under /Uniguard/uploads/lost_found/
                $photo = trim($existing['photo'] ?? '');
                $localPrefix = '/Uniguard/uploads/lost_found/';
                if (strpos($photo, $localPrefix) === 0) {
                    $fileName = basename($photo);
                    $filePath = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'lost_found' . DIRECTORY_SEPARATOR . $fileName;
                    if (is_file($filePath)) {
                        @unlink($filePath);
                    }
                }

                http_response_code(200);
                echo json_encode([
                    'status' => 'success',
                    'message' => 'Item "' . ($existing['item_name'] ?? 'Item') . '" has been deleted from the feed.'
                ]);
            } else {
                http_response_code(500);
                echo json_encode(['status' => 'error', 'message' => 'Failed to delete item from database.']);
            }
        } catch (Exception $e) {
            http_response_code(500);
            echo json_encode(['status' => 'error', 'message' => 'Error deleting item: ' . $e->getMessage()]);
        }
    }

    /**
     * Submit an ownership claim for an item on the public feed
     */
    public function submitClaim()
    {
        header('Content-Type: application/json');
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        $input = $_POST;
        if (empty($input)) {
            $rawInput = file_get_contents('php://input');
            $input = json_decode($rawInput, true) ?? [];
        }

        $itemId = intval($input['item_id'] ?? 0);
        $claimNotes = trim($input['claim_notes'] ?? '');
        $claimantName = trim($input['claimant_name'] ?? '');
        $claimantId = trim($input['claimant_identifier'] ?? $input['claimant_id_num'] ?? '');
        $claimantPhone = trim($input['claimant_phone'] ?? '');
        $claimantRole = trim($input['claimant_role'] ?? ($_SESSION['user']['role'] ?? 'Student'));

        // Fallback to session credentials if not filled
        if (empty($claimantName) && isset($_SESSION['user'])) {
            $u = $_SESSION['user'];
            $claimantName = trim(($u['fname'] ?? '') . ' ' . ($u['lname'] ?? '')) ?: ($u['username'] ?? 'User');
        }
        if (empty($claimantId) && isset($_SESSION['user'])) {
            $u = $_SESSION['user'];
            $claimantId = $u['index_number'] ?? $u['employee_id'] ?? $u['email'] ?? ('User-' . ($u['id'] ?? ''));
        }

        if (!$itemId || empty($claimNotes)) {
            http_response_code(400);
            echo json_encode([
                'status' => 'error',
                'message' => 'Item ID and description/claim notes are required.'
            ]);
            return;
        }

        $item = $this->model->getItemById($itemId);
        if (!$item) {
            http_response_code(404);
            echo json_encode(['status' => 'error', 'message' => 'Item not found.']);
            return;
        }

        try {
            $claimId = $this->model->createClaim([
                'item_id' => $itemId,
                'claimant_id' => $_SESSION['user']['id'] ?? null,
                'claimant_role' => $claimantRole,
                'claimant_name' => $claimantName,
                'claimant_identifier' => $claimantId,
                'claimant_phone' => $claimantPhone,
                'claim_notes' => $claimNotes
            ]);

            http_response_code(201);
            echo json_encode([
                'status' => 'success',
                'message' => "Your claim has been submitted to campus security for verification.",
                'claim_id' => $claimId
            ]);
        } catch (Exception $e) {
            http_response_code(500);
            echo json_encode([
                'status' => 'error',
                'message' => 'Failed to submit claim: ' . $e->getMessage()
            ]);
        }
    }

    /**
     * Get claims list (for JSO Review)
     */
    public function getClaims()
    {
        header('Content-Type: application/json');
        try {
            $status = $_GET['status'] ?? null;
            $claims = $this->model->getClaims($status);

            http_response_code(200);
            echo json_encode([
                'status' => 'success',
                'count' => count($claims),
                'data' => $claims
            ]);
        } catch (Exception $e) {
            http_response_code(500);
            echo json_encode([
                'status' => 'error',
                'message' => 'Failed to load claims: ' . $e->getMessage()
            ]);
        }
    }

    /**
     * JSO Review Claim (Approve or Reject)
     */
    public function reviewClaim()
    {
        header('Content-Type: application/json');
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        $input = $_POST;
        if (empty($input)) {
            $rawInput = file_get_contents('php://input');
            $input = json_decode($rawInput, true) ?? [];
        }

        $claimId = intval($input['claim_id'] ?? 0);
        $action = strtolower(trim($input['action'] ?? '')); // approve or reject
        $remarks = trim($input['remarks'] ?? '');

        if (!$claimId || !in_array($action, ['approve', 'reject'])) {
            http_response_code(400);
            echo json_encode([
                'status' => 'error',
                'message' => 'Claim ID and a valid action (approve or reject) are required.'
            ]);
            return;
        }

        $reviewerName = 'JSO Security Officer';
        if (isset($_SESSION['user'])) {
            $u = $_SESSION['user'];
            $reviewerName = trim(($u['fname'] ?? '') . ' ' . ($u['lname'] ?? '')) ?: ($u['username'] ?? 'JSO');
        }

        $newStatus = ($action === 'approve') ? 'Approved' : 'Rejected';

        try {
            $success = $this->model->updateClaimStatus($claimId, $newStatus, $reviewerName, $remarks);
            if ($success) {
                http_response_code(200);
                echo json_encode([
                    'status' => 'success',
                    'message' => ($action === 'approve')
                        ? 'Claim verified and approved. The item has been marked as returned.'
                        : 'Claim rejected. The item remains on the active feed.'
                ]);
            } else {
                http_response_code(400);
                echo json_encode(['status' => 'error', 'message' => 'Failed to update claim.']);
            }
        } catch (Exception $e) {
            http_response_code(500);
            echo json_encode(['status' => 'error', 'message' => 'Error reviewing claim: ' . $e->getMessage()]);
        }
    }

    /**
     * Get all Lost Item reports submitted by Students & Staff (for JSO review)
     */
    public function getLostReportsForJso()
    {
        header('Content-Type: application/json');
        try {
            $status = $_GET['status'] ?? null;
            $reports = $this->model->getLostReportsForJso($status);

            $now = time();
            foreach ($reports as &$item) {
                $timeDiff = $now - strtotime($item['created_at']);
                if ($timeDiff < 60) {
                    $item['time_ago'] = 'Just now';
                } elseif ($timeDiff < 3600) {
                    $item['time_ago'] = floor($timeDiff / 60) . 'm ago';
                } elseif ($timeDiff < 86400) {
                    $item['time_ago'] = 'Today, ' . date('h:i A', strtotime($item['created_at']));
                } elseif ($timeDiff < 172800) {
                    $item['time_ago'] = 'Yesterday';
                } else {
                    $item['time_ago'] = floor($timeDiff / 86400) . ' days ago';
                }
            }

            http_response_code(200);
            echo json_encode([
                'status' => 'success',
                'count' => count($reports),
                'data' => $reports
            ]);
        } catch (Exception $e) {
            http_response_code(500);
            echo json_encode([
                'status' => 'error',
                'message' => 'Failed to load lost item reports: ' . $e->getMessage()
            ]);
        }
    }

    /**
     * JSO sends a message to a Student/Staff who reported a lost item (e.g., found at Marshal Office)
     */
    public function notifyLostReportOwner()
    {
        header('Content-Type: application/json');
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        $input = $_POST;
        if (empty($input)) {
            $rawInput = file_get_contents('php://input');
            $input = json_decode($rawInput, true) ?? [];
        }

        $itemId = intval($input['item_id'] ?? $input['id'] ?? 0);
        $message = trim($input['message'] ?? $input['jso_message'] ?? '');
        $newStatus = trim($input['status'] ?? 'Matched'); // Matched = Found & Ready at Marshal Office; Returned = Handed Over

        if (!$itemId) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => 'Report ID is required.']);
            return;
        }

        if (empty($message)) {
            $message = ($newStatus === 'Returned')
                ? 'Your lost item has been collected from the Marshal Office and marked as returned.'
                : 'Good news! Your lost item has been found. Please visit the Marshal Office physically with your University ID to collect it.';
        }

        $officerName = trim($input['officer_name'] ?? '');
        if (empty($officerName) && isset($_SESSION['user'])) {
            $u = $_SESSION['user'];
            $officerName = trim(($u['fname'] ?? '') . ' ' . ($u['lname'] ?? '')) ?: ($u['username'] ?? 'JSO Officer');
        }
        if (empty($officerName)) {
            $officerName = 'Marshal Office (JSO)';
        }

        try {
            $existing = $this->model->getItemById($itemId);
            if (!$existing || strtolower($existing['type'] ?? '') !== 'lost') {
                http_response_code(404);
                echo json_encode(['status' => 'error', 'message' => 'Lost item report not found.']);
                return;
            }

            $ok = $this->model->respondToLostReport($itemId, $message, $newStatus, $officerName);
            if ($ok) {
                $updated = $this->model->getItemById($itemId);
                http_response_code(200);
                echo json_encode([
                    'status' => 'success',
                    'message' => ($newStatus === 'Returned')
                        ? 'Lost report marked as Returned / Collected.'
                        : 'Message sent to the reporter. They have been notified to collect the item at the Marshal Office.',
                    'data' => $updated
                ]);
            } else {
                http_response_code(500);
                echo json_encode(['status' => 'error', 'message' => 'Failed to update lost item report.']);
            }
        } catch (Exception $e) {
            http_response_code(500);
            echo json_encode(['status' => 'error', 'message' => 'Error sending notification: ' . $e->getMessage()]);
        }
    }

    /**
     * Get statistics metrics for JSO or Student/Staff
     */
    public function getStats()
    {
        header('Content-Type: application/json');
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        $role = strtolower(trim($_GET['role'] ?? ($_SESSION['user']['role'] ?? '')));

        try {
            if ($role === 'jso') {
                $stats = $this->model->getStatsForJso();
            } else {
                $userId = isset($_GET['user_id']) ? intval($_GET['user_id']) : ($_SESSION['user']['id'] ?? null);
                $contact = $_GET['contact'] ?? null;
                $email = $_GET['email'] ?? ($_SESSION['user']['email'] ?? null);
                $stats = $this->model->getStatsForUser($userId, $contact, $email);
            }

            http_response_code(200);
            echo json_encode([
                'status' => 'success',
                'data' => $stats
            ]);
        } catch (Exception $e) {
            http_response_code(500);
            echo json_encode(['status' => 'error', 'message' => 'Failed to load stats: ' . $e->getMessage()]);
        }
    }

    // Helper: Save uploaded file
    private function handleFileUpload($file)
    {
        $uploadDir = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'lost_found';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0777, true);
        }

        $allowedExts = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, $allowedExts)) {
            return null;
        }

        $filename = 'lf_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
        $destination = $uploadDir . DIRECTORY_SEPARATOR . $filename;

        if (move_uploaded_file($file['tmp_name'], $destination)) {
            return '/Uniguard/uploads/lost_found/' . $filename;
        }
        return null;
    }

    // Helper: Save base64 image
    private function handleBase64Image($base64Data)
    {
        $uploadDir = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'lost_found';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0777, true);
        }

        $dataParts = explode(',', $base64Data, 2);
        if (count($dataParts) !== 2) return null;

        $meta = $dataParts[0];
        $binary = base64_decode($dataParts[1]);
        if (!$binary) return null;

        $ext = 'jpg';
        if (strpos($meta, 'png') !== false) $ext = 'png';
        elseif (strpos($meta, 'webp') !== false) $ext = 'webp';

        $filename = 'lf_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
        $destination = $uploadDir . DIRECTORY_SEPARATOR . $filename;

        if (file_put_contents($destination, $binary) !== false) {
            return '/Uniguard/uploads/lost_found/' . $filename;
        }
        return null;
    }

    // Helper: Icon for category
    private function getCategoryIcon($category, $type)
    {
        $cat = strtolower(trim($category));
        if (strpos($cat, 'id') !== false || strpos($cat, 'doc') !== false) return 'id-card';
        if (strpos($cat, 'elect') !== false || strpos($cat, 'phone') !== false || strpos($cat, 'laptop') !== false) return 'laptop';
        if (strpos($cat, 'bag') !== false || strpos($cat, 'wallet') !== false) return 'wallet';
        if (strpos($cat, 'cloth') !== false) return 'shirt';
        if (strpos($cat, 'key') !== false) return 'key';
        return $type === 'Found' ? 'box' : 'box-open';
    }
}
