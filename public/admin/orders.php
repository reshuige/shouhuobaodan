<?php
require __DIR__ . '/_common.php';
admin_header('报单管理');
?>
<div class="admin-main">
  <div class="admin-card">
    <div class="layui-form layui-row layui-col-space10" style="margin-bottom:10px;">
      <div class="layui-col-md3"><input type="text" id="keyword" placeholder="报单号/手机号/姓名/快递单号" class="layui-input"></div>
      <div class="layui-col-md2">
        <select id="status">
          <option value="">全部状态</option>
          <option value="pending_review">待审核</option>
          <option value="stored">入库审核</option>
          <option value="qc_done">已经入库</option>
          <option value="cancelled">已驳回</option>
        </select>
      </div>
      <div class="layui-col-md2"><button class="layui-btn" id="searchBtn">搜索</button></div>
    </div>
    <div id="orderTable"></div>
  </div>
</div>

<script>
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
const STATUS_TRANSITIONS = {
  pending_review: [
    ['stored', '审核通过，进入入库审核'],
    ['cancelled', '驳回']
  ],
  stored: [
    ['qc_done', '已完成入库'],
    ['cancelled', '驳回']
  ],
  qc_done: [
    ['completed', '打款审核通过，进入等待打款'],
    ['cancelled', '驳回']
  ]
};

(function () {
  const tableWrap = document.getElementById('orderTable');
  const urlParams = new URLSearchParams(window.location.search);

  if (urlParams.get('keyword')) {
    document.getElementById('keyword').value = urlParams.get('keyword');
  }
  if (urlParams.get('status')) {
    document.getElementById('status').value = urlParams.get('status') === 'completed' ? '' : urlParams.get('status');
  }

  function buildPayoutText(order, bank) {
    const payoutType = bank.payout_type_text || '收款方式';
    const accountLine = bank.type === 'bank'
      ? ('银行卡号：' + (bank.bank_card_no || '-'))
      : (bank.type === 'alipay'
        ? ('支付宝账号：' + (bank.account_no || '-') + ' 收款码：' + (bank.qr_image_url || '-'))
        : ('微信号：' + (bank.wechat_id || '-') + ' 收款码：' + (bank.qr_image_url || '-')));
    return [
      '报单编号：' + (order.order_no || '-'),
      '用户姓名：' + (order.user_name || '-'),
      '用户手机号：' + (order.mobile || '-'),
      '收款方式：' + payoutType,
      '开户人：' + (bank.account_name || '-'),
      '银行：' + ((bank.bank_name || '-') + ' ' + (bank.bank_branch || '')),
      accountLine,
      '应打金额：¥' + Number(order.final_amount || order.estimated_amount || 0).toFixed(2),
      '备注：' + (order.remark || '-')
    ].join('\n');
  }

  function copyText(text, successMessage) {
    if (navigator.clipboard && window.isSecureContext) {
      navigator.clipboard.writeText(text).then(function () {
        layer.msg(successMessage || '已复制');
      }, function () {
        window.prompt('请手动复制：', text);
      });
      return;
    }
    window.prompt('请手动复制：', text);
  }

  function renderRows(rows) {
    const html = rows.length ? rows.map(function (d) {
      const actionButtons = [
        `<button class="layui-btn layui-btn-xs" data-action="detail" data-id="${d.id}">详情</button>`
      ];
      if (d.status === 'pending_review' || d.status === 'stored') {
        actionButtons.push(`<button class="layui-btn layui-btn-xs layui-btn-normal" data-action="update" data-payload="${encodeURIComponent(JSON.stringify(d))}">处理</button>`);
      }
      return `<tr>
        <td>${d.id}</td>
        <td>${AppUI.escapeHtml(d.order_no)}</td>
        <td>${AppUI.escapeHtml(d.user_name)}</td>
        <td>${AppUI.escapeHtml(d.mobile)}</td>
        <td>${AppUI.escapeHtml(d.product_name_snapshot)}</td>
        <td>${AppUI.escapeHtml(d.delivery_method_text || '-')}</td>
        <td>${d.quantity}</td>
        <td>${AppUI.escapeHtml(d.unit_price_snapshot)}</td>
        <td>${AppUI.escapeHtml(d.estimated_amount)}</td>
        <td>${d.final_amount ? AppUI.escapeHtml(d.final_amount) : '-'}</td>
        <td>${AppUI.escapeHtml(d.status_text)}</td>
        <td>${AppUI.escapeHtml(d.created_at)}</td>
        <td>
          ${actionButtons.join(' ')}
        </td>
      </tr>`;
    }).join('') : '<tr><td colspan="13" style="text-align:center;color:#999;">暂无数据</td></tr>';

    tableWrap.innerHTML = `<table class="layui-table">
      <thead>
        <tr>
          <th>ID</th>
          <th>报单编号</th>
          <th>用户姓名</th>
          <th>手机号</th>
          <th>酒品类</th>
          <th>方式</th>
          <th>数量</th>
          <th>单价</th>
          <th>预计金额</th>
          <th>结算金额</th>
          <th>状态</th>
          <th>提交时间</th>
          <th>操作</th>
        </tr>
      </thead>
      <tbody>${html}</tbody>
    </table>`;
  }

  function loadOrders() {
    Api.get('/api/admin/orders/list', {
      keyword: document.getElementById('keyword').value,
      status: document.getElementById('status').value,
      page: 1,
      limit: 100
    }).then(function (res) {
      if (res.code === 401) {
        parent.location.href = '/admin/login.php';
        return;
      }
      if (res.code !== 0) {
        layer.msg(res.msg || '加载失败');
        return;
      }
      const rows = (res.data || []).filter(function (item) {
        return item.status !== 'completed';
      });
      renderRows(rows);
    });
  }

  function showDetail(id) {
    Api.get('/api/admin/orders/detail', { id: id }).then(function (res) {
      if (res.code !== 0) {
        layer.msg(res.msg);
        return;
      }
      const info = res.data;
      const order = info.order;
      const bank = info.bank || {};
      const logs = info.logs || [];
      const payment = info.payment || null;
      const inboundImages = (order.inbound_image_urls || []).map(function(url){
        return `<a target="_blank" href="${AppUI.escapeHtml(url)}">查看图片</a>`;
      }).join(' / ') || '-';
      const payoutText = buildPayoutText(order, bank);
      layer.open({
        title: '报单详情 #' + order.order_no,
        area: ['860px', '680px'],
        content: `<div style="padding:16px;line-height:1.8;">
          <h3>用户信息</h3>
          <div>姓名：${AppUI.escapeHtml(order.user_name)} / 手机：${AppUI.escapeHtml(order.mobile)}</div>
          <div>实名状态：${AppUI.escapeHtml(order.realname_status)}</div>
          <h3 style="margin-top:10px;">收款信息</h3>
          <div>方式：${AppUI.escapeHtml(bank.payout_type_text || '-')}</div>
          <div>开户人：${AppUI.escapeHtml(bank.account_name || '-')}</div>
          <div>银行/账号：${AppUI.escapeHtml((bank.bank_name || '-') + ' ' + (bank.bank_branch || ''))} ${AppUI.escapeHtml(bank.bank_card_masked || bank.account_no_masked || '-')}</div>
          <div>微信号/收款码：${AppUI.escapeHtml(bank.wechat_id || '-')} ${bank.qr_image_url ? `<a target="_blank" href="${AppUI.escapeHtml(bank.qr_image_url)}">查看收款码</a>` : ''}</div>
          <div style="margin-top:10px;"><button class="layui-btn layui-btn-primary layui-btn-sm" id="copyPayoutBtn">复制打款信息</button></div>
          <h3 style="margin-top:10px;">商品信息</h3>
          <div>酒品：${AppUI.escapeHtml(order.product_name_snapshot)} / 数量：${order.quantity}</div>
          <div>方式：${AppUI.escapeHtml(order.delivery_method_text || '-')}</div>
          <div>单价：¥${Number(order.unit_price_snapshot).toFixed(2)} / 预计：¥${Number(order.estimated_amount).toFixed(2)} / 结算：${order.final_amount ? '¥' + Number(order.final_amount).toFixed(2) : '-'}</div>
          <h3 style="margin-top:10px;">发货信息</h3>
          <div>${order.delivery_method === 'express' ? '快递' : '联系信息'}：${AppUI.escapeHtml(order.express_company || '-')} / ${AppUI.escapeHtml(order.express_no || '-')}</div>
          <div>备注：${AppUI.escapeHtml(order.remark || '-')}</div>
          <h3 style="margin-top:10px;">入库核对</h3>
          <div>到货备注：${AppUI.escapeHtml(order.inbound_remark || '-')}</div>
          <div>库存情况：${AppUI.escapeHtml(order.inventory_status || '-')}</div>
          <div>核对时间：${AppUI.escapeHtml(order.inbound_checked_at || '-')}</div>
          <div>到货图片：${inboundImages}</div>
          <h3 style="margin-top:10px;">状态日志</h3>
          ${(logs.map(function (l) {
            const oldStatus = l.old_status ? (ORDER_STATUS_TEXT[l.old_status] || l.old_status) : '初始';
            const newStatus = ORDER_STATUS_TEXT[l.new_status] || l.new_status;
            return `<div>${AppUI.escapeHtml(l.created_at)} ${AppUI.escapeHtml(oldStatus)} -> ${AppUI.escapeHtml(newStatus)} (${AppUI.escapeHtml(l.operator_type)}) ${AppUI.escapeHtml(l.remark || '')}</div>`;
          }).join('') || '<div>暂无</div>')}
          <h3 style="margin-top:10px;">打款信息</h3>
          ${payment ? `<div>打款单号：${AppUI.escapeHtml(payment.payment_no)} 状态：${AppUI.escapeHtml(PAYMENT_STATUS_TEXT[payment.status] || payment.status)} 金额：¥${Number(payment.actual_amount).toFixed(2)}</div>` : '<div>暂无打款记录</div>'}
        </div>`,
        success: function(wrapper){
          const button = wrapper.querySelector('#copyPayoutBtn');
          if (!button) return;
          button.addEventListener('click', function () {
            copyText(payoutText, '打款信息已复制');
          });
        }
      });
    });
  }

  function copyPayoutInfo(id) {
    Api.get('/api/admin/orders/detail', { id: id }).then(function (res) {
      if (res.code !== 0) {
        layer.msg(res.msg || '加载失败');
        return;
      }
      copyText(buildPayoutText(res.data.order || {}, res.data.bank || {}), '打款信息已复制');
    });
  }

  function openUpdateModal(data) {
    const options = STATUS_TRANSITIONS[data.status] || [];
    if (!options.length) {
      layer.msg('当前状态无需继续处理');
      return;
    }
    const optionHtml = options.map(function (item) {
      return `<option value="${item[0]}">${item[1]}</option>`;
    }).join('');
    const inboundImageUrls = [];
    layer.open({
      title: '处理报单 - ' + data.order_no,
      area: ['560px', '560px'],
      content: `<div style="padding:16px;">
        <div class="layui-form">
          <div class="layui-form-item"><label>当前状态</label><input type="text" class="layui-input" value="${ORDER_STATUS_TEXT[data.status] || data.status}" disabled></div>
          <div class="layui-form-item"><label>下一步</label>
            <select id="newStatus">
              ${optionHtml}
            </select>
          </div>
          <div class="layui-form-item"><label>应打金额</label><input type="number" id="finalAmount" class="layui-input" value="${data.final_amount || data.estimated_amount || ''}" placeholder="只有打款审核时会用到"></div>
          <div class="layui-form-item"><label>到货备注</label><textarea id="inboundRemark" class="layui-textarea" placeholder="A岗填写到货情况，系统会反馈给客户"></textarea></div>
          <div class="layui-form-item"><label>库存情况</label><input type="text" id="inventoryStatus" class="layui-input" value="${AppUI.escapeHtml(data.inventory_status || '')}" placeholder="例如：已入库1瓶 / 缺件待补 / 标签破损"></div>
          <div class="layui-form-item">
            <label>到货图片</label>
            <div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;">
              <button type="button" class="layui-btn layui-btn-primary" id="uploadInboundBtn">上传图片</button>
              <input type="file" id="inboundFile" accept="image/*" multiple style="display:none;">
              <div id="inboundUploadList" style="font-size:12px;color:#666;"></div>
            </div>
          </div>
          <div class="layui-form-item"><label>原因/备注</label><textarea id="remark" class="layui-textarea" placeholder="驳回必须填写原因；打款审核可填写结算说明"></textarea></div>
        </div>
      </div>`,
      btn: ['确认更新', '取消'],
      success: function () {
        const statusSelect = document.getElementById('newStatus');
        const amountInput = document.getElementById('finalAmount');
        const uploadBtn = document.getElementById('uploadInboundBtn');
        const fileInput = document.getElementById('inboundFile');
        const uploadList = document.getElementById('inboundUploadList');
        const inboundRemarkInput = document.getElementById('inboundRemark');
        const inventoryInput = document.getElementById('inventoryStatus');

        inboundRemarkInput.value = data.inbound_remark || '';

        function renderInboundUploads() {
          uploadList.innerHTML = inboundImageUrls.map(function(url){
            return `<a target="_blank" href="${AppUI.escapeHtml(url)}" style="margin-right:8px;">图片</a>`;
          }).join('');
        }

        if (uploadBtn && fileInput) {
          uploadBtn.addEventListener('click', function () {
            fileInput.click();
          });
          fileInput.addEventListener('change', function () {
            const files = Array.from(fileInput.files || []);
            files.forEach(function(file){
              const fd = new FormData();
              fd.append('file', file);
              Api.post('/api/upload/image', fd).then(function(res){
                if (res.code === 0 && res.data && res.data.url) {
                  inboundImageUrls.push(res.data.url);
                  renderInboundUploads();
                  return;
                }
                layer.msg(res.msg || '上传失败');
              });
            });
          });
        }

        function syncAmountState() {
          const isInboundStep = statusSelect.value === 'qc_done';
          const isFinalStep = statusSelect.value === 'completed';
          amountInput.disabled = !isFinalStep;
          inboundRemarkInput.disabled = !isInboundStep;
          inventoryInput.disabled = !isInboundStep;
          document.getElementById('uploadInboundBtn').disabled = !isInboundStep;
          if (!isFinalStep && !amountInput.value) {
            amountInput.value = data.final_amount || data.estimated_amount || '';
          }
        }
        statusSelect.addEventListener('change', syncAmountState);
        syncAmountState();
      },
      yes: function (index) {
        const status = document.getElementById('newStatus').value;
        const remark = document.getElementById('remark').value;
        if (status === 'cancelled' && !remark.trim()) {
          layer.msg('驳回必须填写原因');
          return;
        }
        Api.post('/api/admin/orders/update', {
          id: data.id,
          status: status,
          final_amount: status === 'completed' ? document.getElementById('finalAmount').value : '',
          remark: remark,
          inbound_remark: status === 'qc_done' ? document.getElementById('inboundRemark').value : '',
          inbound_image_urls: status === 'qc_done' ? inboundImageUrls : [],
          inventory_status: status === 'qc_done' ? document.getElementById('inventoryStatus').value : ''
        }).then(function (res) {
          if (res.code === 0) {
            layer.msg('更新成功');
            layer.close(index);
            loadOrders();
            return;
          }
          layer.msg(res.msg || '更新失败');
        });
      }
    });
  }

  document.getElementById('searchBtn').addEventListener('click', loadOrders);
  tableWrap.addEventListener('click', function (event) {
    const target = event.target.closest('button[data-action]');
    if (!target) {
      return;
    }
    if (target.dataset.action === 'detail') {
      showDetail(Number(target.dataset.id || 0));
      return;
    }
    if (target.dataset.action === 'copy') {
      copyPayoutInfo(Number(target.dataset.id || 0));
      return;
    }
    if (target.dataset.action === 'update') {
      openUpdateModal(JSON.parse(decodeURIComponent(target.dataset.payload || '{}')));
    }
  });

  loadOrders();
})();
</script>
<?php admin_footer(); ?>
