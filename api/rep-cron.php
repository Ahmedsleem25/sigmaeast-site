<?php
// The server's scheduled job for the automatic collection reports and the task reminders (every 15 minutes). Command line only:
//   php /home/<user>/domains/sigmaeast.com/public_html/api/rep-cron.php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/config.php';
require_once __DIR__ . '/rep-lib.php';
rep_tick();
require_once __DIR__ . '/users-lib.php'; require_once __DIR__ . '/task-lib.php';
tk_tick(); // task reminders and late notices (24 Dec 2026)
