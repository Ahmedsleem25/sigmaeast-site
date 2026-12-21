<?php
// Approved timesheet of a contract for one month, as a page the client opens from the official e-mail (Ahmed, 21 Dec 2026:
// «ارسال التيم شيت المعتمد للمعدة من خلال سجما يكون به زرار ارسال الي الايميل يرسل لايميل العميل ويسجل بعد الارسال علي صفحه العميل»).
// The page is read-only and opens only with its own key; it shows the lines as they are recorded, nothing is written here.
if (!defined('SIGMA_DATA')) exit;
require_once __DIR__ . '/ts-lib.php'; require_once __DIR__ . '/fleet-lib.php';

const TSD_M = ['يناير', 'فبراير', 'مارس', 'أبريل', 'مايو', 'يونيو', 'يوليو', 'أغسطس', 'سبتمبر', 'أكتوبر', 'نوفمبر', 'ديسمبر'];
function tsd_month_label($ym) { return TSD_M[(int)substr($ym, 5, 2) - 1] . ' ' . substr($ym, 0, 4); }
function tsd_key($cid, $ym) { return sigma_quote_key('ts:' . $cid . ':' . $ym); }
function tsd_url($cid, $ym) { return SIGMA_SITE . '/timesheet/?c=' . rawurlencode($cid) . '&m=' . $ym . '&k=' . tsd_key($cid, $ym); }
// a contract's lines in a month (linked through its quote), oldest first
function tsd_lines($c, $ym, $all = null) {
  $L = array_values(array_filter($all ?? ts_all(), fn($r) => ($r['qid'] ?? '') !== '' && $r['qid'] === ($c['qid'] ?? '') && substr($r['date'], 0, 7) === $ym));
  usort($L, fn($a, $b) => strcmp($a['date'] . $a['from'], $b['date'] . $b['from'])); return $L;
}
// [lines, approved, hours]
function tsd_count($L) { $ok = 0; $h = 0; foreach ($L as $r) { if (ts_state($r) === 'ok') $ok++; $h += $r['hrs']; } return [count($L), $ok, round($h, 2)]; }
// contracts with timesheet lines in a month: [cid => [contract, lines]]
function tsd_month_contracts($ym, $all = null) {
  $all = $all ?? ts_all(); $byQ = [];
  foreach ($all as $r) if (($r['qid'] ?? '') !== '' && substr($r['date'], 0, 7) === $ym) $byQ[$r['qid']] = 1;
  $out = [];
  foreach (sd_contracts() as $c) if (isset($byQ[$c['qid']]) && $c['state'] !== 'void') $out[$c['id']] = [$c, tsd_lines($c, $ym, $all)];
  return $out;
}
// why the approved timesheet cannot be sent yet ('' when it can)
function tsd_block($c, $L) {
  [$n, $ok] = tsd_count($L);
  if (!$n) return 'لا توجد سطور تايم شيت لهذا العقد في هذا الشهر.';
  if ($ok < $n) return 'لم تُعتمد كل السطور بعد (' . $ok . ' من ' . $n . ').';
  if (!in_array($c['state'], ['active', 'ended'], true)) return 'العقد غير ساري.';
  if (($c['req']['email'] ?? '') === '') return 'العقد صدر دون إيميل رسمي للعميل.';
  return '';
}
function tsd_send($c, $ym, $L) {
  [$n, , $h] = tsd_count($L); $days = count(array_unique(array_column($L, 'date')));
  $b = 'السلام عليكم ' . ($c['req']['name'] ?? '') . "،\n\nنرسل إليكم كشف ساعات التشغيل (التايم شيت) المعتمد لشهر " . tsd_month_label($ym) . ' على العقد رقم ' . $c['no'] . ': ' . $days . ' يوم عمل بإجمالي ' . ts_fmt($h) . " ساعة.\n\nللاطلاع على التايم شيت وطباعته:\n" . tsd_url($c['id'], $ym)
    . "\n\nيُرجى مراجعته واعتماده أو إرسال ملاحظاتكم خلال 48 ساعة، وفق بند اعتماد كشف ساعات التشغيل في العقد." . sd_mail_foot();
  return sd_mail($c['req']['email'], 'التايم شيت المعتمد لشهر ' . tsd_month_label($ym) . ' · عقد ' . $c['no'], $b, ['kind' => 'ts', 'no' => $c['no'], 'ctr' => $c['id'], 'qid' => $c['qid'], 'link' => tsd_url($c['id'], $ym), 'ym' => $ym]);
}
// the page body (company header, contract, month, the lines and their totals)
function tsd_html($c, $ym, $L) {
  $eq = fl_eq(); $dr = fl_drivers(); $e = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
  [$n, $ok, $h] = tsd_count($L); $std = ts_std(); $dh = []; foreach ($L as $r) $dh[$r['eq'] . '|' . $r['date']] = ($dh[$r['eq'] . '|' . $r['date']] ?? 0) + $r['hrs'];
  $ot = 0; foreach ($dh as $v) $ot += max(0, $v - $std); $W = ['الأحد', 'الاثنين', 'الثلاثاء', 'الأربعاء', 'الخميس', 'الجمعة', 'السبت'];
  $rows = ''; $sw = 0; $sd = 0;
  foreach ($L as $r) { $p = ts_parts($r); $sw += $p['wait']; $sd += $p['down']; $t = strtotime($r['date']);
    $rows .= '<tr><td>' . $W[(int)date('w', $t)] . ' ' . (int)date('j', $t) . '</td><td><b class="en">' . $e($eq[$r['eq']]['code'] ?? '') . '</b> ' . $e($eq[$r['eq']]['name'] ?? '') . '</td><td>' . $e($dr[$r['drv']]['name'] ?? '—') . '</td><td class="en">' . $e($r['from'] . '–' . $r['to']) . '</td><td class="n">' . ts_fmt($r['hrs']) . '</td><td class="n">' . ts_fmt($p['op']) . '</td><td class="n">' . ts_fmt($p['wait']) . '</td><td class="n">' . ts_fmt($p['down']) . '</td><td>' . (ts_state($r) === 'ok' ? 'معتمد' : TS_ST[ts_state($r)][0]) . '</td><td class="nt">' . $e(!empty($r['auto']) && str_starts_with((string)($r['note'] ?? ''), 'تعبئة تلقائية') ? '' : ($r['note'] ?? '')) . '</td></tr>'; }
  $logo = SIGMA_SITE . '/logo-lg.webp';
  return '<div class="tsd"><header class="hd"><div><h1>كشف ساعات التشغيل (التايم شيت)</h1><p>' . $e(sd_co('co_ar')) . ' · السجل التجاري ' . $e(sd_co('cr')) . ' · الرقم الضريبي ' . $e(sd_co('tax')) . '</p></div><img src="' . $logo . '" alt="سجما"></header>'
    . '<div class="meta"><div><span>العقد</span><b class="en">' . $e($c['no']) . '</b></div><div><span>المستأجر</span><b>' . $e($c['req']['name'] ?? '') . '</b></div><div><span>الشهر</span><b>' . tsd_month_label($ym) . '</b></div><div><span>الموقع</span><b>' . $e(implode('، ', array_unique(array_filter(array_column($L, 'site')))) ?: '—') . '</b></div></div>'
    . '<div class="tot"><div><span>أيام العمل</span><b>' . count(array_unique(array_column($L, 'date'))) . '</b></div><div><span>إجمالي الساعات</span><b>' . ts_fmt($h) . '</b></div><div><span>انتظار / توقف</span><b>' . ts_fmt($sw) . ' / ' . ts_fmt($sd) . '</b></div><div><span>ساعات إضافية (فوق ' . ts_fmt($std) . ' س يومياً)</span><b>' . ts_fmt($ot) . '</b></div><div><span>السطور المعتمدة</span><b>' . $ok . ' من ' . $n . '</b></div></div>'
    . '<div class="tw"><table><thead><tr><th>اليوم</th><th>المعدة</th><th>السائق</th><th>من–إلى</th><th>الساعات</th><th>تشغيل</th><th>انتظار</th><th>توقف</th><th>الحالة</th><th>ملاحظة</th></tr></thead><tbody>' . ($rows ?: '<tr><td colspan="10">لا توجد سطور في هذا الشهر.</td></tr>') . '</tbody></table></div>'
    . '<div class="sg"><div><span>عن سجما</span></div><div><span>اعتماد المستأجر (الاسم والتوقيع والختم)</span></div></div>'
    . '<p class="ft">' . $e(sd_co('co_ar')) . ' · ' . $e(sd_co('mail') ?: SD_MAIL) . ' · www.sigmaeast.com</p></div>';
}
function tsd_css() {
  return '.tsd{max-width:1000px;margin:18px auto;background:#fff;border:1px solid #dfe4ec;border-radius:10px;padding:22px 24px;color:#0E1B2A;font:14px/1.7 "Readex Pro",Tahoma,sans-serif}'
    . '.tsd .hd{display:flex;justify-content:space-between;align-items:center;gap:16px;border-bottom:3px solid #F58921;padding-bottom:10px}.tsd .hd img{height:62px}.tsd h1{font-size:20px;margin:0}.tsd .hd p{margin:2px 0 0;color:#5a6272;font-size:12.5px}'
    . '.tsd .meta,.tsd .tot{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:8px;margin:12px 0}.tsd .meta div,.tsd .tot div{background:#f4f6f9;border-radius:8px;padding:8px 10px}.tsd span{display:block;color:#5a6272;font-size:12px}.tsd .tot b{font:600 17px Montserrat,"Readex Pro"}'
    . '.tsd .tw{overflow-x:auto}.tsd table{width:100%;border-collapse:collapse;font-size:13px}.tsd th{background:#0f2340;color:#fff;font-weight:500;padding:7px;text-align:right}.tsd td{padding:6px 7px;border-bottom:1px solid #e5e9f0}.tsd td.n{font-family:Montserrat,"Readex Pro";white-space:nowrap}.tsd td.nt{color:#5a6272;font-size:12px}'
    . '.tsd .sg{display:grid;grid-template-columns:1fr 1fr;gap:24px;margin-top:26px}.tsd .sg div{border-top:2px solid #0E1B2A;padding-top:6px;min-height:60px}.tsd .ft{text-align:center;color:#5a6272;font-size:12px;margin:18px 0 0}.en{direction:ltr;unicode-bidi:isolate}'
    . '@media print{body{background:#fff}.bar,.noprint{display:none!important}.tsd{border:0;margin:0;padding:0;max-width:none}th,.tsd .meta div,.tsd .tot div{-webkit-print-color-adjust:exact;print-color-adjust:exact}tr{break-inside:avoid}@page{size:A4 landscape;margin:10mm}}';
}
