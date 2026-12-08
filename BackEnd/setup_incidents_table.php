<?php
require_once __DIR__ . '/config/Database.php';

$database = new Database();
$db = $database->connect();

if (!$db) {
    die("Database connection failed.\n");
}

echo "Configuring `incidents` table for OIC Critical Incidents workflow...\n";

// 1. Create table if it doesn't exist
$sqlCreate = "CREATE TABLE IF NOT EXISTS `incidents` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(50) NOT NULL UNIQUE,
  `type` VARCHAR(150) NOT NULL,
  `sector` VARCHAR(100) NULL,
  `location` VARCHAR(150) NULL,
  `severity` VARCHAR(50) DEFAULT 'Normal',
  `status` VARCHAR(50) DEFAULT 'Pending Action',
  `review_status` VARCHAR(50) DEFAULT 'Pending Review',
  `escalated_to_cso` TINYINT(1) DEFAULT 0,
  `reporting_jso` VARCHAR(100) NULL,
  `assigned_oic` VARCHAR(100) NULL,
  `description` TEXT NULL,
  `evidence` TEXT NULL,
  `directives` TEXT NULL,
  `oic_remarks` TEXT NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;";

$db->exec($sqlCreate);

// 2. Add columns if missing
$existingCols = [];
$res = $db->query("SHOW COLUMNS FROM `incidents`");
while ($row = $res->fetch(PDO::FETCH_ASSOC)) {
    $existingCols[] = $row['Field'];
}

$columnsToAdd = [
    'reporting_jso' => "ALTER TABLE `incidents` ADD COLUMN `reporting_jso` VARCHAR(100) NULL AFTER `assigned_oic`",
    'review_status' => "ALTER TABLE `incidents` ADD COLUMN `review_status` VARCHAR(50) DEFAULT 'Pending Review' AFTER `status`",
    'escalated_to_cso' => "ALTER TABLE `incidents` ADD COLUMN `escalated_to_cso` TINYINT(1) DEFAULT 0 AFTER `review_status`",
    'oic_remarks' => "ALTER TABLE `incidents` ADD COLUMN `oic_remarks` TEXT NULL AFTER `directives`",
    'updated_at' => "ALTER TABLE `incidents` ADD COLUMN `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP"
];

foreach ($columnsToAdd as $col => $sql) {
    if (!in_array($col, $existingCols)) {
        $db->exec($sql);
        echo "Added column `$col` to `incidents`.\n";
    }
}

// 3. Update existing rows with realistic initial values
$db->exec("UPDATE `incidents` SET `reporting_jso` = 'A.B. Perera', `assigned_oic` = 'A.B. Perera', `review_status` = 'Reviewed', `escalated_to_cso` = 1, `severity` = 'Critical' WHERE `code` = 'INC-2026-089'");
$db->exec("UPDATE `incidents` SET `reporting_jso` = 'K.L. Ratnayake', `assigned_oic` = 'K.L. Ratnayake', `review_status` = 'Pending Review', `escalated_to_cso` = 0, `severity` = 'Critical' WHERE `code` = 'INC-2026-092'");
$db->exec("UPDATE `incidents` SET `reporting_jso` = 'M.S. Jayasinghe', `assigned_oic` = 'M.S. Jayasinghe', `review_status` = 'Reviewed', `escalated_to_cso` = 0, `severity` = 'Low', `status` = 'Resolved' WHERE `code` = 'INC-2026-095'");
$db->exec("UPDATE `incidents` SET `reporting_jso` = 'JSO Nimal Silva', `assigned_oic` = 'K.L. Ratnayake', `review_status` = 'Pending Review', `escalated_to_cso` = 0, `severity` = 'Normal' WHERE `code` = 'INC-2026-404'");

// Also ensure evidence images are populated for testing
$db->exec("UPDATE `incidents` SET `evidence` = 'https://images.unsplash.com/photo-1558494949-ef010cbdcc31?q=80&w=400&auto=format&fit=crop' WHERE `code` = 'INC-2026-089' AND (`evidence` IS NULL OR `evidence` = '')");
$db->exec("UPDATE `incidents` SET `evidence` = 'https://images.unsplash.com/photo-1581092160607-ee22621dd758?q=80&w=400&auto=format&fit=crop' WHERE `code` = 'INC-2026-092' AND (`evidence` IS NULL OR `evidence` = '')");
$db->exec("UPDATE `incidents` SET `evidence` = 'https://images.unsplash.com/photo-1523240795612-9a054b0db644?q=80&w=400&auto=format&fit=crop' WHERE `code` = 'INC-2026-095' AND (`evidence` IS NULL OR `evidence` = '')");

echo "`incidents` table setup complete.\n";
