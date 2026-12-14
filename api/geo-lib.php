<?php
// Visitor place lookup: country, and inside Saudi Arabia the region and city. IP addresses are never stored.
// Data: GeoLite2 City by MaxMind (CC BY-SA 4.0), rebuilt with tools/build_geo.py.
if (!defined('SIGMA_DATA')) { http_response_code(404); exit; }
const GEO_DIR = __DIR__ . '/geo';

function geo_lookup($ip) {
  $bin = @inet_pton((string)$ip); if ($bin === false) return null;
  if (strlen($bin) === 4) { $file = GEO_DIR . '/v4.bin'; $w = 4; $key = $bin; }
  else {
    if (substr($bin, 0, 12) === str_repeat("\0", 10) . "\xff\xff") return geo_lookup(inet_ntop(substr($bin, 12)));
    $file = GEO_DIR . '/v6.bin'; $w = 8; $key = substr($bin, 0, 8);
  }
  $f = @fopen($file, 'rb'); if (!$f) return null;
  $rs = $w + 2; $n = intdiv(filesize($file), $rs); $lo = 0; $hi = $n - 1; $hit = -1;
  while ($lo <= $hi) { // last record whose start <= key (big-endian bytes compare like numbers)
    $mid = ($lo + $hi) >> 1; fseek($f, $mid * $rs); $s = fread($f, $w);
    if (strcmp($s, $key) <= 0) { $hit = $mid; $lo = $mid + 1; } else $hi = $mid - 1;
  }
  if ($hit < 0) { fclose($f); return null; }
  fseek($f, $hit * $rs + $w); $i = unpack('n', fread($f, 2))[1]; fclose($f);
  if (!$i) return null;
  static $L = null; if ($L === null) $L = json_decode((string)@file_get_contents(GEO_DIR . '/places.json'), true) ?: [];
  $p = $L[$i] ?? null; if (!$p || $p[0] === '') return null;
  return ['cc' => $p[0], 'rg' => $p[1], 'ct' => $p[2]];
}

const GEO_COUNTRY_AR = ['SA' => 'السعودية', 'AE' => 'الإمارات', 'KW' => 'الكويت', 'QA' => 'قطر', 'BH' => 'البحرين', 'OM' => 'عُمان', 'YE' => 'اليمن',
  'EG' => 'مصر', 'JO' => 'الأردن', 'IQ' => 'العراق', 'SY' => 'سوريا', 'LB' => 'لبنان', 'PS' => 'فلسطين', 'SD' => 'السودان', 'LY' => 'ليبيا', 'TN' => 'تونس',
  'DZ' => 'الجزائر', 'MA' => 'المغرب', 'MR' => 'موريتانيا', 'SO' => 'الصومال', 'DJ' => 'جيبوتي', 'TR' => 'تركيا', 'IR' => 'إيران', 'PK' => 'باكستان',
  'IN' => 'الهند', 'BD' => 'بنغلاديش', 'NP' => 'نيبال', 'LK' => 'سريلانكا', 'PH' => 'الفلبين', 'ID' => 'إندونيسيا', 'MY' => 'ماليزيا', 'SG' => 'سنغافورة',
  'CN' => 'الصين', 'HK' => 'هونغ كونغ', 'JP' => 'اليابان', 'KR' => 'كوريا الجنوبية', 'VN' => 'فيتنام', 'TH' => 'تايلاند', 'AU' => 'أستراليا',
  'US' => 'الولايات المتحدة', 'CA' => 'كندا', 'MX' => 'المكسيك', 'BR' => 'البرازيل', 'GB' => 'المملكة المتحدة', 'IE' => 'أيرلندا', 'FR' => 'فرنسا',
  'DE' => 'ألمانيا', 'NL' => 'هولندا', 'BE' => 'بلجيكا', 'IT' => 'إيطاليا', 'ES' => 'إسبانيا', 'PT' => 'البرتغال', 'CH' => 'سويسرا', 'AT' => 'النمسا',
  'SE' => 'السويد', 'NO' => 'النرويج', 'DK' => 'الدنمارك', 'FI' => 'فنلندا', 'PL' => 'بولندا', 'RO' => 'رومانيا', 'UA' => 'أوكرانيا', 'RU' => 'روسيا',
  'GR' => 'اليونان', 'CY' => 'قبرص', 'ET' => 'إثيوبيا', 'ER' => 'إريتريا', 'KE' => 'كينيا', 'NG' => 'نيجيريا', 'ZA' => 'جنوب أفريقيا', 'AF' => 'أفغانستان'];
const GEO_REGION_AR = ['Riyadh Region' => 'منطقة الرياض', 'Mecca Region' => 'منطقة مكة المكرمة', 'Eastern Province' => 'المنطقة الشرقية', 'Medina Region' => 'منطقة المدينة المنورة',
  "'Asir Region" => 'منطقة عسير', 'Al-Qassim Region' => 'منطقة القصيم', "Ha'il Region" => 'منطقة حائل', 'Tabuk Region' => 'منطقة تبوك', 'Jazan Region' => 'منطقة جازان',
  'Najran Region' => 'منطقة نجران', 'Al Bahah Region' => 'منطقة الباحة', 'Northern Borders Region' => 'منطقة الحدود الشمالية', 'Al Jawf Region' => 'منطقة الجوف'];
const GEO_CITY_AR = ['Riyadh' => 'الرياض', 'Jeddah' => 'جدة', 'Makkah' => 'مكة المكرمة', 'Medina' => 'المدينة المنورة', 'Dammam' => 'الدمام', 'Khobar' => 'الخبر',
  'Dhahran' => 'الظهران', 'Hofuf' => 'الهفوف', 'Al Mubarraz' => 'المبرز', 'Al Qatif' => 'القطيف', 'Safwa' => 'صفوى', 'Sayhat' => 'سيهات', 'Abqaiq' => 'بقيق',
  'Jubail' => 'الجبيل', "Ra's al Khafji" => 'الخفجي', 'Hafar Al-Batin' => 'حفر الباطن', "Ta'if" => 'الطائف', 'Rabigh' => 'رابغ', 'Bahrah' => 'بحرة', 'Thuwal' => 'ثول',
  'Yanbu' => 'ينبع', 'Badr Hunayn' => 'بدر', 'Abha' => 'أبها', 'Khamis Mushait' => 'خميس مشيط', 'Bisha' => 'بيشة', 'Buraidah' => 'بريدة', 'Unaizah' => 'عنيزة',
  'Al Mithnab' => 'المذنب', "Ha'il" => 'حائل', 'Tabuk' => 'تبوك', 'Duba' => 'ضباء', 'Jizan' => 'جازان', "Abu 'Arish" => 'أبو عريش', 'Najran' => 'نجران',
  'Sharurah' => 'شرورة', 'Al Bahah' => 'الباحة', 'Arar' => 'عرعر', 'Turaif' => 'طريف', 'Al Kharj' => 'الخرج', 'Ad Diriyah' => 'الدرعية'];
function geo_country_ar($cc) { return $cc === '' ? 'غير معروف' : (GEO_COUNTRY_AR[$cc] ?? $cc); }
function geo_region_ar($rg) { return $rg === '' ? 'منطقة غير محددة' : (GEO_REGION_AR[$rg] ?? $rg); }
function geo_city_ar($ct) { return $ct === '' ? 'مدينة غير محددة' : (GEO_CITY_AR[$ct] ?? $ct); }
