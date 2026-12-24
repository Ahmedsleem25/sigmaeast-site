<?php
if (!defined('SIGMA_DATA')) exit;
// the company bank account's file (main admin only): ?file=cobank
if ($_GET['file'] === 'cobank' && sg_is_admin()) { $f = sd_settings()['bank_file'] ?? null; if (!empty($f['n'])) files_send($f['n'], $f['o']); }
