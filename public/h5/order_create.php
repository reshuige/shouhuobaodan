<?php
require __DIR__ . '/_common.php';

$mode = trim((string) ($_GET['mode'] ?? ''));
$modeMap = [
    'express' => ['title' => '快递报单', 'subtitle' => '填写快递信息，选择酒品后提交报单'],
    'door' => ['title' => '预约上门', 'subtitle' => '填写上门说明，选择酒品后提交预约'],
    'storage' => ['title' => '我要寄存', 'subtitle' => '填写寄存说明，选择酒品后提交申请'],
];

if ($mode === '' || !isset($modeMap[$mode])) {
    h5_header('我要出货');
    ?>
	    <div class="service-hero">
	        <div style="font-size:34px;font-weight:900;color:#111827;">我要出货</div>
	        <div style="margin-top:8px;color:#64748b;line-height:1.7;">选择本次出货方式。快递、上门、寄存分别独立提交，后续后台会按方式审核处理。</div>
	    </div>

    <a class="service-card service-orange" href="/h5/order_create.php?mode=express">
        <div class="service-card-main">
            <h3 class="service-card-title">快递报单</h3>
            <p class="service-card-subtitle">填写快递单号后发货，适合已经寄件或准备发货的用户。</p>
            <span class="service-card-tag">点击进入</span>
        </div>
        <div class="service-card-illustration"></div>
    </a>

    <a class="service-card service-blue" href="/h5/order_create.php?mode=door">
        <div class="service-card-main">
            <h3 class="service-card-title">预约上门</h3>
            <p class="service-card-subtitle">填写上门时间、所在区域和联系人，提交后人工联系确认。</p>
            <span class="service-card-tag">点击进入</span>
        </div>
        <div class="service-card-illustration"></div>
    </a>

    <a class="service-card service-red" href="/h5/order_create.php?mode=storage">
        <div class="service-card-main">
            <h3 class="service-card-title">我要寄存</h3>
            <p class="service-card-subtitle">适合暂不结算的寄存业务，提交后后台安排仓储处理。</p>
            <span class="service-card-tag">点击进入</span>
        </div>
        <div class="service-card-illustration"></div>
    </a>
	    <?php
	    h5_footer('create');
	    return;
	}

h5_header($modeMap[$mode]['title']);
?>
<a class="mode-back" href="/h5/order_create.php">← 返回方式选择</a>

<div class="mode-header">
    <div>
        <h2 class="mode-header-title"><?php echo htmlspecialchars($modeMap[$mode]['title']); ?></h2>
        <div class="mode-header-subtitle"><?php echo htmlspecialchars($modeMap[$mode]['subtitle']); ?></div>
    </div>
</div>

<form id="modeOrderForm">
    <input type="hidden" name="delivery_method" value="<?php echo htmlspecialchars($mode); ?>">
    <input type="hidden" name="items" id="selectedItems">
    <input type="hidden" name="image_urls" id="imageUrls">

    <div class="mode-panel">
        <div class="mode-grid">
            <div class="quote-menu" id="quoteMenu"></div>
            <div class="quote-products" id="quoteProducts"></div>
        </div>
    </div>

    <div class="mode-info-grid">
        <?php if ($mode === 'express'): ?>
            <div class="mode-field">
                <div class="mode-field-title">快递公司</div>
                <input class="layui-input" type="text" name="express_company" placeholder="接受德邦 / 顺丰 / 京东等">
            </div>
            <div class="mode-field">
                <div class="mode-field-title">运单号</div>
                <textarea class="layui-textarea express-no-textarea" name="express_no" placeholder="支持多行填写，一行一个运单号"></textarea>
            </div>
        <?php elseif ($mode === 'door'): ?>
            <div class="mode-field">
                <div class="mode-field-title">上门联系手机号</div>
                <input class="layui-input" type="text" name="express_no" placeholder="用于联系确认上门时间">
            </div>
            <div class="mode-field">
                <div class="mode-field-title">上门区域 / 时间</div>
                <input class="layui-input" type="text" name="express_company" value="预约上门" readonly>
            </div>
        <?php else: ?>
            <div class="mode-field">
                <div class="mode-field-title">寄存类型</div>
                <input class="layui-input" type="text" name="express_company" value="我要寄存" readonly>
            </div>
            <div class="mode-field">
                <div class="mode-field-title">联系人手机</div>
                <input class="layui-input" type="text" name="express_no" placeholder="用于寄存联系，选填">
            </div>
        <?php endif; ?>
    </div>

    <div class="mode-field">
        <div class="mode-field-title"><?php echo $mode === 'express' ? '备注' : ($mode === 'door' ? '上门说明' : '寄存说明'); ?></div>
        <textarea class="layui-textarea" name="remark" placeholder="<?php echo $mode === 'express' ? '填写酒品补充信息、多个快递单号或备注内容' : ($mode === 'door' ? '填写上门时间、所在区域、联系人说明等' : '填写寄存需求、件数说明、备注内容'); ?>"></textarea>
    </div>

    <div class="mode-field">
        <div class="mode-field-title">上传图片</div>
        <button type="button" class="layui-btn layui-btn-primary" id="uploadBtn">上传酒品/发货照片</button>
        <input type="file" id="uploadFiles" accept="image/*" multiple style="display:none;">
        <div id="uploadList" style="margin-top:10px;"></div>
    </div>

    <div class="order-footer-bar">
        <div class="order-footer-total">
            <div class="order-footer-icon">🛒</div>
            <div class="order-footer-meta">
                <strong id="summaryAmount">总计：¥0.00</strong>
                <span id="summaryCount">已选 0 件酒品</span>
            </div>
        </div>
        <button type="submit" class="order-footer-button">立即报单</button>
    </div>
</form>

<script>
const ORDER_MODE = <?php echo json_encode($mode, JSON_UNESCAPED_UNICODE); ?>;
const quoteGroups = [];
const quoteMap = {};
const quantityMap = {};
let imageUrls = [];

function getChangeClass(change) {
  if (change > 0) return 'up';
  if (change < 0) return 'down';
  return 'flat';
}

function getSelectedItems() {
  return Object.keys(quantityMap)
    .filter(function(id){ return Number(quantityMap[id] || 0) > 0; })
    .map(function(id){
      return {
        quote_category_id: Number(id),
        quantity: Number(quantityMap[id] || 0)
      };
    });
}

function renderUploadList() {
  document.getElementById('uploadList').innerHTML = imageUrls.map(function(url){
    return '<div style="margin-top:6px;"><a target="_blank" href="'+url+'">'+url+'</a></div>';
  }).join('');
  document.getElementById('imageUrls').value = imageUrls.join(',');
}

function renderSummary() {
  const items = getSelectedItems();
  let totalCount = 0;
  let totalAmount = 0;
  items.forEach(function(item){
    const quote = quoteMap[item.quote_category_id];
    totalCount += item.quantity;
    totalAmount += Number(quote.today_price || 0) * item.quantity;
  });
  document.getElementById('summaryAmount').innerText = '总计：¥' + totalAmount.toFixed(2);
  document.getElementById('summaryCount').innerText = '已选 ' + totalCount + ' 件酒品';
  document.getElementById('selectedItems').value = JSON.stringify(items);
}

function updateQty(id, delta) {
  const next = Math.max(0, Number(quantityMap[id] || 0) + delta);
  quantityMap[id] = next;
  const input = document.querySelector('[data-qty-input="'+id+'"]');
  if (input) {
    input.value = next;
  }
  renderSummary();
}

function setQty(id, value) {
  quantityMap[id] = Math.max(0, Number(value || 0));
  renderSummary();
}

function renderProducts(groupKey) {
  const list = quoteGroups.find(function(group){ return group.key === groupKey; });
  const rows = list ? list.items : [];
  const wrap = document.getElementById('quoteProducts');
  wrap.innerHTML = rows.map(function(item){
    const change = Number(item.change_amount || 0);
    const cls = getChangeClass(change);
    return '<div class="quote-product-card">'
      + '<div class="quote-product-top">'
      + '<div>'
      + '<div class="quote-product-category">'+ item.category_name +'</div>'
      + '<div class="quote-product-name">'+ item.name +'</div>'
      + '<span class="quote-trend-link">查看价格趋势</span>'
      + '</div>'
      + '<div class="quote-rule-text">查看计算规则</div>'
      + '</div>'
      + '<div class="quote-product-price-row">'
      + '<div class="quote-price-main">¥<span class="amount">'+ Number(item.today_price).toFixed(2) +'</span><span class="quote-price-change '+ cls +'">'+ (change > 0 ? '+' : '') + change.toFixed(2) +'</span></div>'
      + '<div class="qty-stepper">'
      + '<button type="button" data-minus="'+ item.id +'">−</button>'
      + '<input class="layui-input" type="number" min="0" value="'+ Number(quantityMap[item.id] || 0) +'" data-qty-input="'+ item.id +'">'
      + '<button type="button" data-plus="'+ item.id +'">+</button>'
      + '</div>'
      + '</div>'
      + '</div>';
  }).join('') || '<div class="card">当前分组暂无酒品</div>';
}

function renderMenu(activeKey) {
  document.getElementById('quoteMenu').innerHTML = quoteGroups.map(function(group){
    return '<button type="button" class="quote-menu-item '+ (group.key === activeKey ? 'active' : '') +'" data-group="'+ group.key +'">'+ group.key +'</button>';
  }).join('');
}

function buildGroups(items) {
  const grouped = {};
  items.forEach(function(item){
    const key = item.category_name || '其他';
    if (!grouped[key]) {
      grouped[key] = [];
    }
    grouped[key].push(item);
    quoteMap[item.id] = item;
    if (!Object.prototype.hasOwnProperty.call(quantityMap, item.id)) {
      quantityMap[item.id] = 0;
    }
  });

  return Object.keys(grouped).map(function(key){
    return { key: key, items: grouped[key] };
  });
}

(function () {
  const form = document.getElementById('modeOrderForm');
  const submitBtn = form.querySelector('button[type="submit"]');
  let activeGroup = '';

  Api.get('/api/user/me').then(function(res){
    if (res.code !== 0) {
      location.href = '/h5/login.php';
      return;
    }

    Api.get('/api/quotes/list').then(function(res2){
      handleApiRes(res2, function(data){
        quoteGroups.push.apply(quoteGroups, buildGroups(data.items || []));
        activeGroup = quoteGroups[0] ? quoteGroups[0].key : '';
        renderMenu(activeGroup);
        renderProducts(activeGroup);
        renderSummary();
      });
    });
  });

  document.getElementById('quoteMenu').addEventListener('click', function(event){
    const target = event.target.closest('[data-group]');
    if (!target) return;
    activeGroup = target.dataset.group || '';
    renderMenu(activeGroup);
    renderProducts(activeGroup);
  });

  document.getElementById('quoteProducts').addEventListener('click', function(event){
    const plus = event.target.closest('[data-plus]');
    const minus = event.target.closest('[data-minus]');
    if (plus) {
      updateQty(Number(plus.dataset.plus), 1);
      return;
    }
    if (minus) {
      updateQty(Number(minus.dataset.minus), -1);
    }
  });

  document.getElementById('quoteProducts').addEventListener('input', function(event){
    const input = event.target.closest('[data-qty-input]');
    if (!input) return;
    setQty(Number(input.dataset.qtyInput), input.value);
  });

  document.getElementById('uploadBtn').addEventListener('click', function () {
    document.getElementById('uploadFiles').click();
  });

  document.getElementById('uploadFiles').addEventListener('change', async function () {
    const files = Array.from(this.files || []);
    for (const file of files) {
      const formData = new FormData();
      formData.append('file', file);
      const res = await Api.post('/api/upload/image', formData);
      if (res.code === 0) {
        imageUrls.push(res.data.url);
        renderUploadList();
      } else {
        layer.msg(res.msg || '上传失败');
        break;
      }
    }
    this.value = '';
  });

  form.addEventListener('submit', function(event){
    event.preventDefault();
    const items = getSelectedItems();
    if (!items.length) {
      layer.msg('请先选择酒品和数量');
      return;
    }

    const payload = AppUI.formToObject(form);
    payload.items = items;

    if (submitBtn.disabled) {
      layer.msg('请先完成实名认证');
      return;
    }

    if (ORDER_MODE === 'express' && (!payload.express_company || !payload.express_no)) {
      layer.msg('请填写快递公司和运单号');
      return;
    }

    Api.post('/api/orders/create', payload).then(function(res){
      handleApiRes(res, function(data, msg){
        layer.msg(msg || '提交成功');
        setTimeout(function(){
          location.href = '/h5/orders.php';
        }, 500);
      }, function(err){
        if (err.code === 401) {
          location.href = '/h5/login.php';
        }
      });
    });
  });
})();
</script>
<?php h5_footer('create'); ?>
