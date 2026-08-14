<?php
function user_active_household(PDO $pdo, int $userId): ?array {
  $stmt = $pdo->prepare("SELECT h.*, hm.member_role, hm.joined_at
    FROM household_members hm
    JOIN households h ON h.id=hm.household_id
    WHERE hm.user_id=? AND hm.is_active=1
    ORDER BY hm.joined_at DESC, h.id DESC
    LIMIT 1");
  $stmt->execute([$userId]);
  $row = $stmt->fetch();
  return $row ?: null;
}

function current_household(PDO $pdo): ?array {
  $u = current_user(true);
  if (!$u) return null;
  return user_active_household($pdo, (int)$u['id']);
}

function current_household_id(PDO $pdo): ?int {
  $household = current_household($pdo);
  return $household ? (int)$household['id'] : null;
}

function require_household(PDO $pdo): array {
  require_login();
  $household = current_household($pdo);
  if (!$household) {
    header('Location: ' . BASE_URL . '/household.php');
    exit;
  }
  return $household;
}

function is_household_owner(PDO $pdo, ?array $household = null, ?array $user = null): bool {
  $user = $user ?: current_user(true);
  if (!$user) return false;
  if (($user['role'] ?? 'user') === 'admin') return true;
  $household = $household ?: current_household($pdo);
  if (!$household) return false;
  return (int)($household['created_by_user_id'] ?? 0) === (int)$user['id'] || ($household['member_role'] ?? '') === 'owner';
}

function active_household_for_user(PDO $pdo, int $userId): ?array {
  return user_active_household($pdo, $userId);
}

function create_household_for_user(PDO $pdo, int $userId, string $name): int {
  $name = trim($name);
  if ($name === '') $name = 'My SplitNest';
  if (active_household_for_user($pdo, $userId)) {
    throw new RuntimeException('You already belong to a SplitNest. Leave it before creating another one.');
  }
  $pdo->prepare("INSERT INTO households (name, created_by_user_id, updated_at) VALUES (?, ?, NOW())")->execute([$name, $userId]);
  $householdId = (int)$pdo->lastInsertId();
  $pdo->prepare("INSERT INTO household_members (household_id, user_id, is_active, member_role) VALUES (?, ?, 1, 'owner')")->execute([$householdId, $userId]);
  return $householdId;
}

function add_registered_user_to_household(PDO $pdo, int $householdId, string $email): array {
  $email = strtolower(trim($email));
  if (!filter_var($email, FILTER_VALIDATE_EMAIL)) return [false, 'Enter a valid registered email address.'];
  $stmt = $pdo->prepare("SELECT * FROM users WHERE LOWER(email)=LOWER(?)");
  $stmt->execute([$email]);
  $user = $stmt->fetch();
  if (!$user) return [false, 'That user is not registered yet. Ask them to register first.'];
  if (empty($user['email_verified_at'])) return [false, 'That user needs to confirm their email before they can join a SplitNest.'];
  $active = active_household_for_user($pdo, (int)$user['id']);
  if ($active && (int)$active['id'] !== $householdId) {
    return [false, $user['name'] . ' already belongs to another SplitNest and must leave it first.'];
  }
  $pdo->prepare("INSERT INTO household_members (household_id, user_id, is_active, member_role)
    VALUES (?, ?, 1, 'member')
    ON DUPLICATE KEY UPDATE is_active=1, member_role=IF(member_role='owner','owner','member')")->execute([$householdId, (int)$user['id']]);
  return [true, $user['name'] . ' was added to this SplitNest.'];
}

function household_member_count(PDO $pdo, int $householdId): int {
  $stmt = $pdo->prepare("SELECT COUNT(*) FROM household_members WHERE household_id=? AND is_active=1");
  $stmt->execute([$householdId]);
  return (int)$stmt->fetchColumn();
}
?>
