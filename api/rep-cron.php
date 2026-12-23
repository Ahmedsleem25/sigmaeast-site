<?php
// The server's scheduled job for the automatic collection reports (every 15 minutes). Command line only:
//   php /home/<user>/domains/sigmaeast.com/public_html/api/rep-cron.php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/config.php';
require_once __DIR__ . '/rep-lib.php';
rep_tick();
