<?php
require __DIR__ . '/_common.php';
admin_header('系统设置');
?>
<div class="admin-main">
  <div class="admin-card">
    <table class="layui-table">
      <thead><tr><th style="width:220px;">配置键</th><th>配置值</th><th style="width:180px;">备注</th><th style="width:120px;">操作</th></tr></thead>
      <tbody id="tbody"></tbody>
    </table>
  </div>
</div>

<script>
let rows = [];

function saveItem(key) {
  const value = document.getElementById('val_' + key).value;
  Api.post('/api/admin/settings/save', {key, value}).then(function(res){
    if (res.code === 0) {
      layer.msg('已保存');
    } else {
      layer.msg(res.msg);
    }
  });
}

function render() {
  document.getElementById('tbody').innerHTML = rows.map(function(r){
    return `<tr>
      <td>${r.key}</td>
      <td><input class="layui-input" id="val_${r.key}" value="${(r.value || '').replace(/"/g, '&quot;')}"></td>
      <td>${r.remark || '-'}</td>
      <td><button class="layui-btn layui-btn-xs" onclick="saveItem('${r.key}')">保存</button></td>
    </tr>`;
  }).join('');
}

Api.get('/api/admin/settings/list').then(function(res){
  if (res.code !== 0) {
    if (res.code === 401) parent.location.href = '/admin/login.php';
    return layer.msg(res.msg);
  }
  rows = res.data || [];
  render();
});
</script>
<?php admin_footer(); ?>
