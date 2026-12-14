<?php if (!isset($cf)) { http_response_code(404); exit; } // company form fields, included by admin/index.php ?>
 <label class="w2">اسم الشركة أو الجهة<input name="name" value="<?= e($cf['name'] ?? '') ?>" required></label>
 <label class="w2">النوع<select name="kind"><?php foreach (CO_KINDS as $k => $l) echo '<option value="' . $k . '"' . (($cf['kind'] ?? '') === $k ? ' selected' : '') . '>' . $l . '</option>'; ?></select></label>
 <label>رقم السجل التجاري<input name="cr" value="<?= e($cf['cr'] ?? '') ?>" dir="ltr"></label><label>المجال<input name="field" value="<?= e($cf['field'] ?? '') ?>" placeholder="مثال: توريد أسفلت"></label>
 <label>الشخص المسؤول<input name="person" value="<?= e($cf['person'] ?? '') ?>"></label><label>الجوال<input name="phone" value="<?= e($cf['phone'] ?? '') ?>" dir="ltr"></label>
 <label class="w2">البريد<input type="email" name="email" value="<?= e($cf['email'] ?? '') ?>" dir="ltr"></label><label class="w2">ملاحظات<input name="note" value="<?= e($cf['note'] ?? '') ?>"></label>
