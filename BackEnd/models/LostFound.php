<?php
/**
 * Lost & Found Model - UniGuard
 */
class LostFound
{
    private $db;
    private $tableItems = 'lost_found_items';
    private $tableClaims = 'lost_found_claims';
    private static $schemaChecked = false;

    public function __construct($db)
    {
        $this->db = $db;
        $this->ensureSchemaColumns();
    }

    /**
     * Self-heal schema to ensure JSO message response columns exist on lost_found_items
     */
    private function ensureSchemaColumns()
    {
        if (self::$schemaChecked) return;
        self::$schemaChecked = true;
        try {
            $cols = $this->db->query("DESCRIBE `{$this->tableItems}`")->fetchAll(PDO::FETCH_COLUMN);
            if (!in_array('jso_message', $cols)) {
                $this->db->exec("ALTER TABLE `{$this->tableItems}` ADD COLUMN `jso_message` TEXT DEFAULT NULL");
            }
            if (!in_array('jso_responded_by', $cols)) {
                $this->db->exec("ALTER TABLE `{$this->tableItems}` ADD COLUMN `jso_responded_by` VARCHAR(150) DEFAULT NULL");
            }
            if (!in_array('jso_responded_at', $cols)) {
                $this->db->exec("ALTER TABLE `{$this->tableItems}` ADD COLUMN `jso_responded_at` TIMESTAMP NULL DEFAULT NULL");
            }
        } catch (Exception $e) {
            // Table may not exist yet or user lacks ALTER privilege
        }
    }

    /**
     * Get active FOUND items posted by JSO visible on the Public Feed
     */
    public function getPublicFeed($filterType = null, $search = null)
    {
        $sql = "
            SELECT 
                i.*,
                (SELECT COUNT(*) FROM {$this->tableClaims} c WHERE c.item_id = i.id AND c.status = 'Pending') AS pending_claims_count,
                (SELECT COUNT(*) FROM {$this->tableClaims} c WHERE c.item_id = i.id AND c.status = 'Approved') AS approved_claims_count
            FROM {$this->tableItems} i
            WHERE i.is_public_feed = 1 
              AND i.type = 'Found'
              AND LOWER(i.reported_by_role) = 'jso'
              AND i.status NOT IN ('Withdrawn', 'Returned')
        ";
        $params = [];

        if (!empty($search)) {
            $sql .= " AND (i.item_name LIKE :search OR i.description LIKE :search OR i.location LIKE :search OR i.category LIKE :search)";
            $params[':search'] = '%' . $search . '%';
        }

        $sql .= " ORDER BY i.id DESC";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Get Lost Item reports submitted by a specific student or staff member
     */
    public function getMyReports($userId = null, $userContact = null, $userEmail = null)
    {
        $sql = "
            SELECT 
                i.*,
                (SELECT COUNT(*) FROM {$this->tableClaims} c WHERE c.item_id = i.id) AS total_claims_count,
                (SELECT c.status FROM {$this->tableClaims} c WHERE c.item_id = i.id ORDER BY c.id DESC LIMIT 1) AS latest_claim_status
            FROM {$this->tableItems} i
            WHERE i.type = 'Lost'
              AND i.status != 'Withdrawn'
        ";
        $params = [];
        $conditions = [];

        if (!empty($userId)) {
            $conditions[] = "i.reported_by_id = :uid";
            $params[':uid'] = intval($userId);
        }

        if (!empty($userContact)) {
            $conditions[] = "i.reported_by_contact = :contact";
            $params[':contact'] = $userContact;
        }

        if (!empty($userEmail)) {
            $conditions[] = "i.reported_by_contact = :email";
            $params[':email'] = $userEmail;
        }

        if (!empty($conditions)) {
            $sql .= " AND (" . implode(" OR ", $conditions) . ")";
        }

        $sql .= " ORDER BY i.id DESC";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Get all Lost Item reports submitted by Students & Staff for JSO review
     */
    public function getLostReportsForJso($status = null)
    {
        $sql = "
            SELECT i.*
            FROM {$this->tableItems} i
            WHERE i.type = 'Lost'
              AND i.status != 'Withdrawn'
        ";
        $params = [];

        if (!empty($status) && strtolower($status) !== 'all') {
            $sql .= " AND LOWER(i.status) = :status";
            $params[':status'] = strtolower($status);
        }

        $sql .= " ORDER BY FIELD(i.status, 'Pending', 'Active', 'Matched', 'Claimed', 'Returned'), i.id DESC";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * JSO responds to a Student/Staff Lost Item report (e.g. item found at Marshal Office)
     */
    public function respondToLostReport($itemId, $message, $newStatus = 'Matched', $officerName = 'JSO Security Officer')
    {
        $allowed = ['Matched', 'Returned', 'Pending', 'Active'];
        $cleanStatus = in_array($newStatus, $allowed) ? $newStatus : 'Matched';

        $stmt = $this->db->prepare("
            UPDATE {$this->tableItems}
            SET status = :status,
                jso_message = :msg,
                jso_responded_by = :officer,
                jso_responded_at = CURRENT_TIMESTAMP,
                updated_at = CURRENT_TIMESTAMP
            WHERE id = :id AND type = 'Lost'
        ");
        return $stmt->execute([
            ':status' => $cleanStatus,
            ':msg' => $message,
            ':officer' => $officerName,
            ':id' => intval($itemId)
        ]);
    }

    /**
     * Get single item by ID
     */
    public function getItemById($id)
    {
        $stmt = $this->db->prepare("SELECT * FROM {$this->tableItems} WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => $id]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    /**
     * Create a new Lost or Found Item report
     */
    public function createItem($data)
    {
        // Generate item code if not provided
        $year = date('Y');
        $code = 'LF-' . $year . '-' . strtoupper(bin2hex(random_bytes(3)));

        $sql = "
            INSERT INTO {$this->tableItems} 
            (`item_code`, `item_name`, `category`, `type`, `status`, `is_public_feed`, `item_date`, `location`, `description`, `photo`, `reported_by_id`, `reported_by_role`, `reported_by_name`, `reported_by_contact`)
            VALUES (:code, :name, :category, :type, :status, :is_feed, :date, :location, :description, :photo, :by_id, :by_role, :by_name, :by_contact)
        ";

        $stmt = $this->db->prepare($sql);
        $stmt->execute([
            ':code' => $code,
            ':name' => $data['item_name'],
            ':category' => $data['category'] ?? 'Other',
            ':type' => ucfirst(strtolower($data['type'] ?? 'Lost')),
            ':status' => $data['status'] ?? 'Active',
            ':is_feed' => isset($data['is_public_feed']) ? intval($data['is_public_feed']) : 1,
            ':date' => $data['item_date'] ?? date('Y-m-d'),
            ':location' => $data['location'],
            ':description' => $data['description'],
            ':photo' => $data['photo'] ?? null,
            ':by_id' => !empty($data['reported_by_id']) ? intval($data['reported_by_id']) : null,
            ':by_role' => $data['reported_by_role'] ?? 'Student',
            ':by_name' => $data['reported_by_name'] ?? 'Anonymous',
            ':by_contact' => $data['reported_by_contact'] ?? null
        ]);

        return $this->db->lastInsertId();
    }

    /**
     * Withdraw/cancel a report
     */
    public function withdrawItem($id, $userId = null)
    {
        $sql = "UPDATE {$this->tableItems} SET status = 'Withdrawn', is_public_feed = 0 WHERE id = :id";
        $params = [':id' => $id];

        if (!empty($userId)) {
            $sql .= " AND reported_by_id = :uid";
            $params[':uid'] = intval($userId);
        }

        $stmt = $this->db->prepare($sql);
        return $stmt->execute($params);
    }

    /**
     * Permanently delete a Lost & Found item (JSO moderation)
     */
    public function deleteItem($id)
    {
        $id = intval($id);
        if (!$id) {
            return false;
        }

        // Remove any linked claims first (in addition to FK ON DELETE CASCADE)
        $claimStmt = $this->db->prepare("DELETE FROM {$this->tableClaims} WHERE item_id = :id");
        $claimStmt->execute([':id' => $id]);

        $stmt = $this->db->prepare("DELETE FROM {$this->tableItems} WHERE id = :id");
        $stmt->execute([':id' => $id]);
        return $stmt->rowCount() > 0;
    }

    /**
     * Submit an ownership claim for an item
     */
    public function createClaim($data)
    {
        $sql = "
            INSERT INTO {$this->tableClaims}
            (`item_id`, `claimant_id`, `claimant_role`, `claimant_name`, `claimant_identifier`, `claimant_phone`, `claim_notes`, `status`)
            VALUES (:item_id, :c_id, :role, :c_name, :c_ident, :phone, :notes, 'Pending')
        ";

        $stmt = $this->db->prepare($sql);
        $stmt->execute([
            ':item_id' => intval($data['item_id']),
            ':c_id' => !empty($data['claimant_id']) ? intval($data['claimant_id']) : null,
            ':role' => $data['claimant_role'] ?? 'Student',
            ':c_name' => $data['claimant_name'],
            ':c_ident' => $data['claimant_identifier'],
            ':phone' => $data['claimant_phone'] ?? null,
            ':notes' => $data['claim_notes']
        ]);

        $insertId = $this->db->lastInsertId();

        // If item was Active, mark as Matched so users see it is pending review
        $this->db->prepare("UPDATE {$this->tableItems} SET status = 'Matched' WHERE id = :id AND status = 'Active'")
                 ->execute([':id' => intval($data['item_id'])]);

        return $insertId;
    }

    /**
     * Get claims (for JSO review)
     */
    public function getClaims($status = null)
    {
        $sql = "
            SELECT 
                c.*,
                i.item_code,
                i.item_name,
                i.category,
                i.type AS item_type,
                i.location AS item_location,
                i.photo AS item_photo,
                i.status AS item_status
            FROM {$this->tableClaims} c
            JOIN {$this->tableItems} i ON c.item_id = i.id
        ";
        $params = [];

        if (!empty($status)) {
            $sql .= " WHERE LOWER(c.status) = :status";
            $params[':status'] = strtolower($status);
        }

        $sql .= " ORDER BY c.id DESC";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Get single claim by ID
     */
    public function getClaimById($claimId)
    {
        $sql = "
            SELECT 
                c.*,
                i.item_code,
                i.item_name,
                i.category,
                i.type AS item_type,
                i.location AS item_location,
                i.description AS item_description,
                i.photo AS item_photo,
                i.status AS item_status,
                i.reported_by_name,
                i.reported_by_contact
            FROM {$this->tableClaims} c
            JOIN {$this->tableItems} i ON c.item_id = i.id
            WHERE c.id = :id
            LIMIT 1
        ";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':id' => $claimId]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    /**
     * Update claim status (Approve or Reject by JSO)
     */
    public function updateClaimStatus($claimId, $newStatus, $reviewedByName = null, $remarks = null)
    {
        $newStatus = ucfirst(strtolower($newStatus)); // Approved or Rejected

        $stmt = $this->db->prepare("
            UPDATE {$this->tableClaims}
            SET status = :status,
                reviewed_by_name = :reviewer,
                review_remarks = :remarks,
                updated_at = CURRENT_TIMESTAMP
            WHERE id = :id
        ");
        $success = $stmt->execute([
            ':status' => $newStatus,
            ':reviewer' => $reviewedByName,
            ':remarks' => $remarks,
            ':id' => $claimId
        ]);

        if ($success) {
            $claim = $this->getClaimById($claimId);
            if ($claim) {
                $itemId = $claim['item_id'];
                if ($newStatus === 'Approved') {
                    // Item is resolved/returned to owner
                    $this->db->prepare("UPDATE {$this->tableItems} SET status = 'Returned', is_public_feed = 0 WHERE id = :id")
                             ->execute([':id' => $itemId]);
                } else if ($newStatus === 'Rejected') {
                    // Check if there are other pending claims
                    $hasOther = $this->db->prepare("SELECT COUNT(*) FROM {$this->tableClaims} WHERE item_id = :id AND status = 'Pending'");
                    $hasOther->execute([':id' => $itemId]);
                    if ($hasOther->fetchColumn() == 0) {
                        $this->db->prepare("UPDATE {$this->tableItems} SET status = 'Active' WHERE id = :id")
                                 ->execute([':id' => $itemId]);
                    }
                }
            }
        }

        return $success;
    }

    /**
     * Get Stats for JSO dashboard
     */
    public function getStatsForJso()
    {
        $feedCount = $this->db->query("SELECT COUNT(*) FROM {$this->tableItems} WHERE is_public_feed = 1 AND type = 'Found' AND LOWER(reported_by_role) = 'jso' AND status NOT IN ('Withdrawn', 'Returned')")->fetchColumn();
        $claimsCount = $this->db->query("SELECT COUNT(*) FROM {$this->tableClaims} WHERE status = 'Pending'")->fetchColumn();
        $lostReportsPending = $this->db->query("SELECT COUNT(*) FROM {$this->tableItems} WHERE type = 'Lost' AND status IN ('Pending', 'Active')")->fetchColumn();
        $returnedWeek = $this->db->query("SELECT COUNT(*) FROM {$this->tableItems} WHERE status IN ('Returned', 'Claimed') AND updated_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)")->fetchColumn();

        return [
            'feed_count' => intval($feedCount),
            'pending_claims' => intval($claimsCount),
            'lost_reports_pending' => intval($lostReportsPending),
            'returned_this_week' => intval($returnedWeek)
        ];
    }

    /**
     * Get Stats for Student / Staff dashboard
     */
    public function getStatsForUser($userId = null, $userContact = null, $userEmail = null)
    {
        $reports = $this->getMyReports($userId, $userContact, $userEmail);
        $total = count($reports);
        $pending = count(array_filter($reports, function ($r) { return in_array($r['status'], ['Pending', 'Active']); }));
        $claimed = count(array_filter($reports, function ($r) { return in_array($r['status'], ['Claimed', 'Returned', 'Matched']); }));

        return [
            'total_reports' => $total,
            'pending_reports' => $pending,
            'claimed_reports' => $claimed
        ];
    }
}
