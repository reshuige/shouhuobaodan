<?php
require __DIR__ . '/_common.php';
admin_header('后台管理');
?>
<div class="layui-layout layui-layout-admin">
  <div class="layui-header">
    <div class="layui-logo">茅台回收报单后台</div>
    <div class="header-announcement">报单、审核、打款一体化管理</div>
    <ul class="layui-nav layui-layout-right">
      <li class="layui-nav-item" id="adminName"><a href="javascript:;">管理员</a></li>
      <li class="layui-nav-item"><a href="javascript:;" id="logoutBtn">退出</a></li>
    </ul>
  </div>

  <div class="layui-side layui-bg-black">
    <div class="layui-side-scroll">
      <ul class="layui-nav layui-nav-tree" lay-filter="menu">
        <li class="layui-nav-item layui-this"><a data-src="/admin/dashboard.php" href="/admin/dashboard.php">控制台</a></li>
        <li class="layui-nav-item admin-nav-group">
          <span class="admin-nav-label">用户管理</span>
          <div class="admin-nav-children">
            <a data-src="/admin/users.php" href="/admin/users.php">用户</a>
            <a data-src="/admin/verifications.php" href="/admin/verifications.php">实名审核</a>
            <a data-src="/admin/wechat_registry.php" href="/admin/wechat_registry.php">微信号登记</a>
          </div>
        </li>
        <li class="layui-nav-item admin-nav-group">
          <span class="admin-nav-label">业务管理</span>
          <div class="admin-nav-children">
            <a data-src="/admin/orders.php" href="/admin/orders.php">报单管理</a>
            <a data-src="/admin/inbound_orders.php" href="/admin/inbound_orders.php">已经入库</a>
            <a data-src="/admin/payments.php" href="/admin/payments.php">等待打款</a>
            <a data-src="/admin/inventory.php" href="/admin/inventory.php">库存管理</a>
          </div>
        </li>
        <li class="layui-nav-item admin-nav-group">
          <span class="admin-nav-label">基础设置</span>
          <div class="admin-nav-children">
            <a data-src="/admin/quotes.php" href="/admin/quotes.php">行情品类</a>
            <a data-src="/admin/addresses.php" href="/admin/addresses.php">收货地址</a>
            <a data-src="/admin/settings.php" href="/admin/settings.php">系统设置</a>
          </div>
        </li>
      </ul>
    </div>
  </div>

  <div class="layui-body">
    <div class="admin-body-wrap">
      <iframe id="contentFrame" src="/admin/dashboard.php" frameborder="0"></iframe>
    </div>
  </div>

  <div class="layui-footer">
    茅台回收报单系统后台
  </div>
</div>

<script>
(function () {
  function bindMenuClick() {
    document.querySelectorAll('[data-src]').forEach(function (el) {
      el.addEventListener('click', function (e) {
        e.preventDefault();
        var src = el.getAttribute('data-src');
        if (src) {
          document.getElementById('contentFrame').src = src;
          document.querySelectorAll('.layui-nav-tree .layui-nav-item, .admin-nav-children a').forEach(function (item) {
            item.classList.remove('layui-this');
          });
          el.classList.add('layui-this');
          var parent = el.closest('.layui-nav-item');
          if (parent) {
            parent.classList.add('layui-this');
          }
        }
      });
    });
  }

  function bindLogout() {
    var logoutBtn = document.getElementById('logoutBtn');
    if (!logoutBtn) return;
    logoutBtn.addEventListener('click', function () {
      Api.post('/api/admin/auth/logout').then(function () {
        location.href = '/admin/login.php';
      }).catch(function () {
        location.href = '/admin/login.php';
      });
    });
  }

  function loadAdminInfo() {
    Api.get('/api/admin/me').then(function (res) {
      if (res.code !== 0) {
        location.href = '/admin/login.php';
        return;
      }
      document.getElementById('adminName').innerHTML = '<a href="javascript:;">' + res.data.username + '（' + res.data.role + '）</a>';
    }).catch(function () {
      // 不阻断菜单点击
    });
  }

  function init() {
    bindMenuClick();
    bindLogout();
    loadAdminInfo();
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();
</script>
<?php admin_footer(); ?>
