<?php
require_once __DIR__ . '/../../api/banks-lib.php';
if (!defined('SIGMA_DATA')) exit;
$eq = fl_eq(); $dr = fl_drivers(); $docs = fl_docs(); $ro = sg_previewing(); $cEd = can('docs', 'edit') && !$ro; $cDel = can('docs', 'delete') && !$ro;
uasort($eq, fn($a, $b) => strcmp($a['code'], $b['code'])); uasort($dr, fn($a, $b) => strcmp($a['code'], $b['code']));
[$ot, $oid] = array_pad(explode(':', (string)($_GET['o'] ?? ''), 2), 2, ''); $oid = preg_replace('/[^a-f0-9]/', '', $oid);
$fst = $_GET['st'] ?? '';
$owners = []; foreach ($eq as $e) $owners[] = ['eq', $e, fl_doc_kinds('eq', $e)]; foreach ($dr as $d) $owners[] = ['drv', $d, FL_DOCS_DRV];
if ($ot && $oid) $owners = array_filter($owners, fn($o) => $o[0] === $ot && $o[1]['id'] === $oid);
$al = fl_alerts(); $nExp = count(array_filter($al, fn($a) => $a['st'] === 'expired')); $nSoon = count($al) - $nExp;
?>
<header class="top"><div class="tt"><h1>الوثائق الرسمية</h1><p>لكل معدة ولكل سائق أوراقه بتواريخها. يبدأ التنبيه قبل الانتهاء بـ <?= FL_SOON ?> يوماً. تغيير الزيت والفلاتر صار بقراءة العداد في <a href="?p=meter">العدادات وتغيير الزيت</a>، والفحص الدوري للوايت والتنكر فقط.</p></div></header>
<main class="body">
<?php if ($msg) echo '<p class="msg' . (preg_match('/^(حُ|سُ|رُ|أُ|فُ|تم|أضيف|تمت)/u', $msg) ? '' : ' e') . '">' . e($msg) . '</p>'; ?>
<div class="kpis" style="margin-bottom:16px"><div class="kpi"><span>منتهية</span><b><?= $nExp ?></b></div><div class="kpi"><span>تنتهي خلال <?= FL_SOON ?> يوماً</span><b><?= $nSoon ?></b></div><div class="kpi"><span>معدات</span><b><?= count($eq) ?></b></div><div class="kpi"><span>سائقون</span><b><?= count($dr) ?></b></div></div>
<form method="get" class="bar" style="margin-bottom:14px"><input type="hidden" name="p" value="docs"><select name="o"><option value="">كل المعدات والسائقين</option>
<?php foreach ($eq as $e) echo '<option value="eq:' . e($e['id']) . '"' . ($ot === 'eq' && $oid === $e['id'] ? ' selected' : '') . '>' . e(fl_no($e) . ' · ' . $e['name']) . '</option>'; foreach ($dr as $d) echo '<option value="drv:' . e($d['id']) . '"' . ($ot === 'drv' && $oid === $d['id'] ? ' selected' : '') . '>' . e($d['code'] . ' · ' . $d['name']) . '</option>'; ?></select>
<select name="st"><option value="">كل الحالات</option><?php foreach (FL_DOC_ST as $k => [$l]) echo '<option value="' . $k . '"' . ($fst === $k ? ' selected' : '') . '>' . $l . '</option>'; ?></select><button class="btn gh sm">عرض</button></form>
<?php if (!$owners) echo '<section class="card"><p class="empty">' . ($eq || $dr ? 'لا شيء بهذا الاختيار.' : 'أضف المعدات والسائقين أولاً، وستظهر أوراق كل واحد هنا تلقائياً.') . '</p></section>';
foreach ($owners as [$typ, $o, $kinds]):
  $rows = []; foreach ($kinds as $k => $l) { $d = fl_doc_of($docs, $typ, $o['id'], $k); $s = fl_doc_state($d); if (!$fst || $fst === $s) $rows[$k] = [$l, $d, $s]; }
  if (!$rows) continue; ?>
<section class="card" data-owner="<?= $typ . ':' . e($o['id']) ?>"><h2><?= e(fl_no($o) . ' · ' . $o['name']) ?> <span class="mu" style="font-size:13px;font-weight:400"><?= $typ === 'eq' ? e((FL_KINDS[$o['kind']] ?? 'أخرى') . ' · هيكل ' . $o['chassis']) : 'سائق' ?></span></h2>
<div class="tbl"><table><thead><tr><th>الورقة</th><th>الرقم</th><th>تنتهي / الموعد</th><th>الحالة</th><th>الملف</th><?php if ($cEd) echo '<th>تحديث</th>'; ?></tr></thead><tbody>
<?php foreach ($rows as $k => [$l, $d, $s]): [$sl, $sc] = FL_DOC_ST[$s]; if (in_array($k, FL_DOCS_OPT, true)) [$sl, $sc] = $d ? ['مسجّل', 'ok'] : ['غير مسجّل', '']; ?>
<tr><td><b><?= e($l) ?></b></td><td class="en"><?= $k === 'bank' && $d ? '<b>' . e($d['bank'] ?? '') . '</b>' . (($d['iban'] ?? '') !== '' ? '<br><span dir="ltr">' . e($d['iban']) . '</span>' : '') . (($d['acct_no'] ?? '') !== '' ? '<br>رقم الحساب <span dir="ltr">' . e($d['acct_no']) . '</span>' : '') : e($d['no'] ?? '') ?></td><td class="en"><?= e($d['exp'] ?? '') ?></td><td><span class="pill <?= $sc ?: 'plain' ?>"><?= $sl ?></span></td>
<td><?= !empty($d['file']) ? '<a href="?file=doc&id=' . e($d['id']) . '">تنزيل</a>' . (!empty($d['hist']) ? ' <span class="mu">(' . count($d['hist']) . ' سابقة)</span>' : '') : '<span class="mu">—</span>' ?></td>
<?php if ($cEd): ?><td><details><summary class="btn gh sm"><?= $d ? 'تحديث' : 'إضافة' ?></summary><form method="post" enctype="multipart/form-data" class="bar" style="margin-top:6px;flex-wrap:wrap"><?= $hid('doc_save') ?><input type="hidden" name="owner" value="<?= $typ ?>"><input type="hidden" name="oid" value="<?= e($o['id']) ?>"><input type="hidden" name="kind" value="<?= $k ?>">
<?php if ($k === 'bank'): ?><?= bank_select('bank', $d['bank'] ?? '', true) ?><input name="iban" dir="ltr" maxlength="40" placeholder="الآيبان SA0000000000000000000000" value="<?= e($d['iban'] ?? '') ?>"><input name="acct_no" dir="ltr" inputmode="numeric" maxlength="30" placeholder="رقم الحساب" value="<?= e($d['acct_no'] ?? '') ?>">
<?php else: ?><input name="no" placeholder="الرقم (اختياري)" value="<?= e($d['no'] ?? '') ?>" maxlength="40"><input type="date" name="exp" value="<?= e($d['exp'] ?? '') ?>"<?= in_array($k, FL_DOCS_NOEXP, true) ? '' : ' required' ?>><?php endif; ?><input type="file" name="file" accept=".pdf,.jpg,.jpeg,.png"><button class="btn sm">حفظ</button></form>
<?php if ($d && $cDel) echo '<form method="post" style="margin-top:4px">' . $hid('doc_del') . '<input type="hidden" name="id" value="' . e($d['id']) . '"><button class="btn gh sm dg">حذف السجل</button></form>'; ?></details></td><?php endif; ?></tr>
<?php endforeach; ?></tbody></table></div></section>
<?php endforeach; ?>
</main>
