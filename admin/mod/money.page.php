<?php
// All accounts in one page (?p=money), main admin only. Ahmed, 20 Dec 2026: «مفيش جديد وقديم، كله شغل واحد», then «انا عاوز كل الحسابات مع بعض
// واقدر اضغط علي رقم الفاتوره يجيب ازرار تسديد ... واقدر اغير اي رقم في التسجيل سواء سند او اشعار» and «مافيش قديم ولا جديد كله مع بعض غير منفصل».
// Every contract, invoice, instalment, credit note, receipt and payment in one list, whatever page it was entered on. Clicking a document
// number opens it in place with its buttons: record a payment, edit any field, delete with a reason. Each button posts to the action that
// already owns that record, with the same checks, history and activity log; nothing here writes on its own.
if (!defined('SIGMA_DATA')) exit;
require_once __DIR__ . '/../../api/legacy-lib.php'; require_once __DIR__ . '/../../api/qy-lib.php'; require_once __DIR__ . '/../../api/fin-lib.php'; require_once __DIR__ . '/../../api/wf-lib.php';
// new Wafeq sales come in first, when the main admin turned the automatic pull on (Wafeq is only read, never written)
if ($act === '' && ($wfMsg = wf_auto_pull()) !== '' && !$msg) $msg = $wfMsg;
$MF = fin_board($reqs, $pay, $today);
$MT = ['inv' => 'فاتورة', 'ctr' => 'عقد', 'inst' => 'دفعة مستحقة', 'crn' => 'إشعار دائن', 'rcpt' => 'سند قبض', 'pay' => 'تحصيل', 'ref' => 'استرداد'];
// filters come from the address itself, so a save that touches $_GET (old contracts do) does not change what is shown
parse_str((string)($_SERVER['QUERY_STRING'] ?? ''), $Q);
$mc = (string)($Q['c'] ?? ''); if (!isset($MF['rows'][$mc])) $mc = '';
$mt = isset($MT[$Q['t'] ?? '']) ? $Q['t'] : '';
$day = fn($v) => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$v) ? (string)$v : '';
$mfr = $day($Q['fr'] ?? ''); $mto = $day($Q['to'] ?? ''); $ms = trim(sigma_clean((string)($Q['s'] ?? ''), 60));
$mo = preg_replace('/[^A-Za-z0-9:\-]/', '', (string)($Q['o'] ?? ''));
$TABS = ['inv' => ['الفواتير والعقود', ['inv', 'ctr', 'inst']], 'crn' => ['الإشعارات والمرتجعات', ['crn', 'ref']], 'rcpt' => ['السندات والتحصيل', ['rcpt', 'pay']], 'all' => ['كشف الحساب', []]];
$mtab = isset($TABS[$Q['tab'] ?? '']) ? $Q['tab'] : 'inv'; $mst = sigma_clean((string)($Q['st'] ?? ''), 30);
$QD = qy_all(); $LG = lg_all(); $IA = inv_all();
// the document's own number and state, read from its record
$doc = function ($src) use ($QD, $LG, $IA, $today) {
  $p = array_pad(explode(':', (string)$src, 3), 3, '');
  if ($p[0] === 'qy' && isset($QD[$p[1]][$p[2]])) { $r = $QD[$p[1]][$p[2]];
    if ($p[1] !== 'inv') return ['no' => $r['ref'], 'rec' => $r, 'st' => ''];
    $rem = round($r['due'] + $r['ret'], 2); $st = $rem <= 0.009 ? ['مسددة', 'ok'] : ($r['due'] > 0.009 && ($r['due_on'] ?? '') !== '' && $r['due_on'] < $today ? ['متأخرة', 'dg'] : ($r['paid'] > 0.009 ? ['مسددة جزئياً', 'wr'] : ['مستحقة', 'wr']));
    return ['no' => $r['ref'], 'rec' => $r, 'st' => $st, 'rem' => $rem]; }
  if ($p[0] === 'lg' && isset($LG[$p[1]][$p[2]])) { $r = $LG[$p[1]][$p[2]];
    if ($p[1] === 'pay') return ['no' => (string)($r['ref'] ?? ''), 'rec' => $r, 'st' => ''];
    $rem = round($r['total'] - lg_paid($LG, $r['id']), 2);
    return ['no' => (string)($r['no'] ?? ''), 'rec' => $r, 'st' => $rem <= 0.009 ? ['مسدد', 'ok'] : ($rem < $r['total'] - 0.009 ? ['مسدد جزئياً', 'wr'] : ['غير مسدد', 'wr']), 'rem' => $rem]; }
  if ($p[0] === 'ni' && isset($IA[$p[1]])) { $r = $IA[$p[1]]; $rem = round($r['T']['total'] - inv_paid_sum($r), 2);
    $st = INV_ST[$r['state']] ?? ['', 'plain']; if (in_array($r['state'], ['issued', 'part'], true) && ($r['due'] ?? '') !== '' && $r['due'] < $today) $st = ['متأخرة', 'dg'];
    return ['no' => (string)($r['no'] ?? ''), 'rec' => $r, 'st' => $st, 'rem' => $rem]; }
  return ['no' => '', 'rec' => null, 'st' => ''];
};
$L = [];
foreach ($MF['bill'] as $x) $L[] = $x + ['dir' => 'bill'];
foreach ($MF['col'] as $x) $L[] = $x + ['dir' => 'col'];
$L = array_values(array_filter($L, fn($x) => ($mc === '' || $x['key'] === $mc) && ($mt === '' || $x['t'] === $mt) && ($mfr === '' || $x['d'] >= $mfr) && ($mto === '' || $x['d'] <= $mto)
  && ($ms === '' || mb_stripos($x['w'] . ' ' . ($MF['rows'][$x['key']]['name'] ?? ''), $ms) !== false)));
// one client: oldest first with a running balance, like a statement; everyone: newest first
// opening balance of a client's statement: everything billed minus everything collected before the «from» date
$open = 0.0; if ($mc !== '' && $mfr !== '') { foreach ($MF['bill'] as $x) if ($x['key'] === $mc && $x['d'] < $mfr) $open += $x['a']; foreach ($MF['col'] as $x) if ($x['key'] === $mc && $x['d'] < $mfr) $open -= $x['a']; $open = round($open, 2); }
// ageing of what is overdue (like Wafeq, Daftra, SMACC and Qoyod): 1-30, 31-60, 61-90 and over 90 days late
$AGB = ['1-30' => 'من 1 لـ 30 يوم', '31-60' => 'من 31 لـ 60 يوم', '61-90' => 'من 61 لـ 90 يوم', '90+' => 'أكتر من 90 يوم'];
$agOf = fn($dd) => $dd <= 30 ? '1-30' : ($dd <= 60 ? '31-60' : ($dd <= 90 ? '61-90' : '90+'));
$AG = []; foreach ($MF['late'] as $l) { if ($mc !== '' && $l['key'] !== $mc) continue; $b = $agOf(max(1, (int)$l['days'])); $AG[$l['key']][$b] = ($AG[$l['key']][$b] ?? 0) + $l['amount']; $AG['*'][$b] = ($AG['*'][$b] ?? 0) + $l['amount']; }
if ($mc !== '') { usort($L, fn($a, $b) => strcmp($a['d'], $b['d']) ?: strcmp($b['dir'], $a['dir'])); $bal = $open; foreach ($L as &$x) { $bal += $x['dir'] === 'bill' ? $x['a'] : -$x['a']; $x['bal'] = round($bal, 2); } unset($x); }
else usort($L, fn($a, $b) => strcmp($b['d'], $a['d']) ?: strcmp($a['dir'], $b['dir']));
$sB = 0.0; $sC = 0.0; foreach ($L as $x) { if ($x['dir'] === 'bill') $sB += $x['a']; else $sC += $x['a']; }
$R = $mc !== '' ? $MF['rows'][$mc] : null; $T = $MF['T'];
$cl = $MF['rows']; uasort($cl, fn($a, $b) => strcmp($a['name'], $b['name']));
$here = function ($o = '', $set = []) use ($mc, $mt, $mfr, $mto, $ms, $mtab, $mst) { $a = array_filter(array_merge(['p' => 'money', 'c' => $mc, 't' => $mt, 'fr' => $mfr, 'to' => $mto, 's' => $ms, 'tab' => $mtab === 'inv' ? '' : $mtab, 'st' => $mst, 'o' => $o], $set), fn($v) => $v !== ''); return '?' . http_build_query($a); };
$num2 = fn($v) => number_format((float)$v, 2, '.', '');
$why = fn() => '<label class="w2">سبب التعديل<input name="why" required minlength="3" maxlength="200" placeholder="مثال: تصحيح المبلغ حسب كشف البنك"></label>';
$methods = function ($cur = 'bank') { $o = ''; foreach (LG_METHODS as $k => $l) $o .= '<option value="' . $k . '"' . ($k === $cur ? ' selected' : '') . '>' . $l . '</option>'; return $o; };
// the buttons of one opened document
$panel = function ($x) use ($doc, $hid, $here, $num2, $why, $methods, $today, $LG) {
  $D = $doc($x['src']); $r = $D['rec']; $act = $here($x['src']) . '#o'; $p = array_pad(explode(':', $x['src'], 3), 3, '');
  $open = $x['u'] !== '' ? '<a class="btn gh sm" href="' . e($x['u']) . '">فتح في صفحته</a>' : '';
  if (!$r) return '<p class="mu" style="margin:0">البند ده بيتعدل من صفحته. ' . $open . '</p>';
  $o = ''; $f = fn($a) => '<form method="post" action="' . e($act) . '">' . $hid($a);
  $box = fn($sum, $body, $op = false, $dg = false) => '<details class="ac"' . ($op ? ' open' : '') . '><summary class="btn ' . ($dg ? 'dg' : ($op ? 's' : 'gh')) . ' sm">' . $sum . '</summary><div class="acb">' . $body . '</div></details>';
  if ($p[0] === 'qy') {
    $k = $p[1];
    if (($r['src'] ?? '') === 'wafeq') $o .= '<p class="mu sm0" style="margin:0">المستند ده نازل من وافق. أي تعديل أو سداد أو حذف هنا بيكون على الصفحة بس، ووافق ما بيتغيرش، والسحب الجاي من وافق مش هيرجّع تعديلك.</p>';
    if ($k === 'inv') {
      $o .= '<div class="acs"><span>الإجمالي <b class="num">' . number_format($r['total'], 2) . '</b></span><span>المدفوع <b class="num">' . number_format($r['paid'], 2) . '</b></span><span>المستحق <b class="num">' . number_format($r['due'], 2) . '</b></span>'
        . ($r['ret'] > 0.009 ? '<span>حجز جودة الأعمال <b class="num">' . number_format($r['ret'], 2) . '</b></span>' : '') . '<span>يستحق في <b>' . ard($r['due_on'] ?? '') . '</b></span></div>';
      if ($D['rem'] > 0.009 && empty($r['draft'])) {
        $from = $r['due'] > 0.009 ? 'due' : 'ret';
        $body = $f('qy_pay') . '<input type="hidden" name="oref" value="' . e($r['ref']) . '"><div class="form w4">'
          . '<label>المبلغ (ريال)<input name="amount" required inputmode="decimal" dir="ltr" value="' . $num2($r[$from]) . '"></label>'
          . '<label>تاريخ السداد<input type="date" name="date" required max="' . $today . '" value="' . $today . '"></label>'
          . ($r['due'] > 0.009 && $r['ret'] > 0.009 ? '<label>من<select name="from"><option value="due">المستحق (' . number_format($r['due'], 2) . ')</option><option value="ret">حجز جودة الأعمال (' . number_format($r['ret'], 2) . ')</option></select></label>' : '<input type="hidden" name="from" value="' . $from . '">')
          . '<label>رقم السند<input name="rno" maxlength="30" dir="ltr" class="en" pattern="[A-Za-z0-9][A-Za-z0-9\-]*" placeholder="يتعمل لوحده لو سبته فاضي"></label>'
          . '<label class="w2">ملاحظة<input name="note" maxlength="200" placeholder="مثال: تحويل بنكي"></label></div>'
          . '<p class="acts"><button>تسجيل السداد</button></p><p class="mu sm0">بيزوّد المدفوع على الفاتورة ويقلّل المتبقي، وبيضيف سند قبض مربوط بيها، والقيم اللي قبل كده بتتحفظ في سجلها.</p></form>';
        $o .= $box('تسديد', $body, true);
      }
    }
    $body = $f('qy_edit') . '<input type="hidden" name="kind" value="' . $k . '"><input type="hidden" name="oref" value="' . e($r['ref']) . '"><div class="form w4">';
    foreach (QY_EDIT[$k] as $fl => $lbl) { $v = $r[$fl] ?? '';
      if ($fl === 'draft') $body .= '<label class="ck"><input type="checkbox" name="draft" value="1"' . (!empty($v) ? ' checked' : '') . '> مسودة (ما بتتحسبش)</label>';
      elseif ($fl === 'ref') $body .= '<label>' . $lbl . '<input name="ref" required maxlength="30" dir="ltr" class="en" pattern="[A-Za-z0-9][A-Za-z0-9\-]*" value="' . e($v) . '"></label>';
      elseif ($fl === 'desc') $body .= '<label class="w2">' . $lbl . '<input name="desc" maxlength="300" value="' . e($v) . '"></label>';
      elseif (in_array($fl, ['date', 'due_on', 'ret_on'], true)) $body .= '<label>' . $lbl . '<input type="date" name="' . $fl . '" value="' . e($v) . '"' . ($fl === 'date' ? ' required' : '') . '></label>';
      else $body .= '<label>' . $lbl . ' (ريال)<input name="' . $fl . '"' . ($fl === 'notax' ? '' : ' required') . ' inputmode="decimal" dir="ltr" value="' . e(is_numeric($v) ? $num2($v) : ($fl === 'notax' ? '0.00' : $v)) . '"></label>';
    }
    $body .= $why() . '</div><p class="acts"><button>حفظ التعديل</button></p></form>';
    $o .= $box('تعديل', $body);
    $o .= $box('حذف', $f('qy_del') . '<input type="hidden" name="kind" value="' . $k . '"><input type="hidden" name="oref" value="' . e($r['ref']) . '"><div class="form w4"><label class="w2">سبب الحذف<input name="why" required minlength="3" maxlength="200"></label></div><p class="acts"><button class="dg">حذف ' . QY_KINDS[$k] . ' ' . e($r['ref']) . '</button></p><p class="mu sm0">نسخته بتفضل محفوظة في الملف مع السبب.</p></form>', false, true);
    if (!empty($r['hist'])) { $hh = ''; foreach (array_reverse($r['hist']) as $h) $hh .= '<li><small class="mu">' . e(substr($h['at'], 0, 16)) . ' · ' . e($h['by']) . '</small> ' . e($h['why']) . '</li>'; $o .= $box('سجل التعديلات (' . count($r['hist']) . ')', '<ul class="ach">' . $hh . '</ul>'); }
  } elseif ($p[0] === 'lg' && $p[1] === 'ctr') {
    $paid = lg_paid($LG, $r['id']);
    $o .= '<div class="acs"><span>قيمة العقد <b class="num">' . number_format($r['total'], 2) . '</b></span><span>المحصّل <b class="num">' . number_format($paid, 2) . '</b></span><span>المتبقي <b class="num">' . number_format($D['rem'], 2) . '</b></span></div>';
    if ($D['rem'] > 0.009) $o .= $box('تسديد', $f('lg_pay_save') . '<input type="hidden" name="lc" value="' . e($r['id']) . '"><input type="hidden" name="cid" value="' . e($r['cid']) . '"><div class="form w4">'
      . '<label>المبلغ (ريال)<input name="amount" required inputmode="decimal" dir="ltr" value="' . $num2($D['rem']) . '"></label><label>تاريخ السداد<input type="date" name="date" required value="' . $today . '"></label>'
      . '<label>طريقة الدفع<select name="method">' . $methods() . '</select></label><label>رقم السند أو المرجع<input name="ref" maxlength="80"></label><label class="w2">ملاحظة<input name="note" maxlength="300"></label></div><p class="acts"><button>تسجيل السداد</button></p></form>', true);
    $o .= $box('تعديل', $f('lg_ctr_save') . '<input type="hidden" name="id" value="' . e($r['id']) . '"><input type="hidden" name="cid" value="' . e($r['cid']) . '"><div class="form w4">'
      . '<label>رقم العقد<input name="no" maxlength="40" value="' . e($r['no'] ?? '') . '"></label><label>تاريخ العقد<input type="date" name="date" value="' . e($r['date'] ?? '') . '"></label>'
      . '<label>من<input type="date" name="from" value="' . e($r['from'] ?? '') . '"></label><label>إلى<input type="date" name="to" value="' . e($r['to'] ?? '') . '"></label>'
      . '<label>القيمة (ريال)<input name="total" required inputmode="decimal" dir="ltr" value="' . $num2($r['total']) . '"></label><label class="w2">المعدات<input name="eq" maxlength="300" value="' . e($r['eq'] ?? '') . '"></label>'
      . '<label>الموقع<input name="site" maxlength="160" value="' . e($r['site'] ?? '') . '"></label><label class="w2">ملاحظة<input name="note" maxlength="400" value="' . e($r['note'] ?? '') . '"></label></div><p class="acts"><button>حفظ التعديل</button></p></form>');
    $o .= $box('حذف', $paid > 0.009 ? '<p class="mu sm0" style="margin:0">على العقد ده دفعات مسجلة. احذف دفعاته الأول من تبويب «السندات والتحصيل»، وبعدين احذف العقد.</p>'
      : $f('lg_ctr_del') . '<input type="hidden" name="id" value="' . e($r['id']) . '"><div class="form w4"><label class="w2">سبب الحذف<input name="reason" required minlength="3" maxlength="200"></label></div><p class="acts"><button class="dg">حذف العقد</button></p></form>', false, true);
  } elseif ($p[0] === 'lg' && $p[1] === 'pay') {
    $o .= $box('تعديل', $f('lg_pay_save') . '<input type="hidden" name="id" value="' . e($r['id']) . '"><input type="hidden" name="lc" value="' . e($r['lc'] ?? '') . '"><input type="hidden" name="cid" value="' . e($r['cid']) . '"><div class="form w4">'
      . '<label>المبلغ (ريال)<input name="amount" required inputmode="decimal" dir="ltr" value="' . $num2($r['amount']) . '"></label><label>التاريخ<input type="date" name="date" required value="' . e($r['date'] ?? '') . '"></label>'
      . '<label>طريقة الدفع<select name="method">' . $methods($r['method'] ?? 'other') . '</select></label><label>رقم السند أو المرجع<input name="ref" maxlength="80" value="' . e($r['ref'] ?? '') . '"></label>'
      . '<label class="w2">ملاحظة<input name="note" maxlength="300" value="' . e($r['note'] ?? '') . '"></label></div><p class="acts"><button>حفظ التعديل</button></p></form>', true);
    $o .= $box('حذف', $f('lg_pay_del') . '<input type="hidden" name="id" value="' . e($r['id']) . '"><div class="form w4"><label class="w2">سبب الحذف<input name="reason" required minlength="3" maxlength="200"></label></div><p class="acts"><button class="dg">حذف الدفعة</button></p></form>', false, true);
  } elseif ($p[0] === 'ni') {
    $o .= '<div class="acs"><span>الإجمالي <b class="num">' . number_format($r['T']['total'], 2) . '</b></span><span>المدفوع <b class="num">' . number_format(inv_paid_sum($r), 2) . '</b></span><span>المتبقي <b class="num">' . number_format($D['rem'], 2) . '</b></span><span>يستحق في <b>' . ard($r['due'] ?? '') . '</b></span></div>';
    if (in_array($r['state'], ['issued', 'part'], true) && $D['rem'] > 0.009) $o .= $box('تسديد', $f('inv_pay') . '<input type="hidden" name="i" value="' . e($r['id']) . '"><div class="form w4">'
      . '<label>المبلغ (ريال)<input name="amount" required inputmode="decimal" dir="ltr" value="' . $num2($D['rem']) . '"></label><label>تاريخ السداد<input type="date" name="date" required max="' . $today . '" value="' . $today . '"></label>'
      . '<label class="w2">رقم السند أو المرجع<input name="ref" maxlength="80"></label></div><p class="acts"><button>تسجيل السداد</button></p></form>', true);
    $o .= '<div><a class="btn gh sm" href="?p=inv&i=' . e($r['id']) . '">تعديل الفاتورة (الرقم والتواريخ والبنود والأسعار والضريبة)</a></div>';
    if ($r['state'] !== 'void') $o .= $box('إلغاء الفاتورة', inv_paid_sum($r) > 0 ? '<p class="mu sm0" style="margin:0">على الفاتورة مبلغ محصّل. سجّل رده الأول من صفحتها، وبعدين ألغها.</p>'
      : $f('inv_void') . '<input type="hidden" name="i" value="' . e($r['id']) . '"><div class="form w4"><label class="w2">سبب الإلغاء<input name="why" required minlength="3" maxlength="200"></label></div><p class="acts"><button class="dg">إلغاء الفاتورة</button></p><p class="mu sm0">الفاتورة الصادرة بتتلغي بسبب مكتوب وبتفضل في سجلها، ما بتتمسحش.</p></form>', false, true);
  }
  return $o . ($open !== '' ? '<div>' . $open . '</div>' : '');
};
// the tab's lines and their status filter
$TL = $mtab === 'all' ? $L : array_values(array_filter($L, fn($x) => in_array($x['t'], $TABS[$mtab][1], true)));
$tabN = []; foreach ($TABS as $k => $tb) $tabN[$k] = $k === 'all' ? count($L) : count(array_filter($L, fn($x) => in_array($x['t'], $tb[1], true)));
$stOf = function ($x) use ($doc) { if ($x['dir'] === 'col') return $x['a'] < 0 ? ['مرتجع', 'dg'] : ['مقبوض', 'ok']; if ($x['t'] === 'crn') return ['إشعار دائن', 'dg']; $D = $doc($x['src']); return $D['st'] ?: ['', 'plain']; };
$stList = []; foreach ($TL as $x) { $s0 = $stOf($x)[0]; if ($s0 !== '') $stList[$s0] = 1; }
if ($mst !== '' && isset($stList[$mst])) $TL = array_values(array_filter($TL, fn($x) => $stOf($x)[0] === $mst)); else $mst = '';
if ($mtab !== 'all' && $mc !== '') usort($TL, fn($a, $b) => strcmp($b['d'], $a['d']));
$show = $mc !== '' ? $TL : array_slice($TL, 0, 400);
if ($mo !== '' && !array_filter($show, fn($x) => $x['src'] === $mo)) foreach ($L as $x) if ($x['src'] === $mo) { $show[] = $x; break; }
$CL = $mc !== '' && str_starts_with($mc, 'c:') ? (crm_clients()[substr($mc, 2)] ?? null) : null;
$invN = 0; $invS = 0.0; foreach ($L as $x) if ($x['dir'] === 'bill' && in_array($x['t'], ['inv', 'ctr'], true)) { $invN++; $invS += $x['a']; }
?>
<header class="top"><div class="tt"><h1>كل الحسابات<?= $R ? ' · ' . e($R['name']) : '' ?></h1><p>كل الفواتير والعقود والإشعارات والسندات في مكان واحد. اضغط على رقم أي مستند أو على 👁 عشان تسدده أو تعدّل أي رقم فيه، رقم السند كمان.</p></div><div class="acts noprint"><button type="button" class="btn gh sm" onclick="window.print()">طباعة / PDF</button><?= $R ? ' <a class="btn gh sm" href="?p=money">رجوع لكل العملاء</a>' : '' ?></div></header>
<main class="body">
<?php if ($msg) echo '<p class="msg' . (preg_match('/^(تم|حُفظ|أُضيف|حُذف)/u', $msg) ? '' : ' e') . '">' . e($msg) . '</p>'; ?>
<form method="get" class="card hm-f" style="margin:0"><input type="hidden" name="p" value="money"><?= $mtab !== 'inv' ? '<input type="hidden" name="tab" value="' . $mtab . '">' : '' ?>
 <label><span>العميل</span><select name="c" onchange="this.form.submit()"><option value="">كل العملاء</option><?php foreach ($cl as $k => $r) echo '<option value="' . e($k) . '"' . ($k === $mc ? ' selected' : '') . '>' . e($r['name']) . '</option>'; ?></select></label>
 <label><span>النوع</span><select name="t"><option value="">كل الأنواع</option><?php foreach ($MT as $k => $l) echo '<option value="' . $k . '"' . ($k === $mt ? ' selected' : '') . '>' . $l . '</option>'; ?></select></label>
 <label><span>من</span><input type="date" name="fr" value="<?= e($mfr) ?>"></label><label><span>إلى</span><input type="date" name="to" value="<?= e($mto) ?>"></label>
 <label class="hm-s"><span>بحث</span><input type="search" name="s" value="<?= e($ms) ?>" placeholder="رقم فاتورة أو سند أو عقد أو كلمة من الوصف"></label>
 <button class="btn s sm">عرض</button><?php if ($mc . $mt . $mfr . $mto . $ms !== '') echo ' <a class="btn gh sm" href="?p=money">مسح الفلاتر</a>'; ?></form>
<?php if ($R): ?>
<section class="card acl"><h2 class="ach2">تفاصيل بيانات العميل</h2><div class="acg">
 <dl><dt>الحالة</dt><dd><?= $CL ? '<span class="pill ' . (CRM_LEVEL_C[$CL['level'] ?? 'new'] ?? 'plain') . '">' . e(CRM_LEVELS[$CL['level'] ?? 'new'] ?? '') . '</span>' : '—' ?></dd>
 <dt>الاسم</dt><dd><?= e($R['name']) ?></dd>
 <dt>الرقم الضريبي</dt><dd class="en"><?= e(($CL['vat'] ?? '') ?: '—') ?></dd>
 <dt>السجل التجاري</dt><dd class="en"><?= e(($CL['cr'] ?? '') ?: '—') ?></dd>
 <dt>الجوال</dt><dd class="en" dir="ltr"><?= e(($CL['phone'] ?? '') ?: '—') ?></dd></dl>
 <dl><dt>آخر حركة</dt><dd><?= $L ? ard(max(array_column($L, 'd'))) : '—' ?></dd><dt>متأخر من</dt><dd><?= $R['since'] ? ard($R['since']) : '—' ?></dd><dt>حجز جودة الأعمال</dt><dd class="num"><?= number_format($R['ret'], 2) ?></dd>
 <dt>ملف العميل</dt><dd><?= $R['link'] !== '' ? '<a href="' . e($R['link']) . '">فتح</a>' : '—' ?></dd></dl></div></section>
<div class="kpis k5">
 <div class="kpi"><span>الرصيد الختامي</span><b><?= number_format($open + $sB - $sC, 2) ?></b><small>ريال<?= $mfr !== '' ? ' · رصيد أول المدة ' . number_format($open, 2) : ' · الفواتير ناقص السداد' ?></small></div>
 <div class="kpi wr"><span>إجمالي المستحق</span><b><?= number_format($R['rem'], 2) ?></b><small>ريال · لحد النهاردة</small></div>
 <div class="kpi dg"><span>متأخرة</span><b><?= number_format($R['late'], 2) ?></b><small>ريال</small></div>
 <div class="kpi"><span>عدد الفواتير والعقود</span><b><?= $invN ?></b><small>&nbsp;</small></div>
 <div class="kpi ok"><span>مجموع كل الفواتير والعقود</span><b><?= number_format($invS, 2) ?></b><small>ريال</small></div>
</div>
<?php $gap = round(($open + $sB - $sC) - $R['rem'], 2); if ($mfr . $mto . $mt . $ms === '' && abs($gap) > 1) echo '<p class="msg e">الرصيد الختامي من كشف الحساب ' . ($gap > 0 ? 'أكبر' : 'أقل') . ' من المتبقي على الفواتير بـ ' . number_format(abs($gap), 2) . ' ريال. الفرق ده غالباً حجز جودة أعمال، أو سند قبض أو إشعار دائن اتسجل على الفاتورة ومش موجود كمستند. راجع تبويب «كشف الحساب».</p>'; ?>
<?php $ag = $AG[$mc] ?? []; if ($ag): ?>
<section class="card"><h2>أعمار المتأخرات <span class="mu">من تاريخ الاستحقاق</span></h2><div class="kpis k4 agk"><?php foreach ($AGB as $b => $lb) echo '<div class="kpi' . ($b === '90+' ? ' dg' : ($b === '1-30' ? '' : ' wr')) . '"><span>' . $lb . '</span><b>' . number_format($ag[$b] ?? 0, 2) . '</b><small>ريال</small></div>'; ?></div></section>
<?php endif;
$OPN = []; if ($CL) foreach ($QD['inv'] as $i) if (empty($i['draft']) && ($QD['cus'][$i['code']]['cid'] ?? '') === $CL['id'] && $i['due'] + $i['ret'] > 0.009) $OPN[] = $i;
usort($OPN, fn($a, $b) => strcmp($a['date'], $b['date']));
if (count($OPN) > 1): ?>
<details class="card ac acm noprint"><summary class="btn s sm">سند قبض على أكتر من فاتورة</summary><div class="acb">
<form method="post" action="<?= e($here()) ?>"><?= $hid('qy_pay_many') ?>
<div class="form w4"><label>المبلغ اللي اتدفع (ريال)<input id="mtot" inputmode="decimal" dir="ltr" placeholder="مثال: 50000"></label><label>تاريخ السداد<input type="date" name="date" required max="<?= $today ?>" value="<?= $today ?>"></label>
<label>رقم السند<input name="rno" maxlength="30" dir="ltr" class="en" pattern="[A-Za-z0-9][A-Za-z0-9\-]*" placeholder="يتعمل لوحده لو سبته فاضي"></label><label>ملاحظة<input name="note" maxlength="200"></label></div>
<p style="margin:10px 0"><button type="button" class="btn gh sm" id="mauto">وزّع على الأقدم الأول</button> <span class="mu" style="font-size:13px">أو اكتب المبلغ قدام كل فاتورة بإيدك.</span></p>
<div class="tbl"><table><thead><tr><th>الفاتورة</th><th>التاريخ</th><th>يستحق في</th><th>المتبقي (ريال)</th><th>المبلغ من السند</th></tr></thead><tbody>
<?php foreach ($OPN as $i) echo '<tr><td class="en">' . e($i['ref']) . '</td><td>' . ard($i['date']) . '</td><td>' . ard($i['due_on'] ?? '') . '</td><td class="num">' . number_format($i['due'] + $i['ret'], 2) . '</td><td><input name="alloc[' . e($i['ref']) . ']" class="mal" data-max="' . $num2($i['due'] + $i['ret']) . '" inputmode="decimal" dir="ltr" style="width:130px"></td></tr>'; ?>
</tbody><tfoot><tr><th colspan="4">إجمالي السند</th><th class="num" id="msum">0.00</th></tr></tfoot></table></div>
<p class="acts"><button>تسجيل السند</button></p><p class="mu sm0">سند واحد بيتسجل، وكل فاتورة بيقل المتبقي عليها بالمبلغ اللي قدامها (من المستحق الأول وبعدين من حجز الجودة)، والقيم اللي قبل كده بتتحفظ في سجلها.</p></form>
<script>(function(){const I=[...document.querySelectorAll('.mal')],S=document.getElementById('msum'),n=v=>parseFloat(String(v||'0').replace(/,/g,''))||0,up=()=>S.textContent=I.reduce((a,x)=>a+n(x.value),0).toFixed(2);I.forEach(x=>x.oninput=up);document.getElementById('mauto').onclick=()=>{let t=n(document.getElementById('mtot').value);I.forEach(x=>{const m=n(x.dataset.max),v=Math.min(m,Math.max(0,t));x.value=v>0?v.toFixed(2):'';t=Math.round((t-v)*100)/100});up()}})();</script>
</div></details>
<?php endif; ?>
<?php else: ?>
<div class="kpis">
 <div class="kpi"><span>المطلوب (عقود وفواتير)</span><b><?= number_format($sB, 2) ?></b><small>ريال · في القايمة دي</small></div>
 <div class="kpi ok"><span>المحصّل</span><b><?= number_format($sC, 2) ?></b><small>ريال · في القايمة دي</small></div>
 <div class="kpi wr"><span>المتبقي</span><b><?= number_format($T['rem'], 2) ?></b><small>ريال · لحد النهاردة</small></div>
 <div class="kpi dg"><span>المتأخر</span><b><?= number_format($T['late'], 2) ?></b><small>ريال</small></div>
</div>
<?php if (!empty($AG['*'])): $AGc = array_filter($AG, fn($v, $k) => $k !== '*', ARRAY_FILTER_USE_BOTH); uasort($AGc, fn($a, $b) => array_sum($b) <=> array_sum($a)); ?>
<section class="card"><h2>أعمار المتأخرات <span class="mu">من تاريخ الاستحقاق · اضغط على العميل لكشف حسابه</span></h2><div class="tbl"><table><thead><tr><th>العميل</th><?php foreach ($AGB as $lb) echo '<th>' . $lb . '</th>'; ?><th>الإجمالي</th></tr></thead><tbody>
<?php foreach ($AGc as $k => $v) { echo '<tr><td><a href="' . e($here('', ['c' => $k, 'tab' => 'all'])) . '">' . e($MF['rows'][$k]['name'] ?? '—') . '</a></td>'; foreach ($AGB as $b => $lb) echo '<td class="num">' . (!empty($v[$b]) ? number_format($v[$b], 2) : '<span class="mu">—</span>') . '</td>'; echo '<td class="num"><b class="num">' . number_format(array_sum($v), 2) . '</b></td></tr>'; } ?>
</tbody><tfoot><tr><th>الإجمالي</th><?php foreach ($AGB as $b => $lb) echo '<th class="num">' . number_format($AG['*'][$b] ?? 0, 2) . '</th>'; ?><th class="num"><?= number_format(array_sum($AG['*']), 2) ?></th></tr></tfoot></table></div></section>
<?php endif; ?>
<?php endif; ?>
<section class="card"><nav class="tabs acx"><?php foreach ($TABS as $k => $tb) echo '<a href="' . e($here('', ['tab' => $k === 'inv' ? '' : $k, 'st' => ''])) . '"' . ($k === $mtab ? ' aria-current="page"' : '') . '>' . ($k === 'all' && !$R ? 'كل الحركات' : $tb[0]) . ' <span class="num">' . $tabN[$k] . '</span></a>'; ?></nav>
<?php if ($stList): ?><form method="get" class="acf"><?php foreach (['p' => 'money', 'c' => $mc, 't' => $mt, 'fr' => $mfr, 'to' => $mto, 's' => $ms, 'tab' => $mtab === 'inv' ? '' : $mtab] as $k => $v) if ($v !== '') echo '<input type="hidden" name="' . $k . '" value="' . e($v) . '">'; ?>
<select name="st" onchange="this.form.submit()" aria-label="الحالة"><option value="">الحالة: الكل</option><?php foreach (array_keys($stList) as $s0) echo '<option' . ($s0 === $mst ? ' selected' : '') . '>' . e($s0) . '</option>'; ?></select> <noscript><button class="btn gh sm">عرض</button></noscript></form><?php endif; ?>
<?php if (!$TL) echo '<p class="mu">مفيش بنود هنا بالفلاتر دي.</p>'; else {
$stmt = $mtab === 'all' && $R; $nc = 5 + ($R ? 0 : 1) + ($stmt ? 2 : 0) + ($mtab === 'all' && !$R ? 1 : 0); ?>
<div class="tbl"><table class="acc"><thead><tr><th>المرجع</th><th>التاريخ</th><?= $R ? '' : '<th>العميل</th>' ?><?= $mtab === 'all' ? '<th>النوع</th>' : '' ?><?= $stmt ? '<th>مطلوب</th><th>محصّل</th><th>الرصيد</th>' : '<th>القيمة (ريال)</th>' ?><th>الحالة</th><th></th></tr></thead><tbody>
<?php if ($stmt) echo '<tr class="opn"><td><b>رصيد أول المدة</b><span class="l2">' . ($mfr !== '' ? 'كل الحركات قبل ' . strip_tags(ard($mfr)) : 'من أول التعامل') . '</span></td><td>' . ($mfr !== '' ? ard($mfr) : '—') . '</td><td></td><td></td><td class="num"><b class="num">' . number_format($open, 2) . '</b></td><td></td><td></td></tr>';
foreach ($show as $x) { $D = $doc($x['src']); $no = $D['no'] !== '' ? $D['no'] : '—'; $isO = $mo !== '' && $x['src'] === $mo;
  $go = $x['src'] !== '' ? ($isO ? $here() : $here($x['src'])) . '#o' : $x['u'];
  $st = $stOf($x); $neg = $x['a'] < 0 ? ' dg' : '';
  echo '<tr class="' . ($isO ? 'on' : '') . '"' . ($isO ? ' id="o"' : '') . '><td><a class="dno en" href="' . e($go) . '">' . e($no) . '</a><span class="l2">' . e($x['w']) . '</span></td><td>' . ard($x['d']) . '</td>'
    . ($R ? '' : '<td>' . e($MF['rows'][$x['key']]['name'] ?? '—') . '</td>') . ($mtab === 'all' ? '<td><span class="pill plain">' . e($MT[$x['t']] ?? '') . '</span></td>' : '')
    . ($stmt ? '<td class="num">' . ($x['dir'] === 'bill' ? '<span class="num' . $neg . '">' . number_format($x['a'], 2) . '</span>' : '') . '</td><td class="num">' . ($x['dir'] === 'col' ? '<span class="num' . $neg . '">' . number_format($x['a'], 2) . '</span>' : '') . '</td><td class="num"><b class="num">' . number_format($x['bal'], 2) . '</b></td>'
      : '<td class="num"><span class="num' . $neg . '">' . number_format($x['a'], 2) . '</span></td>')
    . '<td>' . ($st[0] !== '' ? '<span class="pill ' . $st[1] . '">' . e($st[0]) . '</span>' : '') . '</td><td><a class="eye" href="' . e($go) . '" title="فتح وتسديد وتعديل" aria-label="فتح ' . e($no) . '"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg></a></td></tr>';
  if ($isO) echo '<tr class="acp"><td colspan="' . $nc . '"><div class="acw"><b>' . e($MT[$x['t']] ?? '') . ' <span class="en">' . e($no) . '</span></b> <span class="mu">' . e($MF['rows'][$x['key']]['name'] ?? '') . '</span> <a class="btn gh sm" href="' . e($here()) . '">إغلاق</a><div class="acr">' . $panel($x) . '</div></div></td></tr>';
} ?>
</tbody></table></div>
<p class="acfoot">يتم عرض <?= count($show) ?> <?= $mtab === 'inv' ? 'فاتورة وعقد' : ($mtab === 'crn' ? 'إشعار ومرتجع' : ($mtab === 'rcpt' ? 'سند وتحصيل' : 'حركة')) ?><?= count($TL) > count($show) ? ' من ' . count($TL) . ' (اختار عميل أو فترة عشان تشوف الباقي)' : '' ?><?= $stmt ? ' · الرصيد الختامي: ' . number_format($open + $sB - $sC, 2) . ' ريال' : '' ?></p><?php } ?>
<p class="mu" style="font-size:13px;margin:10px 0 0">الإشعار الدائن بيقلل المطلوب، والاسترداد بيقلل المحصّل. المتبقي والمتأخر محسوبين زي «الملخص المالي».</p></section>
</main>
<style>.acc .dno{font-weight:700;color:#1d4ed8;text-decoration:underline;text-underline-offset:3px}.acc .l2{display:block;font-size:12px;color:var(--mu);margin-top:2px;max-width:340px}.acc tr.on td{background:var(--chip)}
.acc .eye{display:inline-flex;align-items:center;justify-content:center;width:36px;height:34px;border:1px solid var(--line,#e5e7eb);border-radius:8px;color:var(--ink2);background:#fff}.acc .eye:hover{color:var(--ink);border-color:var(--ink2)}
.acc tr.acp>td{background:var(--chip);padding:12px 14px}.acw .acr{display:flex;flex-direction:column;align-items:flex-start;gap:10px;margin-top:10px}.acs{display:flex;flex-wrap:wrap;gap:8px 18px;font-size:14px}.acs b{margin-inline-start:4px}
details.ac{width:100%}details.ac>summary{list-style:none;display:inline-flex}details.ac>summary::-webkit-details-marker{display:none}details.ac .acb{background:#fff;border:1px solid var(--line,#e5e7eb);border-radius:12px;padding:12px;margin-top:8px}
.acb .acts{margin:10px 0 0}.acb .sm0{font-size:12.5px;margin:6px 0 0}.ach{margin:0;padding-inline-start:18px;font-size:13px}
.acl{padding:0;overflow:hidden}.acl .ach2{background:#13263f;color:#fff;margin:0;padding:14px 18px;font-size:17px}.acg{display:grid;grid-template-columns:repeat(auto-fit,minmax(280px,1fr));gap:0 28px;padding:12px 18px}
.acg dl{display:grid;grid-template-columns:130px 1fr;margin:0}.acg dt,.acg dd{margin:0;padding:8px 0;border-bottom:1px solid var(--line,#eef0f3);font-size:14px}.acg dt{color:var(--mu)}
.kpis.k5{grid-template-columns:repeat(auto-fit,minmax(170px,1fr))}.acx{margin-bottom:12px}.acf{margin:0 0 10px}.acf select{min-width:180px}.acfoot{background:var(--chip);margin:0;padding:10px 14px;border-radius:0 0 10px 10px;font-size:13px}.acc tr.opn td{background:#f6f8fb}.kpis.k4{grid-template-columns:repeat(auto-fit,minmax(170px,1fr))}.agk{margin:0}.acm{padding:14px 18px}.acm>summary{margin:0}
@media print{.side,.noprint,form.hm-f,.acx,.acf,.eye,tr.acp,.msg{display:none!important}.acc tr.on td{background:none}.card{box-shadow:none;break-inside:avoid}body{background:#fff}}</style>
