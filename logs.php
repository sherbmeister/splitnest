<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_admin();
$limit = (int)($_GET['limit'] ?? 10);
if ($limit < 10) $limit = 10;
if ($limit > 500) $limit = 500;
$q = $pdo->query("SELECT l.*, u.name AS user_name FROM logs l LEFT JOIN users u ON u.id=l.user_id ORDER BY l.id DESC LIMIT $limit");
$rows = $q->fetchAll();
include __DIR__ . '/header.php';
?>
<h1 class="text-2xl font-semibold mb-4">Logs</h1>
<div class="overflow-x-auto">
<table class="min-w-full text-sm">
  <thead class="bg-slate-800 border-b border-slate-700">
    <tr><th class="p-2 text-left">Time</th><th class="p-2 text-left">User</th><th class="p-2 text-left">Action</th><th class="p-2 text-left">Entity</th><th class="p-2 text-left">ID</th><th class="p-2 text-left">Details</th><th class="p-2 text-left">IP</th></tr>
  </thead>
  <tbody>
    <?php foreach($rows as $i => $r): ?>
    <tr class="border-b border-slate-800 <?= $i>=10 ? 'hidden more-log' : '' ?>">
      <td class="p-2"><?= htmlspecialchars($r['created_at']) ?></td>
      <td class="p-2"><?= htmlspecialchars($r['user_name'] ?? '—') ?></td>
      <td class="p-2"><?= htmlspecialchars($r['action']) ?></td>
      <td class="p-2"><?= htmlspecialchars($r['entity'] ?? '—') ?></td>
      <td class="p-2"><?= htmlspecialchars($r['entity_id'] ?? '—') ?></td>
      <td class="p-2 whitespace-pre-wrap"><?= htmlspecialchars($r['details'] ?? '') ?></td>
      <td class="p-2"><?= htmlspecialchars($r['ip'] ?? '') ?></td>
    </tr>
    <?php endforeach; ?>
  </tbody>
</table>
</div>
<div class="mt-4 flex gap-3">
  <?php if ($limit < 500): ?>
    <a class="px-3 py-2 rounded bg-slate-700 hover:bg-slate-600" href="logs.php?limit=<?= min(500, $limit+20) ?>">Show more (<?= min(500, $limit+20) ?>)</a>
  <?php endif; ?>
  <?php if ($limit > 10): ?>
    <a class="px-3 py-2 rounded bg-slate-700 hover:bg-slate-600" href="logs.php?limit=10">Show less</a>
  <?php endif; ?>
</div>
<?php include __DIR__ . '/footer.php'; ?>
