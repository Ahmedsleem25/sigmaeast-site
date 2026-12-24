<?php
if (!defined('SIGMA_DATA')) exit;
// a file attached to a task's reply, for whoever may see the task: ?file=tk&t=<task>&n=<stored name>
if ($_GET['file'] === 'tk') {
  require_once __DIR__ . '/../../api/task-lib.php'; require_once __DIR__ . '/../../api/files-lib.php';
  $t = tk_all()[preg_replace('/[^a-f0-9]/', '', $_GET['t'] ?? '')] ?? null;
  if ($t && tk_sees($t, sg_me())) foreach ($t['replies'] ?? [] as $r) if (($r['file']['n'] ?? '') === ($_GET['n'] ?? '')) files_send($r['file']['n'], $r['file']['o']);
}
