<?php
require __DIR__ . '/_common.php';
h5_header('注册账号');
?>
<div class="h5-header">
    <h2 style="margin:0">注册账号</h2>
    <div style="opacity:.9;margin-top:6px">MVP 验证码固定为 123456</div>
</div>

<div class="card">
    <form class="layui-form" id="regForm">
        <div class="layui-form-item">
            <input type="text" name="mobile" required placeholder="手机号" class="layui-input">
        </div>
        <div class="layui-form-item">
            <input type="text" name="verify_code" required placeholder="短信验证码（123456）" class="layui-input">
        </div>
        <div class="layui-form-item">
            <input type="text" name="name" required placeholder="姓名" class="layui-input">
        </div>
        <div class="layui-form-item">
            <input type="text" name="id_card" required placeholder="身份证号" class="layui-input">
        </div>
        <div class="layui-form-item">
            <input type="password" name="password" required placeholder="登录密码" class="layui-input">
        </div>
        <button class="layui-btn layui-btn-danger layui-btn-fluid" lay-submit lay-filter="regSubmit">注册并登录</button>
        <div style="text-align:center;margin-top:12px;">
            <a href="/h5/login.php">已有账号？去登录</a>
        </div>
    </form>
</div>

<script>
(function () {
  const form = document.getElementById('regForm');
  form.addEventListener('submit', function (event) {
    event.preventDefault();
    Api.post('/api/auth/register', AppUI.formToObject(form)).then(function (res) {
      handleApiRes(res, function () {
        layer.msg('注册成功');
        setTimeout(function () { location.href = '/h5/index.php'; }, 400);
      });
    });
  });
})();
</script>
<?php h5_footer(); ?>
