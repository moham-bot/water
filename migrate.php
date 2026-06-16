<?php
require_once 'config.php';

try {
    echo "Starting database migration...\n";

    // 1. Alter subscribers table
    $subscribers_cols = [
        'region' => "ALTER TABLE `subscribers` ADD COLUMN `region` VARCHAR(100) NOT NULL DEFAULT '' AFTER `address`",
        'meter_number' => "ALTER TABLE `subscribers` ADD COLUMN `meter_number` VARCHAR(50) NOT NULL DEFAULT '' AFTER `tariff_id`",
        'meter_status' => "ALTER TABLE `subscribers` ADD COLUMN `meter_status` VARCHAR(50) NOT NULL DEFAULT 'ممتاز' AFTER `status`"
    ];

    foreach ($subscribers_cols as $col => $sql) {
        $check = $pdo->query("SHOW COLUMNS FROM `subscribers` LIKE '$col'")->fetch();
        if (!$check) {
            $pdo->exec($sql);
            echo "Added column '$col' to 'subscribers' table.\n";
        } else {
            echo "Column '$col' already exists in 'subscribers' table.\n";
        }
    }

    // 2. Alter invoices table
    $invoices_cols = [
        'meter_number' => "ALTER TABLE `invoices` ADD COLUMN `meter_number` VARCHAR(50) NOT NULL DEFAULT '' AFTER `fixed_fee`",
        'region' => "ALTER TABLE `invoices` ADD COLUMN `region` VARCHAR(100) NOT NULL DEFAULT '' AFTER `meter_number`",
        'meter_status' => "ALTER TABLE `invoices` ADD COLUMN `meter_status` VARCHAR(50) NOT NULL DEFAULT 'ممتاز' AFTER `region`",
        'billing_month' => "ALTER TABLE `invoices` ADD COLUMN `billing_month` VARCHAR(50) NOT NULL DEFAULT '' AFTER `meter_status`",
        'estimated_units' => "ALTER TABLE `invoices` ADD COLUMN `estimated_units` DECIMAL(10, 2) NOT NULL DEFAULT 0.00 AFTER `billing_month`",
        'work_units' => "ALTER TABLE `invoices` ADD COLUMN `work_units` DECIMAL(10, 2) NOT NULL DEFAULT 0.00 AFTER `estimated_units`",
        'work_units_cost' => "ALTER TABLE `invoices` ADD COLUMN `work_units_cost` DECIMAL(10, 2) NOT NULL DEFAULT 0.00 AFTER `work_units`",
        'service_fees' => "ALTER TABLE `invoices` ADD COLUMN `service_fees` DECIMAL(10, 2) NOT NULL DEFAULT 0.00 AFTER `work_units_cost`",
        'fines' => "ALTER TABLE `invoices` ADD COLUMN `fines` DECIMAL(10, 2) NOT NULL DEFAULT 0.00 AFTER `service_fees`",
        'exemptions' => "ALTER TABLE `invoices` ADD COLUMN `exemptions` DECIMAL(10, 2) NOT NULL DEFAULT 0.00 AFTER `fines`",
        'month_total' => "ALTER TABLE `invoices` ADD COLUMN `month_total` DECIMAL(10, 2) NOT NULL DEFAULT 0.00 AFTER `exemptions`"
    ];

    foreach ($invoices_cols as $col => $sql) {
        $check = $pdo->query("SHOW COLUMNS FROM `invoices` LIKE '$col'")->fetch();
        if (!$check) {
            $pdo->exec($sql);
            echo "Added column '$col' to 'invoices' table.\n";
        } else {
            echo "Column '$col' already exists in 'invoices' table.\n";
        }
    }

    echo "Migration completed successfully!\n";
} catch (Exception $e) {
    die("Migration failed: " . $e->getMessage() . "\n");
}
?>
