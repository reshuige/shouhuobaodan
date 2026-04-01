<?php
require __DIR__ . '/_common.php';
h5_header('我的报单');
?>
<div class="h5-header">
    <h2 style="margin:0">我的报单</h2>
    <div style="opacity:.9;margin-top:6px">可按状态筛选</div>
</div>

<div class="card">
    <div class="layui-form">
        <select id="statusFilter" lay-filter="statusFilter">
            <option value="">全部状态</option>
            <option value="pending_review">待审核</option>
            <option value="stored">入库审核</option>
            <option value="qc_done">已经入库</option>
            <option value="completed">等待打款</option>
            <option value="cancelled">已驳回</option>
        </select>
    </div>
</div>

<div class="card">
    <div class="orders-cta">
        <div>
            <strong>等待打款</strong>
            <p id="waitingSummary" style="color:#6b7280;margin:0;font-size:13px;">正在加载...</p>
        </div>
        <div class="order-actions">
            <button class="order-btn primary" id="copyWaitingAll">批量复制(姓名+银行卡)</button>
            <button class="order-btn secondary" id="copySingle">复制当前用户银行</button>
        </div>
    </div>
    <div id="waitingList"></div>
</div>

<div id="orderList"></div>

<script>
let waitingOrders = [];
let userData = null;
let bankData = null;

function formatCopyEntry(order, user, bank) {
  const payoutType = bank?.payout_type_text || '收款方式';
  const bankName = bank ? `${bank.bank_name || ''} ${bank.bank_branch || ''}`.trim() : '';
  const accountText = bank?.bank_card_no || bank?.account_no || bank?.wechat_id || '-';
  return `姓名:${user.name || '-'} 手机:${user.mobile || '-'} 方式:${payoutType} 银行:${bankName || '-'} 账号:${accountText} 报单:${order.order_no}`;
}

function copyText(text, hint) {
  if (navigator.clipboard && window.isSecureContext) {
    navigator.clipboard.writeText(text).then(function () {
      layer.msg(hint);
    }, function () {
      window.prompt('请手动复制：', text);
    });
    return;
  }
  window.prompt('请手动复制：', text);
}

function renderWaitingList() {
  const wrap = document.getElementById('waitingList');
  if (!waitingOrders.length) {
    wrap.innerHTML = '<div class="order-card">暂无等待打款的订单</div>';
    document.getElementById('waitingSummary').innerText = '当前无等待打款';
    return;
  }
  wrap.innerHTML = waitingOrders.map(function (order) {
    return `<div class="order-card">
      <div class="order-card-header">
        <div>
          <strong>${order.order_no}</strong>
          <div style="font-size:12px;color:#6b7280;">金额：¥${Number(order.final_amount || order.estimated_amount || 0).toFixed(2)}</div>
        </div>
        <button class="copy-btn" data-order='${encodeURIComponent(JSON.stringify(order))}' data-action="single">复制</button>
      </div>
      <div style="color:#6b7280;font-size:12px;">提交：${order.created_at}</div>
    </div>`;
  }).join('');
  const total = waitingOrders.reduce(function (acc, order) {
    return acc + Number(order.final_amount || order.estimated_amount || 0);
  }, 0);
  document.getElementById('waitingSummary').innerText = `订单 ${waitingOrders.length} 条，总金额 ¥${total.toFixed(2)}`;
}

function loadWaitingOrders() {
  Api.get('/api/orders/list', {status: 'completed', page: 1, limit: 50}).then(function (res) {
    handleApiRes(res, function (data) {
      waitingOrders = data.list || [];
      renderWaitingList();
    });
  });
}

function loadOrders(status) {
  Api.get('/api/orders/list', {status: status || '', page: 1, limit: 50}).then(function(res){
    handleApiRes(res, function(data){
      const list = data.list || [];
      if (!list.length) {
        document.getElementById('orderList').innerHTML = '<div class="card">暂无报单记录</div>';
        return;
      }
      document.getElementById('orderList').innerHTML = list.map(function(it){
        return '<div class="card">'
          + '<div style="display:flex;justify-content:space-between;">'
          + '<div style="font-weight:700">'+it.order_no+'</div>'
          + '<span class="status-pill">'+it.status_text+'</span></div>'
          + '<div style="margin-top:8px;color:#666">'+it.product_name_snapshot+' / 数量 '+it.quantity+' / 单价 ¥'+Number(it.unit_price_snapshot).toFixed(2)+'</div>'
          + '<div style="margin-top:6px;color:#666">方式：'+it.delivery_method_text+'</div>'
          + '<div style="margin-top:6px;color:#666">预计金额：¥'+Number(it.estimated_amount).toFixed(2)+'</div>'
          + '<div style="margin-top:6px;color:#999">提交时间：'+it.created_at+'</div>'
          + '<div style="margin-top:10px"><a class="layui-btn layui-btn-xs layui-btn-primary" href="/h5/order_detail.php?id='+it.id+'">查看详情</a></div>'
          + '</div>';
      }).join('');
    }, function(err){
      if (err.code === 401) {
        location.href = '/h5/login.php';
      }
    });
  });
}

(function () {
  const select = document.getElementById('statusFilter');
  const waitingList = document.getElementById('waitingList');
  const copyAllBtn = document.getElementById('copyWaitingAll');
  const copySingleBtn = document.getElementById('copySingle');

  Api.get('/api/user/me').then(function(res){
    handleApiRes(res, function(data){
      bankData = data.bank || null;
      userData = data.user;
    });
  });

  select.addEventListener('change', function () {
    loadOrders(select.value);
  });

  copyAllBtn.addEventListener('click', function () {
    if (!waitingOrders.length || !userData) {
      layer.msg('暂无等待打款订单');
      return;
    }
    const lines = waitingOrders.map(function (order) {
      return formatCopyEntry(order, userData, bankData);
    });
    copyText(lines.join('\n'), '已复制所有等待打款信息');
  });

  copySingleBtn.addEventListener('click', function () {
    if (!userData || !bankData) {
      layer.msg('请先完善实名认证和收款信息');
      return;
    }
    const text = `姓名:${userData.name} 联系:${userData.mobile} 方式:${bankData.payout_type_text || '收款方式'} 银行:${bankData.bank_name || ''} ${bankData.bank_branch || ''} 账号:${bankData.bank_card_no || bankData.account_no || bankData.wechat_id || ''}`;
    copyText(text, '已复制收款信息');
  });

  waitingList.addEventListener('click', function (event) {
    const btn = event.target.closest('[data-action="single"]');
    if (!btn) return;
    const data = JSON.parse(decodeURIComponent(btn.dataset.order || '{}'));
    if (!userData || !bankData) {
      layer.msg('完善实名和收款信息后复制');
      return;
    }
    copyText(formatCopyEntry(data, userData, bankData), '已复制该订单信息');
  });

  loadOrders('');
  loadWaitingOrders();
})();
</script>
<?php h5_footer('orders'); ?>
