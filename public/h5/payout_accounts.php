<?php
require __DIR__ . '/_common.php';
h5_header('收款账户');
?>
<div class="h5-header">
    <h2 style="margin:0">收款账户</h2>
    <div style="opacity:.9;margin-top:6px">支持多张银行卡，支持支付宝/微信收款码，支持微信号。</div>
</div>

<div class="card">
    <div class="status-chip-row" style="margin:0;gap:10px;">
        <button type="button" class="layui-btn layui-btn-primary layui-btn-sm" id="addBankBtn">+ 添加银行卡</button>
        <button type="button" class="layui-btn layui-btn-primary layui-btn-sm" id="addAlipayBtn">+ 添加支付宝</button>
        <button type="button" class="layui-btn layui-btn-primary layui-btn-sm" id="addWechatBtn">+ 添加微信</button>
    </div>
    <div class="status-lock-note" style="margin-top:10px;">默认收款方式会优先用于后台复制打款信息。</div>
</div>

<div id="accountList"></div>

<template id="accountFormTpl">
    <div style="padding:14px 18px;">
        <form id="payoutForm">
            <input type="hidden" name="id" id="accId">
            <input type="hidden" name="type" id="accType">

            <div id="bankFields">
                <div class="layui-form-item">
                    <label style="display:block;margin-bottom:6px;">开户人</label>
                    <input class="layui-input" type="text" name="account_name" id="accountName" placeholder="默认用实名姓名">
                </div>
                <div class="layui-form-item">
                    <label style="display:block;margin-bottom:6px;">开户银行</label>
                    <input class="layui-input" type="text" name="bank_name" id="bankName" placeholder="例如：工商银行">
                </div>
                <div class="layui-form-item">
                    <label style="display:block;margin-bottom:6px;">开户支行</label>
                    <input class="layui-input" type="text" name="bank_branch" id="bankBranch" placeholder="例如：西安未央支行">
                </div>
                <div class="layui-form-item">
                    <label style="display:block;margin-bottom:6px;">银行卡号</label>
                    <input class="layui-input" type="text" name="account_no" id="accountNoBank" placeholder="请输入银行卡号">
                </div>
                <div class="layui-form-item">
                    <label style="display:block;margin-bottom:6px;">预留手机号（可选）</label>
                    <input class="layui-input" type="text" name="reserved_mobile" id="reservedMobile" placeholder="可不填">
                </div>
            </div>

            <div id="alipayFields" style="display:none;">
                <div class="layui-form-item">
                    <label style="display:block;margin-bottom:6px;">收款人（可选）</label>
                    <input class="layui-input" type="text" name="account_name" id="alipayName" placeholder="默认用实名姓名">
                </div>
                <div class="layui-form-item">
                    <label style="display:block;margin-bottom:6px;">支付宝账号（可选）</label>
                    <input class="layui-input" type="text" name="account_no" id="accountNoAlipay" placeholder="手机号/邮箱均可">
                </div>
                <div class="layui-form-item">
                    <label style="display:block;margin-bottom:6px;">支付宝收款码（可选）</label>
                    <div style="display:flex;gap:10px;align-items:center;">
                        <button type="button" class="layui-btn layui-btn-primary" id="alipayUploadBtn">上传图片</button>
                        <input type="file" id="alipayFile" accept="image/*" style="display:none;">
                        <input type="hidden" name="qr_image_url" id="qrAlipay">
                        <a id="alipayPreview" target="_blank" style="font-size:13px;color:#64748b;"></a>
                    </div>
                </div>
            </div>

            <div id="wechatFields" style="display:none;">
                <div class="layui-form-item">
                    <label style="display:block;margin-bottom:6px;">收款人（可选）</label>
                    <input class="layui-input" type="text" name="account_name" id="wechatName" placeholder="默认用实名姓名">
                </div>
                <div class="layui-form-item">
                    <label style="display:block;margin-bottom:6px;">微信号（可选）</label>
                    <input class="layui-input" type="text" name="wechat_id" id="wechatId" placeholder="例如：sunyangxxx">
                </div>
                <div class="layui-form-item">
                    <label style="display:block;margin-bottom:6px;">微信收款码（可选）</label>
                    <div style="display:flex;gap:10px;align-items:center;">
                        <button type="button" class="layui-btn layui-btn-primary" id="wechatUploadBtn">上传图片</button>
                        <input type="file" id="wechatFile" accept="image/*" style="display:none;">
                        <input type="hidden" name="qr_image_url" id="qrWechat">
                        <a id="wechatPreview" target="_blank" style="font-size:13px;color:#64748b;"></a>
                    </div>
                </div>
            </div>

            <div class="layui-form-item">
                <label style="display:flex;gap:8px;align-items:center;">
                    <input type="checkbox" id="isDefault" style="transform:scale(1.1);">
                    <span>设为默认收款方式</span>
                </label>
            </div>

            <button type="submit" class="layui-btn layui-btn-danger layui-btn-fluid">保存</button>
        </form>
    </div>
</template>

<script>
function escapeHtml(v){return AppUI.escapeHtml(v)}

function copyText(text, okMsg){
  if (!text) return layer.msg('没有可复制内容');
  if (navigator.clipboard && navigator.clipboard.writeText) {
    navigator.clipboard.writeText(text).then(function(){ layer.msg(okMsg || '已复制'); }, function(){ fallbackCopy(text, okMsg); });
    return;
  }
  fallbackCopy(text, okMsg);
}
function fallbackCopy(text, okMsg){
  const ta = document.createElement('textarea');
  ta.value = text;
  ta.style.position = 'fixed';
  ta.style.left = '-9999px';
  document.body.appendChild(ta);
  ta.select();
  try { document.execCommand('copy'); layer.msg(okMsg || '已复制'); } catch(e){ layer.msg('复制失败'); }
  ta.remove();
}

function typeText(type){
  return {bank:'银行卡',alipay:'支付宝',wechat:'微信'}[type] || type;
}

function renderList(rows){
  const wrap = document.getElementById('accountList');
  if (!rows || !rows.length){
    wrap.innerHTML = '<div class="card" style="text-align:center;color:#6b7280;">暂无收款账户，请点击上方按钮添加。</div>';
    return;
  }
  wrap.innerHTML = rows.map(function(r){
    const isDefault = Number(r.is_default||0)===1;
    const title = (isDefault ? '默认 · ' : '') + typeText(r.type);
    const lines = [];
    if (r.type === 'bank'){
      lines.push('开户人：' + (r.account_name || '-'));
      lines.push('银行：' + ((r.bank_name||'') + ' ' + (r.bank_branch||'')).trim());
      lines.push('卡号：' + (r.account_no_masked || '-'));
    } else if (r.type === 'alipay'){
      lines.push('收款人：' + (r.account_name || '-'));
      if (r.account_no) lines.push('账号：' + escapeHtml(r.account_no));
      if (r.qr_image_url) lines.push('收款码：已上传');
    } else {
      lines.push('收款人：' + (r.account_name || '-'));
      if (r.wechat_id) lines.push('微信号：' + escapeHtml(r.wechat_id));
      if (r.qr_image_url) lines.push('收款码：已上传');
    }

    const copyPayload = (r.type==='bank')
      ? ('姓名:'+(r.account_name||'')+' 银行:'+((r.bank_name||'')+' '+(r.bank_branch||'')).trim()+' 卡号:'+(r.account_no||''))
      : (r.type==='alipay'
          ? ('支付宝 收款人:'+(r.account_name||'')+' 账号:'+(r.account_no||'')+' 收款码:'+(r.qr_image_url||''))
          : ('微信 收款人:'+(r.account_name||'')+' 微信号:'+(r.wechat_id||'')+' 收款码:'+(r.qr_image_url||'')));

    return '<div class="card">'
      + '<div style="display:flex;justify-content:space-between;align-items:center;gap:10px;">'
      + '<div style="font-weight:800;">'+ escapeHtml(title) +'</div>'
      + '<div style="display:flex;gap:8px;flex-wrap:wrap;justify-content:flex-end;">'
      + (isDefault ? '' : '<button class="layui-btn layui-btn-xs layui-btn-primary" data-action="default" data-id="'+r.id+'">设默认</button>')
      + '<button class="layui-btn layui-btn-xs layui-btn-primary" data-action="copy" data-id="'+r.id+'">复制</button>'
      + '<button class="layui-btn layui-btn-xs layui-btn-primary" data-action="edit" data-id="'+r.id+'">编辑</button>'
      + '<button class="layui-btn layui-btn-xs layui-btn-danger" data-action="del" data-id="'+r.id+'">删除</button>'
      + '</div></div>'
      + '<div style="margin-top:10px;color:#374151;line-height:1.8;">'
      + lines.map(function(l){return '<div>'+escapeHtml(l)+'</div>'}).join('')
      + '</div>'
      + (r.qr_image_url ? '<div style="margin-top:10px;"><a target="_blank" href="'+escapeHtml(r.qr_image_url)+'" style="color:#b31b1b;">查看收款码</a></div>' : '')
      + '<div style="display:none" data-copy="'+r.id+'">'+escapeHtml(copyPayload)+'</div>'
      + '</div>';
  }).join('');
}

let cached = [];
function reload(){
  Api.get('/api/user/payout-accounts').then(function(res){
    handleApiRes(res, function(rows){
      cached = rows || [];
      renderList(cached);
    }, function(err){
      if (err && err.code === 401) location.href = '/h5/login.php';
    });
  });
}

function openForm(type, row){
  const tpl = document.getElementById('accountFormTpl');
  // Use HTML string for maximum compatibility across different "layer" implementations.
  const html = tpl ? tpl.innerHTML : '';

  const index = layer.open({
    title: (row ? '编辑' : '新增') + typeText(type),
    area: ['720px', 'auto'],
    content: html,
    success: function(wrapper){
      const root = wrapper.querySelector('.layui-layer-content');
      const f = root.querySelector('#payoutForm');

      root.querySelector('#accType').value = type;
      root.querySelector('#accId').value = row ? (row.id || '') : '';

      const bankFields = root.querySelector('#bankFields');
      const alipayFields = root.querySelector('#alipayFields');
      const wechatFields = root.querySelector('#wechatFields');
      bankFields.style.display = type === 'bank' ? '' : 'none';
      alipayFields.style.display = type === 'alipay' ? '' : 'none';
      wechatFields.style.display = type === 'wechat' ? '' : 'none';

      if (row) {
        if (type === 'bank') {
          root.querySelector('#accountName').value = row.account_name || '';
          root.querySelector('#bankName').value = row.bank_name || '';
          root.querySelector('#bankBranch').value = row.bank_branch || '';
          root.querySelector('#accountNoBank').value = row.account_no || '';
          root.querySelector('#reservedMobile').value = row.reserved_mobile || '';
        } else if (type === 'alipay') {
          root.querySelector('#alipayName').value = row.account_name || '';
          root.querySelector('#accountNoAlipay').value = row.account_no || '';
          root.querySelector('#qrAlipay').value = row.qr_image_url || '';
          root.querySelector('#alipayPreview').textContent = row.qr_image_url ? '已上传' : '';
          root.querySelector('#alipayPreview').href = row.qr_image_url || '#';
        } else {
          root.querySelector('#wechatName').value = row.account_name || '';
          root.querySelector('#wechatId').value = row.wechat_id || '';
          root.querySelector('#qrWechat').value = row.qr_image_url || '';
          root.querySelector('#wechatPreview').textContent = row.qr_image_url ? '已上传' : '';
          root.querySelector('#wechatPreview').href = row.qr_image_url || '#';
        }
        root.querySelector('#isDefault').checked = Number(row.is_default||0) === 1;
      }

      function bindUpload(btnId, fileId, inputId, previewId){
        const btn = root.querySelector('#'+btnId);
        const file = root.querySelector('#'+fileId);
        const input = root.querySelector('#'+inputId);
        const preview = root.querySelector('#'+previewId);
        if (!btn) return;
        btn.addEventListener('click', function(){ file.click(); });
        file.addEventListener('change', function(){
          const f1 = file.files[0];
          if (!f1) return;
          const fd = new FormData();
          fd.append('file', f1);
          Api.post('/api/upload/image', fd).then(function(resp){
            if (resp.code === 0) {
              input.value = resp.data.url;
              preview.textContent = '已上传';
              preview.href = resp.data.url;
              return;
            }
            layer.msg(resp.msg || '上传失败');
          });
        });
      }

      if (type === 'alipay') bindUpload('alipayUploadBtn', 'alipayFile', 'qrAlipay', 'alipayPreview');
      if (type === 'wechat') bindUpload('wechatUploadBtn', 'wechatFile', 'qrWechat', 'wechatPreview');

      function buildPayload() {
        const payload = {
          id: root.querySelector('#accId').value || '',
          type: type,
          is_default: root.querySelector('#isDefault').checked ? 1 : 0
        };

        if (type === 'bank') {
          payload.account_name = (root.querySelector('#accountName').value || '').trim();
          payload.bank_name = (root.querySelector('#bankName').value || '').trim();
          payload.bank_branch = (root.querySelector('#bankBranch').value || '').trim();
          payload.account_no = (root.querySelector('#accountNoBank').value || '').trim();
          payload.reserved_mobile = (root.querySelector('#reservedMobile').value || '').trim();
          return payload;
        }

        if (type === 'alipay') {
          payload.account_name = (root.querySelector('#alipayName').value || '').trim();
          payload.account_no = (root.querySelector('#accountNoAlipay').value || '').trim();
          payload.qr_image_url = (root.querySelector('#qrAlipay').value || '').trim();
          return payload;
        }

        payload.account_name = (root.querySelector('#wechatName').value || '').trim();
        payload.wechat_id = (root.querySelector('#wechatId').value || '').trim();
        payload.qr_image_url = (root.querySelector('#qrWechat').value || '').trim();
        return payload;
      }

      f.addEventListener('submit', function(ev){
        ev.preventDefault();
        const payload = buildPayload();
        Api.post('/api/user/payout-accounts/save', payload).then(function(resp){
          handleApiRes(resp, function(){
            layer.msg('已保存');
            reload();
            if (layer && typeof layer.close === 'function') {
              layer.close(index);
            }
          });
        });
      });
    }
  });
}

document.getElementById('addBankBtn').addEventListener('click', function(){ openForm('bank', null); });
document.getElementById('addAlipayBtn').addEventListener('click', function(){ openForm('alipay', null); });
document.getElementById('addWechatBtn').addEventListener('click', function(){ openForm('wechat', null); });

document.getElementById('accountList').addEventListener('click', function(ev){
  const btn = ev.target.closest('button[data-action]');
  if (!btn) return;
  const action = btn.getAttribute('data-action');
  const id = Number(btn.getAttribute('data-id') || 0);
  const row = cached.find(function(r){ return Number(r.id) === id; });
  if (!row) return;

  if (action === 'copy') {
    const textNode = document.querySelector('[data-copy="'+id+'"]');
    copyText(textNode ? textNode.textContent : '', '已复制收款信息');
    return;
  }
  if (action === 'edit') {
    openForm(row.type, row);
    return;
  }
  if (action === 'default') {
    Api.post('/api/user/payout-accounts/set-default', {id: id}).then(function(res){
      handleApiRes(res, function(){ layer.msg('已设为默认'); reload(); });
    });
    return;
  }
  if (action === 'del') {
    layer.confirm('确认删除该收款方式？', function(){
      Api.post('/api/user/payout-accounts/delete', {id: id}).then(function(res){
        handleApiRes(res, function(){ layer.msg('已删除'); reload(); });
      });
    });
  }
});

reload();
</script>

<?php h5_footer('profile'); ?>
