<?php
require __DIR__ . '/_common.php';
h5_header('打款记录');
?>
<div class="h5-header">
    <h2 style="margin:0">打款记录</h2>
    <div style="opacity:.9;margin-top:6px">查看对应报单打款状态</div>
</div>

<div id="paymentList"></div>

<script>
Api.get('/api/payments/list').then(function(res){
  handleApiRes(res, function(list){
    if (!list.length) {
      document.getElementById('paymentList').innerHTML = '<div class="card">暂无打款记录</div>';
      return;
    }
    document.getElementById('paymentList').innerHTML = list.map(function(it){
      return '<div class="card">'
        + '<div style="display:flex;justify-content:space-between;">'
        + '<div style="font-weight:700">'+it.payment_no+'</div><span class="status-pill">'+it.status+'</span></div>'
        + '<div style="margin-top:8px;color:#666">报单：'+(it.order_no || '-')+'</div>'
        + '<div style="margin-top:6px;color:#666">应打：¥'+Number(it.should_amount).toFixed(2)+' / 实打：¥'+Number(it.actual_amount).toFixed(2)+'</div>'
        + '<div style="margin-top:6px;color:#666">方式：'+it.payment_method+'</div>'
        + '<div style="margin-top:6px;color:#999">时间：'+(it.payment_time || '-')+'</div>'
        + '<div style="margin-top:6px;color:#999">备注：'+(it.remark || '-')+'</div>'
        + '</div>';
    }).join('');
  }, function(err){
    if (err.code === 401) location.href = '/h5/login.php';
  });
});
</script>
<?php h5_footer('profile'); ?>
