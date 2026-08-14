<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/lib/balances_lib.php';
require_once __DIR__ . '/lib/periods_lib.php';
require_once __DIR__ . '/lib/settle_lib.php';
require_once __DIR__ . '/lib/dues_lib.php';
require_once __DIR__ . '/lib/notifications_lib.php';
require_once __DIR__ . '/lib/households_lib.php';

$household = require_household($pdo);
$household_id = (int)$household['id'];
$active = get_active_period($pdo, $household_id);
$members = household_members($pdo, $household_id);
$balances = compute_balances_for_period($pdo, $household_id, $active['id']);
$closed = list_closed_periods($pdo, $household_id);

$paid = array_fill_keys(array_column($members,'id'), 0.0);
$stmt = $pdo->prepare("SELECT payer_user_id, SUM(amount) s FROM expenses WHERE household_id=? AND period_id=? GROUP BY payer_user_id");
$stmt->execute([$household_id,$active['id']]);
foreach ($stmt as $row) { if ($row['payer_user_id']) $paid[(int)$row['payer_user_id']] = (float)$row['s']; }
$total = array_sum($paid);
$n = max(1,count($members));
$share_each = round($total / $n, 2);

$id_to_name = []; foreach($members as $m){ $id_to_name[$m['id']]=$m['name']; }
$transfers = compute_pairwise_dues($pdo, $household_id, $active['id']);

$max_paid_id = null; $max_paid_val = -1;
foreach ($paid as $uid=>$val) { if ($val > $max_paid_val) { $max_paid_val=$val; $max_paid_id=$uid; } }
$max_owed_id = null; $max_owed_val = -1;
foreach ($balances as $uid=>$val) { if ($val > $max_owed_val) { $max_owed_val=$val; $max_owed_id=$uid; } }
$currentUserId = (int)current_user()['id'];
ensure_version_notifications($pdo);
$newExpenseNotifications = unseen_expense_notifications($pdo, $currentUserId, 6);
$newVersionNotifications = unseen_version_notifications($pdo, $currentUserId, 3);

include __DIR__ . '/header.php';
?>
<?php if ($newVersionNotifications): ?>
<section class="bg-indigo-950/40 border border-indigo-700/50 rounded-2xl p-4 mb-6">
  <div class="flex items-center justify-between gap-3 mb-3">
    <div>
      <h2 class="font-semibold text-indigo-100">SplitNest updates since your last visit</h2>
      <p class="text-sm text-indigo-200/80">A newer app version is available in Quantum Appstore.</p>
    </div>
    <form method="post" action="notifications_mark_read.php">
      <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
      <button class="px-3 py-2 rounded bg-indigo-700 hover:bg-indigo-600">Mark read</button>
    </form>
  </div>
  <div class="grid gap-2">
    <?php foreach($newVersionNotifications as $item): ?>
      <a href="https://appstore.quantumnet.space/" class="block rounded-xl bg-slate-950/40 border border-indigo-800/40 p-3 hover:bg-slate-900/70">
        <strong><?= htmlspecialchars($item['title']) ?></strong>
        <span class="block text-sm text-slate-300"><?= htmlspecialchars($item['body']) ?></span>
      </a>
    <?php endforeach; ?>
  </div>
</section>
<?php endif; ?>
<?php if ($newExpenseNotifications): ?>
<section class="bg-emerald-950/40 border border-emerald-700/50 rounded-2xl p-4 mb-6">
  <div class="flex items-center justify-between gap-3 mb-3">
    <div>
      <h2 class="font-semibold text-emerald-100">New expenses since your last visit</h2>
      <p class="text-sm text-emerald-200/80">House members added these while you were away.</p>
    </div>
    <form method="post" action="notifications_mark_read.php">
      <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
      <button class="px-3 py-2 rounded bg-emerald-700 hover:bg-emerald-600">Mark read</button>
    </form>
  </div>
  <div class="grid gap-2">
    <?php foreach($newExpenseNotifications as $item): ?>
      <a href="expenses.php?period_id=<?= (int)$item['period_id'] ?>" class="block rounded-xl bg-slate-950/40 border border-emerald-800/40 p-3 hover:bg-slate-900/70">
        <strong><?= htmlspecialchars($item['title']) ?></strong>
        <span class="block text-sm text-slate-300"><?= htmlspecialchars($item['body']) ?></span>
      </a>
    <?php endforeach; ?>
  </div>
</section>
<?php endif; ?>
<div class="flex items-center justify-between mb-4">
  <h1 class="text-2xl font-semibold"><?= htmlspecialchars($household['name']) ?> · <?= htmlspecialchars($active['name']) ?></h1>
  <div class="flex items-center gap-2">
  <?php if ((current_user()['role'] ?? 'user') === 'admin'): ?>
    <form method="post" action="periods.php" onsubmit="return confirm('Close this month and open next? Recurring bills will be applied to the new month.');">
      <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
      <button name="close_active" class="px-4 py-2 rounded bg-rose-600 hover:bg-rose-500">Close month</button>
    </form>
    <form method="post" action="periods.php" onsubmit="return confirm('Restore previous month and remove auto-posted recurring from current month?');">
      <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
      <button name="undo_close" class="px-4 py-2 rounded bg-slate-700 hover:bg-slate-600">Restore previous month</button>
    </form>
  <?php endif; ?>
  </div>
</div>

<div class="bg-slate-800/60 p-4 rounded-2xl mb-6">
  <div class="text-sm text-slate-300 mb-3">Summary for <?= htmlspecialchars($active['name']) ?></div>
  <div class="grid gap-3">
    <?php foreach($members as $m): 
      $uid = $m['id']; $net = $balances[$uid] ?? 0;
      $status = $net >= 0 ? 'is owed' : 'owes';
      $avatar = $m['avatar_path'] ? (UPLOAD_URL . '/' . basename($m['avatar_path'])) : ('https://api.dicebear.com/9.x/initials/svg?seed=' . urlencode($m['name']));
    ?>
    <div class="flex items-center justify-between bg-slate-900/50 border border-slate-700 rounded-xl p-3">
      <div class="flex items-center gap-4">
        <img src="<?= $avatar ?>" class="w-16 h-16 rounded-full object-cover border border-slate-700" alt="">
        <div>
          <div class="font-semibold text-lg"><?= htmlspecialchars($m['name']) ?></div>
          <div class="text-xs text-slate-400"><?= htmlspecialchars($m['email']) ?></div>
        </div>
      </div>
      <div class="grid grid-cols-3 gap-6 text-right">
        <div>
          <div class="text-xs text-slate-400">Paid</div>
          <div class="font-semibold">£<?= number_format($paid[$uid] ?? 0, 2) ?></div>
        </div>
        <div>
          <div class="text-xs text-slate-400">Equal share</div>
          <div class="font-semibold">£<?= number_format($share_each, 2) ?></div>
        </div>
        <div>
          <div class="text-xs text-slate-400">Net</div>
          <div class="font-semibold <?= ($net>=0?'text-emerald-300':'text-rose-300') ?>"><?= ($net>=0?'+':'-') ?>£<?= number_format(abs($net),2) ?> <span class="text-slate-400 text-xs">(<?= $status ?>)</span></div>
        </div>
      </div>
    </div>
    <?php endforeach; ?>
  </div>
  <div class="mt-4 text-xs text-slate-400 flex flex-wrap gap-4">
    <span>Total spend: <strong>£<?= number_format($total,2) ?></strong></span>
    <span>People: <strong><?= $n ?></strong></span>
    <span>Each pays: <strong>£<?= number_format($share_each,2) ?></strong></span>
    <?php if ($max_paid_id): ?><span>Top spender: <strong><?= htmlspecialchars($id_to_name[$max_paid_id]) ?></strong> (£<?= number_format($max_paid_val,2) ?>)</span><?php endif; ?>
    <?php if ($max_owed_id): ?><span>Most owed to: <strong><?= htmlspecialchars($id_to_name[$max_owed_id]) ?></strong> (£<?= number_format($balances[$max_owed_id],2) ?>)</span><?php endif; ?>
  </div>
</div>

<div class="grid grid-cols-1 md:grid-cols-2 gap-6">
  <div class="bg-slate-800/60 p-4 rounded-2xl">
    <h2 class="font-semibold mb-2">People</h2>
    <div class="space-y-2">
      <?php foreach($members as $m): $b = $balances[$m['id']] ?? 0; ?>
      <div class="flex items-center justify-between bg-slate-900/50 border border-slate-700 rounded px-3 py-2">
        <div class="flex items-center gap-3">
          <img src="<?= $m['avatar_path'] ? (UPLOAD_URL . '/' . basename($m['avatar_path'])) : 'https://api.dicebear.com/9.x/initials/svg?seed=' . urlencode($m['name']) ?>" class="w-14 h-14 rounded-full object-cover" alt="">
          <div>
            <div class="font-medium"><?= htmlspecialchars($m['name']) ?></div>
            <div class="text-xs text-slate-400"><?= htmlspecialchars($m['email']) ?></div>
          </div>
        </div>
        <div class="text-right font-semibold <?= ($b>=0?'text-emerald-300':'text-rose-300') ?>"><?= ($b>=0?'+':'') . number_format($b,2) ?> £</div>
      </div>
      <?php endforeach; ?>
    </div>
  </div>
  <div class="bg-slate-800/60 p-4 rounded-2xl">
    <h2 class="font-semibold mb-2">Pairwise dues (no global offset)</h2>
    <?php if (empty($transfers)): ?>
      <div class="text-slate-400">All square. 🎉</div>
    <?php else: ?>
      <ul class="space-y-2">
        <?php foreach($transfers as $t): ?>
          <li class="flex items-center justify-between bg-slate-900/40 border border-slate-700 rounded px-3 py-2">
            <div><?= htmlspecialchars($t['from_name']) ?> to <?= htmlspecialchars($t['to_name']) ?></div>
            <div class="font-semibold">£<?= number_format($t['amount'],2) ?></div>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </div>
</div>

<details class="mt-8">
  <summary class="cursor-pointer text-slate-300 hover:text-white">Closed months (<?= count($closed) ?>)</summary>
  <ul class="mt-3 space-y-2">
    <?php foreach($closed as $p): ?>
      <li class="flex items-center justify-between bg-slate-800/40 border border-slate-700 rounded px-3 py-2">
        <div><?= htmlspecialchars($p['name']) ?></div>
        <div class="flex items-center gap-3">
          <a class="text-sm underline" href="expenses.php?period_id=<?= $p['id'] ?>">View expenses</a>
        </div>
      </li>
    <?php endforeach; ?>
  </ul>
</details>

<?php include __DIR__ . '/footer.php'; ?>
