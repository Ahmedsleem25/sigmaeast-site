<?php
// All accounts in one page (?p=money), main admin only. Ahmed, 20 Dec 2026: «لا يوجد جديد وقديم، كله شغل واحد», then «انا عاوز كل الحسابات مع بعض
// واقدر اضغط علي رقم الفاتوره يجيب ازرار تسديد ... واقدر اغير اي رقم في التسجيل سواء سند او اشعار» and «مافيش قديم ولا جديد كله مع بعض غير منفصل».
// Every contract, invoice, instalment, credit note, receipt and payment in one list, whatever page it was entered on. Clicking a document
// number opens it in place with its buttons: record a payment, edit any field, delete with a reason. Each button posts to the action that
// already owns that record, with the same checks, history and activity log; nothing here writes on its own.
if (!defined('SIGMA_DATA')) exit;
require_once __DIR__ . '/../../api/legacy-lib.php'; require_once __DIR__ . '/../../api/qy-lib.php'; require_once __DIR__ . '/../../api/fin-lib.php'; require_once __DIR__ . '/../../api/qa-lib.php';
// new Qoyod sales come in first, when the main admin turned the automatic pull on (Qoyod is only read, never written)
if ($act === '' && ($qaMsg = qa_auto_pull()) !== '' && !$msg) $msg = $qaMsg;
$MF = fin_board($reqs, $pay, $today);
$MT = ['inv' => 'فاتورة', 'ctr' => 'عقد', 'inst' => 'دفعة مستحقة', 'crn' => 'إشعار دائن', 'rcpt' => 'سند قبض', 'pay' => 'تحصيل', 'ref' => 'استرداد'];
// filters come from the address itself, so a save that touches $_GET (old contracts do) does not change what is shown
parse_str((string)($_SERVER['QUERY_STRING'] ?? ''), $Q);
$mc = (string)($Q['c'] ?? ''); if (!isset($MF['rows'][$mc])) $mc = '';
$mt = isset($MT[$Q['t'] ?? '']) ? $Q['t'] : '';
$day = fn($v) => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$v) ? (string)$v : '';
$mfr = $day($Q['fr'] ?? ''); $mto = $day($Q['to'] ?? ''); $ms = trim(sigma_clean((string)($Q['s'] ?? ''), 60));
$mo = preg_replace('/[^A-Za-z0-9:\-]/', '', (string)($Q['o'] ?? ''));
// what the row button asked for (Ahmed, 20 Dec 2026, like Qoyod: «تسديد عرض طباعه تعديل لكل فاتوره»): open the payment, only show, open the edit, or print
$ma = in_array($Q['a'] ?? '', ['view', 'pay', 'edit', 'print'], true) ? $Q['a'] : '';
$TABS = ['inv' => ['الفواتير والعقود', ['inv', 'ctr', 'inst']], 'crn' => ['الإشعارات والمرتجعات', ['crn', 'ref']], 'rcpt' => ['السندات والتحصيل', ['rcpt', 'pay']], 'ctr' => ['العقود', []], 'all' => ['كشف الحساب', []], 'mail' => ['المراسلات الرسمية', []]];
$mtab = isset($TABS[$Q['tab'] ?? '']) ? $Q['tab'] : 'inv'; $mst = sigma_clean((string)($Q['st'] ?? ''), 30);
$QD = qy_all(); $LG = lg_all(); $IA = inv_all();
// the document's own number and state, read from its record
$doc = function ($src) use ($QD, $LG, $IA, $today) {
  $p = array_pad(explode(':', (string)$src, 3), 3, '');
  if ($p[0] === 'qy' && isset($QD[$p[1]][$p[2]])) { $r = $QD[$p[1]][$p[2]];
    if ($p[1] !== 'inv') return ['no' => $r['ref'], 'rec' => $r, 'st' => ''];
    if (!empty($r['rtn'])) return ['no' => $r['ref'], 'rec' => $r, 'st' => ['مرتجعة · ' . $r['rtn'], 'dg'], 'rem' => 0.0];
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
$AGB = ['1-30' => 'من 1 إلى 30 يوماً', '31-60' => 'من 31 إلى 60 يوماً', '61-90' => 'من 61 إلى 90 يوماً', '90+' => 'أكثر من 90 يوماً'];
$agOf = fn($dd) => $dd <= 30 ? '1-30' : ($dd <= 60 ? '31-60' : ($dd <= 90 ? '61-90' : '90+'));
$AG = []; foreach ($MF['late'] as $l) { if ($mc !== '' && $l['key'] !== $mc) continue; $b = $agOf(max(1, (int)$l['days'])); $AG[$l['key']][$b] = ($AG[$l['key']][$b] ?? 0) + $l['amount']; $AG['*'][$b] = ($AG['*'][$b] ?? 0) + $l['amount']; }
if ($mc !== '') { usort($L, fn($a, $b) => strcmp($a['d'], $b['d']) ?: strcmp($b['dir'], $a['dir'])); $bal = $open; foreach ($L as &$x) { $bal += $x['dir'] === 'bill' ? $x['a'] : -$x['a']; $x['bal'] = round($bal, 2); } unset($x); }
else usort($L, fn($a, $b) => strcmp($b['d'], $a['d']) ?: strcmp($a['dir'], $b['dir']));
$sB = 0.0; $sC = 0.0; foreach ($L as $x) { if ($x['dir'] === 'bill') $sB += $x['a']; else $sC += $x['a']; }
$R = $mc !== '' ? $MF['rows'][$mc] : null; $T = $MF['T'];
if ($mtab === 'ctr' && !$R) $mtab = 'inv'; // the contracts tab is the client's own (Ahmed, 20 Dec 2026), like Qoyod's tabs
$cl = $MF['rows']; uasort($cl, fn($a, $b) => strcmp($a['name'], $b['name']));
$here = function ($o = '', $set = []) use ($mc, $mt, $mfr, $mto, $ms, $mtab, $mst) { $a = array_filter(array_merge(['p' => 'money', 'c' => $mc, 't' => $mt, 'fr' => $mfr, 'to' => $mto, 's' => $ms, 'tab' => $mtab === 'inv' ? '' : $mtab, 'st' => $mst, 'o' => $o], $set), fn($v) => $v !== ''); return '?' . http_build_query($a); };
$num2 = fn($v) => number_format((float)$v, 2, '.', '');
$why = fn() => '';
$methods = function ($cur = 'bank') { $o = ''; foreach (LG_METHODS as $k => $l) $o .= '<option value="' . $k . '"' . ($k === $cur ? ' selected' : '') . '>' . $l . '</option>'; return $o; };
// the buttons of one opened document
$panel = function ($x) use ($doc, $hid, $here, $num2, $why, $methods, $today, $LG, $ma, $QD) { $payOpen = !in_array($ma, ['edit', 'view'], true); $edOpen = $ma === 'edit';
  $D = $doc($x['src']); $r = $D['rec']; $act = $here($x['src']) . '#o'; $p = array_pad(explode(':', $x['src'], 3), 3, '');
  $open = $x['u'] !== '' ? '<a class="btn gh sm" href="' . e($x['u']) . '">فتح في صفحته</a>' : '';
  if (!$r) return '<p class="mu" style="margin:0">هذا البند يُعدّل من صفحته. ' . $open . '</p>';
  $o = ''; $f = fn($a) => '<form method="post" action="' . e($act) . '">' . $hid($a);
  $box = fn($sum, $body, $op = false, $dg = false) => '<details class="ac"' . ($op ? ' open' : '') . '><summary class="btn ' . ($dg ? 'dg' : ($op ? 's' : 'gh')) . ' sm">' . $sum . '</summary><div class="acb">' . $body . '</div></details>';
  if ($p[0] === 'qy') {
    $k = $p[1];
    $o .= '<p class="mu sm0" style="margin:0">أي تعديل أو سداد أو حذف هنا يكون على الصفحة فقط، ولا يتغير قيود نفسه، والسحب التالي من قيود لن يُلغي تعديلك.</p>';
    if ($k === 'inv') {
      $o .= '<div class="acs"><span>الإجمالي <b class="num">' . number_format($r['total'], 2) . '</b></span><span>المدفوع <b class="num">' . number_format($r['paid'], 2) . '</b></span><span>المستحق <b class="num">' . number_format($r['due'], 2) . '</b></span>'
        . ($r['ret'] > 0.009 ? '<span>حجز جودة الأعمال <b class="num">' . number_format($r['ret'], 2) . '</b></span>' : '') . '<span>يستحق في <b>' . ard($r['due_on'] ?? '') . '</b></span></div>';
      if ($D['rem'] > 0.009 && empty($r['draft'])) {
        $from = $r['due'] > 0.009 ? 'due' : 'ret';
        $body = $f('qy_pay') . '<input type="hidden" name="oref" value="' . e($r['ref']) . '"><div class="form w4">'
          . '<label>المبلغ (ريال)<input name="amount" required inputmode="decimal" dir="ltr" value="' . $num2($r[$from]) . '"></label>'
          . '<label>تاريخ السداد<input type="date" name="date" required max="' . $today . '" value="' . $today . '"></label>'
          . ($r['due'] > 0.009 && $r['ret'] > 0.009 ? '<label>من<select name="from"><option value="due">المستحق (' . number_format($r['due'], 2) . ')</option><option value="ret">حجز جودة الأعمال (' . number_format($r['ret'], 2) . ')</option></select></label>' : '<input type="hidden" name="from" value="' . $from . '">')
          . '<label>رقم السند<input name="rno" maxlength="30" dir="ltr" class="en" pattern="[A-Za-z0-9][A-Za-z0-9\-]*" placeholder="' . e(qy_next_rv($QD)) . ' تلقائياً إذا تركته فارغاً"></label>'
          . '<label class="w2">ملاحظة<input name="note" maxlength="200" placeholder="مثال: تحويل بنكي"></label></div>'
          . '<p class="acts"><button>تسجيل السداد</button></p><p class="mu sm0">يزيد المدفوع على الفاتورة ويقلل المتبقي، ويضيف سند قبض مربوطاً بها، والقيم السابقة تُحفظ في سجلها.</p></form>';
        $o .= $box('تسديد', $body, $payOpen);
      }
    }
    $body = $f('qy_edit') . '<input type="hidden" name="kind" value="' . $k . '"><input type="hidden" name="oref" value="' . e($r['ref']) . '"><div class="form w4">';
    foreach (QY_EDIT[$k] as $fl => $lbl) { $v = $r[$fl] ?? '';
      if ($fl === 'draft') $body .= '<label class="ck"><input type="checkbox" name="draft" value="1"' . (!empty($v) ? ' checked' : '') . '> مسودة (لا تُحسب)</label>';
      elseif ($fl === 'ref') $body .= '<label>' . $lbl . '<input name="ref" required maxlength="30" dir="ltr" class="en" pattern="[A-Za-z0-9][A-Za-z0-9\-]*" value="' . e($v) . '"></label>';
      elseif ($fl === 'desc') $body .= '<label class="w2">' . $lbl . '<input name="desc" maxlength="300" value="' . e($v) . '"></label>';
      elseif (in_array($fl, ['date', 'due_on', 'ret_on'], true)) $body .= '<label>' . $lbl . '<input type="date" name="' . $fl . '" value="' . e($v) . '"' . ($fl === 'date' ? ' required' : '') . '></label>';
      else $body .= '<label>' . $lbl . ' (ريال)<input name="' . $fl . '"' . ($fl === 'notax' ? '' : ' required') . ' inputmode="decimal" dir="ltr" value="' . e(is_numeric($v) ? $num2($v) : ($fl === 'notax' ? '0.00' : $v)) . '"></label>';
    }
    $body .= $why() . '</div><p class="acts"><button>حفظ التعديل</button></p></form>';
    $o .= $box('تعديل', $body, $edOpen);
    $o .= '<div><a class="btn gh sm" target="_blank" rel="noopener" href="' . e($here($x['src'], ['a' => 'print'])) . '">طباعة ' . QY_KINDS[$k] . '</a></div>';
    if ($k === 'inv') { // moving the invoice to another client (Ahmed, 22 Dec 2026)
      $curCid = qy_cid($QD, $r['code']); $opts = ''; $CLx = crm_clients(); uasort($CLx, fn($a, $b) => strcmp((string)($a['name'] ?? ''), (string)($b['name'] ?? '')));
      foreach ($CLx as $cx => $cc) if ($cx !== $curCid && trim((string)($cc['name'] ?? '')) !== '') $opts .= '<option value="' . e($cx) . '">' . e($cc['name']) . '</option>';
      $MD = qy_move_docs($QD, $r['ref']); $ck = '';
      foreach (['rcpt' => 'mr', 'crn' => 'mc'] as $mk => $nm) foreach ($MD[$mk] as $mr => $mi) {
        $ck .= '<label class="ck"><input type="checkbox" name="' . $nm . '[]" value="' . e($mr) . '"' . ($mi['mine'] ? ' checked' : '') . ($mi['split'] ? ' disabled' : '') . '> ' . QY_KINDS[$mk] . ' <span class="en">' . e($mr) . '</span> · ' . ard($mi['date']) . ' · <span class="num">' . number_format($mi['amount'], 2) . '</span>' . ($mi['split'] ? ' <small class="mu">(موزع على أكثر من فاتورة)</small>' : '') . ($mi['desc'] !== '' ? ' <small class="mu">' . e(mb_substr($mi['desc'], 0, 60)) . '</small>' : '') . '</label>';
      }
      $o .= str_replace('<summary class="btn gh sm">نقل لعميل آخر', '<summary class="btn gh sm mvb">نقل لعميل آخر', $box('نقل لعميل آخر', $f('qy_move') . '<input type="hidden" name="oref" value="' . e($r['ref']) . '"><div class="form w4"><label class="w2">انقلها إلى العميل<select name="to" required><option value="">اختر العميل</option>' . $opts . '</select></label></div>'
        . ($ck !== '' ? '<p class="mu sm0" style="margin:10px 0 4px">السندات والإشعارات التي تنتقل معها (المعلَّم مربوط بالفاتورة أو مذكور رقمها فيه):</p><div class="mvl">' . $ck . '</div>' : '')
        . '<p class="acts"><button>نقل الفاتورة ' . e($r['ref']) . '</button></p><p class="mu sm0">رقم الفاتورة ومبالغها لا تتغير. تخرج من عقد العميل الحالي وتدخل عقد العميل المختار إن كان له عقد، والعميل السابق يبقى في سجلها. هذا على الصفحة فقط، وقيود نفسه لا يتغير.</p></form>'));
    }
    $o .= $box('حذف', $f('qy_del') . '<input type="hidden" name="kind" value="' . $k . '"><input type="hidden" name="oref" value="' . e($r['ref']) . '"><div class="form w4"></div><p class="acts"><button class="dg">حذف ' . QY_KINDS[$k] . ' ' . e($r['ref']) . '</button></p><p class="mu sm0">تبقى نسخته محفوظة في الملف مع السبب.</p></form>', false, true);
    if (!empty($r['hist'])) { $hh = ''; foreach (array_reverse($r['hist']) as $h) $hh .= '<li><small class="mu">' . e(substr($h['at'], 0, 16)) . ' · ' . e($h['by']) . '</small> ' . e(($h['why'] ?? '') !== '' ? $h['why'] : 'تعديل: ' . implode('، ', array_map(fn($q) => QY_EDIT[$k][$q] ?? $q, array_keys((array)($h['new'] ?? []))))) . '</li>'; $o .= $box('سجل التعديلات (' . count($r['hist']) . ')', '<ul class="ach">' . $hh . '</ul>'); }
  } elseif ($p[0] === 'lg' && $p[1] === 'ctr') {
    $paid = lg_paid($LG, $r['id']);
    $o .= '<div class="acs"><span>قيمة العقد <b class="num">' . number_format($r['total'], 2) . '</b></span><span>المحصّل <b class="num">' . number_format($paid, 2) . '</b></span><span>المتبقي <b class="num">' . number_format($D['rem'], 2) . '</b></span></div>';
    if ($D['rem'] > 0.009) $o .= $box('تسديد', $f('lg_pay_save') . '<input type="hidden" name="lc" value="' . e($r['id']) . '"><input type="hidden" name="cid" value="' . e($r['cid']) . '"><div class="form w4">'
      . '<label>المبلغ (ريال)<input name="amount" required inputmode="decimal" dir="ltr" value="' . $num2($D['rem']) . '"></label><label>تاريخ السداد<input type="date" name="date" required value="' . $today . '"></label>'
      . '<label>طريقة الدفع<select name="method">' . $methods() . '</select></label><label>رقم السند أو المرجع<input name="ref" maxlength="80"></label><label class="w2">ملاحظة<input name="note" maxlength="300"></label></div><p class="acts"><button>تسجيل السداد</button></p></form>', $payOpen);
    $o .= $box('تعديل', $f('lg_ctr_save') . '<input type="hidden" name="id" value="' . e($r['id']) . '"><input type="hidden" name="cid" value="' . e($r['cid']) . '"><div class="form w4">'
      . '<label>رقم العقد<input name="no" maxlength="40" value="' . e($r['no'] ?? '') . '"></label><label>تاريخ العقد<input type="date" name="date" value="' . e($r['date'] ?? '') . '"></label>'
      . '<label>من<input type="date" name="from" value="' . e($r['from'] ?? '') . '"></label><label>إلى<input type="date" name="to" value="' . e($r['to'] ?? '') . '"></label>'
      . '<label>القيمة (ريال)<input name="total" required inputmode="decimal" dir="ltr" value="' . $num2($r['total']) . '"></label><label class="w2">المعدات<input name="eq" maxlength="300" value="' . e($r['eq'] ?? '') . '"></label>'
      . '<label>الموقع<input name="site" maxlength="160" value="' . e($r['site'] ?? '') . '"></label><label class="w2">ملاحظة<input name="note" maxlength="400" value="' . e($r['note'] ?? '') . '"></label></div><p class="acts"><button>حفظ التعديل</button></p></form>', $edOpen);
    $o .= $box('حذف', $paid > 0.009 ? '<p class="mu sm0" style="margin:0">على هذا العقد دفعات مسجلة. احذف دفعاته أولاً من تبويب «السندات والتحصيل»، ثم احذف العقد.</p>'
      : $f('lg_ctr_del') . '<input type="hidden" name="id" value="' . e($r['id']) . '"><div class="form w4"></div><p class="acts"><button class="dg">حذف العقد</button></p></form>', false, true);
  } elseif ($p[0] === 'lg' && $p[1] === 'pay') {
    $o .= $box('تعديل', $f('lg_pay_save') . '<input type="hidden" name="id" value="' . e($r['id']) . '"><input type="hidden" name="lc" value="' . e($r['lc'] ?? '') . '"><input type="hidden" name="cid" value="' . e($r['cid']) . '"><div class="form w4">'
      . '<label>المبلغ (ريال)<input name="amount" required inputmode="decimal" dir="ltr" value="' . $num2($r['amount']) . '"></label><label>التاريخ<input type="date" name="date" required value="' . e($r['date'] ?? '') . '"></label>'
      . '<label>طريقة الدفع<select name="method">' . $methods($r['method'] ?? 'other') . '</select></label><label>رقم السند أو المرجع<input name="ref" maxlength="80" value="' . e($r['ref'] ?? '') . '"></label>'
      . '<label class="w2">ملاحظة<input name="note" maxlength="300" value="' . e($r['note'] ?? '') . '"></label></div><p class="acts"><button>حفظ التعديل</button></p></form>', true);
    $o .= $box('حذف', $f('lg_pay_del') . '<input type="hidden" name="id" value="' . e($r['id']) . '"><div class="form w4"></div><p class="acts"><button class="dg">حذف الدفعة</button></p></form>', false, true);
  } elseif ($p[0] === 'ni') {
    $o .= '<div class="acs"><span>الإجمالي <b class="num">' . number_format($r['T']['total'], 2) . '</b></span><span>المدفوع <b class="num">' . number_format(inv_paid_sum($r), 2) . '</b></span><span>المتبقي <b class="num">' . number_format($D['rem'], 2) . '</b></span><span>يستحق في <b>' . ard($r['due'] ?? '') . '</b></span></div>';
    if (in_array($r['state'], ['issued', 'part'], true) && $D['rem'] > 0.009) $o .= $box('تسديد', $f('inv_pay') . '<input type="hidden" name="i" value="' . e($r['id']) . '"><div class="form w4">'
      . '<label>المبلغ (ريال)<input name="amount" required inputmode="decimal" dir="ltr" value="' . $num2($D['rem']) . '"></label><label>تاريخ السداد<input type="date" name="date" required max="' . $today . '" value="' . $today . '"></label>'
      . '<label class="w2">رقم السند أو المرجع<input name="ref" maxlength="80"></label></div><p class="acts"><button>تسجيل السداد</button></p></form>', $payOpen);
    $o .= '<div><a class="btn gh sm" href="?p=inv&i=' . e($r['id']) . '">تعديل الفاتورة (الرقم والتواريخ والبنود والأسعار والضريبة)</a></div>';
    if ($r['state'] !== 'void') $o .= $box('إلغاء الفاتورة', inv_paid_sum($r) > 0 ? '<p class="mu sm0" style="margin:0">على الفاتورة مبلغ محصّل. سجّل ردّه أولاً من صفحتها، ثم ألغها.</p>'
      : $f('inv_void') . '<input type="hidden" name="i" value="' . e($r['id']) . '"><div class="form w4"></div><p class="acts"><button class="dg">إلغاء الفاتورة</button></p><p class="mu sm0">الفاتورة الصادرة تُلغى بسبب مكتوب وتبقى في سجلها، ولا تُحذف.</p></form>', false, true);
  }
  return $o . ($open !== '' ? '<div>' . $open . '</div>' : '');
};
// the tab's lines and their status filter
$TL = $mtab === 'all' ? $L : ($mtab === 'ctr' ? [] : array_values(array_filter($L, fn($x) => in_array($x['t'], $TABS[$mtab][1], true))));
$tabN = []; foreach ($TABS as $k => $tb) $tabN[$k] = $k === 'all' ? count($L) : count(array_filter($L, fn($x) => in_array($x['t'], $tb[1], true)));
$stOf = function ($x) use ($doc) { if ($x['dir'] === 'col') return $x['a'] < 0 ? ['مرتجع', 'dg'] : ['مقبوض', 'ok']; if ($x['t'] === 'crn') return ['إشعار دائن', 'dg']; $D = $doc($x['src']); return $D['st'] ?: ['', 'plain']; };
$stList = []; foreach ($TL as $x) { $s0 = $stOf($x)[0]; if ($s0 !== '') $stList[$s0] = 1; }
if ($mst !== '' && isset($stList[$mst])) $TL = array_values(array_filter($TL, fn($x) => $stOf($x)[0] === $mst)); else $mst = '';
if ($mtab !== 'all' && $mc !== '') usort($TL, fn($a, $b) => strcmp($b['d'], $a['d']));
$show = $mc !== '' ? $TL : array_slice($TL, 0, 400);
if ($mo !== '' && !array_filter($show, fn($x) => $x['src'] === $mo)) foreach ($L as $x) if ($x['src'] === $mo) { $show[] = $x; break; }
$CL = $mc !== '' && str_starts_with($mc, 'c:') ? (crm_clients()[substr($mc, 2)] ?? null) : null;
if ($mtab === 'mail' && !$CL) $mtab = 'inv';
// official e-mails with this client (Ahmed, 21 Dec 2026: shown here and on the client's account page)
$MLc = []; if ($CL) { require_once __DIR__ . '/../../api/maillog-lib.php'; $mlQ = []; foreach (crm_req_meta() as $qk => $qm) if (($qm['client'] ?? '') === $CL['id']) $mlQ[] = $qk; foreach (crm_all_requests() as $rq0) if (($rq0['client'] ?? '') === $CL['id']) $mlQ[] = $rq0['id']; $MLc = ml_for_client($CL['id'], $mlQ); }
$invN = 0; $invS = 0.0; foreach ($L as $x) if ($x['dir'] === 'bill' && in_array($x['t'], ['inv', 'ctr'], true) && !(str_starts_with($x['src'] ?? '', 'qy:inv:') && !empty($QD['inv'][substr($x['src'], 7)]['rtn']))) { $invN++; $invS += $x['a']; }
// «طباعة» beside a Qoyod invoice, receipt or credit note: one printable page with the company details from Settings. It is a follow-up copy;
// the official tax invoice with its QR code stays the one in Qoyod.
if ($ma === 'print' && preg_match('/^qy:(inv|rcpt|crn):/', $mo)) { $PD = $doc($mo); $pr = $PD['rec'];
  if ($pr) { [, $pk] = explode(':', $mo, 3); $co = sd_co_all(); $pc = $QD['cus'][$pr['code']]['name'] ?? ($pr['party'] ?? '');
    require_once __DIR__ . '/../../api/qc-lib.php'; $pcn = $pk === 'inv' ? (qc_of($QD)[$pr['ref']]['no'] ?? '') : '';
    $m2 = fn($v) => number_format((float)$v, 2);
    $row = fn($l, $v) => $v === '' ? '' : '<tr><th>' . $l . '</th><td>' . $v . '</td></tr>';
    $title = ['inv' => 'فاتورة مبيعات', 'rcpt' => 'سند قبض', 'crn' => 'إشعار دائن'][$pk];
    echo '<main class="body qyp"><p class="noprint acts" style="margin:0 0 14px"><button type="button" onclick="window.print()">طباعة أو حفظ PDF</button> <a class="btn gh" href="' . e($here($mo, ['a' => 'view'])) . '#o">رجوع</a></p>';
    echo '<article class="qps"><header class="qph"><div><b>' . e($co['co_ar']) . '</b><small class="en">' . e($co['co_en']) . '</small><small>السجل التجاري <span class="en">' . e($co['cr']) . '</span> · الرقم الضريبي <span class="en">' . e($co['tax']) . '</span></small><small>' . e($co['addr_ar']) . '</small></div><img src="../logo-lg.webp" alt=""></header>';
    echo '<h1>' . $title . ' <span class="en">' . e($pr['ref']) . '</span></h1><table class="qpt">';
    echo $row('العميل', e($pc)) . $row('تاريخ الإصدار', ard($pr['date'] ?? '')) . ($pk === 'inv' ? $row('تاريخ الاستحقاق', ard($pr['due_on'] ?? '')) . $row('رقم العقد', $pcn !== '' ? '<span class="en">' . e($pcn) . '</span>' : '') : '') . $row('الوصف', e(html_entity_decode((string)($pr['desc'] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    echo '</table><table class="qpt qpm">';
    if ($pk === 'rcpt') echo $row('المبلغ (ريال)', '<b class="num">' . $m2($pr['amount'] ?? 0) . '</b>');
    else { echo $row('الإجمالي قبل الضريبة', '<span class="num">' . $m2($pr['net'] ?? 0) . '</span>') . $row('الضريبة', '<span class="num">' . $m2($pr['vat'] ?? 0) . '</span>') . $row('الإجمالي (ريال)', '<b class="num">' . $m2($pr['total'] ?? 0) . '</b>');
      if ($pk === 'inv') echo $row('المدفوع', '<span class="num">' . $m2($pr['paid'] ?? 0) . '</span>') . (($pr['ret'] ?? 0) > 0.009 ? $row('حجز جودة الأعمال', '<span class="num">' . $m2($pr['ret']) . '</span>') : '') . $row('المتبقي', '<b class="num">' . $m2(($pr['due'] ?? 0) + ($pr['ret'] ?? 0)) . '</b>'); }
    echo '</table>';
    if ($pk === 'inv' && (($pr['due'] ?? 0) + ($pr['ret'] ?? 0)) > 0.009 && $co['iban'] !== '') echo '<p class="qpb">التحويل لحساب باسم الشركة: ' . e($co['acct']) . ' · ' . e($co['bank']) . ' · <span class="en">' . e($co['iban']) . '</span></p>';
    echo '<p class="qpn">' . ($pk === 'inv' ? 'نسخة متابعة من لوحة سجما. الفاتورة الضريبية الرسمية برمز QR صادرة من قيود.' : 'نسخة من لوحة سجما.') . '</p></article></main>';
    echo '<style>.qps{background:#fff;max-width:820px;margin:0 auto;padding:28px 32px;border:1px solid var(--line,#e5e7eb);border-radius:12px}.qph{display:flex;justify-content:space-between;align-items:flex-start;gap:20px;border-bottom:2px solid #13263f;padding-bottom:14px}.qph div{display:flex;flex-direction:column;gap:3px}.qph b{font-size:19px;color:#13263f}.qph small{color:#555;font-size:12.5px}.qph img{height:64px}.qps h1{font-size:22px;color:#13263f;margin:20px 0 12px}.qpt{width:100%;border-collapse:collapse;margin:0 0 14px}.qpt th,.qpt td{text-align:start;padding:9px 10px;border-bottom:1px solid #eef0f3;font-size:14px;vertical-align:top}.qpt th{width:190px;color:#555;font-weight:500}.qpm{max-width:420px;margin-inline-start:auto}.qpb{background:#f6f8fb;padding:10px 12px;border-radius:8px;font-size:13.5px}.qpn{color:#777;font-size:12px;margin:18px 0 0}@media print{.side,.top,.noprint,.gbar{display:none!important}.qps{border:0;padding:0;max-width:none}body,.body{background:#fff}}</style>';
    return; } }
?>
<header class="top"><div class="tt"><h1>كل الحسابات<?= $R ? ' · ' . e($R['name']) : '' ?></h1><p>كل الفواتير والعقود والإشعارات والسندات في مكان واحد. اضغط على رقم أي مستند أو على 👁 لتسديده أو تعديل أي رقم فيه، بما فيه رقم السند.</p></div><div class="acts noprint"><button type="button" class="btn gh sm" onclick="window.print()">طباعة / PDF</button><?= $R ? ' <a class="btn gh sm" href="?p=money">رجوع لكل العملاء</a>' : '' ?></div></header>
<main class="body">
<?php if ($msg) echo '<p class="msg' . (preg_match('/^(تم|حُفظ|أُضيف|حُذف)/u', $msg) ? '' : ' e') . '">' . e($msg) . '</p>'; ?>
<?php if (($Q['new'] ?? '') === 'rv' && !$R): // «+» beside «سندات العملاء»: choose the client, then the receipt form opens on their open invoices
$rvC = array_filter($cl, fn($r) => ($r['rem'] ?? 0) > 0.009); ?><section class="card" id="rv"><h2>سند قبض جديد</h2><?php if (!$rvC) echo '<p class="mu" style="margin:0">لا يوجد عميل عليه فواتير مفتوحة.</p>'; else { ?>
<form method="get" class="form" style="align-items:end"><input type="hidden" name="p" value="money"><input type="hidden" name="tab" value="rcpt"><input type="hidden" name="new" value="rv"><label class="w2">العميل<select name="c" required><option value="">اختر العميل</option><?php foreach ($rvC as $k => $r) echo '<option value="' . e($k) . '">' . e($r['name']) . ' · متبقي ' . number_format($r['rem'], 2) . '</option>'; ?></select></label><button>التالي</button></form>
<p class="mu" style="font-size:13px;margin:8px 0 0">يأخذ السند رقم الموقع التالي في التسلسل (<span class="en"><?= e(qy_next_rv($QD)) ?></span>)، منفصل عن ترقيم قيود.</p><?php } ?></section><?php endif; ?>
<?php if (in_array($Q['new'] ?? '', ['inv', 'crn'], true)): // a new invoice or credit note on the client's contract (Ahmed, 22 Dec 2026)
$ndK = $Q['new']; $ndCl = crm_clients(); uasort($ndCl, fn($a, $b) => strcmp((string)($a['name'] ?? ''), (string)($b['name'] ?? ''))); $ndSel = str_starts_with($mc, 'c:') ? substr($mc, 2) : (string)($_POST['c'] ?? '');
$ndCtr = []; foreach ($ndCl as $cx => $cc) { $ci = qy_ctr_of($QD, $cx); $ndCtr[$cx] = $ci !== null ? $QD['ctr'][$ci]['no'] : ''; }
$ndCs = []; foreach ((array)($QD['ctr'] ?? []) as $cid0 => $c0) { $cc0 = qy_cid($QD, $c0['code'] ?? ''); if ($cc0 !== '') $ndCs[] = [$cid0, $cc0, (string)($c0['no'] ?? '')]; } usort($ndCs, fn($a, $b) => strcmp($a[2], $b[2])); ?>
<section class="card" id="nd"><h2><?= $ndK === 'crn' ? 'إشعار دائن جديد' : 'فاتورة جديدة' ?></h2>
<form method="post" action="<?= e($here()) ?>#nd"><?= $hid('qy_new') ?><input type="hidden" name="kind" value="<?= $ndK ?>"><div class="form w4">
<label class="w2">العميل<select name="c" id="ndc" required><option value="">اختر العميل</option><?php foreach ($ndCl as $cx => $cc) if (trim((string)($cc['name'] ?? '')) !== '') echo '<option value="' . e($cx) . '" data-ctr="' . e($ndCtr[$cx]) . '"' . ($cx === $ndSel ? ' selected' : '') . '>' . e($cc['name']) . ($ndCtr[$cx] !== '' ? ' · عقد ' . e($ndCtr[$cx]) : '') . '</option>'; ?></select></label>
<?php if ($ndK === 'inv'): ?><label>العقد <small class="mu">(اختياري)</small><select name="ctr" id="ndr"><option value="none">بدون عقد</option><?php foreach ($ndCs as [$i0, $c0, $n0]) echo '<option value="' . e($i0) . '" data-c="' . e($c0) . '">' . e($n0) . '</option>'; ?></select></label><?php endif; ?>
<label>رقم <?= $ndK === 'crn' ? 'الإشعار' : 'الفاتورة' ?><input name="no" maxlength="30" dir="ltr" class="en" pattern="[A-Za-z0-9][A-Za-z0-9\-]*" placeholder="<?= e(qy_next_doc($QD, $ndK)) ?> تلقائياً إذا تركته فارغاً"></label>
<label>التاريخ<input type="date" name="date" required value="<?= $today ?>"></label>
<label class="w2">الوصف<input name="desc" maxlength="300" placeholder="مثال: إيجار بوكلين شهر ديسمبر"></label>
<label>المبلغ الخاضع للضريبة (ريال)<input name="net" id="ndn" inputmode="decimal" dir="ltr" required></label>
<label>غير خاضع للضريبة (ريال)<input name="notax" id="ndx" inputmode="decimal" dir="ltr" value="0.00"></label>
<label>نسبة الضريبة %<input name="vat_pct" id="ndp" inputmode="decimal" dir="ltr" value="15"></label></div>
<p class="mu" style="margin:10px 0 0" id="ndt">الضريبة <b class="num" id="ndv">0.00</b> · الإجمالي <b class="num" id="ndg">0.00</b> ريال</p>
<p class="mu" style="margin:6px 0 0;font-size:13px" id="ndk"><?= $ndK === 'inv' ? 'رقم العقد ليس شرطاً: اختر عقد العميل إن وُجد، أو اتركها بدون عقد.' : 'الإشعار الدائن لا يحتاج رقم عقد.' ?></p>
<p class="acts"><button>إنشاء <?= $ndK === 'crn' ? 'الإشعار الدائن' : 'الفاتورة' ?></button> <a class="btn gh sm" href="?p=money&amp;new=<?= $ndK === 'crn' ? 'inv' : 'crn' ?>#nd"><?= $ndK === 'crn' ? 'فاتورة جديدة بدلاً منه' : 'إشعار دائن بدلاً منها' ?></a> <a class="btn gh sm" href="?p=money&amp;tab=rcpt&amp;new=rv">سند قبض جديد</a></p>
<p class="mu sm0">هذا على الصفحة فقط، وقيود نفسه لا يتغير.</p></form>
<script>(function(){const n=v=>parseFloat(String(v||'0').replace(/,/g,''))||0,N=document.getElementById('ndn'),X=document.getElementById('ndx'),P=document.getElementById('ndp'),C=document.getElementById('ndc'),K=document.getElementById('ndk'),Rk=document.getElementById('ndr');const up=()=>{const v=Math.round(n(N.value)*n(P.value))/100;document.getElementById('ndv').textContent=v.toFixed(2);document.getElementById('ndg').textContent=(n(N.value)+n(X.value)+v).toFixed(2);};const pick=()=>{if(!Rk)return;const v=C.value;let first='';[...Rk.options].forEach(o=>{if(!o.dataset.c)return;const m=o.dataset.c===v;o.hidden=!m;o.disabled=!m;if(m&&!first)first=o.value;});Rk.value=first||'none';K.textContent=!v?K.textContent:(first?'تدخل على عقد العميل، ويمكنك اختيار «بدون عقد».':'هذا العميل ليس له عقد، فتُسجّل الفاتورة بدون عقد.');};[N,X,P].forEach(x=>x.oninput=up);C.onchange=()=>{up();pick();};up();pick();})();</script></section>
<?php endif; ?>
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
 <?php $rCodes = $CL ? array_keys(array_filter($QD['cus'], fn($c) => ($c['cid'] ?? '') === $CL['id'])) : []; sort($rCodes); ?><dt>الرقم المرجعي في قيود</dt><dd class="en"><?= $rCodes ? e(implode('، ', $rCodes)) : '—' ?></dd>
 <dt>الرقم الضريبي</dt><dd class="en"><?= e(($CL['vat'] ?? '') ?: '—') ?></dd>
 <dt>السجل التجاري</dt><dd class="en"><?= e(($CL['cr'] ?? '') ?: '—') ?></dd>
 <dt>الجوال</dt><dd class="en" dir="ltr"><?= e(($CL['phone'] ?? '') ?: '—') ?></dd></dl>
 <dl><dt>آخر حركة</dt><dd><?= $L ? ard(max(array_column($L, 'd'))) : '—' ?></dd><dt>متأخر من</dt><dd><?= $R['since'] ? ard($R['since']) : '—' ?></dd><dt>حجز جودة الأعمال</dt><dd class="num"><?= number_format($R['ret'], 2) ?></dd>
 <dt>ملف العميل</dt><dd><?= $R['link'] !== '' ? '<a href="' . e($R['link']) . '">فتح</a>' : '—' ?></dd></dl></div></section>
<p class="acts noprint" style="margin:0 0 12px"><a class="btn s sm" href="?p=money&amp;c=<?= e(rawurlencode($mc)) ?>&amp;new=inv#nd">+ فاتورة جديدة</a> <a class="btn gh sm" href="?p=money&amp;c=<?= e(rawurlencode($mc)) ?>&amp;new=crn#nd">+ إشعار دائن</a> <a class="btn gh sm" href="?p=money&amp;c=<?= e(rawurlencode($mc)) ?>&amp;tab=rcpt&amp;new=rv#rv">+ سند قبض</a></p>
<div class="kpis k5">
 <div class="kpi"><span>الرصيد الختامي</span><b><?= number_format($open + $sB - $sC, 2) ?></b><small>ريال<?= $mfr !== '' ? ' · رصيد أول المدة ' . number_format($open, 2) : ' · الفواتير ناقص السداد' ?></small></div>
 <div class="kpi wr"><span>إجمالي المستحق</span><b><?= number_format($R['rem'], 2) ?></b><small>ريال · حتى اليوم</small></div>
 <div class="kpi dg"><span>متأخرة</span><b><?= number_format($R['late'], 2) ?></b><small>ريال</small></div>
 <div class="kpi"><span>عدد الفواتير والعقود</span><b><?= $invN ?></b><small>&nbsp;</small></div>
 <div class="kpi ok"><span>مجموع كل الفواتير والعقود</span><b><?= number_format($invS, 2) ?></b><small>ريال</small></div>
</div>
<?php $gap = round(($open + $sB - $sC) - $R['rem'], 2); if ($mfr . $mto . $mt . $ms === '' && abs($gap) > 1) echo '<p class="msg e">الرصيد الختامي من كشف الحساب ' . ($gap > 0 ? 'أكبر' : 'أقل') . ' من المتبقي على الفواتير بـ ' . number_format(abs($gap), 2) . ' ريال. هذا الفرق غالباً حجز جودة أعمال، أو سند قبض أو إشعار دائن سُجّل على الفاتورة وغير موجود كمستند. راجع تبويب «كشف حساب».</p>'; ?>
<?php // the client's contracts (Ahmed, 20 Dec 2026: «مع اضافه خانه العقود»): one line each, opening its invoices
require_once __DIR__ . '/../../api/qc-lib.php'; $rCtr = $CL ? array_filter((array)($QD['ctr'] ?? []), fn($c) => !empty($c['refs']) && ($QD['cus'][$c['code']]['cid'] ?? '') === $CL['id']) : [];
$ctrTbl = '<div class="tbl"><table class="acc"><thead><tr><th>رقم العقد</th><th>العقد</th><th>الفواتير</th><th>القيمة</th><th>المدفوع</th><th>المتبقي</th><th>الحالة</th><th>الخيارات</th></tr></thead><tbody>';
foreach ($rCtr as $c) { $M = qc_money($QD, $c['refs'], $today); $ctrTbl .= '<tr><td><b class="en">' . e($c['no']) . '</b></td><td>' . e($c['name']) . '</td><td class="num">' . $M['n'] . '</td><td class="num">' . number_format($M['total'], 2) . '</td><td class="num">' . number_format($M['paid'], 2) . '</td><td class="num"><b class="num">' . number_format($M['rem'], 2) . '</b></td><td><span class="pill ' . QC_ST[$M['st']][1] . '">' . QC_ST[$M['st']][0] . '</span></td><td><a class="btn gh sm" href="?p=sales&amp;v=inv&amp;ctr=' . rawurlencode($c['no']) . '">فواتيره</a></td></tr>'; }
$ctrTbl .= '</tbody></table></div><p class="acfoot">يتم عرض ' . count($rCtr) . ' عقد</p>'; ?>
<?php $ag = $AG[$mc] ?? []; if ($ag): ?>
<section class="card"><h2>أعمار المتأخرات <span class="mu">من تاريخ الاستحقاق</span></h2><div class="kpis k4 agk"><?php foreach ($AGB as $b => $lb) echo '<div class="kpi' . ($b === '90+' ? ' dg' : ($b === '1-30' ? '' : ' wr')) . '"><span>' . $lb . '</span><b>' . number_format($ag[$b] ?? 0, 2) . '</b><small>ريال</small></div>'; ?></div></section>
<?php endif;
$OPN = []; if ($CL) foreach ($QD['inv'] as $i) if (qy_live($i) && ($QD['cus'][$i['code']]['cid'] ?? '') === $CL['id'] && $i['due'] + $i['ret'] > 0.009) $OPN[] = $i;
usort($OPN, fn($a, $b) => strcmp($a['date'], $b['date']));
$newRv = ($Q['new'] ?? '') === 'rv';
if ($newRv && !$OPN) echo '<p class="msg e" id="rv">لا توجد فواتير مفتوحة على ' . e($R['name']) . ' يتعمل عليها سند قبض.</p>';
if (count($OPN) > 1 || ($newRv && $OPN)): ?>
<details class="card ac acm noprint" id="rv"<?= ($Q['new'] ?? '') === 'rv' ? ' open' : '' ?>><summary class="btn s sm">سند قبض على أكثر من فاتورة</summary><div class="acb">
<form method="post" action="<?= e($here()) ?>"><?= $hid('qy_pay_many') ?>
<div class="form w4"><label>المبلغ المدفوع (ريال)<input id="mtot" inputmode="decimal" dir="ltr" placeholder="مثال: 50000"></label><label>تاريخ السداد<input type="date" name="date" required max="<?= $today ?>" value="<?= $today ?>"></label>
<label>رقم السند<input name="rno" maxlength="30" dir="ltr" class="en" pattern="[A-Za-z0-9][A-Za-z0-9\-]*" placeholder="<?= e(qy_next_rv($QD)) ?> تلقائياً إذا تركته فارغاً"></label><label>ملاحظة<input name="note" maxlength="200"></label></div>
<p style="margin:10px 0"><button type="button" class="btn gh sm" id="mauto">وزّع على الأقدم أولاً</button> <span class="mu" style="font-size:13px">أو اكتب المبلغ أمام كل فاتورة يدوياً.</span></p>
<div class="tbl"><table><thead><tr><th>الفاتورة</th><th>التاريخ</th><th>يستحق في</th><th>المتبقي (ريال)</th><th>المبلغ من السند</th></tr></thead><tbody>
<?php foreach ($OPN as $i) echo '<tr><td class="en">' . e($i['ref']) . '</td><td>' . ard($i['date']) . '</td><td>' . ard($i['due_on'] ?? '') . '</td><td class="num">' . number_format($i['due'] + $i['ret'], 2) . '</td><td><input name="alloc[' . e($i['ref']) . ']" class="mal" data-max="' . $num2($i['due'] + $i['ret']) . '" inputmode="decimal" dir="ltr" style="width:130px"></td></tr>'; ?>
</tbody><tfoot><tr><th colspan="4">إجمالي السند</th><th class="num" id="msum">0.00</th></tr></tfoot></table></div>
<p class="acts"><button>تسجيل السند</button></p><p class="mu sm0">يُسجّل سند واحد، ويقل المتبقي على كل فاتورة بالمبلغ المقابل لها (من المستحق أولاً ثم من حجز الجودة)، والقيم السابقة تُحفظ في سجلها.</p></form>
<script>(function(){const I=[...document.querySelectorAll('.mal')],S=document.getElementById('msum'),n=v=>parseFloat(String(v||'0').replace(/,/g,''))||0,up=()=>S.textContent=I.reduce((a,x)=>a+n(x.value),0).toFixed(2);I.forEach(x=>x.oninput=up);document.getElementById('mauto').onclick=()=>{let t=n(document.getElementById('mtot').value);I.forEach(x=>{const m=n(x.dataset.max),v=Math.min(m,Math.max(0,t));x.value=v>0?v.toFixed(2):'';t=Math.round((t-v)*100)/100});up()}})();</script>
</div></details>
<?php endif; ?>
<?php else: ?>
<div class="kpis">
 <div class="kpi"><span>المطلوب (عقود وفواتير)</span><b><?= number_format($sB, 2) ?></b><small>ريال · في هذه القائمة</small></div>
 <div class="kpi ok"><span>المحصّل</span><b><?= number_format($sC, 2) ?></b><small>ريال · في هذه القائمة</small></div>
 <div class="kpi wr"><span>المتبقي</span><b><?= number_format($T['rem'], 2) ?></b><small>ريال · حتى اليوم</small></div>
 <div class="kpi dg"><span>المتأخر</span><b><?= number_format($T['late'], 2) ?></b><small>ريال</small></div>
</div>
<?php if (!empty($AG['*'])): $AGc = array_filter($AG, fn($v, $k) => $k !== '*', ARRAY_FILTER_USE_BOTH); uasort($AGc, fn($a, $b) => array_sum($b) <=> array_sum($a)); ?>
<section class="card"><h2>أعمار المتأخرات <span class="mu">من تاريخ الاستحقاق · اضغط على العميل لكشف حسابه</span></h2><div class="tbl"><table><thead><tr><th>العميل</th><?php foreach ($AGB as $lb) echo '<th>' . $lb . '</th>'; ?><th>الإجمالي</th></tr></thead><tbody>
<?php foreach ($AGc as $k => $v) { echo '<tr><td><a href="' . e($here('', ['c' => $k, 'tab' => 'all'])) . '">' . e($MF['rows'][$k]['name'] ?? '—') . '</a></td>'; foreach ($AGB as $b => $lb) echo '<td class="num">' . (!empty($v[$b]) ? number_format($v[$b], 2) : '<span class="mu">—</span>') . '</td>'; echo '<td class="num"><b class="num">' . number_format(array_sum($v), 2) . '</b></td></tr>'; } ?>
</tbody><tfoot><tr><th>الإجمالي</th><?php foreach ($AGB as $b => $lb) echo '<th class="num">' . number_format($AG['*'][$b] ?? 0, 2) . '</th>'; ?><th class="num"><?= number_format(array_sum($AG['*']), 2) ?></th></tr></tfoot></table></div></section>
<?php endif; ?>
<?php endif; ?>
<section class="card"><nav class="tabs acx"><?php $tabN['ctr'] = count($rCtr ?? []); $tabN['mail'] = count($MLc); $TBR = ['inv' => 'الفواتير', 'rcpt' => 'السندات', 'all' => 'كشف حساب']; foreach ($TABS as $k => $tb) if (($k !== 'ctr' || $R) && ($k !== 'mail' || $CL)) echo '<a href="' . e($here('', ['tab' => $k === 'inv' ? '' : $k, 'st' => ''])) . '"' . ($k === $mtab ? ' aria-current="page"' : '') . '>' . ($k === 'all' && !$R ? 'كل الحركات' : ($R && isset($TBR[$k]) ? $TBR[$k] : $tb[0])) . ' <span class="num">' . $tabN[$k] . '</span></a>'; ?></nav>
<?php if ($stList): ?><form method="get" class="acf"><?php foreach (['p' => 'money', 'c' => $mc, 't' => $mt, 'fr' => $mfr, 'to' => $mto, 's' => $ms, 'tab' => $mtab === 'inv' ? '' : $mtab] as $k => $v) if ($v !== '') echo '<input type="hidden" name="' . $k . '" value="' . e($v) . '">'; ?>
<select name="st" onchange="this.form.submit()" aria-label="الحالة"><option value="">الحالة: الكل</option><?php foreach (array_keys($stList) as $s0) echo '<option' . ($s0 === $mst ? ' selected' : '') . '>' . e($s0) . '</option>'; ?></select> <noscript><button class="btn gh sm">عرض</button></noscript></form><?php endif; ?>
<?php if ($mtab === 'mail') echo ml_table($MLc, true); elseif ($mtab === 'ctr') echo $rCtr ? $ctrTbl : '<p class="mu">لا توجد عقود مسجلة لهذا العميل.</p>'; elseif (!$TL) echo '<p class="mu">لا توجد بنود هنا بهذه الفلاتر.</p>'; else {
$stmt = $mtab === 'all' && $R; $nc = 5 + ($R ? 0 : 1) + ($stmt ? 2 : 0) + ($mtab === 'all' && !$R ? 1 : 0) + ($mtab === 'inv' && !$stmt ? 1 : 0);
// the buttons beside each row, like Qoyod's: show, pay, print, edit (each opens the same panel the number opens, at the step asked for)
$SV = ['view' => '<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>', 'pay' => '<rect x="3" y="6" width="18" height="12" rx="2"/><path d="M3 10h18M7 15h3"/>',
  'print' => '<path d="M7 9V3h10v6M7 17H4v-7h16v7h-3M7 14h10v7H7z"/>', 'edit' => '<path d="M4 20h4L19 9l-4-4L4 16zM13 7l4 4"/>'];
$SVL = ['view' => 'عرض', 'pay' => 'تسديد', 'print' => 'طباعة', 'edit' => 'تعديل'];
$acts = function ($x, $D, $no) use ($here, $SV, $SVL) {
  $ib = fn($k, $href, $blank = false) => '<a class="ib ib-' . $k . '" href="' . e($href) . '" title="' . $SVL[$k] . '" aria-label="' . $SVL[$k] . ' ' . e($no) . '"' . ($blank ? ' target="_blank" rel="noopener"' : '') . '><svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' . $SV[$k] . '</svg></a>';
  if ($x['src'] === '') return $x['u'] !== '' ? '<span class="ibs">' . $ib('view', $x['u']) . '</span>' : '';
  $o = $ib('view', $here($x['src'], ['a' => 'view']) . '#o');
  $canPay = $x['dir'] === 'bill' && ($D['rem'] ?? 0) > 0.009 && preg_match('/^(qy:inv|lg:ctr|ni):/', $x['src']) && empty($D['rec']['draft']);
  if ($canPay) $o .= $ib('pay', $here($x['src'], ['a' => 'pay']) . '#o');
  if (str_starts_with($x['src'], 'qy:')) $o .= $ib('print', $here($x['src'], ['a' => 'print']), true);
  if ($D['rec']) $o .= $ib('edit', $here($x['src'], ['a' => 'edit']) . '#o');
  return '<span class="ibs">' . $o . '</span>'; }; ?>
<div class="tbl"><table class="acc"><thead><tr><th>المرجع</th><th>التاريخ</th><?= $R ? '' : '<th>العميل</th>' ?><?= $mtab === 'all' ? '<th>النوع</th>' : '' ?><?= $stmt ? '<th>مطلوب</th><th>محصّل</th><th>الرصيد</th>' : '<th>القيمة (ريال)</th>' . ($mtab === 'inv' ? '<th>الرصيد</th>' : '') ?><th>الحالة</th><th>الخيارات</th></tr></thead><tbody>
<?php if ($stmt) echo '<tr class="opn"><td><b>رصيد أول المدة</b><span class="l2">' . ($mfr !== '' ? 'كل الحركات قبل ' . strip_tags(ard($mfr)) : 'من أول التعامل') . '</span></td><td>' . ($mfr !== '' ? ard($mfr) : '—') . '</td><td></td><td></td><td class="num"><b class="num">' . number_format($open, 2) . '</b></td><td></td><td></td></tr>';
foreach ($show as $x) { $D = $doc($x['src']); $no = $D['no'] !== '' ? $D['no'] : '—'; $isO = $mo !== '' && $x['src'] === $mo;
  $go = $x['src'] !== '' ? ($isO ? $here() : $here($x['src'])) . '#o' : $x['u'];
  $st = $stOf($x); $neg = $x['a'] < 0 ? ' dg' : '';
  echo '<tr class="' . ($isO ? 'on' : '') . '"' . ($isO ? ' id="o"' : '') . '><td><a class="dno en" href="' . e($go) . '">' . e($no) . '</a><span class="l2">' . e($x['w']) . '</span></td><td>' . ard($x['d']) . '</td>'
    . ($R ? '' : '<td>' . e($MF['rows'][$x['key']]['name'] ?? '—') . '</td>') . ($mtab === 'all' ? '<td><span class="pill plain">' . e($MT[$x['t']] ?? '') . '</span></td>' : '')
    . ($stmt ? '<td class="num">' . ($x['dir'] === 'bill' ? '<span class="num' . $neg . '">' . number_format($x['a'], 2) . '</span>' : '') . '</td><td class="num">' . ($x['dir'] === 'col' ? '<span class="num' . $neg . '">' . number_format($x['a'], 2) . '</span>' : '') . '</td><td class="num"><b class="num">' . number_format($x['bal'], 2) . '</b></td>'
      : '<td class="num"><span class="num' . $neg . '">' . number_format($x['a'], 2) . '</span></td>' . ($mtab === 'inv' ? '<td class="num">' . (isset($D['rem']) ? ($D['rem'] > 0.009 ? '<b class="num">' . number_format($D['rem'], 2) . '</b>' : '<span class="num mu">0.00</span>') : '') . '</td>' : ''))
    . '<td>' . ($st[0] !== '' ? '<span class="pill ' . $st[1] . '">' . e($st[0]) . '</span>' : '') . '</td><td>' . $acts($x, $D, $no) . '</td></tr>';
  if ($isO) echo '<tr class="acp"><td colspan="' . $nc . '"><div class="acw"><b>' . e($MT[$x['t']] ?? '') . ' <span class="en">' . e($no) . '</span></b> <span class="mu">' . e($MF['rows'][$x['key']]['name'] ?? '') . '</span> <a class="btn gh sm" href="' . e($here()) . '">إغلاق</a><div class="acr">' . $panel($x) . '</div></div></td></tr>';
} ?>
</tbody></table></div>
<p class="acfoot">يتم عرض <?= count($show) ?> <?= $mtab === 'inv' ? 'فاتورة وعقد' : ($mtab === 'crn' ? 'إشعار ومرتجع' : ($mtab === 'rcpt' ? 'سند وتحصيل' : 'حركة')) ?><?= count($TL) > count($show) ? ' من ' . count($TL) . ' (اختر عميلاً أو فترة لعرض الباقي)' : '' ?><?= $stmt ? ' · الرصيد الختامي: ' . number_format($open + $sB - $sC, 2) . ' ريال' : '' ?></p><?php } ?>
<p class="mu" style="font-size:13px;margin:10px 0 0">الإشعار الدائن يقلل المطلوب، والاسترداد يقلل المحصّل. المتبقي والمتأخر محسوبان كما في «الملخص المالي».</p></section>
</main>
<style>.acc .dno{font-weight:700;color:var(--bl,#2B4A73);text-decoration:underline;text-underline-offset:3px}.acc .l2{display:block;font-size:12px;color:var(--mu);margin-top:2px;max-width:340px}.acc tr.on td{background:var(--chip)}
.acc .ibs{display:inline-grid;grid-template-columns:repeat(2,34px);gap:6px}.acc .ib{display:inline-flex;align-items:center;justify-content:center;width:34px;height:32px;border:1px solid var(--line,#e5e7eb);border-radius:8px;color:var(--ink2);background:#fff}.acc .ib:hover{color:var(--ink);border-color:var(--ink2)}.acc .ib-pay{color:#0f7a4a}
.acc .eye{display:inline-flex;align-items:center;justify-content:center;width:36px;height:34px;border:1px solid var(--line,#e5e7eb);border-radius:8px;color:var(--ink2);background:#fff}.acc .eye:hover{color:var(--ink);border-color:var(--ink2)}
.acc tr.acp>td{background:var(--chip);padding:12px 14px}.acw .acr{display:flex;flex-direction:column;align-items:flex-start;gap:10px;margin-top:10px}.acs{display:flex;flex-wrap:wrap;gap:8px 18px;font-size:14px}.acs b{margin-inline-start:4px}
details.ac{width:100%}details.ac>summary{list-style:none;display:inline-flex}details.ac>summary::-webkit-details-marker{display:none}details.ac .acb{background:#fff;border:1px solid var(--line,#e5e7eb);border-radius:12px;padding:12px;margin-top:8px}
.acb .acts{margin:10px 0 0}.acb .sm0{font-size:12.5px;margin:6px 0 0}.ach{margin:0;padding-inline-start:18px;font-size:13px}.mvb,.ac[open] > .mvb{border:2px solid #d97706!important;color:#b45309!important;background:#fff7ed!important;font-weight:600}html[data-theme=dark] .mvb{background:#3b2a12!important;color:#fbbf24!important;border-color:#f59e0b!important}.mvl{display:flex;flex-direction:column;gap:4px;max-height:220px;overflow:auto;border:1px solid var(--ln);border-radius:10px;padding:8px 10px}.mvl .ck{display:flex;gap:6px;align-items:baseline;flex-wrap:wrap;font-size:13px}.mvl .ck input{width:auto}
.acl{padding:0;overflow:hidden}.acl .ach2{background:#13263f;color:#fff;margin:0;padding:14px 18px;font-size:17px}.acg{display:grid;grid-template-columns:repeat(auto-fit,minmax(280px,1fr));gap:0 28px;padding:12px 18px}
.acg dl{display:grid;grid-template-columns:130px 1fr;margin:0}.acg dt,.acg dd{margin:0;padding:8px 0;border-bottom:1px solid var(--line,#eef0f3);font-size:14px}.acg dt{color:var(--mu)}
.kpis.k5{grid-template-columns:repeat(auto-fit,minmax(170px,1fr))}.acx{margin-bottom:12px}.acf{margin:0 0 10px}.acf select{min-width:180px}.acfoot{background:var(--chip);margin:0;padding:10px 14px;border-radius:0 0 10px 10px;font-size:13px}.acc tr.opn td{background:#f6f8fb}.kpis.k4{grid-template-columns:repeat(auto-fit,minmax(170px,1fr))}.agk{margin:0}.acm{padding:14px 18px}.acm>summary{margin:0}
@media print{.side,.noprint,form.hm-f,.acx,.acf,.eye,.ibs,tr.acp,.msg{display:none!important}.acc tr.on td{background:none}.card{box-shadow:none;break-inside:avoid}body{background:#fff}}</style>
