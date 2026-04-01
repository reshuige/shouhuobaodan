<?php
require __DIR__ . '/_common.php';
admin_header('库存管理');
?>
<div class="admin-main">
  <div class="admin-card">
    <div class="layui-form layui-row layui-col-space10" style="margin-bottom:10px;">
      <div class="layui-col-md3"><input type="text" id="keyword" placeholder="品类名称/分类" class="layui-input"></div>
      <div class="layui-col-md2"><button class="layui-btn" id="searchBtn">搜索</button></div>
      <div class="layui-col-md2"><button class="layui-btn layui-btn-danger" id="manualInBtn">手动入库</button></div>
      <div class="layui-col-md2"><button class="layui-btn layui-btn-warm" id="manualOutBtn">手动出库</button></div>
    </div>
    <div id="inventorySummary" class="admin-summary-grid" style="margin-bottom:12px;"></div>
    <div id="inventoryTable"></div>
  </div>

  <div class="admin-card">
    <h3 style="margin-top:0;">库存流水</h3>
    <div id="inventoryLogs"></div>
  </div>
</div>

<script>
(function () {
  const summaryWrap = document.getElementById('inventorySummary');
  const tableWrap = document.getElementById('inventoryTable');
  const logsWrap = document.getElementById('inventoryLogs');
  let categories = [];

  function getAvgCost(row) {
    const qty = Number(row?.stock_qty || 0);
    if (qty <= 0) return 0;
    return Number(row?.stock_amount || 0) / qty;
  }

  function renderSummary(rows) {
    const totalQty = rows.reduce(function (acc, row) { return acc + Number(row.stock_qty || 0); }, 0);
    const totalAmount = rows.reduce(function (acc, row) { return acc + Number(row.stock_amount || 0); }, 0);
    const positiveRows = rows.filter(function (row) { return Number(row.stock_qty || 0) > 0; });
    summaryWrap.innerHTML = `
      <div class="admin-summary-card" style="background:#eff6ff;">
        <div class="label">当前总库存</div>
        <div class="value">${totalQty}</div>
        <div class="sub">自动入库 + 手动出入库汇总</div>
      </div>
      <div class="admin-summary-card" style="background:#f0fdf4;">
        <div class="label">库存总价值</div>
        <div class="value">¥${totalAmount.toFixed(2)}</div>
        <div class="sub">按当前库存成本汇总</div>
      </div>
      <div class="admin-summary-card" style="background:#f0fdf4;">
        <div class="label">有库存品类</div>
        <div class="value">${positiveRows.length}</div>
        <div class="sub">仅统计库存大于 0 的品类</div>
      </div>
      <div class="admin-summary-card" style="background:#fff7ed;">
        <div class="label">品类总数</div>
        <div class="value">${rows.length}</div>
        <div class="sub">所有可维护行情品类</div>
      </div>
    `;
  }

  function renderTable(rows) {
    const html = rows.length ? rows.map(function (d) {
      return `<tr>
        <td>${d.id}</td>
        <td>${AppUI.escapeHtml(d.name)}</td>
        <td>${AppUI.escapeHtml(d.category_name)}</td>
        <td>${Number(d.stock_qty || 0)}</td>
        <td>¥${Number(d.stock_amount || 0).toFixed(2)}</td>
        <td>¥${(Number(d.stock_qty || 0) > 0 ? (Number(d.stock_amount || 0) / Number(d.stock_qty || 1)) : 0).toFixed(2)}</td>
        <td>${AppUI.escapeHtml(d.last_trans_at || '-')}</td>
        <td>
          <button class="layui-btn layui-btn-xs layui-btn-danger" data-action="in" data-id="${d.id}">入库</button>
          <button class="layui-btn layui-btn-xs layui-btn-warm" data-action="out" data-id="${d.id}">出库</button>
          <button class="layui-btn layui-btn-xs" data-action="logs" data-id="${d.id}">查看流水</button>
        </td>
      </tr>`;
    }).join('') : '<tr><td colspan="8" style="text-align:center;color:#999;">暂无库存数据</td></tr>';

    tableWrap.innerHTML = `<table class="layui-table">
      <thead>
        <tr>
          <th>ID</th>
          <th>品类名称</th>
          <th>分类</th>
          <th>当前库存</th>
          <th>库存价值</th>
          <th>均价</th>
          <th>最近变动</th>
          <th>操作</th>
        </tr>
      </thead>
      <tbody>${html}</tbody>
    </table>`;
  }

  function renderLogs(rows) {
    const html = rows.length ? rows.map(function (d) {
      const slipBtn = d.trans_type === 'out'
        ? `<button class="layui-btn layui-btn-xs" type="button" data-action="slip" data-id="${d.id}">出库单</button>`
        : '-';
      return `<tr>
        <td>${d.id}</td>
        <td>${AppUI.escapeHtml(d.category_name || '-')}</td>
        <td>${d.trans_type === 'in' ? '入库' : '出库'}</td>
        <td>${d.quantity}</td>
        <td>¥${Number(d.unit_price || 0).toFixed(2)}</td>
        <td>¥${Number(d.total_amount || 0).toFixed(2)}</td>
        <td>¥${Number(d.cost_amount || 0).toFixed(2)}</td>
        <td>${d.trans_type === 'out' ? ('¥' + Number(d.profit_amount || 0).toFixed(2)) : '-'}</td>
        <td>${d.before_qty}</td>
        <td>${d.after_qty}</td>
        <td>¥${Number(d.before_stock_amount || 0).toFixed(2)}</td>
        <td>¥${Number(d.after_stock_amount || 0).toFixed(2)}</td>
        <td>${d.source === 'order' ? '报单自动入库' : '后台手动'}</td>
        <td>${AppUI.escapeHtml(d.order_no || '-')}</td>
        <td>${AppUI.escapeHtml(d.remark || '-')}</td>
        <td>${slipBtn}</td>
        <td>${AppUI.escapeHtml(d.created_at)}</td>
      </tr>`;
    }).join('') : '<tr><td colspan="17" style="text-align:center;color:#999;">暂无流水记录</td></tr>';

    logsWrap.innerHTML = `<table class="layui-table">
      <thead>
        <tr>
          <th>ID</th>
          <th>品类</th>
          <th>类型</th>
          <th>数量</th>
          <th>单价</th>
          <th>成交额</th>
          <th>成本额</th>
          <th>利润</th>
          <th>变动前</th>
          <th>变动后</th>
          <th>变动前货值</th>
          <th>变动后货值</th>
          <th>来源</th>
          <th>关联报单</th>
          <th>备注</th>
          <th>单据</th>
          <th>时间</th>
        </tr>
      </thead>
      <tbody>${html}</tbody>
    </table>`;
  }

  function loadSummary() {
    Api.get('/api/admin/inventory/summary', {
      keyword: document.getElementById('keyword').value
    }).then(function (res) {
      if (res.code === 401) {
        parent.location.href = '/admin/login.php';
        return;
      }
      if (res.code !== 0) {
        layer.msg(res.msg || '加载失败');
        return;
      }
      categories = res.data || [];
      renderSummary(categories);
      renderTable(categories);
    });
  }

  function loadLogs(categoryId) {
    const params = categoryId ? { quote_category_id: categoryId } : {};
    Api.get('/api/admin/inventory/logs', params).then(function (res) {
      if (res.code !== 0) {
        layer.msg(res.msg || '加载流水失败');
        return;
      }
      renderLogs(res.data || []);
    });
  }

  function openTransForm(transType, categoryId) {
    const row = categories.find(function (item) { return Number(item.id) === Number(categoryId); });
    const title = transType === 'in' ? '手动入库' : '手动出库';
    layer.open({
      title: title,
      area: ['560px', '560px'],
      shadeClose: false,
      content: `<div style="padding:16px;" class="layui-form">
        <div class="layui-form-item">
          <select id="quoteCategoryId">
            ${categories.map(function (item) {
              const selected = Number(item.id) === Number(categoryId) ? 'selected' : '';
              return `<option value="${item.id}" ${selected}>${AppUI.escapeHtml(item.name)} / ${AppUI.escapeHtml(item.category_name)}</option>`;
            }).join('')}
          </select>
        </div>
        <div class="layui-form-item"><input class="layui-input calc-target" id="transQuantity" type="number" min="1" placeholder="数量"></div>
        <div class="layui-form-item"><input class="layui-input calc-target" id="unitPrice" type="number" min="0" step="0.01" placeholder="${transType === 'in' ? '入库价格' : '出库价格'}"></div>
        <div class="layui-form-item" style="display:grid;grid-template-columns:repeat(4,1fr);gap:8px;">
          ${['7','8','9','C','4','5','6','⌫','1','2','3','.','00','0','+1','×2'].map(function (key) {
            return `<button type="button" class="layui-btn layui-btn-primary calc-key" data-key="${key}" style="margin:0;">${key}</button>`;
          }).join('')}
        </div>
        <div class="layui-form-item">
          <div id="profitPreview" style="padding:10px 12px;border-radius:10px;background:#f8fafc;color:#334155;">
            ${transType === 'out'
              ? '利润：¥0.00'
              : '入库金额：¥0.00'}
          </div>
        </div>
        <div class="layui-form-item"><textarea class="layui-textarea" id="transRemark" placeholder="${transType === 'in' ? '填写手动入库原因' : '填写手动出库原因'}">${row ? (transType === 'out' ? ('当前库存：' + Number(row.stock_qty || 0)) : '') : ''}</textarea></div>
      </div>`,
      btn: ['确认', '取消'],
      success: function (wrapper) {
        const root = wrapper.querySelector('.layui-layer-content') || wrapper;
        const quantityInput = root.querySelector('#transQuantity');
        const priceInput = root.querySelector('#unitPrice');
        const categorySelect = root.querySelector('#quoteCategoryId');
        const profitPreview = root.querySelector('#profitPreview');
        let activeInput = priceInput;

        function selectedRow() {
          return categories.find(function (item) { return Number(item.id) === Number(categorySelect.value || 0); }) || row || {};
        }

        function updatePreview() {
          const currentRow = selectedRow();
          const qty = Number(quantityInput.value || 0);
          const price = Number(priceInput.value || 0);
          const avgCost = getAvgCost(currentRow);
          if (transType === 'out') {
            const unitProfit = price - avgCost;
            const totalProfit = unitProfit * qty;
            const color = totalProfit < 0 ? '#b91c1c' : '#166534';
            profitPreview.innerHTML = `平均入库价：¥${avgCost.toFixed(2)}<br>利润标签：<span style="font-weight:800;color:${color};">${totalProfit >= 0 ? '+' : ''}¥${totalProfit.toFixed(2)}</span>`;
            return;
          }
          profitPreview.innerHTML = `本次入库金额：<span style="font-weight:800;color:#0f766e;">¥${(qty * price).toFixed(2)}</span>`;
        }

        [quantityInput, priceInput].forEach(function (input) {
          input.addEventListener('focus', function () {
            activeInput = input;
          });
          input.addEventListener('input', updatePreview);
        });
        if (categorySelect) {
          categorySelect.addEventListener('change', updatePreview);
        }
        root.querySelectorAll('.calc-key').forEach(function (btn) {
          btn.addEventListener('click', function () {
            if (!activeInput) {
              activeInput = priceInput;
            }
            const key = btn.dataset.key || '';
            let value = String(activeInput.value || '');
            if (key === 'C') {
              activeInput.value = '';
            } else if (key === '⌫') {
              activeInput.value = value.slice(0, -1);
            } else if (key === '+1') {
              activeInput.value = String(Number(value || 0) + 1);
            } else if (key === '×2') {
              activeInput.value = String(Number(value || 0) * 2);
            } else {
              activeInput.value = value + key;
            }
            activeInput.dispatchEvent(new Event('input'));
            activeInput.focus();
          });
        });
        updatePreview();
      },
      yes: function (index) {
        Api.post('/api/admin/inventory/save', {
          quote_category_id: document.getElementById('quoteCategoryId').value,
          trans_type: transType,
          quantity: document.getElementById('transQuantity').value,
          unit_price: document.getElementById('unitPrice').value,
          remark: document.getElementById('transRemark').value
        }).then(function (res) {
          if (res.code === 0) {
            layer.msg(res.msg || '保存成功');
            layer.close(index);
            loadSummary();
            loadLogs();
            if (transType === 'out' && res.data && Number(res.data.transaction_id || 0) > 0) {
              setTimeout(function () {
                layer.confirm('出库成功，是否立即查看出库单？', function (confirmIndex) {
                  window.open('/admin/inventory_outbound_slip.php?id=' + encodeURIComponent(res.data.transaction_id), '_blank');
                  layer.close(confirmIndex);
                });
              }, 180);
            }
            return;
          }
          layer.msg(res.msg || '操作失败');
        });
      }
    });
  }

  document.getElementById('searchBtn').addEventListener('click', loadSummary);
  document.getElementById('manualInBtn').addEventListener('click', function () {
    openTransForm('in', categories[0] ? categories[0].id : 0);
  });
  document.getElementById('manualOutBtn').addEventListener('click', function () {
    openTransForm('out', categories[0] ? categories[0].id : 0);
  });
  tableWrap.addEventListener('click', function (event) {
    const btn = event.target.closest('button[data-action]');
    if (!btn) return;
    const id = Number(btn.dataset.id || 0);
    if (btn.dataset.action === 'in') {
      openTransForm('in', id);
      return;
    }
    if (btn.dataset.action === 'out') {
      openTransForm('out', id);
      return;
    }
    if (btn.dataset.action === 'logs') {
      loadLogs(id);
    }
  });

  logsWrap.addEventListener('click', function (event) {
    const btn = event.target.closest('button[data-action="slip"]');
    if (!btn) return;
    const id = Number(btn.dataset.id || 0);
    if (!id) return;
    window.open('/admin/inventory_outbound_slip.php?id=' + encodeURIComponent(id), '_blank');
  });

  loadSummary();
  loadLogs();
})();
</script>
<?php admin_footer(); ?>
