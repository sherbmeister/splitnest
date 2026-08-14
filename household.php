<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/lib/households_lib.php';
require_once __DIR__ . '/lib/logs_lib.php';

require_login();
$user = current_user(true);
$household = current_household($pdo);
$msg = null;
$err = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  check_csrf();
  try {
    if (isset($_POST['create_household'])) {
      if ($household) throw new RuntimeException('You already belong to a SplitNest. Leave it before creating another one.');
      $name = trim($_POST['household_name'] ?? '');
      $householdId = create_household_for_user($pdo, (int)$user['id'], $name);
      log_event($pdo, $user, 'household.create', 'household', $householdId, json_encode(['name'=>$name]));
      header('Location: index.php'); exit;
    } elseif (isset($_POST['rename_household']) && $household && is_household_owner($pdo, $household, $user)) {
      $name = trim($_POST['household_name'] ?? '');
      if ($name === '') throw new RuntimeException('Enter a SplitNest name.');
      $pdo->prepare("UPDATE households SET name=?, updated_at=NOW() WHERE id=?")->execute([$name, (int)$household['id']]);
      log_event($pdo, $user, 'household.rename', 'household', (int)$household['id'], json_encode(['name'=>$name]));
      $msg = 'SplitNest renamed.';
    } elseif (isset($_POST['add_member']) && $household && is_household_owner($pdo, $household, $user)) {
      [$ok, $message] = add_registered_user_to_household($pdo, (int)$household['id'], $_POST['member_email'] ?? '');
      if (!$ok) throw new RuntimeException($message);
      log_event($pdo, $user, 'household.member_add', 'household', (int)$household['id'], json_encode(['email'=>$_POST['member_email'] ?? '']));
      $msg = $message;
    } elseif (isset($_POST['remove_member']) && $household && is_household_owner($pdo, $household, $user)) {
      $uid = (int)($_POST['user_id'] ?? 0);
      if ($uid === (int)$user['id']) throw new RuntimeException('Use Leave SplitNest to remove yourself.');
      $pdo->prepare("UPDATE household_members SET is_active=0 WHERE household_id=? AND user_id=?")->execute([(int)$household['id'], $uid]);
      log_event($pdo, $user, 'household.member_remove', 'user', $uid, json_encode(['household_id'=>(int)$household['id']]));
      $msg = 'Member removed from this SplitNest.';
    } elseif (isset($_POST['leave_household']) && $household) {
      $pdo->prepare("UPDATE household_members SET is_active=0 WHERE household_id=? AND user_id=?")->execute([(int)$household['id'], (int)$user['id']]);
      log_event($pdo, $user, 'household.leave', 'household', (int)$household['id'], null);
      header('Location: household.php'); exit;
    }
    $household = current_household($pdo);
  } catch (Exception $e) {
    $err = $e->getMessage();
  }
}

$members = [];
if ($household) {
  $stmt = $pdo->prepare("SELECT u.*, hm.member_role, hm.joined_at
    FROM household_members hm
    JOIN users u ON u.id=hm.user_id
    WHERE hm.household_id=? AND hm.is_active=1
    ORDER BY hm.member_role='owner' DESC, u.name");
  $stmt->execute([(int)$household['id']]);
  $members = $stmt->fetchAll();
}
$canManage = $household && is_household_owner($pdo, $household, $user);
include __DIR__ . '/header.php';
?>
<div class="flex items-center justify-between mb-5">
  <div>
    <h1 class="text-2xl font-semibold">Your SplitNest</h1>
    <?php if($household): ?><p class="text-sm text-slate-400"><?= htmlspecialchars($household['name']) ?></p><?php endif; ?>
  </div>
  <?php if($household): ?><a class="px-4 py-2 rounded bg-indigo-600 hover:bg-indigo-500" href="index.php">Open dashboard</a><?php endif; ?>
</div>
<?php if($msg): ?><div class="mb-4 rounded bg-emerald-950/60 border border-emerald-800 p-3 text-emerald-200"><?= htmlspecialchars($msg) ?></div><?php endif; ?>
<?php if($err): ?><div class="mb-4 rounded bg-rose-950/60 border border-rose-800 p-3 text-rose-200"><?= htmlspecialchars($err) ?></div><?php endif; ?>

<?php if(!$household): ?>
  <section class="max-w-xl bg-slate-800/60 p-5 rounded-2xl border border-slate-700">
    <h2 class="font-semibold mb-2">Create your household</h2>
    <p class="text-sm text-slate-400 mb-4">You are not currently part of a SplitNest. Create one for your house, then add registered users by email.</p>
    <form method="post" class="grid gap-3">
      <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
      <label>SplitNest name
        <input name="household_name" required placeholder="My house" class="mt-1 w-full bg-slate-900 border border-slate-700 rounded p-2">
      </label>
      <button name="create_household" class="px-4 py-2 rounded bg-indigo-600 hover:bg-indigo-500">Create SplitNest</button>
    </form>
  </section>
<?php else: ?>
  <div class="grid md:grid-cols-2 gap-6">
    <section class="bg-slate-800/60 p-5 rounded-2xl border border-slate-700">
      <h2 class="font-semibold mb-3">Members</h2>
      <div class="space-y-3">
        <?php foreach($members as $m): ?>
          <div class="flex items-center justify-between gap-3 rounded-xl bg-slate-900/50 border border-slate-700 p-3">
            <div>
              <div class="font-semibold"><?= htmlspecialchars($m['name']) ?> <span class="text-xs text-slate-400"><?= htmlspecialchars($m['member_role']) ?></span></div>
              <div class="text-xs text-slate-400"><?= htmlspecialchars($m['email']) ?></div>
            </div>
            <?php if($canManage && (int)$m['id'] !== (int)$user['id']): ?>
              <form method="post" onsubmit="return confirm('Remove this member from this SplitNest?');">
                <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
                <input type="hidden" name="user_id" value="<?= (int)$m['id'] ?>">
                <button name="remove_member" class="px-3 py-2 rounded bg-rose-700 hover:bg-rose-600">Remove</button>
              </form>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>
    </section>
    <section class="bg-slate-800/60 p-5 rounded-2xl border border-slate-700">
      <h2 class="font-semibold mb-3">Manage SplitNest</h2>
      <?php if($canManage): ?>
        <form method="post" class="grid gap-3 mb-5">
          <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
          <label>Name
            <input name="household_name" required value="<?= htmlspecialchars($household['name']) ?>" class="mt-1 w-full bg-slate-900 border border-slate-700 rounded p-2">
          </label>
          <button name="rename_household" class="px-4 py-2 rounded bg-indigo-600 hover:bg-indigo-500">Save name</button>
        </form>
        <form method="post" class="grid gap-3">
          <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
          <label>Add registered user by email
            <input name="member_email" type="email" required class="mt-1 w-full bg-slate-900 border border-slate-700 rounded p-2">
          </label>
          <p class="text-xs text-slate-400">Users must be registered and email-confirmed. A user can only belong to one SplitNest at a time.</p>
          <button name="add_member" class="px-4 py-2 rounded bg-teal-600 hover:bg-teal-500">Add member</button>
        </form>
      <?php else: ?>
        <p class="text-sm text-slate-400">Only the household owner or a SplitNest admin can add or remove members.</p>
      <?php endif; ?>
      <form method="post" class="mt-6" onsubmit="return confirm('Leave this SplitNest? You must leave before joining another one.');">
        <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
        <button name="leave_household" class="px-4 py-2 rounded bg-slate-700 hover:bg-slate-600">Leave SplitNest</button>
      </form>
    </section>
  </div>
<?php endif; ?>
<?php include __DIR__ . '/footer.php'; ?>
