<?php
// Contract numbers for Qoyod invoices (Ahmed, 16 Dec 2026: «اعطيها ارقام عقود فاوجد طريقه افضل من القديم والجديد» and «اقتراح وأنا أأكد»).
// The admin page proposes contracts per client from the project name or contract number in each invoice's description;
// the main admin reviews, moves invoices, renames and confirms. Only then are numbers given. Invoice records are never changed:
// the contracts live under qoyod.json['ctr'] as {id, no, code, name, refs[], at, by, hist[]}. Numbers come from the same
// SC-YYYY-NNNN series as system contracts and are never reused, even when a contract ends up empty.
if (!defined('SIGMA_DATA')) exit;
require_once __DIR__ . '/qy-lib.php';

const QC_STOP = ['خلال', 'من', 'شهر', 'فاتوره', 'التابع', 'التابعه', 'بوكلين', 'شركه', 'عقد', 'بمنطقه', 'بمدينه', 'في', 'الي', 'الى', 'بمشروع', 'لمشروع', 'مشروع', 'للمشروع', 'رقم', 'جاري', 'ختامي', 'مستخلص', 'اعمال', 'لاعمال', 'تاريخ', 'يوم', 'ايام', 'ايجار', 'تاجير', 'معدات'];
const QC_ST = ['late' => ['متأخر', 'dg'], 'run' => ['شغّال', 'ok'], 'done' => ['منتهي', 'plain']];
const QC_WHY = ['tok' => 'رقم العقد في الوصف', 'name' => 'اسم المشروع في الوصف', 'near' => 'وصف قريب من فواتير العقد', 'one' => 'العميل له مشروع واحد', 'gen' => 'من غير اسم مشروع', 'kept' => 'متأكد منك'];

function qc_norm($s) {
  $s = mb_strtolower(trim((string)$s));
  $s = strtr($s, ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ى' => 'ي', 'ـ' => '', 'ة' => 'ه']);
  $s = preg_replace('/[^\p{L}\p{N}\s\-]+/u', ' ', $s);
  return trim(preg_replace('/\s+/u', ' ', $s));
}
function qc_words($s) { return array_values(array_unique(array_filter(explode(' ', qc_norm($s)), fn($w) => mb_strlen($w) > 1 && !in_array($w, QC_STOP, true) && !preg_match('/^\d+$/', $w)))); }

// [contract number token, project phrase as written] from one description
function qc_hint($desc) {
  $d = ' ' . preg_replace('/\s+/u', ' ', (string)$desc) . ' ';
  $tok = preg_match('/(?<![A-Z0-9])([A-Z]{2,}(?:-[A-Z0-9]+){2,})(?![A-Z0-9])/', $d, $m) ? $m[1] : '';
  $ph = '';
  if (preg_match_all('/\s(?:ب|ل|لل)?مشروع\s+(.+?)(?=\s(?:خلال|من|شهر|فاتوره|فاتورة|التابع|التابعه|التابعة|بوكلين|شركة|شركه|عقد|بمنطقة|بمنطقه|بمدينة|بمدينه|في|الي|إلى|الى|بمشروع|لمشروع|مشروع)\s|\s*[\(\)\-–,،.\/]|\s*$)/u', $d, $mm)) {
    $ph = trim(end($mm[1]));
    $w = explode(' ', $ph); if (count($w) > 9) $ph = implode(" ", array_slice($w, 0, 9));
  }
  return [$tok, $ph];
}

// Proposal for every invoice that has no confirmed contract yet. Confirmed contracts stay as they are.
// Returns [groups => [gid => {gid, code, name, refs[], why[ref], tok, first, saved}], refOf => [ref => gid]]
function qc_propose($d) {
  $saved = (array)($d['ctr'] ?? []); $refOf = []; $G = [];
  foreach ($saved as $id => $c) { if (empty($c['refs'])) continue; $G[$id] = ['gid' => $id, 'code' => $c['code'], 'name' => $c['name'], 'refs' => [], 'why' => [], 'tok' => '', 'saved' => true, 'no' => $c['no']];
    foreach ($c['refs'] as $r) if (isset($d['inv'][$r])) { $G[$id]['refs'][] = $r; $G[$id]['why'][$r] = 'kept'; $refOf[$r] = $id; } }
  $byCode = []; foreach ($d['inv'] as $ref => $i) if (!isset($refOf[$ref])) $byCode[$i['code']][] = $ref;
  foreach ($byCode as $code => $refs) {
    usort($refs, fn($a, $b) => strcmp($d['inv'][$a]['date'] . $a, $d['inv'][$b]['date'] . $b));
    $grp = []; $left = [];
    foreach ($refs as $r) { [$tok, $ph] = qc_hint($d['inv'][$r]['desc']);
      $key = $tok !== '' ? 'T:' . $tok : ($ph !== '' && qc_words($ph) ? 'N:' . implode(' ', qc_words($ph)) : '');
      if ($key === '') { $left[] = $r; continue; }
      $grp[$key] = $grp[$key] ?? ['tok' => $tok, 'names' => [], 'refs' => [], 'why' => []];
      if ($ph !== '') $grp[$key]['names'][$ph] = ($grp[$key]['names'][$ph] ?? 0) + 1;
      $grp[$key]['refs'][] = $r; $grp[$key]['why'][$r] = $tok !== '' ? 'tok' : 'name'; }
    // a name whose words all sit inside a longer name of the same client is the same project («القادسية 4» and «القادسية 4 تبوك»)
    $keys = array_keys($grp); usort($keys, fn($a, $b) => count(explode(' ', $a)) - count(explode(' ', $b)));
    foreach ($keys as $k) { if ($k[0] !== 'N' || !isset($grp[$k])) continue; $wk = explode(' ', substr($k, 2));
      foreach ($grp as $k2 => $g2) if ($k2 !== $k && $k2[0] === 'N' && !array_diff($wk, explode(' ', substr($k2, 2)))) {
        $grp[$k2]['refs'] = array_merge($grp[$k2]['refs'], $grp[$k]['refs']); $grp[$k2]['why'] += $grp[$k]['why'];
        foreach ($grp[$k]['names'] as $n => $c) $grp[$k2]['names'][$n] = ($grp[$k2]['names'][$n] ?? 0) + $c; unset($grp[$k]); break; } }
    // an invoice with no project name joins the contract whose descriptions share most words with it (3 or more, and a clear winner)
    $gw = []; foreach ($grp as $k => $g) { $w = []; foreach ($g['refs'] as $r) $w = array_merge($w, qc_words($d['inv'][$r]['desc'])); $gw[$k] = array_unique($w); }
    $rest = [];
    foreach ($left as $r) { $w = qc_words($d['inv'][$r]['desc']); $sc = []; foreach ($gw as $k => $x) $sc[$k] = count(array_intersect($w, $x)); arsort($sc);
      $top = array_slice($sc, 0, 2, true); $k1 = array_key_first($top); $v = array_values($top);
      if ($k1 !== null && $v[0] >= 3 && (count($v) < 2 || $v[0] > $v[1])) { $grp[$k1]['refs'][] = $r; $grp[$k1]['why'][$r] = 'near'; } else $rest[] = $r; }
    $named = array_keys($grp);
    if (count($named) === 1) foreach ($rest as $r) { $grp[$named[0]]['refs'][] = $r; $grp[$named[0]]['why'][$r] = 'one'; }
    elseif ($rest) { $grp['G:'] = ['tok' => '', 'names' => [], 'refs' => $rest, 'why' => array_fill_keys($rest, 'gen')]; }
    foreach ($grp as $k => $g) {
      arsort($g['names']); $nm = array_key_first($g['names']) ?? '';
      $name = $g['tok'] !== '' ? 'عقد ' . $g['tok'] . ($nm !== '' ? ' · ' . $nm : '') : ($nm !== '' ? 'مشروع ' . $nm : 'شغل متنوع');
      $gid = 'p' . substr(md5($code . '|' . $k), 0, 9);
      usort($g['refs'], fn($a, $b) => strcmp($d['inv'][$a]['date'] . $a, $d['inv'][$b]['date'] . $b));
      $G[$gid] = ['gid' => $gid, 'code' => $code, 'name' => mb_substr($name, 0, 120), 'refs' => $g['refs'], 'why' => $g['why'], 'tok' => $g['tok'], 'saved' => false, 'no' => ''];
      foreach ($g['refs'] as $r) $refOf[$r] = $gid;
    }
  }
  foreach ($G as &$g) { $g['first'] = $g['refs'] ? min(array_map(fn($r) => $d['inv'][$r]['date'], $g['refs'])) : ''; } unset($g);
  uasort($G, fn($a, $b) => strcmp(($d['cus'][$a['code']]['name'] ?? $a['code']) . $a['first'], ($d['cus'][$b['code']]['name'] ?? $b['code']) . $b['first']));
  return ['groups' => $G, 'refOf' => $refOf];
}

// Every SC number in use anywhere: system contracts, deleted ones, and Qoyod contracts (empty ones included)
function qc_used_nos() {
  $u = []; foreach (sigma_json('contracts.json') + sigma_json('contracts-deleted.json') as $c) if (!empty($c['no'])) $u[$c['no']] = 1;
  foreach ((array)(qy_all()['ctr'] ?? []) as $c) if (!empty($c['no'])) $u[$c['no']] = 1;
  return $u;
}
function qc_next_no($year, &$used) {
  $n = 0; foreach ($used as $no => $_) if (preg_match('/^SC-' . $year . '-(\d+)$/', $no, $m)) $n = max($n, (int)$m[1]);
  $no = 'SC-' . $year . '-' . str_pad((string)($n + 1), 4, '0', STR_PAD_LEFT); $used[$no] = 1; return $no;
}

// Money and state of one set of invoices (drafts count only as activity)
function qc_money($d, $refs, $today) {
  $o = ['n' => 0, 'total' => 0.0, 'paid' => 0.0, 'rem' => 0.0, 'ret' => 0.0, 'late' => 0.0, 'last' => '', 'drafts' => 0];
  foreach ($refs as $r) { $i = $d['inv'][$r] ?? null; if (!$i) continue; $o['last'] = max($o['last'], $i['date']);
    if (!empty($i['draft'])) { $o['drafts']++; continue; }
    $o['n']++; $o['total'] += $i['total']; $o['paid'] += $i['paid']; $o['rem'] += $i['due'] + $i['ret']; $o['ret'] += $i['ret'];
    if ($i['due'] > 0.009 && $i['due_on'] < $today) $o['late'] += $i['due'];
    if ($i['ret'] > 0.009 && $i['ret_on'] < $today) $o['late'] += $i['ret']; }
  $recent = $o['last'] !== '' && $o['last'] >= date('Y-m-d', strtotime($today . ' -45 days'));
  $o['st'] = $o['late'] > 0.009 ? 'late' : ($o['rem'] > 0.009 || $recent || $o['drafts'] ? 'run' : 'done');
  return $o;
}

// Confirm (first time) or change the grouping. $assign = [ref => target], target is a group id from the page or 'new:<gid>' for
// "its own contract". $names = [gid => name]. Returns [d, '', changed contract numbers, page group => contract id] or [null, error].
function qc_save($d, $assign, $names, $who, $why, $today) {
  $P = qc_propose($d); $G = $P['groups']; $first = empty($d['ctr']);
  if (!$first && mb_strlen(trim($why)) < 3) return [null, 'اكتب سبب التعديل (3 حروف على الأقل).'];
  // where each invoice goes: a page group (saved or proposed) of the same client, or a new contract of its own
  $to = []; foreach ($P['refOf'] as $ref => $gid) { $t = (string)($assign[$ref] ?? $gid);
    if (str_starts_with($t, 'new:')) { $to[$ref] = 'n' . substr(md5($ref), 0, 9); continue; }
    if (!isset($G[$t]) || $G[$t]['code'] !== $d['inv'][$ref]['code']) return [null, 'الفاتورة ' . $ref . ' يجب أن تبقى في عقد للعميل نفسه.'];
    $to[$ref] = $t; }
  $by = []; foreach ($to as $ref => $t) $by[$t][] = $ref;
  $used = qc_used_nos(); $now = date('c'); $ctr = (array)($d['ctr'] ?? []); $done = []; $gmap = [];
  // new contracts get numbers in date order, so earlier work has the smaller number
  $order = array_keys($by); usort($order, fn($a, $b) => strcmp(min(array_map(fn($r) => $d['inv'][$r]['date'], $by[$a])) . $a, min(array_map(fn($r) => $d['inv'][$r]['date'], $by[$b])) . $b));
  foreach ($order as $t) { $refs = $by[$t]; usort($refs, fn($a, $b) => strcmp($d['inv'][$a]['date'] . $a, $d['inv'][$b]['date'] . $b));
    $nm = sigma_clean($names[$t] ?? ($G[$t]['name'] ?? ''), 120); if ($nm === '') $nm = $G[$t]['name'] ?? ('فاتورة ' . $refs[0]);
    if (isset($ctr[$t])) { $gmap[$t] = $t; $old = ['name' => $ctr[$t]['name'], 'refs' => $ctr[$t]['refs']];
      if ($old['name'] !== $nm || $old['refs'] !== $refs) { $ctr[$t]['hist'][] = ['at' => $now, 'by' => $who, 'why' => $why, 'old' => $old]; $ctr[$t]['name'] = $nm; $ctr[$t]['refs'] = $refs; $ctr[$t]['upd'] = $now; $done[] = $ctr[$t]['no']; }
      continue; }
    $id = 'c' . substr(md5($t . $now), 0, 9); $code = $d['inv'][$refs[0]]['code'];
    $ctr[$id] = ['id' => $id, 'no' => qc_next_no(substr($d['inv'][$refs[0]]['date'], 0, 4), $used), 'code' => $code, 'name' => $nm, 'refs' => $refs, 'at' => $now, 'by' => $who, 'why' => $first ? 'تأكيد اقتراح أرقام العقود' : $why, 'hist' => []];
    $done[] = $ctr[$id]['no']; $gmap[$t] = $id; }
  // a saved contract whose invoices all moved away keeps its number, empty, so the number is never given again
  $kept = array_flip(array_values($gmap));
  foreach ($ctr as $id => &$c) if (!isset($kept[$id]) && !empty($c['refs'])) { $c['hist'][] = ['at' => $now, 'by' => $who, 'why' => $why, 'old' => ['name' => $c['name'], 'refs' => $c['refs']]]; $c['refs'] = []; $c['upd'] = $now; $done[] = $c['no']; } unset($c);
  $d['ctr'] = $ctr;
  return [$d, '', $done, $gmap];
}

// ref => contract record, for the pages that show an invoice's contract number
function qc_of($d) { $o = []; foreach ((array)($d['ctr'] ?? []) as $c) foreach ($c['refs'] as $r) $o[$r] = $c; return $o; }
