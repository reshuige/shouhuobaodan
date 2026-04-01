<?php
require_once dirname(__DIR__, 2) . '/app/bootstrap.php';

$serverError = '';
$inputUsername = '';

if (
    $_SERVER['REQUEST_METHOD'] === 'POST'
    || (isset($_GET['username']) && isset($_GET['password']))
) {
    $inputUsername = trim((string) ($_POST['username'] ?? $_GET['username'] ?? ''));
    $inputPassword = (string) ($_POST['password'] ?? $_GET['password'] ?? '');

    if ($inputUsername === '' || $inputPassword === '') {
        $serverError = '账号或密码不能为空';
    } else {
        try {
            $stmt = db()->prepare('SELECT * FROM admins WHERE username = ? LIMIT 1');
            $stmt->execute([$inputUsername]);
            $admin = $stmt->fetch();

            if (!$admin || !password_verify($inputPassword, $admin['password'])) {
                $serverError = '账号或密码错误';
            } elseif ((int) $admin['status'] !== 1) {
                $serverError = '管理员账号已禁用';
            } else {
                $_SESSION['admin_id'] = (int) $admin['id'];
                log_login('admin', (int) $admin['id']);
                header('Location: /admin/index.php');
                exit;
            }
        } catch (Throwable $e) {
            $serverError = config('app.debug', false) ? $e->getMessage() : '登录失败，请稍后再试';
        }
    }
}

require __DIR__ . '/_common.php';
admin_header('后台登录');
?>
<div class="admin-login-page">
    <div class="login-container">
        <div class="login-title">后台管理登录</div>
        <div class="login-subtitle">茅台回收报单系统</div>
        <?php if ($serverError !== ''): ?>
            <div class="error-msg">
                <?php echo htmlspecialchars($serverError, ENT_QUOTES, 'UTF-8'); ?>
            </div>
        <?php endif; ?>
        <form class="layui-form" method="post" action="/admin/login.php">
            <div class="layui-form-item">
                <input type="text" name="username" required placeholder="管理员账号" class="layui-input" value="<?php echo htmlspecialchars($inputUsername, ENT_QUOTES, 'UTF-8'); ?>">
            </div>
            <div class="layui-form-item">
                <input type="password" name="password" required placeholder="管理员密码" class="layui-input">
            </div>
            <button class="layui-btn layui-btn-fluid" lay-submit lay-filter="adminLogin">登录后台</button>
            <div style="margin-top:12px;color:#94a3b8;font-size:12px;text-align:center;">默认账号：admin / Admin@123</div>
        </form>
    </div>
</div>

<script>
(function () {
  const form = document.querySelector('form.layui-form');
  if (!form) {
    return;
  }

  form.addEventListener('submit', function (event) {
    event.preventDefault();
    Api.post('/api/admin/auth/login', AppUI.formToObject(form)).then(function (res) {
      handleApiRes(res, function () {
        location.href = '/admin/index.php';
      }, function () {
        form.submit();
      });
    }).catch(function () {
      form.submit();
    });
  });
})();
</script>
<?php admin_footer(); ?>
