<?php
// Qoyod (قيود) → the accounts page, through Qoyod's API, one way only (Ahmed, 20 Dec 2026: «اي حركه ... للمبيعات فقط تسجل علي الصفحه»,
// «لاتزيد» on the other side; his sales are on Qoyod). Only GET requests are ever sent: a Qoyod key has no read-only setting, so this file
// has no code that sends anything else. Sales only: customers, sales invoices, receipts and credit notes; purchases, bills and expenses
// are not read. The main admin types the key himself in the admin; it is kept in a protected file on the server and never shown back.
// What comes in goes through the same import as the Qoyod file upload (qy_import), with the same rules: a document is kept by its Qoyod
// number, a document deleted in the admin is never touched, an invoice edited or renumbered in the admin keeps the admin's changes but still
// takes its paid and remaining amounts from Qoyod (23 Dec 2026), and a document already brought in only gets its paid and remaining amounts refreshed.
if (!defined('SIGMA_DATA')) exit;
require_once __DIR__ . '/legacy-lib.php'; require_once __DIR__ . '/qy-lib.php'; require_once __DIR__ . '/crm-lib.php';
const QA_KEY_FILE = 'qoyod-key.json';
const QA_PEND_FILE = 'qoyod-pending.json';
const QA_API = 'https://api.qoyod.com/2.0/';
const QA_AUTO_MIN = 30; // minutes between automatic pulls once the first pull was confirmed

function qa_key() { return (string)(sigma_json(QA_KEY_FILE)['key'] ?? ''); }
function qa_state() { $k = sigma_json(QA_KEY_FILE); return ['has' => ($k['key'] ?? '') !== '', 'at' => $k['at'] ?? '', 'by' => $k['by'] ?? '', 'last' => $k['last'] ?? '', 'auto' => !empty($k['auto']), 'err' => $k['err'] ?? '', 'n' => $k['n'] ?? []]; }
function qa_state_put($ch) { sigma_json_put(QA_KEY_FILE, array_merge(sigma_json(QA_KEY_FILE), $ch)); @chmod(SIGMA_DATA . '/' . QA_KEY_FILE, 0600); }

// one GET; returns [decoded body, '', http code] or [null, error in Arabic, http code]. Tests point QA_TEST_API at a local stand-in.
function qa_get($path, $key) {
  $base = getenv('QA_TEST_API') ?: QA_API; $url = $base . ltrim($path, '/');
  $ch = curl_init($url);
  curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPGET => true, CURLOPT_TIMEOUT => 25, CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_FOLLOWLOCATION => false,
    CURLOPT_HTTPHEADER => ['API-KEY: ' . $key, 'Accept: application/json']]);
  $body = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); $err = curl_error($ch); curl_close($ch);
  if ($body === false) return [null, 'تعذّر الوصول إلى قيود: ' . $err, 0];
  if ($code === 401 || $code === 403) return [null, 'قيود رفض المفتاح (' . $code . '). تأكد أنك نسخته كاملاً من «الإعدادات العامة».', $code];
  if ($code === 429) return [null, 'طلب قيود الانتظار قليلاً قبل السحب مرة أخرى.', $code];
  if ($code >= 400) return [null, 'قيود رد بخطأ ' . $code . '.', $code];
  $j = json_decode($body, true); return is_array($j) ? [$j, '', $code] : [null, 'رد قيود غير مفهوم.', $code];
}
// the rows of a list answer: {"invoices": [...]}, {"data": [...]} or a bare list
function qa_rows($j, $res) {
  if (array_is_list($j)) return $j;
  foreach ([$res, rtrim($res, 's'), 'data', 'results', 'items'] as $k) if (isset($j[$k]) && is_array($j[$k]) && array_is_list($j[$k])) return $j[$k];
  foreach ($j as $v) if (is_array($v) && array_is_list($v) && $v && is_array($v[0])) return $v;
  return [];
}
// every page of one list; a list Qoyod does not offer (404) comes back empty with a note
function qa_list($res, $key, $max = 60) {
  $out = []; $seen = [];
  for ($p = 1; $p <= $max; $p++) {
    [$j, $e, $code] = qa_get($res . '?page=' . $p . '&per_page=100', $key);
    // a page after the last one can come back as «not found» (404): that is the end of the list, not an error
    if ($j === null) { if ($code === 404) return $p === 1 ? [[], 'missing'] : [$out, '']; return [null, $e]; }
    $rows = qa_rows($j, $res); if (!$rows) break;
    $sig = md5(json_encode(array_column($rows, 'id'))); if (isset($seen[$sig])) break; $seen[$sig] = 1; // a server that ignores paging
    foreach ($rows as $r) if (is_array($r)) $out[] = $r;
    // Qoyod may send fewer than asked per page, so the next page is read until one comes back empty
  }
  return [$out, ''];
}
function qa_f($r, $keys, $def = '') { foreach ((array)$keys as $k) { $v = $r; foreach (explode('.', $k) as $p) { if (!is_array($v) || !array_key_exists($p, $v)) { $v = null; break; } $v = $v[$p]; } if ($v !== null && $v !== '' && !is_array($v)) return $v; } return $def; }

// pull the sales lists (GET only) and shape them like a Qoyod export file, so the same import reads them
function qa_pull($key) {
  $R = []; $miss = [];
  foreach (['customers' => 'العملاء', 'invoices' => 'الفواتير', 'receipts' => 'سندات القبض', 'credit_notes' => 'الإشعارات الدائنة'] as $res => $lb) {
    [$rows, $e] = qa_list($res, $key);
    if ($rows === null) return [null, $lb . ': ' . $e];
    if ($e === 'missing') { if ($res === 'invoices') return [null, 'لم يُرجع قيود قائمة الفواتير.']; $miss[] = $lb; }
    $R[$res] = $rows;
  }
  // customers: a code like the one in Qoyod's file (CUS021), else one made from Qoyod's id
  $cus = []; $P = ['cus' => [], 'inv' => [], 'rcpt' => [], 'crn' => [], 'miss' => $miss];
  foreach ($R['customers'] as $c) {
    $id = (string)qa_f($c, ['id']); $name = trim((string)qa_f($c, ['name', 'organization', 'display_name']));
    $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string)qa_f($c, ['code', 'reference', 'customer_code'])));
    if (!preg_match('/^[A-Z]{2,5}\d{1,6}$/', $code)) $code = $id !== '' && ctype_digit($id) ? 'CUS' . str_pad($id, 3, '0', STR_PAD_LEFT) : '';
    if ($code === '' || $name === '') continue;
    $cus[$id] = [$code, $name]; $P['cus'][] = ['code' => $code, 'name' => $name, 'status' => (string)qa_f($c, ['status'])];
  }
  $party = function ($r) use ($cus) { $id = (string)qa_f($r, ['contact_id', 'customer_id', 'contact.id', 'customer.id']); if (isset($cus[$id])) return $cus[$id][1] . ' (' . $cus[$id][0] . ')';
    $nm = (string)qa_f($r, ['contact_name', 'customer_name', 'contact.name', 'customer.name']); return $nm; };
  foreach ($R['invoices'] as $i) {
    $tot = (float)qa_f($i, ['total', 'total_amount', 'grand_total'], 0); $tax = (float)qa_f($i, ['tax_amount', 'total_tax', 'vat_amount'], 0);
    $P['inv'][] = ['ref' => (string)qa_f($i, ['reference', 'ref', 'number']), 'date' => substr((string)qa_f($i, ['issue_date', 'date', 'invoice_date']), 0, 10), 'party' => $party($i),
      'desc' => (string)qa_f($i, ['description', 'notes']), 'net' => (string)qa_f($i, ['total_without_tax', 'subtotal', 'net_total'], round($tot - $tax, 2)), 'vat' => (string)$tax, 'total' => (string)$tot,
      'paid' => (string)qa_f($i, ['paid_amount', 'paid'], 0), 'due' => (string)qa_f($i, ['due_amount', 'remaining_amount', 'due'], 0), 'status' => qa_status((string)qa_f($i, ['status']))];
  }
  foreach ($R['receipts'] as $r) {
    $kind = strtolower((string)qa_f($r, ['kind', 'type', 'receipt_type'])); // money in from a customer only; «صرف» (paid out) is left out
    if ($kind !== '' && preg_match('/paid|payment_out|out|expense|supplier|vendor|صرف/u', $kind) && !preg_match('/received|in\b|قبض/u', $kind)) continue;
    $P['rcpt'][] = ['ref' => (string)qa_f($r, ['reference', 'ref', 'number']), 'date' => substr((string)qa_f($r, ['date', 'issue_date']), 0, 10), 'party' => $party($r),
      'desc' => (string)qa_f($r, ['description', 'notes']), 'type' => 'سند قبض', 'amount' => (string)qa_f($r, ['amount', 'total'], 0), 'unalloc' => (string)qa_f($r, ['unallocated_amount', 'unallocated'], 0)];
  }
  foreach ($R['credit_notes'] as $c) {
    $tot = (float)qa_f($c, ['total', 'total_amount'], 0); $tax = (float)qa_f($c, ['tax_amount', 'total_tax'], 0);
    $P['crn'][] = ['ref' => (string)qa_f($c, ['reference', 'ref', 'number']), 'date' => substr((string)qa_f($c, ['issue_date', 'date']), 0, 10), 'party' => $party($c),
      'desc' => (string)qa_f($c, ['description', 'notes']), 'net' => (string)round($tot - $tax, 2), 'vat' => (string)$tax, 'total' => (string)$tot, 'due' => (string)qa_f($c, ['due_amount', 'remaining_amount'], 0), 'status' => qa_status((string)qa_f($c, ['status']))];
  }
  return [$P, ''];
}
// Qoyod's English statuses in the words its file uses, so a draft is read as a draft
function qa_status($s) { $l = strtolower($s); return str_contains($l, 'draft') ? 'مسودة' : ($l === 'paid' ? 'مدفوعة' : ($l === 'partially_paid' || $l === 'partially paid' ? 'مدفوعة جزئياً' : ($l === 'approved' ? 'معتمدة' : $s))); }

// what a pull would do, on a copy: [new store, counts, sample of new invoices, numbers left as they are]
function qa_plan($P, $who, &$cls) {
  $before = qy_all(); [$d, $n] = qy_import($P, $who, $cls, 'قيود (ربط)');
  $sample = []; foreach ($d['inv'] as $ref => $i) if (!isset($before['inv'][$ref]) && count($sample) < 6) $sample[] = ['ref' => $ref, 'date' => $i['date'], 'name' => $d['cus'][$i['code']]['name'] ?? '', 'total' => $i['total'], 'rem' => $i['due'] + $i['ret']];
  $chg = 0; foreach ($d['inv'] as $ref => $i) if (isset($before['inv'][$ref]) && (abs($before['inv'][$ref]['paid'] - $i['paid']) > 0.009 || abs($before['inv'][$ref]['due'] - $i['due']) > 0.009)) $chg++;
  $n['paid_chg'] = $chg; $n['rcpt_new'] = count(array_diff_key($d['rcpt'], $before['rcpt'])); $n['crn_new'] = count(array_diff_key($d['crn'], $before['crn']));
  return [$d, $n, $sample];
}
// automatic pull, once the main admin turned it on: when he opens «كل الحسابات» or «ربط قيود» and the last pull is older than QA_AUTO_MIN.
// Saves only when something changed. Returns a line for the page when the pull failed, or ''.
function qa_auto_pull() {
  $ws = qa_state(); if (!$ws['has'] || !$ws['auto'] || strtotime($ws['last'] ?: '2000-01-01') >= time() - QA_AUTO_MIN * 60) return '';
  qa_state_put(['last' => date('c')]); [$P, $e] = qa_pull(qa_key());
  if ($P === null) { qa_state_put(['err' => $e]); return 'لم يعمل السحب التلقائي من قيود: ' . $e; }
  $cls = crm_clients(); $nc = count($cls); $old = qy_all(); [$d, $n] = qa_plan($P, 'سحب تلقائي من قيود', $cls); qa_state_put(['n' => $n, 'err' => '']);
  $strip = function ($x) { $o = []; foreach (['inv', 'rcpt', 'crn', 'cus'] as $k) foreach ($x[$k] as $r => $v) { unset($v['at']); $o[$k][$r] = $v; } return json_encode($o); };
  if ($strip($old) === $strip($d) && count($cls) === $nc) return '';
  qy_backup_today(); qy_put($d); if (count($cls) !== $nc) crm_clients_put($cls);
  sg_audit('سحب تلقائي من قيود', 'إدخال', $n['inv_new'] . ' فاتورة جديدة، ' . $n['paid_chg'] . ' تغيّر سدادها، ' . $n['cl_new'] . ' عميل جديد');
  return '';
}
