<?php
function suggest_settlements($balances, $id_to_name) {
  $creditors = []; $debtors = [];
  foreach ($balances as $uid=>$val) {
    $p = (int) round($val * 100);
    if ($p > 0) $creditors[$uid] = $p;
    elseif ($p < 0) $debtors[$uid] = -$p;
  }
  $transfers = [];
  while (!empty($creditors) && !empty($debtors)) {
    arsort($creditors); arsort($debtors);
    $c_uid = array_key_first($creditors);
    $d_uid = array_key_first($debtors);
    $pay = min($creditors[$c_uid], $debtors[$d_uid]);
    if ($pay <= 0) break;
    $transfers[] = [
      'from' => $d_uid,
      'to' => $c_uid,
      'amount' => $pay / 100.0,
      'from_name' => $id_to_name[$d_uid] ?? (string)$d_uid,
      'to_name' => $id_to_name[$c_uid] ?? (string)$c_uid
    ];
    $creditors[$c_uid] -= $pay;
    $debtors[$d_uid] -= $pay;
    if ($creditors[$c_uid] <= 0) unset($creditors[$c_uid]);
    if ($debtors[$d_uid] <= 0) unset($debtors[$d_uid]);
  }
  return $transfers;
}
?>
