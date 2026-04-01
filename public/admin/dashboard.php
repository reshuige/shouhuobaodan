<?php
require __DIR__ . '/_common.php';
admin_header('控制台');
?>
<div class="admin-main">
  <div class="admin-card">
    <h2 style="margin-top:0;">运营看板</h2>
    <div id="statsWrap"></div>
  </div>
</div>

<script>
Api.get('/api/admin/dashboard').then(function(res){
  if (res.code !== 0) {
    parent.location.href = '/admin/login.php';
    return;
  }
  const d = res.data;
  document.getElementById('statsWrap').innerHTML = `
    <div class="admin-stat"><div>注册用户</div><div class="num">${d.users}</div></div>
    <div class="admin-stat"><div>报单总数</div><div class="num">${d.orders}</div></div>
    <div class="admin-stat"><div>待审核报单</div><div class="num">${d.pending_review}</div></div>
    <div class="admin-stat"><div>入库审核</div><div class="num">${d.stored}</div></div>
    <div class="admin-stat"><div>已经入库</div><div class="num">${d.qc_done}</div></div>
    <div class="admin-stat"><div>等待打款</div><div class="num">${d.pending_payment}</div></div>
    <div class="admin-stat"><div>当前总库存</div><div class="num">${d.inventory_total}</div></div>
    <div class="admin-stat"><div>库存总价值</div><div class="num">¥${Number(d.inventory_amount).toFixed(2)}</div></div>
    <div class="admin-stat"><div>今日报单</div><div class="num">${d.today_order}</div></div>
    <div class="admin-stat"><div>今日打款金额</div><div class="num">¥${Number(d.today_payment).toFixed(2)}</div></div>
    <div style="clear:both"></div>
    <div style="margin-top:14px;color:#999">行情最近更新时间：${d.quote_updated_at || '-'}</div>
  `;
});
</script>
<?php admin_footer(); ?>
