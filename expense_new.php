<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/lib/periods_lib.php';
require_once __DIR__ . '/lib/logs_lib.php';
require_once __DIR__ . '/lib/notifications_lib.php';
require_once __DIR__ . '/lib/households_lib.php';
$household = require_household($pdo);
$household_id = (int)$household['id'];
$active = get_active_period($pdo, $household_id);
$period_id = (int)($_GET['period_id'] ?? $active['id']);
$usersStmt = $pdo->prepare("SELECT u.* FROM household_members hm JOIN users u ON u.id=hm.user_id WHERE hm.household_id=? AND hm.is_active=1 ORDER BY u.name");
$usersStmt->execute([$household_id]);
$users = $usersStmt->fetchAll();
$err=null;
if ($_SERVER['REQUEST_METHOD']==='POST') {
  check_csrf();
  $period_id = (int)$_POST['period_id'];
  $payer = (int)($_POST['payer_user_id'] ?? 0);
  $amount = (float)($_POST['amount'] ?? 0);
  $category = trim($_POST['category'] ?? '');
  $desc = trim($_POST['description'] ?? '');
  $date = $_POST['expense_date'] ?? date('Y-m-d');
  $mode = $_POST['split_mode'] ?? 'equal';
  if ($amount<=0 || !$payer) $err="Fill the form correctly.";
  else {
    $stmt=$pdo->prepare("INSERT INTO expenses (household_id,period_id,payer_user_id,amount,category,description,split_mode,expense_date) VALUES (?,?,?,?,?,?,?,?)");
    $stmt->execute([$household_id,$period_id,$payer,$amount,$category,$desc,$mode,$date]);
    $eid = $pdo->lastInsertId();
    if ($mode==='custom') {
      $shares = $_POST['share'] ?? [];
      $total = 0; foreach ($shares as $uid=>$val) { $total += (float)$val; }
      if (round($total,2) != round($amount,2)) { $err = "Custom shares must sum to total amount."; $pdo->prepare("DELETE FROM expenses WHERE id=?")->execute([$eid]); }
      else {
        $ins=$pdo->prepare("INSERT INTO expense_shares (expense_id,user_id,amount_owed) VALUES (?,?,?)");
        foreach ($shares as $uid=>$val) $ins->execute([$eid,(int)$uid,round((float)$val,2)]);
        log_event($pdo, current_user(), 'expense.create','expense',$eid, json_encode(['amount'=>$amount,'category'=>$category]));
        notify_expense_created($pdo, (int)$eid, current_user());
        header('Location: expenses.php?period_id='.$period_id); exit;
      }
    } else {
      log_event($pdo, current_user(), 'expense.create','expense',$eid, json_encode(['amount'=>$amount,'category'=>$category]));
      notify_expense_created($pdo, (int)$eid, current_user());
      header('Location: expenses.php?period_id='.$period_id); exit;
    }
  }
}
include __DIR__ . '/header.php';
?>
<h1 class="text-2xl font-semibold mb-4">Add expense</h1>
<?php if($err): ?><div class="mb-3 text-rose-300"><?= htmlspecialchars($err) ?></div><?php endif; ?>
<form method="post" class="grid gap-4 max-w-2xl">
  <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
  <input type="hidden" name="period_id" value="<?= $period_id ?>">
  <div class="grid md:grid-cols-2 gap-4">
    <label>Amount £
      <input name="amount" type="number" step="0.01" min="0" required class="mt-1 w-full bg-slate-900 border border-slate-700 rounded p-2">
    </label>
    <label>Date
      <input name="expense_date" type="date" value="<?= date('Y-m-d') ?>" class="mt-1 w-full bg-slate-900 border border-slate-700 rounded p-2">
    </label>
  </div>
  <div class="grid md:grid-cols-2 gap-4">
    <label>Category
      <input name="category" class="mt-1 w-full bg-slate-900 border border-slate-700 rounded p-2" placeholder="Rent, Gas, Internet...">
    </label>
    <label>Payer
      <select name="payer_user_id" class="mt-1 w-full bg-slate-900 border border-slate-700 rounded p-2">
        <?php foreach($users as $u): ?>
        <option value="<?= $u['id'] ?>"><?= htmlspecialchars($u['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
  </div>
  <label>Description
    <input name="description" class="mt-1 w-full bg-slate-900 border border-slate-700 rounded p-2">
  </label>
  <fieldset class="bg-slate-800/40 p-3 rounded border border-slate-700">
    <legend class="px-2">Split</legend>
    <label class="mr-4"><input type="radio" name="split_mode" value="equal" checked> <span class="ml-1">Equal among active members</span></label>
    <label class="ml-4"><input type="radio" name="split_mode" value="custom" id="customSplit"> <span class="ml-1">Custom amounts</span></label>
    <div id="customTable" class="mt-3 hidden">
      <?php foreach($users as $u): ?>
      <div class="flex items-center gap-3 mb-2">
        <div class="w-40"><?= htmlspecialchars($u['name']) ?></div>
        <input type="number" step="0.01" name="share[<?= $u['id'] ?>]" class="w-32 bg-slate-900 border border-slate-700 rounded p-2" placeholder="0.00">
      </div>
      <?php endforeach; ?>
      <p class="text-xs text-slate-400">Custom shares must sum exactly to the total.</p>
    </div>
  </fieldset>
  <button class="px-4 py-2 rounded bg-indigo-600 hover:bg-indigo-500">Save expense</button>
</form>
<script>
document.getElementById('customSplit').addEventListener('change', function(e) {
  document.getElementById('customTable').classList.toggle('hidden', !e.target.checked);
});
</script>
<?php include __DIR__ . '/footer.php'; ?>
