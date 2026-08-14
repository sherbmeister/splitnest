<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/lib/logs_lib.php';
require_once __DIR__ . '/lib/households_lib.php';
$household = require_household($pdo);
$household_id = (int)$household['id'];
$msg=null;
if ($_SERVER['REQUEST_METHOD']==='POST') {
  check_csrf();
  if (isset($_POST['create'])) {
    $title = trim($_POST['title'] ?? '');
    $amount = (float)($_POST['amount'] ?? 0);
    $category = trim($_POST['category'] ?? '');
    $desc = trim($_POST['description'] ?? '');
    $payer = (int)($_POST['payer_user_id'] ?? 0);
    $mode = $_POST['split_mode'] ?? 'equal';
    if ($title && $amount>0 && $payer) {
      $pdo->prepare("INSERT INTO recurring_rules (household_id,title,amount,category,description,payer_user_id,split_mode,is_active) VALUES (?,?,?,?,?,?,?,1)")
          ->execute([$household_id,$title,$amount,$category,$desc,$payer,$mode]);
      $rid = $pdo->lastInsertId();
      log_event($pdo, current_user(), 'recurring.create','recurring_rule',$rid, json_encode(['title'=>$title,'amount'=>$amount]));
      $msg = "Rule added. Tip: For rent where each pays their third separately, create one rule per person with their share as the amount.";
    } else $msg = "Fill all fields.";
  } elseif (isset($_POST['toggle'])) {
    $id=(int)$_POST['id']; $active=(int)$_POST['is_active'];
    $pdo->prepare("UPDATE recurring_rules SET is_active=? WHERE id=? AND household_id=?")->execute([$active,$id,$household_id]);
    log_event($pdo, current_user(), 'recurring.toggle','recurring_rule',$id, json_encode(['is_active'=>$active]));
    $msg="Rule updated.";
  } elseif (isset($_POST['delete']) && (current_user()['role'] ?? 'user')==='admin') {
    $id=(int)$_POST['id'];
    $pdo->prepare("DELETE FROM recurring_rules WHERE id=? AND household_id=?")->execute([$id,$household_id]);
    log_event($pdo, current_user(), 'recurring.delete','recurring_rule',$id, null);
    $msg="Rule deleted.";
  }
}
$usersStmt = $pdo->prepare("SELECT u.* FROM household_members hm JOIN users u ON u.id=hm.user_id WHERE hm.household_id=? AND hm.is_active=1 ORDER BY u.name");
$usersStmt->execute([$household_id]);
$users = $usersStmt->fetchAll();
$rulesStmt = $pdo->prepare("SELECT rr.*, u.name payer FROM recurring_rules rr JOIN users u ON u.id=rr.payer_user_id WHERE rr.household_id=? ORDER BY rr.id DESC");
$rulesStmt->execute([$household_id]);
$rules = $rulesStmt->fetchAll();
include __DIR__ . '/header.php';
?>
<h1 class="text-2xl font-semibold mb-4">Recurring monthly</h1>
<?php if($msg): ?><div class="mb-3 text-emerald-300"><?= htmlspecialchars($msg) ?></div><?php endif; ?>
<div class="grid md:grid-cols-2 gap-6">
  <div class="bg-slate-800/40 p-4 rounded border border-slate-700">
    <h2 class="font-semibold mb-2">New rule</h2>
    <form method="post" class="grid gap-3">
      <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
      <input name="title" placeholder="Title (e.g., Rent)" class="bg-slate-900 border border-slate-700 rounded p-2">
      <input name="amount" type="number" step="0.01" placeholder="Amount" class="bg-slate-900 border border-slate-700 rounded p-2">
      <input name="category" placeholder="Category" class="bg-slate-900 border border-slate-700 rounded p-2">
      <textarea name="description" placeholder="Description" class="bg-slate-900 border border-slate-700 rounded p-2"></textarea>
      <label>Payer
        <select name="payer_user_id" class="mt-1 w-full bg-slate-900 border border-slate-700 rounded p-2">
          <?php foreach($users as $u): ?><option value="<?= $u['id'] ?>"><?= htmlspecialchars($u['name']) ?></option><?php endforeach; ?>
        </select>
      </label>
      <label>Split mode
        <select name="split_mode" class="mt-1 w-full bg-slate-900 border border-slate-700 rounded p-2">
          <option value="equal">Equal among active</option>
          <option value="custom" disabled>Custom (coming soon)</option>
        </select>
      </label>
      <button name="create" class="px-3 py-2 rounded bg-indigo-600">Add rule</button>
    </form>
  </div>
  <div>
    <table class="min-w-full text-sm">
      <thead class="bg-slate-800 border-b border-slate-700"><tr><th class="p-2 text-left">Title</th><th class="p-2 text-right">Amount</th><th class="p-2">Payer</th><th class="p-2">Active</th><th class="p-2">Actions</th></tr></thead>
      <tbody>
        <?php foreach($rules as $r): ?>
        <tr class="border-b border-slate-800">
          <td class="p-2"><?= htmlspecialchars($r['title']) ?></td>
          <td class="p-2 text-right"><?= number_format($r['amount'],2) ?> £</td>
          <td class="p-2"><?= htmlspecialchars($r['payer']) ?></td>
          <td class="p-2"><?= $r['is_active'] ? 'Yes' : 'No' ?></td>
          <td class="p-2">
            <form method="post" class="inline">
              <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
              <input type="hidden" name="id" value="<?= $r['id'] ?>">
              <input type="hidden" name="is_active" value="<?= $r['is_active']?0:1 ?>">
              <button name="toggle" class="text-sky-300 underline"><?= $r['is_active']?'Deactivate':'Activate' ?></button>
            </form>
            <?php if ((current_user()['role'] ?? 'user') === 'admin'): ?>
            |
            <form method="post" class="inline" onsubmit="return confirm('Delete rule?');">
              <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
              <input type="hidden" name="id" value="<?= $r['id'] ?>">
              <button name="delete" class="text-rose-300 underline">Delete</button>
            </form>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?php include __DIR__ . '/footer.php'; ?>
