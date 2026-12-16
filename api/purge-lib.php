<?php
// Deleting a test contract or quote with everything that came from it (addition of 16 Dec 2026, Ahmed: «ويتم مسح اي شي ترتب عليه»).
// pg_plan() lists what will go, so the delete box can show it before anything happens; pg_run() removes exactly that list.
// What goes with a request: its rows in requests.jsonl, its quote draft, issued versions (so the verify page no longer finds it),
// acceptance state, status history, follow-ups and owner links, equipment bookings, timesheet rows booked on it, and unpaid invoices.
// The client goes too, unless it still has another request, an old-work entry, or is shown in «شركاء النجاح».
// Nothing is deleted when money is recorded: a paid invoice or a paid quote instalment stops the whole delete.
// A full copy of everything removed is kept in deleted.json (closed to the web), so numbers are never reused and nothing is lost by mistake.
if (!defined('SIGMA_DATA')) exit;

// $kind 'c' (contract $id) or 'q' (request/quote $id). Returns the list, or ['err' => reason] when it can't be deleted.
function pg_plan($kind, $id) {
  $cs = sd_contracts();
  if ($kind === 'c') { $c = $cs[$id] ?? null; if (!$c) return ['err' => 'العقد غير موجود.']; $rid = $c['qid']; $cids = [$id]; }
  else {
    $rid = $id; $c = null; $cids = [];
    $on = array_values(array_filter($cs, fn($x) => $x['qid'] === $rid));
    if ($on) return ['err' => 'عرض السعر ده عليه ' . (count($on) > 1 ? 'عقود' : 'عقد') . ' (' . implode('، ', array_column($on, 'no')) . '). احذف العقد من صفحته، والعرض يتحذف معاه.'];
  }
  // the request goes only when no other contract still uses its quote
  $others = array_values(array_filter($cs, fn($x) => $x['qid'] === $rid && $x['id'] !== ($c['id'] ?? '')));
  $withReq = !$others;
  $p = ['kind' => $kind, 'id' => $id, 'rid' => $rid, 'cids' => $cids, 'withReq' => $withReq, 'others' => array_column($others, 'no'),
        'rows' => 0, 'rno' => '', 'rname' => '', 'quote' => false, 'vers' => [], 'inv' => [], 'ts' => [], 'bk' => [], 'ho' => $c ? count(ho_list($c)) : 0,
        'client' => null, 'clientKeep' => ''];
  $meta = crm_req_meta(); $reqs = crm_all_requests();
  if ($withReq) {
    foreach ($reqs as $r) if (($r['id'] ?? '') === $rid) { $p['rows']++; $p['rno'] = $r['no'] ?? $rid; $p['rname'] = ($r['cname'] ?? '') !== '' ? $r['cname'] : ($r['name'] ?? ''); }
    $p['quote'] = isset(sigma_json('quotes.json')[$rid]);
    $p['vers'] = array_map(fn($v) => ($v['req']['no'] ?? '') . ' نسخة ' . ($v['v'] ?? ''), sd_versions($rid));
    if (!$p['rows'] && !$p['quote'] && !$p['vers'] && $kind === 'q') return ['err' => 'الطلب غير موجود.'];
  }
  // money recorded anywhere stops it
  $IA = inv_all(); $paid = [];
  foreach ($IA as $iid => $i) {
    $mine = in_array($i['cid'] ?? '', $cids, true) || ($withReq && ($i['qid'] ?? '') === $rid && $rid !== '');
    if (!$mine) continue;
    if (inv_paid_sum($i) > 0) $paid[] = $i['no'] ?: $i['month']; else $p['inv'][$iid] = $i['no'] ?: $i['month'];
  }
  if ($paid) return ['err' => 'عليه فواتير مسجل فيها دفعات (' . implode('، ', $paid) . ')، فما ينفعش يتحذف. ' . ($kind === 'c' ? 'ألغِ العقد بدل الحذف.' : '')];
  if ($withReq) foreach (sigma_json('quotes.json')[$rid]['inst'] ?? [] as $in) if (!empty($in['paid'])) return ['err' => 'عرض السعر عليه دفعة مسجلة كمدفوعة، فما ينفعش يتحذف.'];
  foreach (ts_all() as $tid => $t) if (in_array($t['ctr'] ?? '', $cids, true) || ($withReq && ($t['qid'] ?? '') === $rid && $rid !== '')) $p['ts'][] = $tid;
  if ($withReq) foreach (fl_bookings() as $bid => $b) if (($b['qid'] ?? '') === $rid && $rid !== '') $p['bk'][] = $bid;
  // the client
  if ($withReq) {
    $cls = crm_clients(); $clid = $meta[$rid]['client'] ?? '';
    if ($clid === '' || !isset($cls[$clid])) foreach ($cls as $k => $cl) if (in_array($rid, $cl['reqs'] ?? [], true)) { $clid = $k; break; }
    if ($clid !== '' && isset($cls[$clid])) {
      $cl = $cls[$clid]; $p['client'] = ['id' => $clid, 'name' => $cl['name'] ?? ''];
      $more = array_unique(array_column(array_filter($reqs, fn($r) => ($r['id'] ?? '') !== $rid && (($r['client'] ?? '') === $clid || in_array($r['id'] ?? '', $cl['reqs'] ?? [], true))), 'id'));
      $lg = function_exists('lg_all') ? lg_sum(lg_all(), $clid) : ['n' => 0, 'np' => 0];
      $pt = function_exists('pt_get') ? pt_get($clid) : ['on' => false];
      if ($more) $p['clientKeep'] = 'له ' . count($more) . ' طلب تاني';
      elseif (($lg['n'] ?? 0) + ($lg['np'] ?? 0) > 0) $p['clientKeep'] = 'له عقود أو دفعات مُدخلة يدوياً';
      elseif (!empty($pt['on'])) $p['clientKeep'] = 'ظاهر في شركاء النجاح على الموقع';
    }
  }
  return $p;
}

// the list as short lines for the delete box
function pg_lines($p) {
  $L = [];
  if ($p['kind'] === 'c') $L[] = 'العقد نفسه، ورابطه عند العميل، وظهوره في صفحة التحقق' . ($p['ho'] ? '، و' . $p['ho'] . ' محضر استلام وتسليم' : '');
  if ($p['withReq']) {
    if ($p['rows']) $L[] = 'طلب العميل ' . $p['rno'] . ($p['rname'] !== '' ? ' (' . $p['rname'] . ')' : '') . ' وسجل حالته ومتابعاته';
    if ($p['quote'] || $p['vers']) $L[] = 'عرض السعر' . ($p['vers'] ? ' بكل نسخه (' . count($p['vers']) . ')، وظهوره في صفحة التحقق' : ' (مسودة)');
    if ($p['bk']) $L[] = count($p['bk']) . ' حجز معدات على العرض';
  } else $L[] = 'الطلب وعرض السعر يفضلوا، لأن عليهم عقد تاني: ' . implode('، ', $p['others']);
  if ($p['inv']) $L[] = count($p['inv']) . ' فاتورة غير مدفوعة (' . implode('، ', $p['inv']) . ')';
  if ($p['ts']) $L[] = count($p['ts']) . ' سطر تايم شيت مسجل عليه';
  if ($p['client']) $L[] = $p['clientKeep'] === '' ? 'العميل ' . $p['client']['name'] . '، لأن ما لوش أي حاجة تانية' : 'العميل ' . $p['client']['name'] . ' يفضل، لأنه ' . $p['clientKeep'];
  return $L;
}

// removes everything in the plan; returns a short summary for the log
function pg_run($p, $by, $why) {
  $rid = $p['rid']; $now = date('c'); $copy = ['kind' => $p['kind'], 'id' => $p['id'], 'by' => $by, 'at' => $now, 'why' => $why];
  $cs = sd_contracts(); $back = [];
  foreach ($p['cids'] as $cid) if (isset($cs[$cid])) {
    $c = $cs[$cid];
    // machines this contract still has out go back to available
    $fe = fl_eq(); $feCh = false;
    foreach (array_unique(array_column(ho_list($c), 'eq')) as $code) { $o = ho_open_out($c, $code); if ($o && !empty($o['eid']) && isset($fe[$o['eid']]) && ($fe[$o['eid']]['status'] ?? '') === 'rented') { $fe[$o['eid']]['status'] = 'available'; $back[] = $fe[$o['eid']]['code']; $feCh = true; } }
    if ($feCh) sigma_json_put('equipment.json', $fe);
    $del = sigma_json('contracts-deleted.json'); $del[$cid] = $c + ['deleted' => ['by' => $by, 'at' => $now, 'why' => $why]]; sigma_json_put('contracts-deleted.json', $del);
    unset($cs[$cid]);
  }
  if ($p['cids']) sigma_json_put('contracts.json', $cs);
  if ($p['inv']) { $IA = sigma_json('invoices.json'); foreach (array_keys($p['inv']) as $iid) { $copy['invoices'][$iid] = $IA[$iid] ?? null; unset($IA[$iid]); } inv_put($IA); }
  if ($p['ts']) { $T = ts_all(); foreach ($p['ts'] as $tid) { $copy['ts'][$tid] = $T[$tid] ?? null; unset($T[$tid]); } sigma_json_put('ts.json', $T); }
  if ($p['withReq']) {
    if ($p['bk']) { $B = fl_bookings(); foreach ($p['bk'] as $bid) { $copy['bookings'][$bid] = $B[$bid] ?? null; unset($B[$bid]); } sigma_json_put('bookings.json', $B); }
    foreach (['quotes.json' => 'quote', 'qver.json' => 'versions', 'qstate.json' => 'state', 'status.json' => 'status', 'reqmeta.json' => 'meta'] as $f => $k) {
      $a = sigma_json($f); if (isset($a[$rid])) { $copy[$k] = $a[$rid]; unset($a[$rid]); sigma_json_put($f, $a); }
    }
    // requests.jsonl: rewrite without this request's rows
    $rf = SIGMA_DATA . '/requests.jsonl';
    if ($p['rows'] && is_file($rf)) {
      $fh = fopen($rf, 'c+'); flock($fh, LOCK_EX); $keep = [];
      while (($l = fgets($fh)) !== false) { $j = json_decode($l, true); if ($j && ($j['id'] ?? '') === $rid) $copy['request'][] = $j; elseif (trim($l) !== '') $keep[] = rtrim($l, "\n"); }
      ftruncate($fh, 0); rewind($fh); fwrite($fh, $keep ? implode("\n", $keep) . "\n" : ''); fflush($fh); flock($fh, LOCK_UN); fclose($fh);
    }
    if ($p['client']) {
      $cls = crm_clients(); $clid = $p['client']['id'];
      if (isset($cls[$clid])) {
        if ($p['clientKeep'] === '') {
          $copy['client'] = $cls[$clid]; unset($cls[$clid]);
          if (function_exists('pt_all')) { $pt = pt_all(); if (isset($pt[$clid])) { $copy['partner'] = $pt[$clid]; unset($pt[$clid]); pt_put($pt); } }
        } else $cls[$clid]['reqs'] = array_values(array_diff($cls[$clid]['reqs'] ?? [], [$rid]));
        crm_clients_put($cls);
      }
    }
  }
  $all = sigma_json('deleted.json'); $all[] = $copy; sigma_json_put('deleted.json', $all);
  return $back;
}
// A client with everything of theirs (Ahmed, 16 Dec 2026: «امكانية حذف طلب عرض السعر او العملاء»): every request and quote that never
// became a contract goes with it, each by the request rules above. A contract, old work, or recorded money keeps the client.
function pg_client_plan($clid) {
  $cls = crm_clients(); if (!isset($cls[$clid])) return ['err' => 'العميل غير موجود.'];
  $cl = $cls[$clid]; $meta = crm_req_meta(); $rids = [];
  foreach (crm_all_requests() as $r) if (($r['client'] ?? '') === $clid || in_array($r['id'] ?? '', $cl['reqs'] ?? [], true)) $rids[$r['id']] = 1;
  foreach ($meta as $rid => $m) if (($m['client'] ?? '') === $clid) $rids[$rid] = 1;
  foreach ($cl['reqs'] ?? [] as $rid) $rids[$rid] = 1;
  $cs = sd_contracts(); $on = [];
  foreach ($cs as $c) if (isset($rids[$c['qid'] ?? ''])) $on[] = $c['no'];
  if ($on) return ['err' => 'العميل عليه ' . (count($on) > 1 ? 'عقود' : 'عقد') . ' (' . implode('، ', $on) . '). احذف العقد من صفحته الأول، أو سيب العميل.'];
  $lg = function_exists('lg_all') ? lg_sum(lg_all(), $clid) : ['n' => 0, 'np' => 0];
  if (($lg['n'] ?? 0) + ($lg['np'] ?? 0) > 0) return ['err' => 'العميل له عقود أو دفعات مُدخلة يدوياً (' . $lg['n'] . ' عقد، ' . $lg['np'] . ' دفعة). احذفها من صفحة «الفواتير والسندات» الأول لو هي تجربة.'];
  $subs = [];
  foreach (array_keys($rids) as $rid) {
    $sp = pg_plan('q', $rid);
    if (isset($sp['err'])) { if ($sp['err'] === 'الطلب غير موجود.') continue; return ['err' => 'مش هينفع يتحذف: ' . $sp['err']]; }
    $subs[] = $sp;
  }
  $pt = function_exists('pt_get') ? pt_get($clid) : ['on' => false];
  return ['kind' => 'cl', 'id' => $clid, 'name' => $cl['name'] ?? '', 'subs' => $subs, 'partner' => !empty($pt['on']), 'crdoc' => isset(cr_all(CR_CL)[$clid])];
}
function pg_client_lines($p) {
  $L = ['سجل العميل ' . $p['name'] . ' وبياناته' . ($p['crdoc'] ? ' وملف السجل التجاري المرفوع له' : '')];
  foreach ($p['subs'] as $sp) {
    $x = [];
    if ($sp['quote'] || $sp['vers']) $x[] = 'عرض السعر' . ($sp['vers'] ? ' بنسخه (' . count($sp['vers']) . ')' : '');
    if ($sp['bk']) $x[] = count($sp['bk']) . ' حجز';
    if ($sp['inv']) $x[] = count($sp['inv']) . ' فاتورة غير مدفوعة';
    if ($sp['ts']) $x[] = count($sp['ts']) . ' سطر تايم شيت';
    $L[] = 'طلب ' . ($sp['rno'] !== '' ? $sp['rno'] : $sp['rid']) . ($x ? ' ومعاه ' . implode(' و', $x) : '');
  }
  if (!$p['subs']) $L[] = 'ما عليهوش أي طلبات';
  if ($p['partner']) $L[] = 'ظهوره في شركاء النجاح على الموقع';
  return $L;
}
function pg_client_run($p, $by, $why) {
  foreach ($p['subs'] as $sp) { $sp['client'] = null; pg_run($sp, $by, $why); }
  $clid = $p['id']; $copy = ['kind' => 'cl', 'id' => $clid, 'by' => $by, 'at' => date('c'), 'why' => $why, 'reqs' => array_column($p['subs'], 'rid')];
  $cls = crm_clients(); if (isset($cls[$clid])) { $copy['client'] = $cls[$clid]; unset($cls[$clid]); crm_clients_put($cls); }
  if (function_exists('pt_all')) { $pt = pt_all(); if (isset($pt[$clid])) { $copy['partner'] = $pt[$clid]; unset($pt[$clid]); pt_put($pt); } }
  $cr = cr_all(CR_CL); if (isset($cr[$clid])) { $copy['crdoc'] = $cr[$clid]; unset($cr[$clid]); cr_put($cr, CR_CL); }
  $all = sigma_json('deleted.json'); $all[] = $copy; sigma_json_put('deleted.json', $all);
}
// numbers of deleted invoices are never reused
function pg_deleted_inv_nos() { $n = []; foreach (sigma_json('deleted.json') as $d) foreach ($d['invoices'] ?? [] as $i) if (!empty($i['no'])) $n[] = $i['no']; return $n; }
