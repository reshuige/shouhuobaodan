<?php
declare(strict_types=1);

$rootPath = dirname(__DIR__);
$configPath = $rootPath . '/config/config.php';
$configExamplePath = $rootPath . '/config/config.example.php';
$schemaPath = $rootPath . '/database/schema.sql';
$lockFile = $rootPath . '/database/install.lock';

$message = '';
$error = '';

if (!extension_loaded('pdo_mysql')) {
    $error = '未检测到 pdo_mysql 扩展，请先安装并启用。';
}

function split_sql_statements(string $sql): array
{
    $lines = preg_split('/\r\n|\r|\n/', $sql) ?: [];
    $statements = [];
    $buffer = '';
    $inBlockComment = false;

    foreach ($lines as $line) {
        $trimmed = trim($line);
        if ($trimmed === '') {
            continue;
        }

        if ($inBlockComment) {
            if (strpos($trimmed, '*/') !== false) {
                $inBlockComment = false;
            }
            continue;
        }

        if (strpos($trimmed, '/*') === 0) {
            if (strpos($trimmed, '*/') === false) {
                $inBlockComment = true;
            }
            continue;
        }

        if (strpos($trimmed, '--') === 0 || strpos($trimmed, '#') === 0) {
            continue;
        }

        $buffer .= $line . "\n";

        if (substr(rtrim($line), -1) === ';') {
            $stmt = trim($buffer);
            if ($stmt !== '') {
                $statements[] = $stmt;
            }
            $buffer = '';
        }
    }

    $tail = trim($buffer);
    if ($tail !== '') {
        $statements[] = $tail;
    }

    return $statements;
}

function write_config_file(string $configPath, string $configExamplePath, array $dbConfig, string $rootPath): void
{
    $base = [];
    if (is_file($configPath)) {
        $base = require $configPath;
    } elseif (is_file($configExamplePath)) {
        $base = require $configExamplePath;
    }

    if (!is_array($base)) {
        $base = [];
    }

    if (!isset($base['app']) || !is_array($base['app'])) {
        $base['app'] = [
            'name' => '茅台回收报单系统',
            'debug' => true,
            'timezone' => 'Asia/Shanghai',
            'upload_dir' => $rootPath . '/public/uploads',
            'upload_url_prefix' => '/uploads',
        ];
    }

    if (!isset($base['security']) || !is_array($base['security'])) {
        $base['security'] = [
            'fake_sms_code' => '123456',
            'upload_max_size' => 2 * 1024 * 1024,
        ];
    }

    $base['db'] = $dbConfig;

    $content = "<?php\nreturn " . var_export($base, true) . ";\n";
    if (file_put_contents($configPath, $content) === false) {
        throw new RuntimeException('写入 config/config.php 失败');
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $error === '') {
    if (is_file($lockFile) && empty($_POST['force_install'])) {
        $error = '检测到已安装锁文件（database/install.lock）。如需重装，请勾选“强制重新安装”。';
    } else {
        $dbHost = trim($_POST['db_host'] ?? '127.0.0.1');
        $dbPort = (int) ($_POST['db_port'] ?? 3306);
        $dbName = trim($_POST['db_name'] ?? 'baodan');
        $dbUser = trim($_POST['db_user'] ?? '');
        $dbPass = (string) ($_POST['db_pass'] ?? '');
        $dbCharset = trim($_POST['db_charset'] ?? 'utf8mb4');

        try {
            if (!is_file($schemaPath)) {
                throw new RuntimeException('未找到 database/schema.sql');
            }

            if ($dbHost === '' || $dbPort <= 0 || $dbName === '' || $dbUser === '') {
                throw new RuntimeException('请完整填写数据库连接信息');
            }

            if (!preg_match('/^[A-Za-z0-9_]+$/', $dbName)) {
                throw new RuntimeException('数据库名仅支持字母、数字、下划线');
            }

            $pdo = new PDO(
                sprintf('mysql:host=%s;port=%d;charset=%s', $dbHost, $dbPort, $dbCharset),
                $dbUser,
                $dbPass,
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false,
                ]
            );

            $pdo->exec("CREATE DATABASE IF NOT EXISTS `{$dbName}` DEFAULT CHARACTER SET {$dbCharset} COLLATE {$dbCharset}_unicode_ci");
            $pdo->exec("USE `{$dbName}`");

            $sql = file_get_contents($schemaPath);
            if ($sql === false) {
                throw new RuntimeException('读取 schema.sql 失败');
            }

            $sql = preg_replace('/CREATE DATABASE IF NOT EXISTS\\s+[^;]+;/i', "CREATE DATABASE IF NOT EXISTS `{$dbName}` DEFAULT CHARACTER SET {$dbCharset} COLLATE {$dbCharset}_unicode_ci;", $sql);
            $sql = preg_replace('/USE\\s+[^;]+;/i', "USE `{$dbName}`;", $sql);

            $statements = split_sql_statements($sql);
            if (!$statements) {
                throw new RuntimeException('schema.sql 没有可执行 SQL');
            }

            foreach ($statements as $index => $statement) {
                try {
                    $pdo->exec($statement);
                } catch (Throwable $e) {
                    $preview = mb_substr($statement, 0, 120);
                    throw new RuntimeException('SQL执行失败（第' . ($index + 1) . '条）：' . $preview . '...；错误：' . $e->getMessage());
                }
            }

            write_config_file($configPath, $configExamplePath, [
                'host' => $dbHost,
                'port' => $dbPort,
                'dbname' => $dbName,
                'username' => $dbUser,
                'password' => $dbPass,
                'charset' => $dbCharset,
            ], $rootPath);

            if (file_put_contents($lockFile, 'installed_at=' . date('Y-m-d H:i:s') . PHP_EOL) === false) {
                throw new RuntimeException('安装成功，但写入锁文件失败，请检查目录权限');
            }

            $message = '安装完成：数据库已导入，配置文件已写入，锁文件已生成。';
        } catch (Throwable $e) {
            $error = $e->getMessage();
        }
    }
}

$defaultDb = [
    'host' => '127.0.0.1',
    'port' => 3306,
    'dbname' => 'baodan',
    'username' => 'root',
    'password' => '',
    'charset' => 'utf8mb4',
];

if (is_file($configPath)) {
    $cfg = require $configPath;
    if (isset($cfg['db']) && is_array($cfg['db'])) {
        $defaultDb = array_merge($defaultDb, $cfg['db']);
    }
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>系统安装 - 茅台回收报单系统</title>
    <link rel="stylesheet" href="/assets/css/common.css?v=<?php echo is_file(__DIR__ . '/assets/css/common.css') ? filemtime(__DIR__ . '/assets/css/common.css') : time(); ?>">
    <style>
        body { background: #f5f6fa; margin: 0; padding: 24px; font-family: -apple-system,BlinkMacSystemFont,'Segoe UI',sans-serif; }
        .wrap { max-width: 820px; margin: 0 auto; }
        .card { background: #fff; border-radius: 14px; box-shadow: 0 6px 20px rgba(0,0,0,.06); padding: 22px; }
        .title { color: #9a1a1a; margin: 0 0 6px; }
        .desc { color: #666; margin: 0 0 18px; }
        .tips { margin-top: 14px; color: #666; font-size: 13px; line-height: 1.7; }
        .ok { border: 1px solid #d4f5dd; background: #f0fff4; color: #1f8b4c; border-radius: 8px; padding: 12px; margin-bottom: 14px; }
        .err { border: 1px solid #ffd7d7; background: #fff4f4; color: #b62222; border-radius: 8px; padding: 12px; margin-bottom: 14px; }
        .lock { color: #e67e22; font-size: 13px; margin-bottom: 12px; }
        .footer-link { margin-top: 12px; }
    </style>
</head>
<body>
<div class="wrap">
    <div class="card">
        <h2 class="title">数据库安装向导</h2>
        <p class="desc">自动导入 schema.sql，生成基础数据，并写入 config/config.php</p>

        <?php if (is_file($lockFile)): ?>
            <div class="lock">已检测到安装锁文件：<?php echo htmlspecialchars($lockFile); ?>。默认阻止重复安装。</div>
        <?php endif; ?>

        <?php if ($message !== ''): ?>
            <div class="ok"><?php echo htmlspecialchars($message); ?></div>
            <div class="footer-link">
                <a class="layui-btn layui-btn-danger" href="/admin/login.php">进入后台登录</a>
                <a class="layui-btn layui-btn-primary" href="/h5/login.php">进入用户端登录</a>
            </div>
        <?php endif; ?>

        <?php if ($error !== ''): ?>
            <div class="err"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>

        <form class="layui-form" method="post">
            <div class="layui-row layui-col-space16">
                <div class="layui-col-md6">
                    <label class="layui-form-label" style="width:110px;">数据库地址</label>
                    <div class="layui-input-block" style="margin-left:125px;">
                        <input type="text" name="db_host" required lay-verify="required" autocomplete="off" class="layui-input" value="<?php echo htmlspecialchars((string) $defaultDb['host']); ?>">
                    </div>
                </div>
                <div class="layui-col-md6">
                    <label class="layui-form-label" style="width:110px;">数据库端口</label>
                    <div class="layui-input-block" style="margin-left:125px;">
                        <input type="number" name="db_port" required lay-verify="required|number" autocomplete="off" class="layui-input" value="<?php echo htmlspecialchars((string) $defaultDb['port']); ?>">
                    </div>
                </div>
                <div class="layui-col-md6">
                    <label class="layui-form-label" style="width:110px;">数据库名</label>
                    <div class="layui-input-block" style="margin-left:125px;">
                        <input type="text" name="db_name" required lay-verify="required" autocomplete="off" class="layui-input" value="<?php echo htmlspecialchars((string) $defaultDb['dbname']); ?>">
                    </div>
                </div>
                <div class="layui-col-md6">
                    <label class="layui-form-label" style="width:110px;">字符集</label>
                    <div class="layui-input-block" style="margin-left:125px;">
                        <input type="text" name="db_charset" required lay-verify="required" autocomplete="off" class="layui-input" value="<?php echo htmlspecialchars((string) $defaultDb['charset']); ?>">
                    </div>
                </div>
                <div class="layui-col-md6">
                    <label class="layui-form-label" style="width:110px;">数据库账号</label>
                    <div class="layui-input-block" style="margin-left:125px;">
                        <input type="text" name="db_user" required lay-verify="required" autocomplete="off" class="layui-input" value="<?php echo htmlspecialchars((string) $defaultDb['username']); ?>">
                    </div>
                </div>
                <div class="layui-col-md6">
                    <label class="layui-form-label" style="width:110px;">数据库密码</label>
                    <div class="layui-input-block" style="margin-left:125px;">
                        <input type="password" name="db_pass" autocomplete="off" class="layui-input" value="<?php echo htmlspecialchars((string) $defaultDb['password']); ?>">
                    </div>
                </div>
            </div>

            <div class="layui-form-item" style="margin-top: 14px;">
                <div class="layui-input-block" style="margin-left:0;">
                    <input type="checkbox" name="force_install" title="强制重新安装（会重建表并清空现有数据）">
                </div>
            </div>

            <div class="layui-form-item">
                <button class="layui-btn layui-btn-danger" type="submit">开始安装</button>
                <a class="layui-btn layui-btn-primary" href="/">返回首页</a>
            </div>
        </form>

        <div class="tips">
            <div>1. 重复安装会清空业务数据，生产环境谨慎使用。</div>
            <div>2. 安装完成后建议删除或改名当前文件：<code>public/install.php</code>。</div>
            <div>3. 默认管理员账号：<code>admin</code>，密码：<code>Admin@123</code>。</div>
        </div>
    </div>
</div>
</body>
</html>
