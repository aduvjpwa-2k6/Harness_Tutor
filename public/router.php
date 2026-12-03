<?php

$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

$file = __DIR__ . $path;

// Nếu file tồn tại thì để PHP phục vụ trực tiếp
if ($path !== '/' && is_file($file)) {
    return false;
}

// Nếu không tồn tại thì chuyển về index.php
require __DIR__ . '/index.php';

