<?php
// Wafeq (وافق) → the accounts page, one way only (Ahmed, 20 Dec 2026: «وافق زي ما هو حتي لو في زياده علي الصفحه لاتزيد في وافق اما العكس
// اي حركه علي وافق للمبيعات فقط تسجل علي الصفحه»). Only GET requests are ever sent to Wafeq; nothing on the page writes back.
// Sales only: customers, sales invoices, customer payments and credit notes. Purchases, bills and expenses are not read.
// The main admin types the Wafeq API key himself in the admin; it is kept in a protected file on the server and never shown back.
// What comes in joins the same store as the Qoyod documents, so it shows in «كل الحسابات» with everything else, marked src=wafeq.
// A Wafeq document whose number already belongs to a document from Qoyod or typed in the admin is left out (no double counting) and that
// document stays as it is; a document edited, renamed or deleted in the admin is never overwritten by a later pull.
if (!defined('SIGMA_DATA')) exit;
require_once __DIR__ . '/legacy-lib.php'; require_once __DIR__ . '/qy-lib.php'; require_once __DIR__ . '/crm-lib.php';
const WF_KEY_FILE = 'wafeq-key.json';
const WF_PEND_FILE = 'wafeq-pending.json';
const WF_API = 'https://api.wafeq.com/v1/';
const WF_AUTO_MIN = 30; // minutes between automatic pulls once the first pull was confirmed

function wf_key() { $k = sigma_json(WF_KEY_FILE); return (string)($k['key'] ?? ''); }
function wf_state() { $k = sigma_json(WF_KEY_FILE); return ['has' => ($k['key'] ?? '') !== '', 'at' => $k['at'] ?? '', 'by' => $k['by'] ?? '', 'last' => $k['last'] ?? '', 'auto' => !empty($k['auto']), 'err' => $k['err'] ?? '', 'n' => $k['n'] ?? []]; }
function wf_state_put($ch) { $k = sigma_json(WF_KEY_FILE); sigma_json_put(WF_KEY_FILE, array_merge($k, $ch)); @chmod(SIGMA_DATA . '/' . WF_KEY_FILE, 0600); }

// one GET to Wafeq; returns [decoded body, ''] or [null, error in Arabic]. Tests can point WF_TEST_API at a local stand-in.
function wf_get($url, $key) {
  $base = getenv('WF_TEST_API') ?: WF_API; if (!preg_match('#^https?://#', $url)) $url = $base . ltrim($url, '/');
  if (!str_starts_with($url, $base)) return [null, 'عنوان غريب في رد وافق، وقفت.'];
  $ch = curl_init($url);
  curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPGET => true, CURLOPT_TIMEOUT => 25, CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_FOLLOWLOCATION => false,
    CURLOPT_HTTPHEADER => ['Authorization: Api-Key ' . $key, 'Accept: application/json']]);
  $body = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); $err = curl_error($ch); curl_close($ch);
  if ($body === false) return [null, 'ما قدرتش أوصل لوافق: ' . $err];
  if ($code === 401 || $code === 403) return [null, 'وافق رفض المفتاح (' . $code . '). اتأكد إن المفتاح صح وإنه ليه صلاحية القراءة.'];
  if ($code === 429) return [null, 'وافق طلب نستنى شوية قبل السحب تاني.'];
  if ($code >= 400) return [null, 'وافق رد بخطأ ' . $code . '.'];
  $j = json_decode($body, true); return is_array($j) ? [$j, ''] : [null, 'رد وافق مش مفهوم.'];
}
// every page of a list
function wf_list($path, $key, $max = 40) {
  $out = []; $url = $path . (str_contains($path, '?') ? '&' : '?') . 'page_size=100'; $n = 0;
  while ($url && $n++ < $max) {
    [$j, $e] = wf_get($url, $key); if ($j === null) return [null, $e];
    $rows = isset($j['results']) ? $j['results'] : (array_is_list($j) ? $j : []); foreach ($rows as $r) if (is_array($r)) $out[] = $r;
    $url = isset($j['results']) && !empty($j['next']) ? (string)$j['next'] : '';
  }
  return [$out, ''];
}
// the first of several possible field names (Wafeq's list answers are read loosely)
function wf_f($r, $keys, $def = '') { foreach ((array)$keys as $k) { $v = $r; foreach (explode('.', $k) as $p) { if (!is_array($v) || !array_key_exists($p, $v)) { $v = null; break; } $v = $v[$p]; } if ($v !== null && $v !== '') return $v; } return $def; }
function wf_amt($v) { if (is_array($v)) $v = $v['amount'] ?? ($v['value'] ?? 0); return round((float)str_replace(',', '', (string)$v), 2); }
function wf_ref($v) { $v = strtoupper(preg_replace('/[^A-Za-z0-9\-]/', '-', trim((string)$v))); $v = trim(preg_replace('/-+/', '-', $v), '-'); return preg_match('/^[A-Z0-9][A-Z0-9\-]{0,29}$/', $v) ? $v : ''; }
function wf_day($v) { $v = substr((string)$v, 0, 10); return qy_day($v); }
function wf_cid_of($r) { $c = $r['contact'] ?? ($r['customer'] ?? ''); return is_array($c) ? (string)($c['id'] ?? '') : (string)$c; }

// pull everything (GET only) into a plan: nothing is saved in the accounts until the main admin confirms it
function wf_pull($key) {
  $P = [];
  foreach (['contacts' => 'contacts/', 'inv' => 'invoices/?expand=contact', 'crn' => 'credit-notes/?expand=contact', 'pay' => 'payments/?expand=contact'] as $k => $path) {
    [$rows, $e] = wf_list($path, $key); if ($rows === null) return [null, ($k === 'contacts' ? 'العملاء' : ($k === 'inv' ? 'الفواتير' : ($k === 'crn' ? 'الإشعارات الدائنة' : 'المدفوعات'))) . ': ' . $e];
    $P[$k] = $rows;
  }
  return [$P, ''];
}
// what a pull would change in the store: [new store, counts, sample lines]
function wf_plan($P, $who, &$cls, $d = null) {
  $d = $d ?? qy_all(); $now = date('c');
  $n = ['cl_new' => 0, 'cl_match' => 0, 'inv_new' => 0, 'inv_upd' => 0, 'rcpt' => 0, 'crn' => 0, 'dup' => 0, 'kept' => 0, 'skip' => 0, 'other' => 0];
  $dupL = []; $sample = [];
  // customers: by Wafeq id, then VAT number, then the same name as a Qoyod customer or a client of the site
  $con = []; foreach ($P['contacts'] ?? [] as $c) if (($id = (string)($c['id'] ?? '')) !== '') $con[$id] = $c;
  foreach (array_merge($P['inv'] ?? [], $P['crn'] ?? [], $P['pay'] ?? []) as $r) if (is_array($r['contact'] ?? null) && ($id = (string)($r['contact']['id'] ?? '')) !== '' && !isset($con[$id])) $con[$id] = $r['contact'];
  $byWid = []; foreach ($d['cus'] as $code => $c) if (!empty($c['wid'])) $byWid[$c['wid']] = $code;
  $byName = []; foreach ($d['cus'] as $code => $c) $byName[crm_norm_name($c['name'] ?? '')] = $code;
  $clName = []; $clVat = []; foreach ($cls as $cid => $c) { $clName[crm_norm_name($c['name'] ?? '')] = $cid; if (($c['vat'] ?? '') !== '') $clVat[preg_replace('/\D/', '', $c['vat'])] = $cid; }
  $codeOf = function ($wid) use (&$d, &$cls, &$con, &$byWid, &$byName, &$clName, &$clVat, &$n, $who, $now) {
    if ($wid === '') return '';
    if (isset($byWid[$wid])) return $byWid[$wid];
    $c = $con[$wid] ?? ['id' => $wid]; $name = trim((string)wf_f($c, ['name', 'display_name', 'company_name'], '')); $vat = preg_replace('/\D/', '', (string)wf_f($c, ['tax_registration_number', 'vat_number', 'tax_number'], ''));
    $code = $name !== '' ? ($byName[crm_norm_name($name)] ?? '') : '';
    $cid = $code !== '' ? ($d['cus'][$code]['cid'] ?? '') : '';
    if ($cid === '' || !isset($cls[$cid])) $cid = ($vat !== '' ? ($clVat[$vat] ?? '') : '') ?: ($name !== '' ? ($clName[crm_norm_name($name)] ?? '') : '');
    if ($cid !== '') $n['cl_match']++;
    elseif ($name !== '') {
      $cid = bin2hex(random_bytes(5));
      $cls[$cid] = ['name' => $name, 'phone' => sigma_clean((string)wf_f($c, ['phone', 'mobile', 'persons.0.phone'], ''), 30), 'unified' => '', 'id' => $cid, 'kind' => 'company', 'cr' => '', 'vat' => $vat, 'nat' => '', 'city' => sigma_clean((string)wf_f($c, ['city', 'address.city'], ''), 60),
        'address' => '', 'activity' => '', 'cname' => '', 'crole' => '', 'email' => sigma_clean((string)wf_f($c, ['email', 'persons.0.email'], ''), 120), 'managers' => [], 'level' => 'new', 'owner' => '', 'reqs' => [], 'src' => 'wafeq', 'note' => 'أُضيف من وافق',
        'created' => $now, 'by' => $who, 'upd' => $now, 'upd_by' => $who];
      $clName[crm_norm_name($name)] = $cid; if ($vat !== '') $clVat[$vat] = $cid; $n['cl_new']++;
    } else return '';
    if ($code === '') { $code = 'WF' . strtoupper(substr(hash('sha256', $wid), 0, 8)); }
    $d['cus'][$code] = array_merge($d['cus'][$code] ?? [], ['code' => $code, 'name' => $name !== '' ? $name : ($d['cus'][$code]['name'] ?? ''), 'cid' => $cid, 'wid' => $wid]);
    $byWid[$wid] = $code; $byName[crm_norm_name($d['cus'][$code]['name'])] = $code;
    return $code;
  };
  $own = fn($kind, $ref) => !isset($d[$kind][$ref]) || (($d[$kind][$ref]['src'] ?? '') === 'wafeq'); // Wafeq only refreshes what came from Wafeq
  $held = fn($kind, $ref) => !empty($d[$kind][$ref]['edited']) || isset($d['renamed'][$kind][$ref]) || isset($d['gone'][$kind][$ref]);
  $sys = []; foreach (sigma_json('invoices.json') as $i) if (($i['no'] ?? '') !== '') $sys[strtoupper($i['no'])] = 1;
  $invById = [];
  foreach ($P['inv'] ?? [] as $r) {
    $st = strtoupper((string)wf_f($r, ['status'], '')); $type = strtoupper((string)wf_f($r, ['type'], ''));
    if (in_array($st, ['VOID', 'VOIDED', 'CANCELLED', 'CANCELED', 'DELETED'], true)) { $n['other']++; continue; }
    $ref = wf_ref(wf_f($r, ['invoice_number', 'number', 'reference'])); $day = wf_day(wf_f($r, ['invoice_date', 'date']));
    if ($ref === '' || $day === '') { $n['skip']++; continue; }
    $invById[(string)($r['id'] ?? '')] = $ref;
    if (isset($sys[$ref]) || !$own('inv', $ref)) { $n['dup']++; $dupL[] = $ref; continue; }
    if ($held('inv', $ref)) { $n['kept']++; continue; }
    $code = $codeOf(wf_cid_of($r)); if ($code === '') { $n['skip']++; continue; }
    $tot = wf_amt(wf_f($r, ['amount', 'total', 'total_amount', 'grand_total'], 0)); $tax = wf_amt(wf_f($r, ['tax_amount', 'total_tax', 'vat_amount'], 0));
    $bal = wf_f($r, ['balance', 'amount_due', 'due_amount', 'outstanding_amount'], null); $bal = $bal === null ? $tot : wf_amt($bal); $bal = max(0, min($tot, $bal));
    $due = wf_day(wf_f($r, ['invoice_due_date', 'due_date'])) ?: qy_add($day, '+1 month');
    $rec = ['ref' => $ref, 'date' => $day, 'code' => $code, 'desc' => sigma_clean((string)wf_f($r, ['notes', 'reference', 'description'], ''), 300), 'net' => round($tot - $tax, 2), 'vat' => $tax, 'total' => $tot,
      'paid' => round($tot - $bal, 2), 'due' => $bal, 'ret' => 0.0, 'status' => sigma_clean($st, 30), 'draft' => $st === 'DRAFT' || $type === 'PREPAYMENT', 'due_on' => $due, 'ret_on' => qy_add($day, '+1 year'), 'at' => $now, 'src' => 'wafeq', 'wid' => (string)($r['id'] ?? '')];
    $n[isset($d['inv'][$ref]) ? 'inv_upd' : 'inv_new']++; $d['inv'][$ref] = $rec;
    if (count($sample) < 6) $sample[] = ['k' => 'فاتورة', 'ref' => $ref, 'date' => $day, 'name' => $d['cus'][$code]['name'] ?? '', 'total' => $tot, 'rem' => $bal];
  }
  foreach ($P['crn'] ?? [] as $r) {
    $st = strtoupper((string)wf_f($r, ['status'], '')); if (in_array($st, ['VOID', 'VOIDED', 'CANCELLED', 'CANCELED', 'DELETED', 'DRAFT'], true)) { $n['other']++; continue; }
    $ref = wf_ref(wf_f($r, ['credit_note_number', 'number', 'reference'])); $day = wf_day(wf_f($r, ['credit_note_date', 'date', 'issue_date']));
    if ($ref === '' || $day === '') { $n['skip']++; continue; }
    if (!$own('crn', $ref)) { $n['dup']++; $dupL[] = $ref; continue; }
    if ($held('crn', $ref)) { $n['kept']++; continue; }
    $code = $codeOf(wf_cid_of($r)); if ($code === '') { $n['skip']++; continue; }
    $tot = wf_amt(wf_f($r, ['amount', 'total', 'total_amount'], 0)); $tax = wf_amt(wf_f($r, ['tax_amount', 'total_tax'], 0));
    $d['crn'][$ref] = ['ref' => $ref, 'date' => $day, 'code' => $code, 'desc' => sigma_clean((string)wf_f($r, ['notes', 'reference'], ''), 300), 'net' => round($tot - $tax, 2), 'vat' => $tax, 'total' => $tot,
      'due' => wf_amt(wf_f($r, ['balance', 'amount_due'], 0)), 'status' => sigma_clean($st, 30), 'at' => $now, 'src' => 'wafeq', 'wid' => (string)($r['id'] ?? '')]; $n['crn']++;
  }
  foreach ($P['pay'] ?? [] as $r) {
    // customer payments only: a payment settling invoices, or from a customer; payments on bills (purchases) are left out
    $alloc = (array)wf_f($r, ['invoice_payments', 'allocations'], []); $bills = (array)wf_f($r, ['bill_payments'], []);
    $pt = strtoupper((string)wf_f($r, ['type', 'payment_type', 'direction'], ''));
    if ($bills || in_array($pt, ['SUPPLIER', 'OUTGOING', 'BILL', 'PAYMENT_MADE', 'VENDOR'], true) || (!$alloc && !in_array($pt, ['CUSTOMER', 'INCOMING', 'RECEIVED', 'PAYMENT_RECEIVED'], true))) { $n['other']++; continue; }
    $ref = wf_ref(wf_f($r, ['payment_number', 'number', 'reference'])) ?: ('WFP-' . strtoupper(substr(hash('sha256', (string)($r['id'] ?? '')), 0, 8)));
    $day = wf_day(wf_f($r, ['date', 'payment_date']));
    if ($day === '') { $n['skip']++; continue; }
    if (!$own('rcpt', $ref)) { $n['dup']++; $dupL[] = $ref; continue; }
    if ($held('rcpt', $ref)) { $n['kept']++; continue; }
    $code = $codeOf(wf_cid_of($r)); if ($code === '') { $n['skip']++; continue; }
    $al = []; foreach ($alloc as $a) if (is_array($a)) { $iv = $a['invoice'] ?? ''; $iv = is_array($iv) ? ($iv['invoice_number'] ?? ($invById[(string)($iv['id'] ?? '')] ?? '')) : ($invById[(string)$iv] ?? ''); if ($iv !== '') $al[$iv] = round(($al[$iv] ?? 0) + wf_amt($a['amount'] ?? 0), 2); }
    $amt = wf_amt(wf_f($r, ['amount', 'total'], 0)); if ($amt <= 0) { $n['skip']++; continue; }
    $d['rcpt'][$ref] = ['ref' => $ref, 'date' => $day, 'code' => $code, 'party' => $d['cus'][$code]['name'] ?? '', 'desc' => $al ? 'سداد فواتير ' . implode('، ', array_keys($al)) : 'دفعة من العميل', 'amount' => $amt,
      'unalloc' => round(max(0, $amt - array_sum($al)), 2), 'alloc' => $al, 'at' => $now, 'src' => 'wafeq', 'wid' => (string)($r['id'] ?? '')]; $n['rcpt']++;
  }
  $d['imports'][] = ['at' => $now, 'by' => $who, 'file' => 'وافق', 'n' => $n];
  return [$d, $n, $sample, array_slice(array_values(array_unique($dupL)), 0, 40)];
}

// automatic pull, once the main admin turned it on: run when he opens «كل الحسابات» or «ربط وافق» and the last pull is older than WF_AUTO_MIN.
// Brings in only what Wafeq has new or changed, with the same rules as a confirmed pull. Returns a line for the page, or ''.
function wf_auto_pull() {
  $ws = wf_state(); if (!$ws['has'] || !$ws['auto'] || strtotime($ws['last'] ?: '2000-01-01') >= time() - WF_AUTO_MIN * 60) return '';
  wf_state_put(['last' => date('c')]); [$P, $e] = wf_pull(wf_key());
  if ($P === null) { wf_state_put(['err' => $e]); return 'السحب التلقائي من وافق ما اشتغلش: ' . $e; }
  $cls = crm_clients(); $before = count($cls); [$ND, $n] = wf_plan($P, 'سحب تلقائي من وافق', $cls); wf_state_put(['n' => $n, 'err' => '']);
  $new = $n['inv_new'] + $n['inv_upd'] + $n['rcpt'] + $n['crn'] + $n['cl_new'];
  if (!$new) return '';
  $old = qy_all(); $strip = function ($d) { $o = []; foreach (['inv', 'rcpt', 'crn', 'cus'] as $k) foreach ($d[$k] as $r => $x) { unset($x['at']); $o[$k][$r] = $x; } return json_encode($o); };
  $chg = $strip($old) !== $strip($ND);
  if (!$chg && count($cls) === $before) return '';
  qy_backup_today(); qy_put($ND); if (count($cls) !== $before) crm_clients_put($cls);
  sg_audit('سحب تلقائي من وافق', 'إدخال', $n['inv_new'] . ' فاتورة جديدة، ' . $n['inv_upd'] . ' محدثة، ' . $n['rcpt'] . ' سند، ' . $n['crn'] . ' إشعار، ' . $n['cl_new'] . ' عميل جديد');
  return '';
}
