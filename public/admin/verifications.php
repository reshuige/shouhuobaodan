<?php
require __DIR__ . '/_common.php';
admin_header('实名认证审核');
?>
<div class="admin-main">
  <div class="admin-card">
    <div class="layui-form" style="margin-bottom:10px;display:flex;gap:10px;align-items:center;">
      <select id="status" style="width:220px;">
        <option value="">全部状态</option>
        <option value="pending">待审核</option>
        <option value="approved">已通过</option>
        <option value="rejected">已驳回</option>
      </select>
      <button class="layui-btn" id="searchBtn">筛选</button>
    </div>
    <div id="verifyTable"></div>
  </div>
</div>

<script>
(function () {
  const tableWrap = document.getElementById('verifyTable');

  function renderRows(rows) {
    const html = rows.length ? rows.map(function (d) {
      return `<tr>
        <td>${d.id}</td>
        <td>${d.user_id}</td>
        <td>${AppUI.escapeHtml(d.real_name)}</td>
        <td>${AppUI.escapeHtml(d.mobile)}</td>
        <td>${AppUI.escapeHtml(d.id_card_masked)}</td>
        <td>${AppUI.escapeHtml(d.status)}</td>
        <td>${AppUI.escapeHtml(d.reject_reason || '-')}</td>
        <td>${AppUI.escapeHtml(d.created_at)}</td>
        <td>
          ${d.status === 'pending' ? `<button class="layui-btn layui-btn-xs layui-btn-normal" data-action="pass" data-user-id="${d.user_id}">通过</button>
          <button class="layui-btn layui-btn-xs layui-btn-danger" data-action="reject" data-user-id="${d.user_id}">驳回</button>` : ''}
          <button class="layui-btn layui-btn-xs" data-action="view" data-payload="${encodeURIComponent(JSON.stringify(d))}">查看</button>
        </td>
      </tr>`;
    }).join('') : '<tr><td colspan="9" style="text-align:center;color:#999;">暂无数据</td></tr>';

    tableWrap.innerHTML = `<table class="layui-table">
      <thead>
        <tr>
          <th>ID</th>
          <th>用户ID</th>
          <th>姓名</th>
          <th>手机号</th>
          <th>身份证(脱敏)</th>
          <th>状态</th>
          <th>驳回原因</th>
          <th>提交时间</th>
          <th>操作</th>
        </tr>
      </thead>
      <tbody>${html}</tbody>
    </table>`;
  }

  function loadList() {
    Api.get('/api/admin/verifications/list', {
      status: document.getElementById('status').value,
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

  function review(userId, status, rejectReason) {
    Api.post('/api/admin/verifications/review', {
      user_id: userId,
      status: status,
      reject_reason: rejectReason || ''
    }).then(function (res) {
      if (res.code === 0) {
        layer.msg(status === 'approved' ? '已通过' : '已驳回');
        loadList();
        return;
      }
      layer.msg(res.msg || '操作失败');
    });
  }

  document.getElementById('searchBtn').addEventListener('click', loadList);
  tableWrap.addEventListener('click', function (event) {
    const target = event.target.closest('button[data-action]');
    if (!target) {
      return;
    }
    const action = target.dataset.action;
    if (action === 'view') {
      const d = JSON.parse(decodeURIComponent(target.dataset.payload || '{}'));
      layer.open({
        title: '实名认证资料 #' + d.user_id,
        area: ['720px', '580px'],
        content: `<div style="padding:16px;line-height:1.8;">
          <div><b>姓名：</b>${AppUI.escapeHtml(d.real_name)}</div>
          <div><b>手机号：</b>${AppUI.escapeHtml(d.mobile)}</div>
          <div><b>身份证：</b>${AppUI.escapeHtml(d.id_card_masked)}</div>
          <div><b>正面：</b>${d.id_card_front ? '<a target="_blank" href="' + d.id_card_front + '">查看</a>' : '-'}</div>
          <div><b>反面：</b>${d.id_card_back ? '<a target="_blank" href="' + d.id_card_back + '">查看</a>' : '-'}</div>
          <div><b>手持：</b>${d.handheld_id_card ? '<a target="_blank" href="' + d.handheld_id_card + '">查看</a>' : '-'}</div>
          <div><b>状态：</b>${AppUI.escapeHtml(d.status)}</div>
          <div><b>驳回原因：</b>${AppUI.escapeHtml(d.reject_reason || '-')}</div>
        </div>`
      });
      return;
    }

    const userId = Number(target.dataset.userId || 0);
    if (action === 'pass') {
      review(userId, 'approved', '');
      return;
    }
    if (action === 'reject') {
      layer.prompt({ title: '请输入驳回原因' }, function (value) {
        review(userId, 'rejected', value);
      });
    }
  });

  loadList();
})();
</script>
<?php admin_footer(); ?>
