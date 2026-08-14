<?php
function splitnest_money($amount): string {
  return '£' . number_format((float)$amount, 2);
}

function splitnest_send_mail(string $to, string $subject, string $body): bool {
  $from = defined('MAIL_FROM') ? MAIL_FROM : 'bills@quantumnet.space';
  $headers = [
    'From: SplitNest <' . $from . '>',
    'Reply-To: mariuserbanica@proton.me',
    'Content-Type: text/plain; charset=UTF-8',
    'X-Mailer: SplitNest'
  ];
  return @mail($to, $subject, $body, implode("\r\n", $headers), '-f' . $from);
}

function send_splitnest_verification_email(PDO $pdo, array $user, string $token): bool {
  $host = $_SERVER['HTTP_HOST'] ?? 'splitnest.quantumnet.space';
  $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'https';
  $link = $scheme . '://' . $host . BASE_URL . '/verify_email.php?token=' . rawurlencode($token);
  $body = "Hello {$user['name']},\n\nWelcome to SplitNest. Confirm your email address to activate your account:\n{$link}\n\nIf you did not create this account, you can ignore this email.\n\nMake sure to check your spam folder for emails from SplitNest.";
  return splitnest_send_mail($user['email'], 'Confirm your SplitNest email', $body);
}

function notify_expense_created(PDO $pdo, int $expenseId, array $actor): void {
  $stmt = $pdo->prepare("SELECT e.*, u.name payer FROM expenses e LEFT JOIN users u ON u.id=e.payer_user_id WHERE e.id=?");
  $stmt->execute([$expenseId]);
  $expense = $stmt->fetch();
  if (!$expense) return;
  $title = 'New house expense';
  $who = $actor['name'] ?? ($expense['payer'] ?? 'Someone');
  $category = trim((string)($expense['category'] ?? ''));
  $label = $category !== '' ? $category : 'House expense';
  $body = $who . ' added ' . splitnest_money($expense['amount']) . ' for ' . $label . '.';
  $link = 'https://splitnest.quantumnet.space/expenses.php?period_id=' . (int)$expense['period_id'];
  $usersStmt = $pdo->prepare("SELECT u.* FROM household_members hm JOIN users u ON u.id=hm.user_id WHERE hm.household_id=? AND hm.is_active=1");
  $usersStmt->execute([(int)$expense['household_id']]);
  $users = $usersStmt->fetchAll();
  $ins = $pdo->prepare("INSERT IGNORE INTO expense_notifications (user_id, expense_id, title, body) VALUES (?,?,?,?)");
  foreach ($users as $user) {
    $ins->execute([(int)$user['id'], $expenseId, $title, $body]);
    if (!empty($user['notify_email'])) {
      $message = "Hello {$user['name']},\n\n{$body}\n\nOpen SplitNest:\n{$link}\n\nYou can change notification preferences in your SplitNest account settings.";
      splitnest_send_mail($user['email'], 'SplitNest: new house expense', $message);
    }
  }
}

function unseen_expense_notifications(PDO $pdo, int $userId, int $limit = 10): array {
  $stmt = $pdo->prepare("SELECT n.*, e.amount, e.category, e.description, e.expense_date, e.period_id FROM expense_notifications n JOIN expenses e ON e.id=n.expense_id WHERE n.user_id=? AND n.seen_at IS NULL ORDER BY n.id DESC LIMIT " . (int)$limit);
  $stmt->execute([$userId]);
  return $stmt->fetchAll();
}

function ensure_version_notifications(PDO $pdo): void {
  $version = defined('APP_VERSION') ? APP_VERSION : '';
  if ($version === '') return;
  $title = 'SplitNest update available';
  $body = 'SplitNest v' . $version . ' is now available.';
  $link = 'https://appstore.quantumnet.space/';
  $users = $pdo->query("SELECT * FROM users")->fetchAll();
  $ins = $pdo->prepare("INSERT IGNORE INTO version_notifications (user_id, version, title, body) VALUES (?,?,?,?)");
  foreach ($users as $user) {
    $ins->execute([(int)$user['id'], $version, $title, $body]);
    if ($ins->rowCount() > 0 && !empty($user['notify_email'])) {
      $message = "Hello {$user['name']},\n\n{$body}\n\nOpen Quantum Appstore to update SplitNest:\n{$link}\n\nYou can change notification preferences in your SplitNest account settings.";
      splitnest_send_mail($user['email'], 'SplitNest v' . $version . ' is available', $message);
    }
  }
}

function unseen_version_notifications(PDO $pdo, int $userId, int $limit = 5): array {
  $stmt = $pdo->prepare("SELECT * FROM version_notifications WHERE user_id=? AND seen_at IS NULL ORDER BY id DESC LIMIT " . (int)$limit);
  $stmt->execute([$userId]);
  return $stmt->fetchAll();
}
?>
