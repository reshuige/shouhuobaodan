<?php
require __DIR__ . '/_common.php';
h5_header('报单详情');
$id = (int) ($_GET['id'] ?? 0);
?>
<div class="h5-header">
    <h2 style="margin:0">报单详情</h2>
    <div style="opacity:.9;margin-top:6px">流程状态和打款信息</div>
</div>

<div id="detailWrap"></div>

<script>
const orderId = <?php echo $id; ?>;
const ORDER_STATUS_TEXT = {
  pending_review: '待审核',
  stored: '入库审核',
  qc_done: '已经入库',
  completed: '等待打款',
  cancelled: '已驳回'
};
const PAYMENT_STATUS_TEXT = {
  pending: '待打款',
  paid: '已打款',
  failed: '打款失败'
};
if (!orderId) {
  document.getElementById('detailWrap').innerHTML = '<div class="card">参数错误</div>';
} else {
  Api.get('/api/orders/detail', {id: orderId}).then(function(res){
    handleApiRes(res, function(data){
      const o = data.order;
      const payment = data.payment;
      const logs = data.logs || [];
      const inboundImages = (o.inbound_image_urls || []).map(function (url) {
        return `<a href="${AppUI.escapeHtml(url)}" target="_blank">查看图片</a>`;
      }).join(' / ') || '-';
      document.getElementById('detailWrap').innerHTML = `
        <div class="card">
          <div><b>报单编号：</b>${o.order_no}</div>
          <div style="margin-top:6px;"><b>状态：</b><span class="status-pill">${o.status_text}</span></div>
          <div style="margin-top:6px;"><b>方式：</b>${o.delivery_method_text}</div>
          <div style="margin-top:6px;"><b>酒品：</b>${o.product_name_snapshot}</div>
          <div style="margin-top:6px;"><b>数量：</b>${o.quantity}</div>
          <div style="margin-top:6px;"><b>单价：</b>¥${Number(o.unit_price_snapshot).toFixed(2)}</div>
          <div style="margin-top:6px;"><b>预计金额：</b>¥${Number(o.estimated_amount).toFixed(2)}</div>
          <div style="margin-top:6px;"><b>结算金额：</b>${o.final_amount ? ('¥'+Number(o.final_amount).toFixed(2)) : '-'}</div>
          <div style="margin-top:6px;"><b>${o.delivery_method === 'express' ? '快递' : '联系信息'}：</b>${o.express_company || '-'} ${o.express_no ? ('/ ' + o.express_no) : ''}</div>
          <div style="margin-top:6px;"><b>备注：</b>${o.remark || '-'}</div>
        </div>
        <div class="card">
          <h3 style="margin:0 0 10px;">到货反馈</h3>
          <div><b>报单编号：</b>${o.order_no}</div>
          <div style="margin-top:6px;"><b>到货备注：</b>${o.inbound_remark || '-'}</div>
          <div style="margin-top:6px;"><b>库存情况：</b>${o.inventory_status || '-'}</div>
          <div style="margin-top:6px;"><b>反馈时间：</b>${o.inbound_checked_at || '-'}</div>
          <div style="margin-top:6px;"><b>反馈图片：</b>${inboundImages}</div>
        </div>
        <div class="card">
          <h3 style="margin:0 0 10px;">状态流转</h3>
          ${logs.map(function (l) {
            const oldStatus = l.old_status ? (ORDER_STATUS_TEXT[l.old_status] || l.old_status) : '初始';
            const newStatus = ORDER_STATUS_TEXT[l.new_status] || l.new_status;
            return '<div style="padding:8px 0;border-bottom:1px solid #f2f2f2;">' + l.created_at + '：' + oldStatus + ' → ' + newStatus + '（' + (l.remark || '-') + '）</div>';
          }).join('') || '<div>暂无日志</div>'}
        </div>
        <div class="card">
          <h3 style="margin:0 0 10px;">打款信息</h3>
          ${payment ? `
            <div>打款单号：${payment.payment_no}</div>
            <div style="margin-top:6px;">应打：¥${Number(payment.should_amount).toFixed(2)}</div>
            <div style="margin-top:6px;">实打：¥${Number(payment.actual_amount).toFixed(2)}</div>
            <div style="margin-top:6px;">状态：${PAYMENT_STATUS_TEXT[payment.status] || payment.status}</div>
            <div style="margin-top:6px;">时间：${payment.payment_time || '-'}</div>
            <div style="margin-top:6px;">备注：${payment.remark || '-'}</div>
          ` : '<div>暂无打款记录</div>'}
        </div>
      `;
    }, function(err){
      if (err.code === 401) {
        location.href = '/h5/login.php';
      }
    });
  });
}
</script>
<?php h5_footer('orders'); ?>
