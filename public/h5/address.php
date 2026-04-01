<?php
require __DIR__ . '/_common.php';
h5_header('收货地址');
?>
<div class="h5-header">
    <h2 style="margin:0">地址中心</h2>
    <div style="opacity:.92;margin-top:6px">真实收货地址 + 虚拟地址生成器</div>
</div>

<div class="card">
    <div class="address-switch">
        <button type="button" class="active" data-tab="real">真实地址</button>
        <button type="button" data-tab="virtual">虚拟地址</button>
    </div>

    <div class="address-block active" id="realAddressBlock">
        <div class="mode-field mode-address-card" style="margin-bottom:0;box-shadow:none;padding:0;border:none;background:transparent;">
            <div style="line-height:1.9;">
                <div><b>收货人：</b>孙阳</div>
                <div><b>手机号：</b>17602940929</div>
                <div><b>地址：</b>中国陕西省西安市未央区张家堡街道常青二路益友便民集市（从十元快剪进去右转）（千池酒业仓库 报孙阳 接收）</div>
                <div style="margin-top:8px;color:#ef4444;">可以在地址后备注自己的网名，让我知道你是谁。</div>
            </div>
            <div class="mode-address-actions">
                <button type="button" class="layui-btn layui-btn-danger" id="copyRealBtn">一键复制真实地址</button>
                <a class="layui-btn layui-btn-primary" target="_blank" href="https://uri.amap.com/search?keyword=%E7%9B%8A%E5%8F%8B%E4%BE%BF%E6%B0%91%E9%9B%86%E5%B8%82%20%E5%8D%83%E6%B1%A0%E9%85%92%E4%B8%9A%E4%BB%93%E5%BA%93">查看位置</a>
            </div>
        </div>
    </div>

    <div class="address-block" id="virtualAddressBlock">
        <div class="mode-field virtual-helper-card" style="margin-bottom:0;box-shadow:none;padding:0;border:none;background:transparent;">
            <div style="line-height:1.8;">
                <div style="font-weight:800;font-size:18px;">虚拟地址生成器</div>
                <div style="margin-top:8px;color:#64748b;">用于生成附近的虚拟收货地址，填写到平台发货页时更方便。支持批量生成、单条复制、整条复制。</div>
            </div>
            <div class="mode-address-actions">
                <a class="layui-btn layui-btn-danger" href="/h5/virtual_address.php">打开虚拟地址功能</a>
            </div>
        </div>
    </div>
</div>

<script>
function copyText(text) {
  if (navigator.clipboard && window.isSecureContext) {
    navigator.clipboard.writeText(text).then(function(){
      layer.msg('已复制地址');
    }, function(){
      fallbackCopy(text);
    });
    return;
  }
  fallbackCopy(text);
}

function fallbackCopy(text) {
  const input = document.createElement('textarea');
  input.value = text;
  input.style.position = 'fixed';
  input.style.opacity = '0';
  document.body.appendChild(input);
  input.select();
  try {
    document.execCommand('copy');
    layer.msg('已复制地址');
  } catch (error) {
    layer.msg('复制失败，请手动复制');
  }
  input.remove();
}

(function () {
  const fullAddress = '收货人：孙阳，手机号：17602940929，地址：中国陕西省西安市未央区张家堡街道常青二路益友便民集市（从十元快剪进去右转）（千池酒业仓库 报孙阳 接收），可以在地址后备注自己的网名，让我知道你是谁。';

  document.querySelector('.address-switch').addEventListener('click', function (event) {
    const button = event.target.closest('[data-tab]');
    if (!button) return;

    document.querySelectorAll('.address-switch button').forEach(function(btn){
      btn.classList.remove('active');
    });
    button.classList.add('active');

    document.querySelectorAll('.address-block').forEach(function(block){
      block.classList.remove('active');
    });
    if (button.dataset.tab === 'real') {
      document.getElementById('realAddressBlock').classList.add('active');
    } else {
      document.getElementById('virtualAddressBlock').classList.add('active');
    }
  });

  document.getElementById('copyRealBtn').addEventListener('click', function () {
    copyText(fullAddress);
  });
})();
</script>
<?php h5_footer('profile'); ?>
