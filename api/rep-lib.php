<?php
// Collection reports (Ahmed, 23 Dec 2026): «تقرير عن المبلغ المحصله في الشهر والمبلغ التي سوف تحصل في نفس الشهر ومن مستحق عليه خلال الشهر
// وعملا الذي ماذال يوجد بهم اي اجراء قضائي تقرير كامل يرسل pdf» + «ارسال علي واتس» + «وايميل» + a daily report sent every day by e-mail
// + a one-time report «لمره واحده» + «لا للميل الي اسجله وليس لي»: reports go only to the addresses he registers in the admin.
// Read-only: every figure comes from fin_board() (receipts, invoices, contracts, Qoyod), the same totals the home screen shows. Nothing is written
// but this module's own settings file (reports.json) and the e-mail log.
if (!defined('SIGMA_DATA')) exit;

const REP_FILE = 'reports.json';
const REP_MN = ['يناير', 'فبراير', 'مارس', 'أبريل', 'مايو', 'يونيو', 'يوليو', 'أغسطس', 'سبتمبر', 'أكتوبر', 'نوفمبر', 'ديسمبر'];
const REP_DAYS = ['الأحد', 'الاثنين', 'الثلاثاء', 'الأربعاء', 'الخميس', 'الجمعة', 'السبت'];
const REP_MONTH_HOUR = 9; // the monthly report leaves on the 1st at 9 in the morning (Riyadh)

function rep_cfg() {
  $c = sigma_json(REP_FILE);
  return ['mails' => array_values(array_filter((array)($c['mails'] ?? []), 'is_string')), 'wa' => array_values(array_filter(array_map('strval', (array)($c['wa'] ?? [])), fn($n) => rep_wa_norm($n) !== '')),
    'daily' => !empty($c['daily']), 'hour' => max(0, min(23, (int)($c['hour'] ?? 21))), 'monthly' => !empty($c['monthly']),
    'sent' => (array)($c['sent'] ?? []), 'by' => (string)($c['by'] ?? ''), 'at' => (string)($c['at'] ?? '')];
}
function rep_cfg_put($c) { sigma_json_put(REP_FILE, $c); }
// «0501234567», «+966 50 123 4567», «966501234567» → 966501234567
function rep_wa_norm($n) {
  $d = preg_replace('/\D/', '', strtr((string)$n, '٠١٢٣٤٥٦٧٨٩', '0123456789'));
  if (str_starts_with($d, '00')) $d = substr($d, 2);
  if (preg_match('/^05\d{8}$/', $d)) $d = '966' . substr($d, 1);
  if (preg_match('/^5\d{8}$/', $d)) $d = '966' . $d;
  return preg_match('/^\d{9,15}$/', $d) ? $d : '';
}
// a typed list: e-mails split on spaces, commas or lines; phone numbers only on commas or lines, since a number is often typed with spaces
function rep_split($s, $phones = false) { return preg_split($phones ? '/[\r\n,،;]+/u' : '/[\s,،;]+/u', (string)$s); }
function rep_list($s, $fn) { $o = []; foreach (rep_split($s, $fn === 'rep_wa_norm') as $x) if (($x = $fn(trim($x))) !== '') $o[$x] = 1; return array_map('strval', array_keys($o)); }
function rep_mail_norm($m) { $m = strtolower(trim((string)$m)); return filter_var($m, FILTER_VALIDATE_EMAIL) ? $m : ''; }

function rep_date($d) { $t = strtotime((string)$d); return $t ? date('j', $t) . ' ' . REP_MN[date('n', $t) - 1] . ' ' . date('Y', $t) : '—'; }
function rep_money($v) { return number_format((float)$v, 2); }

// the period of a report: kind day (one day), month (Y-m) or range (from–to)
function rep_period($kind, $a = '', $b = '') {
  $today = date('Y-m-d'); $okD = fn($d) => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$d) && strtotime($d);
  if ($kind === 'day') { $d = $okD($a) ? $a : $today; return ['kind' => 'day', 'from' => $d, 'to' => $d, 'title' => 'التقرير اليومي', 'label' => REP_DAYS[(int)date('w', strtotime($d))] . ' ' . rep_date($d)]; }
  if ($kind === 'range') {
    $f = $okD($a) ? $a : substr($today, 0, 8) . '01'; $t = $okD($b) ? $b : $today; if ($t < $f) [$f, $t] = [$t, $f];
    return ['kind' => 'range', 'from' => $f, 'to' => $t, 'title' => 'تقرير التحصيل', 'label' => 'من ' . rep_date($f) . ' إلى ' . rep_date($t)];
  }
  $m = preg_match('/^\d{4}-\d{2}$/', (string)$a) ? $a : substr($today, 0, 7); $f = $m . '-01'; $t = date('Y-m-t', strtotime($f));
  $lab = 'شهر ' . REP_MN[(int)substr($m, 5, 2) - 1] . ' ' . substr($m, 0, 4) . ($today >= $f && $today < $t ? ' · من 1 ' . REP_MN[(int)substr($m, 5, 2) - 1] . ' حتى ' . rep_date($today) : '');
  return ['kind' => 'month', 'from' => $f, 'to' => $t, 'title' => 'تقرير التحصيل الشهري', 'label' => $lab];
}

// figures of a period, from the same records as the home screen (read only)
function rep_data($P) {
  foreach (['quote-lib', 'pay-lib', 'files-lib', 'geo-lib', 'users-lib', 'fleet-lib', 'docs-lib', 'ho-lib', 'end-lib', 'portal-lib', 'inv-lib', 'crm-lib', 'ts-lib', 'fin-lib', 'legal-lib'] as $l) require_once __DIR__ . '/' . $l . '.php';
  $today = date('Y-m-d');
  $reqs = sigma_read('requests.jsonl'); $st = sigma_status_all(); $rmeta = crm_req_meta();
  foreach ($reqs as &$r) { $r = crm_req($r, $rmeta); $r['status'] = $st[$r['id']]['s'] ?? 'جديد'; $r['value'] = $st[$r['id']]['value'] ?? 0; } unset($r);
  $F = fin_board($reqs, pay_rows($reqs, sigma_json('quotes.json'), $today), $today);
  $nm = fn($k) => $F['rows'][$k]['name'] ?? 'عميل بدون سجل';
  $from = $P['from']; $to = $P['to'];
  // money in: receipts and payments dated inside the period
  $col = []; foreach ($F['col'] as $x) if ($x['d'] >= $from && $x['d'] <= $to) $col[] = ['c' => $nm($x['key']), 'd' => $x['d'], 'a' => $x['a'], 'w' => $x['w']];
  usort($col, fn($a, $b) => strcmp($b['d'], $a['d']));
  // still to come in: what falls due inside the period (for a day: that day and the next 7 days) and is not paid yet
  $dueTo = $P['kind'] === 'day' ? date('Y-m-d', strtotime($to . ' +7 days')) : $to;
  $due = [];
  foreach ($F['next'] as $x) if ($x['on'] >= $from && $x['on'] <= $dueTo) $due[] = ['c' => $nm($x['key']), 'on' => $x['on'], 'a' => $x['amount'], 'w' => $x['what'], 'late' => 0];
  foreach ($F['late'] as $x) if ($x['since'] >= $from && $x['since'] <= $dueTo) $due[] = ['c' => $nm($x['key']), 'on' => $x['since'], 'a' => $x['amount'], 'w' => $x['what'], 'late' => 1];
  usort($due, fn($a, $b) => [$a['on'], -$a['a']] <=> [$b['on'], -$b['a']]);
  // who owes: late amounts per client, then what is left that is not late yet (as of today)
  $late = []; $open = []; $lk = [];
  foreach ($F['late'] as $x) { $k = $x['key']; $lk[$k] = $lk[$k] ?? ['c' => $nm($k), 'v' => $F['rows'][$k]['value'] ?? null, 'p' => $F['rows'][$k]['paid'] ?? null, 'l' => 0.0, 'since' => $x['since']];
    $lk[$k]['l'] += $x['amount']; if ($x['since'] < $lk[$k]['since']) $lk[$k]['since'] = $x['since']; }
  foreach ($lk as $r) $late[] = $r + ['days' => (int)round((strtotime($today) - strtotime($r['since'])) / 86400)];
  foreach ($F['rows'] as $k => $r) if (!isset($lk[$k]) && $r['rem'] > 0.009) $open[] = ['c' => $r['name'], 'r' => $r['rem']];
  usort($late, fn($a, $b) => $b['l'] <=> $a['l']); usort($open, fn($a, $b) => $b['r'] <=> $a['r']);
  // clients with a legal action that is not «انتهت»
  $cls = crm_clients(); $lgl = [];
  foreach (legal_all() as $cid => $L) {
    $s = (string)($L['st'] ?? ''); if ($s === '' || $s === 'closed') continue; $ev = legal_last($L); $rk = 'c:' . $cid;
    $lgl[] = ['c' => $cls[$cid]['name'] ?? '—', 'st' => LEGAL_ST[$s][0] ?? $s, 'd' => $ev['date'] ?? '', 't' => $ev ? mb_substr((string)$ev['text'], 0, 160) : '', 'rem' => round($F['rows'][$rk]['rem'] ?? 0, 2)];
  }
  $sum = fn($L, $k) => round(array_sum(array_column($L, $k)), 2);
  $R = ['P' => $P, 'today' => $today, 'at' => date('c'), 'col' => $col, 'due' => $due, 'dueTo' => $dueTo, 'late' => $late, 'open' => $open, 'legal' => $lgl,
    'S' => ['col' => $sum($col, 'a'), 'colN' => count($col), 'due' => $sum($due, 'a'), 'dueN' => count($due), 'late' => round($F['T']['late'], 2), 'lateC' => $F['T']['lateC'], 'rem' => round($F['T']['rem'], 2)]];
  if ($P['kind'] === 'day') { $mS = substr($from, 0, 8) . '01'; $mc = array_filter($F['col'], fn($x) => $x['d'] >= $mS && $x['d'] <= $from); $R['S']['mcol'] = round(array_sum(array_column($mc, 'a')), 2); $R['S']['mcolN'] = count($mc); }
  return $R;
}

// the report's body as HTML: the same markup for the admin page and for the PDF ($pdf: tables styled for mPDF)
function rep_body($R, $pdf = false) {
  $e = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); $P = $R['P']; $S = $R['S'];
  $m = fn($v, $c = '') => '<span class="mn' . ($c ? ' ' . $c : '') . '">' . rep_money($v) . '</span>';
  $tbl = function ($h, $rows, $foot = null, $cls = '') use ($e) {
    $s = '<table class="rt ' . $cls . '"><thead><tr>'; foreach ($h as $x) $s .= '<th>' . $x . '</th>'; $s .= '</tr></thead><tbody>';
    foreach ($rows as $r) { $s .= '<tr>'; foreach ($r as $c) $s .= '<td>' . $c . '</td>'; $s .= '</tr>'; }
    $s .= '</tbody>'; if ($foot) { $s .= '<tfoot><tr>'; foreach ($foot as $c) $s .= '<td>' . $c . '</td>'; $s .= '</tr></tfoot>'; } return $s . '</table>';
  };
  $day = $P['kind'] === 'day';
  $colT = $day ? 'المحصّل في هذا اليوم' : 'المحصّل في الفترة';
  $dueT = $day ? 'المستحق من هذا اليوم وخلال 7 أيام ولم يُحصّل' : 'المستحق في الفترة ولم يُحصّل';
  $K = [[$colT, $S['col'], $S['colN'] . ' سند', 'ok']];
  if ($day) $K[] = ['المحصّل منذ أول الشهر', $S['mcol'], $S['mcolN'] . ' سند', 'ok'];
  $K[] = [$day ? 'مستحق خلال 7 أيام' : 'مستحق ولم يُحصّل', $S['due'], $S['dueN'] . ' دفعة', 'wr'];
  $K[] = ['المتأخر حتى اليوم', $S['late'], $S['lateC'] . ' عميل', 'dg'];
  $K[] = ['إجمالي المتبقي على العملاء', $S['rem'], 'كل العقود والفواتير', ''];
  $s = '';
  if ($pdf) { $s .= '<table class="kp"><tr>'; foreach ($K as [$a, $b, $n, $c]) $s .= '<td class="k ' . $c . '"><div class="kl">' . $a . '</div><div class="kv">' . $m($b) . '</div><div class="kn">' . $n . '</div></td>'; $s .= '</tr></table>'; }
  else { $s .= '<div class="kpis">'; foreach ($K as [$a, $b, $n, $c]) $s .= '<div class="kpi ' . $c . '"><span>' . $a . '</span><b class="rsx" title="ريال سعودي">' . rep_money($b) . '</b><small>' . $n . '</small></div>'; $s .= '</div>'; }
  if (!$day && $S['col'] + $S['due'] > 0) { $pc = (int)round($S['col'] / ($S['col'] + $S['due']) * 100); $s .= $pdf ? '<table class="rbar" width="100%"><tr>' . ($pc > 0 ? '<td class="on" style="width:' . $pc . '%"></td>' : '') . ($pc < 100 ? '<td></td>' : '') . '</tr></table>' : '<div class="rbar"><div style="width:' . $pc . '%"></div></div>';
    $s .= '<p class="rmu">حُصّل ' . $pc . '% مما يخص الفترة</p>'; }
  $s .= '<h2>' . $colT . '</h2>';
  $s .= $R['col'] ? $tbl(['التاريخ', 'العميل', 'السند', 'المبلغ'], array_map(fn($x) => [rep_date($x['d']), $e($x['c']), $e($x['w']), $m($x['a'], 'ok')], $R['col']), ['', '', 'الإجمالي', $m($S['col'], 'ok')]) : '<p class="rem">لا يوجد تحصيل مسجّل في ' . ($day ? 'هذا اليوم' : 'هذه الفترة') . '.</p>';
  $s .= '<h2>' . $dueT . '</h2>';
  $s .= $R['due'] ? $tbl(['تاريخ الاستحقاق', 'العميل', 'البند', 'المبلغ', 'الحالة'], array_map(fn($x) => [rep_date($x['on']), $e($x['c']), $e($x['w']), $m($x['a']),
      $x['late'] ? '<span class="pl dg">متأخر</span>' : ($x['on'] === $R['today'] ? '<span class="pl wr">مستحق اليوم</span>' : '<span class="pl">قادم</span>')], $R['due']), ['', '', 'الإجمالي', $m($S['due']), '']) : '<p class="rem">لا يوجد مستحق غير محصّل في ' . ($day ? 'هذه الأيام' : 'هذه الفترة') . '.</p>';
  $s .= '<h2>المتأخرات حسب العميل <small>حتى ' . rep_date($R['today']) . '</small></h2>';
  $s .= $R['late'] ? $tbl(['العميل', 'قيمة العقود والفواتير', 'المدفوع', 'المتأخر', 'متأخر من'], array_map(fn($r) => [$e($r['c']), $r['v'] === null ? '—' : $m($r['v']), $r['p'] === null ? '—' : $m($r['p']), $m($r['l'], 'dg'), rep_date($r['since']) . ' <small>· ' . $r['days'] . ' يوم</small>'], $R['late']), ['الإجمالي', '', '', $m($S['late'], 'dg'), '']) : '<p class="rem">لا توجد متأخرات.</p>';
  if (!$day && $R['open']) $s .= '<h2>المتبقي غير المتأخر</h2>' . $tbl(['العميل', 'المتبقي'], array_map(fn($r) => [$e($r['c']), $m($r['r'])], $R['open']), ['الإجمالي', $m(array_sum(array_column($R['open'], 'r')))]);
  $s .= '<h2>العملاء الذين عليهم إجراء قضائي مفتوح</h2>';
  $s .= $R['legal'] ? $tbl(['العميل', 'المرحلة', 'آخر حدث', 'المتبقي عليه'], array_map(fn($x) => [$e($x['c']), '<span class="pl wr">' . $e($x['st']) . '</span>', ($x['d'] !== '' ? rep_date($x['d']) . ' · ' : '') . $e($x['t']), $m($x['rem'], 'dg')], $R['legal'])) : '<p class="rem">لا يوجد عميل عليه إجراء قضائي مفتوح.</p>';
  return $s;
}

function rep_name($R) { $P = $R['P']; return 'sigma-report-' . ($P['kind'] === 'month' ? substr($P['from'], 0, 7) : ($P['kind'] === 'day' ? $P['from'] : $P['from'] . '_' . $P['to'])) . '.pdf'; }
function rep_subject($R) { return $R['P']['title'] . ' · ' . preg_replace('/ · من 1 .*$/u', '', $R['P']['label']); }

// the PDF (mPDF with Readex Pro, right to left)
function rep_pdf($R) {
  require_once __DIR__ . '/vendor/mpdf/autoload.php';
  $tmp = SIGMA_DATA . '/mpdf-tmp'; if (!is_dir($tmp)) @mkdir($tmp, 0750, true);
  $P = $R['P']; $logo = is_file(__DIR__ . '/../mail-logo.png') ? __DIR__ . '/../mail-logo.png' : '';
  $css = 'body{font-family:readex;font-size:9.5pt;color:#1d2733}h1{font-size:18pt;color:#0E1B2A;margin:0}h2{font-size:11.5pt;color:#0E1B2A;margin:14pt 0 5pt;padding-right:6pt;border-right:3pt solid #F58921}h2 small{font-size:8pt;color:#8a8276;font-weight:normal}'
    . '.hd{width:100%;border-bottom:2.5pt solid #0E1B2A;margin-bottom:10pt}.hd td{vertical-align:middle;padding-bottom:6pt}.sub{color:#6b5f4f;font-size:10pt}.gen{color:#8a8276;font-size:8pt;text-align:left}'
    . '.kp{width:100%;border-collapse:separate;border-spacing:4pt 0}.k{border:0.6pt solid #e6ddcc;border-top:2.5pt solid #0E1B2A;background:#fbf8f2;padding:6pt 7pt;vertical-align:top}.k.ok{border-top-color:#2f7d4f}.k.wr{border-top-color:#c27a12}.k.dg{border-top-color:#b3261e}'
    . '.kl{font-size:8pt;color:#6b5f4f}.kv{font-size:12.5pt;font-weight:bold;padding:2pt 0}.kn{font-size:7.5pt;color:#8a8276}'
    . '.rt{width:100%;border-collapse:collapse;font-size:8.8pt}.rt th{background:#0E1B2A;color:#fff;padding:5pt 6pt;text-align:right;font-weight:bold}.rt td{padding:4pt 6pt;border-bottom:0.5pt solid #eee5d6;vertical-align:top}'
    . '.rt tfoot td{font-weight:bold;border-top:1.5pt solid #0E1B2A;background:#f4eee2}.rt small,.rmu{color:#8a8276;font-size:7.5pt}.mn{font-weight:bold;white-space:nowrap}.mn.ok{color:#2f7d4f}.mn.dg{color:#b3261e}'
    . '.pl{background:#eeeeee;font-size:7.5pt;padding:1pt 5pt}.pl.wr{background:#fbe9cf;color:#8a4f00}.pl.dg{background:#fde3e1;color:#b3261e}.rem{color:#7a7368;background:#fbf8f2;padding:6pt 8pt}'
    . '.rbar{border-collapse:collapse;margin:9pt 0 2pt}.rbar td{background:#ece5d6;height:5pt;padding:0;font-size:2pt}.rbar td.on{background:#2f7d4f}.cur{font-size:7.5pt;color:#8a8276}';
  $head = '<table class="hd"><tr><td style="width:120pt">' . ($logo ? '<img src="' . $logo . '" style="width:110pt">' : '') . '</td><td><h1>' . $P['title'] . '</h1><div class="sub">' . htmlspecialchars($P['label']) . '</div></td>'
    . '<td class="gen">أُعدّ من نظام إدارة سجما<br>' . rep_date($R['today']) . ' · ' . date('g:i', strtotime($R['at'])) . (date('G', strtotime($R['at'])) < 12 ? ' ص' : ' م') . '<br><span class="cur">المبالغ بالريال السعودي</span></td></tr></table>';
  $old = set_error_handler(fn() => true); // mPDF reads the font tables the first time with notices that must not reach the PDF
  try {
    $mp = new \Mpdf\Mpdf(['mode' => 'utf-8', 'format' => 'A4', 'margin_left' => 11, 'margin_right' => 11, 'margin_top' => 12, 'margin_bottom' => 14, 'margin_footer' => 6,
      'directionality' => 'rtl', 'fontDir' => [__DIR__ . '/vendor/mpdf/fonts'], 'fontdata' => ['readex' => ['R' => 'ReadexPro-Regular.ttf', 'B' => 'ReadexPro-Bold.ttf', 'useOTL' => 0xFF, 'useKashida' => 0]],
      'default_font' => 'readex', 'tempDir' => $tmp, 'autoScriptToLang' => false, 'autoLangToFont' => false]);
    $mp->SetTitle(rep_subject($R)); $mp->SetAuthor('سجما'); $mp->SetDirectionality('rtl');
    $mp->SetHTMLFooter('<div style="font-size:7.5pt;color:#8a8276;text-align:center">تقرير داخلي من نظام إدارة سجما · الأرقام من السندات والفواتير المسجّلة في الأدمن وقيود · صفحة {PAGENO} من {nbpg}</div>');
    $mp->WriteHTML('<style>' . $css . '</style>' . $head . rep_body($R, true));
    $out = $mp->Output('', 'S');
  } finally { set_error_handler($old); }
  return $out;
}

// the e-mail: the four main figures in the body, the full report as a PDF attachment
function rep_mail_html($R) {
  $e = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); $S = $R['S']; $F = 'font-family:Tahoma,Arial,sans-serif';
  $box = fn($l, $v, $c) => '<td style="padding:4px;width:50%"><div style="background:#fbf8f2;border:1px solid #e6ddcc;border-top:3px solid ' . $c . ';border-radius:8px;padding:10px 12px;' . $F . '"><div style="font-size:12px;color:#6b5f4f">' . $l . '</div><div style="font-size:18px;font-weight:bold;color:#0E1B2A;direction:ltr;text-align:right">' . rep_money($v) . ' <span style="font-size:11px;color:#8a8276">ر.س</span></div></div></td>';
  $day = $R['P']['kind'] === 'day';
  return '<!DOCTYPE html><html lang="ar" dir="rtl"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . $e(rep_subject($R)) . '</title></head>'
    . '<body style="margin:0;background:#f4efe6;padding:18px 0"><table role="presentation" width="100%" cellspacing="0" cellpadding="0"><tr><td align="center">'
    . '<table role="presentation" width="560" cellspacing="0" cellpadding="0" style="max-width:560px;width:100%;background:#fff;border-radius:14px;overflow:hidden;border:1px solid #e6ddcc">'
    . '<tr><td style="background:#0E1B2A;padding:16px 20px;' . $F . '"><img src="' . SIGMA_SITE . '/mail-logo.png" width="120" alt="سجما" style="display:block;border:0;width:120px;height:auto;margin-bottom:8px"><div style="color:#fff;font-size:17px;font-weight:bold">' . $e($R['P']['title']) . '</div><div style="color:#d9cfbd;font-size:13px">' . $e($R['P']['label']) . '</div></td></tr>'
    . '<tr><td style="padding:14px 16px;' . $F . ';font-size:14px;color:#1d2733" dir="rtl"><table role="presentation" width="100%" cellspacing="0" cellpadding="0"><tr>'
    . $box($day ? 'المحصّل في هذا اليوم' : 'المحصّل في الفترة', $S['col'], '#2f7d4f') . $box($day ? 'مستحق خلال 7 أيام' : 'مستحق ولم يُحصّل', $S['due'], '#c27a12') . '</tr><tr>'
    . $box('المتأخر حتى اليوم', $S['late'], '#b3261e') . $box('إجمالي المتبقي على العملاء', $S['rem'], '#0E1B2A') . '</tr></table>'
    . '<p style="margin:12px 4px 4px">عملاء عليهم إجراء قضائي مفتوح: <b>' . count($R['legal']) . '</b></p><p style="margin:4px">التفاصيل كاملة في الملف المرفق.</p></td></tr>'
    . '<tr><td style="background:#fbf8f2;border-top:1px solid #e6ddcc;padding:10px 16px;' . $F . ';font-size:11px;color:#8a8276">تقرير داخلي من نظام إدارة سجما، أُرسل إلى العناوين المسجّلة في إعدادات التقارير.</td></tr>'
    . '</table></td></tr></table></body></html>';
}
function rep_mail_text($R) {
  $S = $R['S']; return $R['P']['title'] . "\n" . $R['P']['label'] . "\n\nالمحصّل: " . rep_money($S['col']) . " ريال\nمستحق ولم يُحصّل: " . rep_money($S['due']) . " ريال\nالمتأخر حتى اليوم: " . rep_money($S['late']) . " ريال\nإجمالي المتبقي: " . rep_money($S['rem']) . " ريال\nعملاء عليهم إجراء قضائي: " . count($R['legal']) . "\n\nالتفاصيل كاملة في الملف المرفق.";
}
// the WhatsApp message that goes with the shared PDF
function rep_wa_text($R) {
  $S = $R['S']; return $R['P']['title'] . ' · ' . preg_replace('/ · من 1 .*$/u', '', $R['P']['label']) . "\nالمحصّل: " . rep_money($S['col']) . " ريال\nمستحق ولم يُحصّل: " . rep_money($S['due']) . " ريال\nالمتأخر: " . rep_money($S['late']) . ' ريال';
}

// send one report to each address; returns [sent, failed]
function rep_send($R, $to, $auto = '') {
  require_once __DIR__ . '/docs-lib.php'; require_once __DIR__ . '/maillog-lib.php';
  $pdf = rep_pdf($R); $att = [[rep_name($R), $pdf, 'application/pdf']]; $ok = 0; $bad = 0;
  foreach ($to as $m) {
    $r = sd_mail_send($m, rep_subject($R) . ($auto === 'test' ? ' (تجريبي)' : ''), rep_mail_text($R), rep_mail_html($R), $att);
    ml_add($m, rep_subject($R), $r, ['kind' => 'rep', 'no' => rep_name($R), 'auto' => $auto] + ($r ? [] : ['err' => $GLOBALS['SD_MAIL_ERR'] ?? '']));
    $r ? $ok++ : $bad++;
  }
  return [$ok, $bad];
}

// the automatic sends: the daily report at the hour he chose, the monthly report on the 1st at 9 a.m. for the month that ended.
// Runs from the server's scheduled job (api/rep-cron.php) and, as a fallback, from site visits; a lock and the «sent» marks stop a double send.
function rep_tick() {
  $c = rep_cfg(); if (!$c['mails'] || (!$c['daily'] && !$c['monthly'])) return;
  $now = time(); $today = date('Y-m-d', $now); $h = (int)date('G', $now); $prevM = date('Y-m', strtotime(date('Y-m-01', $now) . ' -1 day'));
  $wantD = $c['daily'] && $h >= $c['hour'] && ($c['sent']['d'] ?? '') !== $today;
  $wantM = $c['monthly'] && $h >= REP_MONTH_HOUR && ($c['sent']['m'] ?? '') < $prevM;
  if (!$wantD && !$wantM) return;
  $lk = @fopen(SIGMA_DATA . '/rep.lock', 'c'); if (!$lk || !flock($lk, LOCK_EX | LOCK_NB)) return;
  try {
    $c = rep_cfg(); $raw = sigma_json(REP_FILE); // read again under the lock
    if ($c['daily'] && $h >= $c['hour'] && ($c['sent']['d'] ?? '') !== $today) { $raw['sent']['d'] = $today; rep_cfg_put($raw); rep_send(rep_data(rep_period('day', $today)), $c['mails'], 'daily'); }
    $raw = sigma_json(REP_FILE);
    if ($c['monthly'] && $h >= REP_MONTH_HOUR && ($c['sent']['m'] ?? '') < $prevM) { $raw['sent']['m'] = $prevM; rep_cfg_put($raw); rep_send(rep_data(rep_period('month', $prevM)), $c['mails'], 'monthly'); }
  } finally { flock($lk, LOCK_UN); fclose($lk); }
}
