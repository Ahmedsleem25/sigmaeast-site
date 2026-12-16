/* Reads a client's commercial registration document in the admin's own browser: the text of a PDF (name, unified number,
   CR number, activity, address, city, managers) and the QR code of a PDF or a photo. Nothing is sent anywhere: the fields are
   filled for the admin to check, and only the admin's approval saves them. Libraries: PDF.js and jsQR, served from ./vendor. */
(function () {
  'use strict';
  var BASE = (document.currentScript && document.currentScript.src || '').replace(/[^/]*$/, '');
  var AR = '٠١٢٣٤٥٦٧٨٩', FA = '۰۱۲۳۴۵۶۷۸۹';
  function digits(s) { return String(s || '').replace(/[٠-٩]/g, function (d) { return AR.indexOf(d); }).replace(/[۰-۹]/g, function (d) { return FA.indexOf(d); }); }
  function norm(s) {
    s = digits(String(s || '').normalize('NFKC'));
    return s.replace(/[ً-ْـ‎‏‪-‮⁦-⁩]/g, '').replace(/[إأآ]/g, 'ا').replace(/ى/g, 'ي').replace(/\s+/g, ' ').trim();
  }
  // the address must be https on gov.sa or one of its subdomains (for example mc.gov.sa); the page never opens it by itself
  function govCheck(url) {
    try {
      var u = new URL(String(url || '').trim()); var h = u.hostname.toLowerCase().replace(/\.$/, '');
      var ok = u.protocol === 'https:' && !u.username && !u.password && (!u.port || u.port === '443') && (h === 'gov.sa' || /\.gov\.sa$/.test(h));
      return { ok: ok, host: h, url: u.href };
    } catch (e) { return { ok: false, host: '', url: '' }; }
  }
  // labels as they appear on certificates, Arabic and English; matching ignores diacritics and hamza forms
  var L = {
    name: ['الاسم التجاري', 'اسم المنشاة', 'اسم المنشأة', 'اسم الشركة', 'اسم المؤسسة', 'الاسم', 'Trade Name', 'Company Name', 'Establishment Name', 'Entity Name', 'Name'],
    unified: ['الرقم الوطني الموحد للمنشاة', 'الرقم الوطني الموحد', 'الرقم الموحد', 'Unified National Number', 'Unified Number', 'National Unified Number', '700 Number'],
    cr: ['رقم السجل التجاري', 'رقم السجل', 'السجل التجاري رقم', 'Commercial Registration Number', 'Commercial Registration No', 'CR Number', 'CR No'],
    activity: ['الانشطة', 'الأنشطة', 'النشاط الرئيسي', 'النشاط التجاري', 'النشاط', 'Activities', 'Main Activity', 'Activity'],
    address: ['العنوان الوطني', 'عنوان المنشاة', 'عنوان المنشأة', 'العنوان الرئيسي', 'العنوان', 'National Address', 'Address'],
    city: ['المدينة', 'City'],
    managers: ['المديرون', 'المديرين', 'المدراء', 'المدير', 'اسم المدير', 'مديرو الشركة', 'Managers', 'Manager', 'Directors', 'Director']
  };
  var STOP = ['نوع الكيان', 'نوع المنشاة', 'راس المال', 'رأس المال', 'تاريخ', 'الجنسية', 'الشركاء', 'الملاك', 'المالك', 'الحالة', 'Entity Type', 'Capital', 'Date', 'Status', 'Partners', 'Owners', 'Nationality'];
  var CITIES = ['الرياض', 'جدة', 'مكة المكرمة', 'مكة', 'المدينة المنورة', 'الدمام', 'الخبر', 'الظهران', 'الاحساء', 'الجبيل', 'القطيف', 'الطائف', 'تبوك', 'بريدة', 'عنيزة', 'حائل', 'ابها', 'خميس مشيط', 'جازان', 'نجران', 'الباحة', 'سكاكا', 'عرعر', 'ينبع', 'الخرج', 'حفر الباطن', 'القريات', 'رابغ', 'الدوادمي', 'المجمعة'];
  var LN = {}; Object.keys(L).forEach(function (k) { LN[k] = L[k].map(norm).sort(function (a, b) { return b.length - a.length; }); });
  var ALL = [].concat.apply([], Object.keys(LN).map(function (k) { return LN[k]; })).concat(STOP.map(norm)).sort(function (a, b) { return b.length - a.length; });
  function esc(s) { return s.replace(/[.*+?^${}()|[\]\\]/g, '\\$&'); }
  function hasLabel(line, list) {
    for (var i = 0; i < list.length; i++) {
      var re = /[a-z]/i.test(list[i]) ? new RegExp('(^|[^a-z])' + esc(list[i]) + '([^a-z]|$)', 'i') : new RegExp('(^|[^ء-ي])' + esc(list[i]) + '([^ء-ي]|$)');
      if (re.test(line)) return list[i];
    }
    return '';
  }
  function strip(line) { // the value: the line without any label words and separators
    var s = ' ' + line + ' ';
    ALL.forEach(function (l) { s = s.replace(new RegExp(/[a-z]/i.test(l) ? '(^|[^a-z])' + esc(l) + '(?=[^a-z]|$)' : '(^|[^\u0621-\u064A])' + esc(l) + '(?=[^\u0621-\u064A]|$)', 'gi'), '$1 '); });
    return s.replace(/[:：|\/\\]+/g, ' ').replace(/^[\s\-–—.]+|[\s\-–—]+$/g, '').replace(/\s+/g, ' ').trim();
  }
  function isLabelLine(line) { return !!hasLabel(line, ALL); }
  // lines: the document's text, one string per printed line, top to bottom
  function parse(lines) {
    var N = lines.map(norm).filter(Boolean), out = { name: '', unified: '', cr: '', activity: '', address: '', city: '', managers: [], found: [] };
    var take = function (i) { var v = strip(N[i]); if (v) return v; var nx = N[i + 1]; return nx && !isLabelLine(nx) ? strip(nx) : ''; };
    for (var i = 0; i < N.length; i++) {
      var ln = N[i];
      if (!out.unified && hasLabel(ln, LN.unified)) { var m = (ln + ' ' + (N[i + 1] || '')).match(/(?:^|\D)(7\d{9})(?!\d)/); if (m) out.unified = m[1]; }
      if (!out.cr && hasLabel(ln, LN.cr)) { var c = (ln + ' ' + (N[i + 1] || '')).match(/(?:^|\D)([1-7]\d{9})(?!\d)/); if (c) out.cr = c[1]; }
      if (!out.name && hasLabel(ln, LN.name) && !hasLabel(ln, LN.managers)) { var v = take(i); if (v && !/^\d+$/.test(v)) out.name = v; }
      if (!out.activity && hasLabel(ln, LN.activity)) out.activity = take(i);
      if (!out.city && hasLabel(ln, LN.city) && !hasLabel(ln, LN.address)) out.city = take(i);
      if (!out.address && hasLabel(ln, LN.address)) out.address = take(i);
      if (!out.managers.length && hasLabel(ln, LN.managers) && !hasLabel(ln, LN.name.filter(function (x) { return x !== 'اسم المدير'; }).slice(0, 5))) {
        var names = [], first = strip(ln);
        if (first) names.push(first);
        for (var j = i + 1; j < N.length && j <= i + 6 && !isLabelLine(N[j]); j++) names.push(strip(N[j]));
        out.managers = names.join('، ').split(/[،,؛;]/).map(function (x) { return x.replace(/\b\d[\d\-\/ ]*\b/g, '').trim(); }).filter(function (x) { return x.length > 2; }).slice(0, 6);
      }
    }
    var all = N.join(' \n ');
    if (!out.unified) { var u = all.match(/(?:^|\D)(7\d{9})(?!\d)/); if (u) out.unified = u[1]; }
    if (!out.cr && out.unified) out.cr = out.unified; // under the new law the CR number is the unified number
    if (!out.city) { var src = out.address || all; for (var k = 0; k < CITIES.length; k++) if (src.indexOf(norm(CITIES[k])) >= 0) { out.city = CITIES[k]; break; } }
    ['name', 'activity', 'address', 'city'].forEach(function (k) { out[k] = out[k].slice(0, k === 'activity' || k === 'address' ? 300 : 160); });
    Object.keys(out).forEach(function (k) { if (k !== 'found' && (Array.isArray(out[k]) ? out[k].length : out[k])) out.found.push(k); });
    return out;
  }
  // what the QR says, and whether it carries the same number as the document
  function qrInfo(text, nums) {
    var t = String(text || '').trim(), g = govCheck(t), d = digits(t);
    var match = (nums || []).filter(Boolean).some(function (n) { return d.indexOf(n) >= 0; });
    return { text: t.slice(0, 500), isUrl: /^https?:\/\//i.test(t), gov: g.ok, host: g.host, match: match };
  }
  // group PDF.js text items into printed lines (top to bottom, right to left for Arabic lines)
  function toLines(items) {
    var rows = [];
    items.forEach(function (it) {
      if (!it.str || !it.str.trim()) return;
      var y = it.transform[5], x = it.transform[4], r = null;
      for (var i = 0; i < rows.length; i++) if (Math.abs(rows[i].y - y) <= Math.max(3, (it.height || 10) * 0.4)) { r = rows[i]; break; }
      if (!r) { r = { y: y, it: [] }; rows.push(r); }
      r.it.push({ x: x, s: it.str, rtl: it.dir === 'rtl' || /[؀-ۿ]/.test(it.str) });
    });
    rows.sort(function (a, b) { return b.y - a.y; });
    return rows.map(function (r) {
      var rtl = r.it.filter(function (x) { return x.rtl; }).length * 2 >= r.it.length;
      r.it.sort(function (a, b) { return rtl ? b.x - a.x : a.x - b.x; });
      return r.it.map(function (x) { return x.s; }).join(' ').replace(/\s+/g, ' ').trim();
    });
  }
  var libs = null;
  function loadLibs() {
    if (libs) return libs;
    libs = Promise.all([
      import(BASE + 'vendor/pdfjs/pdf.min.js').then(function (m) { m.GlobalWorkerOptions.workerSrc = BASE + 'vendor/pdfjs/pdf.worker.min.js'; return m; }),
      new Promise(function (ok, no) { if (window.jsQR) return ok(window.jsQR); var s = document.createElement('script'); s.src = BASE + 'vendor/jsqr/jsQR.js'; s.onload = function () { ok(window.jsQR); }; s.onerror = no; document.head.appendChild(s); })
    ]);
    return libs;
  }
  function scanQR(jsQR, canvas) {
    var ctx = canvas.getContext('2d', { willReadFrequently: true }), w = canvas.width, h = canvas.height;
    var tries = [[0, 0, w, h], [w / 2, h / 2, w / 2, h / 2], [0, h / 2, w / 2, h / 2], [w / 2, 0, w / 2, h / 2], [0, 0, w / 2, h / 2]];
    for (var i = 0; i < tries.length; i++) {
      var t = tries[i], x = Math.floor(t[0]), y = Math.floor(t[1]), cw = Math.floor(t[2]), ch = Math.floor(t[3]);
      var img = ctx.getImageData(x, y, cw, ch), r = jsQR(img.data, cw, ch, { inversionAttempts: 'attemptBoth' });
      if (r && r.data) return r.data;
    }
    return '';
  }
  async function read(blob, kind) {
    var L2 = await loadLibs(), pdfjs = L2[0], jsQR = L2[1], lines = [], qr = '', pages = 0, canvas = document.createElement('canvas');
    if (kind === 'pdf') {
      var doc = await pdfjs.getDocument({ data: new Uint8Array(await blob.arrayBuffer()), cMapUrl: BASE + 'vendor/pdfjs/cmaps/', cMapPacked: true, wasmUrl: BASE + 'vendor/pdfjs/wasm/', isEvalSupported: false, enableXfa: false, useSystemFonts: true }).promise;
      pages = doc.numPages;
      for (var p = 1; p <= Math.min(2, pages); p++) {
        var page = await doc.getPage(p), tc = await page.getTextContent();
        lines = lines.concat(toLines(tc.items));
        if (!qr) {
          var vp0 = page.getViewport({ scale: 1 }), vp = page.getViewport({ scale: Math.min(4, 1800 / vp0.width) });
          canvas.width = Math.floor(vp.width); canvas.height = Math.floor(vp.height);
          await page.render({ canvasContext: canvas.getContext('2d'), viewport: vp, canvas: canvas }).promise;
          qr = scanQR(jsQR, canvas);
        }
      }
    } else {
      var bmp = await createImageBitmap(blob), sc = Math.min(1, 2200 / Math.max(bmp.width, bmp.height));
      canvas.width = Math.round(bmp.width * sc); canvas.height = Math.round(bmp.height * sc);
      canvas.getContext('2d').drawImage(bmp, 0, 0, canvas.width, canvas.height);
      qr = scanQR(jsQR, canvas);
    }
    var data = parse(lines);
    return { data: data, lines: lines.length, qr: qr ? qrInfo(qr, [data.unified, data.cr]) : null, pages: pages };
  }
  // wires a review panel on the request page: <div data-cr-src="..." data-cr-kind="pdf|img"> inside the approval form
  async function run(box) {
    var form = box.closest('form'), st = box.querySelector('[data-cr-st]'), qb = box.querySelector('[data-cr-qr]');
    var say = function (t, bad) { st.textContent = t; st.className = 'note' + (bad ? ' e' : ''); };
    say('جارٍ قراءة الوثيقة في متصفحك…');
    try {
      var res = await fetch(box.dataset.crSrc, { credentials: 'same-origin' }); if (!res.ok) throw new Error('fetch');
      var r = await read(await res.blob(), box.dataset.crKind);
      var set = function (n, v) { var f = form.elements[n]; if (f && !f.value && v) { f.value = v; f.classList.add('crx-f'); } };
      set('name', r.data.name); set('unified', r.data.unified); set('cr', r.data.cr); set('activity', r.data.activity); set('address', r.data.address); set('city', r.data.city); set('managers', r.data.managers.join('، '));
      if (form.elements.qr && r.qr) form.elements.qr.value = r.qr.text;
      var n = r.data.found.length;
      if (box.dataset.crKind === 'pdf' && !r.lines) say('الملف صورة ممسوحة بدون نص قابل للقراءة، فلم تُستخرج الحقول. اكتبها من الوثيقة أو اطلب من العميل نسخة PDF من وزارة التجارة.', true);
      else if (box.dataset.crKind !== 'pdf') say('الصورة لا تُقرأ نصوصها هنا، فقط رمز QR. اكتب الحقول من الوثيقة، أو اطلب نسخة PDF.', !r.qr);
      else say(n ? 'استُخرجت ' + n + ' حقول من الوثيقة وظللناها باللون الفاتح. راجعها مع الوثيقة قبل الاعتماد.' : 'لم نتعرف على حقول في نص الوثيقة. اكتبها من الوثيقة.', !n);
      if (qb) {
        qb.textContent = ''; qb.hidden = false;
        if (!r.qr) { qb.className = 'note e'; qb.textContent = 'لم نجد رمز QR مقروءاً في الوثيقة.'; }
        else {
          qb.className = 'note' + (r.qr.gov ? '' : ' e');
          var b = document.createElement('b'); b.textContent = r.qr.gov ? 'رمز QR يشير إلى نطاق حكومي: ' + r.qr.host : (r.qr.isUrl ? 'رمز QR يشير إلى نطاق غير حكومي: ' + (r.qr.host || '—') : 'رمز QR لا يحتوي رابطاً');
          qb.appendChild(b);
          var s2 = document.createElement('span'); s2.textContent = r.qr.match ? ' · يحتوي نفس الرقم الموجود في الوثيقة.' : ' · لا يحتوي الرقم الموحد أو رقم السجل المكتوب في الوثيقة.'; qb.appendChild(s2);
          if (r.qr.gov) { var a = document.createElement('a'); a.href = govCheck(r.qr.text).url; a.target = '_blank'; a.rel = 'noopener noreferrer'; a.textContent = ' افتح صفحة التحقق الحكومية وطابق البيانات'; qb.appendChild(document.createElement('br')); qb.appendChild(a); }
        }
      }
    } catch (e) { say('تعذرت قراءة الوثيقة في المتصفح. اكتب الحقول من الوثيقة يدوياً.', true); }
  }
  window.SigmaCR = { parse: parse, govCheck: govCheck, qrInfo: qrInfo, toLines: toLines, digits: digits, norm: norm, read: read, run: run };
  if (document.readyState !== 'loading') document.querySelectorAll('[data-cr-src]').forEach(run);
  else document.addEventListener('DOMContentLoaded', function () { document.querySelectorAll('[data-cr-src]').forEach(run); });
})();
