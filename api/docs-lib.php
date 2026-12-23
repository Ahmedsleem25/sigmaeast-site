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
  return $s + ['unified' => '', 'bank' => '', 'iban' => '', 'acct' => SD_CO_AR, 'extra_terms' => '', 'end_notice' => '', 'seal' => null, 'sig' => null, 'seal_hist' => [], 'sig_hist' => []];
}
function sd_settings_put($s) { sigma_json_put('settings.json', $s); }
// company details: entered once in Settings and printed on every document (final design file, 20 Dec 2026).
// An empty field falls back to the details already used on the documents; nothing is made up.
const SD_CO_KEYS = ['co_ar' => ['اسم الشركة بالعربي', SD_CO_AR], 'co_en' => ['اسم الشركة بالإنجليزي', SD_CO_EN], 'cr' => ['السجل التجاري', SD_CR], 'tax' => ['الرقم الضريبي', SD_TAX],
  'na' => ['العنوان الوطني (الرمز المختصر)', SD_NA], 'addr_ar' => ['العنوان بالعربي', 'شارع الندوة، الرياض 14813'], 'addr_en' => ['العنوان بالإنجليزي', 'Al Nadwah St., Riyadh 14813'],
  'phone' => ['واتساب', SD_PHONE], 'tel' => ['الهاتف', SD_TEL], 'mail' => ['البريد', SD_MAIL]];
function sd_co_all() {
  $s = sd_settings(); $o = [];
  foreach (SD_CO_KEYS as $k => [$l, $d]) $o[$k] = trim((string)($s['co'][$k] ?? '')) !== '' ? $s['co'][$k] : $d;
  return $o + ['unified' => $s['unified'], 'bank' => $s['bank'], 'iban' => $s['iban'], 'acct' => $s['acct'] ?: $o['co_ar']];
}
// documents print the details they were issued with; older documents without a copy use the current details
function sd_co_use($snap) { $GLOBALS['SD_CO_SNAP'] = is_array($snap) ? $snap + sd_co_all() : null; }
function sd_co($k) { $a = $GLOBALS['SD_CO_SNAP'] ?? null; $a = $a ?: sd_co_all(); return (string)($a[$k] ?? ''); }
// payment details a quote or contract cannot be issued without (no transfer to a personal account: company account only)
function sd_pay_missing() { $s = sd_settings(); $m = []; if ($s['iban'] === '') $m[] = 'رقم الآيبان'; if ($s['bank'] === '') $m[] = 'اسم البنك'; return $m; }
// Arabic and Persian digits typed in a form count as the same digits
function sd_digits($v) { return strtr((string)$v, ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9', '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9']); }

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
// a contract's fingerprint; the ending clause's notice period counts only on contracts that carry it (from 21 Dec 2026), so older fingerprints stay the same
function sd_ctr_hash($c) { return sd_hash(array_merge([$c['no'], $c['qno'], $c['qv'], $c['lang'], $c['q'], $c['T'], $c['eqs'], $c['housing'], $c['delivery'], $c['seal'], $c['sig']], isset($c['endn']) ? [(int)$c['endn']] : [])); }
// the ending clause (draft for Ahmed's review, 21 Dec 2026): printed only on new contracts, and only once he sets the notice period in Settings
const SD_END_AR = 'يحق لسجما إنهاء هذا العقد واسترداد المعدات إذا تأخر المستأجر في سداد أي مستحقات عن موعدها أو خالف أياً من شروطه، وذلك بعد إنذار كتابي مدته %d يوماً دون تصحيح المخالفة أو السداد. ويلتزم المستأجر عند الإنهاء بتسليم المعدات بمحضر استلام، وتُستحق كل مبالغ الإيجار حتى تاريخ استلام سجما للمعدات فعلياً.';
const SD_END_EN = 'Sigma may end this contract and take back the equipment if the renter is late in paying any amount due or breaches any of its terms, after a written notice of %d days without the breach being remedied or the amount paid. On ending, the renter hands the equipment back with a return record, and all rent is due until the date Sigma actually receives the equipment.';
// equipment and operator paper checklist for the quote: each assigned machine on its own, crew machines included
function sd_checklist($targets, $withOp, $eq = null, $crews = null) {
  $eq = $eq ?? fl_eq(); $crews = $crews ?? fl_crews(); $rows = [];
  foreach ($targets as $t) {
    [$k, $id] = array_pad(explode(':', $t, 2), 2, '');
    $ids = fl_targets_eq($t, $eq); $crewName = $k === 'crew' ? ($crews[$id]['name'] ?? '') : '';
    foreach ($ids as $eid) if (isset($eq[$eid])) $rows[] = ['eq' => $eq[$eid]['code'], 'tag' => fl_no($eq[$eid]), 'name' => $eq[$eid]['name'], 'kind' => $eq[$eid]['kind'], 'chassis' => $eq[$eid]['chassis'], 'crew' => $crewName ?: ($crews[$eq[$eid]['crew'] ?? '']['name'] ?? ''), 'op' => $withOp];
  }
  return $rows;
}

// ---------- contracts ----------
function sd_contracts() { return sigma_json('contracts.json'); }
function sd_contract_of($qid) { foreach (sd_contracts() as $c) if ($c['qid'] === $qid && $c['state'] !== 'void') return $c; return null; }
function sd_contract_url($cid) { return SIGMA_SITE . '/contract/?id=' . rawurlencode($cid) . '&k=' . sigma_quote_key('c:' . $cid); }
// Approval through the client's official e-mail (Ahmed, 21 Dec 2026: «الايميل الرسمي للعميل ... ويرسل نسخه الي الايميل يكون من خلالها الموافقه»).
// A quote version or a contract that carries an e-mail is approved only from the personal link sent to that address.
function sd_mtok($scope, $email) { return substr(hash_hmac('sha256', 'mail:' . $scope . ':' . strtolower(trim((string)$email)), sigma_secret()), 0, 32); }
function sd_mask($m) { [$u, $d] = array_pad(explode('@', (string)$m, 2), 2, ''); return mb_substr($u, 0, 2) . '•••@' . $d; }
function sd_email_ok($m) { return (bool)filter_var(trim((string)$m), FILTER_VALIDATE_EMAIL); }
function sd_mail($to, $subject, $body, $meta = null, $html = null) {
  if (!sd_email_ok($to)) return false;
  if ($meta !== null) { require_once __DIR__ . '/maillog-lib.php'; $ok = sd_mail_send($to, $subject, $body, $html); ml_add($to, $subject, $ok, $meta + ($ok ? [] : ['err' => $GLOBALS['SD_MAIL_ERR'] ?? ''])); return $ok; }
  return sd_mail_send($to, $subject, $body, $html);
}
// $html: a ready HTML version (the approval e-mails, 23 Dec 2026); otherwise the plain body is laid out in the standard letter
// $att: files attached to the mail, each [file name, bytes, MIME type] (the collection reports' PDF, 23 Dec 2026)
function sd_mail_send($to, $subject, $body, $html = null, $att = []) {
  $GLOBALS['SD_MAIL_ERR'] = '';
  $sig = sd_sig_text(); $main = str_ends_with($body, $sig) ? rtrim(substr($body, 0, -strlen($sig))) : $body;
  $html ??= sd_mail_html($main, str_ends_with($body, $sig));
  $log = getenv('SIGMA_MAIL_LOG'); // local tests only: the message is written to a file instead of sent
  if ($log && !getenv('SIGMA_SMTP_TEST')) { file_put_contents($log, json_encode(['to' => $to, 's' => $subject, 'b' => $body, 'h' => $html] + ($att ? ['att' => array_map(fn($a) => [$a[0], strlen($a[1]), substr($a[1], 0, 5)], $att)] : []), JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND | LOCK_EX); return true; }
  require_once __DIR__ . '/smtp-lib.php';
  $from = smtp_on() ? smtp_cfg()['user'] : (sd_co('mail') ?: SD_MAIL); $bd = 'sg' . bin2hex(random_bytes(8));
  $h = 'From: =?UTF-8?B?' . base64_encode(sd_co('co_ar') . ' · إدارة العقود') . "?= <$from>\r\nReply-To: $from\r\nMIME-Version: 1.0\r\nContent-Type: multipart/alternative; boundary=\"$bd\"\r\n";
  $m = "--$bd\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($body))
    . "--$bd\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($html)) . "--$bd--\r\n";
  if ($att) { // text and HTML stay one alternative part; each file follows it
    $bm = 'sm' . bin2hex(random_bytes(8)); $h = str_replace('multipart/alternative; boundary="' . $bd . '"', 'multipart/mixed; boundary="' . $bm . '"', $h);
    $m = "--$bm\r\nContent-Type: multipart/alternative; boundary=\"$bd\"\r\n\r\n" . $m;
    foreach ($att as [$fn, $bytes, $mime]) { $fn = preg_replace('/[^A-Za-z0-9._-]/', '_', (string)$fn);
      $m .= "--$bm\r\nContent-Type: $mime; name=\"$fn\"\r\nContent-Disposition: attachment; filename=\"$fn\"\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($bytes)); }
    $m .= "--$bm--\r\n";
  }
  $subj = '=?UTF-8?B?' . base64_encode($subject) . '?=';
  if (smtp_on()) { [$ok, $err] = smtp_send($to, $subj, $m, $h); smtp_note_result($ok, $err); $GLOBALS['SD_MAIL_ERR'] = $err; return $ok; }
  $ok = @mail($to, $subj, $m, $h, '-f' . $from); if (!$ok) $GLOBALS['SD_MAIL_ERR'] = 'خادم الموقع لم يقبل الرسالة'; return $ok;
}
// approval e-mail laid out like a formal invitation (Ahmed, 23 Dec 2026: «الايميل يصل مثل ايميل البواني بنفس التصميم علي هويه سجما»):
// logo header, title, the document number in a highlighted box, an «مهم» line, a short intro, one clear button, what the approver needs,
// a check link, the contact block, the signature and a footer with the logo and the site.
function sd_mail_card($k) {
  $e = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); $mail = sd_co('mail') ?: SD_MAIL; $F = 'font-family:Tahoma,Arial,sans-serif';
  $logo = '<img src="' . SIGMA_SITE . '/mail-logo.png" width="150" alt="سجما" style="display:block;border:0;width:150px;height:auto">';
  $need = $k['need'] ?? ''; $imp = $k['important'] ?? '';
  return '<!DOCTYPE html><html lang="ar" dir="rtl"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . $e($k['title']) . '</title></head>'
    . '<body style="margin:0;padding:0;background:#eef1f5"><div dir="rtl" style="max-width:640px;margin:0 auto;padding:24px 12px">'
    . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#ffffff;border:1px solid #dfe4ec;border-radius:12px;overflow:hidden">'
    . '<tr><td style="padding:22px 28px;border-bottom:4px solid #F58921;text-align:right">' . $logo . '</td></tr>'
    . '<tr><td style="padding:26px 28px 6px;text-align:right;' . $F . ';color:#1d2433">'
    . '<h1 style="margin:0 0 18px;font-size:21px;line-height:1.5;color:#0f2340">' . $e($k['title']) . '</h1>'
    . '<div style="background:#fff5eb;border:1px solid #f7c58f;border-inline-start:5px solid #F58921;border-radius:8px;padding:14px 18px;margin:0 0 16px">'
    . '<div style="font-size:13px;color:#7a4a12">' . $e($k['ref_label']) . '</div><div dir="ltr" style="font-size:22px;font-weight:bold;letter-spacing:1px;color:#0f2340;text-align:right;margin:4px 0">' . $e($k['ref']) . '</div>'
    . '<div style="font-size:13px;color:#5a6272">' . $e($k['hint']) . '</div></div>'
    . ($imp !== '' ? '<p style="margin:0 0 16px;font-size:14px;line-height:1.8"><b style="color:#b42318">مهم:</b> ' . $e($imp) . '</p>' : '')
    . '<p style="margin:0 0 20px;font-size:15px;line-height:1.9">' . nl2br($e($k['intro']), false) . '</p>'
    . '<table role="presentation" cellpadding="0" cellspacing="0" style="margin:0 0 22px"><tr><td style="background:#0f2340;border-radius:8px"><a href="' . $e($k['url']) . '" style="display:inline-block;padding:14px 34px;' . $F . ';font-size:16px;font-weight:bold;color:#ffffff;text-decoration:none">' . $e($k['btn']) . '</a></td></tr></table>'
    . ($need !== '' ? '<p style="margin:0 0 14px;font-size:14px;line-height:1.8;color:#1d2433"><b>عند الموافقة ستحتاجون إلى:</b> ' . $e($need) . '</p>' : '')
    . '<p style="margin:0 0 20px;font-size:13.5px;line-height:1.8;color:#5a6272">للتأكد أن المستند صادر من سجما، أدخلوا رقمه في <a href="' . SIGMA_SITE . '/verify/" style="color:#c2541a">صفحة التحقق</a>.</p>'
    . '<div style="background:#f6f8fb;border-radius:8px;padding:14px 18px;margin:0 0 18px;font-size:14px;line-height:1.9">'
    . '<b style="color:#0f2340">للتواصل مع إدارة العقود</b><br>واتساب: <span dir="ltr" style="direction:ltr;unicode-bidi:embed">' . "\u{202A}" . $e(sd_co('phone')) . "\u{202C}" . '</span> · هاتف: <span dir="ltr" style="direction:ltr;unicode-bidi:embed">' . "\u{202A}" . $e(sd_co('tel')) . "\u{202C}" . '</span><br>البريد: <a href="mailto:' . $e($mail) . '" style="color:#0f2340">' . $e($mail) . '</a></div>'
    . '<p style="margin:0 0 6px;font-size:12.5px;color:#8a909c">هذه رسالة صادرة من نظام سجما إلى البريد الرسمي المسجل لديكم، وللاستفسار تواصلوا معنا على الأرقام أعلاه.</p>'
    . '<p style="margin:16px 0 22px;font-size:14px;line-height:1.8">مع خالص التحية،<br><b style="color:#0f2340">إدارة العقود</b><br>' . $e(sd_co('co_ar')) . '</p></td></tr>'
    . '<tr><td style="background:#0f2340;padding:18px 28px;text-align:center;' . $F . '"><div style="font-size:12.5px;color:#c9d2df;line-height:1.9">© ' . date('Y') . ' ' . $e(sd_co('co_ar'))
    . '<br><a href="' . SIGMA_SITE . '" style="color:#F58921;text-decoration:none">www.sigmaeast.com</a></div></td></tr>'
    . '</table></div></body></html>';
}
// the formal signature of every e-mail the site sends to clients: Sigma logo, signed by the contracts department
function sd_sig_text() { return "\n\n--\nمع خالص التحية،\nإدارة العقود\n" . sd_co('co_ar') . "\nواتساب: " . sd_co('phone') . ' · هاتف: ' . sd_co('tel') . "\n" . (sd_co('mail') ?: SD_MAIL) . " · www.sigmaeast.com"; }
function sd_mail_html($main, $withSig = true) {
  $t = htmlspecialchars($main, ENT_QUOTES, 'UTF-8');
  $t = preg_replace('~^(https://\S+)$~m', '<a href="$1" style="display:inline-block;background:#0f2340;color:#ffffff;padding:10px 24px;border-radius:6px;text-decoration:none;font-weight:bold">افتح الرابط</a>', $t);
  $t = nl2br($t, false);
  $e = fn($v) => htmlspecialchars($v, ENT_QUOTES, 'UTF-8'); $mail = sd_co('mail') ?: SD_MAIL;
  $sig = $withSig ? '<table role="presentation" cellpadding="0" cellspacing="0" style="margin-top:26px;border-top:2px solid #F58921;padding-top:14px;width:100%"><tr>'
    . '<td style="vertical-align:middle;padding-left:16px;width:140px"><img src="' . SIGMA_SITE . '/mail-logo.png" width="130" alt="سجما" style="display:block;border:0;width:130px;height:auto"></td>'
    . '<td style="vertical-align:middle;font:14px/1.7 Tahoma,Arial,sans-serif;color:#1d2433">مع خالص التحية،<br><b style="font-size:15px;color:#0f2340">إدارة العقود</b><br>' . $e(sd_co('co_ar'))
    . '<br><span style="color:#5a6272;font-size:13px">واتساب: <span dir="ltr">' . $e(sd_co('phone')) . '</span> · هاتف: <span dir="ltr">' . $e(sd_co('tel')) . '</span><br><a href="mailto:' . $e($mail) . '" style="color:#5a6272">' . $e($mail) . '</a> · <a href="' . SIGMA_SITE . '" style="color:#5a6272">www.sigmaeast.com</a></span></td></tr></table>' : '';
  return '<!DOCTYPE html><html lang="ar" dir="rtl"><head><meta charset="UTF-8"></head><body style="margin:0;padding:0;background:#f4f6f9"><div dir="rtl" style="max-width:620px;margin:0 auto;padding:22px 16px"><div style="background:#fff;border:1px solid #dfe4ec;border-radius:10px;padding:22px 24px;font:15px/1.9 Tahoma,Arial,sans-serif;color:#1d2433;text-align:right">'
    . $t . $sig . '</div></div></body></html>';
}
function sd_quote_mlink($id, $ver) { return sigma_quote_url($id) . '&m=' . sd_mtok('q:' . $id . ':' . $ver['v'], $ver['req']['email']); }
function sd_contract_mlink($c) { return sd_contract_url($c['id']) . '&m=' . sd_mtok('c:' . $c['id'] . ':' . $c['hash'], $c['req']['email']); }
function sd_mail_foot() { return sd_sig_text(); }
function sd_send_quote($id, $ver) {
  $b = 'السلام عليكم ' . ($ver['req']['name'] ?? '') . "،\n\nهذا عرض السعر رقم " . $ver['req']['no'] . ' (النسخة ' . $ver['v'] . ') بإجمالي ' . qs_money($ver['T']['total']) . " ريال شامل الضريبة.\n\nللاطلاع على العرض والموافقة عليه أو طلب تعديل رسمي:\n" . sd_quote_mlink($id, $ver)
    . "\n\nالموافقة على العرض تتم من هذا الرابط فقط، وتُسجل باسم المعتمد ووقت الموافقة ورقم النسخة على هذا البريد الرسمي، وتُعد اعتماداً للعرض. العرض صالح حتى " . sd_exp($ver) . '.' . sd_mail_foot();
  $html = sd_mail_card(['title' => 'طلب الموافقة على عرض السعر', 'ref_label' => 'رقم عرض السعر', 'ref' => $ver['req']['no'], 'hint' => 'النسخة ' . $ver['v'] . ' · احتفظوا بهذا الرقم، فهو مكتوب في العرض وفي صفحة التحقق.',
    'important' => 'العرض صالح حتى ' . sd_exp($ver) . '، والموافقة تتم من الزر أدناه فقط وتُسجّل على هذا البريد الرسمي.',
    'intro' => 'السلام عليكم ' . ($ver['req']['name'] ?? '') . "،\nأرسلت إليكم " . sd_co('co_ar') . ' عرض السعر رقم ' . $ver['req']['no'] . ' بإجمالي ' . qs_money($ver['T']['total']) . ' ريال شامل الضريبة. يمكنكم من الصفحة نفسها الاطلاع على كل بند وسعره والموافقة على العرض أو طلب تعديل رسمي.',
    'btn' => 'مراجعة العرض والموافقة عليه', 'url' => sd_quote_mlink($id, $ver), 'need' => 'اسم المعتمد وصفته، وصورة من السجل التجاري والعنوان الوطني وشهادة ضريبة القيمة المضافة (PDF أو صورة).']);
  return sd_mail($ver['req']['email'], 'عرض سعر رقم ' . $ver['req']['no'] . ' من ' . sd_co('co_ar'), $b, ['kind' => 'quote', 'no' => $ver['req']['no'], 'qid' => $id, 'link' => sigma_quote_url($id)], $html);
}
function sd_send_contract($c) {
  $b = 'السلام عليكم ' . ($c['req']['name'] ?? '') . "،\n\nهذا عقد التأجير رقم " . $c['no'] . ' المرتبط بعرض السعر رقم ' . $c['qno'] . ' بإجمالي ' . qs_money($c['T']['total']) . " ريال شامل الضريبة.\n\nللاطلاع على العقد والموافقة عليه:\n" . sd_contract_mlink($c)
    . "\n\nالموافقة على العقد تتم من هذا الرابط فقط، وتُسجل باسم المعتمد ووقت الموافقة على هذا البريد الرسمي، وتُعد اعتماداً للعقد. ويمكنكم أيضاً رفع نسخة مختومة وموقعة من الرابط نفسه." . sd_mail_foot();
  $html = sd_mail_card(['title' => 'طلب الموافقة على عقد التأجير', 'ref_label' => 'رقم العقد', 'ref' => $c['no'], 'hint' => 'مرتبط بعرض السعر رقم ' . $c['qno'] . ' · احتفظوا بهذا الرقم، فهو مكتوب في العقد وفي صفحة التحقق.',
    'important' => 'الموافقة على العقد تتم من الزر أدناه فقط، وتُسجّل باسم المعتمد ووقت الموافقة على هذا البريد الرسمي، ويصبح العقد سارياً بها.',
    'intro' => 'السلام عليكم ' . ($c['req']['name'] ?? '') . "،\nأرسلت إليكم " . sd_co('co_ar') . ' عقد التأجير رقم ' . $c['no'] . ' بإجمالي ' . qs_money($c['T']['total']) . ' ريال شامل الضريبة، ببنود عرض السعر الذي وافقتم عليه وأسعاره ومعداته.',
    'btn' => 'مراجعة العقد والموافقة عليه', 'url' => sd_contract_mlink($c), 'need' => 'اسم المعتمد وصفته فقط. ويمكنكم أيضاً تنزيل العقد ورفع نسخة مختومة وموقعة من الصفحة نفسها.']);
  return sd_mail($c['req']['email'], 'عقد تأجير رقم ' . $c['no'] . ' من ' . sd_co('co_ar'), $b, ['kind' => 'contract', 'no' => $c['no'], 'ctr' => $c['id'], 'qid' => $c['qid'], 'link' => sd_contract_url($c['id'])], $html);
}

const SD_C_ST = ['issued' => ['صادر بانتظار توقيع العميل', 'wr'], 'uploaded' => ['رفع العميل النسخة الموقعة، بانتظار المراجعة', 'pr'], 'rejected' => ['رُفضت النسخة الموقعة، بانتظار نسخة جديدة', 'dg'], 'active' => ['معتمد وساري', 'ok'], 'ended' => ['منتهي بسبب خلاف', 'dg'], 'void' => ['ملغي', 'plain']];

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
    'item' => 'البند', 'qty' => 'العدد', 'dur' => 'المدة', 'unit' => 'سعر الوحدة', 'who' => 'يتحمّله', 'line' => 'الإجمالي', 'sigma' => 'سجما', 'renter' => 'المستأجر', 'incl' => 'مشمول',
    'sub' => 'المجموع', 'disc' => 'الخصم', 'vat' => 'ضريبة القيمة المضافة', 'total' => 'الإجمالي (ريال)', 'paytitle' => 'طريقة الدفع والدفعات', 'due' => 'موعد الاستحقاق', 'due_tbd' => 'يُحدد عند التأكيد', 'inst' => 'الدفعة', 'pct' => 'النسبة', 'amt' => 'المبلغ (ريال)',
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
    'ft' => ['www.sigmaeast.com', 'السبت إلى الخميس 8 ص إلى 6 م، والجمعة مغلق', sd_co('phone') . ' · ' . sd_co('mail'), 'نرد خلال ساعة في أوقات العمل'],
    'prevail' => 'حُرّر هذا العقد باللغتين العربية والإنجليزية، والنص العربي هو المعتمد عند أي اختلاف.',
    'prevail_q' => 'صدر هذا العرض باللغتين العربية والإنجليزية، والنص العربي هو المعتمد عند أي اختلاف.',
    'pre' => 'أُبرم هذا العقد بناءً على عرض السعر رقم %s المعتمد من العميل بتاريخ %s، وتنتقل بنوده وأسعاره إلى هذا العقد دون تغيير إلا بطلب رسمي موافق عليه.',
    'email' => 'البريد الرسمي', 'party1' => 'الطرف الأول (المؤجر)', 'party2' => 'الطرف الثاني (المستأجر)', 'eqlist' => 'المعدات المؤجرة', 'code' => 'الكود', 'chassis' => 'رقم الهيكل', 'crew_of' => 'ضمن', 'period' => 'المدة',
    'c_terms' => 'الشروط الأساسية', 'kq' => 'عرض السعر', 'kc' => 'العقد', 'sub_q' => 'Equipment Rental Quotation', 'sub_c' => 'Equipment Rental Contract',
    'ts_t' => 'بند اعتماد كشف ساعات التشغيل', 'end_t' => 'إنهاء العقد عند الإخلال',
    'ts' => 'تُسجَّل ساعات تشغيل المعدات في كشف ساعات التشغيل يوميًا طوال مدة العقد، ويلتزم المستأجر أو من يمثله بالتوقيع على الكشف اليومي مع سائق المعدة، ويُقفل الكشف في آخر يوم عمل من كل شهر ميلادي، أو في تاريخ انتهاء العمل بالمشروع أيهما أسبق. ويلتزم المستأجر باعتماد الكشف خلال (48) ثمانٍ وأربعين ساعة من نهاية الشهر الميلادي أو من انتهاء العمل بالمشروع، ويُعد الكشف المعتمد أساسًا لإصدار الفاتورة واستحقاق الأجرة. وإذا لم يعترض المستأجر كتابيًا على الكشف خلال المدة المذكورة، عُدَّ الكشف معتمدًا منه ونافذًا في حقه.',
    'corr_t' => 'بند المراسلات', 'corr' => 'تتم جميع المراسلات والإشعارات بين الطرفين، بما فيها عروض الأسعار والعقود وكشوف ساعات التشغيل المعتمدة والفواتير والإنذارات، عبر البريد الإلكتروني الرسمي للمستأجر المسجل في هذا العقد (%s) والبريد الإلكتروني الرسمي لسجما (%s)، وتُعد الرسالة المرسلة إلى البريد الرسمي للمستأجر مستلمة من تاريخ إرسالها، ويلتزم المستأجر بإبلاغ سجما كتابيًا بأي تغيير في بريده الرسمي.',
    'indep_t' => 'بند استقلال الالتزام بالسداد',
    'indep' => 'هذا العقد عقد تأجير معدات فقط، ولا يرتبط التزام المستأجر بسداد الأجرة المستحقة في مواعيدها المحددة في هذا العقد، سواء أكانت أسبوعية أم في نهاية الشهر الميلادي، بتحصيل المستأجر أي مبالغ من الشركة مالكة المشروع أو من أي جهة أخرى، ولا يجوز للمستأجر تأجيل السداد أو الامتناع عنه بحجة عدم استلام مستحقاته من الغير، وتظل شركة سجما غير مسؤولة عن أي تأخير في تحصيل المستأجر لمستحقاته لدى الغير.',
    'indep_q' => 'الأسعار الواردة في هذا العرض أسعار تأجير معدات فقط، والسداد التزام مستقل على المستأجر لا يرتبط بتحصيله لمستحقاته من مالك المشروع أو من أي طرف آخر.', 'housing' => 'سكن وإعاشة المشغّلين', 'qref' => 'مرجع عرض السعر',
  ];
  if ($l !== 'en') return $ar;
  return [
    'quote' => 'Equipment Rental Quotation', 'contract' => 'Equipment Rental Contract', 'no' => 'Quotation No.', 'cno' => 'Contract No.', 'req' => 'Client request No.', 'reqd' => 'Request date', 'wa' => 'WhatsApp',
    'date' => 'Issue date', 'valid' => 'Valid until', 'client' => 'Client', 'site' => 'Rental site', 'map' => 'Map', 'start' => 'Rental start', 'deliv' => 'Confirmed delivery', 'deliv_tbd' => 'Fixed on acceptance and booking confirmation',
    'item' => 'Item', 'qty' => 'Qty', 'dur' => 'Duration', 'unit' => 'Unit price', 'who' => 'Borne by', 'line' => 'Total', 'sigma' => 'Sigma', 'renter' => 'Renter', 'incl' => 'Included',
    'sub' => 'Subtotal', 'disc' => 'Discount', 'vat' => 'VAT', 'total' => 'Total (SAR)', 'paytitle' => 'Payment method and instalments', 'due' => 'Due date', 'due_tbd' => 'Set on confirmation', 'inst' => 'Instalment', 'pct' => 'Share', 'amt' => 'Amount (SAR)',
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
    'ft' => ['www.sigmaeast.com', 'Saturday to Thursday 8 am to 6 pm, Friday closed', sd_co('phone') . ' · ' . sd_co('mail'), 'We reply within an hour during working hours'],
    'prevail' => 'This contract is made in Arabic and English; the Arabic text prevails in case of any difference.',
    'prevail_q' => 'This quotation is issued in Arabic and English; the Arabic text prevails in case of any difference.',
    'pre' => 'This contract is concluded on the basis of quotation No. %s approved by the client on %s; its items and prices carry over unchanged except by an approved official request.',
    'email' => 'Official e-mail', 'party1' => 'First party (lessor)', 'party2' => 'Second party (lessee)', 'eqlist' => 'Rented equipment', 'code' => 'Code', 'chassis' => 'Chassis No.', 'crew_of' => 'part of', 'period' => 'Duration',
    'ts_t' => 'Approval of the operating hours sheet', 'end_t' => 'Ending the contract on breach',
    'ts' => 'The operating hours of the equipment are recorded daily in the operating hours sheet throughout the term of this contract, and the renter or its representative shall sign the daily sheet together with the equipment driver. The sheet is closed on the last working day of each calendar month or on the date the work on the project ends, whichever comes first. The renter shall approve the sheet within forty-eight (48) hours of the end of the calendar month or of the end of the work on the project, and the approved sheet is the basis for issuing the invoice and for the rent falling due. If the renter does not object to the sheet in writing within that period, the sheet is deemed approved by the renter and binding on it.',
    'corr_t' => 'Correspondence', 'corr' => 'All correspondence and notices between the two parties, including quotations, contracts, approved operating hours sheets, invoices and warnings, are made through the renter\'s official e-mail recorded in this contract (%s) and Sigma\'s official e-mail (%s). A message sent to the renter\'s official e-mail is deemed received on the date it is sent, and the renter shall notify Sigma in writing of any change to its official e-mail.',
    'kq' => 'Quotation', 'kc' => 'Contract', 'sub_q' => '', 'sub_c' => '', 'indep_t' => 'Independence of the payment obligation',
    'indep' => 'This contract is an equipment rental contract only. The renter\'s obligation to pay the rent due on the dates set out in this contract, whether weekly or at the end of the calendar month, is not linked to the renter collecting any amounts from the company that owns the project or from any other party. The renter may not postpone or withhold payment on the ground that it has not received its own dues from others, and Sigma is not responsible for any delay in the renter collecting its dues from others.',
    'indep_q' => 'The prices in this quotation are equipment rental prices only. Payment is an independent obligation of the renter and is not linked to the renter collecting its own dues from the project owner or any other party.',
    'c_terms' => 'Basic terms', 'housing' => 'Operator housing and meals', 'qref' => 'Quotation reference',
  ];
}
// shared document styles, in the look of the company profile (SIGMA-Profile-2026): white pages, black type, Sigma orange accents,
// small logo with the section name on top, orange kicker with a short line, big bold title, thin rules, page number at the foot
function sd_css() { return <<<CSS
:root{--ink:#141517;--or:#F58921;--gr:#F3F4F6;--ln:#E2E4E8;--tx:#4A4D53;--mu:#8A8D93}
*{box-sizing:border-box}body{margin:0;background:var(--gr);color:var(--ink);font:13.5px/1.7 "Readex Pro",Tahoma,sans-serif}
.en{font-family:Montserrat,"Readex Pro",sans-serif;direction:ltr;unicode-bidi:isolate}
.bar{max-width:820px;margin:16px auto 0;padding:0 12px;display:flex;gap:10px;justify-content:flex-end;flex-wrap:wrap}
.bar button,.bar a{font:500 15px "Readex Pro";border:0;border-radius:6px;padding:10px 18px;cursor:pointer;background:var(--ink);color:#fff;text-decoration:none}
.bar a.wa{background:#128C4A}.bar .ok{background:var(--or)}.bar .gh{background:#fff;color:var(--ink);border:1px solid var(--ln)}.bar a.gh[aria-current]{background:var(--ink);color:#fff;border-color:var(--ink)}
.doc{max-width:820px;margin:12px auto 24px;background:#fff;padding:34px 40px 0;border-right:6px solid var(--or);position:relative}
.doc[dir=ltr]{border-right:0;border-left:6px solid var(--or)}
.hd{display:flex;justify-content:space-between;align-items:center;gap:20px}
.hd .sec{color:var(--mu);font-size:12.5px}.hd img{height:46px;display:block}
.idn{display:flex;justify-content:space-between;align-items:flex-end;gap:16px;flex-wrap:wrap;margin:22px 0 0}.idn>div:first-child{flex:1 1 55%}.idn .co{flex:0 0 auto}
.idn .co b{display:block;font:600 12.5px Montserrat,sans-serif;letter-spacing:.08em;color:var(--ink)}.idn .co span{display:block;color:var(--mu);font-size:11px}
.kick{display:flex;align-items:center;gap:10px;color:var(--or);font-weight:500;font-size:13px;margin-top:4px}.kick:before{content:"";width:28px;height:2px;background:var(--or);flex:none}
h1{font-size:30px;line-height:1.25;font-weight:700;margin:6px 0 2px;letter-spacing:-.01em}
.sub{color:var(--mu);font-size:13px;margin:0 0 4px}
.cts{display:flex;justify-content:space-between;flex-wrap:wrap;gap:4px 18px;border-top:1px solid var(--ln);margin:14px 0 0;padding:10px 0 0;font-size:12px;color:var(--tx)}
.cts b{font-weight:600;color:var(--ink)}
.vb{display:flex;gap:14px;align-items:center;justify-content:space-between;border-top:1px solid var(--ln);border-bottom:1px solid var(--ln);padding:10px 0;margin:12px 0;font-size:12px;color:var(--tx)}
.vb .qr{flex:none;width:86px;height:86px}.vb .qr img,.vb .qr canvas{width:86px!important;height:86px!important}.vb b{color:var(--ink);font-weight:500}.vb .w{color:#9a3412;margin-top:4px}
.meta{display:grid;grid-template-columns:repeat(4,1fr);gap:0;margin:18px 0 16px;border-top:2px solid var(--ink)}
.meta>div{padding:9px 12px 9px 10px;border-bottom:1px solid var(--ln);border-inline-start:1px solid var(--ln)}.meta>div:nth-child(4n+1){border-inline-start:0;padding-inline-start:0}
.meta span{display:block;color:var(--mu);font-size:11.5px}.meta b{font-weight:600}
table{width:100%;border-collapse:collapse}th{background:none;color:var(--mu);font-weight:500;padding:7px 8px;text-align:start;font-size:11.5px;border-bottom:2px solid var(--ink)}
td{padding:7px 8px;border-bottom:1px solid var(--ln);vertical-align:top}td.n{font-family:Montserrat,"Readex Pro";white-space:nowrap}tr.subi td:first-child{padding-inline-start:22px;color:var(--tx)}
.rt{color:var(--tx)}
.tot{margin:12px 0 0 0;margin-inline-start:auto;width:min(340px,100%)}.tot div{display:flex;justify-content:space-between;padding:5px 0;border-bottom:1px solid var(--ln)}
.tot .g{font-size:18px;font-weight:700;border-top:2px solid var(--ink);border-bottom:2px solid var(--or);color:var(--ink)}.tot .g b{color:var(--or)}
h2{display:flex;align-items:center;gap:10px;font-size:15.5px;font-weight:700;margin:22px 0 8px}h2:before{content:"";width:22px;height:2px;background:var(--or);flex:none}
.terms{white-space:pre-line;color:var(--tx)}ul.l{margin:0;padding:0;padding-inline-start:18px;color:var(--tx)}ul.l li::marker{color:var(--or)}
.h72,.indep{border-inline-start:3px solid var(--or);background:#fff7ed;padding:8px 12px;margin:8px 0;font-weight:500}
.indep{color:var(--ink)}
.two{display:grid;grid-template-columns:1fr 1fr;gap:20px}
.sig{display:flex;justify-content:space-between;gap:20px;margin-top:28px;color:var(--mu);font-size:13px;page-break-inside:avoid}.sig>div{width:45%;border-top:2px solid var(--ink);padding-top:6px;min-height:120px;position:relative}
.sig .imgs{display:flex;gap:10px;align-items:flex-end;margin-top:6px}.sig .imgs img{max-height:96px;max-width:150px}
.ft{margin-top:26px;border-top:1px solid var(--ln);padding:10px 0 14px;color:var(--mu);font-size:11.5px;display:flex;justify-content:space-between;flex-wrap:wrap;gap:4px 14px}
.ft b{font-weight:500;color:var(--tx)}
.edge{height:7px;margin:0 -40px;background:repeating-linear-gradient(90deg,var(--or) 0 34px,transparent 34px 58px)}
.box{max-width:820px;margin:12px auto;background:#fff;padding:18px 22px;border:1px solid var(--ln);border-radius:8px}.box h3{margin:0 0 8px;font-size:16px}
.box label{display:block;font-size:13px;color:var(--tx);margin:8px 0 4px}.box input,.box textarea{width:100%;font:inherit;padding:9px 10px;border:1px solid #c9ccd1;border-radius:6px}
.box button{margin-top:10px;font:500 15px "Readex Pro";border:0;border-radius:6px;padding:10px 18px;cursor:pointer;background:var(--ink);color:#fff}
.note{padding:10px 14px;border-radius:6px;background:#ecfdf3;color:#05603a;max-width:820px;margin:12px auto}.note.e{background:#fef3f2;color:#b42318}
@media(max-width:640px){.doc{padding:22px 16px 0}.edge{margin:0 -16px}h1{font-size:24px}.meta{grid-template-columns:1fr 1fr}.meta>div:nth-child(4n+1){padding-inline-start:10px;border-inline-start:1px solid var(--ln)}.meta>div:nth-child(2n+1){border-inline-start:0;padding-inline-start:0}.two{grid-template-columns:1fr}.vb{flex-direction:column;align-items:flex-start}}
@page{size:A4;margin:12mm 12mm 14mm;@bottom-left{content:counter(page) " / " counter(pages);direction:ltr;unicode-bidi:isolate;font:600 8.5pt Montserrat,sans-serif;color:#141517}@bottom-right{content:"سجما المعمارية للمقاولات العامة";font:8pt "Readex Pro",Tahoma,sans-serif;color:#8A8D93}}
@media print{body{background:#fff;font-size:12px}.bar,.box,.note,.noprint{display:none!important}.doc{margin:0;padding:0;border:0;max-width:none}.edge{margin:0}h1{font-size:26px}
th,.tot .g,.h72,.indep,.edge,.kick:before,h2:before{-webkit-print-color-adjust:exact;print-color-adjust:exact}.pb{page-break-before:always}tr{break-inside:avoid}
.ctr{font-size:10.4px;line-height:1.55}.ctr .hd img{height:34px}.ctr .idn{margin-top:4px}.ctr h1{font-size:19px;margin:2px 0 0}.ctr .sub{font-size:10px;margin:0}.ctr .kick{font-size:11px}
.ctr .cts{font-size:9.5px;margin-top:5px;padding-top:4px}.ctr .meta{margin:6px 0;grid-template-columns:repeat(4,1fr)}.ctr .meta>div{padding:3px 6px}.ctr .meta span{font-size:9.5px}
.ctr .vb{margin:5px 0;padding:4px 0;font-size:9.5px;line-height:1.45}.ctr .vb .qr,.ctr .vb .qr img,.ctr .vb .qr canvas{width:62px!important;height:62px!important}
.ctr td,.ctr th{padding:2px 5px}.ctr th{font-size:9.5px}.ctr td small{font-size:9px}.ctr h2{margin:7px 0 3px;font-size:12px}.ctr p{margin:3px 0}
.ctr .pt{display:grid;grid-template-columns:1.35fr 1fr;gap:16px;align-items:start}.ctr .pt h2{margin-top:6px}.ctr .tot{width:100%;margin-top:8px}.ctr .tot div{padding:2px 0}.ctr .tot .g{font-size:14px}
.ctr .h72,.ctr .indep{padding:4px 8px;margin:4px 0;font-size:10.2px}.ctr ul.l.cols{columns:2;column-gap:20px}.ctr ul.l li{break-inside:avoid}.ctr .terms{font-size:10px}
.ctr .sig{margin-top:10px}.ctr .sig>div{min-height:74px}.ctr .sig .imgs img{max-height:70px}.ctr .edge{margin-top:6px;height:5px}
.idn{margin-top:12px}.cts{margin-top:8px;padding-top:6px;font-size:11px}.meta{margin:12px 0 10px}.meta>div{padding:5px 8px}.vb{margin:8px 0;padding:6px 0;font-size:11px}
td{padding:4px 6px}th{padding:5px 6px}h2{margin:14px 0 5px;font-size:14px}.sig{margin-top:18px}.sig>div{min-height:96px}.ft{display:none}.edge{margin-top:10px}}
CSS; }

// ---------- a rental contract's invoices and payments (Ahmed, 23 Dec 2026: «اين الفاتوره والسندات له» + «السداد لابد ان الصفحه تسجله او تحذف او تعدله»)
// A site contract's invoices live with the other sales documents (كل الحسابات), under a contract entry that carries the contract's number
// and its id ('sc'). A payment is only ever a receipt (SG-RV) on one of those invoices; the instalment dates are due dates only.
function sd_ctr_qy_id($d, $c) { foreach ((array)($d['ctr'] ?? []) as $id => $x) if (($x['sc'] ?? '') === $c['id']) return $id; return null; }
function sd_ctr_client($c) { if (!function_exists('crm_req_meta')) require_once __DIR__ . '/crm-lib.php'; return (string)(crm_req_meta()[$c['qid']]['client'] ?? ''); }
// invoices of the contract with what was paid on each, and the receipts in date order
function sd_ctr_money($c, $d = null) {
  if ($d === null) { require_once __DIR__ . '/qy-lib.php'; $d = qy_all(); }
  $o = ['inv' => [], 'rcpt' => [], 'total' => 0.0, 'paid' => 0.0, 'rem' => 0.0, 'qid' => null];
  $id = sd_ctr_qy_id($d, $c); if ($id === null) return $o; $o['qid'] = $id;
  foreach ((array)$d['ctr'][$id]['refs'] as $ref) { $i = $d['inv'][$ref] ?? null; if (!$i || !empty($i['draft']) || !empty($i['rtn'])) continue;
    $o['inv'][$ref] = $i; $o['total'] += $i['total']; $o['paid'] += (float)($i['paid'] ?? 0); $o['rem'] += (float)($i['due'] ?? 0) + (float)($i['ret'] ?? 0); }
  foreach ((array)$d['rcpt'] as $rn => $r) if (isset($o['inv'][$r['inv'] ?? ''])) $o['rcpt'][$rn] = $r;
  uasort($o['rcpt'], fn($a, $b) => strcmp($a['date'] . ($a['at'] ?? ''), $b['date'] . ($b['at'] ?? '')));
  foreach (['total', 'paid', 'rem'] as $k) $o[$k] = round($o[$k], 2);
  return $o;
}
// the instalments of a contract with their status from the receipts: paid in order, oldest instalment first
function sd_ctr_inst($c, $M = null, $today = null) {
  $M ??= sd_ctr_money($c); $today ??= date('Y-m-d'); $soon = date('Y-m-d', strtotime($today . ' +7 days')); $tot = (float)$c['T']['total'];
  $recs = array_values($M['rcpt']); $ri = 0; $carry = 0.0; $out = [];
  foreach ((array)($c['q']['inst'] ?? []) as $i => $p) {
    $amt = round($tot * (float)($p[1] ?? 0) / 100, 2); $need = $amt; $paidOn = '';
    while ($need > 0.009) {
      if ($carry <= 0.009) { if (!isset($recs[$ri])) break; $carry = (float)$recs[$ri]['amount']; $paidOn = $recs[$ri]['date']; $ri++; }
      $take = min($carry, $need); $carry -= $take; $need -= $take; if ($need <= 0.009) break;
    }
    if ($need <= 0.009 && $paidOn === '' && $ri > 0) $paidOn = $recs[$ri - 1]['date'];
    $due = $p['due'] ?? ''; $st = $need <= 0.009 ? 'paid' : ($due === '' ? 'nodate' : ($due < $today ? 'late' : ($due <= $soon ? 'soon' : 'later')));
    $out[] = ['i' => $i, 'label' => (string)($p[0] ?? ''), 'pct' => (float)($p[1] ?? 0), 'amount' => $amt, 'due' => $due, 'left' => round(max(0, $need), 2), 'paid' => $st === 'paid' ? $paidOn : '', 'st' => $st];
  }
  return $out;
}
// a contract can be reopened for changes while nothing has started on it: no handover, no invoice, no timesheet line
function sd_ctr_started($c) {
  if (!empty($c['handover'])) return 'سُلّمت المعدة بمحضر';
  if (function_exists('inv_of_contract') || is_file(__DIR__ . '/inv-lib.php')) { require_once __DIR__ . '/inv-lib.php'; if (inv_of_contract($c['id'])) return 'صدرت له فاتورة شهرية'; }
  $M = sd_ctr_money($c); if ($M['inv']) return 'صدرت له فاتورة ' . array_key_first($M['inv']);
  foreach (sigma_json('ts.json') as $t) if (($t['ctr'] ?? '') === $c['id'] || (($t['qid'] ?? '') !== '' && $t['qid'] === $c['qid'])) return 'سُجّلت عليه ساعات في التايم شيت';
  return '';
}
