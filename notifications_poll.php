<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/lib/notifications_lib.php';
require_login();
header('Content-Type: application/json');
$user = current_user(true);
$userId = (int)$user['id'];
ensure_version_notifications($pdo);
$expenseItems = unseen_expense_notifications($pdo, $userId, 8);
$versionItems = unseen_version_notifications($pdo, $userId, 3);
$notifications = [];
foreach ($expenseItems as $item) {
  $notifications[] = [
    'id' => 'expense-' . (int)$item['id'],
    'native_id' => 93000 + ((int)$item['id'] % 10000),
    'type' => 'expense',
    'expense_id' => (int)$item['expense_id'],
    'title' => $item['title'],
    'body' => $item['body'],
    'created_at' => $item['created_at'],
    'url' => 'expenses.php?period_id=' . (int)$item['period_id']
  ];
}
foreach ($versionItems as $item) {
  $notifications[] = [
    'id' => 'version-' . (int)$item['id'],
    'native_id' => 98000 + ((int)$item['id'] % 10000),
    'type' => 'version',
    'version' => $item['version'],
    'title' => $item['title'],
    'body' => $item['body'],
    'created_at' => $item['created_at'],
    'url' => 'https://appstore.quantumnet.space/'
  ];
}
echo json_encode([
  'ok' => true,
  'notify_app' => !empty($user['notify_app']),
  'notifications' => $notifications
]);
?>
