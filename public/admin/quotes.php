<?php
require __DIR__ . '/_common.php';
admin_header('行情品类管理');
?>
<div class="admin-main">
  <div class="admin-card">
    <div class="admin-toolbar">
      <button class="layui-btn layui-btn-danger" id="addBtn">新增品类</button>
      <button class="layui-btn layui-btn-primary" id="reloadBtn">刷新</button>
    </div>
    <table class="layui-table" style="margin-top:10px;">
      <thead>
        <tr>
          <th>ID</th>
          <th>品类名称</th>
          <th>分类</th>
          <th>今日价</th>
          <th>昨日价</th>
          <th>涨跌</th>
          <th>显示</th>
          <th>状态</th>
          <th>排序</th>
          <th>更新时间</th>
          <th>操作</th>
        </tr>
      </thead>
      <tbody id="tbody"></tbody>
    </table>
  </div>
</div>

<script>
let listData = [];

function getModalForm(index) {
  const wrapper = AppUI.modal.get(index);
  return wrapper ? wrapper.querySelector('form') : null;
}

function openForm(item) {
  const data = item || {};
  const html = `
    <form style="padding:16px;" class="layui-form quote-form">
        <input type="hidden" name="id" value="${data.id || ''}">
        <div class="layui-form-item">
          <label style="display:block;margin-bottom:6px;">品类名称</label>
          <input class="layui-input" name="name" placeholder="例如：飞天茅台" value="${data.name || ''}">
        </div>
        <div class="layui-form-item">
          <label style="display:block;margin-bottom:6px;">分类名称</label>
          <input class="layui-input" name="category_name" placeholder="例如：飞天 / 精品 / 生肖" value="${data.category_name || ''}">
        </div>
        <div class="layui-form-item">
          <label style="display:block;margin-bottom:6px;">今日价格</label>
          <input class="layui-input" type="number" step="0.01" name="today_price" placeholder="今日价格" value="${data.today_price || 0}">
        </div>
        <div class="layui-form-item">
          <label style="display:block;margin-bottom:6px;">昨日价格</label>
          <input class="layui-input" type="number" step="0.01" name="yesterday_price" placeholder="昨日价格" value="${data.yesterday_price || 0}">
        </div>
        <div class="layui-form-item">
          <label style="display:block;margin-bottom:6px;">排序值</label>
          <input class="layui-input" type="number" name="sort_order" placeholder="排序" value="${data.sort_order || 0}">
        </div>
        <div class="layui-form-item">
          <label style="display:block;margin-bottom:6px;">备注</label>
          <textarea class="layui-textarea" name="remark" placeholder="备注">${data.remark || ''}</textarea>
        </div>
        <div class="layui-form-item">
          <label style="display:block;margin-bottom:6px;">前台显示</label>
          <label style="margin-right:16px;"><input type="radio" name="is_show" value="1" ${(Number(data.is_show ?? 1) === 1) ? 'checked' : ''}> 显示</label>
          <label><input type="radio" name="is_show" value="0" ${(Number(data.is_show ?? 1) === 0) ? 'checked' : ''}> 隐藏</label>
        </div>
        <div class="layui-form-item">
          <label style="display:block;margin-bottom:6px;">状态</label>
          <label style="margin-right:16px;"><input type="radio" name="status" value="1" ${(Number(data.status ?? 1) === 1) ? 'checked' : ''}> 启用</label>
          <label><input type="radio" name="status" value="0" ${(Number(data.status ?? 1) === 0) ? 'checked' : ''}> 停用</label>
        </div>
    </form>`;

  layer.open({
    type: 1,
    title: (item ? '编辑' : '新增') + '行情品类',
    area: ['520px', '620px'],
    content: html,
    btn: ['保存', '取消'],
    yes: function(index){
      const box = getModalForm(index);
      if (!box) {
        layer.msg('弹窗未正确加载，请刷新后重试');
        return;
      }
      const name = box.querySelector('input[name="name"]').value.trim();
      const categoryName = box.querySelector('input[name="category_name"]').value.trim();
      if (!name || !categoryName) {
        layer.msg('请完整填写品类名称和分类');
        return;
      }
      const formData = {
        id: box.querySelector('input[name="id"]').value,
        name: name,
        category_name: categoryName,
        today_price: box.querySelector('input[name="today_price"]').value,
        yesterday_price: box.querySelector('input[name="yesterday_price"]').value,
        sort_order: box.querySelector('input[name="sort_order"]').value,
        remark: box.querySelector('textarea[name="remark"]').value.trim(),
        is_show: (box.querySelector('input[name="is_show"]:checked') || { value: '1' }).value,
        status: (box.querySelector('input[name="status"]:checked') || { value: '1' }).value
      };
      Api.post('/api/admin/quotes/save', formData).then(function(res){
        handleApiRes(res, function(){
          layer.msg('保存成功');
          layer.close(index);
          loadList();
        });
      });
    }
  });
}

function openFormByEncoded(encoded) {
  const item = JSON.parse(decodeURIComponent(encoded));
  openForm(item);
}

function showHistory(id) {
  Api.get('/api/admin/quotes/history', {category_id: id}).then(function(res){
    if (res.code !== 0) return layer.msg(res.msg);
    const rows = res.data || [];
    const html = rows.map(r => `<tr><td>${r.price_date}</td><td>¥${Number(r.price).toFixed(2)}</td><td>${r.remark || '-'}</td><td>${r.created_at}</td></tr>`).join('');
    layer.open({
      type:1,
      title:'历史价格',
      area:['680px','500px'],
      content:`<div style="padding:16px;"><table class="layui-table"><thead><tr><th>日期</th><th>价格</th><th>备注</th><th>记录时间</th></tr></thead><tbody>${html || '<tr><td colspan="4">暂无记录</td></tr>'}</tbody></table></div>`
    });
  });
}

function renderTable() {
  const tbody = document.getElementById('tbody');
  tbody.innerHTML = listData.map(function(it){
    const changeColor = Number(it.change_amount) > 0 ? '#e62222' : (Number(it.change_amount) < 0 ? '#0c9f54' : '#999');
    return `<tr>
      <td>${it.id}</td>
      <td>${it.name}</td>
      <td>${it.category_name}</td>
      <td>¥${Number(it.today_price).toFixed(2)}</td>
      <td>¥${Number(it.yesterday_price).toFixed(2)}</td>
      <td style="color:${changeColor};">${Number(it.change_amount).toFixed(2)}</td>
      <td>${it.is_show==1?'显示':'隐藏'}</td>
      <td>${it.status==1?'启用':'停用'}</td>
      <td>${it.sort_order}</td>
      <td>${it.updated_at}</td>
      <td>
        <button class="layui-btn layui-btn-xs" onclick='openFormByEncoded("${encodeURIComponent(JSON.stringify(it))}")'>编辑</button>
        <button class="layui-btn layui-btn-xs layui-btn-primary" onclick='showHistory(${it.id})'>历史</button>
        <button class="layui-btn layui-btn-xs layui-btn-danger" onclick='delItem(${it.id})'>删除</button>
      </td>
    </tr>`;
  }).join('');
}

function delItem(id) {
  layer.confirm('确认删除该品类？', function(index){
    Api.post('/api/admin/quotes/delete', {id:id}).then(function(res){
      if (res.code === 0) {
        layer.msg('已删除');
        loadList();
      } else {
        layer.msg(res.msg);
      }
    });
    layer.close(index);
  });
}

function loadList() {
  Api.get('/api/admin/quotes/list').then(function(res){
    if (res.code !== 0) {
      if (res.code === 401) parent.location.href = '/admin/login.php';
      return layer.msg(res.msg);
    }
    listData = res.data || [];
    renderTable();
  });
}

document.getElementById('addBtn').addEventListener('click', function(){ openForm(null); });
document.getElementById('reloadBtn').addEventListener('click', loadList);
loadList();
</script>
<?php admin_footer(); ?>
