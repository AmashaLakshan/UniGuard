<?php
/**
 * Database Migration: Setup / Upgrade `reports` Table for Reports Module
 */
require_once __DIR__ . '/config/Database.php';

try {
    $db = (new Database())->connect();

    // 1. Create table if it doesn't exist
    $createTableSql = "CREATE TABLE IF NOT EXISTS `reports` (
        `id` INT AUTO_INCREMENT PRIMARY KEY,
        `code` VARCHAR(50) NOT NULL UNIQUE,
        `title` VARCHAR(255) NOT NULL,
        `report_scope` VARCHAR(50) DEFAULT 'department',
        `frequency` VARCHAR(30) DEFAULT 'Monthly',
        `period` VARCHAR(100) DEFAULT NULL,
        `dept` VARCHAR(150) DEFAULT NULL,
        `oic_name` VARCHAR(150) DEFAULT NULL,
        `submitted_by_role` VARCHAR(50) DEFAULT 'oic',
        `submitted_by_name` VARCHAR(150) DEFAULT NULL,
        `recipient` VARCHAR(150) DEFAULT 'Chief Security Officer',
        `report_date` DATE DEFAULT NULL,
        `status` VARCHAR(50) DEFAULT 'Submitted to CSO',
        `summary` TEXT DEFAULT NULL,
        `generated_type` VARCHAR(50) DEFAULT 'uploaded_pdf',
        `file_name` VARCHAR(255) DEFAULT NULL,
        `file_url` VARCHAR(255) DEFAULT NULL,
        `stats_data` LONGTEXT DEFAULT NULL,
        `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;";
    $db->exec($createTableSql);

    // 2. Add missing columns safely if table already existed
    $columnsToAdd = [
        'report_scope' => "VARCHAR(50) DEFAULT 'department' AFTER `title`",
        'frequency' => "VARCHAR(30) DEFAULT 'Monthly' AFTER `report_scope`",
        'period' => "VARCHAR(100) DEFAULT NULL AFTER `frequency`",
        'submitted_by_role' => "VARCHAR(50) DEFAULT 'oic' AFTER `oic_name`",
        'submitted_by_name' => "VARCHAR(150) DEFAULT NULL AFTER `submitted_by_role`",
        'recipient' => "VARCHAR(150) DEFAULT 'Chief Security Officer' AFTER `submitted_by_name`",
        'generated_type' => "VARCHAR(50) DEFAULT 'uploaded_pdf' AFTER `summary`",
        'file_url' => "VARCHAR(255) DEFAULT NULL AFTER `file_name`",
        'stats_data' => "LONGTEXT DEFAULT NULL AFTER `file_url`"
    ];

    $existingColsStmt = $db->query("SHOW COLUMNS FROM `reports`");
    $existingCols = $existingColsStmt->fetchAll(PDO::FETCH_COLUMN);

    foreach ($columnsToAdd as $col => $definition) {
        if (!in_array($col, $existingCols)) {
            $db->exec("ALTER TABLE `reports` ADD COLUMN `{$col}` {$definition}");
            echo "Added column '{$col}' to reports table.\n";
        }
    }

    // Ensure uploads/reports folder exists
    $uploadDir = __DIR__ . '/../uploads/reports';
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0777, true);
    }

    echo "Reports table and upload directory successfully configured.\n";

} catch (Exception $e) {
    echo "Migration Error: " . $e->getMessage() . "\n";
    exit(1);
}
