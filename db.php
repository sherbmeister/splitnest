<?php
require_once __DIR__ . '/config.php';
try {
  $pdo = new PDO('mysql:host='.DB_HOST.';dbname='.DB_NAME.';charset=utf8mb4', DB_USER, DB_PASS, [
      PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
      PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
  ]);
  function ensure_column($pdo, $table, $column, $definition) {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?");
    $stmt->execute([$table, $column]);
    if (!$stmt->fetchColumn()) $pdo->exec("ALTER TABLE `$table` ADD COLUMN $definition");
  }
  ensure_column($pdo, 'users', 'notify_app', "`notify_app` TINYINT(1) NOT NULL DEFAULT 1");
  ensure_column($pdo, 'users', 'notify_email', "`notify_email` TINYINT(1) NOT NULL DEFAULT 0");
  ensure_column($pdo, 'users', 'two_factor_secret', "`two_factor_secret` VARCHAR(64) NULL");
  ensure_column($pdo, 'users', 'two_factor_enabled_at', "`two_factor_enabled_at` DATETIME NULL");
  ensure_column($pdo, 'users', 'email_verified_at', "`email_verified_at` DATETIME NULL");
  ensure_column($pdo, 'users', 'email_verify_token_hash', "`email_verify_token_hash` CHAR(64) NULL");
  ensure_column($pdo, 'users', 'email_verify_expires_at', "`email_verify_expires_at` DATETIME NULL");
  ensure_column($pdo, 'users', 'failed_login_count', "`failed_login_count` INT NOT NULL DEFAULT 0");
  ensure_column($pdo, 'users', 'last_login_at', "`last_login_at` DATETIME NULL");
  ensure_column($pdo, 'users', 'updated_at', "`updated_at` TIMESTAMP NULL DEFAULT NULL");
  ensure_column($pdo, 'households', 'created_by_user_id', "`created_by_user_id` INT NULL");
  ensure_column($pdo, 'households', 'updated_at', "`updated_at` TIMESTAMP NULL DEFAULT NULL");
  ensure_column($pdo, 'household_members', 'joined_at', "`joined_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP");
  ensure_column($pdo, 'household_members', 'member_role', "`member_role` ENUM('member','owner') NOT NULL DEFAULT 'member'");
  try { $pdo->exec("CREATE INDEX idx_users_email_token ON users(email_verify_token_hash)"); } catch (Exception $e) {}
  try { $pdo->exec("CREATE INDEX idx_household_members_user_active ON household_members(user_id, is_active)"); } catch (Exception $e) {}
  $pdo->exec("UPDATE users SET email_verified_at=COALESCE(email_verified_at, created_at, NOW()) WHERE email_verified_at IS NULL AND email_verify_token_hash IS NULL AND created_at < '2026-08-09 14:15:00'");
  $pdo->exec("UPDATE household_members hm JOIN households h ON h.id=hm.household_id SET hm.member_role='owner' WHERE h.created_by_user_id IS NOT NULL AND h.created_by_user_id=hm.user_id");
  $pdo->exec("UPDATE households h SET created_by_user_id=(SELECT hm.user_id FROM household_members hm JOIN users u ON u.id=hm.user_id WHERE hm.household_id=h.id AND u.role='admin' ORDER BY hm.user_id LIMIT 1) WHERE h.created_by_user_id IS NULL");
  $pdo->exec("CREATE TABLE IF NOT EXISTS expense_notifications (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    expense_id INT NOT NULL,
    title VARCHAR(160) NOT NULL,
    body VARCHAR(255) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    seen_at TIMESTAMP NULL DEFAULT NULL,
    INDEX idx_expense_notifications_user_seen (user_id, seen_at, id),
    UNIQUE KEY uniq_expense_user (expense_id, user_id),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (expense_id) REFERENCES expenses(id) ON DELETE CASCADE
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
  $pdo->exec("CREATE TABLE IF NOT EXISTS version_notifications (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    version VARCHAR(32) NOT NULL,
    title VARCHAR(160) NOT NULL,
    body VARCHAR(255) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    seen_at TIMESTAMP NULL DEFAULT NULL,
    INDEX idx_version_notifications_user_seen (user_id, seen_at, id),
    UNIQUE KEY uniq_version_user (version, user_id),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
} catch (Exception $e) {
  die('DB connection failed: ' . htmlspecialchars($e->getMessage()));
}
?>
