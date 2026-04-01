<?php
require __DIR__ . '/_common.php';
admin_header('已经入库');
?>
<div class="admin-main">
  <div class="admin-card">
    <div class="layui-form layui-row layui-col-space10" style="margin-bottom:10px;">
      <div class="layui-col-md3"><input type="text" id="keyword" placeholder="报单号/手机号/姓名" class="layui-input"></div>
      <div class="layui-col-md2"><button class="layui-btn" id="searchBtn">搜索</button></div>
    </div>
    <div id="inboundTable"></div>
  </div>
</div>

<script>
const ORDER_STATUS_TEXT = {
  pending_review: '待审核',
  stored: '入库审核',
  qc_done: '已经入库',
  completed: '等待打款',
  cancelled: '已驳回'
};

(function () {
  const tableWrap = document.getElementById('inboundTable');

  function renderRows(rows) {
    const html = rows.length ? rows.map(function (d) {
      return `<tr>
        <td>${d.id}</td>
        <td>${AppUI.escapeHtml(d.order_no)}</td>
        <td>${AppUI.escapeHtml(d.user_name)}</td>
        <td>${AppUI.escapeHtml(d.mobile)}</td>
        <td>${AppUI.escapeHtml(d.product_name_snapshot)}</td>
        <td>${d.quantity}</td>
        <td>¥${Number(d.estimated_amount || 0).toFixed(2)}</td>
        <td>${d.final_amount ? ('¥' + Number(d.final_amount).toFixed(2)) : '-'}</td>
        <td>${AppUI.escapeHtml(d.inventory_status || '-')}</td>
        <td>${AppUI.escapeHtml(d.inbound_remark || '-')}</td>
        <td>${AppUI.escapeHtml(d.inbound_checked_at || '-')}</td>
        <td>
          <button class="layui-btn layui-btn-xs" data-action="detail" data-id="${d.id}">详情</button>
          <button class="layui-btn layui-btn-xs layui-btn-normal" data-action="audit" data-payload="${encodeURIComponent(JSON.stringify(d))}">打款审核</button>
        </td>
      </tr>`;
    }).join('') : '<tr><td colspan="12" style="text-align:center;color:#999;">暂无已入库订单</td></tr>';

    tableWrap.innerHTML = `<table class="layui-table">
      <thead>
        <tr>
          <th>ID</th>
          <th>报单编号</th>
          <th>用户姓名</th>
          <th>手机号</th>
          <th>酒品</th>
          <th>数量</th>
          <th>预计金额</th>
          <th>结算金额</th>
          <th>库存情况</th>
          <th>到货备注</th>
          <th>入库时间</th>
          <th>操作</th>
        </tr>
      </thead>
      <tbody>${html}</tbody>
    </table>`;
  }

  function loadRows() {
    Api.get('/api/admin/orders/list', {
      keyword: document.getElementById('keyword').value,
      status: 'qc_done',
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

  function openAudit(data) {
    layer.open({
      title: '打款审核 - ' + data.order_no,
      area: ['520px', '420px'],
      content: `<div style="padding:16px;" class="layui-form">
        <div class="layui-form-item"><label>报单编号</label><input class="layui-input" value="${AppUI.escapeHtml(data.order_no)}" disabled></div>
        <div class="layui-form-item"><label>库存情况</label><input class="layui-input" value="${AppUI.escapeHtml(data.inventory_status || '-')}" disabled></div>
        <div class="layui-form-item"><label>结算金额</label><input class="layui-input" type="number" id="finalAmount" value="${data.final_amount || data.estimated_amount || ''}" placeholder="审核后进入等待打款"></div>
        <div class="layui-form-item"><label>审核备注</label><textarea class="layui-textarea" id="remark" placeholder="可填写扣款、补贴、破损说明"></textarea></div>
      </div>`,
      btn: ['确认进入等待打款', '取消'],
      yes: function (index) {
        Api.post('/api/admin/orders/update', {
          id: data.id,
          status: 'completed',
          final_amount: document.getElementById('finalAmount').value,
          remark: document.getElementById('remark').value
        }).then(function (res) {
          if (res.code === 0) {
            layer.msg('已进入等待打款');
            layer.close(index);
            loadRows();
            return;
          }
          layer.msg(res.msg || '处理失败');
        });
      }
    });
  }

  function showDetail(id) {
    window.location.href = '/admin/orders.php?status=qc_done&focus=' + encodeURIComponent(id);
  }

  document.getElementById('searchBtn').addEventListener('click', loadRows);
  tableWrap.addEventListener('click', function (event) {
    const target = event.target.closest('button[data-action]');
    if (!target) return;
    if (target.dataset.action === 'detail') {
      showDetail(Number(target.dataset.id || 0));
      return;
    }
    if (target.dataset.action === 'audit') {
      openAudit(JSON.parse(decodeURIComponent(target.dataset.payload || '{}')));
    }
  });

  loadRows();
})();
</script>
<?php admin_footer(); ?>
