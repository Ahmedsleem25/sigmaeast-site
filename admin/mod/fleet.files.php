<?php
if (!defined('SIGMA_DATA')) exit;
if ($_GET['file'] === 'doc' && can('docs')) { $d = fl_docs()[preg_replace('/[^a-f0-9]/', '', $_GET['id'] ?? '')] ?? null; if (!empty($d['file'])) files_send($d['file']['n'], $d['file']['o']); }
