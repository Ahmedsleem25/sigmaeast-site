<?php
if (!defined('SIGMA_DATA')) exit;
// Clients, company checks with Wathq, duplicate prevention, employee codes and commission (spec section 7).
// Nothing here sends a message to anyone. The Wathq key stays in api/data on the server and is never shown in a page.

const CRM_LEVELS = ['new' => 'طلب جديد غير موثق', 'verified' => 'شركة موثقة', 'approved' => 'عميل معتمد للتعامل'];
const CRM_LEVEL_C = ['new' => 'wr', 'verified' => 'pr', 'approved' => 'ok'];
const CRM_SRC = ['phone' => 'تلفون', 'whatsapp' => 'واتساب', 'visit' => 'زيارة موقع عمل', 'personal' => 'معرفة شخصية', 'website' => 'موقع الشركة'];
const CRM_CLOSED = ['تم التحصيل', 'ملغي'];

function crm_digits($s, $max = 20) { return substr(preg_replace('/\D/', '', strtr((string)$s, ['٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9'])), 0, $max); }
// company name for comparison: no company-type words, one form of hamza / taa marbuta / yaa, no spaces or punctuation
function crm_norm_name($s) {
  $s = mb_strtolower(trim((string)$s));
  $s = strtr($s, ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ٱ' => 'ا', 'ة' => 'ه', 'ى' => 'ي', 'ؤ' => 'و', 'ئ' => 'ي', 'ـ' => '']);
  $s = preg_replace('/[\x{064B}-\x{0652}]/u', '', $s);
  $s = preg_replace('/\b(شركه|الشركه|مؤسسه|موسسه|المؤسسه|للمقاولات|المقاولات|مقاولات|العامه|العامة|للتجاره|التجاريه|المحدوده|ذات|مسووليه|company|co|est|establishment|contracting|contractors|general|trading|llc|ltd|limited|for|the)\b/u', ' ', $s);
  return preg_replace('/[^\p{L}\p{N}]+/u', '', $s);
}
function crm_clients() { return sigma_json('clients.json'); }
function crm_clients_put($c) { sigma_json_put('clients.json', $c); }
function crm_req_status($id) { static $st = null; if ($st === null) $st = sigma_status_all(); return $st[$id]['s'] ?? 'جديد'; }

// what identifies a company or a contact in a request or client record
function crm_keys($x) {
  return ['unified' => crm_digits($x['unified'] ?? '', 10), 'cr' => crm_digits($x['cr'] ?? '', 10), 'vat' => crm_digits($x['vat'] ?? '', 15),
    'phone' => sigma_phone_wa($x['phone'] ?? ''), 'email' => strtolower(trim((string)($x['email'] ?? ''))), 'name' => crm_norm_name($x['name'] ?? ''),
    'nat' => strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string)($x['nat'] ?? '')))];
}
// strong = same company for sure (unified / CR / VAT number); others are reasons to warn
function crm_match($a, $b) {
  $A = crm_keys($a); $B = crm_keys($b); $why = [];
  foreach (['unified' => 'نفس الرقم الموحد', 'cr' => 'نفس رقم السجل التجاري', 'vat' => 'نفس الرقم الضريبي'] as $k => $l) if ($A[$k] !== '' && $A[$k] === $B[$k]) $why[] = $l;
  $strong = (bool)$why;
  if ($A['phone'] !== '' && $A['phone'] === $B['phone']) $why[] = 'نفس جوال مسؤول التواصل';
  if ($A['email'] !== '' && $A['email'] === $B['email']) $why[] = 'نفس البريد';
  if (mb_strlen($A['name']) >= 3 && $A['name'] === $B['name']) $why[] = 'نفس اسم الشركة بعد توحيد كتابته';
  elseif (mb_strlen($A['name']) >= 5 && mb_strlen($B['name']) >= 5 && (mb_strpos($A['name'], $B['name']) !== false || mb_strpos($B['name'], $A['name']) !== false)) $why[] = 'اسم شركة مشابه';
  if ($A['nat'] !== '' && $A['nat'] === $B['nat']) $why[] = 'نفس العنوان الوطني';
  return $why ? ['strong' => $strong, 'why' => $why] : null;
}
function crm_client_dupes($in, $clients = null, $skip = '') {
  $out = [];
  foreach ($clients ?? crm_clients() as $cid => $c) { if ($cid === $skip) continue; $m = crm_match($in, $c); if ($m) $out[$cid] = $m + ['c' => $c]; }
  uasort($out, fn($a, $b) => $b['strong'] <=> $a['strong']);
  return $out;
}
// an open request (not completed or cancelled) for the same phone or company
function crm_active_match($in, $reqs, $skipId = '') {
  foreach (array_reverse($reqs) as $r) {
    if (($r['id'] ?? '') === $skipId || in_array(crm_req_status($r['id'] ?? ''), CRM_CLOSED, true)) continue;
    $m = crm_match($in, $r); if ($m) return $m + ['r' => $r];
  }
  return null;
}
function crm_all_requests() {
  $f = SIGMA_DATA . '/requests.jsonl'; $o = [];
  $meta = crm_req_meta();
  if (is_file($f)) foreach (file($f, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $l) { $j = json_decode($l, true); if ($j) $o[] = crm_req($j, $meta); }
  return $o;
}
function crm_req_meta() { return sigma_json('reqmeta.json'); } // owner changes, client links, follow-ups (requests.jsonl stays append-only)
function crm_req_meta_put($m) { sigma_json_put('reqmeta.json', $m); }
// a request with its later changes applied
function crm_req($r, $meta = null) { $meta = $meta ?? crm_req_meta(); return array_merge($r, $meta[$r['id'] ?? ''] ?? []); }

// one request record from the website form or the employee form (same checks for both)
function crm_build_request($in, $source, $vid = '') {
  $name = sigma_clean($in['name'] ?? '', 120);
  $phone = sigma_phone_wa($in['phone'] ?? '');
  $city = qs_place(sigma_clean($in['city'] ?? '', 120));
  if (mb_strlen($name) < 2 || !preg_match('/^\d{9,15}$/', $phone) || mb_strlen($city) < 2) return null;
  // equipment rows: several machines, an asphalt crew, excavator attachments; older pages send one machine at the top level
  $rowsIn = is_array($in['items'] ?? null) && $in['items'] ? array_slice($in['items'], 0, 10) : [['eqId' => $in['eqId'] ?? '', 'eq' => $in['eq'] ?? '', 'qty' => $in['qty'] ?? 1, 'dn' => $in['dn'] ?? 1, 'du' => $in['du'] ?? 'month']];
  $items = [];
  foreach ($rowsIn as $x) {
    if (!is_array($x)) continue;
    $crew = !empty($x['crew']); $model = $crew ? '' : sigma_clean($x['eqId'] ?? '', 20); if (!isset(SIGMA_EQ[$model])) $model = '';
    // a paver or asphalt roller on its own is not offered: it becomes an asphalt crew, and the original choice is kept for the admin
    $asked = '';
    if (in_array($model, SIGMA_KIT_ONLY, true)) { $asked = SIGMA_EQ[$model]; $crew = true; $model = ''; }
    $du = array_key_exists($x['du'] ?? '', SIGMA_UNITS) ? $x['du'] : 'month';
    $dn = max(1, min(999, (int)($x['dn'] ?? 1)));
    if ($crew && $du !== 'day') { $dn = max(1, min(999, $dn * SIGMA_UNIT_DAYS[$du])); $du = 'day'; } // asphalt crew: daily rental only
    $att = in_array($model, SIGMA_ATT_MODELS, true) && in_array($x['att'] ?? '', ['breaker', 'bucket', 'both'], true) ? $x['att'] : '';
    $items[] = ['model' => $model, 'eq' => $crew ? SIGMA_CREW_LABEL : (SIGMA_EQ[$model] ?? sigma_clean($x['eq'] ?? '', 120)), 'crew' => $crew ? 1 : 0,
      'qty' => max(1, min(50, (int)($x['qty'] ?? 1))), 'dn' => $dn, 'du' => $du, 'att' => $att] + ($asked !== '' ? ['asked' => $asked] : []);
  }
  if (!$items) return null;
  $f0 = $items[0];
  $op = ($in['op'] ?? '') === 'without' ? 'without' : 'with';
  $cost = [];
  foreach (SIGMA_COST as $k => $label) {
    $v = $in['cost'][$k] ?? '';
    if ($op === 'without' && in_array($k, ['housing', 'food'], true)) $v = 'na';
    if (in_array($k, ['transport', 'diesel'], true)) $v = 'renter'; // always on the renter
    $cost[$k] = in_array($v, ['renter', 'sigma', 'na'], true) ? $v : 'renter';
  }
  $start = preg_match('/^\d{4}-\d{2}-\d{2}$/', $in['start'] ?? '') ? $in['start'] : '';
  $end = preg_match('/^\d{4}-\d{2}-\d{2}$/', $in['end'] ?? '') && (!$start || $in['end'] >= $start) ? $in['end'] : '';
  $email = filter_var(trim((string)($in['email'] ?? '')), FILTER_VALIDATE_EMAIL) ? strtolower(substr(trim($in['email']), 0, 120)) : '';
  // company details are collected as typed; nothing is checked with Wathq on submit (the admin does that later)
  $co = ['unified' => crm_digits($in['unified'] ?? '', 10), 'cr' => crm_digits($in['cr'] ?? '', 10), 'vat' => crm_digits($in['vat'] ?? '', 15),
    'nat' => strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', (string)($in['nat'] ?? '')), 0, 8)), 'cname' => sigma_clean($in['cname'] ?? '', 80), 'crole' => sigma_clean($in['crole'] ?? '', 60), 'email' => $email];
  $id = bin2hex(random_bytes(5));
  $no = 'SG-' . date('ymd') . '-' . strtoupper(substr($id, 0, 4));
  $rec = [
    'ts' => date('c'), 'v' => $vid, 'lang' => sigma_clean($in['l'] ?? '', 5), 'id' => $id, 'no' => $no, 'source' => $source,
    'name' => $name, 'phone' => $phone] + $co + [
    'equipment' => count($items) > 1 ? implode(' + ', array_map(fn($r) => $r['eq'] . ($r['qty'] > 1 ? ' × ' . $r['qty'] : ''), $items)) : $f0['eq'],
    'model' => $f0['model'], 'qty' => $f0['qty'], 'items' => $items,
    'city' => $city, 'site' => qs_place(sigma_clean($in['site'] ?? '', 200)), 'start' => $start, 'end' => $end,
    'dur_n' => $f0['dn'], 'dur_u' => $f0['du'], 'period' => $f0['du'] === 'project' ? 'حسب مدة المشروع' : $f0['dn'] . ' ' . SIGMA_UNITS[$f0['du']],
    'op' => $op, 'operator' => $op === 'with' ? 'مع مشغّل' : 'بدون مشغّل', 'cost' => $cost,
    'hours' => $op === 'with' ? max(0, min(24, (int)($in['hours'] ?? 0))) : 0, 'shifts' => $op === 'with' ? max(0, min(3, (int)($in['shifts'] ?? 0))) : 0,
    'note' => sigma_clean($in['note'] ?? '', 400), 'level' => 'new',
  ];
  return $rec;
}

// ---------- employees ----------
function crm_emp_users() { return array_filter(sigma_json('users.json'), fn($u) => !empty($u['emp'])); }
function crm_emp_by_code($code) {
  $code = strtoupper(trim((string)$code));
  if (!preg_match('/^EMP-\d{2,4}$/', $code)) return null;
  foreach (sigma_json('users.json') as $u) if (($u['emp'] ?? '') === $code && ($u['status'] ?? '') === 'active') return $u;
  return null;
}
function crm_next_emp($users) { $n = 0; foreach ($users as $u) if (preg_match('/^EMP-(\d+)$/', $u['emp'] ?? '', $m)) $n = max($n, (int)$m[1]); return sprintf('EMP-%02d', $n + 1); }
function crm_emp_link($code) { return SIGMA_SITE . '/?ref=' . rawurlencode($code) . '#quote'; }
function crm_user_name($uid) { $u = sigma_json('users.json')[$uid] ?? null; return $u ? ($u['name'] ?: ($u['emp'] ?? '')) . (!empty($u['emp']) ? ' (' . $u['emp'] . ')' : '') : ''; }

// who owns a new request: the first owner of an open request or of a known client wins over a later link or entry
function crm_owner_for($in, $reqs, $clients, $wanted) {
  $hit = crm_active_match($in, $reqs);
  if ($hit && !empty($hit['r']['owner'])) return ['owner' => $hit['r']['owner'], 'by' => 'طلب نشط سابق', 'dup' => $hit];
  foreach (crm_client_dupes($in, $clients) as $cid => $d) if ($d['strong'] && !empty($d['c']['owner'])) return ['owner' => $d['c']['owner'], 'by' => 'عميل مسجل باسم موظف', 'client' => $cid, 'dup' => $hit];
  return ['owner' => $wanted, 'by' => $wanted ? 'أول من سجّل' : '', 'dup' => $hit];
}

// ---------- commission ----------
// rate is a placeholder until Ahmed decides it (spec section 12); null means not set
function crm_comm_rate() { $s = sigma_json('commission.json'); return isset($s['rate']) && $s['rate'] !== '' ? (float)$s['rate'] : null; }
// net rental of a quote: equipment, attachments and operator lines only; no VAT, transport, diesel or pass-through items
function crm_comm_base($q) {
  $b = 0;
  foreach ($q['items'] ?? [] as $it) {
    if (($it['who'] ?? '') !== 'sigma') continue;
    $k = $it['k'] ?? ''; if ($k === '') $k = preg_match('/^(إيجار|مشغّل|مشغل|ملحق)/u', $it['label'] ?? '') ? 'rent' : '';
    if (in_array($k, ['rent', 'op', 'att'], true)) $b += $it['qty'] * $it['units'] * $it['price'];
  }
  $sub = 0; foreach ($q['items'] ?? [] as $it) if (($it['who'] ?? '') === 'sigma') $sub += $it['qty'] * $it['units'] * $it['price'];
  $disc = (float)($q['discount'] ?? 0); if ($disc > 0 && $sub > 0) $b -= $b / $sub * min($disc, $sub); // discount shared in proportion
  return round(max(0, $b), 2);
}
// share of the quote collected so far, from the instalments marked paid
function crm_collected_pct($q) { return 0; } // unused; payments are receipts only (23 Dec 2026)

// ---------- Wathq ----------
// settings: base address of the commercial registration service and the key, kept in api/data only
function crm_wathq_cfg() { return sigma_json('wathq.json') + ['url' => '', 'key' => '', 'on' => false]; }
function crm_wathq_ready() { $c = crm_wathq_cfg(); return !empty($c['on']) && $c['key'] !== '' && preg_match('#^https://[a-z0-9.-]+\.wathq\.sa/#i', $c['url']); }
function crm_wathq_rate_ok($limit = 20) { // per hour, for the whole admin
  $f = SIGMA_DATA . '/wathq-rate.json'; $h = date('YmdH'); $r = is_file($f) ? (json_decode(file_get_contents($f), true) ?: []) : [];
  if (($r['h'] ?? '') !== $h) $r = ['h' => $h, 'n' => 0];
  if ($r['n'] >= $limit) return false;
  $r['n']++; file_put_contents($f, json_encode($r), LOCK_EX); return true;
}
// returns ['ok'=>bool, 'card'=>[...], 'from'=>'cache'|'wathq', 'err'=>text]
function crm_wathq_lookup($num, $force = false) {
  $num = crm_digits($num, 10);
  if (!preg_match('/^(7\d{9}|\d{10})$/', $num)) return ['ok' => false, 'err' => 'اكتب الرقم الموحد (يبدأ بـ 7) أو رقم السجل من 10 أرقام.'];
  $cache = sigma_json('wathq-cache.json');
  if (!$force && isset($cache[$num]) && strtotime($cache[$num]['at']) > time() - 86400 * 7) return ['ok' => true, 'card' => $cache[$num]['card'], 'from' => 'cache', 'at' => $cache[$num]['at']];
  if (!crm_wathq_ready()) return ['ok' => false, 'err' => 'ربط واثق غير مفعّل بعد (ينتظر الاشتراك ومفتاح الربط). أدخل بيانات الشركة يدوياً من السجل، ويستمر الطلب.', 'manual' => true];
  if (!crm_wathq_rate_ok()) return ['ok' => false, 'err' => 'وصلت إلى حد الاستعلامات في هذه الساعة. أدخل البيانات يدوياً أو حاول لاحقاً.', 'manual' => true];
  $c = crm_wathq_cfg();
  $ctx = stream_context_create(['http' => ['method' => 'GET', 'timeout' => 12, 'ignore_errors' => true, 'header' => "apiKey: {$c['key']}\r\nAccept: application/json\r\n"]]);
  $raw = @file_get_contents(rtrim($c['url'], '/') . '/' . $num, false, $ctx);
  $code = 0; foreach ($http_response_header ?? [] as $h) if (preg_match('#^HTTP/\S+\s+(\d{3})#', $h, $m)) $code = (int)$m[1];
  $j = $raw ? json_decode($raw, true) : null;
  if ($code !== 200 || !is_array($j)) return ['ok' => false, 'err' => 'واثق لم يرد الآن' . ($code ? ' (رمز ' . $code . ')' : '') . '. أدخل البيانات يدوياً من السجل حتى لا يقف الطلب.', 'manual' => true];
  $card = crm_wathq_card($j, $num);
  $cache[$num] = ['at' => date('c'), 'card' => $card]; sigma_json_put('wathq-cache.json', $cache);
  return ['ok' => true, 'card' => $card, 'from' => 'wathq', 'at' => date('c')];
}
// pick the usual fields from the response; anything unknown is kept as is for the admin to read
function crm_wathq_card($j, $num) {
  $g = function (...$keys) use ($j) { foreach ($keys as $k) { $v = $j; foreach (explode('.', $k) as $p) { if (!is_array($v) || !array_key_exists($p, $v)) { $v = null; break; } $v = $v[$p]; } if ($v !== null && $v !== '' && !is_array($v)) return (string)$v; } return ''; };
  $list = function ($k) use ($j) { $o = []; foreach ((array)($j[$k] ?? []) as $p) if (is_array($p)) $o[] = trim(($p['name'] ?? '') . ' ' . (!empty($p['relation']['name']) ? '(' . $p['relation']['name'] . ')' : '')); return array_values(array_filter($o)); };
  return ['num' => $num, 'name' => $g('crName', 'name', 'crEntityName'), 'unified' => $g('crNationalNumber', 'unifiedNumber', 'crMainNumber'), 'cr' => $g('crNumber', 'crMainNumber'),
    'status' => $g('status.name', 'status'), 'type' => $g('businessType.name', 'entityType.name'), 'issue' => $g('issueDate', 'issueDateGregorian'), 'expiry' => $g('expiryDate', 'expiryDateGregorian', 'confirmationDate'),
    'activity' => $g('activities.description', 'activities.0.name', 'activity'), 'city' => $g('location.name', 'address.city', 'headquarterCityName'),
    'parties' => array_merge($list('parties'), $list('managers')), 'raw' => $j];
}

// ---------- commission rules (spec 7.4) ----------
// when the quote was first issued or sent: the first issued version, or the first move to «أُرسل العرض»
function crm_quote_at($id) {
  $t = []; foreach (sd_versions($id) as $v) if (!empty($v['at'])) $t[] = $v['at'];
  foreach (sigma_status_all()[$id]['hist'] ?? [] as $h) if (($h['to'] ?? '') === 'أُرسل العرض') $t[] = $h['at'];
  return $t ? min(array_map(fn($x) => date('c', strtotime($x)), $t)) : '';
}
// since when the current owner holds the request: the admin change that gave it to him, or the request's own time
function crm_owner_since($r) {
  $at = $r['ts'] ?? ''; foreach ($r['owner_hist'] ?? [] as $h) if (($h['to'] ?? '') === ($r['owner'] ?? '')) $at = $h['at'];
  return $at ? date('c', strtotime($at)) : '';
}
// who shares the commission of a request: the admin split (set before the quote), otherwise the owner alone
function crm_comm_shares($r) {
  if (!empty($r['split']) && is_array($r['split'])) return $r['split'];
  return !empty($r['owner']) ? [$r['owner'] => 100] : [];
}
// commission lines of one employee in a month: money collected that month (instalments, or monthly invoice payments) on requests he shares,
// with negative lines for refunds made that month. No commission when he was given the request after the quote went out.
function crm_comm_lines($uid, $mon, $allReq, $quotes, $invAll, $rate) {
  $o = [];
  foreach ($allReq as $r) {
    $sh = crm_comm_shares($r); if (!isset($sh[$uid]) || empty($quotes[$r['id']])) continue;
    $share = (float)$sh[$uid]; $q = $quotes[$r['id']];
    $since = empty($r['split']) ? crm_owner_since($r) : ($r['split_at'] ?? ''); $qat = crm_quote_at($r['id']);
    $late = $qat !== '' && $since !== '' && $since > $qat;
    $row = fn($label, $date, $part, $kind) => ['no' => $r['no'] ?? $r['id'], 'id' => $r['id'], 'name' => $r['name'] ?? '', 'label' => $label, 'paid' => $date, 'kind' => $kind, 'share' => $share,
      'part' => $late ? 0 : round($part * $share / 100, 2), 'note' => $late ? 'لا عمولة: سُجل الطلب باسم الموظف بعد إصدار العرض' : ''];
    $invs = array_filter($invAll, fn($v) => $v['qid'] === $r['id'] && $v['state'] !== 'void');
    if ($invs) {
      foreach ($invs as $v) {
        $tot = (float)$v['T']['total']; if ($tot <= 0) continue; $cb = inv_comm_base($v);
        foreach ($v['pays'] ?? [] as $p) if (substr($p['date'], 0, 7) === $mon) $o[] = $row('سداد فاتورة ' . $v['no'], $p['date'], $cb * $p['amount'] / $tot, 'pay');
        foreach ($v['refunds'] ?? [] as $p) if (substr($p['date'], 0, 7) === $mon) $o[] = $row('رد من فاتورة ' . $v['no'], $p['date'], -$cb * $p['amount'] / $tot, 'refund');
      }
    } else {
      $base = crm_comm_base($q); $tot = qs_totals($q)['total'];
      foreach ([] as $i) { // typed instalment dates are never payments (Ahmed, 23 Dec 2026); payments are receipts only
        if (!empty($i['paid']) && substr($i['paid'], 0, 7) === $mon) $o[] = $row($i[0] ?? '', $i['paid'], $base * (float)($i[1] ?? 0) / 100, 'pay');
        if (!empty($i['refund']) && substr($i['refund']['date'], 0, 7) === $mon && $tot > 0) $o[] = $row('رد من ' . ($i[0] ?? ''), $i['refund']['date'], -$base * $i['refund']['amt'] / $tot, 'refund');
      }
    }
  }
  foreach ($o as &$l) $l['comm'] = $rate === null ? null : round($l['part'] * $rate / 100, 2); unset($l);
  usort($o, fn($a, $b) => strcmp($a['paid'], $b['paid']));
  return $o;
}
