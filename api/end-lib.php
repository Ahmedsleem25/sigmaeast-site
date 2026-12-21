<?php
// Ending a signed contract over a dispute (Ahmed, 21 Dec 2026: «اليه الالغاء لو حدث اي خلاف في العقد»).
// Nothing recorded is deleted: the contract keeps its invoices, instalments and handover records, machines stay with the client
// until a return record is made (or are marked held when the client refuses), and a legal file opens on the client at «إنذار».
if (!defined('SIGMA_DATA')) exit;

// the CRM client of a contract's request, or ''
function end_client_of($c) {
  $id = $c['qid'] ?? ''; $cl = crm_req_meta()[$id]['client'] ?? '';
  if ($cl === '') foreach (crm_all_requests() as $r) if (($r['id'] ?? '') === $id && !empty($r['client'])) { $cl = $r['client']; break; }
  return isset(crm_clients()[$cl]) ? $cl : '';
}
// what is settled on ending at $date: machines still out, money due by that date and after it, damage notes from return records
function end_summary($c, $date) {
  $mach = [];
  foreach (($c['eqs'] ?: [['eq' => '', 'name' => 'كل المعدات']]) as $r) {
    $k = $r['eq']; $open = ho_open_out($c, $k); $back = null;
    if (!$open) foreach (ho_list($c) as $h) if ($h['eq'] === $k && $h['dir'] === 'in') $back = $h;
    $mach[] = ['eq' => $k, 'name' => $r['name'] ?? '', 'out' => $open ? $open['date'] : '', 'back' => $back ? $back['date'] : '', 'held' => !empty($c['end']['held'][$k]), 'issues' => $back['issues'] ?? []];
  }
  $q = sigma_json('quotes.json')[$c['qid']] ?? null; $tot = $q ? qs_totals($q)['total'] : (float)$c['T']['total']; $inst = ['due' => [], 'later' => [], 'nodate' => []];
  foreach (($q['inst'] ?? $c['q']['inst'] ?? []) as $p) if (empty($p['paid'])) {
    $row = ['label' => $p[0], 'amt' => round($tot * $p[1] / 100, 2), 'due' => $p['due'] ?? ''];
    $inst[$row['due'] === '' ? 'nodate' : ($row['due'] <= $date ? 'due' : 'later')][] = $row;
  }
  $invs = [];
  foreach (inv_of_contract($c['id']) as $i) if (in_array($i['state'], ['issued', 'part'], true)) {
    $rem = round((float)($i['T']['total'] ?? 0) - inv_paid_sum($i), 2); if ($rem > 0.009) $invs[] = ['no' => $i['no'], 'id' => $i['id'], 'rem' => $rem, 'due' => $i['due']];
  }
  $sum = fn($a) => round(array_sum(array_column($a, 'amt')), 2);
  return ['mach' => $mach, 'inst' => $inst, 'invs' => $invs, 'due_total' => round($sum($inst['due']) + array_sum(array_column($invs, 'rem')), 2), 'later_total' => $sum($inst['later']) + $sum($inst['nodate'])];
}
