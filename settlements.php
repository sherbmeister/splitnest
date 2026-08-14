<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/lib/periods_lib.php';
require_once __DIR__ . '/lib/logs_lib.php';
require_once __DIR__ . '/lib/households_lib.php';
$household = require_household($pdo);
$household_id = (int)$household['id'];
$active = get_active_period($pdo, $household_id);
$period_id = (int)($_GET['period_id'] ?? $active['id']);
$periodNameStmt = $pdo->prepare('SELECT name FROM periods WHERE id=? AND household_id=?');
$periodNameStmt->execute([$period_id,$household_id]);
$periodName = $periodNameStmt->fetchColumn() ?: $active['name'];

if (isset($_GET['delete']) && (current_user()['role'] ?? 'user')==='admin') {
  $sid = (int)$_GET['delete'];
  $pdo->prepare("DELETE FROM settlements WHERE id=? AND household_id=?")->execute([$sid,$household_id]);
  log_event($pdo, current_user(), 'settlement.delete','settlement',$sid, null);
  header('Location: settlements.php?period_id='.$period_id); exit;
}

$usersStmt = $pdo->prepare("SELECT u.* FROM household_members hm JOIN users u ON u.id=hm.user_id WHERE hm.household_id=? AND hm.is_active=1 ORDER BY u.name");
$usersStmt->execute([$household_id]);
$users = $usersStmt->fetchAll();
$msg=null;
if ($_SERVER['REQUEST_METHOD']==='POST') {
  check_csrf();
  $from = (int)$_POST['from_user_id'];
  $to   = (int)$_POST['to_user_id'];
  $amount = (float)$_POST['amount'];
  $date = $_POST['txn_date'] ?? date('Y-m-d');
  $note = trim($_POST['note'] ?? '');
  $period_id = (int)$_POST['period_id'];
  if ($from && $to && $from!=$to && $amount>0) {
    $stmt=$pdo->prepare("INSERT INTO settlements (household_id,period_id,from_user_id,to_user_id,amount,note,txn_date) VALUES (?,?,?,?,?,?,?)");
    $stmt->execute([$household_id,$period_id,$from,$to,$amount,$note,$date]);
    $sid = $pdo->lastInsertId();
    log_event($pdo, current_user(), 'settlement.create','settlement',$sid, json_encode(['amount'=>$amount,'from'=>$from,'to'=>$to]));
    $msg="Settlement recorded.";
  } else { $msg='Please fill correctly.'; }
}
$rows = $pdo->prepare("SELECT s.*, uf.name from_name, ut.name to_name FROM settlements s 
JOIN users uf ON uf.id=s.from_user_id JOIN users ut ON ut.id=s.to_user_id
WHERE s.household_id=? AND s.period_id=? ORDER BY s.txn_date DESC, s.id DESC");
$rows->execute([$household_id,$period_id]);
$rows = $rows->fetchAll();
include __DIR__ . '/header.php';
?>
<h1 class="text-2xl font-semibold mb-4">Settlements · <?= htmlspecialchars($periodName) ?></h1>
<?php if($msg): ?><div class="mb-3 text-emerald-300"><?= htmlspecialchars($msg) ?></div><?php endif; ?>
<form method="post" class="grid md:grid-cols-6 gap-3 items-end mb-6">
  <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
  <input type="hidden" name="period_id" value="<?= $period_id ?>">
  <label>From
    <select name="from_user_id" class="mt-1 w-full bg-slate-900 border border-slate-700 rounded p-2">
      <?php foreach($users as $u): ?><option value="<?= $u['id'] ?>"><?= htmlspecialchars($u['name']) ?></option><?php endforeach; ?>
    </select>
  </label>
  <label>To
    <select name="to_user_id" class="mt-1 w-full bg-slate-900 border border-slate-700 rounded p-2">
      <?php foreach($users as $u): ?><option value="<?= $u['id'] ?>"><?= htmlspecialchars($u['name']) ?></option><?php endforeach; ?>
    </select>
  </label>
  <label>Amount £
    <input name="amount" type="number" step="0.01" min="0" class="mt-1 w-full bg-slate-900 border border-slate-700 rounded p-2">
  </label>
  <label>Date
    <input name="txn_date" type="date" value="<?= date('Y-m-d') ?>" class="mt-1 w-full bg-slate-900 border border-slate-700 rounded p-2">
  </label>
  <label>Note
    <input name="note" class="mt-1 w-full bg-slate-900 border border-slate-700 rounded p-2">
  </label>
  <div><button class="px-4 py-2 rounded bg-teal-600 hover:bg-teal-500">Add</button></div>
</form>
<div class="overflow-x-auto">
<table class="min-w-full text-sm">
  <thead class="bg-slate-800 border-b border-slate-700">
    <tr><th class="p-2 text-left">Date</th><th class="p-2 text-left">From</th><th class="p-2 text-left">To</th><th class="p-2 text-right">Amount</th><th class="p-2 text-left">Note</th><th class="p-2 text-left">Actions</th></tr>
  </thead>
  <tbody>
    <?php foreach($rows as $r): ?>
    <tr class="border-b border-slate-800">
      <td class="p-2"><?= htmlspecialchars($r['txn_date']) ?></td>
      <td class="p-2"><?= htmlspecialchars($r['from_name']) ?></td>
      <td class="p-2"><?= htmlspecialchars($r['to_name']) ?></td>
      <td class="p-2 text-right"><?= number_format($r['amount'],2) ?> £</td>
      <td class="p-2"><?= htmlspecialchars($r['note']) ?></td>
      <td class="p-2">
        <?php if ((current_user()['role'] ?? 'user')==='admin'): ?>
          <a class="text-rose-300 underline" href="settlements.php?period_id=<?= $period_id ?>&delete=<?= $r['id'] ?>" onclick="return confirm('Delete this settlement?');">Delete</a>
        <?php endif; ?>
      </td>
    </tr>
    <?php endforeach; ?>
  </tbody>
</table>
</div>
<?php include __DIR__ . '/footer.php'; ?>
