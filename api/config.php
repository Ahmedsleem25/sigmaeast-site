<?php
// Sigma site backend settings. Change the admin password from the dashboard.
define('SIGMA_DATA', __DIR__ . '/data');
define('SIGMA_PW_FILE', SIGMA_DATA . '/admin.hash');
define('SIGMA_DEFAULT_HASH', '$2y$10$WcwSgvqAeZU5UYGIthR/Mum77/S76QhIPnrvMolaQ2g760c4joQc.');
date_default_timezone_set('Asia/Riyadh');
if (!is_dir(SIGMA_DATA)) { @mkdir(SIGMA_DATA, 0750, true); }
if (!file_exists(SIGMA_DATA . '/.htaccess')) { @file_put_contents(SIGMA_DATA . '/.htaccess', "Require all denied\nDeny from all\n"); }
function sigma_hash() { return file_exists(SIGMA_PW_FILE) ? trim(file_get_contents(SIGMA_PW_FILE)) : SIGMA_DEFAULT_HASH; }
function sigma_read($name) {
  $f = SIGMA_DATA . '/' . $name; $out = [];
  if (!file_exists($f)) return $out;
  foreach (file($f, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $l) { $r = json_decode($l, true); if ($r) $out[] = $r; }
  return $out;
}
function sigma_append($name, $rec) { file_put_contents(SIGMA_DATA . '/' . $name, json_encode($rec, JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND | LOCK_EX); }
function sigma_clean($s, $n = 200) { return mb_substr(trim(strip_tags((string)$s)), 0, $n); }

// ---------- shared settings for quotes and admin sign-in ----------
define('SIGMA_MAIL_DOMAIN', 'sigmaeast.com');
define('SIGMA_SITE', 'https://www.sigmaeast.com');
const SIGMA_EQ = [
  'SG27-C5' => 'جريدر SHANTUI SG27-C5', 'SE220' => 'حفار SHANTUI SE220', 'SR12-B6' => 'رصاصة ترابية SHANTUI SR12-B6',
  'STR100C-8C' => 'رصاصة استيل SANY STR100C-8C', 'SPR160C-8' => 'رصاصة كفرات أسفلت SANY SPR160C-8', 'SSP90C-8C' => 'فرادة أسفلت SANY SSP90C-8C',
  'SPS60-C6' => 'فرادة أسفلت SHANTUI SPS60-C6',
  '18 TON' => 'تنكر مياه ماركة مان 18 طن', // water tanker, MAN 2004 (Ahmed, Dec 16 2026); the Isuzu «وايت رش MC» (sprays MC1/RC2/MC70) is shown on the site but is not a form choice
];
// machines no longer offered (Dec 2026: the asphalt milling machine was removed). Kept only so older requests and quotes still read well.
const SIGMA_EQ_OLD = ['SCM2000C-10R' => 'ماكينة كشط أسفلت SANY SCM2000C-10R'];
function sigma_eq_name($m) { return SIGMA_EQ[$m] ?? SIGMA_EQ_OLD[$m] ?? ''; }
const SIGMA_COST = ['transport' => 'التحميل والنقل ذهاباً وإياباً', 'housing' => 'سكن المشغّل', 'food' => 'إعاشة المشغّل', 'diesel' => 'ديزل المعدة'];
const SIGMA_UNITS = ['day' => 'يوم', 'week' => 'أسبوع', 'month' => 'شهر', 'project' => 'حسب مدة المشروع'];
const SIGMA_UNIT_DAYS = ['day' => 1, 'week' => 7, 'month' => 30, 'project' => 30];
// excavator attachments: each has its own price in the admin rates page
const SIGMA_ATT = ['breaker' => 'الدقاق (الهامر)', 'bucket' => 'الباكت'];
const SIGMA_ATT_MODELS = ['SE220'];
// asphalt crew requested from the website: paver + double steel roller + pneumatic tyre roller
const SIGMA_CREW = ['SSP90C-8C', 'STR100C-8C', 'SPR160C-8'];
const SIGMA_CREW_LABEL = 'طقم أسفلت كامل';
// the asphalt crew is rented by the day only (no weekly or monthly rental), and paid at least every week (Ahmed, Dec 16 2026)
const SIGMA_CREW_PAY_DAYS = 7;
const SIGMA_CREW_RULE = 'طقم الأسفلت بالإيجار اليومي فقط، والدفع كل أسبوع على الأكثر.';
// pavers and asphalt rollers are rented to clients only as part of an asphalt crew, never on their own (Ahmed, Dec 16 2026)
const SIGMA_KIT_ONLY = ['SSP90C-8C', 'SPS60-C6', 'STR100C-8C', 'SPR160C-8'];

// random server secret, created once, never in the repository
function sigma_secret() {
  $f = SIGMA_DATA . '/app.secret';
  if (!file_exists($f)) { file_put_contents($f, bin2hex(random_bytes(32)), LOCK_EX); @chmod($f, 0600); }
  return trim(file_get_contents($f));
}
function sigma_json($name, $def = []) { $f = SIGMA_DATA . '/' . $name; return file_exists($f) ? (json_decode(file_get_contents($f), true) ?: $def) : $def; }
function sigma_json_put($name, $data) { file_put_contents(SIGMA_DATA . '/' . $name, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX); }
// request statuses (spec 7.3). Older names saved before December 2026 are read as the new ones.
const SIGMA_STATUSES = ['جديد', 'قيد التسعير', 'أُرسل العرض', 'وافق العميل', 'طلب تعديل', 'تم التسليم', 'تم التحصيل', 'ملغي'];
const SIGMA_ST_OLD = ['تم الرد' => 'قيد التسعير', 'أُرسل عرض سعر' => 'أُرسل العرض', 'مؤكد' => 'وافق العميل', 'مكتمل' => 'تم التسليم'];
const SIGMA_ST_WON = ['وافق العميل', 'تم التسليم', 'تم التحصيل']; // the client approved: billed, counted as won
function sigma_st($s) { $s = (string)$s; return SIGMA_ST_OLD[$s] ?? (in_array($s, SIGMA_STATUSES, true) ? $s : 'جديد'); }
function sigma_status_all() { $a = sigma_json('status.json'); foreach ($a as &$x) $x['s'] = sigma_st($x['s'] ?? ''); unset($x); return $a; }
function sigma_status_of($id) { return sigma_st(sigma_json('status.json')[$id]['s'] ?? 'جديد'); }
// every change keeps who, when and why (last 30 changes per request)
function sigma_status_set($id, $s, $value = null, $by = '', $why = '') {
  if (!in_array($s, SIGMA_STATUSES, true)) return null;
  $all = sigma_json('status.json'); $old = sigma_st($all[$id]['s'] ?? 'جديد'); $hist = $all[$id]['hist'] ?? [];
  if ($old !== $s) $hist[] = ['from' => $old, 'to' => $s, 'by' => $by, 'why' => $why, 'at' => date('c')];
  $all[$id] = ['s' => $s, 'value' => $value ?? ($all[$id]['value'] ?? 0), 'at' => date('c'), 'hist' => array_slice($hist, -30)] + ($by !== '' ? ['by' => $by] : []);
  sigma_json_put('status.json', $all); return $old;
}
function sigma_quote_key($id) { return substr(hash_hmac('sha256', 'quote:' . $id, sigma_secret()), 0, 24); }
function sigma_quote_url($id) { return SIGMA_SITE . '/quote/?id=' . rawurlencode($id) . '&k=' . sigma_quote_key($id); }
// Saudi mobile to international digits for wa.me
function sigma_phone_wa($p) {
  $d = preg_replace('/\D/', '', strtr((string)$p, ['٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9']));
  if (preg_match('/^05\d{8}$/', $d)) return '966' . substr($d, 1);
  if (preg_match('/^5\d{8}$/', $d)) return '966' . $d;
  if (preg_match('/^00(\d+)$/', $d, $m)) return $m[1];
  return $d;
}
// company addresses allowed to sign in to the dashboard (admins.json); default info@
function sigma_admins() { $a = sigma_json('admins.json', []); return $a ?: ['info@' . SIGMA_MAIL_DOMAIN]; }
function sigma_is_company_mail($e) { return (bool)preg_match('/^[a-z0-9._%+-]+@' . preg_quote(SIGMA_MAIL_DOMAIN, '/') . '$/', $e); }
// default prices and quote terms (rates.json), edited from the dashboard
function sigma_rates() {
  $r = sigma_json('rates.json', []);
  $r += ['eq' => [], 'extra' => [], 'vat' => 15, 'validity' => 7, 'pay' => 'تحويل بنكي', 'inst' => [['كامل المبلغ', 100]], 'terms' => ''];
  $r['extra'] += ['transport' => 0, 'housing' => 0, 'food' => 0, 'diesel' => 0];
  $r += ['att' => []]; foreach (SIGMA_ATT as $k => $_) $r['att'][$k] = ($r['att'][$k] ?? []) + ['day' => 0, 'week' => 0, 'month' => 0];
  return $r;
}
