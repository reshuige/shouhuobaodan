<?php
require_once dirname(__DIR__, 2) . '/app/bootstrap.php';

$admin = require_admin();
ensure_inventory_tables();

$id = (int) ($_GET['id'] ?? 0);
if ($id <= 0) {
    http_response_code(400);
    echo '参数错误';
    exit;
}

$stmt = db()->prepare("
    SELECT
      t.*,
      q.name AS category_name,
      q.category_name AS category_group,
      a.username AS operator_name
    FROM inventory_transactions t
    LEFT JOIN quote_categories q ON q.id = t.quote_category_id
    LEFT JOIN admins a ON a.id = t.operator_id
    WHERE t.id = ?
    LIMIT 1
");
$stmt->execute([$id]);
$row = $stmt->fetch();

if (!$row) {
    http_response_code(404);
    echo '出库单不存在';
    exit;
}

if (($row['trans_type'] ?? '') !== 'out') {
    http_response_code(400);
    echo '该记录不是出库单';
    exit;
}

$slipNo = 'CK' . str_pad((string) $id, 8, '0', STR_PAD_LEFT);
$createdAt = $row['created_at'] ?? date('Y-m-d H:i:s');
$date = strtotime($createdAt) ? date('Y-m-d', strtotime($createdAt)) : $createdAt;
$operatorName = $row['operator_name'] ?: ($admin['username'] ?? '管理员');
$quantity = (int) ($row['quantity'] ?? 0);
$unitPrice = (float) ($row['unit_price'] ?? 0);
$totalAmount = (float) ($row['total_amount'] ?? 0);
$costAmount = (float) ($row['cost_amount'] ?? 0);
$profitAmount = (float) ($row['profit_amount'] ?? 0);
$unitName = '瓶';
$specText = '1*1';
$printTime = strtotime($createdAt) ? date('Y-m-d H:i:s', strtotime($createdAt)) : $createdAt;
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>库存出库单 <?php echo htmlspecialchars($slipNo, ENT_QUOTES, 'UTF-8'); ?></title>
  <style>
    :root {
      --line: #d7dde6;
      --text: #1f2937;
      --muted: #6b7280;
      --strong: #3b82f6;
      --paper: #ffffff;
      --bg: #eef3f8;
    }
    * { box-sizing: border-box; }
    body {
      margin: 0;
      background: var(--bg);
      color: var(--text);
      font-family: "PingFang SC", "Microsoft YaHei", sans-serif;
    }
    .toolbar {
      position: sticky;
      top: 0;
      z-index: 2;
      display: flex;
      justify-content: center;
      gap: 12px;
      padding: 18px;
      background: rgba(238, 243, 248, 0.92);
      backdrop-filter: blur(10px);
      border-bottom: 1px solid rgba(215, 221, 230, 0.85);
    }
    .toolbar button {
      border: none;
      border-radius: 10px;
      padding: 11px 18px;
      font-size: 14px;
      cursor: pointer;
    }
    .toolbar .print-btn {
      background: #0f5f87;
      color: #fff;
    }
    .toolbar .close-btn {
      background: #e5e7eb;
      color: #374151;
    }
    .page {
      width: 210mm;
      min-height: 297mm;
      margin: 22px auto 36px;
      padding: 14mm 14mm 18mm;
      background: var(--paper);
      box-shadow: 0 18px 42px rgba(15, 23, 42, 0.12);
    }
    .sheet {
      border: 2px solid #8fb5ff;
      padding: 18px 18px 26px;
      min-height: 240mm;
    }
    .title {
      font-size: 28px;
      font-weight: 700;
      color: var(--strong);
      letter-spacing: 1px;
      margin-bottom: 2px;
      text-align: center;
    }
    .subtitle {
      text-align: center;
      color: var(--strong);
      font-size: 26px;
      font-weight: 700;
      margin-bottom: 14px;
    }
    .meta-line {
      display: flex;
      flex-wrap: wrap;
      justify-content: space-between;
      gap: 10px 20px;
      font-size: 14px;
      color: #4b5563;
      margin-bottom: 12px;
    }
    .sheet-table {
      width: 100%;
      border-collapse: collapse;
      table-layout: fixed;
      margin-bottom: 10px;
    }
    .sheet-table th,
    .sheet-table td {
      border: 1px solid #8fb5ff;
      padding: 10px 8px;
      vertical-align: middle;
      line-height: 1.6;
      word-break: break-all;
      font-size: 14px;
      text-align: center;
    }
    .sheet-table th {
      background: #f8fbff;
      font-weight: 700;
      color: #4b5563;
    }
    .sheet-table td.left {
      text-align: left;
    }
    .sign-row {
      display: flex;
      justify-content: space-between;
      gap: 20px;
      margin-top: 26px;
      font-size: 14px;
      color: #4b5563;
    }
    .sign-item {
      min-width: 180px;
    }
    .footer-line {
      display: flex;
      justify-content: space-between;
      gap: 20px;
      margin-top: 14px;
      font-size: 14px;
      color: #6b7280;
    }
    @media print {
      body {
        background: #fff;
      }
      .toolbar {
        display: none;
      }
      .page {
        width: auto;
        min-height: auto;
        margin: 0;
        box-shadow: none;
        padding: 0;
      }
      @page {
        size: A4 portrait;
        margin: 14mm;
      }
    }
  </style>
</head>
<body>
  <div class="toolbar">
    <button class="print-btn" onclick="window.print()">打印出库单</button>
    <button class="close-btn" onclick="window.close()">关闭页面</button>
  </div>

  <main class="page">
    <div class="sheet">
      <div class="title">茅台库存管理</div>
      <div class="subtitle">销售出库单</div>
      <div class="meta-line">
        <div>经办人：<?php echo htmlspecialchars($operatorName, ENT_QUOTES, 'UTF-8'); ?></div>
        <div>单据日期：<?php echo htmlspecialchars($date, ENT_QUOTES, 'UTF-8'); ?></div>
        <div>NO. <?php echo htmlspecialchars($slipNo, ENT_QUOTES, 'UTF-8'); ?></div>
      </div>

      <table class="sheet-table">
        <thead>
          <tr>
            <th style="width: 26%;">商品名称</th>
            <th style="width: 12%;">规格型号</th>
            <th style="width: 10%;">数量</th>
            <th style="width: 10%;">单位</th>
            <th style="width: 12%;">单价</th>
            <th style="width: 14%;">金额</th>
            <th style="width: 16%;">商品行备注</th>
          </tr>
        </thead>
        <tbody>
          <tr>
            <td class="left"><?php echo htmlspecialchars((string) ($row['category_name'] ?? '-'), ENT_QUOTES, 'UTF-8'); ?></td>
            <td><?php echo htmlspecialchars($specText, ENT_QUOTES, 'UTF-8'); ?></td>
            <td><?php echo $quantity; ?></td>
            <td><?php echo htmlspecialchars($unitName, ENT_QUOTES, 'UTF-8'); ?></td>
            <td><?php echo number_format($unitPrice, 3); ?></td>
            <td><?php echo number_format($totalAmount, 3); ?></td>
            <td class="left"><?php echo htmlspecialchars((string) ($row['remark'] ?: ''), ENT_QUOTES, 'UTF-8'); ?></td>
          </tr>
          <tr>
            <td></td>
            <td></td>
            <td><?php echo $quantity; ?></td>
            <td></td>
            <td></td>
            <td><?php echo number_format($totalAmount, 3); ?></td>
            <td></td>
          </tr>
        </tbody>
      </table>

      <div class="footer-line">
        <div>打印时间：<?php echo htmlspecialchars($printTime, ENT_QUOTES, 'UTF-8'); ?></div>
        <div>签收人（盖章）：</div>
      </div>
    </div>
  </main>
</body>
</html>
