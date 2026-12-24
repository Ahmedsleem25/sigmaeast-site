<?php
// Dashboard pieces shared by the sales pages, the home screen and the equipment page (Ahmed, 20 Dec 2026: «منسق مثل هذا»,
// «لون واحد متدرج», «لو ضغط على الذيابي يجيب الذيابي تحته»): KPI tiles with a coloured header, a donut with percentages and a legend,
// horizontal bars with the full name and the value on the bar, month columns, and the riyal sign beside money.
// A bar, column or slice with data-f/data-v is a button: the page's script keeps only the matching rows of the table under it.
// With $href instead, it is a link to the page that lists those rows.
if (!defined('SIGMA_DATA')) exit;
if (!function_exists('kit_rs')) {
function kit_rs() { return '<i class="rs" role="img" aria-label="ريال"></i>'; }
// an amount with the riyal sign; $d decimals (halalas by default, his rule: «الارقام … بالهلله»)
function kit_money($v, $d = 2) { return '<span class="num kitm">' . number_format((float)$v, $d) . kit_rs() . '</span>'; }
// shades from the darkest (biggest value) to the lightest, mixed in CSS so night mode gets its own pair (--k0 / --k1, «رملي» 22 Dec 2026)
function kit_shade($i, $n) { return 'var(--bl)'; } // bars: one solid blue, as in the preview he approved (24 Dec 2026: «نفس المعاينة بالنسبة لألوان الشارت والكروت»)
function kit_pal($i) { return ['var(--ok)', 'var(--bl)', 'var(--wr)', 'var(--dg)', 'var(--or)', 'var(--mu)'][$i % 6]; } // donut parts: green, blue, amber, red, orange
function kit_rank($data) { $v = $data; arsort($v); return array_flip(array_keys($v)); }
function kit_empty() { return '<p class="kitn">لا توجد أرقام بهذه الفلاتر.</p>'; }
// one item's opening tag: a button that filters, or a link
function kit_item($tag, $cls, $f, $k, $href, $title) {
  if ($href !== null) return '<a class="' . $cls . '" href="' . e($href) . '" title="' . e($title) . '">';
  return '<button type="button" class="' . $cls . '" data-f="' . e($f) . '" data-v="' . e($k) . '" title="' . e($title) . '" aria-pressed="false">';
}
// tiles (note «ريال» = the riyal sign beside the number): [[label, value html, note, tone (''|ok|dg|wr|pr|bl), href?], ...]
function kit_tiles($tiles) { $o = '<div class="kitt">';
  foreach ($tiles as $t) { [$l, $v, $n, $tone] = array_pad($t, 4, ''); $h = $t[4] ?? '';
    $rs = $n === 'ريال'; $o .= ($h !== '' ? '<a href="' . e($h) . '"' : '<div') . ' class="kpi' . ($tone !== '' ? ' ' . $tone : '') . '"><span>' . e($l) . '</span><b' . ($rs ? ' class="rsx" title="ريال سعودي"' : '') . '>' . $v . '</b>' . ($n !== '' && !$rs ? '<small>' . $n . '</small>' : '') . ($h !== '' ? '</a>' : '</div>'); }
  return $o . '</div>'; }
// $opt: money (riyal sign), f (filter key), href (fn($key) => link), lab (fn($key) => label), max (rows shown)
function kit_hbars($data, $label, $opt = []) { $data = array_filter($data, fn($v) => $v > 0.009); if (!$data) return kit_empty();
  $mx = max($data); $rk = kit_rank($data); $n = count($data); $money = $opt['money'] ?? true; $f = $opt['f'] ?? '';
  $o = '<div class="kitb" role="group" aria-label="' . e($label) . '">';
  foreach ($data as $k => $v) { $lb = isset($opt['lab']) ? $opt['lab']($k) : (string)$k; $val = $money ? number_format($v, 2) : number_format($v, 0); $href = isset($opt['href']) ? $opt['href']($k) : null;
    $o .= kit_item('b', 'kitbr', $f, $k, $href, $lb . ': ' . $val . ($money ? ' ريال' : ''))
      . '<span class="kitbl">' . e($lb) . '</span><span class="kitbt"><i style="width:' . max(2, round(100 * $v / $mx, 1)) . '%;background:' . kit_shade($rk[$k], $n) . '"></i></span>'
      . '<b class="num">' . $val . ($money ? kit_rs() : '') . '</b>' . ($href !== null ? '</a>' : '</button>'); }
  return $o . '</div>'; }
function kit_cols($data, $label, $opt = []) { if (!$data || max($data) <= 0.009) return kit_empty();
  $mx = max($data); $rk = kit_rank($data); $n = count($data); $money = $opt['money'] ?? true; $f = $opt['f'] ?? '';
  $o = '<div class="kitc" role="group" aria-label="' . e($label) . '">';
  foreach ($data as $k => $v) { $lb = isset($opt['lab']) ? $opt['lab']($k) : (string)$k; $short = $v >= 1e6 ? round($v / 1e6, 2) . 'M' : ($v >= 1e3 ? round($v / 1e3, 1) . 'K' : number_format($v, 0)); $href = isset($opt['href']) ? $opt['href']($k) : null;
    $o .= kit_item('c', 'kitcc', $f, $k, $href, $lb . ': ' . number_format($v, 2) . ($money ? ' ريال' : ''))
      . '<b class="num">' . $short . '</b><span class="kitct"><i style="height:' . max(2, round(100 * $v / $mx, 1)) . '%;background:' . kit_shade($rk[$k], $n) . '"></i></span><span class="kitcl">' . e($lb) . '</span>' . ($href !== null ? '</a>' : '</button>'); }
  return $o . '</div>'; }
// donut: share of each part, the total in the middle, a legend with value and percentage
function kit_donut($data, $label, $opt = []) { $data = array_filter($data, fn($v) => $v > 0.009); $t = array_sum($data); if ($t <= 0) return kit_empty();
  $rk = kit_rank($data); $n = count($data); $money = $opt['money'] ?? true; $f = $opt['f'] ?? ''; $a0 = -M_PI / 2; $arcs = ''; $lg = '';
  foreach ($data as $k => $v) { $q = $v / $t; $c = $opt['colors'][$k] ?? kit_pal($rk[$k]); $lb = isset($opt['lab']) ? $opt['lab']($k) : (string)$k; $href = isset($opt['href']) ? $opt['href']($k) : null;
    $at = ' fill="none" style="stroke:' . $c . '" stroke-width="20"' . ($href === null && $f !== '' ? ' class="kitsl" data-f="' . e($f) . '" data-v="' . e($k) . '"' : '');
    if ($q >= .9999) $arcs .= '<circle cx="60" cy="60" r="46"' . $at . '><title>' . e($lb) . '</title></circle>';
    else { $a1 = $a0 + 2 * M_PI * $q; $arcs .= '<path d="M' . round(60 + 46 * cos($a0), 2) . ' ' . round(60 + 46 * sin($a0), 2) . ' A46 46 0 ' . ($q > .5 ? 1 : 0) . ' 1 ' . round(60 + 46 * cos($a1), 2) . ' ' . round(60 + 46 * sin($a1), 2) . '"' . $at . '><title>' . e($lb) . ': ' . round($q * 100, 1) . '%</title></path>'; $a0 = $a1; }
    $lg .= '<li>' . kit_item('l', 'kitlg', $f, $k, $href, $lb) . '<i style="background:' . $c . '"></i><span class="kitbl">' . e($lb) . '</span><b class="num">' . round($q * 100, 1) . '%</b><small class="num">' . ($money ? number_format($v, 2) . kit_rs() : number_format($v, 0)) . '</small>' . ($href !== null ? '</a>' : '</button>') . '</li>'; }
  $mid = $money ? ($t >= 1e6 ? round($t / 1e6, 2) . 'M' : ($t >= 1e3 ? round($t / 1e3, 1) . 'K' : number_format($t, 0))) : number_format($t, 0);
  return '<div class="kitd"><svg viewBox="0 0 120 120" role="img" aria-label="' . e($label) . '"><circle cx="60" cy="60" r="46" fill="none" stroke="var(--ln-s)" stroke-width="20"/>' . $arcs
    . '<text x="60" y="58" class="kitdv">' . e($mid) . '</text><text x="60" y="74" class="kitdl">' . e($opt['mid'] ?? ($money ? 'ريال' : 'الإجمالي')) . '</text></svg><ul>' . $lg . '</ul></div>'; }
// a chart card
function kit_card($title, $body, $note = '', $wide = false) { return '<figure class="kitk' . ($wide ? ' w2' : '') . '"><figcaption>' . e($title) . ($note !== '' ? ' <span>' . e($note) . '</span>' : '') . '</figcaption>' . $body . '</figure>'; }
function kit_css() { return '<style>
.kitt{display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:12px;margin:0 0 16px}
.kitg{display:grid;grid-template-columns:repeat(auto-fit,minmax(330px,1fr));gap:14px;margin:0 0 14px}.kitk{margin:0;background:var(--sf);border:1px solid var(--ln);border-radius:12px;padding:12px 14px;min-width:0}.kitk.w2{grid-column:1/-1}
.kitk figcaption{font-weight:600;font-size:14.5px;color:var(--ink);text-align:center;padding-bottom:8px;margin-bottom:8px;border-bottom:1px solid var(--ln-s)}.kitk figcaption span{font-weight:400;font-size:12px;color:var(--mu)}
.kitn{color:var(--mu);font-size:13px;margin:8px 0}.kitm .rs{margin-inline-start:.22em;opacity:.85}
.kitb{display:flex;flex-direction:column;gap:2px}
.kitbr,.kitcc,.kitlg{appearance:none;-webkit-appearance:none;margin:0;border:0;background:transparent;color:var(--ink);font:inherit;font-size:13px;min-height:0;cursor:pointer;text-decoration:none;text-align:right;border-radius:8px}
.kitbr{display:flex;align-items:center;gap:10px;width:100%;padding:5px 6px}.kitbr:hover,.kitcc:hover,.kitlg:hover{background:var(--chip);color:var(--ink)}
.kitbl{flex:0 0 36%;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}.kitbt{flex:1;height:16px;background:var(--ln-s);border-radius:4px;overflow:hidden;display:flex}.kitbt i{display:block;height:100%;border-radius:4px}
.kitbr>b{flex:0 0 auto;min-width:96px;text-align:left;font-weight:600;font-size:12.5px;color:var(--ink2)}
.kitc{display:flex;align-items:stretch;gap:4px;height:200px}.kitcc{flex:1;min-width:0;display:flex;flex-direction:column;align-items:center;gap:4px;padding:4px 2px}
.kitcc>b{font-size:11.5px;font-weight:600;color:var(--ink2)}.kitct{flex:1;width:72%;max-width:44px;display:flex;align-items:flex-end;background:var(--ln-s);border-radius:5px}.kitct i{display:block;width:100%;border-radius:5px 5px 2px 2px}.kitcl{font-size:11.5px;color:var(--mu);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;max-width:100%}
.kitd{display:flex;align-items:center;gap:14px}.kitd svg{width:170px;flex:none}.kitd ul{list-style:none;margin:0;padding:0;flex:1;min-width:0;display:grid;gap:2px}
.kitdv{font:700 17px "Inter",sans-serif;text-anchor:middle;fill:var(--ink)}.kitdl{font-size:9.5px;text-anchor:middle;fill:var(--mu)}.kitsl{cursor:pointer}
.kitlg{display:flex;align-items:center;gap:8px;width:100%;padding:5px 6px}.kitlg>i{width:11px;height:11px;border-radius:3px;flex:none}.kitlg .kitbl{flex:1}.kitlg>b{font-weight:700;font-size:13px}.kitlg>small{color:var(--mu);font-size:12px;min-width:92px;text-align:left}
.kith .kitbr:not(.on),.kith .kitcc:not(.on),.kith .kitlg:not(.on){opacity:.4}.kith .kitsl:not(.on){opacity:.25}.kitbr.on,.kitcc.on,.kitlg.on{background:var(--chip)}
.kitbr:focus-visible,.kitcc:focus-visible,.kitlg:focus-visible{outline:2px solid var(--navy);outline-offset:1px}
.kitfx{display:flex;align-items:center;gap:10px;margin:0 0 10px;padding:8px 12px;background:var(--chip);border:1px solid var(--ln2);border-radius:8px;font-size:14px}.kitfx[hidden]{display:none}
.kitbt i{transform-origin:100% 50%;animation:sgx .8s cubic-bezier(.2,.7,.2,1) both}.kitct i{transform-origin:50% 100%;animation:sgy .8s cubic-bezier(.2,.7,.2,1) both}.kitbt i,.kitct i,.kitd path{transition:filter .18s,opacity .2s}.kitbr:hover .kitbt i,.kitcc:hover .kitct i,.kitd path:hover{filter:brightness(1.12) saturate(1.1)}.kitbr,.kitcc,.kitlg{transition:background .15s,opacity .25s}.kitd path,.kitd circle{transition:opacity .25s,stroke-width .2s}.kitd path:hover{stroke-width:23}
@media(max-width:700px){.kitg{grid-template-columns:minmax(0,1fr)}.kitd{flex-direction:column;align-items:stretch}.kitd svg{margin:auto}.kitbl{flex-basis:42%}}
/* labels: names on up to two lines, amounts never cut (22 Dec 2026) */
.kitbr .kitbl{flex:0 0 42%;white-space:normal;line-height:1.35;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden;text-overflow:clip}
.kitbr>b,.kitlg>b,.kitlg>small{flex:none;white-space:nowrap}.kitlg .kitbl{flex:1 1 auto;min-width:0}.kitlg>small{min-width:0}
.kitd{flex-wrap:wrap;justify-content:center}.kitd svg{width:150px}.kitd ul{flex:1 1 280px;min-width:0}
</style>'; }
// the script that ties a page's charts to its table: rows carry data-<key>; the table id is given; $pager says the page draws rows itself
function kit_filter_js($tableId) { return '<script>(()=>{const t=document.getElementById(' . json_encode($tableId) . ');if(!t)return;const fx=document.getElementById("kitfx"),rows=[...t.tBodies[0].rows];let cur=null;
const apply=()=>{if(window.kitRows){window.kitRows(cur?rows.filter(r=>r.dataset[cur.f]===cur.v):rows)}else rows.forEach(r=>{r.hidden=!!cur&&r.dataset[cur.f]!==cur.v})};
const pick=(f,v,lb)=>{cur=cur&&cur.f===f&&cur.v===v?null:{f,v};document.querySelectorAll("[data-f]").forEach(el=>{const on=!!cur&&el.dataset.f===cur.f&&el.dataset.v===cur.v;el.classList.toggle("on",on);if(el.tagName==="BUTTON")el.setAttribute("aria-pressed",on)});
 document.querySelectorAll(".kitk").forEach(k=>k.classList.toggle("kith",!!cur&&!!k.querySelector("[data-f=\""+(cur?cur.f:"")+"\"]")));apply();
 if(fx){fx.hidden=!cur;if(cur){const n=rows.filter(r=>r.dataset[cur.f]===cur.v).length;fx.querySelector("span").textContent=lb+" · "+n+" صف"}}if(cur&&t.scrollIntoView)t.scrollIntoView({behavior:"smooth",block:"nearest"})};
document.querySelectorAll(".kitk [data-f]").forEach(el=>{const lb=(el.querySelector(".kitbl,.kitcl")||{}).textContent||el.dataset.v;el.addEventListener("click",()=>pick(el.dataset.f,el.dataset.v,lb));
 if(el.tagName!=="BUTTON"){el.setAttribute("tabindex","0");el.setAttribute("role","button");el.addEventListener("keydown",e=>{if(e.key==="Enter"||e.key===" "){e.preventDefault();pick(el.dataset.f,el.dataset.v,lb)}})}});
const c=document.getElementById("kitfxc");if(c)c.onclick=()=>{if(cur)pick(cur.f,cur.v,"")};})();</script>'; }
}
