<?php
require __DIR__ . '/_common.php';
admin_header('用户管理');
?>
<div class="admin-main">
  <div class="admin-card">
    <div class="layui-form layui-row layui-col-space10" style="margin-bottom:10px;">
      <div class="layui-col-md3"><input type="text" id="keyword" placeholder="手机号/姓名" class="layui-input"></div>
      <div class="layui-col-md2">
        <select id="status">
          <option value="">全部状态</option>
          <option value="1">正常</option>
          <option value="0">禁用</option>
        </select>
      </div>
      <div class="layui-col-md2"><button class="layui-btn" id="searchBtn">搜索</button></div>
    </div>
    <div id="userTable"></div>
  </div>
</div>

<script>
(function () {
  const tableWrap = document.getElementById('userTable');
  const REALNAME_TEXT = {
    unsubmitted: '未提交',
    pending: '待审核',
    approved: '已通过',
    rejected: '已驳回'
  };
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
  const PAYOUT_REVIEW_TEXT = {
    pending: '待审核',
    approved: '已通过',
    rejected: '已驳回'
  };

  function bankCopyText(user, bank) {
    const detailLine = bank.type === 'bank'
      ? ('银行卡号：' + (bank.bank_card_no || '-'))
      : (bank.type === 'alipay'
        ? ('支付宝账号：' + (bank.account_no || '-') + ' 收款码：' + (bank.qr_image_url || '-'))
        : ('微信号：' + (bank.wechat_id || '-') + ' 收款码：' + (bank.qr_image_url || '-')));
    return [
      '用户姓名：' + (user.name || '-'),
      '手机号：' + (user.mobile || '-'),
      '收款方式：' + (bank.payout_type_text || '-'),
      '开户人：' + (bank.account_name || '-'),
      '银行：' + ((bank.bank_name || '-') + ' ' + (bank.bank_branch || '')),
      detailLine,
      '预留手机号：' + (bank.reserved_mobile || '-')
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

  function reviewVerify(userId, status, rejectReason, onSuccess) {
    Api.post('/api/admin/verifications/review', {
      user_id: userId,
      status: status,
      reject_reason: rejectReason || ''
    }).then(function (res) {
      if (res.code === 0) {
        layer.msg(status === 'approved' ? '实名认证已通过' : '实名认证已驳回');
        if (typeof onSuccess === 'function') {
          onSuccess();
        }
        return;
      }
      layer.msg(res.msg || '操作失败');
    });
  }

  function reviewPayout(userId, status, remark, onSuccess) {
    Api.post('/api/admin/users/payout-review', {
      user_id: userId,
      status: status,
      remark: remark || ''
    }).then(function (res) {
      if (res.code === 0) {
        layer.msg(res.msg || '收款信息已处理');
        if (typeof onSuccess === 'function') {
          onSuccess();
        }
        return;
      }
      layer.msg(res.msg || '操作失败');
    });
  }

  function renderMiniStats(summary) {
    const statusMap = summary.order_status || {};
    const statusItems = Object.keys(ORDER_STATUS_TEXT).map(function (key) {
      return `<div class="admin-mini-item"><span>${ORDER_STATUS_TEXT[key]}</span><strong>${statusMap[key] || 0}</strong></div>`;
    }).join('');
    return `
      <div class="admin-detail-stats">
        <div class="admin-mini-card"><span>报单总数</span><strong>${summary.orders_total || 0}</strong></div>
        <div class="admin-mini-card"><span>打款记录</span><strong>${summary.payments_total || 0}</strong></div>
        <div class="admin-mini-card"><span>待打款笔数</span><strong>${summary.pending_payment_count || 0}</strong></div>
        <div class="admin-mini-card"><span>待打金额</span><strong>¥${Number(summary.pending_payment_amount || 0).toFixed(2)}</strong></div>
        <div class="admin-mini-card"><span>累计已打款</span><strong>¥${Number(summary.paid_amount || 0).toFixed(2)}</strong></div>
      </div>
      <div class="admin-mini-grid">${statusItems}</div>
    `;
  }

  function renderRecentOrders(list) {
    if (!list.length) {
      return '<div class="table-empty">暂无最近报单</div>';
    }
    return `<div class="admin-compact-table">
      <table class="layui-table">
        <thead><tr><th>报单号</th><th>酒品</th><th>数量</th><th>金额</th><th>状态</th><th>时间</th></tr></thead>
        <tbody>${list.map(function (item) {
          return `<tr>
            <td>${AppUI.escapeHtml(item.order_no)}</td>
            <td>${AppUI.escapeHtml(item.product_name_snapshot)}</td>
            <td>${item.quantity}</td>
            <td>¥${Number(item.final_amount || item.estimated_amount || 0).toFixed(2)}</td>
            <td>${AppUI.escapeHtml(item.status_text || item.status)}</td>
            <td>${AppUI.escapeHtml(item.created_at)}</td>
          </tr>`;
        }).join('')}</tbody>
      </table>
    </div>`;
  }

  function renderRecentPayments(list) {
    if (!list.length) {
      return '<div class="table-empty">暂无最近打款</div>';
    }
    return `<div class="admin-compact-table">
      <table class="layui-table">
        <thead><tr><th>打款单号</th><th>报单号</th><th>应打</th><th>实打</th><th>状态</th><th>时间</th></tr></thead>
        <tbody>${list.map(function (item) {
          return `<tr>
            <td>${AppUI.escapeHtml(item.payment_no)}</td>
            <td>${AppUI.escapeHtml(item.order_no || '-')}</td>
            <td>¥${Number(item.should_amount || 0).toFixed(2)}</td>
            <td>¥${Number(item.actual_amount || 0).toFixed(2)}</td>
            <td>${AppUI.escapeHtml(PAYMENT_STATUS_TEXT[item.status] || item.status)}</td>
            <td>${AppUI.escapeHtml(item.payment_time || item.created_at || '-')}</td>
          </tr>`;
        }).join('')}</tbody>
      </table>
    </div>`;
  }

  function renderRows(rows) {
    const html = rows.length ? rows.map(function (d) {
      return `<tr>
        <td>${d.id}</td>
        <td>${AppUI.escapeHtml(d.mobile)}</td>
        <td>${AppUI.escapeHtml(d.name)}</td>
        <td>${AppUI.escapeHtml(d.id_card_masked)}</td>
        <td>${AppUI.escapeHtml(REALNAME_TEXT[d.realname_status] || d.realname_status)}</td>
        <td>${d.bank_count > 0 ? '已完善' : '未完善'}</td>
        <td>${d.order_count}</td>
        <td>${d.status == 1 ? '正常' : '禁用'}</td>
        <td>${AppUI.escapeHtml(d.created_at)}</td>
        <td>
          <button class="layui-btn layui-btn-xs" data-action="detail" data-id="${d.id}">详情</button>
          <button class="layui-btn layui-btn-xs ${d.status == 1 ? 'layui-btn-danger' : 'layui-btn-normal'}" data-action="toggle" data-id="${d.id}" data-status="${d.status == 1 ? 0 : 1}">
            ${d.status == 1 ? '禁用' : '启用'}
          </button>
        </td>
      </tr>`;
    }).join('') : '<tr><td colspan="10" style="text-align:center;color:#999;">暂无数据</td></tr>';

    tableWrap.innerHTML = `<table class="layui-table">
      <thead>
        <tr>
          <th>ID</th>
          <th>手机号</th>
          <th>姓名</th>
          <th>身份证(脱敏)</th>
          <th>实名状态</th>
          <th>收款信息</th>
          <th>报单数</th>
          <th>状态</th>
          <th>注册时间</th>
          <th>操作</th>
        </tr>
      </thead>
      <tbody>${html}</tbody>
    </table>`;
  }

  function loadUsers() {
    Api.get('/api/admin/users/list', {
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
      renderRows(res.data || []);
    });
  }

  function showDetail(id) {
    Api.get('/api/admin/users/detail', { id: id }).then(function (res) {
      if (res.code !== 0) {
        layer.msg(res.msg);
        return;
      }
      const u = res.data.user;
      const v = res.data.verify || {};
      const payoutAccounts = res.data.payout_accounts || [];
      const b = res.data.bank || payoutAccounts[0] || {};
      if (!b.payout_type_text && b.type) {
        b.payout_type_text = ({ bank: '银行卡', alipay: '支付宝', wechat: '微信' }[b.type] || b.type);
      }
      const payoutReviewStatus = b.review_status || (payoutAccounts[0] && payoutAccounts[0].review_status) || '';
      const payoutReviewRemark = b.review_remark || (payoutAccounts[0] && payoutAccounts[0].review_remark) || '';
      const summary = res.data.summary || {};
      const recentOrders = res.data.recent_orders || [];
      const recentPayments = res.data.recent_payments || [];
      const verifyImages = [
        ['身份证正面', v.id_card_front],
        ['身份证反面', v.id_card_back],
        ['手持身份证', v.handheld_id_card]
      ].filter(function (item) { return !!item[1]; });
      layer.open({
        title: '用户详情 #' + id,
        area: ['980px', '760px'],
        content: `<div class="admin-detail-panel">
          <div class="admin-detail-header">
            <div>
              <div class="admin-detail-title">${AppUI.escapeHtml(u.name || '未命名用户')}</div>
              <div class="admin-detail-subtitle">手机号 ${AppUI.escapeHtml(u.mobile)} · 注册于 ${AppUI.escapeHtml(u.created_at)}</div>
            </div>
            <div>
              <div class="admin-detail-tags">
                <span class="admin-tag">${u.status == 1 ? '正常' : '已禁用'}</span>
                <span class="admin-tag">${AppUI.escapeHtml(REALNAME_TEXT[u.realname_status] || u.realname_status || '未知')}</span>
                <span class="admin-tag">${payoutAccounts.length ? '已完善收款' : '未完善收款'}</span>
              </div>
              <div style="display:flex;gap:8px;justify-content:flex-end;flex-wrap:wrap;margin-top:12px;">
                <button class="layui-btn layui-btn-sm ${u.status == 1 ? 'layui-btn-danger' : 'layui-btn-normal'}" id="toggleUserBtn">${u.status == 1 ? '禁用用户' : '启用用户'}</button>
                ${v.status === 'pending' ? '<button class="layui-btn layui-btn-sm" id="approveVerifyBtn">实名通过</button><button class="layui-btn layui-btn-sm layui-btn-danger" id="rejectVerifyBtn">实名驳回</button>' : ''}
                ${payoutAccounts.length ? '<button class="layui-btn layui-btn-sm" id="approvePayoutBtn">收款通过</button><button class="layui-btn layui-btn-sm layui-btn-danger" id="rejectPayoutBtn">收款驳回</button>' : ''}
                <button class="layui-btn layui-btn-sm layui-btn-primary" id="viewUserOrdersBtn">查看报单</button>
                <button class="layui-btn layui-btn-sm layui-btn-primary" id="viewUserPaymentsBtn">查看打款</button>
              </div>
            </div>
          </div>
          ${renderMiniStats(summary)}
          <div class="admin-detail-grid">
            <section class="admin-detail-section">
              <h3>用户资料</h3>
              <div class="admin-kv-list">
                <div><span>姓名</span><strong>${AppUI.escapeHtml(u.name || '-')}</strong></div>
                <div><span>手机号</span><strong>${AppUI.escapeHtml(u.mobile || '-')}</strong></div>
                <div><span>身份证</span><strong>${AppUI.escapeHtml(u.id_card_masked || '-')}</strong></div>
                <div><span>头像</span><strong>${u.avatar ? `<a href="${AppUI.escapeHtml(u.avatar)}" target="_blank">查看</a>` : '-'}</strong></div>
              </div>
            </section>
            <section class="admin-detail-section">
              <h3>实名认证</h3>
              <div class="admin-kv-list">
                <div><span>状态</span><strong>${AppUI.escapeHtml(REALNAME_TEXT[v.status] || v.status || '未提交')}</strong></div>
                <div><span>实名姓名</span><strong>${AppUI.escapeHtml(v.real_name || '-')}</strong></div>
                <div><span>身份证</span><strong>${AppUI.escapeHtml(v.id_card_masked || '-')}</strong></div>
                <div><span>提交时间</span><strong>${AppUI.escapeHtml(v.created_at || '-')}</strong></div>
                <div><span>审核备注</span><strong>${AppUI.escapeHtml(v.reject_reason || '-')}</strong></div>
                <div><span>资料图片</span><strong>${verifyImages.length ? verifyImages.map(function (item) { return `<a href="${AppUI.escapeHtml(item[1])}" target="_blank">${item[0]}</a>`; }).join(' / ') : '-'}</strong></div>
              </div>
            </section>
            <section class="admin-detail-section admin-detail-section-wide">
              <div class="admin-section-head">
                <h3>收款信息</h3>
                <button class="layui-btn layui-btn-sm layui-btn-primary" id="copyUserBankBtn">复制默认收款信息</button>
              </div>
              <div class="admin-kv-list">
                <div><span>默认方式</span><strong>${AppUI.escapeHtml(b.payout_type_text || '-')}</strong></div>
                <div><span>审核状态</span><strong>${AppUI.escapeHtml(PAYOUT_REVIEW_TEXT[payoutReviewStatus] || (payoutReviewStatus || '-'))}</strong></div>
                <div><span>审核备注</span><strong>${AppUI.escapeHtml(payoutReviewRemark || '-')}</strong></div>
                <div><span>开户人</span><strong>${AppUI.escapeHtml(b.account_name || '-')}</strong></div>
                <div><span>银行</span><strong>${AppUI.escapeHtml((b.bank_name || '-') + ' ' + (b.bank_branch || ''))}</strong></div>
                <div><span>银行卡/账号</span><strong>${AppUI.escapeHtml(b.bank_card_masked || b.account_no_masked || '-')}</strong></div>
                <div><span>预留手机号</span><strong>${AppUI.escapeHtml(b.reserved_mobile || '-')}</strong></div>
                <div><span>微信号</span><strong>${AppUI.escapeHtml(b.wechat_id || '-')}</strong></div>
                <div><span>收款码</span><strong>${b.qr_image_url ? `<a href="${AppUI.escapeHtml(b.qr_image_url)}" target="_blank">查看</a>` : '-'}</strong></div>
                <div><span>备选收款</span><strong>${payoutAccounts.map(function(item){ return AppUI.escapeHtml(item.payout_type_text || ({bank:'银行卡',alipay:'支付宝',wechat:'微信'}[item.type] || item.type)); }).join(' / ') || '-'}</strong></div>
              </div>
            </section>
            <section class="admin-detail-section admin-detail-section-wide">
              <h3>最近报单</h3>
              ${renderRecentOrders(recentOrders)}
            </section>
            <section class="admin-detail-section admin-detail-section-wide">
              <h3>最近打款</h3>
              ${renderRecentPayments(recentPayments)}
            </section>
          </div>
        </div>`,
        success: function (wrapper, modalId) {
          const copyBtn = wrapper.querySelector('#copyUserBankBtn');
          if (copyBtn) {
            copyBtn.addEventListener('click', function () {
              if (!(b.bank_card_no || b.account_no || b.wechat_id || b.qr_image_url)) {
                layer.msg('该用户暂无收款信息');
                return;
              }
              copyText(bankCopyText(u, b), '收款信息已复制');
            });
          }

          const toggleBtn = wrapper.querySelector('#toggleUserBtn');
          if (toggleBtn) {
            toggleBtn.addEventListener('click', function () {
              toggleStatus(u.id, u.status == 1 ? 0 : 1);
              layer.close(modalId);
            });
          }

          const approveBtn = wrapper.querySelector('#approveVerifyBtn');
          if (approveBtn) {
            approveBtn.addEventListener('click', function () {
              reviewVerify(u.id, 'approved', '', function () {
                layer.close(modalId);
                loadUsers();
              });
            });
          }

          const rejectBtn = wrapper.querySelector('#rejectVerifyBtn');
          if (rejectBtn) {
            rejectBtn.addEventListener('click', function () {
              layer.prompt({ title: '请输入实名认证驳回原因' }, function (value) {
                if (!String(value || '').trim()) {
                  layer.msg('请填写驳回原因');
                  return;
                }
                reviewVerify(u.id, 'rejected', value, function () {
                  layer.close(modalId);
                  loadUsers();
                });
              });
            });
          }

          const approvePayoutBtn = wrapper.querySelector('#approvePayoutBtn');
          if (approvePayoutBtn) {
            approvePayoutBtn.addEventListener('click', function () {
              reviewPayout(u.id, 'approved', '', function () {
                layer.close(modalId);
                loadUsers();
              });
            });
          }

          const rejectPayoutBtn = wrapper.querySelector('#rejectPayoutBtn');
          if (rejectPayoutBtn) {
            rejectPayoutBtn.addEventListener('click', function () {
              layer.prompt({ title: '请输入收款信息驳回原因' }, function (value) {
                if (!String(value || '').trim()) {
                  layer.msg('请填写驳回原因');
                  return;
                }
                reviewPayout(u.id, 'rejected', value, function () {
                  layer.close(modalId);
                  loadUsers();
                });
              });
            });
          }

          const viewOrdersBtn = wrapper.querySelector('#viewUserOrdersBtn');
          if (viewOrdersBtn) {
            viewOrdersBtn.addEventListener('click', function () {
              window.location.href = '/admin/orders.php?keyword=' + encodeURIComponent(u.mobile || u.name || '');
            });
          }

          const viewPaymentsBtn = wrapper.querySelector('#viewUserPaymentsBtn');
          if (viewPaymentsBtn) {
            viewPaymentsBtn.addEventListener('click', function () {
              window.location.href = '/admin/payments.php?keyword=' + encodeURIComponent(u.mobile || u.name || '');
            });
          }
        }
      });
    });
  }

  function toggleStatus(id, status) {
    Api.post('/api/admin/users/toggle', { id: id, status: status }).then(function (res) {
      if (res.code === 0) {
        layer.msg('已更新');
        loadUsers();
        return;
      }
      layer.msg(res.msg || '操作失败');
    });
  }

  document.getElementById('searchBtn').addEventListener('click', loadUsers);
  tableWrap.addEventListener('click', function (event) {
    const target = event.target.closest('button[data-action]');
    if (!target) {
      return;
    }
    const id = Number(target.dataset.id || 0);
    if (target.dataset.action === 'detail') {
      showDetail(id);
      return;
    }
    if (target.dataset.action === 'toggle') {
      toggleStatus(id, Number(target.dataset.status || 0));
    }
  });

  loadUsers();
})();
</script>
<?php admin_footer(); ?>
