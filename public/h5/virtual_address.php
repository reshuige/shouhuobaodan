<?php
require __DIR__ . '/_common.php';
h5_header('虚拟地址');
?>
<div class="h5-header">
    <h2 style="margin:0">虚拟地址生成器</h2>
    <div style="opacity:.9;margin-top:6px">先输入“姓名 手机号”，再批量生成附近虚拟地址</div>
</div>

<div class="card">
    <div style="font-weight:800;font-size:18px;margin-bottom:8px;">输入姓名和手机号</div>
    <div class="text-muted" style="line-height:1.7;margin-bottom:12px;">每行一组，格式例如：张三 13800138000</div>
    <textarea class="layui-textarea" id="userListInput" placeholder="张三 13800138000&#10;李四 13900139000"></textarea>
</div>

<div class="card">
    <div style="font-weight:800;font-size:18px;margin-bottom:8px;">生成数量</div>
    <input class="layui-input" id="generateCount" type="number" min="1" max="100" value="5" placeholder="请输入生成数量">
    <div class="mode-address-actions" style="margin-top:14px;">
        <button type="button" class="layui-btn layui-btn-danger" id="generateBtn">按数量生成</button>
        <button type="button" class="layui-btn layui-btn-primary" id="quickBtn">直接生成5条</button>
        <button type="button" class="layui-btn layui-btn-primary" id="copyAllBtn">复制全部</button>
    </div>
</div>

<div id="resultList"></div>

<script>
const PREFIX = '中国陕西省西安市未央区张家堡街道';
const REGION_TEXT = '陕西省西安市未央区张家堡街道';
const coreAddresses = [
  '中国陕西省西安市未央区张家堡街道常青二路海棠花园',
  '中国陕西省西安市未央区张家堡街道常青二路斯惟小区',
  '中国陕西省西安市未央区张家堡街道常青二路益友便民集市',
  '中国陕西省西安市未央区张家堡街道常青二路紫薇开元盛景'
];
const keywords = ['热水', '水哥', '梦妮', '孙阳'];
const defaultUsers = [
  { name: '张三', phone: '13800138000' },
  { name: '李四', phone: '13900139000' },
  { name: '王五', phone: '13700137000' },
  { name: '赵六', phone: '13600136000' },
  { name: '钱七', phone: '13500135000' }
];

let currentAddresses = [];

function getRandomInt(min, max) {
  return Math.floor(Math.random() * (max - min + 1)) + min;
}

function shuffle(arr) {
  const next = arr.slice();
  for (let i = next.length - 1; i > 0; i -= 1) {
    const j = Math.floor(Math.random() * (i + 1));
    const tmp = next[i];
    next[i] = next[j];
    next[j] = tmp;
  }
  return next;
}

function generateSingleAddress() {
  const base = coreAddresses[Math.floor(Math.random() * coreAddresses.length)];
  let partList = [];
  if (base.includes('集市')) {
    partList = [getRandomInt(1, 10) + '区', getRandomInt(1, 150) + '号', '柜' + getRandomInt(1, 88)];
  } else {
    partList = [getRandomInt(1, 32) + '栋', getRandomInt(1, 4) + '单元', getRandomInt(101, 2802) + '室'];
  }
  const mixed = shuffle(partList);
  const keyword = keywords[Math.floor(Math.random() * keywords.length)];
  return base + ' ' + mixed[0] + keyword + mixed[1] + mixed[2];
}

function removePrefix(text) {
  if (!text) return '';
  return text.startsWith(PREFIX) ? text.slice(PREFIX.length).trim() : text.trim();
}

function parseUsers() {
  const lines = document.getElementById('userListInput').value.trim().split(/\n+/).filter(Boolean);
  return lines.map(function(line){
    const parts = line.trim().split(/\s+/);
    if (parts.length < 2) return null;
    return {
      name: parts.slice(0, -1).join(' '),
      phone: parts[parts.length - 1]
    };
  }).filter(Boolean);
}

function copyText(text, successText) {
  if (navigator.clipboard && window.isSecureContext) {
    return navigator.clipboard.writeText(text).then(function () {
      layer.msg(successText || '已复制');
      return true;
    }).catch(function () {
      return legacyCopy(text, successText);
    });
  }
  return Promise.resolve(legacyCopy(text, successText));
}

function legacyCopy(text, successText) {
  const input = document.createElement('textarea');
  input.value = text;
  input.style.position = 'fixed';
  input.style.opacity = '0';
  document.body.appendChild(input);
  input.select();
  try {
    document.execCommand('copy');
    layer.msg(successText || '已复制');
    input.remove();
    return true;
  } catch (error) {
    input.remove();
    layer.msg('复制失败，请手动复制');
    return false;
  }
}

function renderAddresses() {
  const wrap = document.getElementById('resultList');
  if (!currentAddresses.length) {
    wrap.innerHTML = '<div class="card text-muted" style="text-align:center;">还没有生成虚拟地址</div>';
    return;
  }

  wrap.innerHTML = currentAddresses.map(function(item, index){
    const detail = removePrefix(item.fullAddress);
    const full = item.name + '，' + item.phone + '，' + detail;
    return '<div class="card">'
      + '<div style="font-weight:900;font-size:18px;">虚拟地址 #' + (index + 1) + '</div>'
      + '<div style="margin-top:10px;line-height:1.9;">'
      + '<div><b>姓名：</b>' + AppUI.escapeHtml(item.name) + '</div>'
      + '<div><b>手机号：</b>' + AppUI.escapeHtml(item.phone) + '</div>'
      + '<div><b>所在地区：</b>' + REGION_TEXT + '</div>'
      + '<div><b>详细地址：</b>' + AppUI.escapeHtml(detail) + '</div>'
      + '</div>'
      + '<div class="mode-address-actions">'
      + '<button type="button" class="layui-btn layui-btn-primary" data-copy="name" data-index="' + index + '">复制姓名</button>'
      + '<button type="button" class="layui-btn layui-btn-primary" data-copy="phone" data-index="' + index + '">复制手机号</button>'
      + '<button type="button" class="layui-btn layui-btn-primary" data-copy="detail" data-index="' + index + '">复制详细地址</button>'
      + '<button type="button" class="layui-btn layui-btn-danger" data-copy="full" data-index="' + index + '">复制整条地址</button>'
      + '</div>'
      + '<div style="margin-top:10px;padding:12px;border-radius:14px;background:#fffaf0;border:1px dashed #f0ad4e;color:#8a5a00;">复制内容：' + AppUI.escapeHtml(full) + '</div>'
      + '</div>';
  }).join('');
}

function generateFromUsers(users, count) {
  currentAddresses = [];
  for (let i = 0; i < count; i += 1) {
    const user = users[i % users.length];
    currentAddresses.push({
      name: user.name,
      phone: user.phone,
      fullAddress: generateSingleAddress()
    });
  }
  renderAddresses();
}

(function () {
  renderAddresses();

  document.getElementById('generateBtn').addEventListener('click', function () {
    const users = parseUsers();
    const count = Number(document.getElementById('generateCount').value || 0);
    if (!users.length) {
      layer.msg('请先输入姓名和手机号');
      return;
    }
    if (!count || count < 1) {
      layer.msg('请输入正确的生成数量');
      return;
    }
    generateFromUsers(users, count);
  });

  document.getElementById('quickBtn').addEventListener('click', function () {
    const users = parseUsers();
    generateFromUsers(users.length ? users : defaultUsers, 5);
  });

  document.getElementById('copyAllBtn').addEventListener('click', function () {
    if (!currentAddresses.length) {
      layer.msg('请先生成地址');
      return;
    }
    const text = currentAddresses.map(function(item){
      return item.name + '，' + item.phone + '，' + removePrefix(item.fullAddress);
    }).join('\n');
    copyText(text, '全部地址已复制');
  });

  document.getElementById('resultList').addEventListener('click', function (event) {
    const button = event.target.closest('[data-copy]');
    if (!button) return;
    const index = Number(button.dataset.index || 0);
    const item = currentAddresses[index];
    if (!item) return;
    const detail = removePrefix(item.fullAddress);
    const payloadMap = {
      name: item.name,
      phone: item.phone,
      detail: detail,
      full: item.name + '，' + item.phone + '，' + detail
    };
    copyText(payloadMap[button.dataset.copy], '已复制');
  });
})();
</script>
<?php h5_footer('profile'); ?>
