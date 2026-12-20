<?php
// Legal action on a client (Ahmed, 20 Dec 2026): «العميل اللي عليه قضية: حالة إجراء قضائي وتسجيل آخر حدث بتاريخه وسجل أحداث». Main admin only.
// One record per client: the current stage and a dated log of events. Changes and deleted events keep their old values in the record's history.
if (!defined('SIGMA_DATA')) { http_response_code(404); exit; }
const LEGAL_FILE = 'legal.json';
const LEGAL_ST = ['warn' => ['إنذار', 'wr'], 'claim' => ['مطالبة رسمية', 'wr'], 'filed' => ['رفع دعوى', 'dg'], 'court' => ['منظورة أمام المحكمة', 'dg'], 'judged' => ['صدر حكم', 'dg'], 'exec' => ['تنفيذ', 'dg'], 'closed' => ['انتهت', 'plain']];
function legal_all() { return sigma_json(LEGAL_FILE); }
function legal_put($d) { sigma_json_put(LEGAL_FILE, $d); }
function legal_of($cid) { $d = legal_all(); return $d[$cid] ?? null; }
// clients with an open case (any stage but «انتهت»)
function legal_open() { return array_filter(legal_all(), fn($r) => ($r['st'] ?? '') !== '' && ($r['st'] ?? '') !== 'closed'); }
function legal_last($r) { $ev = array_filter((array)($r['ev'] ?? []), fn($e) => empty($e['del'])); usort($ev, fn($a, $b) => strcmp($b['date'] . $b['at'], $a['date'] . $a['at'])); return $ev[0] ?? null; }
