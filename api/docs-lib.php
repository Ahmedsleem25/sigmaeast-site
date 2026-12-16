<?php
// Issued documents: verification block settings, private stamp and signature, quote versions, client approval or change request,
// contracts linked to the approved quote, signed-copy uploads, handover records and the public verify lookup.
if (!defined('SIGMA_DATA')) { http_response_code(404); exit; }

const SD_CO_AR = 'سجما المعمارية للمقاولات العامة';
const SD_CO_EN = 'Sigma Almimariya General Contracting Co.';
const SD_TAX = '313001003700003';
const SD_CR = '7034357538';
const SD_NA = 'RSRA7334';
const SD_PHONE = '+966 50 708 0207';
const SD_TEL = '011 470 1600';
const SD_MAIL = 'info@sigmaeast.com';
const SD_SEAL_DIR = SIGMA_DATA . '/seal';
const SD_DOC_ST = ['att' => ['مرفقة مع العرض', 'Attached to the quote'], 'del' => ['تُسلّم مع المعدة', 'Handed over with the equipment'], 'req' => ['متاحة عند الطلب', 'Available on request']];
const SD_CHK_EQ = ['customs' => ['البطاقة الجمركية للمعدة', 'Equipment customs card'], 'tuv' => ['شهادة / رخصة TÜV للمعدة', 'Equipment TÜV certificate'], 'ins' => ['تأمين المعدة', 'Equipment insurance']];
const SD_CHK_VEH = ['vlic' => ['رخصة السيارة', 'Vehicle licence'], 'reg' => ['استمارة السيارة', 'Vehicle registration'], 'vins' => ['تأمين السيارة', 'Vehicle insurance']];
const SD_CHK_VDR = ['dlic' => ['رخصة السائق', 'Driver licence'], 'dmed' => ['التأمين الطبي للسائق', 'Driver medical insurance']];
const SD_CHK_OP = ['lic' => ['رخصة السائق / المشغّل', 'Driver / operator licence'], 'permits' => ['تصاريح السائق', 'Driver permits'], 'tuv_op' => ['شهادة TÜV للمشغّل', 'Operator TÜV certificate']];

function sd_settings() {
  $s = sigma_json('settings.json', []);
  return $s + ['unified' => '', 'bank' => '', 'iban' => '', 'acct' => SD_CO_AR, 'extra_terms' => '', 'seal' => null, 'sig' => null, 'seal_hist' => [], 'sig_hist' => []];
}
function sd_settings_put($s) { sigma_json_put('settings.json', $s); }

// ---------- stamp and signature (private files, never served on their own) ----------
function sd_img_save($up) {
  if (!is_array($up) || ($up['error'] ?? 4) !== 0) return 'اختر صورة أولاً.';
  if ($up['size'] > 2 * 1024 * 1024) return 'الصورة أكبر من 2 ميجابايت.';
  $info = @getimagesize($up['tmp_name']); $types = [IMAGETYPE_PNG => 'png', IMAGETYPE_JPEG => 'jpg', IMAGETYPE_WEBP => 'webp'];
  if (!$info || !isset($types[$info[2]])) return 'المسموح صور PNG أو JPG أو WEBP فقط (PNG بخلفية شفافة أفضل).';
  if (!is_dir(SD_SEAL_DIR)) mkdir(SD_SEAL_DIR, 0750, true);
  $n = bin2hex(random_bytes(10)) . '.' . $types[$info[2]];
  if (!move_uploaded_file($up['tmp_name'], SD_SEAL_DIR . '/' . $n)) return 'تعذّر حفظ الصورة.';
  return ['n' => $n, 'sha' => hash_file('sha256', SD_SEAL_DIR . '/' . $n), 'w' => $info[0], 'h' => $info[1]];
}
function sd_img_path($n) { return preg_match('/^[a-f0-9]{20}\.(png|jpg|webp)$/', (string)$n) && is_file(SD_SEAL_DIR . '/' . $n) ? SD_SEAL_DIR . '/' . $n : ''; }
// inline data URI so the image travels only inside the signed document page
function sd_img_inline($snap) {
  $p = sd_img_path($snap['n'] ?? ''); if (!$p) return '';
  $m = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'webp' => 'image/webp'][pathinfo($p, PATHINFO_EXTENSION)];
  return 'data:' . $m . ';base64,' . base64_encode(file_get_contents($p));
}
function sd_snap($s, $k) { return !empty($s[$k]['n']) ? ['n' => $s[$k]['n'], 'sha' => $s[$k]['sha'], 'at' => $s[$k]['at']] : null; }

// ---------- quote versions and client state ----------
function sd_versions($qid = null) { $v = sigma_json('qver.json'); return $qid === null ? $v : ($v[$qid] ?? []); }
function sd_latest($qid) { $v = sd_versions($qid); return $v ? end($v) : null; }
function sd_states() { return sigma_json('qstate.json'); }
function sd_state($qid) { return (sd_states()[$qid] ?? []) + ['accepted' => null, 'changes' => [], 'delivery' => '', 'targets' => [], 'booked' => [], 'dst' => [], 'lang' => 'ar'];
}
function sd_state_put($qid, $st) { $all = sd_states(); $all[$qid] = $st; sigma_json_put('qstate.json', $all); }
function sd_exp($ver) { return date('Y-m-d', strtotime($ver['q']['date'] . ' +' . (int)$ver['q']['validity'] . ' days')); }
// what the client and the verify page see
function sd_quote_status($qid) {
  $v = sd_latest($qid); if (!$v) return ['none', 'لم يصدر'];
  $st = sd_state($qid);
  if (!empty($st['accepted']) && $st['accepted']['v'] === $v['v']) return ['accepted', 'معتمد من العميل'];
  foreach ($st['changes'] as $c) if ($c['state'] === 'open') return ['change', 'طلب تعديل قيد المراجعة'];
  if (sd_exp($v) < date('Y-m-d')) return ['expired', 'منتهي الصلاحية'];
  return ['issued', 'صادر بانتظار رد العميل'];
}
function sd_hash($data) { return hash('sha256', json_encode($data, JSON_UNESCAPED_UNICODE)); }
// equipment and operator paper checklist for the quote: each assigned machine on its own, crew machines included
function sd_checklist($targets, $withOp, $eq = null, $crews = null) {
  $eq = $eq ?? fl_eq(); $crews = $crews ?? fl_crews(); $rows = [];
  foreach ($targets as $t) {
    [$k, $id] = array_pad(explode(':', $t, 2), 2, '');
    $ids = fl_targets_eq($t, $eq); $crewName = $k === 'crew' ? ($crews[$id]['name'] ?? '') : '';
    foreach ($ids as $eid) if (isset($eq[$eid])) $rows[] = ['eq' => $eq[$eid]['code'], 'name' => $eq[$eid]['name'], 'kind' => $eq[$eid]['kind'], 'chassis' => $eq[$eid]['chassis'], 'crew' => $crewName ?: ($crews[$eq[$eid]['crew'] ?? '']['name'] ?? ''), 'op' => $withOp];
  }
  return $rows;
}

// ---------- contracts ----------
function sd_contracts() { return sigma_json('contracts.json'); }
function sd_contract_of($qid) { foreach (sd_contracts() as $c) if ($c['qid'] === $qid && $c['state'] !== 'void') return $c; return null; }
function sd_contract_url($cid) { return SIGMA_SITE . '/contract/?id=' . rawurlencode($cid) . '&k=' . sigma_quote_key('c:' . $cid); }
const SD_C_ST = ['issued' => ['صادر بانتظار توقيع العميل', 'wr'], 'uploaded' => ['رفع العميل النسخة الموقعة، بانتظار المراجعة', 'pr'], 'rejected' => ['رُفضت النسخة الموقعة، بانتظار نسخة جديدة', 'dg'], 'active' => ['معتمد وساري', 'ok'], 'void' => ['ملغي', 'plain']];

// ---------- verify lookup (public, by document number only) ----------
function sd_verify($no) {
  $no = strtoupper(preg_replace('/[^A-Za-z0-9\-]/', '', (string)$no)); if (strlen($no) < 6) return null;
  foreach (sd_contracts() as $c) if ($c['no'] === $no) return ['type' => 'contract', 'no' => $c['no'], 'date' => substr($c['at'], 0, 10), 'status' => SD_C_ST[$c['state']][0], 'total' => $c['T']['total'], 'ref' => $c['qno'], 'hash' => substr($c['hash'], 0, 16)];
  foreach (sd_versions() as $qid => $vs) { $v = end($vs); if ($v && strtoupper($v['req']['no'] ?? '') === $no) return ['type' => 'quote', 'no' => $v['req']['no'], 'date' => $v['q']['date'], 'status' => sd_quote_status($qid)[1], 'total' => $v['T']['total'], 'ver' => $v['v'], 'exp' => sd_exp($v), 'hash' => substr($v['hash'], 0, 16)]; }
  return null;
}
function sd_rate($bucket, $max, $win = 3600) {
  $f = SIGMA_DATA . '/rate-' . $bucket . '.json'; $k = substr(hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . sigma_secret()), 0, 16); $now = time();
  $d = file_exists($f) ? (json_decode(file_get_contents($f), true) ?: []) : [];
  foreach ($d as $i => $ts) { $d[$i] = array_values(array_filter($ts, fn($t) => $t > $now - $win)); if (!$d[$i]) unset($d[$i]); }
  $d[$k][] = $now; file_put_contents($f, json_encode($d), LOCK_EX);
  return count($d[$k]) <= $max;
}
// small form token for public client actions on one document
function sd_tok($scope) { return substr(hash_hmac('sha256', 'form:' . $scope, sigma_secret()), 0, 32); }
function sd_same_origin() {
  $o = $_SERVER['HTTP_ORIGIN'] ?? ($_SERVER['HTTP_REFERER'] ?? ''); if ($o === '') return true;
  return parse_url($o, PHP_URL_HOST) === ($_SERVER['HTTP_HOST'] ?? '') || parse_url($o, PHP_URL_HOST) === parse_url(SIGMA_SITE, PHP_URL_HOST);
}

// ---------- fixed text: policies that never change (section 3), Arabic and English ----------
function sd_txt($l) {
  $ar = [
    'quote' => 'عرض سعر تأجير معدات', 'contract' => 'عقد تأجير معدات', 'no' => 'رقم العرض', 'cno' => 'رقم العقد', 'req' => 'رقم طلب العميل', 'reqd' => 'تاريخ الطلب', 'wa' => 'واتساب المراسلة',
    'date' => 'تاريخ الإصدار', 'valid' => 'صالح حتى', 'client' => 'العميل', 'site' => 'موقع التأجير', 'map' => 'الخريطة', 'start' => 'بدء التأجير', 'deliv' => 'موعد التسليم المعتمد', 'deliv_tbd' => 'يُثبّت عند قبول العرض وتأكيد الحجز',
    'item' => 'البند', 'qty' => 'العدد', 'dur' => 'المدة', 'unit' => 'سعر الوحدة', 'who' => 'على من؟', 'line' => 'الإجمالي', 'sigma' => 'سجما', 'renter' => 'المستأجر', 'incl' => 'مشمول',
    'sub' => 'المجموع', 'disc' => 'الخصم', 'vat' => 'ضريبة القيمة المضافة', 'total' => 'الإجمالي (ريال)', 'paytitle' => 'طريقة الدفع والدفعات', 'inst' => 'الدفعة', 'pct' => 'النسبة', 'amt' => 'المبلغ (ريال)',
    'bank' => 'التحويل لحساب باسم الشركة فقط', 'acct' => 'اسم الحساب', 'bankn' => 'البنك', 'iban' => 'رقم الآيبان',
    '72' => 'مستحقات كل شهر ميلادي تُسدد بحد أقصى 72 ساعة بعد نهاية الشهر الميلادي.',
    'docs' => 'الأوراق النظامية للمعدة والسائق', 'doc' => 'الورقة', 'for' => 'تخص', 'state' => 'الحالة', 'op_of' => 'مشغّل', 'eq_g' => 'المعدة', 'op_g' => 'المشغّل',
    'permits_client' => 'تصاريح الداخلية للمشروع أو الموقع وتصاريح الدخول والخروج', 'on_client' => 'على العميل قبل التسليم',
    'inc_t' => 'يشمل العرض', 'exc_t' => 'لا يشمل العرض', 'terms_t' => 'الشروط المختصرة', 'more' => 'شروط وملاحظات إضافية',
    'inc' => ['المعدة بالمواصفات المتفق عليها، والمشغّل عند اختيار «بمشغّل».', 'الفحص قبل التسليم ومحضر استلام وتسليم يُثبت حالة المعدة وعداد الساعات ومستوى الديزل.', 'الصيانة الدورية والمتابعة الفنية طوال فترة الإيجار.'],
    'exc' => ['التحميل والنقل ذهاباً وإياباً، على المستأجر دائماً.', 'ديزل المعدة، على المستأجر دائماً.', 'تصاريح الداخلية للمشروع أو الموقع وتصاريح الدخول والخروج، يجهزها العميل قبل موعد التسليم.'],
    'terms' => ['مواعيد تغيير الفلاتر والزيوت التزام على المستأجر لا يؤجله، مع تنسيق إيقاف المعدة للصيانة في موعدها.', 'مدة التوصيل التقديرية داخل الرياض عادة 24 إلى 48 ساعة، وخارجها بحسب المسافة.', 'إضافة أي معدات أو تعديل بنود العرض أو العقد لا يتم إلا من خلال موقع سجما، ولا يُعتمد أي تغيير إلا بطلب رسمي من الشركة العميلة موافق عليه من سجما.', 'المعدة تعمل في الموقع المتعاقد عليه ولا تنتقل لموقع آخر إلا بطلب رسمي موافق عليه.'],
    'v_t' => 'التحقق من صحة المستند', 'v_co' => 'اسم الشركة', 'v_uni' => 'الرقم الموحد', 'v_tax' => 'رقم التسجيل الضريبي', 'v_cr' => 'السجل التجاري', 'v_na' => 'العنوان الوطني',
    'v_warn' => 'لا تعتمد أي عرض أو تحويل من رقم أو حساب شخصي. التحويل لحساب باسم الشركة فقط، والتواصل الرسمي من أرقام سجما وبريدها ونطاقها المعلنة.', 'v_scan' => 'امسح الرمز أو ادخل رقم المستند في', 'v_hash' => 'بصمة النسخة', 'v_ver' => 'نسخة',
    'for_sigma' => 'عن سجما', 'client_ok' => 'اعتماد العميل', 'accepted_by' => 'وافق إلكترونياً', 'until' => 'العرض صالح حتى',
    'ft' => ['www.sigmaeast.com', 'السبت إلى الخميس 8 ص إلى 6 م، والجمعة مغلق', SD_PHONE . ' · ' . SD_MAIL, 'نرد خلال ساعة في أوقات العمل'],
    'prevail' => 'حُرّر هذا العقد باللغتين العربية والإنجليزية، والنص العربي هو المعتمد عند أي اختلاف.',
    'pre' => 'أُبرم هذا العقد بناءً على عرض السعر رقم %s المعتمد من العميل بتاريخ %s، وتنتقل بنوده وأسعاره إلى هذا العقد دون تغيير إلا بطلب رسمي موافق عليه.',
    'party1' => 'الطرف الأول (المؤجر)', 'party2' => 'الطرف الثاني (المستأجر)', 'eqlist' => 'المعدات المؤجرة', 'code' => 'الكود', 'chassis' => 'رقم الهيكل', 'crew_of' => 'ضمن', 'period' => 'المدة',
    'c_terms' => 'الشروط الأساسية', 'housing' => 'سكن وإعاشة المشغّلين', 'qref' => 'مرجع عرض السعر',
  ];
  if ($l !== 'en') return $ar;
  return [
    'quote' => 'Equipment Rental Quotation', 'contract' => 'Equipment Rental Contract', 'no' => 'Quotation No.', 'cno' => 'Contract No.', 'req' => 'Client request No.', 'reqd' => 'Request date', 'wa' => 'WhatsApp',
    'date' => 'Issue date', 'valid' => 'Valid until', 'client' => 'Client', 'site' => 'Rental site', 'map' => 'Map', 'start' => 'Rental start', 'deliv' => 'Confirmed delivery', 'deliv_tbd' => 'Fixed on acceptance and booking confirmation',
    'item' => 'Item', 'qty' => 'Qty', 'dur' => 'Duration', 'unit' => 'Unit price', 'who' => 'Borne by', 'line' => 'Total', 'sigma' => 'Sigma', 'renter' => 'Renter', 'incl' => 'Included',
    'sub' => 'Subtotal', 'disc' => 'Discount', 'vat' => 'VAT', 'total' => 'Total (SAR)', 'paytitle' => 'Payment method and instalments', 'inst' => 'Instalment', 'pct' => 'Share', 'amt' => 'Amount (SAR)',
    'bank' => 'Transfers only to an account in the company name', 'acct' => 'Account name', 'bankn' => 'Bank', 'iban' => 'IBAN',
    '72' => 'Each calendar month\'s dues are paid within 72 hours of the end of that calendar month at the latest.',
    'docs' => 'Equipment and driver documents', 'doc' => 'Document', 'for' => 'For', 'state' => 'Status', 'op_of' => 'Operator of', 'eq_g' => 'Equipment', 'op_g' => 'Operator',
    'permits_client' => 'Interior Ministry project/site permits and entry and exit permits', 'on_client' => 'Client, before delivery',
    'inc_t' => 'Included', 'exc_t' => 'Not included', 'terms_t' => 'Key terms', 'more' => 'Additional terms and notes',
    'inc' => ['The equipment as agreed, and the operator when "with operator" is chosen.', 'Pre-delivery inspection and a handover record of condition, hour meter and diesel level.', 'Routine maintenance and technical follow-up throughout the rental.'],
    'exc' => ['Loading and transport both ways: always on the renter.', 'Equipment diesel: always on the renter.', 'Interior Ministry project/site permits and entry and exit permits, prepared by the client before delivery.'],
    'terms' => ['Filter and oil change dates are the renter\'s commitment and are not postponed; the renter coordinates stopping the equipment for service on time.', 'Estimated delivery inside Riyadh is usually 24 to 48 hours; outside Riyadh it depends on distance.', 'Adding equipment or changing quotation or contract items is done only through the Sigma website, and no change applies without an official request from the client company approved by Sigma.', 'The equipment works only at the contracted site and moves to another site only on an approved official request.'],
    'v_t' => 'Document verification', 'v_co' => 'Company', 'v_uni' => 'Unified number', 'v_tax' => 'VAT registration', 'v_cr' => 'Commercial registration', 'v_na' => 'National address',
    'v_warn' => 'Do not accept any quotation or transfer request from a personal number or account. Transfers go only to an account in the company name; official contact is only from Sigma\'s published numbers, e-mail and domain.', 'v_scan' => 'Scan the code or enter the document number at', 'v_hash' => 'Version fingerprint', 'v_ver' => 'version',
    'for_sigma' => 'For Sigma', 'client_ok' => 'Client approval', 'accepted_by' => 'Accepted online', 'until' => 'This quotation is valid until',
    'ft' => ['www.sigmaeast.com', 'Saturday to Thursday 8 am to 6 pm, Friday closed', SD_PHONE . ' · ' . SD_MAIL, 'We reply within an hour during working hours'],
    'prevail' => 'This contract is made in Arabic and English; the Arabic text prevails in case of any difference.',
    'pre' => 'This contract is concluded on the basis of quotation No. %s approved by the client on %s; its items and prices carry over unchanged except by an approved official request.',
    'party1' => 'First party (lessor)', 'party2' => 'Second party (lessee)', 'eqlist' => 'Rented equipment', 'code' => 'Code', 'chassis' => 'Chassis No.', 'crew_of' => 'part of', 'period' => 'Duration',
    'c_terms' => 'Basic terms', 'housing' => 'Operator housing and meals', 'qref' => 'Quotation reference',
  ];
}
// shared document styles: same look as the quote page (white single column, black table heads, orange accents)
function sd_css() { return <<<CSS
:root{--ink:#141517;--or:#F58921;--gr:#F3F4F6;--ln:#E2E4E8;--tx:#4A4D53;--mu:#8A8D93}
*{box-sizing:border-box}body{margin:0;background:var(--gr);color:var(--ink);font:13.5px/1.65 "Readex Pro",Tahoma,sans-serif}
.en{font-family:Montserrat,"Readex Pro",sans-serif;direction:ltr;unicode-bidi:isolate}
.bar{max-width:820px;margin:16px auto 0;padding:0 12px;display:flex;gap:10px;justify-content:flex-end;flex-wrap:wrap}
.bar button,.bar a{font:500 15px "Readex Pro";border:0;border-radius:6px;padding:10px 18px;cursor:pointer;background:var(--ink);color:#fff;text-decoration:none}
.bar a.wa{background:#128C4A}.bar .ok{background:var(--or)}.bar .gh{background:#fff;color:var(--ink);border:1px solid var(--ln)}
.doc{max-width:820px;margin:12px auto 24px;background:#fff;padding:32px 38px;border-top:6px solid var(--or)}
.hd{display:flex;justify-content:space-between;align-items:flex-start;gap:20px;border-bottom:2px solid var(--ink);padding-bottom:14px}
.hd img{height:70px}.hd .co{color:var(--tx);font-size:12px;line-height:1.6}
.vb{display:flex;gap:14px;align-items:center;justify-content:space-between;border:1px solid var(--ln);border-radius:8px;padding:10px 12px;margin:12px 0;font-size:12px;color:var(--tx)}
.vb .qr{flex:none;width:86px;height:86px}.vb .qr img,.vb .qr canvas{width:86px!important;height:86px!important}.vb b{color:var(--ink);font-weight:500}.vb .w{color:#9a3412;margin-top:4px}
h1{font-size:22px;margin:16px 0 4px}.meta{display:grid;grid-template-columns:repeat(4,1fr);gap:8px 10px;margin:12px 0 16px;background:var(--gr);padding:12px 14px;border-radius:8px}
.meta span{display:block;color:var(--mu);font-size:11.5px}.meta b{font-weight:600}
table{width:100%;border-collapse:collapse}th{background:var(--ink);color:#fff;font-weight:500;padding:7px 8px;text-align:right;font-size:12.5px}
td{padding:7px 8px;border-bottom:1px solid var(--ln);vertical-align:top}td.n{font-family:Montserrat,"Readex Pro";white-space:nowrap}tr.subi td:first-child{padding-right:22px;color:var(--tx)}
.rt{color:var(--tx)}
.tot{margin:12px 0 0 0;margin-inline-start:auto;width:min(340px,100%)}.tot div{display:flex;justify-content:space-between;padding:5px 0;border-bottom:1px solid var(--ln)}
.tot .g{font-size:18px;font-weight:700;border-bottom:2px solid var(--or);color:var(--or)}
h2{font-size:15px;margin:18px 0 6px}.terms{white-space:pre-line;color:var(--tx)}ul.l{margin:0;padding:0 18px 0 0;color:var(--tx)}
.h72{border-right:4px solid var(--or);background:#fff7ed;padding:8px 12px;border-radius:6px;margin:8px 0;font-weight:500}
.two{display:grid;grid-template-columns:1fr 1fr;gap:16px}
.sig{display:flex;justify-content:space-between;gap:20px;margin-top:28px;color:var(--mu);font-size:13px;page-break-inside:avoid}.sig>div{width:45%;border-top:1px solid var(--ln);padding-top:6px;min-height:120px;position:relative}
.sig .imgs{display:flex;gap:10px;align-items:flex-end;margin-top:6px}.sig .imgs img{max-height:96px;max-width:150px}
.ft{margin-top:22px;border-top:2px solid var(--or);padding-top:8px;color:var(--mu);font-size:11.5px;text-align:center;display:flex;justify-content:center;flex-wrap:wrap;gap:4px 14px}
.box{max-width:820px;margin:12px auto;background:#fff;padding:18px 22px;border:1px solid var(--ln);border-radius:8px}.box h3{margin:0 0 8px;font-size:16px}
.box label{display:block;font-size:13px;color:var(--tx);margin:8px 0 4px}.box input,.box textarea{width:100%;font:inherit;padding:9px 10px;border:1px solid #c9ccd1;border-radius:6px}
.box button{margin-top:10px;font:500 15px "Readex Pro";border:0;border-radius:6px;padding:10px 18px;cursor:pointer;background:var(--ink);color:#fff}
.note{padding:10px 14px;border-radius:6px;background:#ecfdf3;color:#05603a;max-width:820px;margin:12px auto}.note.e{background:#fef3f2;color:#b42318}
@media(max-width:640px){.doc{padding:20px 14px}.meta{grid-template-columns:1fr 1fr}.hd{flex-direction:column}.two{grid-template-columns:1fr}.vb{flex-direction:column;align-items:flex-start}}
@page{size:A4;margin:11mm}
@media print{body{background:#fff;font-size:12px}.bar,.box,.note,.noprint{display:none!important}.doc{margin:0;padding:0;border:0;max-width:none}th,.tot .g,.h72{-webkit-print-color-adjust:exact;print-color-adjust:exact}.pb{page-break-before:always}}
CSS; }
