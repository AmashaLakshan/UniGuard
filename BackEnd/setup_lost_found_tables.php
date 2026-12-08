<?php
/**
 * UniGuard - Setup Lost & Found Database Tables
 */
require_once __DIR__ . '/config/database.php';

$database = new Database();
$db = $database->connect();

if (!$db) {
    die("Database connection failed.\n");
}

echo "Creating Lost & Found tables...\n";

// 1. Table: lost_found_items
$sqlItems = "
CREATE TABLE IF NOT EXISTS `lost_found_items` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `item_code` VARCHAR(50) NOT NULL UNIQUE,
    `item_name` VARCHAR(255) NOT NULL,
    `category` VARCHAR(100) NOT NULL,
    `type` ENUM('Lost', 'Found') NOT NULL,
    `status` ENUM('Pending', 'Active', 'Matched', 'Claimed', 'Returned', 'Withdrawn') DEFAULT 'Active',
    `is_public_feed` TINYINT(1) DEFAULT 1,
    `item_date` DATE NOT NULL,
    `location` VARCHAR(255) NOT NULL,
    `description` TEXT NOT NULL,
    `photo` MEDIUMTEXT DEFAULT NULL,
    `reported_by_id` INT DEFAULT NULL,
    `reported_by_role` VARCHAR(50) DEFAULT 'Student',
    `reported_by_name` VARCHAR(150) NOT NULL,
    `reported_by_contact` VARCHAR(100) DEFAULT NULL,
    `jso_message` TEXT DEFAULT NULL,
    `jso_responded_by` VARCHAR(150) DEFAULT NULL,
    `jso_responded_at` TIMESTAMP NULL DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX (`type`),
    INDEX (`status`),
    INDEX (`is_public_feed`),
    INDEX (`reported_by_id`),
    INDEX (`reported_by_contact`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
";
$db->exec($sqlItems);
echo "Table `lost_found_items` created or already exists.\n";

// 2. Table: lost_found_claims
$sqlClaims = "
CREATE TABLE IF NOT EXISTS `lost_found_claims` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `item_id` INT NOT NULL,
    `claimant_id` INT DEFAULT NULL,
    `claimant_role` VARCHAR(50) DEFAULT 'Student',
    `claimant_name` VARCHAR(150) NOT NULL,
    `claimant_identifier` VARCHAR(100) NOT NULL,
    `claimant_phone` VARCHAR(50) DEFAULT NULL,
    `claim_notes` TEXT NOT NULL,
    `status` ENUM('Pending', 'Approved', 'Rejected') DEFAULT 'Pending',
    `reviewed_by_id` INT DEFAULT NULL,
    `reviewed_by_name` VARCHAR(150) DEFAULT NULL,
    `review_remarks` TEXT DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (`item_id`) REFERENCES `lost_found_items`(`id`) ON DELETE CASCADE,
    INDEX (`status`),
    INDEX (`claimant_identifier`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
";
$db->exec($sqlClaims);
echo "Table `lost_found_claims` created or already exists.\n";

// 3. Seed initial data if table is empty
$count = $db->query("SELECT COUNT(*) FROM `lost_found_items`")->fetchColumn();
if ($count == 0) {
    echo "Seeding initial Lost & Found items...\n";
    $seedItems = [
        [
            'code' => 'LF-2026-001',
            'name' => 'Black Umbrella',
            'category' => 'Other',
            'type' => 'Found',
            'status' => 'Active',
            'is_feed' => 1,
            'date' => '2026-11-29',
            'location' => 'Main Library Entrance',
            'description' => 'Large black umbrella with curved wooden handle. Found near the turnstiles.',
            'photo' => 'https://images.unsplash.com/photo-1556905055-8f358a7a47b2?w=600&auto=format&fit=crop&q=80',
            'by_name' => 'JSO K.L. Perera',
            'by_role' => 'JSO',
            'by_contact' => 'Gate 01 Checkpoint'
        ],
        [
            'code' => 'LF-2026-002',
            'name' => 'Student ID Card - W.W.',
            'category' => 'Documents / ID Cards',
            'type' => 'Found',
            'status' => 'Active',
            'is_feed' => 1,
            'date' => '2026-11-29',
            'location' => 'Cafeteria',
            'description' => 'Faculty of Science undergraduate ID card. Initials W.W. on the front.',
            'photo' => 'https://images.unsplash.com/photo-1589829545856-d10d557cf95f?w=600&auto=format&fit=crop&q=80',
            'by_name' => 'JSO K.L. Perera',
            'by_role' => 'JSO',
            'by_contact' => 'Main Gate Security Office'
        ],
        [
            'code' => 'LF-2026-003',
            'name' => 'Grey Laptop Bag',
            'category' => 'Bags & Wallets',
            'type' => 'Lost',
            'status' => 'Active',
            'is_feed' => 1,
            'date' => '2026-11-28',
            'location' => 'Lecture Hall B',
            'description' => 'HP branded padded shoulder bag with a notebook and scientific calculator inside.',
            'photo' => 'https://images.unsplash.com/photo-1553062407-98eeb64c6a62?w=600&auto=format&fit=crop&q=80',
            'by_name' => 'Dr. Anura Gunawardena',
            'by_role' => 'Staff',
            'by_contact' => 'anura.g@sci.cmb.ac.lk'
        ],
        [
            'code' => 'LF-2026-004',
            'name' => 'Silver Wristwatch',
            'category' => 'Other',
            'type' => 'Found',
            'status' => 'Active',
            'is_feed' => 1,
            'date' => '2026-11-27',
            'location' => 'Sports Complex',
            'description' => 'Metallic analog wristwatch with leather strap, found on the spectator bench.',
            'photo' => 'https://images.unsplash.com/photo-1524805444758-089113d48a6d?w=600&auto=format&fit=crop&q=80',
            'by_name' => 'JSO K.L. Perera',
            'by_role' => 'JSO',
            'by_contact' => 'Sports Gate Office'
        ],
        [
            'code' => 'LF-2026-005',
            'name' => 'Stainless Steel Water Bottle',
            'category' => 'Other',
            'type' => 'Found',
            'status' => 'Active',
            'is_feed' => 1,
            'date' => '2026-11-26',
            'location' => 'Science Lecture Theatre',
            'description' => 'Silver insulated 750ml flask with stickers on the side.',
            'photo' => 'https://images.unsplash.com/photo-1602143407151-7111542de6e8?w=600&auto=format&fit=crop&q=80',
            'by_name' => 'JSO K.L. Perera',
            'by_role' => 'JSO',
            'by_contact' => 'Faculty of Science Security Post'
        ],
        [
            'code' => 'LF-2026-006',
            'name' => 'Black Leather Wallet',
            'category' => 'Bags & Wallets',
            'type' => 'Lost',
            'status' => 'Pending',
            'is_feed' => 1,
            'date' => '2026-11-28',
            'location' => 'Faculty of Science Canteen',
            'description' => 'Contains student ID card, some cash, and library access pass.',
            'photo' => 'https://images.unsplash.com/photo-1627123424574-724758594e93?auto=format&fit=crop&w=500&q=80',
            'by_name' => 'Kavindu Malshan',
            'by_role' => 'Student',
            'by_contact' => '2022/CS/099'
        ]
    ];

    $insertItemStmt = $db->prepare("
        INSERT INTO `lost_found_items` 
        (`item_code`, `item_name`, `category`, `type`, `status`, `is_public_feed`, `item_date`, `location`, `description`, `photo`, `reported_by_name`, `reported_by_role`, `reported_by_contact`)
        VALUES (:code, :name, :cat, :type, :status, :feed, :date, :loc, :desc, :photo, :by_name, :by_role, :by_contact)
    ");

    foreach ($seedItems as $item) {
        $insertItemStmt->execute([
            ':code' => $item['code'],
            ':name' => $item['name'],
            ':cat' => $item['category'],
            ':type' => $item['type'],
            ':status' => $item['status'],
            ':feed' => $item['is_feed'],
            ':date' => $item['date'],
            ':loc' => $item['location'],
            ':desc' => $item['description'],
            ':photo' => $item['photo'],
            ':by_name' => $item['by_name'],
            ':by_role' => $item['by_role'],
            ':by_contact' => $item['by_contact']
        ]);
    }
    echo "Seeded " . count($seedItems) . " initial items.\n";

    // Seed initial claims
    $umbrellaId = $db->query("SELECT id FROM `lost_found_items` WHERE item_code = 'LF-2026-001'")->fetchColumn();
    $watchId = $db->query("SELECT id FROM `lost_found_items` WHERE item_code = 'LF-2026-004'")->fetchColumn();

    $insertClaimStmt = $db->prepare("
        INSERT INTO `lost_found_claims`
        (`item_id`, `claimant_name`, `claimant_identifier`, `claim_notes`, `status`, `claimant_role`)
        VALUES (:item_id, :c_name, :c_id, :notes, :status, :role)
    ");

    if ($umbrellaId) {
        $insertClaimStmt->execute([
            ':item_id' => $umbrellaId,
            ':c_name' => 'R. Silva',
            ':c_id' => 'STU-24019820',
            ':notes' => 'Description matches: black fabric with distinctive wooden curved handle.',
            ':status' => 'Pending',
            ':role' => 'Student'
        ]);
    }

    if ($watchId) {
        $insertClaimStmt->execute([
            ':item_id' => $watchId,
            ':c_name' => 'M. Fernando',
            ':c_id' => 'STU-24020411',
            ':notes' => 'Claims engraved initials M.F. on back case with minor scratch on 3 o clock mark.',
            ':status' => 'Pending',
            ':role' => 'Student'
        ]);
    }
    echo "Seeded initial claims.\n";
}

echo "Setup completed successfully.\n";
