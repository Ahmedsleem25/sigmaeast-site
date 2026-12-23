<?php
// Old work from Qoyod (قيود): customers, sales invoices, receipts and credit notes exported from Qoyod and uploaded by the main admin.
// Kept in its own file (qoyod.json), apart from the typed-in old work (legacy.json) and from the new quote → contract → invoice workflow.
// Due dates (Ahmed, 16 Dec 2026): an invoice is due one month after its date; the quality-of-work retention is due one year after it.
if (!defined('SIGMA_DATA')) { http_response_code(404); exit; }
const QY_FILE = 'qoyod.json';
function qy_all() { $d = sigma_json(QY_FILE); foreach (['cus', 'inv', 'rcpt', 'crn'] as $k) $d[$k] = (array)($d[$k] ?? []); $d['imports'] = (array)($d['imports'] ?? []); return qy_mark_returns($d); }
function qy_put($d) { foreach (['inv', 'crn'] as $k) foreach ($d[$k] ?? [] as $r => $x) unset($d[$k][$r]['rtn']); sigma_json_put(QY_FILE, $d); }
// A credit note returns an invoice that went out with a mistake (Ahmed, 22 Dec 2026: «الاشعار الدائن هو لاي فاتوره تعتبر مرتجع ... لا يوجد مبلغ استلم
// من العميل ولا تم دفع للعميل شي اكنها لم تكون»). Each credit note is paired, when it is read, with the invoice of the same client and the same total
// (same date first, then the closest description, then one already settled, then the nearest date); the pair is marked «rtn» in memory only, never saved. A returned invoice counts in
// no total: not as sales, not as paid (Qoyod shows the credit as paid on it), not as owed. A credit note with no such invoice comes off its client's totals.
function qy_mark_returns($d) {
  $crn = $d['crn']; uasort($crn, fn($a, $b) => strcmp(($a['date'] ?? '') . ($a['ref'] ?? ''), ($b['date'] ?? '') . ($b['ref'] ?? ''))); $used = [];
  foreach ($crn as $cr => $c) { $cid = qy_cid($d, $c['code'] ?? ''); $best = null; $bs = null;
    foreach ($d['inv'] as $ir => $i) { if (isset($used[$ir]) || !empty($i['draft']) || abs((float)$i['total'] - (float)($c['total'] ?? 0)) > 0.05) continue;
      if (($i['code'] ?? '') !== ($c['code'] ?? '') && ($cid === '' || qy_cid($d, $i['code']) !== $cid)) continue;
      similar_text(mb_strtolower(trim((string)($i['desc'] ?? ''))), mb_strtolower(trim((string)($c['desc'] ?? ''))), $pc);
      $sc = [($i['date'] ?? '') === ($c['date'] ?? '') ? 0 : 1, -(int)round($pc), (float)($i['due'] ?? 0) > 0.009 ? 1 : 0, abs(strtotime((string)($i['date'] ?? '')) - strtotime((string)($c['date'] ?? ''))), $ir];
      if ($bs === null || $sc < $bs) { $bs = $sc; $best = $ir; } }
    if ($best !== null) { $used[$best] = 1; $d['inv'][$best]['rtn'] = $cr; $d['crn'][$cr]['rtn'] = $best; } }
  return $d;
}
function qy_live($i) { return empty($i['draft']) && empty($i['rtn']); }
function qy_num($v) { $n = function_exists('lg_amount') ? lg_amount($v) : (is_numeric($v) ? (float)$v : null); return $n === null ? 0.0 : (float)$n; }
function qy_day($v) { $v = trim((string)$v); return preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && strtotime($v) ? $v : ''; }
function qy_add($day, $mod) { return $day === '' ? '' : date('Y-m-d', strtotime($day . ' ' . $mod)); }
function qy_code($s) { return preg_match('/\(([A-Za-z]{2,5}\d{1,6})\)\s*$/u', (string)$s, $m) ? strtoupper($m[1]) : ''; }
function qy_party($s) { return trim(preg_replace('/\s*\([A-Za-z]{2,5}\d{1,6}\)\s*$/u', '', (string)$s)); }

// Read the export: markdown tables under "## العملاء", "## فواتير المبيعات", "## السندات", "## الإشعارات الدائنة", columns found by their Arabic headers.
function qy_parse($text) {
  $cols = [
    'cus' => ['كود العميل' => 'code', 'الاسم' => 'name', 'الرصيد' => 'bal', 'المتأخر' => 'late', 'الحالة' => 'status'],
    'inv' => ['المرجع' => 'ref', 'تاريخ الإصدار' => 'date', 'الجهة' => 'party', 'الوصف' => 'desc', 'الاجمالي قبل الضريبة' => 'net', 'قيمة الضريبة' => 'vat', 'الاجمالي' => 'total', 'المبلغ المدفوع' => 'paid', 'المبلغ المستحق' => 'due', 'الحالة' => 'status'],
    'rcpt' => ['رقم المرجع' => 'ref', 'التاريخ' => 'date', 'الجهة' => 'party', 'الوصف' => 'desc', 'النوع' => 'type', 'المبلغ' => 'amount', 'المبلغ غير المخصص' => 'unalloc'],
    'crn' => ['المرجع' => 'ref', 'تاريخ الإصدار' => 'date', 'الجهة' => 'party', 'الوصف' => 'desc', 'الاجمالي قبل الضريبة' => 'net', 'قيمة الضريبة' => 'vat', 'الاجمالي' => 'total', 'المبلغ المستحق' => 'due', 'الحالة' => 'status'],
  ];
  $norm = fn($s) => str_replace(['أ', 'إ', 'آ', 'ة'], ['ا', 'ا', 'ا', 'ه'], trim($s));
  $o = ['cus' => [], 'inv' => [], 'rcpt' => [], 'crn' => []]; $sec = ''; $hdr = null;
  foreach (preg_split('/\r\n|\r|\n/', (string)$text) as $l) {
    $l = trim($l);
    if (preg_match('/^#{1,3}\s*(.+)$/u', $l, $m)) {
      $h = $m[1]; $sec = mb_strpos($h, 'فواتير') !== false ? 'inv' : (mb_strpos($h, 'الإشعارات') !== false || mb_strpos($h, 'دائن') !== false ? 'crn' : (mb_strpos($h, 'السندات') !== false ? 'rcpt' : (mb_strpos($h, 'العملاء') !== false && mb_strpos($h, 'قوائم') === false ? 'cus' : '')));
      $hdr = null; continue;
    }
    if ($sec === '' || $l === '' || $l[0] !== '|') continue;
    $cells = array_map('trim', explode('|', trim($l, '|')));
    if (!array_filter($cells, fn($c) => !preg_match('/^:?-+:?$/', $c))) continue; // the |---| line
    if ($hdr === null) { $map = []; foreach ($cols[$sec] as $ar => $k) $map[$norm($ar)] = $k; $hdr = array_map(fn($c) => $map[$norm($c)] ?? '', $cells); continue; }
    $r = []; foreach ($hdr as $i => $k) if ($k !== '') $r[$k] = $cells[$i] ?? '';
    $o[$sec][] = $r;
  }
  return $o;
}

// Bring a parsed export in. Customers are matched by Qoyod code, then by name with the site's clients; a customer the site does not have
// is added as a new client. Invoices, receipts (قبض only) and credit notes are kept by their Qoyod number: a later upload adds new ones and
// refreshes the paid and remaining amounts of ones brought in before. Nothing outside qoyod.json changes, apart from new clients.
function qy_import($P, $who, &$cls, $file = '') {
  $d = qy_all(); $now = date('c'); $n = ['inv_new' => 0, 'inv_upd' => 0, 'rcpt' => 0, 'crn' => 0, 'cl_new' => 0, 'cl_match' => 0, 'skip' => 0, 'kept' => 0, 'paid_sync' => 0];
  $byName = []; foreach ($cls as $cid => $c) $byName[crm_norm_name($c['name'] ?? '')] = $cid;
  $cusName = []; foreach ($d['cus'] as $code => $c) $cusName[crm_norm_name($c['name'])] = $code;
  $ensure = function ($code, $name, $extra = []) use (&$d, &$cls, &$byName, &$cusName, &$n, $who, $now) {
    $name = trim($name); if ($code === '' && $name === '') return '';
    if ($code === '') $code = $cusName[crm_norm_name($name)] ?? '';
    if ($code === '') return '';
    $cid = $d['cus'][$code]['cid'] ?? '';
    if ($cid === '' || !isset($cls[$cid])) {
      $cid = $byName[crm_norm_name($name !== '' ? $name : ($d['cus'][$code]['name'] ?? ''))] ?? '';
      if ($cid !== '') $n['cl_match']++;
      else {
        $cid = bin2hex(random_bytes(5));
        $cls[$cid] = ['name' => $name, 'phone' => '', 'unified' => '', 'id' => $cid, 'kind' => 'company', 'cr' => '', 'vat' => '', 'nat' => '', 'city' => '', 'address' => '', 'activity' => '', 'cname' => '', 'crole' => '', 'email' => '', 'managers' => [],
          'level' => 'new', 'owner' => '', 'reqs' => [], 'src' => 'qoyod', 'qoyod' => $code, 'note' => 'أُضيف من قيود (' . $code . ')', 'created' => $now, 'by' => $who, 'upd' => $now, 'upd_by' => $who];
        $byName[crm_norm_name($name)] = $cid; $n['cl_new']++;
      }
    }
    $d['cus'][$code] = array_merge($d['cus'][$code] ?? [], ['code' => $code, 'name' => $name !== '' ? $name : ($d['cus'][$code]['name'] ?? ''), 'cid' => $cid], $extra);
    $cusName[crm_norm_name($d['cus'][$code]['name'])] = $code;
    return $code;
  };
  foreach ($P['cus'] as $c) { $code = strtoupper(trim($c['code'] ?? '')); if ($code === '' || trim($c['name'] ?? '') === '') { $n['skip']++; continue; }
    $ensure($code, $c['name'], ['bal' => qy_num($c['bal'] ?? ''), 'late' => qy_num($c['late'] ?? ''), 'status' => sigma_clean($c['status'] ?? '', 30), 'at' => $now]); }
  foreach ($P['inv'] as $i) {
    $ref = strtoupper(trim($i['ref'] ?? '')); $day = qy_day($i['date'] ?? '');
    if (!preg_match('/^[A-Z0-9\-]{2,20}$/', $ref) || $day === '') { $n['skip']++; continue; }
    $code = $ensure(qy_code($i['party'] ?? ''), qy_party($i['party'] ?? ''));
    if ($code === '') { $n['skip']++; continue; }
    $tot = qy_num($i['total'] ?? ''); $paid = qy_num($i['paid'] ?? ''); $due = qy_num($i['due'] ?? ''); $st = sigma_clean($i['status'] ?? '', 30);
    $gap = round($tot - $paid - $due, 2); $draft = mb_strpos($st, 'مسود') !== false;
    $rec = ['ref' => $ref, 'date' => $day, 'code' => $code, 'desc' => sigma_clean($i['desc'] ?? '', 300), 'net' => qy_num($i['net'] ?? ''), 'vat' => qy_num($i['vat'] ?? ''), 'total' => $tot, 'paid' => $paid, 'due' => $due,
      'ret' => !$draft && $gap > 0.5 ? $gap : 0.0, 'status' => $st, 'draft' => $draft, 'due_on' => qy_add($day, '+1 month'), 'ret_on' => qy_add($day, '+1 year'), 'at' => $now];
    // edited or renumbered by hand in the admin: the upload keeps the admin's own changes (number, dates, description, amounts), but the
    // payments still come from Qoyod (Ahmed, 23 Dec 2026, after Rukn Al-Alfiya's INV77 kept an old remaining: «صحّح وابني الإصلاح»).
    if (isset($d['gone']['inv'][$ref])) { $n['kept']++; continue; }
    if (!empty($d['inv'][$ref]['edited']) || isset($d['renamed']['inv'][$ref])) { $sy = qy_sync_paid($d, $d['renamed']['inv'][$ref] ?? $ref, $rec, $who); if ($sy === null) $n['kept']++; elseif ($sy) $n['paid_sync']++; continue; }
    $n[isset($d['inv'][$ref]) ? 'inv_upd' : 'inv_new']++; $d['inv'][$ref] = $rec;
  }
  foreach ($P['rcpt'] as $r) {
    $ref = strtoupper(trim($r['ref'] ?? '')); $day = qy_day($r['date'] ?? '');
    if (mb_strpos($r['type'] ?? '', 'قبض') === false) continue; // «صرف» is money paid to suppliers, not customer money
    if (!preg_match('/^[A-Z0-9\-]{2,20}$/', $ref) || $day === '') { $n['skip']++; continue; }
    if (!empty($d['rcpt'][$ref]['edited']) || isset($d['renamed']['rcpt'][$ref]) || isset($d['gone']['rcpt'][$ref])) { $n['kept']++; continue; }
    $code = $ensure(qy_code($r['party'] ?? ''), qy_party($r['party'] ?? ''));
    $d['rcpt'][$ref] = ['ref' => $ref, 'date' => $day, 'code' => $code, 'party' => sigma_clean(qy_party($r['party'] ?? ''), 160), 'desc' => sigma_clean($r['desc'] ?? '', 300), 'amount' => qy_num($r['amount'] ?? ''), 'unalloc' => qy_num($r['unalloc'] ?? ''), 'at' => $now]; $n['rcpt']++;
  }
  foreach ($P['crn'] as $r) {
    $ref = strtoupper(trim($r['ref'] ?? '')); $day = qy_day($r['date'] ?? '');
    if (!preg_match('/^[A-Z0-9\-]{2,20}$/', $ref) || $day === '') { $n['skip']++; continue; }
    if (!empty($d['crn'][$ref]['edited']) || isset($d['renamed']['crn'][$ref]) || isset($d['gone']['crn'][$ref])) { $n['kept']++; continue; }
    $code = $ensure(qy_code($r['party'] ?? ''), qy_party($r['party'] ?? ''));
    $d['crn'][$ref] = ['ref' => $ref, 'date' => $day, 'code' => $code, 'desc' => sigma_clean($r['desc'] ?? '', 300), 'net' => qy_num($r['net'] ?? ''), 'vat' => qy_num($r['vat'] ?? ''), 'total' => qy_num($r['total'] ?? ''), 'due' => qy_num($r['due'] ?? ''), 'status' => sigma_clean($r['status'] ?? '', 30), 'at' => $now]; $n['crn']++;
  }
  $d['imports'][] = ['at' => $now, 'by' => $who, 'file' => mb_substr((string)$file, 0, 120), 'n' => $n];
  return [$d, $n];
}

// The paid and remaining amounts of an invoice edited in the admin, taken from Qoyod's copy ($q, as read by the import), plus the receipts typed
// on the site (SG-RV) on that invoice, which Qoyod does not have. Nothing else on the invoice changes. Left as it is when the invoice is a site
// invoice, a draft on either side, its total was changed in the admin (the two copies then no longer describe the same amounts), or its paid,
// due or retention was typed by hand in the edit form.
// The change goes into the invoice's own history. Returns true when the paid or remaining amounts changed, false when they already match,
// null when the invoice is left as it is.
function qy_sync_paid(&$d, $ref, $q, $who) {
  $L = $d['inv'][$ref] ?? null;
  if (!$L || !empty($L['hand']) || !empty($L['draft']) || !empty($q['draft']) || abs((float)$L['total'] - (float)$q['total']) > 0.05) return null;
  // paid, due or retention typed by hand in the edit form (not a payment recorded here, not an earlier Qoyod update): his numbers stay
  foreach ((array)($L['hist'] ?? []) as $h) { $w = (string)($h['why'] ?? '');
    if (array_intersect_key((array)($h['new'] ?? []), ['paid' => 1, 'due' => 1, 'ret' => 1]) && mb_strpos($w, 'سداد ') !== 0 && mb_strpos($w, 'تحديث السداد من قيود') !== 0) return null; }
  $hDue = 0.0; $hRet = 0.0;
  foreach ($d['rcpt'] as $r) { if (empty($r['hand'])) continue;
    if (!empty($r['alloc'])) { $a = (float)($r['alloc'][$ref] ?? 0); $hDue += $a; }
    elseif (($r['inv'] ?? '') === $ref) { if (($r['from'] ?? 'due') === 'ret') $hRet += (float)$r['amount']; else $hDue += (float)$r['amount']; } }
  $due = round((float)$q['due'] - $hDue, 2); $ret = round((float)$q['ret'] - $hRet, 2);
  if ($due < 0) { $ret = round($ret + $due, 2); $due = 0.0; } if ($ret < 0) { $due = max(0.0, round($due + $ret, 2)); $ret = 0.0; }
  $paid = round(min((float)$q['paid'] + $hDue + $hRet, (float)$L['total'] - $due - $ret), 2);
  $old = []; $new = [];
  foreach (['paid' => $paid, 'due' => $due, 'ret' => $ret] as $k => $v) if (abs((float)($L[$k] ?? 0) - $v) > 0.004) { $old[$k] = (float)($L[$k] ?? 0); $new[$k] = $v; }
  if (!$new) return false;
  $L = array_merge($L, $new); $L['status'] = $q['status'] !== '' ? $q['status'] : ($L['status'] ?? '');
  $L['hist'] = (array)($L['hist'] ?? []); $L['hist'][] = ['at' => date('c'), 'by' => $who, 'why' => 'تحديث السداد من قيود', 'old' => $old, 'new' => $new];
  $d['inv'][$ref] = $L; return true;
}

// One client's money from Qoyod (drafts left out): invoices total, paid, remaining (what is owed plus retention), retention, and the client id map
function qy_cid($d, $code) { return $d['cus'][$code]['cid'] ?? ''; }
function qy_sum($d, $cid = '') {
  $o = ['n' => 0, 'total' => 0.0, 'vat' => 0.0, 'paid' => 0.0, 'due' => 0.0, 'ret' => 0.0, 'rem' => 0.0];
  foreach ($d['inv'] as $i) if (qy_live($i) && ($cid === '' || qy_cid($d, $i['code']) === $cid)) {
    $o['n']++; $o['total'] += $i['total']; $o['vat'] += $i['vat']; $o['paid'] += $i['paid']; $o['due'] += $i['due']; $o['ret'] += $i['ret'];
  }
  foreach ($d['crn'] as $c) if (empty($c['rtn']) && ($cid === '' || qy_cid($d, $c['code'] ?? '') === $cid)) { // a credit note with no invoice of the same total
    $o['total'] -= (float)($c['total'] ?? 0); $o['vat'] -= (float)($c['vat'] ?? 0); $o['paid'] -= (float)($c['total'] ?? 0) - (float)($c['due'] ?? 0); $o['due'] -= (float)($c['due'] ?? 0); }
  $o['rem'] = $o['due'] + $o['ret'];
  return $o;
}
function qy_cids($d) { $o = []; foreach ($d['inv'] as $i) if (empty($i['draft']) && ($c = qy_cid($d, $i['code'])) !== '') $o[$c] = 1; return $o; }

// Editing a Qoyod invoice, receipt or credit note by hand (Ahmed, 16 Dec 2026): main admin only, with a reason.
// Since 20 Dec 2026 every field can be edited, the number too (Ahmed: «علي كل عنصر ... او رقم الفاتوره او السند»), and an invoice or credit note
// can carry a part that is not subject to VAT. Every change keeps the old values in the record's own history, a copy of qoyod.json is kept before
// the first edit of the day, and an edited record is marked so a later Qoyod upload leaves it as it is.
const QY_KINDS = ['inv' => 'فاتورة', 'rcpt' => 'سند قبض', 'crn' => 'إشعار دائن'];
const QY_EDIT = [
  'inv' => ['ref' => 'رقم الفاتورة', 'date' => 'التاريخ', 'desc' => 'الوصف', 'net' => 'قبل الضريبة (الخاضع للضريبة)', 'notax' => 'غير خاضع للضريبة', 'vat' => 'الضريبة', 'total' => 'الإجمالي', 'paid' => 'المدفوع', 'due' => 'المستحق', 'ret' => 'حجز جودة الأعمال', 'due_on' => 'يستحق في', 'ret_on' => 'الحجز يستحق في', 'draft' => 'مسودة'],
  'rcpt' => ['ref' => 'رقم السند', 'date' => 'التاريخ', 'desc' => 'الوصف', 'amount' => 'المبلغ'],
  'crn' => ['ref' => 'رقم الإشعار', 'date' => 'التاريخ', 'desc' => 'الوصف', 'net' => 'قبل الضريبة (الخاضع للضريبة)', 'notax' => 'غير خاضع للضريبة', 'vat' => 'الضريبة', 'total' => 'الإجمالي', 'due' => 'المستحق'],
];
function qy_backup_today() { $f = 'backup-qoyod-before-edit-' . date('Ymd') . '.json'; if (!file_exists(SIGMA_DATA . '/' . $f) && file_exists(SIGMA_DATA . '/' . QY_FILE)) copy(SIGMA_DATA . '/' . QY_FILE, SIGMA_DATA . '/' . $f); return $f; }
// returns [record, changed fields] or [null, error]
function qy_edit_apply($rec, $kind, $in, $who, $why) {
  $why = trim((string)$why);
  $new = []; $old = [];
  foreach (QY_EDIT[$kind] as $k => $lbl) {
    if ($k === 'draft') { $v = !empty($in['draft']); }
    elseif ($k === 'desc') { $v = sigma_clean($in[$k] ?? '', 300); }
    elseif ($k === 'ref') { $v = strtoupper(trim((string)($in['ref'] ?? ''))); if ($v === '') $v = $rec['ref']; if (!preg_match('/^[A-Z0-9][A-Z0-9\-]{0,29}$/', $v)) return [null, '«' . $lbl . '» يتكون من حروف إنجليزية وأرقام وشرطة فقط.']; }
    elseif ($k === 'notax' && trim((string)($in[$k] ?? '')) === '') { $v = 0.0; }
    elseif (in_array($k, ['date', 'due_on', 'ret_on'], true)) { $v = qy_day($in[$k] ?? ''); if ($v === '' && ($k === 'date' || trim((string)($in[$k] ?? '')) !== '')) return [null, 'التاريخ «' . $lbl . '» غير صحيح.']; }
    else { $raw = trim((string)($in[$k] ?? '')); $n = function_exists('lg_amount') ? lg_amount($raw) : (is_numeric($raw) ? (float)$raw : null); if ($n === null || $n < 0) return [null, 'اكتب «' . $lbl . '» بالأرقام.']; $v = round((float)$n, 2); }
    $cur = $rec[$k] ?? ($k === 'draft' ? false : ($k === 'notax' ? 0.0 : ''));
    $same = is_float($v) ? abs((float)$cur - $v) < 0.005 : $cur === $v;
    if (!$same) { $old[$k] = $cur; $new[$k] = $v; }
  }
  if (!$new) return [null, 'لم يتغير شيء.'];
  // a new invoice date moves the due dates with it, unless they were typed in this same edit
  if ($kind === 'inv' && isset($new['date'])) { if (!isset($new['due_on'])) { $old['due_on'] = $rec['due_on'] ?? ''; $new['due_on'] = qy_add($new['date'], '+1 month'); } if (!isset($new['ret_on'])) { $old['ret_on'] = $rec['ret_on'] ?? ''; $new['ret_on'] = qy_add($new['date'], '+1 year'); } }
  $rec = array_merge($rec, $new); $rec['edited'] = 1;
  $rec['hist'] = (array)($rec['hist'] ?? []); $rec['hist'][] = ['at' => date('c'), 'by' => $who, 'why' => sigma_clean($why, 200), 'old' => $old, 'new' => $new];
  return [$rec, array_keys($new)];
}

// a new number for a Qoyod document: the record moves to the new number, contract links follow, and the old number is remembered so a later
// Qoyod upload (which still carries the old number) does not bring it back as a second document. Returns [data, ''] or [null, error].
function qy_rename($d, $kind, $old, $new) {
  if ($old === $new) return [$d, ''];
  if (isset($d[$kind][$new])) return [null, 'الرقم ' . $new . ' مستخدم لمستند آخر.'];
  $rec = $d[$kind][$old]; $rec['ref'] = $new; unset($d[$kind][$old]); $d[$kind][$new] = $rec;
  $d['renamed'] = (array)($d['renamed'] ?? []); $d['renamed'][$kind] = (array)($d['renamed'][$kind] ?? []);
  foreach ($d['renamed'][$kind] as $from => $to) if ($to === $old) $d['renamed'][$kind][$from] = $new;
  unset($d['renamed'][$kind][$new]); $d['renamed'][$kind][$old] = $new;
  if ($kind === 'inv') foreach ((array)($d['ctr'] ?? []) as $id => $c) { $i = array_search($old, $c['refs'], true); if ($i !== false) $d['ctr'][$id]['refs'][$i] = $new; }
  return [$d, ''];
}

// deleting a Qoyod document by hand (main admin, with a reason): the record moves to «gone» with who, when and why, so it can be read back
// and a later Qoyod upload does not bring it back. An invoice leaves its contract; the contract keeps its number.
function qy_delete($d, $kind, $ref, $who, $why) {
  if (!isset($d[$kind][$ref])) return [null, 'المستند غير موجود.'];
  $d['gone'] = (array)($d['gone'] ?? []); $d['gone'][$kind] = (array)($d['gone'][$kind] ?? []);
  $d['gone'][$kind][$ref] = $d[$kind][$ref] + ['del' => ['at' => date('c'), 'by' => $who, 'why' => sigma_clean($why, 200)]]; unset($d[$kind][$ref]);
  if ($kind === 'inv') foreach ((array)($d['ctr'] ?? []) as $id => $c) { $i = array_search($ref, $c['refs'], true); if ($i !== false) { array_splice($d['ctr'][$id]['refs'], $i, 1); } }
  return [$d, ''];
}

// Recording a payment on a Qoyod invoice from «كل الحسابات» (Ahmed, 20 Dec 2026: «اضغط علي رقم الفاتوره يجيب ازرار تسديد»): main admin only.
// The invoice's paid goes up and its due (or its quality retention) goes down, with the old values in its history, and a receipt is added
// beside the Qoyod receipts, marked as typed here and linked to the invoice. Both are marked edited so a later Qoyod upload leaves them as they are.
// Returns [data, '', receipt number] or [null, error, ''].
// the next receipt number typed on the site: SG-RV-0001, SG-RV-0002 ... its own series, apart from Qoyod's receipt numbers (Ahmed, 20 Dec 2026)
function qy_next_rv($d) { $n = 1; do { $no = 'SG-RV-' . str_pad((string)$n++, 4, '0', STR_PAD_LEFT); } while (isset($d['rcpt'][$no]) || isset($d['gone']['rcpt'][$no]) || isset($d['renamed']['rcpt'][$no])); return $no; }
function qy_pay($d, $ref, $in, $who, $today) {
  $i = $d['inv'][$ref] ?? null;
  if (!$i) return [null, 'الفاتورة غير موجودة.', ''];
  if (!empty($i['draft'])) return [null, 'الفاتورة مسودة، فلا يُسجّل عليها سداد.', ''];
  if (!empty($i['rtn'])) return [null, 'الفاتورة مرتجعة بالإشعار الدائن ' . $i['rtn'] . '، فلا يُسجّل عليها سداد.', ''];
  $from = ($in['from'] ?? 'due') === 'ret' ? 'ret' : 'due'; $left = round((float)($i[$from] ?? 0), 2);
  $raw = trim((string)($in['amount'] ?? '')); $amt = function_exists('lg_amount') ? lg_amount($raw) : (is_numeric($raw) ? (float)$raw : null);
  $day = qy_day($in['date'] ?? '');
  if ($left <= 0.009) return [null, $from === 'ret' ? 'لا يوجد حجز جودة متبقٍ على هذه الفاتورة.' : 'هذه الفاتورة مسددة بالكامل.', ''];
  if ($amt === null || $amt <= 0) return [null, 'اكتب مبلغ السداد بالأرقام.', ''];
  $amt = round((float)$amt, 2);
  if ($amt > $left + 0.009) return [null, 'المبلغ أكبر من ' . ($from === 'ret' ? 'حجز الجودة المتبقي' : 'المستحق') . ' على الفاتورة (' . number_format($left, 2) . ' ريال).', ''];
  if ($day === '' || $day > $today) return [null, 'اكتب تاريخ السداد، ولا يكون تاريخ قادم.', ''];
  $no = strtoupper(trim((string)($in['rno'] ?? '')));
  if ($no === '') $no = qy_next_rv($d);
  elseif (!preg_match('/^[A-Z0-9][A-Z0-9\-]{0,29}$/', $no)) return [null, 'رقم السند يتكون من حروف إنجليزية وأرقام وشرطة فقط.', ''];
  elseif (isset($d['rcpt'][$no]) || isset($d['gone']['rcpt'][$no]) || isset($d['renamed']['rcpt'][$no])) return [null, 'رقم السند ' . $no . ' مستخدم من قبل.', ''];
  $note = sigma_clean($in['note'] ?? '', 200);
  $old = ['paid' => $i['paid'], $from => $i[$from]]; $i['paid'] = round($i['paid'] + $amt, 2); $i[$from] = round($left - $amt, 2);
  $i['edited'] = 1; $i['hist'] = (array)($i['hist'] ?? []);
  $i['hist'][] = ['at' => date('c'), 'by' => $who, 'why' => 'سداد ' . number_format($amt, 2) . ' ريال بسند ' . $no . ($note !== '' ? ' · ' . $note : ''), 'old' => $old, 'new' => ['paid' => $i['paid'], $from => $i[$from]]];
  $d['inv'][$ref] = $i;
  $d['rcpt'][$no] = ['ref' => $no, 'date' => $day, 'code' => $i['code'], 'party' => $i['party'] ?? '', 'desc' => 'سداد فاتورة ' . $ref . ($from === 'ret' ? ' (حجز جودة الأعمال)' : '') . ($note !== '' ? ' · ' . $note : ''),
    'amount' => $amt, 'unalloc' => 0.0, 'inv' => $ref, 'from' => $from, 'hand' => 1, 'edited' => 1, 'at' => date('c'), 'by' => $who];
  return [$d, '', $no];
}

// One receipt spread over several invoices of the same client (Ahmed asked for the customer tools of Wafeq, Daftra, SMACC and Qoyod, 20 Dec 2026):
// $alloc is [invoice number => amount]; each amount comes off the invoice's due first, then its quality retention. Same marks and history as qy_pay.
// Returns [data, '', receipt number, total] or [null, error, '', 0].
function qy_pay_many($d, $alloc, $in, $who, $today) {
  $day = qy_day($in['date'] ?? ''); $A = []; $code = null; $sum = 0.0;
  foreach ((array)$alloc as $ref => $raw) {
    $ref = strtoupper(preg_replace('/[^A-Za-z0-9\-]/', '', (string)$ref)); $raw = trim((string)$raw); if ($raw === '') continue;
    $n = function_exists('lg_amount') ? lg_amount($raw) : (is_numeric($raw) ? (float)$raw : null);
    if ($n === null || $n < 0) return [null, 'اكتب المبلغ على الفاتورة ' . $ref . ' بالأرقام.', '', 0]; $n = round((float)$n, 2); if ($n <= 0) continue;
    $i = $d['inv'][$ref] ?? null; if (!$i || !empty($i['draft'])) return [null, 'الفاتورة ' . $ref . ' غير موجودة.', '', 0];
    if (!empty($i['rtn'])) return [null, 'الفاتورة ' . $ref . ' مرتجعة بإشعار دائن.', '', 0];
    if ($code !== null && $i['code'] !== $code) return [null, 'السند الواحد يكون لعميل واحد فقط.', '', 0]; $code = $i['code'];
    $left = round($i['due'] + $i['ret'], 2);
    if ($n > $left + 0.009) return [null, 'المبلغ على الفاتورة ' . $ref . ' أكبر من المتبقي عليها (' . number_format($left, 2) . ' ريال).', '', 0];
    $A[$ref] = $n; $sum += $n;
  }
  if (!$A) return [null, 'اكتب مبلغ على فاتورة واحدة على الأقل.', '', 0];
  if ($day === '' || $day > $today) return [null, 'اكتب تاريخ السداد، ولا يكون تاريخ قادم.', '', 0];
  $no = strtoupper(trim((string)($in['rno'] ?? '')));
  if ($no === '') $no = qy_next_rv($d);
  elseif (!preg_match('/^[A-Z0-9][A-Z0-9\-]{0,29}$/', $no)) return [null, 'رقم السند يتكون من حروف إنجليزية وأرقام وشرطة فقط.', '', 0];
  elseif (isset($d['rcpt'][$no]) || isset($d['gone']['rcpt'][$no]) || isset($d['renamed']['rcpt'][$no])) return [null, 'رقم السند ' . $no . ' مستخدم من قبل.', '', 0];
  $note = sigma_clean($in['note'] ?? '', 200); $party = '';
  foreach ($A as $ref => $n) {
    $i = $d['inv'][$ref]; $party = $i['party'] ?? ''; $old = ['paid' => $i['paid'], 'due' => $i['due'], 'ret' => $i['ret']];
    $fromDue = min($n, $i['due']); $i['due'] = round($i['due'] - $fromDue, 2); $i['ret'] = round($i['ret'] - ($n - $fromDue), 2); $i['paid'] = round($i['paid'] + $n, 2);
    $i['edited'] = 1; $i['hist'] = (array)($i['hist'] ?? []);
    $i['hist'][] = ['at' => date('c'), 'by' => $who, 'why' => 'سداد ' . number_format($n, 2) . ' ريال بسند ' . $no . ($note !== '' ? ' · ' . $note : ''), 'old' => $old, 'new' => ['paid' => $i['paid'], 'due' => $i['due'], 'ret' => $i['ret']]];
    $d['inv'][$ref] = $i;
  }
  $d['rcpt'][$no] = ['ref' => $no, 'date' => $day, 'code' => $code, 'party' => $party, 'desc' => 'سداد فواتير ' . implode('، ', array_keys($A)) . ($note !== '' ? ' · ' . $note : ''),
    'amount' => round($sum, 2), 'unalloc' => 0.0, 'alloc' => $A, 'inv' => array_key_first($A), 'hand' => 1, 'edited' => 1, 'at' => date('c'), 'by' => $who];
  return [$d, '', $no, round($sum, 2)];
}

// Moving a Qoyod invoice to another client (Ahmed, 22 Dec 2026: «كيف يمكن تغير فتوره من عميل لعميل اخر» → «ابنيه وانشر»): main admin only.
// The number and amounts stay; the invoice gets the new client's customer code, leaves its old contract and joins the new client's contract
// (if the client has one), and the receipts and credit notes the admin ticks move with it. Old values stay in each record's history, and the
// moved records are marked edited so a later Qoyod upload leaves them as they are.
function qy_codes_of($d, $cid) { $o = []; foreach ($d['cus'] as $code => $c) if (($c['cid'] ?? '') === $cid) $o[] = (string)$code; return $o; }
function qy_code_for($d, $cid, $name) {
  $have = qy_codes_of($d, $cid); if ($have) return [$d, $have[0]];
  $n = 1; do { $code = 'SGC' . str_pad((string)$n++, 3, '0', STR_PAD_LEFT); } while (isset($d['cus'][$code]));
  $d['cus'][$code] = ['code' => $code, 'name' => $name, 'cid' => $cid, 'hand' => 1, 'at' => date('c')];
  return [$d, $code];
}
// the old client's receipts and credit notes, each marked when it plainly belongs to this invoice (linked to it, or naming it)
function qy_move_docs($d, $ref) {
  $i = $d['inv'][$ref] ?? null; if (!$i) return ['rcpt' => [], 'crn' => []];
  $codes = qy_codes_of($d, qy_cid($d, $i['code'])) ?: [$i['code']]; $o = ['rcpt' => [], 'crn' => []];
  foreach (['rcpt', 'crn'] as $k) foreach ($d[$k] as $r) if (in_array((string)($r['code'] ?? ''), $codes, true)) {
    $al = array_keys((array)($r['alloc'] ?? []));
    $mine = count($al) <= 1 && (($r['inv'] ?? '') === $ref && (!$al || $al === [$ref]) || preg_match('/(?<![A-Za-z0-9])' . preg_quote($ref, '/') . '(?![0-9])/u', (string)($r['desc'] ?? '')));
    $o[$k][$r['ref']] = ['mine' => $mine, 'split' => count($al) > 1, 'date' => $r['date'] ?? '', 'amount' => (float)($r['amount'] ?? ($r['total'] ?? 0)), 'desc' => (string)($r['desc'] ?? '')];
  }
  return $o;
}
function qy_move($d, $ref, $toCid, $toName, $withR, $withC, $who, $why = '') {
  $i = $d['inv'][$ref] ?? null; if (!$i) return [null, 'الفاتورة غير موجودة.', []];
  $fromCid = qy_cid($d, $i['code']); if ($toCid === '' || $toCid === $fromCid) return [null, 'اختر عميلاً غير عميل الفاتورة الحالي.', []];
  $cand = qy_move_docs($d, $ref); $sel = ['rcpt' => array_values(array_unique((array)$withR)), 'crn' => array_values(array_unique((array)$withC))];
  foreach ($sel as $k => $L) foreach ($L as $r) {
    if (!isset($cand[$k][$r])) return [null, (QY_KINDS[$k] ?? '') . ' ' . $r . ' ليس من مستندات العميل الحالي.', []];
    if ($cand[$k][$r]['split']) return [null, 'السند ' . $r . ' موزع على أكثر من فاتورة، فلا يُنقل مع فاتورة واحدة.', []];
  }
  [$d, $code] = qy_code_for($d, $toCid, $toName); $now = date('c'); $why = sigma_clean($why, 200);
  $fromName = $d['cus'][$i['code']]['name'] ?? '';
  $i['hist'] = (array)($i['hist'] ?? []); $i['hist'][] = ['at' => $now, 'by' => $who, 'why' => 'نقل من ' . $fromName . ' إلى ' . $toName . ($why !== '' ? ' · ' . $why : ''), 'old' => ['code' => $i['code']], 'new' => ['code' => $code]];
  $i['code'] = $code; if (isset($i['party'])) $i['party'] = $toName; $i['edited'] = 1; $d['inv'][$ref] = $i;
  foreach ($sel as $k => $L) foreach ($L as $r) { $x = $d[$k][$r];
    $x['hist'] = (array)($x['hist'] ?? []); $x['hist'][] = ['at' => $now, 'by' => $who, 'why' => 'نُقل مع الفاتورة ' . $ref . ' إلى ' . $toName, 'old' => ['code' => $x['code'] ?? ''], 'new' => ['code' => $code]];
    $x['code'] = $code; if (isset($x['party'])) $x['party'] = $toName; $x['edited'] = 1; $d[$k][$r] = $x; }
  // contracts: out of the old one (its number stays), into the new client's contract when there is one
  $oldNo = ''; foreach ((array)($d['ctr'] ?? []) as $id => $c) { $p = array_search($ref, $c['refs'], true); if ($p !== false) {
    $d['ctr'][$id]['hist'][] = ['at' => $now, 'by' => $who, 'why' => 'نُقلت الفاتورة ' . $ref . ' إلى ' . $toName, 'old' => ['name' => $c['name'] ?? '', 'refs' => $c['refs']]];
    array_splice($d['ctr'][$id]['refs'], $p, 1); $d['ctr'][$id]['upd'] = $now; $oldNo = $c['no'] ?? ''; } }
  $to = qy_ctr_of($d, $toCid); // joins the new client's contract when there is one; a contract is not needed (Ahmed, 22 Dec 2026)
  if ($to !== null) { $c = $d['ctr'][$to]; $d['ctr'][$to]['hist'][] = ['at' => $now, 'by' => $who, 'why' => 'أُضيفت الفاتورة ' . $ref . ' بنقلها من ' . $fromName, 'old' => ['name' => $c['name'] ?? '', 'refs' => $c['refs']]];
    $refs = $c['refs']; $refs[] = $ref; usort($refs, fn($a, $b) => strcmp(($d['inv'][$a]['date'] ?? '') . $a, ($d['inv'][$b]['date'] ?? '') . $b)); $d['ctr'][$to]['refs'] = $refs; $d['ctr'][$to]['upd'] = $now; }
  return [$d, '', ['code' => $code, 'from' => $fromName, 'old_ctr' => $oldNo, 'new_ctr' => $to !== null ? ($d['ctr'][$to]['no'] ?? '') : '', 'n' => count($sel['rcpt']) + count($sel['crn'])]];
}

// New invoices and credit notes typed on the site (Ahmed, 22 Dec 2026: «مادام يوجد رقم عقد يمكن انشاء فاتوره او سند او اشعار دائن»), and one contract
// per client: a client with no contract gets one numbered by the client's own number (its Qoyod code, or the site code it was given).
function qy_next_doc($d, $kind) { $pre = $kind === 'crn' ? 'SG-CN-' : 'SG-INV-'; $n = 1; do { $no = $pre . str_pad((string)$n++, 4, '0', STR_PAD_LEFT); } while (isset($d[$kind][$no]) || isset($d['gone'][$kind][$no]) || isset($d['renamed'][$kind][$no])); return $no; }
function qy_ctr_of($d, $cid) { $to = null; foreach ((array)($d['ctr'] ?? []) as $id => $c) if (qy_cid($d, $c['code'] ?? '') === $cid && ($to === null || strcmp($c['no'] ?? '', $d['ctr'][$to]['no'] ?? '') < 0)) $to = $id; return $to; }
function qy_ctr_for($d, $cid, $code, $name, $who) {
  $id = qy_ctr_of($d, $cid); if ($id !== null) return [$d, $id];
  $now = date('c'); $id = 'c' . substr(md5($code . $now . $cid), 0, 9); $no = $code; $used = array_column((array)($d['ctr'] ?? []), 'no');
  for ($k = 2; in_array($no, $used, true); $k++) $no = $code . '-' . $k;
  $d['ctr'][$id] = ['id' => $id, 'no' => $no, 'code' => $code, 'name' => $name, 'refs' => [], 'at' => $now, 'by' => $who, 'why' => 'عقد العميل برقمه', 'hist' => []];
  return [$d, $id];
}
function qy_new_doc($d, $kind, $cid, $name, $in, $who, $today) {
  if (!in_array($kind, ['inv', 'crn'], true)) return [null, 'نوع المستند غير صحيح.', '', ''];
  $day = qy_day($in['date'] ?? ''); if ($day === '') return [null, 'اكتب التاريخ.', '', ''];
  $amt = function ($k) use ($in) { $raw = trim((string)($in[$k] ?? '')); if ($raw === '') return 0.0; $n = function_exists('lg_amount') ? lg_amount($raw) : (is_numeric($raw) ? (float)$raw : null); return $n === null || $n < 0 ? null : round((float)$n, 2); };
  $net = $amt('net'); $notax = $amt('notax'); $pct = $amt('vat_pct'); if (trim((string)($in['vat_pct'] ?? '')) === '') $pct = 15.0;
  if ($net === null || $notax === null || $pct === null || $pct > 100) return [null, 'اكتب المبالغ ونسبة الضريبة بالأرقام.', '', ''];
  if ($net + $notax <= 0) return [null, 'اكتب مبلغ ' . ($kind === 'crn' ? 'الإشعار' : 'الفاتورة') . '.', '', ''];
  $no = strtoupper(trim((string)($in['no'] ?? ''))); if ($no === '') $no = qy_next_doc($d, $kind);
  if (!preg_match('/^[A-Z0-9][A-Z0-9\-]{0,29}$/', $no)) return [null, 'الرقم يتكون من حروف إنجليزية وأرقام وشرطة فقط.', '', ''];
  if (isset($d[$kind][$no]) || isset($d['gone'][$kind][$no]) || isset($d['renamed'][$kind][$no])) return [null, 'الرقم ' . $no . ' مستخدم من قبل.', '', ''];
  [$d, $code] = qy_code_for($d, $cid, $name);
  // a contract number is not needed (Ahmed, 22 Dec 2026: «ارقام العقود ليست الزميه لتسجيل عميل جديد او فاتوره او سند او اي شي»):
  // the invoice joins the contract the admin picked, or the client's contract when one exists, or stays without a contract
  $want = (string)($in['ctr'] ?? 'auto'); $cx = null;
  if ($want === 'none') $cx = null;
  elseif ($want !== 'auto' && $want !== '') { if (!isset($d['ctr'][$want]) || qy_cid($d, $d['ctr'][$want]['code'] ?? '') !== $cid) return [null, 'العقد المختار ليس من عقود هذا العميل.', '', '']; $cx = $want; }
  else $cx = qy_ctr_of($d, $cid);
  $vat = round($net * $pct / 100, 2); $tot = round($net + $notax + $vat, 2); $now = date('c'); $desc = sigma_clean($in['desc'] ?? '', 300);
  $base = ['ref' => $no, 'date' => $day, 'code' => $code, 'desc' => $desc, 'net' => $net, 'notax' => $notax, 'vat' => $vat, 'total' => $tot, 'status' => 'من الموقع', 'hand' => 1, 'edited' => 1, 'at' => $now, 'by' => $who, 'hist' => []];
  if ($kind === 'inv') {
    $d['inv'][$no] = $base + ['paid' => 0.0, 'due' => $tot, 'ret' => 0.0, 'draft' => false, 'due_on' => qy_add($day, '+1 month'), 'ret_on' => qy_add($day, '+1 year')];
    if ($cx !== null) { $refs = $d['ctr'][$cx]['refs']; $refs[] = $no; usort($refs, fn($a, $b) => strcmp(($d['inv'][$a]['date'] ?? '') . $a, ($d['inv'][$b]['date'] ?? '') . $b));
      $d['ctr'][$cx]['refs'] = $refs; $d['ctr'][$cx]['upd'] = $now; }
  } else $d['crn'][$no] = $base + ['due' => $tot];
  return [$d, '', $no, $cx !== null && $kind === 'inv' ? (string)$d['ctr'][$cx]['no'] : ''];
}
