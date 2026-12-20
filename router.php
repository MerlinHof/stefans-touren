<?php
declare(strict_types=1);
$path = rawurldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/');
if (preg_match('#^/(?:data(?:/|$)|backups(?:/|$)|\.)#', $path)) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Not found';
    return true;
}
if ($path === '/') $path = '/index.html';
$file = __DIR__ . $path;
if (is_file($file)) {
    if ($path === '/index.html') {
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
        header('Expires: 0');
    } elseif (preg_match('#\.(?:css|js|woff2?|otf|png|jpe?g|webp)$#i', $path)) {
        header('Cache-Control: public, max-age=31536000, immutable');
    }
    return false;
}
http_response_code(404);
echo 'Not found';
return true;
