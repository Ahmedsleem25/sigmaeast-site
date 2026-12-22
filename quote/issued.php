<?php
// Client view of the latest issued quote version: accept it, or send an official change request. Included from quote/index.php.
if (!defined('SIGMA_DATA')) exit;
$ver = sd_latest($id); $st = sd_state($id); $no = $ver['req']['no']; $l = in_array($_GET['l'] ?? '', ['ar', 'en'], true) ? $_GET['l'] : ($ver['lang'] ?? 'ar'); $en = $l === 'en';
$tok = sd_tok('q:' . $id . ':' . $ver['v']); $note = ''; $bad = false;
$qs = sd_quote_status($id)[0];
// a version issued with the client's official e-mail is approved only from the link sent to it, with the company papers (Ahmed, 21 Dec 2026)
require_once __DIR__ . '/../api/files-lib.php';
$qEm = (string)($ver['req']['email'] ?? ''); $qMail = $qEm !== ''; $qMok = $qMail && hash_equals(sd_mtok('q:' . $id . ':' . $ver['v'], $qEm), (string)($_GET['m'] ?? ''));
const Q_DOCS = ['cr' => ['السجل التجاري', 'Commercial register'], 'na' => ['العنوان الوطني', 'National address'], 'vat' => ['شهادة ضريبة القيمة المضافة', 'VAT registration certificate']];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  if (!$_POST && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) $_POST['a'] = 'big'; // the upload was larger than the server accepts
  $a = $_POST['a'] ?? ''; $name = sigma_clean($_POST['name'] ?? '', 80);
  if ($a === 'big') { $note = $en ? 'The file is too large. Upload a file up to 8 MB.' : 'الملف أكبر من المسموح (8 ميجابايت).'; $bad = true; }
  elseif (!hash_equals($tok, (string)($_POST['t'] ?? '')) || !sd_same_origin() || (int)($_POST['v'] ?? 0) !== $ver['v']) { $note = $en ? 'This page is out of date. Reload it and try again.' : 'الصفحة قديمة. حدّثها وحاول مرة أخرى.'; $bad = true; }
  elseif (!sd_rate('qact', 20)) { $note = $en ? 'Too many attempts. Try again later.' : 'محاولات كثيرة. حاول لاحقاً.'; $bad = true; }
  elseif ($a === 'accept') {
    if ($qs === 'accepted') { $note = $en ? 'This quotation is already approved.' : 'هذا العرض معتمد بالفعل.'; }
    elseif ($qs === 'expired') { $note = $en ? 'This quotation has expired. Send a change request to get an updated one.' : 'انتهت صلاحية العرض. أرسل طلب تعديل لتحصل على عرض محدّث.'; $bad = true; }
    elseif ($qs === 'change') { $note = $en ? 'Your change request is under review. We will send an updated version.' : 'طلب التعديل قيد المراجعة، وسنرسل لك نسخة محدثة.'; $bad = true; }
    elseif ($qMail && !$qMok) { $note = $en ? 'Approval is made only from the link we sent to your official e-mail ' . sd_mask($qEm) . '.' : 'تتم الموافقة على العرض من الرابط الذي وصلكم على الإيميل الرسمي ' . sd_mask($qEm) . ' فقط.'; $bad = true; }
    elseif (mb_strlen($name) < 3 || empty($_POST['ok'])) { $note = $en ? 'Write the approver\'s name and tick the approval box.' : 'اكتب اسم المعتمد وعلّم على خانة الموافقة.'; $bad = true; }
    else {
      $qDocs = []; $dErr = '';
      if ($qMail) foreach (Q_DOCS as $dk => $dl) { // the three company papers, each a PDF or photo up to 8 MB, kept private on the server
        $up = $_FILES['d'] ?? null; $one = $up ? ['name' => $up['name'][$dk] ?? '', 'type' => $up['type'][$dk] ?? '', 'tmp_name' => $up['tmp_name'][$dk] ?? '', 'error' => $up['error'][$dk] ?? 4, 'size' => $up['size'][$dk] ?? 0] : null;
        $ext = strtolower(pathinfo($one['name'] ?? '', PATHINFO_EXTENSION));
        if (!$one || $one['error'] === 4) { $dErr = $en ? 'Upload the ' . strtolower($dl[1]) . '.' : 'ارفع ' . $dl[0] . '.'; break; }
        if (!in_array($ext, ['pdf', 'jpg', 'jpeg', 'png'], true) || $one['size'] > 8 * 1048576) { $dErr = $en ? $dl[1] . ': upload a PDF or a photo (JPG or PNG) up to 8 MB.' : $dl[0] . ': ارفعه PDF أو صورة JPG أو PNG حتى 8 ميجابايت.'; break; }
        $sv = files_save($one); if (is_string($sv)) { $dErr = $dl[0] . ': ' . $sv; break; }
        $qDocs[$dk] = $sv + ['sha' => hash_file('sha256', files_path($sv['n']))];
      }
      if ($dErr !== '') { foreach ($qDocs as $f) files_delete($f['n']); $note = $dErr; $bad = true; }
      else {
      $st['accepted'] = ['v' => $ver['v'], 'at' => date('c'), 'name' => $name, 'role' => sigma_clean($_POST['role'] ?? '', 60), 'ip' => substr(hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . sigma_secret()), 0, 16), 'hash' => $ver['hash']]
        + ($qMail ? ['email' => $qEm, 'via' => 'email', 'docs' => $qDocs] : []);
      sd_state_put($id, $st);
      sigma_status_set($id, 'وافق العميل', $ver['T']['total'], 'موافقة العميل', 'نسخة ' . $ver['v'] . ' · ' . $name);
      sigma_append('audit.jsonl', ['at' => date('c'), 'uid' => 'client', 'who' => 'العميل: ' . $name, 'act' => 'موافقة العميل على عرض السعر', 'target' => $no, 'detail' => 'نسخة ' . $ver['v'] . ' · الإجمالي ' . qs_money($ver['T']['total']), 'ip' => $st['accepted']['ip']]);
      $note = $en ? 'Thank you. Your approval is recorded. Sigma will confirm the booking and send the contract.' : 'شكراً لك. سُجلت موافقتك، وسجما ستؤكد الحجز وترسل لك العقد.';
      }
    }
  } elseif ($a === 'cr') {
    require_once __DIR__ . '/../api/cr-lib.php'; $cd = cr_get($id);
    if (($cd['state'] ?? '') === 'approved') { $note = $en ? 'Your commercial register is already approved.' : 'سجلك التجاري معتمد بالفعل.'; }
    elseif (!sd_rate('qcr-' . $id, 5, 86400)) { $note = $en ? 'You have uploaded several files today. We will review them.' : 'رفعت عدة ملفات اليوم، وسنراجعها.'; $bad = true; }
    else {
      $r = cr_save_upload($id, $_FILES['file'] ?? null, 'client');
      if (!is_array($r)) { $note = $en ? 'The file was not uploaded. Upload a PDF or an image (JPG or PNG) up to 8 MB.' : $r; $bad = true; }
      else {
        sigma_append('audit.jsonl', ['at' => date('c'), 'uid' => 'client', 'who' => 'العميل', 'act' => 'رفع العميل السجل التجاري', 'target' => $no, 'detail' => $r['file']['o'], 'ip' => '']);
        $note = $en ? 'Thank you. We received your commercial register and will take your company details from it, so there is no need to type them.' : 'شكراً لك. استلمنا السجل التجاري، وسنأخذ بيانات شركتك منه، فلا تحتاج لكتابتها.';
      }
    }
  } elseif ($a === 'change') {
    $txt = sigma_clean($_POST['text'] ?? '', 1500);
    if ($qs === 'accepted') { $note = $en ? 'This quotation is already approved. Changes after approval go through an official request to Sigma.' : 'العرض معتمد بالفعل. أي تعديل بعد الاعتماد يكون بطلب رسمي لسجما.'; $bad = true; }
    elseif (mb_strlen($name) < 3 || mb_strlen($txt) < 10) { $note = $en ? 'Write your name and describe the change you need.' : 'اكتب اسمك ووضّح التعديل المطلوب.'; $bad = true; }
    elseif (!sd_rate('qchg-' . $id, 5, 86400)) { $note = $en ? 'You have sent several requests today. We will get back to you.' : 'أرسلت عدة طلبات اليوم، وسنرد عليك.'; $bad = true; }
    else {
      $st['changes'][] = ['id' => bin2hex(random_bytes(4)), 'at' => date('c'), 'v' => $ver['v'], 'name' => $name, 'text' => $txt, 'state' => 'open'];
      sd_state_put($id, $st); sigma_status_set($id, 'طلب تعديل', null, 'العميل: ' . $name, 'طلب تعديل رسمي على النسخة ' . $ver['v']);
      sigma_append('audit.jsonl', ['at' => date('c'), 'uid' => 'client', 'who' => 'العميل: ' . $name, 'act' => 'طلب تعديل رسمي على عرض السعر', 'target' => $no, 'detail' => mb_substr($txt, 0, 200), 'ip' => '']);
      $note = $en ? 'Your official change request is recorded. We will review it and send an updated version.' : 'سُجل طلب التعديل الرسمي، وسنراجعه ونرسل لك نسخة محدثة.';
    }
  }
  $st = sd_state($id); $qs = sd_quote_status($id)[0];
}
[$qk, $ql] = sd_quote_status($id);
$QS_EN = ['accepted' => 'Approved by the client', 'change' => 'Change request under review', 'expired' => 'Expired', 'issued' => 'Issued, awaiting the client\'s reply'];
?><!DOCTYPE html>
<html lang="<?= $l ?>" dir="<?= $en ? 'ltr' : 'rtl' ?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow">
<title><?= $en ? 'Quotation ' : 'عرض سعر ' ?><?= e($no) ?> | <?= $en ? 'Sigma' : 'سجما' ?></title>
<link href="https://fonts.googleapis.com/css2?family=Readex+Pro:wght@300;400;500;600;700&family=Montserrat:wght@500;600&display=swap" rel="stylesheet">
<style><?= sd_css() ?></style></head><body>
<div class="bar"><?= sd_lang_switch($l) ?><a class="wa" href="https://wa.me/966507080207?text=<?= rawurlencode(($en ? 'About quotation No. ' : 'بخصوص عرض السعر رقم ') . $no) ?>" target="_blank" rel="noopener"><?= $en ? 'WhatsApp us' : 'تواصل على واتساب' ?></a><button onclick="print()"><?= $en ? 'Save PDF / Print' : 'حفظ PDF / طباعة' ?></button>
<?php if ($qk === 'issued'): ?><a class="ok" href="#accept"><?= $en ? 'Approve the quotation' : 'قبول العرض' ?></a><?php endif; ?><?php if ($qk !== 'accepted'): ?><a class="gh" href="#change"><?= $en ? 'Request an official change' : 'طلب تعديل رسمي' ?></a><?php endif; ?></div>
<?php if ($note) echo '<p class="note' . ($bad ? ' e' : '') . '" role="status">' . e($note) . '</p>'; ?>
<p class="note noprint" style="background:#fff;color:var(--tx);border:1px solid var(--ln)"><?= $en ? 'Status' : 'الحالة' ?>: <b style="color:var(--ink)"><?= e($en ? $QS_EN[$qk] ?? $ql : $ql) ?></b><?php foreach ($st['changes'] as $c) if ($c['state'] !== 'open' && !empty($c['reply'])) echo '<br>' . ($en ? 'Reply to your change request: ' : 'رد سجما على طلب التعديل: ') . e($c['reply']); ?></p>
<?= sd_render_quote($ver, $st, $l) ?>
<?php if ($qk === 'issued' && $qMail && !$qMok): ?><section class="box noprint" id="accept"><h3><?= $en ? 'Approve this quotation' : 'اعتماد عرض السعر' ?></h3><p style="margin:0;color:var(--tx)"><?= $en ? 'Approval is made only from the link we sent to your official e-mail ' . e(sd_mask($qEm)) . '. If it has not arrived, contact us.' : 'تتم الموافقة على العرض من الرابط الذي وصلكم على الإيميل الرسمي ' . e(sd_mask($qEm)) . '. إذا لم يصلكم، تواصلوا معنا.' ?></p></section>
<?php elseif ($qk === 'issued'): ?><form class="box" id="accept" method="post"<?= $qMail ? ' enctype="multipart/form-data"' : '' ?>><h3><?= $en ? 'Approve this quotation' : 'اعتماد عرض السعر' ?></h3>
<?php if ($qMail): ?><p style="margin:0;color:var(--tx);font-size:13px"><?= $en ? 'Approving from this link is recorded against your official e-mail ' . e($qEm) . '. Attach your company papers (PDF or photo, up to 8 MB each). They are kept privately with Sigma.' : 'الموافقة من هذا الرابط تُسجّل على إيميلكم الرسمي ' . e($qEm) . '. أرفقوا أوراق الشركة (PDF أو صورة حتى 8 ميجابايت لكل ملف)، وتُحفظ لدى سجما فقط.' ?></p>
<?php foreach (Q_DOCS as $dk => $dl) echo '<label>' . e($dl[$en ? 1 : 0]) . '<input type="file" name="d[' . $dk . ']" required accept=".pdf,.jpg,.jpeg,.png"></label>'; endif; ?>
<input type="hidden" name="a" value="accept"><input type="hidden" name="t" value="<?= $tok ?>"><input type="hidden" name="v" value="<?= $ver['v'] ?>">
<label><?= $en ? 'Approver\'s full name' : 'اسم المعتمد كاملاً' ?><input name="name" required maxlength="80" autocomplete="name"></label>
<label><?= $en ? 'Title in the company (optional)' : 'صفته في الشركة (اختياري)' ?><input name="role" maxlength="60"></label>
<label style="display:flex;gap:8px;align-items:flex-start"><input type="checkbox" name="ok" value="1" required style="width:auto;margin-top:4px"><span><?= $en ? 'I approve quotation No. ' . e($no) . ' (version ' . $ver['v'] . ') with its items, prices and terms.' : 'أوافق على عرض السعر رقم ' . e($no) . ' (نسخة ' . $ver['v'] . ') ببنوده وأسعاره وشروطه.' ?></span></label>
<button><?= $en ? 'Approve' : 'اعتماد العرض' ?></button></form><?php endif; ?>
<?php if ($qk !== 'accepted'): ?><form class="box" id="change" method="post"><h3><?= $en ? 'Official change request' : 'طلب تعديل رسمي' ?></h3>
<p style="margin:0;color:var(--tx);font-size:13px"><?= $en ? 'Any change to items or equipment is made only through this request and applies after Sigma approves it.' : 'أي تعديل في البنود أو المعدات يتم من هنا فقط، ولا يسري إلا بعد موافقة سجما.' ?></p>
<input type="hidden" name="a" value="change"><input type="hidden" name="t" value="<?= $tok ?>"><input type="hidden" name="v" value="<?= $ver['v'] ?>">
<label><?= $en ? 'Your name' : 'اسمك' ?><input name="name" required maxlength="80"></label>
<label><?= $en ? 'The change you need' : 'التعديل المطلوب' ?><textarea name="text" rows="4" required maxlength="1500"></textarea></label>
<button><?= $en ? 'Send the request' : 'إرسال الطلب' ?></button></form><?php endif; ?>
<?php require_once __DIR__ . '/../api/cr-lib.php'; $cd = cr_get($id); $cs = $cd['state'] ?? ''; ?>
<section class="box noprint" id="cr"><h3><?= $en ? 'Commercial register' : 'السجل التجاري' ?></h3>
<?php if ($cs === 'approved'): ?><p style="margin:0"><?= $en ? 'Received and approved. Thank you.' : 'استلمناه واعتُمد. شكراً لك.' ?></p>
<?php elseif ($cs === 'pending'): ?><p style="margin:0"><?= $en ? 'Received and under review. There is no need to type your company details.' : 'استلمناه وهو قيد المراجعة، ولا تحتاج لكتابة بيانات شركتك.' ?></p>
<?php else: if ($cs === 'rejected') echo '<p class="note e" style="margin:0">' . (($cd['review']['why'] ?? '') !== '' ? ($en ? 'We could not use the file you sent: ' : 'لم نتمكن من اعتماد الملف المرسل: ') . e($cd['review']['why']) : ($en ? 'We could not use the file you sent. Please send a new copy.' : 'لم نتمكن من اعتماد الملف المرسل. أرسل نسخة جديدة من فضلك.')) . '</p>'; ?>
<form method="post" enctype="multipart/form-data" style="display:grid;gap:10px"><p style="margin:0;color:var(--tx);font-size:13px"><?= $en ? 'Upload your commercial register (the PDF from the Ministry of Commerce is best). We read your company name, unified number, activity and address from it, so you do not need to type them.' : 'ارفع السجل التجاري (يُفضّل نسخة PDF من وزارة التجارة). نقرأ منه اسم الشركة والرقم الموحد والنشاط والعنوان، فلا تحتاج إلى كتابتها.' ?></p>
<input type="hidden" name="a" value="cr"><input type="hidden" name="t" value="<?= $tok ?>"><input type="hidden" name="v" value="<?= $ver['v'] ?>">
<label><?= $en ? 'File (PDF or image, up to 8 MB)' : 'الملف (PDF أو صورة، حتى 8 ميجابايت)' ?><input type="file" name="file" required accept=".pdf,.jpg,.jpeg,.png,.webp"></label>
<button><?= $en ? 'Upload' : 'رفع السجل' ?></button></form><?php endif; ?></section>
<?= sd_qr_js() ?>
</body></html>
