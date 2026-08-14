<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/lib/periods_lib.php';
require_once __DIR__ . '/lib/households_lib.php';
$household = require_household($pdo);
$household_id = (int)$household['id'];
$membersStmt = $pdo->prepare("SELECT u.* FROM household_members hm JOIN users u ON u.id=hm.user_id WHERE hm.household_id=? ORDER BY u.name");
$membersStmt->execute([$household_id]);
$members = $membersStmt->fetchAll();

$byMonthStmt = $pdo->prepare("
SELECT DATE_FORMAT(p.start_date,'%b %Y') m, u.name, COALESCE(SUM(CASE WHEN e.payer_user_id=u.id THEN e.amount END),0) paid
FROM periods p
LEFT JOIN expenses e ON e.period_id=p.id AND e.household_id=?
JOIN household_members hm ON hm.household_id=?
JOIN users u ON u.id=hm.user_id
WHERE p.household_id=?
GROUP BY p.id, u.id
ORDER BY p.start_date DESC, u.name
");
$byMonthStmt->execute([$household_id,$household_id,$household_id]);
$by_month = $byMonthStmt->fetchAll();

$byYearStmt = $pdo->prepare("
SELECT DATE_FORMAT(e.expense_date,'%Y') y, u.name, COALESCE(SUM(CASE WHEN e.payer_user_id=u.id THEN e.amount END),0) paid
FROM expenses e
JOIN users u ON u.id=e.payer_user_id
WHERE e.household_id=?
GROUP BY y, u.id
ORDER BY y DESC, u.name
");
$byYearStmt->execute([$household_id]);
$by_year = $byYearStmt->fetchAll();

include __DIR__ . '/header.php';
?>
<h1 class="text-2xl font-semibold mb-4">Data</h1>

<div class="grid md:grid-cols-2 gap-6">
  <div class="bg-slate-800/60 p-4 rounded-2xl">
    <h2 class="font-semibold mb-3">Spend by month (per person)</h2>
    <div class="overflow-x-auto">
      <table class="min-w-full text-sm">
        <thead class="bg-slate-800 border-b border-slate-700"><tr><th class="p-2 text-left">Month</th><th class="p-2 text-left">Name</th><th class="p-2 text-right">Paid</th></tr></thead>
        <tbody>
          <?php foreach($by_month as $r): ?>
            <tr class="border-b border-slate-800"><td class="p-2"><?= htmlspecialchars($r['m']) ?></td><td class="p-2"><?= htmlspecialchars($r['name']) ?></td><td class="p-2 text-right">£<?= number_format($r['paid'],2) ?></td></tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
  <div class="bg-slate-800/60 p-4 rounded-2xl">
    <h2 class="font-semibold mb-3">Spend by year (per person)</h2>
    <div class="overflow-x-auto">
      <table class="min-w-full text-sm">
        <thead class="bg-slate-800 border-b border-slate-700"><tr><th class="p-2 text-left">Year</th><th class="p-2 text-left">Name</th><th class="p-2 text-right">Paid</th></tr></thead>
        <tbody>
          <?php foreach($by_year as $r): ?>
            <tr class="border-b border-slate-800"><td class="p-2"><?= htmlspecialchars($r['y']) ?></td><td class="p-2"><?= htmlspecialchars($r['name']) ?></td><td class="p-2 text-right">£<?= number_format($r['paid'],2) ?></td></tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<?php include __DIR__ . '/footer.php'; ?>
