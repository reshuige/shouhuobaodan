<?php
require __DIR__ . '/_common.php';
h5_header('个人中心');
?>
<div class="profile-card">
    <div class="profile-info">
        <h3 class="profile-name" id="profileName">--</h3>
        <div class="profile-subtext" id="profileSubtext">完成实名认证解锁更多功能</div>
    </div>
    <div>
        <button class="layui-btn layui-btn-sm layui-btn-primary" id="authBtn">登录</button>
    </div>
</div>

<div class="card" id="profileChips" style="padding:12px 14px;"></div>

<div class="card">
    <div class="status-menu">
        <button id="statusPending" class="active">待审核</button>
        <button id="statusStored">入库审核</button>
        <button id="statusQc">已经入库</button>
        <button id="statusWaiting">等待打款</button>
        <button id="statusRejected">已驳回</button>
    </div>
    <div id="statusCount" style="display:flex;justify-content:space-between;"></div>
</div>

<div class="card">
    <h3 style="margin-top:0">我的服务</h3>
    <div class="service-grid">
        <a class="service-card" href="/h5/verify.php">
            <div>实名/资料</div>
            <span>实名与资料编辑</span>
        </a>
        <a class="service-card" href="/h5/payout_accounts.php">
            <div>收款账户</div>
            <span>银行卡/支付宝/微信</span>
        </a>
        <a class="service-card" href="/h5/address.php">
            <div>收货地址</div>
            <span>管理收货信息</span>
        </a>
        <a class="service-card" href="/h5/orders.php">
            <div>我的报单</div>
            <span>查看状态</span>
        </a>
        <a class="service-card" href="/h5/payments.php">
            <div>打款记录</div>
            <span>批量复制</span>
        </a>
    </div>
</div>

<script>
let userData = null;
let verifyData = null;
let bankData = null;

function renderProfileChips(user, verify, payoutAccounts, legacyBank) {
  const status = user.realname_status || 'unsubmitted';
  const rejectReason = verify?.reject_reason || '';
  const realnameText = status === 'approved'
    ? '实名：已通过'
    : (status === 'pending' ? '实名：审核中' : (status === 'rejected' ? ('实名：已驳回' + (rejectReason ? '（' + rejectReason + '）' : '')) : '实名：未提交'));

  const hasPayout = Array.isArray(payoutAccounts) ? payoutAccounts.length > 0 : false;
  const bankReady = !!(legacyBank && (legacyBank.bank_card_no || legacyBank.account_no || legacyBank.wechat_id || legacyBank.qr_image_url));
  const payoutText = (hasPayout || bankReady) ? '收款：已完善' : '收款：待完善';
  const payoutCls = (hasPayout || bankReady) ? 'safe' : 'pending';

  document.getElementById('profileChips').innerHTML = `
    <div class="status-chip-row" style="margin:0;gap:8px;flex-wrap:wrap;">
      <span class="status-chip ${status === 'approved' ? 'safe' : (status === 'pending' ? 'pending' : 'danger')}">🪪 ${realnameText}</span>
      <a class="status-chip ${payoutCls} chip-link" href="/h5/payout_accounts.php">💳 ${payoutText}（点此完善）</a>
    </div>
  `;
}

function renderCount(countMap) {
  const labels = {
    pending_review: '待审核',
    stored: '入库审核',
    qc_done: '已经入库',
    completed: '等待打款',
    cancelled: '已驳回'
  };
  const html = Object.keys(labels).map(function (k) {
    return `<div style="margin-bottom:6px;"><span style="color:#6b7280;">${labels[k]}</span><strong style="margin-left:8px;">${countMap[k] || 0}</strong></div>`;
  }).join('');
  document.getElementById('statusCount').innerHTML = html;
}

function setStatusNav(statusKey) {
  const map = {
    pending_review: 'statusPending',
    stored: 'statusStored',
    qc_done: 'statusQc',
    completed: 'statusWaiting',
    cancelled: 'statusRejected'
  };
  Object.values(map).forEach(function (id) {
    const btn = document.getElementById(id);
    if (!btn) return;
    btn.classList.toggle('active', map[statusKey] === id);
  });
}

(function () {
  const profileName = document.getElementById('profileName');
  const profileSubtext = document.getElementById('profileSubtext');
  const authBtn = document.getElementById('authBtn');
  const statusButtons = {
    pending_review: document.getElementById('statusPending'),
    stored: document.getElementById('statusStored'),
    qc_done: document.getElementById('statusQc'),
    completed: document.getElementById('statusWaiting'),
    cancelled: document.getElementById('statusRejected')
  };

  Object.keys(statusButtons).forEach(function (statusKey) {
    const btn = statusButtons[statusKey];
    if (!btn) return;
    btn.addEventListener('click', function () {
      window.location.href = '/h5/orders.php?status=' + encodeURIComponent(statusKey);
    });
  });

  Api.get('/api/user/me').then(function(res){
    handleApiRes(res, function(data){
      userData = data.user;
      verifyData = data.verify || null;
      bankData = data.bank || null;
      authBtn.innerText = '退出';
      profileName.innerText = userData.name || '未实名用户';
      profileSubtext.innerText = '手机号 ' + (userData.mobile || '-') + ' · ' + (userData.realname_status === 'approved' ? '实名已通过' : (userData.realname_status === 'pending' ? '实名审核中' : (userData.realname_status === 'rejected' ? '实名已驳回' : '未实名')));
      renderProfileChips(userData, verifyData, data.payout_accounts || [], data.bank || null);
      renderCount(data.order_status_count || {});
      setStatusNav('pending_review');
    }, function(err){
      if (err.code === 401) {
        authBtn.innerText = '登录';
        profileName.innerText = '--';
        profileSubtext.innerText = '完成实名认证解锁更多功能';
        document.getElementById('profileChips').innerHTML = '';
        renderCount({});
      }
    });
  });

  authBtn.addEventListener('click', function(){
    if (!userData) {
      location.href = '/h5/login.php';
      return;
    }
    Api.post('/api/auth/logout').then(function(res){
      handleApiRes(res, function(){
        location.href = '/h5/login.php';
      });
    });
  });
})();
</script>
<?php h5_footer('profile'); ?>
