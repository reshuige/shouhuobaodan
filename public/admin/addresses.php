<?php
require __DIR__ . '/_common.php';
admin_header('收货地址管理');
?>
<div class="admin-main">
  <div class="admin-card">
    <button class="layui-btn layui-btn-danger" id="addBtn">新增地址</button>
    <button class="layui-btn layui-btn-primary" id="reloadBtn">刷新</button>
    <table class="layui-table" style="margin-top:10px;">
      <thead>
      <tr>
        <th>ID</th>
        <th>收货人</th>
        <th>手机号</th>
        <th>省市区</th>
        <th>详细地址</th>
        <th>默认</th>
        <th>状态</th>
        <th>备注</th>
        <th>操作</th>
      </tr>
      </thead>
      <tbody id="tbody"></tbody>
    </table>
  </div>
</div>

<script>
let rows = [];

function openForm(item) {
  const d = item || {};
  const html = `
    <div style="padding:16px;" class="layui-form">
      <input type="hidden" id="id" value="${d.id || ''}">
      <div class="layui-form-item"><input class="layui-input" id="receiver_name" placeholder="收货人" value="${d.receiver_name || ''}"></div>
      <div class="layui-form-item"><input class="layui-input" id="receiver_mobile" placeholder="手机号" value="${d.receiver_mobile || ''}"></div>
      <div class="layui-form-item"><input class="layui-input" id="province" placeholder="省" value="${d.province || ''}"></div>
      <div class="layui-form-item"><input class="layui-input" id="city" placeholder="市" value="${d.city || ''}"></div>
      <div class="layui-form-item"><input class="layui-input" id="district" placeholder="区" value="${d.district || ''}"></div>
      <div class="layui-form-item"><input class="layui-input" id="detail_address" placeholder="详细地址" value="${d.detail_address || ''}"></div>
      <div class="layui-form-item"><textarea class="layui-textarea" id="remark" placeholder="备注">${d.remark || ''}</textarea></div>
      <div class="layui-form-item">
        <label>默认</label>
        <input type="radio" name="is_default" value="1" title="是" ${Number(d.is_default||0)===1?'checked':''}>
        <input type="radio" name="is_default" value="0" title="否" ${Number(d.is_default||0)!==1?'checked':''}>
      </div>
      <div class="layui-form-item">
        <label>状态</label>
        <input type="radio" name="status" value="1" title="启用" ${Number(d.status||1)===1?'checked':''}>
        <input type="radio" name="status" value="0" title="停用" ${Number(d.status||1)!==1?'checked':''}>
      </div>
    </div>`;

  layer.open({
    type:1,
    title:(item ? '编辑' : '新增') + '地址',
    area:['520px','720px'],
    content:html,
    btn:['保存','取消'],
    yes:function(index){
      const box = document.querySelector('.layui-layer-content .layui-form');
      const data = {
        id: box.querySelector('#id').value,
        receiver_name: box.querySelector('#receiver_name').value,
        receiver_mobile: box.querySelector('#receiver_mobile').value,
        province: box.querySelector('#province').value,
        city: box.querySelector('#city').value,
        district: box.querySelector('#district').value,
        detail_address: box.querySelector('#detail_address').value,
        remark: box.querySelector('#remark').value,
        is_default: box.querySelector('input[name="is_default"]:checked').value,
        status: box.querySelector('input[name="status"]:checked').value
      };
      Api.post('/api/admin/addresses/save', data).then(function(res){
        if (res.code === 0) {
          layer.msg('保存成功');
          layer.close(index);
          load();
        } else {
          layer.msg(res.msg);
        }
      });
    }
  });
}

function openFormByEncoded(encoded) {
  const item = JSON.parse(decodeURIComponent(encoded));
  openForm(item);
}

function setDefault(id) {
  Api.post('/api/admin/addresses/set-default', {id:id}).then(function(res){
    if (res.code === 0) {
      layer.msg('已设默认');
      load();
    } else {
      layer.msg(res.msg);
    }
  });
}

function delAddress(id) {
  layer.confirm('确认删除该地址？', function(index){
    Api.post('/api/admin/addresses/delete', {id:id}).then(function(res){
      if (res.code === 0) {
        layer.msg('已删除');
        load();
      } else {
        layer.msg(res.msg);
      }
    });
    layer.close(index);
  });
}

function render() {
  document.getElementById('tbody').innerHTML = rows.map(function(r){
    return `<tr>
      <td>${r.id}</td>
      <td>${r.receiver_name}</td>
      <td>${r.receiver_mobile}</td>
      <td>${r.province}${r.city}${r.district}</td>
      <td>${r.detail_address}</td>
      <td>${r.is_default==1?'是':'否'}</td>
      <td>${r.status==1?'启用':'停用'}</td>
      <td>${r.remark || '-'}</td>
      <td>
        <button class="layui-btn layui-btn-xs" onclick='openFormByEncoded("${encodeURIComponent(JSON.stringify(r))}")'>编辑</button>
        <button class="layui-btn layui-btn-xs layui-btn-primary" onclick='setDefault(${r.id})'>设默认</button>
        <button class="layui-btn layui-btn-xs layui-btn-danger" onclick='delAddress(${r.id})'>删除</button>
      </td>
    </tr>`;
  }).join('');
}

function load() {
  Api.get('/api/admin/addresses/list').then(function(res){
    if (res.code !== 0) {
      if (res.code === 401) parent.location.href = '/admin/login.php';
      return layer.msg(res.msg);
    }
    rows = res.data || [];
    render();
  });
}

document.getElementById('addBtn').addEventListener('click', function(){ openForm(null); });
document.getElementById('reloadBtn').addEventListener('click', load);
load();
</script>
<?php admin_footer(); ?>
