<?php
// check-sync.php
header('Content-Type: text/plain; charset=utf-8');
header('X-LiteSpeed-Cache-Control: no-cache');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

$file = __DIR__ . '/last_sync.txt';
echo file_exists($file) ? trim(file_get_contents($file)) : '1';