<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
requireAdmin();

function repCols(mysqli $conn, string $table): array {
    $cols = [];
    $res = $conn->query("SHOW COLUMNS FROM `{$table}`");
    if ($res) {
        while ($r = $res->fetch_assoc()) {
            if (!empty($r['Field'])) {
                $cols[] = $r['Field'];
            }
        }
    }
    return $cols;
}

$orderCols = repCols($conn, 'orders');
$detailCols = repCols($conn, 'order_details');

$moneyCol = in_array('total_amount', $orderCols, true)
    ? 'total_amount'
    : (in_array('final_total', $orderCols, true)
        ? 'final_total'
        : (in_array('total_price', $orderCols, true)
            ? 'total_price'
            : (in_array('subtotal', $orderCols, true) ? 'subtotal' : '0')));

$statusCol = in_array('prep_status', $orderCols, true)
    ? 'prep_status'
    : (in_array('status', $orderCols, true) ? 'status' : '');

$hasPayStatus = in_array('payment_status', $orderCols, true);

$dateCol = '';
foreach (['created_at', 'order_date', 'created_date', 'updated_at'] as $candDate) {
    if (in_array($candDate, $orderCols, true)) {
        $dateCol = $candDate;
        break;
    }
}

$range = strtolower(trim((string)($_GET['range'] ?? 'daily')));
$allowedRanges = ['daily', 'weekly', 'monthly', 'custom'];
if (!in_array($range, $allowedRanges, true)) {
    $range = 'daily';
}

$fromDate = trim((string)($_GET['from'] ?? date('Y-m-d')));
$toDate = trim((string)($_GET['to'] ?? date('Y-m-d')));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fromDate)) {
    $fromDate = date('Y-m-d');
}
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $toDate)) {
    $toDate = date('Y-m-d');
}

$whereParts = [];
if ($statusCol !== '') {
    $whereParts[] = "UPPER(COALESCE(`{$statusCol}`, '')) != 'CANCELLED'";
}
if ($hasPayStatus) {
    $whereParts[] = "UPPER(COALESCE(`payment_status`, 'UNPAID')) IN ('PAID', 'COMPLETED')";
}
if ($dateCol !== '') {
    if ($range === 'daily') {
        $whereParts[] = "DATE(`{$dateCol}`) = CURDATE()";
    } elseif ($range === 'weekly') {
        $whereParts[] = "DATE(`{$dateCol}`) >= DATE_SUB(CURDATE(), INTERVAL 6 DAY) AND DATE(`{$dateCol}`) <= CURDATE()";
    } elseif ($range === 'monthly') {
        $whereParts[] = "YEAR(`{$dateCol}`) = YEAR(CURDATE()) AND MONTH(`{$dateCol}`) = MONTH(CURDATE())";
    } elseif ($range === 'custom') {
        $fEsc = $conn->real_escape_string($fromDate);
        $tEsc = $conn->real_escape_string($toDate);
        $whereParts[] = "DATE(`{$dateCol}`) BETWEEN '{$fEsc}' AND '{$tEsc}'";
    }
}

$whereSql = !empty($whereParts) ? ('WHERE ' . implode(' AND ', $whereParts)) : '';
$moneyExpr = $moneyCol !== '0' ? "COALESCE(`{$moneyCol}`, 0)" : "0";

$totalSales = 0.0;
$totalOrders = 0;
$qSum = $conn->query("SELECT COUNT(*) AS cnt, COALESCE(SUM({$moneyExpr}), 0) AS rev FROM `orders` {$whereSql}");
if ($qSum && ($rSum = $qSum->fetch_assoc())) {
    $totalOrders = (int)($rSum['cnt'] ?? 0);
    $totalSales = (float)($rSum['rev'] ?? 0);
}

$avgTicket = $totalOrders > 0 ? ($totalSales / $totalOrders) : 0.0;
$netProfit = $totalSales * 0.45;

// Biểu đồ doanh thu theo bộ lọc hiện tại
$chartLabels = [];
$chartValues = [];

if ($dateCol !== '' && $range === 'daily') {
    $qHour = $conn->query("
        SELECT HOUR(`{$dateCol}`) AS hr, COALESCE(SUM({$moneyExpr}), 0) AS rev
        FROM `orders`
        {$whereSql}
        GROUP BY HOUR(`{$dateCol}`)
        ORDER BY hr ASC
    ");
    $hourMap = [];
    if ($qHour) {
        while ($hrRow = $qHour->fetch_assoc()) {
            $hourMap[(int)$hrRow['hr']] = (float)$hrRow['rev'];
        }
    }
    foreach ([8, 10, 12, 14, 16, 18, 20, 21, 22] as $h) {
        $chartLabels[] = $h . 'h';
        $chartValues[] = $hourMap[$h] ?? 0.0;
    }
} elseif ($dateCol !== '' && in_array($range, ['weekly', 'monthly', 'custom'], true)) {
    $qDay = $conn->query("
        SELECT DATE(`{$dateCol}`) AS dt, COALESCE(SUM({$moneyExpr}), 0) AS rev
        FROM `orders`
        {$whereSql}
        GROUP BY DATE(`{$dateCol}`)
        ORDER BY dt ASC
        LIMIT 14
    ");
    if ($qDay) {
        while ($dRow = $qDay->fetch_assoc()) {
            $chartLabels[] = date('d/m', strtotime((string)$dRow['dt']));
            $chartValues[] = (float)$dRow['rev'];
        }
    }
}

if (empty($chartLabels)) {
    $qOrd = $conn->query("SELECT id, {$moneyExpr} AS rev FROM `orders` {$whereSql} ORDER BY id ASC LIMIT 10");
    if ($qOrd) {
        while ($oRow = $qOrd->fetch_assoc()) {
            $chartLabels[] = '#' . (int)$oRow['id'];
            $chartValues[] = (float)$oRow['rev'];
        }
    }
}

if (empty($chartLabels)) {
    $chartLabels = ['Chưa có đơn'];
    $chartValues = [0];
}

// Món bán chạy nhất theo bộ lọc hiện tại
$topItems = [];
if (!empty($detailCols)) {
    $fkCol = in_array('order_id', $detailCols, true) ? 'order_id' : (in_array('bill_id', $detailCols, true) ? 'bill_id' : 'order_id');
    $prodFk = in_array('product_id', $detailCols, true) ? 'product_id' : (in_array('item_id', $detailCols, true) ? 'item_id' : 'product_id');
    $qtyCol = in_array('quantity', $detailCols, true) ? 'quantity' : (in_array('qty', $detailCols, true) ? 'qty' : '1');

    $joinWhere = '';
    if (!empty($whereParts)) {
        $aliased = array_map(function ($cond) {
            return preg_replace('/`([a-zA-Z0-9_]+)`/', 'o.`$1`', $cond);
        }, $whereParts);
        $joinWhere = 'WHERE ' . implode(' AND ', $aliased);
    }

    $qTop = $conn->query("
        SELECT COALESCE(p.name, CONCAT('Món #', od.`{$prodFk}`)) AS item_name,
               COALESCE(SUM(od.`{$qtyCol}`), 0) AS sold_qty
        FROM `order_details` od
        JOIN `orders` o ON od.`{$fkCol}` = o.id
        LEFT JOIN `products` p ON od.`{$prodFk}` = p.id
        {$joinWhere}
        GROUP BY od.`{$prodFk}`, p.name
        HAVING sold_qty > 0
        ORDER BY sold_qty DESC
        LIMIT 5
    ");
    if ($qTop) {
        $topItems = $qTop->fetch_all(MYSQLI_ASSOC);
    }
}

$maxSold = 1;
foreach ($topItems as $ti) {
    if ((int)$ti['sold_qty'] > $maxSold) {
        $maxSold = (int)$ti['sold_qty'];
    }
}

$rangeLabelMap = [
    'daily' => 'Hôm nay (' . date('d/m/Y') . ')',
    'weekly' => '7 ngày gần nhất',
    'monthly' => 'Tháng ' . date('m/Y'),
    'custom' => 'Từ ' . date('d/m/Y', strtotime($fromDate)) . ' đến ' . date('d/m/Y', strtotime($toDate)),
];
$activeRangeLabel = $rangeLabelMap[$range] ?? 'Hôm nay';

require_once __DIR__ . '/../includes/header.php';
?>
<style>
  .rep-card {
    background-color: #211c17;
    border: 1px solid rgba(229, 169, 60, 0.22);
    border-radius: 14px;
  }
  .rep-icon-box {
    width: 30px;
    height: 30px;
    border-radius: 8px;
    background: rgba(229, 169, 60, 0.14);
    color: #e5a93c;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-weight: 700;
    font-size: 0.85rem;
  }
  .filter-pill {
    color: #a6998a;
    text-decoration: none;
    padding: 6px 12px;
    border-radius: 8px;
    font-size: 0.88rem;
    font-weight: 600;
  }
  .filter-pill.active,
  .filter-pill:hover {
    color: #e5a93c;
    background: rgba(229, 169, 60, 0.12);
  }
  .progress-amber {
    height: 6px;
    background-color: rgba(255, 255, 255, 0.08);
    border-radius: 999px;
    overflow: hidden;
  }
  .progress-amber-fill {
    height: 100%;
    background-color: #e5a93c;
    border-radius: 999px;
  }
  @media print {
    .no-print { display: none !important; }
    body { background: #fff !important; color: #000 !important; }
    .rep-card { background: #fff !important; color: #000 !important; border: 1px solid #ccc !important; }
  }
</style>

<div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-3">
  <div>
    <h3 class="fw-bold mb-1">Báo Cáo Doanh Thu &amp; Vận Hành</h3>
    <div class="small text-muted">Kỳ báo cáo: <b class="text-warning"><?= htmlspecialchars($activeRangeLabel) ?></b> • Chỉ tính đơn đã thanh toán &amp; không hủy</div>
  </div>
  <div class="d-flex gap-2 no-print">
    <a href="./index.php" class="btn btn-sm btn-coffee-outline">Dashboard &amp; Đơn</a>
    <button type="button" class="btn btn-sm btn-cafe" onclick="window.print()">Xuất / In PDF</button>
  </div>
</div>

<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4 no-print">
  <div class="d-flex flex-wrap gap-1">
    <a href="?range=daily" class="filter-pill <?= $range === 'daily' ? 'active' : '' ?>">Hôm nay</a>
    <a href="?range=weekly" class="filter-pill <?= $range === 'weekly' ? 'active' : '' ?>">7 ngày qua</a>
    <a href="?range=monthly" class="filter-pill <?= $range === 'monthly' ? 'active' : '' ?>">Tháng này</a>
    <a href="?range=custom&from=<?= urlencode($fromDate) ?>&to=<?= urlencode($toDate) ?>" class="filter-pill <?= $range === 'custom' ? 'active' : '' ?>">Khoảng ngày</a>
  </div>

  <?php if ($range === 'custom'): ?>
    <form method="GET" class="d-flex align-items-center gap-2">
      <input type="hidden" name="range" value="custom">
      <input type="date" name="from" class="form-control form-control-sm" value="<?= htmlspecialchars($fromDate) ?>">
      <span class="text-muted small">đến</span>
      <input type="date" name="to" class="form-control form-control-sm" value="<?= htmlspecialchars($toDate) ?>">
      <button type="submit" class="btn btn-sm btn-cafe">Xem</button>
    </form>
  <?php endif; ?>
</div>

<div class="row g-3 mb-4">
  <div class="col-sm-6 col-xl-3">
    <div class="rep-card p-3 h-100">
      <div class="d-flex justify-content-between align-items-center mb-2">
        <span class="small text-muted text-uppercase fw-semibold">Tổng doanh thu</span>
        <span class="rep-icon-box">₫</span>
      </div>
      <div class="fs-4 fw-bold price-text"><?= number_format($totalSales, 0, ',', '.') ?>đ</div>
      <div class="small text-muted mt-1"><?= htmlspecialchars($activeRangeLabel) ?></div>
    </div>
  </div>

  <div class="col-sm-6 col-xl-3">
    <div class="rep-card p-3 h-100">
      <div class="d-flex justify-content-between align-items-center mb-2">
        <span class="small text-muted text-uppercase fw-semibold">Lợi nhuận ước tính</span>
        <span class="rep-icon-box">%</span>
      </div>
      <div class="fs-4 fw-bold"><?= number_format($netProfit, 0, ',', '.') ?>đ</div>
      <div class="small text-muted mt-1">Tạm tính biên 45% doanh thu</div>
    </div>
  </div>

  <div class="col-sm-6 col-xl-3">
    <div class="rep-card p-3 h-100">
      <div class="d-flex justify-content-between align-items-center mb-2">
        <span class="small text-muted text-uppercase fw-semibold">Đơn đã thanh toán</span>
        <span class="rep-icon-box">#</span>
      </div>
      <div class="fs-4 fw-bold"><?= $totalOrders ?></div>
      <div class="small text-muted mt-1">Không tính đơn hủy / chưa trả</div>
    </div>
  </div>

  <div class="col-sm-6 col-xl-3">
    <div class="rep-card p-3 h-100">
      <div class="d-flex justify-content-between align-items-center mb-2">
        <span class="small text-muted text-uppercase fw-semibold">Trung bình / đơn</span>
        <span class="rep-icon-box">~</span>
      </div>
      <div class="fs-4 fw-bold price-text"><?= number_format($avgTicket, 0, ',', '.') ?>đ</div>
      <div class="small text-muted mt-1">Doanh thu chia số đơn</div>
    </div>
  </div>
</div>

<div class="row g-4">
  <div class="col-lg-8">
    <div class="rep-card p-4 h-100">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
          <h5 class="fw-bold mb-0">Biểu Đồ Doanh Thu</h5>
          <small class="text-muted"><?= htmlspecialchars($activeRangeLabel) ?></small>
        </div>
        <span class="badge badge-cat">Thực tế CSDL</span>
      </div>
      <div style="height: 290px;">
        <canvas id="revenueChart"></canvas>
      </div>
    </div>
  </div>

  <div class="col-lg-4">
    <div class="rep-card p-4 h-100">
      <h5 class="fw-bold mb-1">Món Bán Chạy Nhất</h5>
      <small class="text-muted d-block mb-3">Theo <?= htmlspecialchars($activeRangeLabel) ?></small>

      <?php if (empty($topItems)): ?>
        <div class="text-muted small py-4 text-center">Chưa có dữ liệu món trong kỳ này.</div>
      <?php else: ?>
        <div class="d-flex flex-column gap-3">
          <?php foreach ($topItems as $ti): ?>
            <?php
              $sold = (int)$ti['sold_qty'];
              $pct = max(6, min(100, (int)round(($sold / $maxSold) * 100)));
            ?>
            <div>
              <div class="d-flex justify-content-between small mb-1">
                <span class="fw-semibold"><?= htmlspecialchars((string)$ti['item_name']) ?></span>
                <span class="text-muted"><?= $sold ?> phần</span>
              </div>
              <div class="progress-amber">
                <div class="progress-amber-fill" style="width: <?= $pct ?>%;"></div>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
const ctx = document.getElementById('revenueChart');
if (ctx) {
  new Chart(ctx, {
    type: 'line',
    data: {
      labels: <?= json_encode($chartLabels, JSON_UNESCAPED_UNICODE) ?>,
      datasets: [{
        label: 'Doanh thu (đ)',
        data: <?= json_encode($chartValues) ?>,
        borderColor: '#e5a93c',
        backgroundColor: 'rgba(229, 169, 60, 0.16)',
        fill: true,
        tension: 0.35,
        pointRadius: 4,
        pointBackgroundColor: '#e5a93c'
      }]
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      plugins: {
        legend: { display: false }
      },
      scales: {
        x: {
          ticks: { color: '#a6998a' },
          grid: { color: 'rgba(255,255,255,0.06)' }
        },
        y: {
          beginAtZero: true,
          ticks: {
            color: '#a6998a',
            callback: (v) => Number(v).toLocaleString('vi-VN') + 'đ'
          },
          grid: { color: 'rgba(255,255,255,0.08)' }
        }
      }
    }
  });
}
</script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body></html>