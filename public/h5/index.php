<?php
require __DIR__ . '/_common.php';
h5_header('今日报价');
?>
<div class="h5-header">
    <h2 style="margin:0">今日报价</h2>
    <div id="updatedText" style="opacity:.9;margin-top:6px">更新时间：--</div>
</div>

<div id="quoteList"></div>

<div class="card" style="display:flex;justify-content:space-between;align-items:center;gap:12px;">
    <div>
        <div style="font-size:18px;font-weight:700;">微信号登记</div>
        <div style="margin-top:6px;color:#64748b;">无需登录，手机号每行一条，提交后后台可统计。</div>
    </div>
    <a class="layui-btn layui-btn-primary" href="/h5/wechat_registry.php">去登记</a>
</div>

<div class="mode-field mode-address-card">
    <div class="mode-field-title">真实收货地址</div>
    <div style="line-height:1.8;">
        <div><b>收货人：</b>孙阳</div>
        <div><b>手机号：</b>17602940929</div>
        <div><b>地址：</b>中国陕西省西安市未央区张家堡街道常青二路益友便民集市（从十元快剪进去右转）（千池酒业仓库 报孙阳 接收）</div>
        <div style="margin-top:8px;color:#ef4444;">可以在地址后备注自己的网名，让我知道你是谁。</div>
    </div>
    <div class="mode-address-actions">
        <a class="layui-btn layui-btn-danger" href="/h5/address.php">真实地址</a>
        <a class="layui-btn layui-btn-primary" href="/h5/virtual_address.php">虚拟地址</a>
        <a class="layui-btn layui-btn-primary" target="_blank" href="https://uri.amap.com/search?keyword=%E7%9B%8A%E5%8F%8B%E4%BE%BF%E6%B0%91%E9%9B%86%E5%B8%82%20%E5%8D%83%E6%B1%A0%E9%85%92%E4%B8%9A%E4%BB%93%E5%BA%93">查看位置</a>
    </div>
</div>

<div class="card" style="text-align:center;">
    <a class="layui-btn layui-btn-danger layui-btn-lg" href="/h5/order_create.php">去报单</a>
</div>

<script>
function renderQuotes(items) {
  const wrap = document.getElementById('quoteList');
  if (!items.length) {
    wrap.innerHTML = '<div class="card">暂无报价数据</div>';
    return;
  }
  wrap.innerHTML = items.map(function (it) {
    const cls = it.change_status === 'up' ? 'price-up' : (it.change_status === 'down' ? 'price-down' : 'price-flat');
    const flag = it.change_status === 'up' ? '↑' : (it.change_status === 'down' ? '↓' : '→');
    return '<div class="card">'
      + '<div style="display:flex;justify-content:space-between;align-items:center">'
      + '<div><h3 style="margin:0 0 6px;">'+ it.name +'</h3><div style="color:#999">分类：'+ it.category_name +'</div></div>'
      + '<div class="price">¥'+ Number(it.today_price).toFixed(2) +'</div>'
      + '</div>'
      + '<div style="margin-top:10px;color:#666">'
      + '昨日：¥'+ Number(it.yesterday_price).toFixed(2)
      + ' <span class="'+ cls +'" style="font-weight:700;margin-left:10px;">'+ flag +' '+ Number(it.change_amount).toFixed(2) +'</span>'
      + '</div>'
      + (it.remark ? '<div style="margin-top:8px;color:#999">备注：'+ it.remark +'</div>' : '')
      + '</div>';
  }).join('');
}

Api.get('/api/quotes/list').then(function (res) {
  handleApiRes(res, function (data) {
    document.getElementById('updatedText').innerText = '更新时间：' + data.updated_at;
    renderQuotes(data.items || []);
  }, function () {
    document.getElementById('quoteList').innerHTML = '<div class="card">报价加载失败，请刷新重试</div>';
  });
});
</script>
<?php h5_footer('quote'); ?>
