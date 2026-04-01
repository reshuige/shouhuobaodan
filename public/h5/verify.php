<?php
require __DIR__ . '/_common.php';
h5_header('实名认证');
?>
<div class="h5-header">
    <h2 style="margin:0">实名认证</h2>
    <div id="verifyStatus" style="opacity:.9;margin-top:6px">状态：--</div>
</div>

<div id="verifyBanner"></div>

<div class="card">
    <form class="layui-form" id="verifyForm">
        <div class="layui-form-item">
            <input type="text" name="real_name" id="realName" required placeholder="真实姓名" class="layui-input">
        </div>
        <div class="layui-form-item">
            <input type="text" name="id_card" id="idCard" required placeholder="身份证号" class="layui-input">
        </div>

        <div class="layui-form-item">
            <label style="display:block;margin-bottom:6px;">身份证正面（可选）</label>
            <button type="button" class="layui-btn layui-btn-primary" id="frontUpload">上传图片</button>
            <input type="file" id="frontFile" accept="image/*" style="display:none;">
            <input type="hidden" name="id_card_front" id="idCardFront">
            <div id="frontPreview" style="margin-top:8px;"></div>
        </div>

        <div class="layui-form-item">
            <label style="display:block;margin-bottom:6px;">身份证反面（可选）</label>
            <button type="button" class="layui-btn layui-btn-primary" id="backUpload">上传图片</button>
            <input type="file" id="backFile" accept="image/*" style="display:none;">
            <input type="hidden" name="id_card_back" id="idCardBack">
            <div id="backPreview" style="margin-top:8px;"></div>
        </div>

        <div class="layui-form-item">
            <label style="display:block;margin-bottom:6px;">手持身份证（可选）</label>
            <button type="button" class="layui-btn layui-btn-primary" id="handUpload">上传图片</button>
            <input type="file" id="handFile" accept="image/*" style="display:none;">
            <input type="hidden" name="handheld_id_card" id="handheldIdCard">
            <div id="handPreview" style="margin-top:8px;"></div>
        </div>

        <button class="layui-btn layui-btn-danger layui-btn-fluid" lay-submit lay-filter="submitVerify">提交审核</button>
    </form>
</div>

<div class="card">
    <h3 style="margin-top:0">编辑资料</h3>
    <form class="layui-form" id="profileForm">
        <div class="layui-form-item">
            <label style="display:block;margin-bottom:6px;">手机号</label>
            <input type="text" name="mobile" id="mobile" class="layui-input" placeholder="请输入新手机号">
        </div>
        <div id="profileExtraFields">
            <div class="layui-form-item">
                <label style="display:block;margin-bottom:6px;">姓名</label>
                <input type="text" name="name" id="profileName" required class="layui-input">
            </div>
            <div class="layui-form-item">
                <label style="display:block;margin-bottom:6px;">身份证</label>
                <input type="text" name="id_card" id="profileIdCard" required class="layui-input">
            </div>
            <button class="layui-btn layui-btn-normal layui-btn-fluid" type="submit" id="saveProfileBtn">保存资料</button>
            <div class="status-lock-note">实名认证通过后，姓名和身份证号会锁定不可修改。</div>
        </div>
        <button class="layui-btn layui-btn-danger layui-btn-fluid" type="button" id="saveMobileBtn">保存手机号</button>
    </form>
</div>

<div class="card">
    <h3 style="margin-top:0">收款账户</h3>
    <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;">
        <div id="payoutStatus" style="color:#6b7280;">状态：--</div>
        <a class="layui-btn layui-btn-primary" href="/h5/payout_accounts.php">去完善</a>
    </div>
    <div class="status-lock-note">支持多张银行卡，支持上传支付宝/微信收款码，支持填写微信号。</div>
</div>

<script>
function fillPreview(id, url) {
  document.getElementById(id).innerHTML = url ? '<a target="_blank" href="'+url+'">'+url+'</a>' : '';
}

function getVerifyMeta(status, rejectReason) {
  if (status === 'approved') {
    return {
      title: '✅ 已实名认证',
      text: '实名信息已审核通过，当前资料已锁定，不能再修改。',
      bannerClass: 'safe'
    };
  }
  if (status === 'pending') {
    return {
      title: '⏳ 审核中',
      text: '实名资料已提交，正在审核中。',
      bannerClass: 'pending'
    };
  }
  if (status === 'rejected') {
    return {
      title: '⚠️ 审核驳回',
      text: '请按要求重新提交。' + (rejectReason ? ' 驳回原因：' + rejectReason : ''),
      bannerClass: ''
    };
  }
  return {
    title: '⚠️ 尚未实名认证',
    text: '完成实名认证后才可正常提交报单。',
    bannerClass: ''
  };
}

function renderVerifyBanner(status, rejectReason) {
  const meta = getVerifyMeta(status, rejectReason);
  document.getElementById('verifyBanner').innerHTML = `
    <div class="identity-banner ${meta.bannerClass}">
      <div class="identity-banner-title">${meta.title}</div>
      <div class="identity-banner-text">${meta.text}</div>
    </div>
  `;
}

function getStatusText(status) {
  return {
    unsubmitted: '未提交',
    pending: '待审核',
    approved: '已通过',
    rejected: '已驳回'
  }[status] || status || '--';
}

(function () {
  const form = document.getElementById('verifyForm');
  const submitButton = form.querySelector('button[type="submit"]');
  const profileForm = document.getElementById('profileForm');
  const saveMobileBtn = document.getElementById('saveMobileBtn');
  const extraFields = document.getElementById('profileExtraFields');

  function bindUpload(buttonId, fileId, inputId, previewId) {
    const button = document.getElementById(buttonId);
    const fileInput = document.getElementById(fileId);
    button.addEventListener('click', function () {
      fileInput.click();
    });
    fileInput.addEventListener('change', function () {
      const file = fileInput.files[0];
      if (!file) {
        return;
      }
      const formData = new FormData();
      formData.append('file', file);
      Api.post('/api/upload/image', formData).then(function (res) {
        if (res.code === 0) {
          document.getElementById(inputId).value = res.data.url;
          fillPreview(previewId, res.data.url);
          return;
        }
        layer.msg(res.msg || '上传失败');
      });
    });
  }

  bindUpload('frontUpload', 'frontFile', 'idCardFront', 'frontPreview');
  bindUpload('backUpload', 'backFile', 'idCardBack', 'backPreview');
  bindUpload('handUpload', 'handFile', 'handheldIdCard', 'handPreview');

  Api.get('/api/user/me').then(function(res){
    handleApiRes(res, function(data){
      const user = data.user;
      const verify = data.verify;
      document.getElementById('verifyStatus').innerText = '状态：' + getStatusText(user.realname_status);
      renderVerifyBanner(user.realname_status, verify?.reject_reason || '');
      document.getElementById('realName').value = verify?.real_name || user.name || '';
      document.getElementById('idCard').value = verify?.id_card || user.id_card || '';
      document.getElementById('mobile').value = user.mobile || '';
      document.getElementById('profileName').value = user.name || '';
      document.getElementById('profileIdCard').value = user.id_card || '';

      const payoutAccounts = data.payout_accounts || [];
      const legacyBank = data.bank || null;
      const payoutReady = (Array.isArray(payoutAccounts) && payoutAccounts.length > 0) || !!(legacyBank && (legacyBank.bank_card_no || legacyBank.account_no || legacyBank.wechat_id || legacyBank.qr_image_url));
      document.getElementById('payoutStatus').innerText = '状态：' + (payoutReady ? '已完善' : '待完善');

      if (verify) {
        document.getElementById('idCardFront').value = verify.id_card_front || '';
        document.getElementById('idCardBack').value = verify.id_card_back || '';
        document.getElementById('handheldIdCard').value = verify.handheld_id_card || '';
        fillPreview('frontPreview', verify.id_card_front);
        fillPreview('backPreview', verify.id_card_back);
        fillPreview('handPreview', verify.handheld_id_card);
      }
      if (user.realname_status === 'approved') {
        form.querySelectorAll('input, textarea, button').forEach(function (el) {
          if (el.type === 'hidden') return;
          el.disabled = true;
        });
        if (submitButton) {
          submitButton.style.display = 'none';
        }

        // Approved: only mobile can be modified.
        if (extraFields) {
          extraFields.style.display = 'none';
        }
        document.getElementById('mobile').disabled = false;
      }
    }, function(err){
      if (err.code === 401) location.href = '/h5/login.php';
    });
  });

  form.addEventListener('submit', function (event) {
    event.preventDefault();
    Api.post('/api/user/verify', AppUI.formToObject(form)).then(function(res){
      handleApiRes(res, function(_, msg){
        layer.msg(msg || '提交成功');
        setTimeout(function(){ location.reload(); }, 600);
      });
    });
  });

  profileForm.addEventListener('submit', function (event) {
    event.preventDefault();
    Api.post('/api/user/profile', AppUI.formToObject(profileForm)).then(function (res) {
      handleApiRes(res, function (_, msg) {
        layer.msg(msg || '保存成功');
      });
    });
  });

  saveMobileBtn.addEventListener('click', function () {
    const mobile = String(document.getElementById('mobile').value || '').trim();
    Api.post('/api/user/mobile', { mobile: mobile }).then(function (res) {
      handleApiRes(res, function (_, msg) {
        layer.msg(msg || '手机号已更新');
      });
    });
  });
})();
</script>
<?php h5_footer('profile'); ?>
