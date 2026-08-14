<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/lib/periods_lib.php';
require_once __DIR__ . '/lib/households_lib.php';
require_admin();
$household = require_household($pdo);
$household_id = (int)$household['id'];
$msg=null;
if ($_SERVER['REQUEST_METHOD']==='POST') {
  check_csrf();
  if (isset($_POST['close_active'])) {
    try { close_active_and_open_next($pdo, $household_id, current_user()); $msg="Closed current month and opened next; recurring posted."; }
    catch (Exception $e) { $msg = "Error: " . $e->getMessage(); }
  } elseif (isset($_POST['undo_close'])) {
    try { undo_last_close($pdo, $household_id, current_user()); $msg="Restored previous month (current auto-posted recurring removed)."; }
    catch (Exception $e) { $msg = "Error: " . $e->getMessage(); }
  }
}
$active = get_active_period($pdo, $household_id);
$closed = list_closed_periods($pdo, $household_id);
include __DIR__ . '/header.php';
?>
<h1 class="text-2xl font-semibold mb-4">Periods</h1>
<p class="text-slate-400 mb-3">Close the current month or restore the previous month if closed by mistake. Restoring is only allowed if the current month has <strong>no manual expenses</strong> and <strong>no settlements</strong>.</p>
<?php if($msg): ?><div class="mb-3 text-emerald-300"><?= htmlspecialchars($msg) ?></div><?php endif; ?>
<div class="bg-slate-800/60 p-4 rounded-2xl mb-6">
  <div class="grid md:grid-cols-2 gap-4">
    <div class="p-3 rounded border border-slate-700">
      <div class="text-slate-300">Active month</div>
      <div class="text-xl font-semibold"><?= htmlspecialchars($active['name']) ?></div>
    </div>
    <div class="flex md:justify-end gap-3 items-end">
      <form method="post" onsubmit="return confirm('Close this month and open next?');">
        <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
        <button name="close_active" class="px-4 py-2 rounded bg-rose-600 hover:bg-rose-500">Close month</button>
      </form>
      <form method="post" onsubmit="return confirm('Restore previous month? This deletes auto-posted recurring from the current month.');">
        <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
        <button name="undo_close" class="px-4 py-2 rounded bg-slate-700 hover:bg-slate-600">Restore previous month</button>
      </form>
    </div>
  </div>
</div>
<div class="bg-slate-800/60 p-4 rounded-2xl">
  <h2 class="font-semibold mb-2">Closed months</h2>
  <ul class="space-y-2">
    <?php foreach($closed as $p): ?>
      <li class="flex items-center justify-between bg-slate-900/40 border border-slate-700 rounded px-3 py-2">
        <div><?= htmlspecialchars($p['name']) ?></div>
        <a class="text-sm underline" href="expenses.php?period_id=<?= $p['id'] ?>">View</a>
      </li>
    <?php endforeach; ?>
  </ul>
</div>
<?php include __DIR__ . '/footer.php'; ?>
