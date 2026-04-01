<?php
return [
    'app' => [
        'name' => '茅台回收报单系统',
        'debug' => true,
        'timezone' => 'Asia/Shanghai',
        'upload_dir' => __DIR__ . '/../public/uploads',
        'upload_url_prefix' => '/uploads',
    ],
    'db' => [
        'host' => '127.0.0.1',
        'port' => 3306,
        'dbname' => 'baodan',
        'username' => 'baodan',
        'password' => '4bzJFytacwjxBZMD',
        'charset' => 'utf8mb4',
    ],
    'security' => [
        'fake_sms_code' => '123456',
        'upload_max_size' => 2 * 1024 * 1024,
    ],
];
