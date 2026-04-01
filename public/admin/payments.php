<?php
require __DIR__ . '/_common.php';
admin_header('等待打款');
?>
<div class="admin-main">
  <div class="admin-card">
    <div class="layui-form layui-row layui-col-space10" style="margin-bottom:10px;">
      <div class="layui-col-md3"><input type="text" id="keyword" placeholder="打款号/报单号/手机号/姓名/卡号" class="layui-input"></div>
      <div class="layui-col-md2">
        <select id="status">
          <option value="pending">待打款</option>
          <option value="">全部状态</option>
          <option value="paid">已打款</option>
          <option value="failed">失败</option>
        </select>
      </div>
      <div class="layui-col-md2"><button class="layui-btn" id="searchBtn">搜索</button></div>
      <div class="layui-col-md2"><button class="layui-btn layui-btn-danger" id="addBtn">新增打款</button></div>
      <div class="layui-col-md2"><button class="layui-btn layui-btn-primary" id="syncBtn">补建等待打款单</button></div>
      <div class="layui-col-md2"><button class="layui-btn layui-btn-normal" id="exportBtn">导出打款信息</button></div>
    </div>
    <div id="paymentSummary" class="admin-summary-grid" style="margin-bottom:12px;"></div>
    <div id="paymentTable"></div>
  </div>
</div>

<script>
(function () {
  const tableWrap = document.getElementById('paymentTable');
  const summaryWrap = document.getElementById('paymentSummary');
  const urlParams = new URLSearchParams(window.location.search);
  let currentRows = [];
  const PAYMENT_STATUS_TEXT = {
    pending: '待打款',
    paid: '已打款',
    failed: '打款失败'
  };
  const ORDER_STATUS_TEXT = {
    pending_review: '待审核',
    stored: '入库审核',
    qc_done: '已经入库',
    completed: '等待打款',
    cancelled: '已驳回'
  };

  if (urlParams.get('keyword')) {
    document.getElementById('keyword').value = urlParams.get('keyword');
  }
  if (urlParams.get('status')) {
    document.getElementById('status').value = urlParams.get('status');
  } else {
    document.getElementById('status').value = 'pending';
  }

  function bankCopyText(d) {
    const detailLine = d.payout_type === 'bank'
      ? ('银行卡号：' + (d.bank_card_no || '-'))
      : (d.payout_type === 'alipay'
        ? ('支付宝账号：' + (d.account_no || '-') + ' 收款码：' + (d.qr_image_url || '-'))
        : ('微信号：' + (d.wechat_id || '-') + ' 收款码：' + (d.qr_image_url || '-')));
    return [
      '用户姓名：' + (d.user_name || '-'),
      '用户手机号：' + (d.mobile || '-'),
      '收款方式：' + (d.payout_type_text || '-'),
      '开户人：' + (d.account_name || '-'),
      '银行：' + ((d.bank_name || '-') + ' ' + (d.bank_branch || '')),
      detailLine,
      '预留手机号：' + (d.reserved_mobile || '-'),
      '应打金额：¥' + Number(d.should_amount || 0).toFixed(2),
      '报单编号：' + (d.order_no || '-')
    ].join('\n');
  }

  function copyText(text, successMessage) {
    if (navigator.clipboard && window.isSecureContext) {
      navigator.clipboard.writeText(text).then(function () {
        layer.msg(successMessage || '已复制');
      }, function () {
        window.prompt('请手动复制：', text);
      });
      return;
    }
    window.prompt('请手动复制：', text);
  }

  function csvEscape(value) {
    const text = String(value == null ? '' : value);
    return '"' + text.replace(/"/g, '""') + '"';
  }

  function exportRows(rows) {
    if (!rows.length) {
      layer.msg('暂无可导出的打款信息');
      return;
    }
    const headers = ['打款编号', '报单编号', '用户姓名', '手机号', '收款方式', '开户人', '银行', '账号', '应打金额', '订单状态', '打款状态', '备注'];
    const lines = [headers.map(csvEscape).join(',')];
    rows.forEach(function (d) {
      const accountText = d.bank_card_no || d.account_no || d.wechat_id || d.qr_image_url || '';
      lines.push([
        d.payment_no || '',
        d.order_no || '',
        d.user_name || '',
        d.mobile || '',
        d.payout_type_text || '',
        d.account_name || '',
        ((d.bank_name || '') + ' ' + (d.bank_branch || '')).trim(),
        accountText,
        Number(d.should_amount || 0).toFixed(2),
        ORDER_STATUS_TEXT[d.order_status] || d.order_status || '',
        PAYMENT_STATUS_TEXT[d.status] || d.status || '',
        d.remark || ''
      ].map(csvEscape).join(','));
    });
    const blob = new Blob(["\uFEFF" + lines.join('\n')], { type: 'text/csv;charset=utf-8;' });
    const link = document.createElement('a');
    const url = URL.createObjectURL(blob);
    link.href = url;
    link.download = '等待打款导出_' + new Date().toISOString().slice(0, 19).replace(/[:T]/g, '-') + '.csv';
    document.body.appendChild(link);
    link.click();
    link.remove();
    URL.revokeObjectURL(url);
  }

  function renderSummary(rows) {
    const summary = rows.reduce(function (acc, row) {
      const key = row.status || 'unknown';
      acc[key] = acc[key] || { count: 0, amount: 0 };
      acc[key].count += 1;
      acc[key].amount += Number(row.should_amount || 0);
      return acc;
    }, {});
    const cards = [
      ['pending', '待打款', '#fff7ed'],
      ['failed', '失败待处理', '#fff1f2'],
      ['paid', '已打款', '#eff6ff']
    ].map(function (item) {
      const data = summary[item[0]] || { count: 0, amount: 0 };
      return `<div class="admin-summary-card" style="background:${item[2]};">
        <div class="label">${item[1]}</div>
        <div class="value">${data.count} 笔</div>
        <div class="sub">金额 ¥${data.amount.toFixed(2)}</div>
      </div>`;
    }).join('');
    summaryWrap.innerHTML = cards;
  }

  function renderRows(rows) {
    const html = rows.length ? rows.map(function (d) {
      const rowClass = d.status === 'pending' ? ' class="admin-priority-row"' : '';
      const actionButtons = [
        `<button class="layui-btn layui-btn-xs layui-btn-primary" data-action="copy" data-payload="${encodeURIComponent(JSON.stringify(d))}">复制收款</button>`,
        `<button class="layui-btn layui-btn-xs" data-action="edit" data-payload="${encodeURIComponent(JSON.stringify(d))}">编辑</button>`
      ];
      if (d.status === 'pending') {
        actionButtons.unshift(`<button class="layui-btn layui-btn-xs layui-btn-warm" data-action="pay" data-payload="${encodeURIComponent(JSON.stringify(d))}">打款完成</button>`);
      }
      return `<tr${rowClass}>
        <td>${d.id}</td>
        <td>${AppUI.escapeHtml(d.payment_no)}</td>
        <td>${AppUI.escapeHtml(d.order_no || '-')}</td>
        <td>${AppUI.escapeHtml(d.user_name || '-')}</td>
        <td>${AppUI.escapeHtml(d.mobile || '-')}</td>
        <td>${AppUI.escapeHtml(d.payout_type_text || '-')}</td>
        <td>${AppUI.escapeHtml(d.account_name || '-')}</td>
        <td>${AppUI.escapeHtml((d.bank_name || '-') + ' ' + (d.bank_branch || ''))}</td>
        <td>${AppUI.escapeHtml(d.bank_card_masked || d.account_no_masked || d.wechat_id || '-')}</td>
        <td>${AppUI.escapeHtml(d.should_amount)}</td>
        <td>${AppUI.escapeHtml(d.actual_amount)}</td>
        <td>${AppUI.escapeHtml(ORDER_STATUS_TEXT[d.order_status] || d.order_status || '-')}</td>
        <td>${AppUI.escapeHtml(d.payment_method)}</td>
        <td>${AppUI.escapeHtml(d.payment_time || '-')}</td>
        <td>${AppUI.escapeHtml(PAYMENT_STATUS_TEXT[d.status] || d.status)}</td>
        <td>${AppUI.escapeHtml(d.remark || '-')}</td>
        <td>${actionButtons.join(' ')}</td>
      </tr>`;
    }).join('') : '<tr><td colspan="17" style="text-align:center;color:#999;">暂无数据</td></tr>';

    tableWrap.innerHTML = `<table class="layui-table">
      <thead>
        <tr>
          <th>ID</th>
          <th>打款编号</th>
          <th>报单编号</th>
          <th>用户姓名</th>
          <th>手机号</th>
          <th>方式</th>
          <th>开户人</th>
          <th>银行</th>
          <th>银行卡</th>
          <th>应打金额</th>
          <th>实打金额</th>
          <th>订单状态</th>
          <th>方式</th>
          <th>打款时间</th>
          <th>状态</th>
          <th>备注</th>
          <th>操作</th>
        </tr>
      </thead>
      <tbody>${html}</tbody>
    </table>`;
  }

  function loadPayments() {
    Api.get('/api/admin/payments/list', {
      keyword: document.getElementById('keyword').value,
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
      const rows = res.data || [];
      currentRows = rows;
      renderSummary(rows);
      renderRows(rows);
    });
  }

  function datetimeValue(value) {
    return value ? String(value).replace(' ', 'T').slice(0, 16) : '';
  }

  function nowDatetimeLocal() {
    const date = new Date();
    const pad = function (value) { return String(value).padStart(2, '0'); };
    return date.getFullYear() + '-' + pad(date.getMonth() + 1) + '-' + pad(date.getDate()) + 'T' + pad(date.getHours()) + ':' + pad(date.getMinutes());
  }

  function openForm(data, mode) {
    const d = data || {};
    const isQuickPay = mode === 'pay';
    const defaultStatus = isQuickPay ? 'paid' : (d.status || 'pending');
    const defaultAmount = d.actual_amount || d.should_amount || '';
    const defaultTime = isQuickPay ? nowDatetimeLocal() : datetimeValue(d.payment_time);
    layer.open({
      title: (data ? '编辑' : '新增') + '打款记录',
      area: ['560px', '600px'],
      content: `<div style="padding:16px;" class="layui-form">
        <input type="hidden" id="id" value="${d.id || ''}">
        <div class="layui-form-item"><input class="layui-input" id="order_id" value="${d.order_id || ''}" placeholder="关联报单ID"></div>
        <div class="layui-form-item"><input class="layui-input" id="should_amount" value="${d.should_amount || ''}" placeholder="应打金额"></div>
        <div class="layui-form-item"><input class="layui-input" id="actual_amount" value="${defaultAmount}" placeholder="实打金额"></div>
        <div class="layui-form-item"><input class="layui-input" id="payment_method" value="${d.payment_method || 'bank_transfer'}" placeholder="打款方式"></div>
        <div class="layui-form-item"><input class="layui-input" type="datetime-local" id="payment_time" value="${defaultTime}"></div>
        <div class="layui-form-item">
          <select id="pay_status" class="layui-input">
            <option value="pending" ${defaultStatus === 'pending' ? 'selected' : ''}>待打款</option>
            <option value="paid" ${defaultStatus === 'paid' ? 'selected' : ''}>已打款</option>
            <option value="failed" ${defaultStatus === 'failed' ? 'selected' : ''}>失败</option>
          </select>
        </div>
        <div class="layui-form-item"><textarea class="layui-textarea" id="remark" placeholder="备注">${AppUI.escapeHtml(d.remark || '')}</textarea></div>
      </div>`,
      btn: ['保存', '取消'],
      yes: function (index) {
        const rawTime = document.getElementById('payment_time').value;
        const payload = {
          id: document.getElementById('id').value,
          order_id: document.getElementById('order_id').value,
          should_amount: document.getElementById('should_amount').value,
          actual_amount: document.getElementById('actual_amount').value,
          payment_method: document.getElementById('payment_method').value,
          payment_time: rawTime ? rawTime.replace('T', ' ') + ':00' : '',
          status: document.getElementById('pay_status').value,
          remark: document.getElementById('remark').value
        };
        Api.post('/api/admin/payments/save', payload).then(function (res) {
          if (res.code === 0) {
            layer.msg('保存成功');
            layer.close(index);
            loadPayments();
            return;
          }
          layer.msg(res.msg || '保存失败');
        });
      }
    });
  }

  document.getElementById('searchBtn').addEventListener('click', loadPayments);
  document.getElementById('addBtn').addEventListener('click', function () {
    openForm(null);
  });
  document.getElementById('syncBtn').addEventListener('click', function () {
    Api.post('/api/admin/payments/sync-waiting').then(function (res) {
      if (res.code === 0) {
        layer.msg(res.msg || '已补建');
        loadPayments();
        return;
      }
      layer.msg(res.msg || '补建失败');
    });
  });
  document.getElementById('exportBtn').addEventListener('click', function () {
    exportRows(currentRows.filter(function (row) {
      const status = document.getElementById('status').value;
      return !status || row.status === status;
    }));
  });
  tableWrap.addEventListener('click', function (event) {
    const target = event.target.closest('button[data-action]');
    if (!target) {
      return;
    }
    const payload = JSON.parse(decodeURIComponent(target.dataset.payload || '{}'));
    if (target.dataset.action === 'copy') {
      if (!(payload.bank_card_no || payload.account_no || payload.wechat_id || payload.qr_image_url)) {
        layer.msg('该用户暂无收款信息');
        return;
      }
      copyText(bankCopyText(payload), '收款信息已复制');
      return;
    }
    if (target.dataset.action === 'pay') {
      openForm(payload, 'pay');
      return;
    }
    if (target.dataset.action === 'edit') {
      openForm(payload);
    }
  });

  loadPayments();
})();
</script>
<?php admin_footer(); ?>
