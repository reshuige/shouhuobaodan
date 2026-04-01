<?php
require __DIR__ . '/_common.php';
admin_header('银行卡管理');
?>
<div class="admin-main">
  <div class="admin-card">
    <div class="layui-form" style="margin-bottom:10px;display:flex;gap:10px;align-items:center;">
      <input type="text" id="keyword" placeholder="手机号/姓名/银行" class="layui-input" style="max-width:260px;">
      <button class="layui-btn" id="searchBtn">搜索</button>
    </div>
    <div id="bankTable"></div>
  </div>
</div>

<script>
(function () {
  const tableWrap = document.getElementById('bankTable');

  function renderRows(rows) {
    const html = rows.length ? rows.map(function (row) {
      const typeText = row.type === 'alipay' ? '支付宝' : (row.type === 'wechat' ? '微信' : '银行卡');
      const accountText = row.type === 'bank'
        ? (row.bank_card_masked || '-')
        : (row.type === 'alipay'
          ? (row.account_no_masked || row.account_no || '-')
          : (row.wechat_id || row.account_no_masked || '-'));
      return `<tr>
        <td>${row.id}</td>
        <td>${AppUI.escapeHtml(row.user_name)}</td>
        <td>${AppUI.escapeHtml(row.mobile)}</td>
        <td>${AppUI.escapeHtml(typeText)}</td>
        <td>${AppUI.escapeHtml(row.account_name)}</td>
        <td>${AppUI.escapeHtml(row.bank_name)}</td>
        <td>${AppUI.escapeHtml(row.bank_branch)}</td>
        <td>${AppUI.escapeHtml(accountText)}</td>
        <td>${AppUI.escapeHtml(row.reserved_mobile || '-')}</td>
        <td>${row.status == 1 ? '可用' : '停用'}</td>
        <td>${AppUI.escapeHtml(row.created_at)}</td>
      </tr>`;
    }).join('') : '<tr><td colspan="11" style="text-align:center;color:#999;">暂无数据</td></tr>';

    tableWrap.innerHTML = `<table class="layui-table">
      <thead>
        <tr>
          <th>ID</th>
          <th>用户姓名</th>
          <th>手机号</th>
          <th>方式</th>
          <th>开户人</th>
          <th>银行名称</th>
          <th>支行</th>
          <th>账号/卡号</th>
          <th>预留手机</th>
          <th>状态</th>
          <th>添加时间</th>
        </tr>
      </thead>
      <tbody>${html}</tbody>
    </table>`;
  }

  function loadBanks() {
    Api.get('/api/admin/banks/list', {
      keyword: document.getElementById('keyword').value,
      page: 1,
      limit: 100
    }).then(function (res) {
      if (res.code === 401) {
        parent.location.href = '/admin/login.php';
        return;
      }
      if (res.code !== 0) {
        layer.msg(res.msg || '加载失败');
        return;
      }
      renderRows(res.data || []);
    });
  }

  document.getElementById('searchBtn').addEventListener('click', loadBanks);
  loadBanks();
})();
</script>
<?php admin_footer(); ?>
