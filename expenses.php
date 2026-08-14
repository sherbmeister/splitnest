<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/lib/periods_lib.php';
require_once __DIR__ . '/lib/households_lib.php';
$household = require_household($pdo);
$household_id = (int)$household['id'];
$active = get_active_period($pdo, $household_id);
$period_id = (int)($_GET['period_id'] ?? $active['id']);
$periodNameStmt = $pdo->prepare('SELECT name FROM periods WHERE id=? AND household_id=?');
$periodNameStmt->execute([$period_id,$household_id]);
$periodName = $periodNameStmt->fetchColumn() ?: $active['name'];
$rows = $pdo->prepare("SELECT e.*, u.name payer FROM expenses e LEFT JOIN users u ON u.id=e.payer_user_id WHERE e.household_id=? AND e.period_id=? ORDER BY e.expense_date DESC, e.id DESC");
$rows->execute([$household_id,$period_id]);
$rows = $rows->fetchAll();
include __DIR__ . '/header.php';
?>
<div class="flex items-center justify-between mb-4">
  <h1 class="text-2xl font-semibold">Expenses · <?= htmlspecialchars($periodName) ?></h1>
  <div class="flex items-center gap-3">
    <a class="px-4 py-2 rounded bg-indigo-600 hover:bg-indigo-500" href="expense_new.php?period_id=<?= $period_id ?>">+ New</a>
  </div>
</div>
<div class="overflow-x-auto">
<table class="min-w-full text-sm">
  <thead class="bg-slate-800 border-b border-slate-700">
    <tr>
      <th class="text-left p-2">Date</th>
      <th class="text-left p-2">Category</th>
      <th class="text-left p-2">Description</th>
      <th class="text-right p-2">Amount</th>
      <th class="text-left p-2">Payer</th>
      <th class="text-left p-2">Mode</th>
      <th class="text-left p-2">Actions</th>
    </tr>
  </thead>
  <tbody>
    <?php foreach($rows as $r): ?>
      <tr class="border-b border-slate-800 hover:bg-slate-800/40">
        <td class="p-2"><?= htmlspecialchars($r['expense_date']) ?></td>
        <td class="p-2"><?= htmlspecialchars($r['category']) ?></td>
        <td class="p-2"><?= htmlspecialchars($r['description']) ?></td>
        <td class="p-2 text-right"><?= number_format($r['amount'],2) ?> £</td>
        <td class="p-2"><?= htmlspecialchars($r['payer'] ?? '—') ?></td>
        <td class="p-2"><?= htmlspecialchars($r['split_mode']) ?></td>
        <td class="p-2">
          <a class="text-indigo-300 underline" href="expense_edit.php?id=<?= $r['id'] ?>">Edit</a>
          <?php if ((current_user()['role'] ?? 'user') === 'admin'): ?>
            | <a class="text-rose-300 underline" href="expense_edit.php?id=<?= $r['id'] ?>&delete=1" onclick="return confirm('Delete expense?');">Delete</a>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
  </tbody>
</table>
</div>
<?php include __DIR__ . '/footer.php'; ?>
