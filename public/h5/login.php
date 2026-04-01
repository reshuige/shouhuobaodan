<?php
require __DIR__ . '/_common.php';
h5_header('用户登录');
?>
<div class="h5-header">
    <h2 style="margin:0">用户登录</h2>
    <div style="opacity:.9;margin-top:6px">手机号 + 密码登录</div>
</div>

<div class="card">
    <form class="layui-form" id="loginForm">
        <div class="layui-form-item">
            <input type="text" name="mobile" required placeholder="手机号" autocomplete="off" class="layui-input">
        </div>
        <div class="layui-form-item">
            <input type="password" name="password" required placeholder="密码" autocomplete="off" class="layui-input">
        </div>
        <button class="layui-btn layui-btn-danger layui-btn-fluid" lay-submit lay-filter="loginSubmit">登录</button>
        <div style="text-align:center;margin-top:12px;">
            <a href="/h5/register.php">还没账号？去注册</a>
        </div>
    </form>
</div>

<script>
(function () {
  const form = document.getElementById('loginForm');
  form.addEventListener('submit', function (event) {
    event.preventDefault();
    Api.post('/api/auth/login', AppUI.formToObject(form)).then(function (res) {
      handleApiRes(res, function () {
        layer.msg('登录成功');
        setTimeout(function () { location.href = '/h5/index.php'; }, 400);
      });
    });
  });
})();
</script>
<?php h5_footer(); ?>
