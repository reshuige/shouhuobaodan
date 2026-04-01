<?php
?><!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>茅台回收报单系统</title>
    <link rel="stylesheet" href="/assets/css/common.css?v=<?php echo is_file(__DIR__ . '/assets/css/common.css') ? filemtime(__DIR__ . '/assets/css/common.css') : time(); ?>">
    <style>
        body { background:#f6f7fb; padding:24px; }
        .card { max-width:640px; margin:40px auto; background:#fff; border-radius:16px; padding:28px; box-shadow:0 8px 20px rgba(0,0,0,.06); }
        .title { color:#8e1f1f; font-size:28px; margin-bottom:10px; }
        .sub { color:#666; margin-bottom:24px; }
        .btns a { margin-right:12px; }
    </style>
</head>
<body>
<div class="card">
    <div class="title">茅台酒回收报单系统</div>
    <div class="sub">MVP 已就绪：H5 用户端 + 后台管理端</div>
    <div class="btns">
        <a class="layui-btn layui-btn-danger" href="/h5/index.php">进入用户端 H5</a>
        <a class="layui-btn layui-btn-normal" href="/admin/login.php">进入后台管理</a>
    </div>
</div>
</body>
</html>
