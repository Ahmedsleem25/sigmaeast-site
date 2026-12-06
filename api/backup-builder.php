<?php
// One-time backup of the old Website Builder site (pages + images) into a protected zip.
require __DIR__ . '/config.php';
header('Content-Type: text/plain; charset=utf-8');
if (!hash_equals('6676a34e6947a6d6c79f57244121ed4148814c506741ae00fc549a4a5ac983db', hash('sha256', $_GET['key'] ?? ''))) { http_response_code(403); exit("forbidden\n"); }
set_time_limit(300);
$base = 'https://www.sigmaeast.com';
$pages = ['/' => 'index.html', '/tajyr-almadat' => 'tajyr-almadat.html', '/an-sjma' => 'an-sjma.html', '/twasl-mana' => 'twasl-mana.html'];
$dir = SIGMA_DATA . '/backup-builder-' . date('Y-m-d');
@mkdir($dir . '/assets', 0750, true);
function get($u) { $c = curl_init($u); curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => 1, CURLOPT_FOLLOWLOCATION => 1, CURLOPT_TIMEOUT => 40, CURLOPT_USERAGENT => 'Mozilla/5.0 SigmaBackup']); $r = curl_exec($c); $code = curl_getinfo($c, CURLINFO_HTTP_CODE); curl_close($c); return $code == 200 ? $r : false; }
$assets = [];
foreach ($pages as $p => $f) {
  $h = get($base . $p);
  if ($h === false) { echo "FAIL page $p\n"; continue; }
  file_put_contents("$dir/$f", $h); echo "saved $f (" . strlen($h) . " bytes)\n";
  if (preg_match_all('#https://(?:assets\.zyrosite\.com|images\.unsplash\.com)[^"\'\s\)<>]+#', $h, $m)) foreach ($m[0] as $u) $assets[html_entity_decode($u)] = 1;
}
$n = 0;
foreach (array_keys($assets) as $u) {
  if ($n >= 400) break;
  $name = substr(preg_replace('/[^A-Za-z0-9._-]+/', '_', parse_url($u, PHP_URL_PATH) . '_' . substr(md5($u), 0, 6)), -120);
  $d = get($u); if ($d !== false) { file_put_contents("$dir/assets/$name", $d); $n++; }
}
file_put_contents("$dir/asset-urls.txt", implode("\n", array_keys($assets)));
echo "assets saved: $n of " . count($assets) . "\n";
$zipPath = SIGMA_DATA . '/sigmaeast-builder-backup-' . date('Y-m-d') . '.zip';
$z = new ZipArchive(); $z->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
foreach ($it as $file) $z->addFile($file->getPathname(), substr($file->getPathname(), strlen($dir) + 1));
$z->close();
echo "zip: " . basename($zipPath) . " (" . filesize($zipPath) . " bytes) in api/data (not web-accessible)\n";
