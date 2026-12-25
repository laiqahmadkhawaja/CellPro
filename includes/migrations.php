<?php
// includes/migrations.php
// Automatic, idempotent database migration runner.
// Runs pending migrations automatically on first request after new files are deployed.

define('CELLPRO_DB_VERSION', '2026_12_25_002');

function runAutoMigrations(PDO $pdo) {
    // Fast-path: already verified for this version in current session
    if (isset($_SESSION['db_migrated_ver']) && $_SESSION['db_migrated_ver'] === CELLPRO_DB_VERSION) {
        return;
    }

    try {
        // Ensure migrations tracking table exists
        $pdo->exec("CREATE TABLE IF NOT EXISTS `schema_migrations` (
            `version` VARCHAR(64) NOT NULL PRIMARY KEY,
            `description` VARCHAR(255) DEFAULT NULL,
            `applied_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        // Fetch already-applied versions
        $applied = $pdo->query("SELECT version FROM schema_migrations")->fetchAll(PDO::FETCH_COLUMN);
        $appliedMap = array_flip($applied);

        // Ordered list of migrations (idempotent)
        $migrations = [
            '2026_11_02_001' => [
                'description' => 'Create repair_payments table for partial/remaining repair balance tracking',
                'up' => function (PDO $pdo) {
                    $pdo->exec("CREATE TABLE IF NOT EXISTS `repair_payments` (
                        `id` int(11) NOT NULL AUTO_INCREMENT,
                        `bill_id` int(11) NOT NULL,
                        `branch_id` int(11) NOT NULL,
                        `payment_date` date NOT NULL,
                        `account_id` int(11) NOT NULL,
                        `amount` decimal(12,2) NOT NULL,
                        `payment_method` varchar(50) DEFAULT 'Cash',
                        `notes` text DEFAULT NULL,
                        `created_by` int(11) DEFAULT NULL,
                        `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
                        PRIMARY KEY (`id`),
                        KEY `bill_id` (`bill_id`),
                        KEY `branch_id` (`branch_id`)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
                }
            ],
            '2026_12_25_002' => [
                'description' => 'Add Stylo/J. style CRM columns to customers table',
                'up' => function (PDO $pdo) {
                    $existingCols = [];
                    foreach ($pdo->query("SHOW COLUMNS FROM `customers`") as $row) {
                        $existingCols[$row['Field']] = true;
                    }

                    $columns = [
                        'city'            => "ALTER TABLE `customers` ADD COLUMN `city` VARCHAR(80) DEFAULT NULL AFTER `address`",
                        'area'            => "ALTER TABLE `customers` ADD COLUMN `area` VARCHAR(100) DEFAULT NULL AFTER `city`",
                        'gender'          => "ALTER TABLE `customers` ADD COLUMN `gender` ENUM('male','female','other','unspecified') DEFAULT 'unspecified' AFTER `area`",
                        'date_of_birth'   => "ALTER TABLE `customers` ADD COLUMN `date_of_birth` DATE DEFAULT NULL AFTER `gender`",
                        'customer_type'   => "ALTER TABLE `customers` ADD COLUMN `customer_type` ENUM('retail','vip','wholesale','corporate') DEFAULT 'retail' AFTER `date_of_birth`",
                        'preferred_brand' => "ALTER TABLE `customers` ADD COLUMN `preferred_brand` VARCHAR(80) DEFAULT NULL AFTER `customer_type`",
                        'whatsapp_opt_in' => "ALTER TABLE `customers` ADD COLUMN `whatsapp_opt_in` TINYINT(1) NOT NULL DEFAULT 1 AFTER `preferred_brand`",
                        'loyalty_points'  => "ALTER TABLE `customers` ADD COLUMN `loyalty_points` INT NOT NULL DEFAULT 0 AFTER `whatsapp_opt_in`",
                        'last_visit_date' => "ALTER TABLE `customers` ADD COLUMN `last_visit_date` DATE DEFAULT NULL AFTER `loyalty_points`"
                    ];

                    foreach ($columns as $col => $sql) {
                        if (!isset($existingCols[$col])) {
                            $pdo->exec($sql);
                        }
                    }
                }
            ]
        ];

        $insertStmt = $pdo->prepare("INSERT IGNORE INTO schema_migrations (version, description) VALUES (?, ?)");

        foreach ($migrations as $version => $migration) {
            if (!isset($appliedMap[$version])) {
                $migration['up']($pdo);
                $insertStmt->execute([$version, $migration['description']]);
            }
        }

        $_SESSION['db_migrated_ver'] = CELLPRO_DB_VERSION;
    } catch (Exception $e) {
        error_log("Auto-migration failed: " . $e->getMessage());
    }
}
