<?php
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$file = __DIR__ . $path;

if ($path === '/install.php') {
    require __DIR__ . '/install.php';
    return;
}

if (str_starts_with($path, '/api/')) {
    require __DIR__ . '/api/index.php';
    return;
}

if ($path !== '/' && is_file($file)) {
    $ext = strtolower((string) pathinfo($file, PATHINFO_EXTENSION));
    if ($ext === 'php') {
        require $file;
        return;
    }

    $mimeMap = [
        'css' => 'text/css; charset=utf-8',
        'js' => 'application/javascript; charset=utf-8',
        'json' => 'application/json; charset=utf-8',
        'png' => 'image/png',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'gif' => 'image/gif',
        'webp' => 'image/webp',
        'svg' => 'image/svg+xml',
        'woff' => 'font/woff',
        'woff2' => 'font/woff2',
        'ttf' => 'font/ttf',
        'eot' => 'application/vnd.ms-fontobject',
        'ico' => 'image/x-icon',
        'txt' => 'text/plain; charset=utf-8',
        'html' => 'text/html; charset=utf-8',
    ];

    if (isset($mimeMap[$ext])) {
        header('Content-Type: ' . $mimeMap[$ext]);
    }

    readfile($file);
    return;
}

if ($path === '/' || $path === '/index.php') {
    require __DIR__ . '/index.php';
    return;
}

http_response_code(404);
echo '404 Not Found';
