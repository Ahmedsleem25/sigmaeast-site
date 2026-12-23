<?php
// Official e-mails log. Ahmed, 21 Dec 2026: every official e-mail between Sigma and the client is listed «في الاثنين»: on the client's
// page in the admin and on the client's account page. Each send adds one line (who, when, from, to, subject, which document); a link
// that carries an approval token is never stored, only the document's plain page.
if (!defined('SIGMA_DATA')) exit;

const ML_KIND = ['quote' => 'عرض سعر', 'contract' => 'عقد', 'ts' => 'تايم شيت معتمد', 'code' => 'رمز دخول صفحة الحساب', 'rep' => 'تقرير التحصيل', 'other' => 'رسالة'];

function ml_all() { return sigma_read('maillog.jsonl'); }

// $m: kind, no (document number), ctr, qid, cl (client id), link (plain page), ym (timesheet month)
function ml_add($to, $subject, $ok, $m = []) {
  $me = function_exists('sg_me') ? ($GLOBALS['SG_ME']['name'] ?? '') : '';
  $cl = (string)($m['cl'] ?? '');
  if ($cl === '' && !empty($m['qid']) && function_exists('crm_req_meta')) $cl = (string)(crm_req_meta()[$m['qid']]['client'] ?? '');
  $rec = ['at' => date('c'), 'kind' => isset(ML_KIND[$m['kind'] ?? '']) ? $m['kind'] : 'other', 'from' => sd_co('mail') ?: SD_MAIL, 'to' => (string)$to, 's' => (string)$subject,
    'ok' => (bool)$ok, 'by' => $me !== '' ? $me : (($m['kind'] ?? '') === 'code' ? 'العميل' : 'النظام'), 'no' => (string)($m['no'] ?? ''), 'ctr' => (string)($m['ctr'] ?? ''),
    'qid' => (string)($m['qid'] ?? ''), 'cl' => $cl, 'link' => (string)($m['link'] ?? ''), 'ym' => (string)($m['ym'] ?? '')] + (!empty($m['auto']) ? ['auto' => (string)$m['auto']] : []) + (!$ok && !empty($m['err']) ? ['err' => mb_substr((string)$m['err'], 0, 160)] : []);
  sigma_append('maillog.jsonl', $rec);
  return $rec;
}

// for one client in the admin: lines linked to the client, or to the client's requests and contracts
function ml_for_client($clId, $qids = []) {
  $q = array_flip($qids);
  $L = array_values(array_filter(ml_all(), fn($x) => ($clId !== '' && ($x['cl'] ?? '') === $clId) || (($x['qid'] ?? '') !== '' && isset($q[$x['qid']]))));
  usort($L, fn($a, $b) => strcmp($b['at'], $a['at'])); return $L;
}
// for one contract on the client's own account page: its quote, its contract and its timesheets (sign-in codes left out)
function ml_for_contract($c) {
  $L = array_values(array_filter(ml_all(), fn($x) => ($x['kind'] ?? '') !== 'code' && !empty($x['ok']) && (($x['ctr'] ?? '') === $c['id'] || (($x['qid'] ?? '') !== '' && ($x['qid'] ?? '') === ($c['qid'] ?? '')))));
  usort($L, fn($a, $b) => strcmp($b['at'], $a['at'])); return $L;
}
function ml_when($at) {
  $M = ['يناير', 'فبراير', 'مارس', 'أبريل', 'مايو', 'يونيو', 'يوليو', 'أغسطس', 'سبتمبر', 'أكتوبر', 'نوفمبر', 'ديسمبر'];
  $t = strtotime($at); return $t ? (int)date('j', $t) . ' ' . $M[(int)date('n', $t) - 1] . ' ' . date('Y', $t) . ' · ' . date('H:i', $t) : '';
}
// one table, used in the admin and on the client's page
function ml_table($L, $admin = false) {
  if (!$L) return '<p class="mu" style="margin:0">لا توجد مراسلات رسمية مسجلة حتى الآن.</p>';
  $h = '<div class="tbl"><table><thead><tr class="hd"><th>التاريخ</th><th>النوع</th><th>الموضوع</th><th>من</th><th>إلى</th>' . ($admin ? '<th>أرسلها</th><th>الحالة</th>' : '') . '</tr></thead><tbody>';
  foreach ($L as $x) {
    $s = htmlspecialchars($x['s'], ENT_QUOTES, 'UTF-8');
    if (($x['link'] ?? '') !== '' && str_starts_with($x['link'], SIGMA_SITE . '/')) $s = '<a href="' . htmlspecialchars($x['link'], ENT_QUOTES, 'UTF-8') . '" target="_blank" rel="noopener">' . $s . '</a>';
    $h .= '<tr><td class="w" style="white-space:nowrap">' . ml_when($x['at']) . '</td><td data-l="النوع">' . (ML_KIND[$x['kind']] ?? '') . '</td><td data-l="الموضوع">' . $s . '</td><td data-l="من" class="en">' . htmlspecialchars($x['from'], ENT_QUOTES, 'UTF-8') . '</td><td data-l="إلى" class="en">' . htmlspecialchars($x['to'], ENT_QUOTES, 'UTF-8') . '</td>'
      . ($admin ? '<td>' . htmlspecialchars($x['by'], ENT_QUOTES, 'UTF-8') . '</td><td>' . ($x['ok'] ? '<span class="pill ok">أُرسل</span>' : '<span class="pill dg">تعذّر الإرسال</span>') . '</td>' : '') . '</tr>';
  }
  return $h . '</tbody></table></div>';
}
