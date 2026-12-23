<?php
// Money summary per client, new work and old work together: contract value, paid, remaining, late and since when.
// Read-only: it only adds up what is already recorded (quotes' instalments, contracts, invoices, old work). Main admin only.
if (!defined('SIGMA_DATA')) { http_response_code(404); exit; }
require_once __DIR__ . '/legacy-lib.php'; require_once __DIR__ . '/qy-lib.php';

// $pay: pay_rows() for all requests; $reqs: every request (crm_all_requests); returns ['rows' => [key => row], 'late' => [items], 'T' => totals]
function fin_board($reqs, $pay, $today) {
  $cls = crm_clients(); $ctrs = array_filter(sd_contracts(), fn($c) => ($c['state'] ?? '') !== 'void');
  $invs = array_filter(inv_all(), fn($i) => !in_array($i['state'] ?? '', ['void', 'draft'], true)); $lg = lg_all();
  $ridCl = []; foreach ($cls as $cid => $c) foreach ($c['reqs'] ?? [] as $rid) $ridCl[$rid] = $cid;
  $rq = []; foreach ($reqs as $r) { $rq[$r['id']] = $r; if (!empty($r['client']) && isset($cls[$r['client']])) $ridCl[$r['id']] = $r['client']; }
  $rows = []; $late = [];
  $row = function ($key, $name, $link) use (&$rows) {
    return $rows[$key] = $rows[$key] ?? ['key' => $key, 'name' => $name, 'link' => $link, 'n' => 0, 'ln' => 0, 'nv' => 0.0, 'np' => 0.0, 'nrem' => 0.0, 'lv' => 0.0, 'lp' => 0.0, 'lrem' => 0.0, 'late' => 0.0, 'since' => '', 'lateN' => 0, 'qn' => 0, 'ret' => 0.0];
  };
  $keyOf = function ($rid) use ($ridCl, $cls, $rq, $row) {
    if (isset($ridCl[$rid])) { $cid = $ridCl[$rid]; $row('c:' . $cid, $cls[$cid]['name'], '?p=cl&c=' . $cid); return 'c:' . $cid; }
    $r = $rq[$rid] ?? []; $k = 'p:' . (($r['phone'] ?? '') ?: (($r['name'] ?? '') ?: $rid));
    $row($k, (($r['name'] ?? '') ?: 'عميل بدون اسم') . ' (بدون سجل عميل)', '?q=' . $rid); return $k;
  };
  $addLate = function ($k, $amt, $since, $what, $link, $src = 'new', $o = '') use (&$rows, &$late, $today) {
    if ($amt <= 0.009) return;
    $rows[$k]['late'] += $amt; $rows[$k]['lateN']++;
    if ($rows[$k]['since'] === '' || $since < $rows[$k]['since']) $rows[$k]['since'] = $since;
    $late[] = ['key' => $k, 'what' => $what, 'amount' => round($amt, 2), 'since' => $since, 'days' => (int)round((strtotime($today) - strtotime($since)) / 86400), 'link' => $link, 'src' => $src, 'o' => $o];
  };
  // payments not due yet, with their date, so the home screen can show what is coming (Ahmed, 16 Dec 2026)
  $next = [];
  $addNext = function ($k, $amt, $on, $what, $link, $src = 'new', $o = '') use (&$next, $today) {
    if ($amt <= 0.009 || $on === '' || $on < $today) return;
    $next[] = ['key' => $k, 'what' => $what, 'amount' => round($amt, 2), 'on' => $on, 'days' => (int)round((strtotime($on) - strtotime($today)) / 86400), 'link' => $link, 'src' => $src, 'o' => $o];
  };
  // new work, per request: value is the contract total, or the approved quote's instalments when there is no contract yet
  $byRid = [];
  foreach ($pay as $p) { $b = &$byRid[$p['id']]; $b = $b ?? ['inst' => 0.0, 'ipaid' => 0.0, 'iopen' => 0.0, 'ctr' => null, 'inv' => [], 'rows' => []];
    $b['inst'] += $p['amount']; $b['rows'][] = $p;
    if ($p['st'] === 'paid') $b['ipaid'] += $p['amount'] - (float)($p['refund']['amt'] ?? 0); else $b['iopen'] += $p['amount']; unset($b); }
  foreach ($ctrs as $c) { $b = &$byRid[$c['qid']]; $b = $b ?? ['inst' => 0.0, 'ipaid' => 0.0, 'iopen' => 0.0, 'ctr' => null, 'inv' => [], 'rows' => []]; $b['ctr'] = $c; unset($b); }
  foreach ($invs as $i) { $b = &$byRid[$i['qid'] ?? '']; $b = $b ?? ['inst' => 0.0, 'ipaid' => 0.0, 'iopen' => 0.0, 'ctr' => null, 'inv' => [], 'rows' => []]; $b['inv'][] = $i; unset($b); }
  foreach ($byRid as $rid => $b) {
    if ($rid === '') continue;
    $k = $keyOf($rid); $no = $rq[$rid]['no'] ?? strtoupper($rid);
    $ipaid = 0.0; $iopen = 0.0; foreach ($b['inv'] as $i) { $pd = inv_paid_sum($i); $ipaid += $pd; $iopen += max(0, $i['T']['total'] - $pd); }
    $value = $b['ctr'] ? (float)$b['ctr']['T']['total'] : $b['inst'];
    $paid = $b['ipaid'] + $ipaid; $open = $b['iopen'] + $iopen;
    $rows[$k]['n'] += ($b['ctr'] || $b['inst'] > 0) ? 1 : 0; $rows[$k]['nv'] += $value; $rows[$k]['np'] += $paid; $rows[$k]['nrem'] += max($value - $paid, $open, 0);
    foreach ($b['rows'] as $p) if ($p['st'] === 'late') $addLate($k, $p['amount'], $p['due'], 'دفعة «' . $p['label'] . '» · طلب ' . $no, '?p=pay&f=late');
      elseif (in_array($p['st'], ['soon', 'later'], true)) $addNext($k, $p['amount'], $p['due'], 'دفعة «' . $p['label'] . '» · طلب ' . $no, '?p=pay&f=open');
    foreach ($b['inv'] as $i) if (inv_is_late($i, $today)) $addLate($k, $i['T']['total'] - inv_paid_sum($i), $i['due'], 'فاتورة ' . ($i['no'] ?: 'بدون رقم') . ' · ' . inv_plabel($i['month']), '?p=inv&i=' . $i['id'], 'new', 'ni:' . $i['id']);
      elseif (in_array($i['state'] ?? '', ['issued', 'part'], true)) $addNext($k, $i['T']['total'] - inv_paid_sum($i), (string)($i['due'] ?? ''), 'فاتورة ' . ($i['no'] ?: 'بدون رقم') . ' · ' . inv_plabel($i['month']), '?p=inv&i=' . $i['id'], 'new', 'ni:' . $i['id']);
  }
  // Qoyod invoices: an invoice is due one month after its date, its quality-of-work retention one year after it (Ahmed, 16 Dec 2026)
  $qy = function_exists('qy_all') ? qy_all() : ['inv' => [], 'cus' => []]; $qyC = function_exists('qy_cids') ? qy_cids($qy) : [];
  $qyNo = []; $qySc = []; foreach ((array)($qy['ctr'] ?? []) as $c) foreach ($c['refs'] ?? [] as $r) { $qyNo[$r] = ' · عقد ' . $c['no']; if (!empty($c['sc'])) $qySc[$r] = 1; }
  foreach ($qy['inv'] as $i) {
    if (!empty($i['draft']) || isset($qySc[$i['ref']])) continue; // a site contract's invoice is counted once, with its contract above
    if (!empty($i['rtn'])) { $cid = $qy['cus'][$i['code']]['cid'] ?? ''; if (isset($cls[$cid])) { $k = 'c:' . $cid; $row($k, $cls[$cid]['name'], '?p=cl&c=' . $cid); $rows[$k]['docs'] = ($rows[$k]['docs'] ?? 0) + 1; } continue; } // returned: no money, the client still listed
    $cno = $qyNo[$i['ref']] ?? ''; $cid = $qy['cus'][$i['code']]['cid'] ?? ''; if (!isset($cls[$cid])) continue; $fq = !empty($i['hand']) ? 'فاتورة ' : 'فاتورة قيود '; // typed on the site, not from Qoyod
    $k = 'c:' . $cid; $row($k, $cls[$cid]['name'], '?p=cl&c=' . $cid);
    $rows[$k]['qn']++; $rows[$k]['lv'] += $i['total']; $rows[$k]['lp'] += $i['paid']; $rows[$k]['lrem'] += $i['due'] + $i['ret']; $rows[$k]['ret'] += $i['ret'];
    if ($i['due'] > 0.009 && $i['due_on'] < $today) $addLate($k, $i['due'], $i['due_on'], $fq . $i['ref'] . $cno . ($i['desc'] !== '' ? ' · ' . mb_substr($i['desc'], 0, 40) : ''), '?p=lg&c=' . $cid . '#qy', 'old', 'qy:inv:' . $i['ref']);
    if ($i['ret'] > 0.009 && $i['ret_on'] < $today) $addLate($k, $i['ret'], $i['ret_on'], 'حجز جودة أعمال · ' . $fq . $i['ref'] . $cno, '?p=lg&c=' . $cid . '#qy', 'old', 'qy:inv:' . $i['ref']);
    $addNext($k, $i['due'], $i['due_on'], $fq . $i['ref'] . $cno, '?p=lg&c=' . $cid . '#qy', 'old', 'qy:inv:' . $i['ref']);
    $addNext($k, $i['ret'], $i['ret_on'], 'حجز جودة أعمال · ' . $fq . $i['ref'] . $cno, '?p=lg&c=' . $cid . '#qy', 'old', 'qy:inv:' . $i['ref']);
  }
  foreach ((array)($qy['crn'] ?? []) as $c) { if (!empty($c['rtn'])) continue; $cid = $qy['cus'][$c['code'] ?? '']['cid'] ?? ''; if (!isset($cls[$cid])) continue; // a credit note with no invoice of the same total
    $k = 'c:' . $cid; $row($k, $cls[$cid]['name'], '?p=cl&c=' . $cid); $rows[$k]['lv'] -= (float)($c['total'] ?? 0); $rows[$k]['lp'] -= (float)($c['total'] ?? 0) - (float)($c['due'] ?? 0); $rows[$k]['lrem'] -= (float)($c['due'] ?? 0); }
  // typed-in contracts: no due dates were recorded, so what is left on a contract whose period has ended counts as late from its end date.
  // A client whose old work came from Qoyod takes its money from the Qoyod invoices only, so nothing is counted twice.
  foreach ($lg['ctr'] as $c) {
    if (!isset($cls[$c['cid']]) || isset($qyC[$c['cid']])) continue; $k = 'c:' . $c['cid']; $row($k, $cls[$c['cid']]['name'], '?p=cl&c=' . $c['cid']);
    $left = max(0, $c['total'] - lg_paid($lg, $c['id']));
    $rows[$k]['ln']++; $rows[$k]['lv'] += $c['total']; $rows[$k]['lrem'] += $left;
    if (($c['to'] ?? '') !== '' && $c['to'] < $today) $addLate($k, $left, $c['to'], 'عقد ' . ($c['no'] !== '' ? $c['no'] : mb_substr($c['eq'], 0, 30)) . ' · انتهت مدته', '?p=lg&c=' . $c['cid'], 'old');
  }
  foreach ($lg['pay'] as $p) if (isset($cls[$p['cid']]) && !isset($qyC[$p['cid']])) { $k = 'c:' . $p['cid']; $row($k, $cls[$p['cid']]['name'], '?p=cl&c=' . $p['cid']); $rows[$k]['lp'] += $p['amount']; }
  foreach ($rows as $k => &$r) { $cc = str_starts_with($k, 'c:') ? ($cls[substr($k, 2)] ?? []) : []; $r['cr'] = (string)($cc['cr'] ?? ''); $r['vat'] = (string)($cc['vat'] ?? ''); } unset($r);
  $T = ['value' => 0.0, 'paid' => 0.0, 'rem' => 0.0, 'late' => 0.0, 'lateC' => 0, 'n' => 0, 'ret' => 0.0];
  foreach ($rows as $k => &$r) {
    $r['value'] = $r['nv'] + $r['lv']; $r['paid'] = $r['np'] + $r['lp']; $r['rem'] = $r['nrem'] + $r['lrem'];
    $r['days'] = $r['since'] !== '' ? (int)round((strtotime($today) - strtotime($r['since'])) / 86400) : 0;
    $T['value'] += $r['value']; $T['paid'] += $r['paid']; $T['rem'] += $r['rem']; $T['late'] += $r['late']; $T['lateC'] += $r['late'] > 0 ? 1 : 0; $T['n'] += $r['n'] + $r['ln'] + $r['qn']; $T['ret'] += $r['ret'];
  } unset($r);
  // dated money in (col) and dated billing (bill), so the home dashboard can filter collections by client and by period (Ahmed, 20 Dec 2026).
  // Read-only: built from the same records as the totals above, nothing is written.
  $col = []; $bill = [];
  $c1 = function (&$L, $k, $d, $a, $w, $t = '', $u = '', $src = '') { $d = substr((string)$d, 0, 10); if ($a == 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) return; $L[] = ['key' => $k, 'd' => $d, 'a' => round((float)$a, 2), 'w' => $w, 't' => $t, 'u' => $u, 'src' => $src]; };
  foreach ($byRid as $rid => $b) { if ($rid === '') continue; $k = $keyOf($rid); $no = $rq[$rid]['no'] ?? strtoupper($rid);
    foreach ($b['rows'] as $p) if ($p['st'] === 'paid') $c1($col, $k, $p['paid'], $p['amount'] - (float)($p['refund']['amt'] ?? 0), 'دفعة «' . $p['label'] . '» · طلب ' . $no, 'pay', '?p=pay&f=paid');
    foreach ($b['inv'] as $i) { foreach ($i['pays'] ?? [] as $p) $c1($col, $k, $p['date'] ?? '', $p['amount'] ?? 0, 'سداد فاتورة ' . ($i['no'] ?: ''), 'pay', '?p=inv&i=' . $i['id'], 'ni:' . $i['id']); foreach ($i['refunds'] ?? [] as $p) $c1($col, $k, $p['date'] ?? '', -(float)($p['amount'] ?? 0), 'استرداد فاتورة ' . ($i['no'] ?: ''), 'ref', '?p=inv&i=' . $i['id'], 'ni:' . $i['id']);
      $c1($bill, $k, $i['issued_at'] ?? ($i['at'] ?? ''), $i['T']['total'], 'فاتورة ' . ($i['no'] ?: '') . ' · ' . inv_plabel($i['month']), 'inv', '?p=inv&i=' . $i['id'], 'ni:' . $i['id']); }
    if ($b['ctr']) $c1($bill, $k, $b['ctr']['at'] ?? '', $b['ctr']['T']['total'], 'عقد ' . $b['ctr']['no'], 'ctr', '?p=ctr&c=' . $b['ctr']['id']);
    elseif ($b['inst'] > 0) foreach ($b['rows'] as $p) $c1($bill, $k, $p['due'] !== '' ? $p['due'] : ($rq[$rid]['ts'] ?? ''), $p['amount'], 'دفعة «' . $p['label'] . '» · طلب ' . $no, 'inst', '?q=' . $rid . '#pay'); }
  foreach ($qy['inv'] as $i) { if (!empty($i['draft'])) continue; $cid = $qy['cus'][$i['code']]['cid'] ?? ''; if (!isset($cls[$cid])) continue; $c1($bill, 'c:' . $cid, $i['date'], $i['total'], 'فاتورة ' . $i['ref'] . ($qyNo[$i['ref']] ?? ''), 'inv', '?p=lg&qe=inv:' . rawurlencode($i['ref']) . '#qed', 'qy:inv:' . $i['ref']); }
  foreach ((array)($qy['crn'] ?? []) as $r) { $cid = $qy['cus'][$r['code'] ?? '']['cid'] ?? ''; if (!isset($cls[$cid])) continue; $c1($bill, 'c:' . $cid, $r['date'], -(float)$r['total'], 'إشعار دائن ' . $r['ref'], 'crn', '?p=lg&qe=crn:' . rawurlencode($r['ref']) . '#qed', 'qy:crn:' . $r['ref']); }
  foreach ((array)($qy['rcpt'] ?? []) as $r) { $cid = $qy['cus'][$r['code'] ?? '']['cid'] ?? ''; if (!isset($cls[$cid]) || !isset($rows['c:' . $cid])) continue; $c1($col, 'c:' . $cid, $r['date'], $r['amount'], 'سند قبض ' . $r['ref'], 'rcpt', '?p=lg&qe=rcpt:' . rawurlencode($r['ref']) . '#qed', 'qy:rcpt:' . $r['ref']); }
  foreach ($lg['ctr'] as $c) if (isset($cls[$c['cid']]) && !isset($qyC[$c['cid']])) $c1($bill, 'c:' . $c['cid'], ($c['from'] ?? '') ?: ($c['at'] ?? ''), $c['total'], 'عقد ' . (($c['no'] ?? '') !== '' ? $c['no'] : mb_substr($c['eq'] ?? '', 0, 30)), 'ctr', '?p=lg&c=' . $c['cid'] . '&lc=' . $c['id'] . '#edc', 'lg:ctr:' . $c['id']);
  foreach ($lg['pay'] as $p) if (isset($cls[$p['cid']]) && !isset($qyC[$p['cid']])) $c1($col, 'c:' . $p['cid'], $p['date'] ?? '', $p['amount'], 'دفعة' . (($p['ref'] ?? '') !== '' ? ' ' . $p['ref'] : ''), 'pay', '?p=lg&c=' . $p['cid'] . '&lp=' . $p['id'] . '#edp', 'lg:pay:' . $p['id']);
  usort($col, fn($x, $y) => strcmp($y['d'], $x['d'])); usort($bill, fn($x, $y) => strcmp($y['d'], $x['d']));
  $rows = array_filter($rows, fn($r) => $r['value'] > 0 || $r['paid'] > 0 || !empty($r['docs']));
  uasort($rows, fn($a, $b) => [$b['days'], $b['rem'], $a['name']] <=> [$a['days'], $a['rem'], $b['name']]);
  usort($late, fn($a, $b) => $b['days'] <=> $a['days']);
  usort($next, fn($a, $b) => [$a['on'], -$a['amount']] <=> [$b['on'], -$b['amount']]);
  $T['n30'] = 0.0; foreach ($next as $x) if ($x['days'] <= 30) $T['n30'] += $x['amount'];
  return ['rows' => $rows, 'late' => $late, 'next' => $next, 'T' => $T, 'col' => $col, 'bill' => $bill];
}
