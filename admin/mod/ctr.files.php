<?php
if (!defined('SIGMA_DATA')) exit;
if ($_GET['file'] === 'ctr' && can('ctr')) { $c = sd_contracts()[preg_replace('/[^a-f0-9]/', '', $_GET['c'] ?? '')] ?? null; $u = $c['uploads'][(int)($_GET['u'] ?? -1)] ?? null; if ($u) { sg_audit('تنزيل عقد موقع', $c['no'], $u['o']); files_send($u['n'], $c['no'] . '-' . $u['o']); } }
