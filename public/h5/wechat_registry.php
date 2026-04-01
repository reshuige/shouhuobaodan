<?php
require __DIR__ . '/_common.php';
h5_header('微信号登记');
?>
<div class="h5-header">
    <h2 style="margin:0">微信号登记</h2>
    <div style="opacity:.9;margin-top:6px">无需登录，无需注册。手机号每行一条，提交后后台可统计查询。</div>
</div>

<div class="card">
    <div class="mode-field-title">登记信息</div>
    <div class="layui-form">
        <div class="layui-form-item">
            <input type="text" id="wechatId" class="layui-input" placeholder="请输入微信号">
        </div>
        <div class="layui-form-item">
            <input type="text" id="remark" class="layui-input" placeholder="备注，可选">
        </div>
        <div class="layui-form-item">
            <textarea id="mobileLines" class="layui-textarea" style="min-height:240px;" placeholder="手机号每行一个，例如：&#10;17602940929&#10;13800138000&#10;13900139000"></textarea>
        </div>
        <div class="layui-form-item" style="display:flex;gap:10px;">
            <button class="layui-btn layui-btn-danger" style="flex:1;" type="button" id="submitBtn">提交登记</button>
            <button class="layui-btn layui-btn-primary" style="flex:1;" type="button" id="clearBtn">清空内容</button>
        </div>
    </div>
</div>

<div class="card">
    <div class="mode-field-title">说明</div>
    <div style="line-height:1.9;color:#64748b;">
        <div>1. 微信号填写一次即可。</div>
        <div>2. 手机号请一行一个，系统会自动去重。</div>
        <div>3. 提交成功后，后台可按手机号或微信号进行查询与导出。</div>
    </div>
</div>

<script>
(function () {
  const submitBtn = document.getElementById('submitBtn');
  const clearBtn = document.getElementById('clearBtn');

  submitBtn.addEventListener('click', function () {
    const payload = {
      wechat_id: (document.getElementById('wechatId').value || '').trim(),
      remark: (document.getElementById('remark').value || '').trim(),
      mobiles: (document.getElementById('mobileLines').value || '').trim()
    };
    Api.post('/api/registry/wechat-mobile/submit', payload).then(function (res) {
      if (res.code !== 0) {
        layer.msg(res.msg || '提交失败');
        return;
      }
      layer.msg('登记成功，共 ' + ((res.data && res.data.count) || 0) + ' 条');
      document.getElementById('mobileLines').value = '';
    });
  });

  clearBtn.addEventListener('click', function () {
    document.getElementById('wechatId').value = '';
    document.getElementById('remark').value = '';
    document.getElementById('mobileLines').value = '';
  });
})();
</script>
<?php h5_footer(); ?>
