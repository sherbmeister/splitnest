<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/lib/periods_lib.php';
require_once __DIR__ . '/lib/logs_lib.php';
require_once __DIR__ . '/lib/households_lib.php';
$household = require_household($pdo);
$household_id = (int)$household['id'];
$id = (int)($_GET['id'] ?? 0);
if (!$id) { http_response_code(400); die('Missing id'); }
if (isset($_GET['delete']) && (current_user()['role'] ?? 'user') === 'admin') {
  $pdo->prepare("DELETE FROM expense_shares WHERE expense_id=?")->execute([$id]);
  $pdo->prepare("DELETE FROM expenses WHERE id=? AND household_id=?")->execute([$id,$household_id]);
  log_event($pdo, current_user(), 'expense.delete','expense',$id, null);
  header('Location: expenses.php'); exit;
}
$e = $pdo->prepare("SELECT * FROM expenses WHERE id=? AND household_id=?"); $e->execute([$id,$household_id]); $e=$e->fetch();
if (!$e) { http_response_code(404); die('Not found'); }
$usersStmt = $pdo->prepare("SELECT u.* FROM household_members hm JOIN users u ON u.id=hm.user_id WHERE hm.household_id=? AND hm.is_active=1 ORDER BY u.name");
$usersStmt->execute([$household_id]);
$users = $usersStmt->fetchAll();
$err=null; $ok=false;
if ($_SERVER['REQUEST_METHOD']==='POST') {
  check_csrf();
  $payer = (int)$_POST['payer_user_id'];
  $amount = (float)$_POST['amount'];
  $category = trim($_POST['category'] ?? '');
  $desc = trim($_POST['description'] ?? '');
  $date = $_POST['expense_date'] ?? date('Y-m-d');
  $mode = $_POST['split_mode'] ?? 'equal';
  if ($amount<=0 || !$payer) $err="Fill the form correctly.";
  else {
    $pdo->prepare("UPDATE expenses SET payer_user_id=?, amount=?, category=?, description=?, split_mode=?, expense_date=? WHERE id=? AND household_id=?")
        ->execute([$payer,$amount,$category,$desc,$mode,$date,$id,$household_id]);
    $pdo->prepare("DELETE FROM expense_shares WHERE expense_id=?")->execute([$id]);
    if ($mode==='custom') {
      $shares = $_POST['share'] ?? [];
      $total = 0; foreach ($shares as $uid=>$val) { $total += (float)$val; }
      if (round($total,2) != round($amount,2)) { $err = "Custom shares must sum to total amount."; }
      else {
        $ins=$pdo->prepare("INSERT INTO expense_shares (expense_id,user_id,amount_owed) VALUES (?,?,?)");
        foreach ($shares as $uid=>$val) $ins->execute([$id,(int)$uid,round((float)$val,2)]);
        $ok=true;
      }
    } else { $ok=true; }
    if ($ok) { log_event($pdo, current_user(), 'expense.update','expense',$id, json_encode(['amount'=>$amount,'category'=>$category])); header('Location: expenses.php?period_id='.(int)$e['period_id']); exit; }
  }
}
include __DIR__ . '/header.php';
?>
<h1 class="text-2xl font-semibold mb-4">Edit expense</h1>
<?php if($err): ?><div class="mb-3 text-rose-300"><?= htmlspecialchars($err) ?></div><?php endif; ?>
<form method="post" class="grid gap-4 max-w-2xl">
  <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
  <div class="grid md:grid-cols-2 gap-4">
    <label>Amount £
      <input name="amount" type="number" step="0.01" min="0" value="<?= htmlspecialchars($e['amount']) ?>" required class="mt-1 w-full bg-slate-900 border border-slate-700 rounded p-2">
    </label>
    <label>Date
      <input name="expense_date" type="date" value="<?= htmlspecialchars($e['expense_date']) ?>" class="mt-1 w-full bg-slate-900 border border-slate-700 rounded p-2">
    </label>
  </div>
  <div class="grid md:grid-cols-2 gap-4">
    <label>Category
      <input name="category" value="<?= htmlspecialchars($e['category']) ?>" class="mt-1 w-full bg-slate-900 border border-slate-700 rounded p-2">
    </label>
    <label>Payer
      <select name="payer_user_id" class="mt-1 w-full bg-slate-900 border border-slate-700 rounded p-2">
        <?php foreach($users as $u): $sel = ($u['id']==$e['payer_user_id'])?'selected':''; ?>
        <option value="<?= $u['id'] ?>" <?= $sel ?>><?= htmlspecialchars($u['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
  </div>
  <label>Description
    <input name="description" value="<?= htmlspecialchars($e['description']) ?>" class="mt-1 w-full bg-slate-900 border border-slate-700 rounded p-2">
  </label>
  <fieldset class="bg-slate-800/40 p-3 rounded border border-slate-700">
    <legend class="px-2">Split</legend>
    <label class="mr-4"><input type="radio" name="split_mode" value="equal" <?= $e['split_mode']==='equal'?'checked':'' ?>> <span class="ml-1">Equal</span></label>
    <label class="ml-4"><input type="radio" name="split_mode" value="custom" id="customSplit" <?= $e['split_mode']==='custom'?'checked':'' ?>> <span class="ml-1">Custom</span></label>
    <div id="customTable" class="mt-3 <?= $e['split_mode']==='custom'?'':'hidden' ?>">
      <?php foreach($users as $u): 
        $owed = $pdo->prepare("SELECT amount_owed FROM expense_shares WHERE expense_id=? AND user_id=?"); $owed->execute([$id,$u['id']]);
        $val = $owed->fetchColumn(); ?>
      <div class="flex items-center gap-3 mb-2">
        <div class="w-40"><?= htmlspecialchars($u['name']) ?></div>
        <input type="number" step="0.01" name="share[<?= $u['id'] ?>]" class="w-32 bg-slate-900 border border-slate-700 rounded p-2" placeholder="0.00" value="<?= htmlspecialchars($val) ?>">
      </div>
      <?php endforeach; ?>
      <p class="text-xs text-slate-400">Custom shares must sum exactly to the total.</p>
    </div>
  </fieldset>
  <button class="px-4 py-2 rounded bg-indigo-600 hover:bg-indigo-500">Save</button>
</form>
<script>
document.getElementById('customSplit').addEventListener('change', function(e) {
  document.getElementById('customTable').classList.toggle('hidden', !e.target.checked);
});
</script>
<?php include __DIR__ . '/footer.php'; ?>
