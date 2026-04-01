<?php
require __DIR__ . '/_common.php';
admin_header('微信号登记统计');
?>
<div class="admin-main">
  <div class="admin-card" style="margin-bottom:16px;">
    <div class="admin-detail-header" style="margin-bottom:12px;">
      <div>
        <div class="admin-detail-title" style="font-size:22px;">微信号 / 手机号统计</div>
        <div class="admin-detail-subtitle">前台公开登记，后台负责查询、统计和导出。</div>
      </div>
    </div>
    <div class="layui-form">
      <div class="layui-row layui-col-space12">
        <div class="layui-col-md4">
          <input type="text" id="wechatId" class="layui-input" placeholder="请输入微信号">
        </div>
        <div class="layui-col-md4">
          <input type="text" id="remark" class="layui-input" placeholder="备注，可选">
        </div>
        <div class="layui-col-md4">
          <button class="layui-btn layui-btn-danger" id="saveBtn">批量登记</button>
          <button class="layui-btn layui-btn-primary" id="clearBtn">清空</button>
        </div>
      </div>
      <div style="margin-top:12px;">
        <textarea id="mobileLines" class="layui-textarea" style="min-height:220px;" placeholder="手机号每行一个，例如：&#10;17602940929&#10;13800138000&#10;13900139000"></textarea>
      </div>
    </div>
  </div>

  <div class="admin-card">
    <div class="admin-toolbar">
      <input type="text" id="keyword" class="layui-input" style="max-width:320px;" placeholder="按手机号/微信号/备注搜索">
      <button class="layui-btn" id="searchBtn">搜索</button>
      <button class="layui-btn layui-btn-primary" id="reloadBtn">刷新</button>
      <button class="layui-btn layui-btn-danger" id="exportBtn">批量导出</button>
    </div>
    <table class="layui-table">
      <thead>
        <tr>
          <th>ID</th>
          <th>手机号</th>
          <th>微信号</th>
          <th>备注</th>
          <th>登记时间</th>
          <th>更新时间</th>
          <th>操作</th>
        </tr>
      </thead>
      <tbody id="tbody"></tbody>
    </table>
  </div>
</div>

<script>
(function () {
  let rows = [];

  function escapeAttr(value) {
    return AppUI.escapeHtml(value || '');
  }

  function render() {
    const tbody = document.getElementById('tbody');
    if (!rows.length) {
      tbody.innerHTML = '<tr><td colspan="7" style="text-align:center;color:#999;">暂无登记数据</td></tr>';
      return;
    }
    tbody.innerHTML = rows.map(function (row) {
      return `<tr>
        <td>${row.id}</td>
        <td>${escapeAttr(row.mobile)}</td>
        <td>${escapeAttr(row.wechat_id)}</td>
        <td>${escapeAttr(row.remark || '-')}</td>
        <td>${escapeAttr(row.created_at || '-')}</td>
        <td>${escapeAttr(row.updated_at || '-')}</td>
        <td>
          <button class="layui-btn layui-btn-xs layui-btn-primary" data-copy="${escapeAttr(row.mobile)}">复制手机号</button>
          <button class="layui-btn layui-btn-xs" data-copy-wechat="${escapeAttr(row.wechat_id)}">复制微信号</button>
          <button class="layui-btn layui-btn-xs layui-btn-danger" data-del="${row.id}">删除</button>
        </td>
      </tr>`;
    }).join('');
  }

  function load() {
    Api.get('/api/admin/wechat-registry/list', {
      keyword: document.getElementById('keyword').value || ''
    }).then(function (res) {
      if (res.code === 401) {
        parent.location.href = '/admin/login.php';
        return;
      }
      if (res.code !== 0) {
        layer.msg(res.msg || '加载失败');
        return;
      }
      rows = res.data || [];
      render();
    });
  }

  function copyText(text) {
    if (!text) {
      layer.msg('没有可复制内容');
      return;
    }
    if (navigator.clipboard && window.isSecureContext) {
      navigator.clipboard.writeText(text).then(function () {
        layer.msg('已复制');
      }, function () {
        window.prompt('请手动复制：', text);
      });
      return;
    }
    window.prompt('请手动复制：', text);
  }

  document.getElementById('saveBtn').addEventListener('click', function () {
    const payload = {
      wechat_id: (document.getElementById('wechatId').value || '').trim(),
      remark: (document.getElementById('remark').value || '').trim(),
      mobiles: (document.getElementById('mobileLines').value || '').trim()
    };
    Api.post('/api/admin/wechat-registry/save', payload).then(function (res) {
      if (res.code !== 0) {
        layer.msg(res.msg || '保存失败');
        return;
      }
      layer.msg('登记成功，共 ' + ((res.data && res.data.count) || 0) + ' 条');
      load();
    });
  });

  document.getElementById('clearBtn').addEventListener('click', function () {
    document.getElementById('wechatId').value = '';
    document.getElementById('remark').value = '';
    document.getElementById('mobileLines').value = '';
  });

  document.getElementById('searchBtn').addEventListener('click', load);
  document.getElementById('reloadBtn').addEventListener('click', function () {
    document.getElementById('keyword').value = '';
    load();
  });
  document.getElementById('exportBtn').addEventListener('click', function () {
    const keyword = document.getElementById('keyword').value || '';
    const exportUrl = Api.normalizeUrl('/api/admin/wechat-registry/export') + '&keyword=' + encodeURIComponent(keyword);
    window.open(exportUrl, '_blank');
  });

  document.getElementById('tbody').addEventListener('click', function (event) {
    const copyMobile = event.target.closest('[data-copy]');
    if (copyMobile) {
      copyText(copyMobile.getAttribute('data-copy') || '');
      return;
    }
    const copyWechat = event.target.closest('[data-copy-wechat]');
    if (copyWechat) {
      copyText(copyWechat.getAttribute('data-copy-wechat') || '');
      return;
    }
    const delBtn = event.target.closest('[data-del]');
    if (!delBtn) return;
    const id = Number(delBtn.getAttribute('data-del') || 0);
    if (!id) return;
    layer.confirm('确认删除这条登记记录？', function (index) {
      Api.post('/api/admin/wechat-registry/delete', { id: id }).then(function (res) {
        if (res.code !== 0) {
          layer.msg(res.msg || '删除失败');
          return;
        }
        layer.msg('已删除');
        layer.close(index);
        load();
      });
    });
  });

  load();
})();
</script>
<?php admin_footer(); ?>
