<?php
// Client view of an issued contract: print it, stamp and sign it, upload the signed copy (locked to version and file fingerprint).
require __DIR__ . '/../api/config.php';
require __DIR__ . '/../api/quote-lib.php';
require __DIR__ . '/../api/files-lib.php';
require __DIR__ . '/../api/fleet-lib.php'; require __DIR__ . '/../api/docs-lib.php'; require __DIR__ . '/../api/docs-render.php';
header('X-Robots-Tag: noindex, nofollow'); header('Cache-Control: no-store'); header('X-Frame-Options: DENY');
$cid = preg_replace('/[^a-f0-9]/', '', $_GET['id'] ?? ''); $cs = sd_contracts(); $c = $cs[$cid] ?? null;
if (!$c || !hash_equals(sigma_quote_key('c:' . $cid), (string)($_GET['k'] ?? '')) || $c['state'] === 'void') { http_response_code(404); readfile(__DIR__ . '/../404.html'); exit; }
$tok = sd_tok('c:' . $cid . ':' . $c['hash']); $note = ''; $bad = false; $vl = in_array($_GET['l'] ?? '', ['ar', 'en'], true) ? $_GET['l'] : ($c['lang'] === 'en' ? 'en' : 'ar'); $en = $vl === 'en'; // Arabic and English are separate versions
// a contract issued with the client's official e-mail is approved from the link sent to it (Ahmed, 21 Dec 2026); the signed upload stays possible
$cEm = (string)($c['req']['email'] ?? ''); $cMok = $cEm !== '' && hash_equals(sd_mtok('c:' . $cid . ':' . $c['hash'], $cEm), (string)($_GET['m'] ?? ''));
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['a'] ?? '') === 'eok') {
  $name = sigma_clean($_POST['name'] ?? '', 80);
  if (!hash_equals($tok, (string)($_POST['t'] ?? '')) || !sd_same_origin()) { $note = $en ? 'This page is out of date. Reload it and try again.' : 'الصفحة قديمة. حدّثها وحاول مرة أخرى.'; $bad = true; }
  elseif (!sd_rate('cok', 10)) { $note = $en ? 'Too many attempts. Try again later.' : 'محاولات كثيرة. حاول لاحقاً.'; $bad = true; }
  elseif (!$cMok) { $note = $en ? 'Approval is made only from the link we sent to your official e-mail.' : 'تتم الموافقة على العقد من الرابط الذي وصلكم على الإيميل الرسمي فقط.'; $bad = true; }
  elseif (!in_array($c['state'], ['issued', 'rejected'], true)) { $note = $c['state'] === 'active' ? ($en ? 'This contract is already approved.' : 'هذا العقد معتمد بالفعل.') : ($en ? 'This contract is not awaiting approval.' : 'هذا العقد ليس بانتظار الموافقة.'); $bad = true; }
  elseif (mb_strlen($name) < 3 || empty($_POST['ok'])) { $note = $en ? 'Write the approver\'s name and tick the approval box.' : 'اكتب اسم المعتمد وعلّم على خانة الموافقة.'; $bad = true; }
  else {
    $all = sd_contracts(); $c = $all[$cid];
    $c['eacc'] = ['name' => $name, 'role' => sigma_clean($_POST['role'] ?? '', 60), 'email' => $cEm, 'at' => date('c'), 'hash' => $c['hash'], 'ip' => substr(hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . sigma_secret()), 0, 16)];
    $c['state'] = 'active'; $c['active_at'] = date('c'); $all[$cid] = $c; sigma_json_put('contracts.json', $all);
    if (!in_array(sigma_status_of($c['qid']), ['تم التسليم', 'تم التحصيل'], true)) sigma_status_set($c['qid'], 'وافق العميل', $c['T']['total'], 'العميل: ' . $name, 'موافقة على العقد ' . $c['no'] . ' من الإيميل الرسمي');
    sigma_append('audit.jsonl', ['at' => date('c'), 'uid' => 'client', 'who' => 'العميل: ' . $name, 'act' => 'موافقة العميل على العقد من الإيميل الرسمي', 'target' => $c['no'], 'detail' => $cEm, 'ip' => '']);
    $note = $en ? 'Thank you. Your approval of the contract is recorded, and the contract is now in force.' : 'شكراً لك. سُجلت موافقتكم على العقد، والعقد ساري من الآن.';
  }
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $name = sigma_clean($_POST['name'] ?? '', 80);
  if (!hash_equals($tok, (string)($_POST['t'] ?? '')) || !sd_same_origin()) { $note = $en ? 'This page is out of date. Reload it and try again.' : 'الصفحة قديمة. حدّثها وحاول مرة أخرى.'; $bad = true; }
  elseif (!sd_rate('cup', 10)) { $note = $en ? 'Too many attempts. Try again later.' : 'محاولات كثيرة. حاول لاحقاً.'; $bad = true; }
  elseif (!in_array($c['state'], ['issued', 'rejected'], true)) { $note = $c['state'] === 'active' ? ($en ? 'This contract is already approved.' : 'هذا العقد معتمد بالفعل.') : ($en ? 'The signed copy is locked and under review. Replacing it needs an official request.' : 'النسخة الموقعة مقفلة وقيد المراجعة، واستبدالها يحتاج طلباً رسمياً.'); $bad = true; }
  elseif (mb_strlen($name) < 3 || empty($_POST['ok'])) { $note = $en ? 'Write the signatory\'s name and tick the confirmation box.' : 'اكتب اسم الموقّع وعلّم على خانة التأكيد.'; $bad = true; }
  else {
    $up = $_FILES['f'] ?? null; $ext = strtolower(pathinfo($up['name'] ?? '', PATHINFO_EXTENSION));
    $saved = in_array($ext, ['pdf', 'jpg', 'jpeg', 'png'], true) ? files_save($up) : ($en ? 'Upload the signed contract as PDF or a photo (JPG or PNG).' : 'ارفع العقد الموقع بصيغة PDF أو صورة JPG أو PNG.');
    if (is_string($saved)) { $note = $saved; $bad = true; }
    else {
      $sha = hash_file('sha256', files_path($saved['n'])); $c = sd_contracts()[$cid]; // reload, then lock
      if (!in_array($c['state'], ['issued', 'rejected'], true)) { files_delete($saved['n']); $note = $en ? 'A signed copy was already received.' : 'استلمنا نسخة موقعة بالفعل.'; $bad = true; }
      else {
        $c['uploads'][] = $saved + ['sha' => $sha, 'name' => $name, 'role' => sigma_clean($_POST['role'] ?? '', 60), 'ver' => $c['hash'], 'ip' => substr(hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . sigma_secret()), 0, 16), 'otp' => 'pending-provider'];
        $c['state'] = 'uploaded'; $all = sd_contracts(); $all[$cid] = $c; sigma_json_put('contracts.json', $all);
        sigma_append('audit.jsonl', ['at' => date('c'), 'uid' => 'client', 'who' => 'العميل: ' . $name, 'act' => 'رفع العقد الموقع والمختوم', 'target' => $c['no'], 'detail' => 'بصمة الملف ' . substr($sha, 0, 12), 'ip' => '']);
        $note = $en ? 'Thank you. We received the signed copy (fingerprint ' . substr($sha, 0, 12) . '). Sigma will review it and confirm.' : 'شكراً لك. استلمنا النسخة الموقعة (بصمة ' . substr($sha, 0, 12) . ')، وسجما ستراجعها وتؤكد لك.';
      }
    }
  }
}
$last = $c['uploads'] ? end($c['uploads']) : null;
?><!DOCTYPE html>
<html lang="<?= $en ? 'en' : 'ar' ?>" dir="<?= $en ? 'ltr' : 'rtl' ?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow">
<title><?= $en ? 'Contract ' : 'عقد ' ?><?= e($c['no']) ?> | <?= $en ? 'Sigma' : 'سجما' ?></title>
<link href="https://fonts.googleapis.com/css2?family=Readex+Pro:wght@300;400;500;600;700&family=Montserrat:wght@500;600&display=swap" rel="stylesheet">
<style><?= sd_css() ?></style></head><body>
<div class="bar"><?= sd_lang_switch($vl) ?><a class="wa" href="https://wa.me/966507080207?text=<?= rawurlencode(($en ? 'About contract No. ' : 'بخصوص العقد رقم ') . $c['no']) ?>" target="_blank" rel="noopener"><?= $en ? 'WhatsApp us' : 'تواصل على واتساب' ?></a><button onclick="print()"><?= $en ? 'Download PDF / Print' : 'تنزيل PDF / طباعة' ?></button><?php if (in_array($c['state'], ['issued', 'rejected'], true)): ?><a class="ok" href="#up"><?= $en ? 'Upload the signed copy' : 'رفع النسخة الموقعة' ?></a><?php endif; ?></div>
<?php if ($note) echo '<p class="note' . ($bad ? ' e' : '') . '" role="status">' . e($note) . '</p>'; ?>
<p class="note noprint" style="background:#fff;color:var(--tx);border:1px solid var(--ln)"><?= $en ? 'Status' : 'الحالة' ?>: <b style="color:var(--ink)"><?= e(SD_C_ST[$c['state']][0]) ?></b><?php if ($c['state'] === 'rejected' && $last && !empty($last['review']['reason'])) echo '<br>' . ($en ? 'Reason: ' : 'سبب رفض النسخة السابقة: ') . e($last['review']['reason']); ?></p>
<?= sd_render_contract($c, $vl) ?>
<?php if (in_array($c['state'], ['issued', 'rejected'], true) && $cEm !== ''): ?><?php if ($cMok): ?><form class="box" id="eok" method="post"><h3><?= $en ? 'Approve the contract' : 'الموافقة على العقد' ?></h3>
<p style="margin:0;color:var(--tx);font-size:13px"><?= $en ? 'Approving from this link is recorded against your official e-mail ' . e($cEm) . ' and puts the contract in force.' : 'الموافقة من هذا الرابط تُسجّل على إيميلكم الرسمي ' . e($cEm) . '، ويبقى العقد سارياً.' ?></p>
<input type="hidden" name="a" value="eok"><input type="hidden" name="t" value="<?= $tok ?>">
<label><?= $en ? 'Approver\'s full name' : 'اسم المعتمد كاملاً' ?><input name="name" required maxlength="80"></label>
<label><?= $en ? 'Title (optional)' : 'الصفة (اختياري)' ?><input name="role" maxlength="60"></label>
<label style="display:flex;gap:8px;align-items:flex-start"><input type="checkbox" name="ok" value="1" required style="width:auto;margin-top:4px"><span><?= $en ? 'On behalf of our company, I approve contract No. ' . e($c['no']) . ' with its items, prices and terms.' : 'أوافق نيابة عن شركتنا على العقد رقم ' . e($c['no']) . ' ببنوده وأسعاره وشروطه.' ?></span></label>
<button><?= $en ? 'Approve the contract' : 'الموافقة على العقد' ?></button></form>
<?php else: ?><p class="note noprint" style="background:#fff;color:var(--tx);border:1px solid var(--ln)"><?= $en ? 'Approval is made from the link we sent to your official e-mail ' . e(sd_mask($cEm)) . '. You can also upload a stamped and signed copy below.' : 'تتم الموافقة على العقد من الرابط الذي وصلكم على الإيميل الرسمي ' . e(sd_mask($cEm)) . '. ويمكنكم أيضاً رفع نسخة مختومة وموقعة أدناه.' ?></p><?php endif; endif; ?>
<?php if (in_array($c['state'], ['issued', 'rejected'], true) && $cEm === ''): ?><p class="note noprint" style="background:#fff;color:var(--tx);border:1px solid var(--ln)"><?= $en ? 'Approval of this contract is made from the link we send to your official e-mail. If it has not arrived, contact us.' : 'تتم الموافقة على العقد من الرابط الذي يصلكم على الإيميل الرسمي. إذا لم يصلكم، تواصلوا معنا.' ?></p><?php endif; ?>
<?php if (in_array($c['state'], ['issued', 'rejected'], true)): ?><form class="box" id="up" method="post" enctype="multipart/form-data"><h3><?= $en ? 'Upload the stamped and signed contract' : 'رفع العقد بعد الختم والتوقيع' ?></h3>
<p style="margin:0;color:var(--tx);font-size:13px"><?= $en ? 'Print the contract, stamp and sign it, then upload a PDF or a clear photo. Once uploaded, the copy is locked to this version and its file fingerprint.' : 'اطبع العقد واختمه ووقّعه، ثم ارفعه PDF أو صورة واضحة. بعد الرفع تُقفل النسخة على هذا الإصدار وبصمة الملف.' ?></p>
<input type="hidden" name="t" value="<?= $tok ?>">
<label><?= $en ? 'Signatory\'s full name' : 'اسم الموقّع كاملاً' ?><input name="name" required maxlength="80"></label>
<label><?= $en ? 'Title (optional)' : 'الصفة (اختياري)' ?><input name="role" maxlength="60"></label>
<label><?= $en ? 'Signed contract (PDF, JPG or PNG, up to 15 MB)' : 'العقد الموقع (PDF أو JPG أو PNG حتى 15 ميجابايت)' ?><input type="file" name="f" accept="application/pdf,image/jpeg,image/png" required></label>
<label style="display:flex;gap:8px;align-items:flex-start"><input type="checkbox" name="ok" value="1" required style="width:auto;margin-top:4px"><span><?= $en ? 'This is contract No. ' . e($c['no']) . ' stamped and signed by our company.' : 'هذا هو العقد رقم ' . e($c['no']) . ' مختوماً وموقعاً من شركتنا.' ?></span></label>
<button><?= $en ? 'Upload' : 'رفع العقد' ?></button></form><?php endif; ?>
<?php require_once __DIR__ . '/../api/inv-lib.php'; require_once __DIR__ . '/../api/portal-lib.php'; if (pt_on($c)): ?><section class="box" id="acct"><h3><?= $en ? 'Your account page' : 'صفحة حسابكم' ?></h3><div style="display:flex;gap:16px;align-items:center;flex-wrap:wrap"><div data-qr="<?= e(pt_url($c)) ?>"></div><p style="margin:0;color:var(--tx);flex:1;min-width:220px"><?= $en ? 'Scan this code to see your statement, payment dates and any overdue amounts. You sign in with a code sent to your official e-mail.' : 'امسحوا الرمز لعرض كشف الحساب ومواعيد الدفعات وأي متأخرات. الدخول برمز يصل إلى إيميلكم الرسمي.' ?></p></div></section><?php endif; ?>
<?= sd_qr_js() ?>
</body></html>
