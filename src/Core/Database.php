<?php

namespace App\Core;

use PDO;
use PDOException;

/**
 * This is where all database interactions are handled. It provides a single point of connection to 
 * the database and can be extended to include common database operations if needed.
 */

class Database {
    private static ?PDO $connection = null;

    public static function connect(): PDO {
        if (self::$connection === null) {

            $config = require __DIR__ . '/../../config/database.php';

            $port = !empty($config['port']) ? ";port={$config['port']}" : '';
            $dsn = "mysql:host={$config['host']}{$port};dbname={$config['dbname']};charset={$config['charset']}";

            try {
                self::$connection = new PDO(
                    $dsn,
                    $config['username'],
                    $config['password'],
                    [
                        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                        PDO::ATTR_EMULATE_PREPARES => false,
                    ]
                );
                self::ensureMigrations(self::$connection);
            } catch (PDOException $e) {
                die('Database connection failed: ' . $e->getMessage());
            }
        }

        return self::$connection;
    }

    /**
     * Automatically ensure non-breaking schema additions exist on live databases.
     */
    private static function ensureMigrations(PDO $pdo): void {
        try {
            $stmt = $pdo->query("SHOW COLUMNS FROM vehicles LIKE 'image_url'");
            if ($stmt && !$stmt->fetch()) {
                $pdo->exec("ALTER TABLE vehicles ADD COLUMN image_url VARCHAR(255) DEFAULT NULL AFTER status");
            }

            $stmtRate = $pdo->query("SHOW COLUMNS FROM vehicles LIKE 'suggested_rate_note'");
            if ($stmtRate && !$stmtRate->fetch()) {
                $pdo->exec("ALTER TABLE vehicles ADD COLUMN suggested_rate_note TEXT DEFAULT NULL AFTER image_url");
                $pdo->exec("
                    UPDATE vehicles
                    SET suggested_rate_note = CASE
                        WHEN model LIKE '%Fortuner%' THEN '₱3,800/day self-drive • ₱4,500/day with driver'
                        WHEN model LIKE '%HiAce%' OR model LIKE '%Grandia%' THEN '₱4,500/day city • ₱5,500/day provincial tour'
                        WHEN model LIKE '%Innova%' THEN '₱2,800/day self-drive • ₱3,500/day with driver'
                        WHEN model LIKE '%Vios%' THEN '₱1,800/day self-drive • ₱2,300/day out-of-town'
                        WHEN model LIKE '%Everest%' THEN '₱4,000/day self-drive • ₱4,800/day 4x4 provincial'
                        WHEN model LIKE '%Urvan%' THEN '₱4,000/day charter • ₱5,000/day provincial'
                        WHEN model LIKE '%Montero%' THEN '₱3,500/day self-drive • ₱4,200/day with driver'
                        WHEN type = 'Van' THEN '₱4,200/day city • ₱5,200/day out-of-town'
                        WHEN type = 'SUV' THEN '₱3,500/day self-drive • ₱4,300/day with driver'
                        WHEN type = 'MPV' THEN '₱2,700/day self-drive • ₱3,400/day with driver'
                        WHEN type = 'Pickup' THEN '₱3,500/day self-drive • ₱4,200/day heavy-duty'
                        ELSE '₱1,800/day self-drive • ₱2,400/day with driver'
                    END
                    WHERE suggested_rate_note IS NULL
                ");
            }

            $stmtMaintEnd = $pdo->query("SHOW COLUMNS FROM maintenance LIKE 'service_end_date'");
            if ($stmtMaintEnd && !$stmtMaintEnd->fetch()) {
                $pdo->exec("ALTER TABLE maintenance ADD COLUMN service_end_date DATE DEFAULT NULL AFTER service_date");
            }

            // Ensure suggested_rate_note supports utf8mb4 (₱ and •) and repair any previously corrupted rows
            $colInfo = $pdo->query("SHOW FULL COLUMNS FROM vehicles LIKE 'suggested_rate_note'")->fetch();
            if ($colInfo && stripos((string)($colInfo['Collation'] ?? ''), 'utf8mb4') !== 0) {
                $pdo->exec("ALTER TABLE vehicles MODIFY COLUMN suggested_rate_note TEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL");
            }

            $rows = $pdo->query("SELECT vehicle_id, suggested_rate_note FROM vehicles WHERE suggested_rate_note IS NOT NULL")->fetchAll();
            if ($rows) {
                $upd = $pdo->prepare("UPDATE vehicles SET suggested_rate_note = :note WHERE vehicle_id = :id");
                foreach ($rows as $r) {
                    $orig  = (string)$r['suggested_rate_note'];
                    $clean = self::sanitizeRateNote($orig);
                    if ($clean !== $orig) {
                        $upd->execute(['note' => $clean, 'id' => $r['vehicle_id']]);
                    }
                }
            }
        } catch (\Throwable $e) {
            // Ignore if tables have not been initialized yet
        }
    }

    /**
     * Normalize corrupted currency (₱) or bullet (•) characters in rate notes.
     */
    public static function sanitizeRateNote(string $note): string {
        $clean = @iconv('UTF-8', 'UTF-8//IGNORE', $note);
        if ($clean === false) {
            $clean = $note;
        }
        $clean = str_replace(['â‚±', 'â€¢'], ['₱', '•'], $clean);
        $clean = preg_replace('/\s*[\x{FFFD}\x00-\x1F\x7F]+\s*/u', ' • ', $clean) ?? $clean;
        $clean = preg_replace('/(?<!\w)\?(?=\d)/u', '₱', $clean) ?? $clean;
        $clean = preg_replace('/\s+\?\s+(?=₱)/u', ' • ', $clean) ?? $clean;
        $clean = preg_replace('/\s{2,}(?=₱)/u', ' • ', $clean) ?? $clean;
        $clean = preg_replace('/ {2,}/', ' ', $clean) ?? $clean;
        return trim($clean);
    }
}