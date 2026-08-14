<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_login();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); exit; }
check_csrf();
$user = current_user(true);
$pdo->prepare('UPDATE expense_notifications SET seen_at=NOW() WHERE user_id=? AND seen_at IS NULL')->execute([(int)$user['id']]);
$pdo->prepare('UPDATE version_notifications SET seen_at=NOW() WHERE user_id=? AND seen_at IS NULL')->execute([(int)$user['id']]);
if (strpos($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json') !== false) {
  header('Content-Type: application/json');
  echo json_encode(['ok'=>true]);
  exit;
}
header('Location: index.php');
?>
