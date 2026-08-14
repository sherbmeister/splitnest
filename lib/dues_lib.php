<?php
/**
 * Pairwise dues by month based on the actual expenses:
 *  - For each expense: every participant owes the payer their share.
 *  - We aggregate per pair (from_user -> to_user).
 *  - Apply settlements ONLY against that same pair.
 *  - Bilateral netting (A→B vs B→A) is allowed, but NO third-party minimization.
 */
function compute_pairwise_dues($pdo, $household_id, $period_id) {
  // Users map for this household only.
  $usersStmt = $pdo->prepare("SELECT u.id, u.name FROM household_members hm JOIN users u ON u.id=hm.user_id WHERE hm.household_id=?");
  $usersStmt->execute([$household_id]);
  $users = $usersStmt->fetchAll(PDO::FETCH_KEY_PAIR);

  // Expenses for period
  $st = $pdo->prepare("SELECT id, payer_user_id, amount, split_mode FROM expenses WHERE household_id=? AND period_id=?");
  $st->execute([$household_id, $period_id]);
  $expenses = $st->fetchAll();

  // Shares for custom
  $getShares = $pdo->prepare("SELECT user_id, amount_owed FROM expense_shares WHERE expense_id=?");

  // Active members (for equal split)
  $membersStmt = $pdo->prepare("
    SELECT u.id
    FROM household_members hm
    JOIN users u ON u.id=hm.user_id
    WHERE hm.household_id=? AND hm.is_active=1
    ORDER BY u.name
  ");
  $membersStmt->execute([$household_id]);
  $member_ids = array_map('intval', $membersStmt->fetchAll(PDO::FETCH_COLUMN));

  // Pairwise dues[from][to] in pennies
  $dues = [];

  // Fair penny split
  $split_equal_pennies = function($amount_p, $ids) {
    $n = max(1, count($ids));
    $q = intdiv($amount_p, $n);
    $r = $amount_p - $q*$n;
    $res = array_fill_keys($ids, $q);
    $i=0; foreach ($ids as $uid) { if ($i<$r) $res[$uid]+=1; $i++; }
    return $res;
  };

  foreach ($expenses as $e) {
    $payer = (int)$e['payer_user_id'];
    if (!$payer) continue;
    $amount_p = (int) round(((float)$e['amount']) * 100);

    if ($e['split_mode']==='custom') {
      $getShares->execute([$e['id']]);
      foreach ($getShares as $row) {
        $uid = (int)$row['user_id'];
        $owed_p = (int) round(((float)$row['amount_owed']) * 100);
        if ($uid === $payer || $owed_p <= 0) continue;
        $dues[$uid][$payer] = ($dues[$uid][$payer] ?? 0) + $owed_p;
      }
    } else {
      $shares = $split_equal_pennies($amount_p, $member_ids);
      foreach ($shares as $uid => $owed_p) {
        if ($uid === $payer || $owed_p <= 0) continue;
        $dues[$uid][$payer] = ($dues[$uid][$payer] ?? 0) + $owed_p;
      }
    }
  }

  // Apply settlements directly to the same pair (reduce the due)
  $st2 = $pdo->prepare("SELECT from_user_id, to_user_id, amount FROM settlements WHERE household_id=? AND period_id=? ORDER BY id ASC");
  $st2->execute([$household_id, $period_id]);
  foreach ($st2 as $s) {
    $from = (int)$s['from_user_id']; $to = (int)$s['to_user_id'];
    $amt_p = (int) round(((float)$s['amount']) * 100);
    if (!isset($dues[$from][$to])) $dues[$from][$to] = 0;
    $dues[$from][$to] -= $amt_p; // can go negative (overpaid)
  }

  // Produce list; bilateral net within the pair only (A→B vs B→A)
  $out = [];
  foreach ($dues as $from => $row) {
    foreach ($row as $to => $pennies) {
      if ($pennies <= 0) continue;
      $recip = $dues[$to][$from] ?? 0;
      $net_p = $pennies - min($pennies, $recip);
      if ($net_p > 0) {
        $out[] = [
          'from'       => (int)$from,
          'to'         => (int)$to,
          'amount'     => round($net_p / 100.0, 2),
          'from_name'  => $users[(int)$from] ?? (string)$from,
          'to_name'    => $users[(int)$to] ?? (string)$to,
        ];
      }
    }
  }

  usort($out, fn($a,$b) => $b['amount'] <=> $a['amount']);
  return $out;
}
?>
