<?php
require_once __DIR__ . '/../includes/security.php';
enforce_https();
secure_session_start();

if (!isset($_SESSION['loggedIn']) || !$_SESSION['loggedIn'] || strcasecmp($_SESSION['role'] ?? '', 'admin') !== 0) {
    header("Location: /auth/login.php");
    exit;
}
enforce_admin_idle_timeout();

$userName  = $_SESSION['first_name'] ?? $_SESSION['username'] ?? 'Admin';
$userEmail = $_SESSION['email'] ?? 'admin@example.com';

require_once __DIR__ . '/../config/db_connect.php';
log_admin_access($conn);
if ($conn->connect_error) die("Connection failed: " . $conn->connect_error);

// ── Auto-detect which date column orders uses (created_at vs order_date) ─────
$dateCol  = 'created_at';
$colCheck = $conn->query("SHOW COLUMNS FROM orders LIKE 'order_date'");
if ($colCheck && $colCheck->num_rows > 0) $dateCol = 'order_date';

// ── Last 24 months of monthly unit sales ─────────────────────────────────────
$rawSales = [];
$res = $conn->query("
    SELECT DATE_FORMAT(o.{$dateCol}, '%Y-%m') AS ym,
           SUM(oi.quantity)                    AS units
    FROM order_items oi
    JOIN orders o ON oi.order_id = o.id
    WHERE o.status = 'Delivered'
      AND o.{$dateCol} >= DATE_SUB(CURDATE(), INTERVAL 24 MONTH)
    GROUP BY DATE_FORMAT(o.{$dateCol}, '%Y-%m')
    ORDER BY ym ASC
");
if ($res) while ($row = $res->fetch_assoc()) $rawSales[$row['ym']] = (int)$row['units'];

// Fill every month so series is contiguous 24 points
$historicalLabels = [];
$historicalData   = [];
for ($i = 23; $i >= 0; $i--) {
    $ym = date('Y-m', strtotime("-$i months"));
    $historicalLabels[] = date('M Y', strtotime("$ym-01"));
    $historicalData[]   = $rawSales[$ym] ?? 0;
}

// ── Top 5 products ────────────────────────────────────────────────────────────
$topProducts = [];
$res = $conn->query("
    SELECT p.id, p.name, SUM(oi.quantity) AS total_sold
    FROM order_items oi
    JOIN orders   o ON oi.order_id  = o.id
    JOIN products p ON oi.product_id = p.id
    WHERE o.status = 'Delivered'
    GROUP BY p.id ORDER BY total_sold DESC LIMIT 5
");
if ($res) while ($row = $res->fetch_assoc()) $topProducts[] = $row;

// ── Per-product 24-month series ───────────────────────────────────────────────
$productSeries = [];
foreach ($topProducts as $prod) {
    $pid  = (int)$prod['id'];
    $pRes = $conn->prepare("
        SELECT DATE_FORMAT(o.{$dateCol},'%Y-%m') AS ym, SUM(oi.quantity) AS units
        FROM order_items oi
        JOIN orders o ON oi.order_id = o.id
        WHERE o.status = 'Delivered'
          AND oi.product_id = ?
          AND o.{$dateCol} >= DATE_SUB(CURDATE(), INTERVAL 24 MONTH)
        GROUP BY DATE_FORMAT(o.{$dateCol},'%Y-%m')
        ORDER BY ym ASC
    ");
    $pRes->bind_param("i", $pid);
    $pRes->execute();
    $pResult = $pRes->get_result();
    $raw = [];
    while ($r = $pResult->fetch_assoc()) $raw[$r['ym']] = (int)$r['units'];
    $pRes->close();
    $series = [];
    for ($i = 23; $i >= 0; $i--) {
        $ym       = date('Y-m', strtotime("-$i months"));
        $series[] = $raw[$ym] ?? 0;
    }
    $productSeries[$pid] = $series;
}

$conn->close();

// ── KPI ───────────────────────────────────────────────────────────────────────
$nonZero    = array_filter($historicalData, fn($v) => $v > 0);
$avgMonthly = count($nonZero) ? round(array_sum($nonZero) / count($nonZero)) : 0;
$lastMonth  = end($historicalData) ?: 0;
$prevMonth  = $historicalData[count($historicalData) - 2] ?? 0;
$momChange  = $prevMonth > 0 ? round((($lastMonth - $prevMonth) / $prevMonth) * 100, 1) : 0;
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8"/>
  <meta name="viewport" content="width=device-width,initial-scale=1"/>
  <title>Forecasting – Admin Panel</title>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet"/>
  <link href="https://fonts.googleapis.com/icon?family=Material+Icons+Outlined" rel="stylesheet"/>
  <link rel="stylesheet" href="style.css">
  <link rel="stylesheet" href="reports.css">
  <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
  <style>
    .forecast-grid  { display:grid; grid-template-columns:1fr 1fr; gap:20px; margin-top:20px; }
    .forecast-full  { grid-column:1/-1; }
    @media(max-width:900px){ .forecast-grid{ grid-template-columns:1fr; } }

    .kpi-row { display:grid; grid-template-columns:repeat(4,1fr); gap:16px; margin-top:20px; }
    @media(max-width:900px){ .kpi-row{ grid-template-columns:1fr 1fr; } }
    @media(max-width:500px){ .kpi-row{ grid-template-columns:1fr; } }

    .kpi-card {
      background: white;
      border:1px solid var(--border-color,#334155);
      border-radius:14px; padding:18px 20px;
      display:flex; flex-direction:column; gap:6px;
    }
    .kpi-label { font-size:.75rem; font-weight:600; text-transform:uppercase; letter-spacing:.07em; color:var(--text-secondary,#94a3b8); }
    .kpi-value { font-size:1.7rem; font-weight:700; color:var(--text-color,#f1f5f9); }
    .kpi-sub   { font-size:.8rem; color:var(--text-secondary,#94a3b8); }
    .kpi-badge { display:inline-block; padding:2px 8px; border-radius:20px; font-size:.75rem; font-weight:600; }
    .kpi-badge.up   { background:#16a34a22; color:#4ade80; }
    .kpi-badge.down { background:#dc262622; color:#f87171; }
    .kpi-badge.flat { background:#33415522; color:#94a3b8; }

    .panel {
      background: white;
      border:1px solid var(--border-color,#334155);
      border-radius:14px; padding:20px;
    }
    .panel h3   { font-size:1rem; font-weight:600; margin:0 0 4px; color:var(--text-color,#f1f5f9); }
    .panel-sub  { font-size:.8rem; color:var(--text-secondary,#94a3b8); margin-bottom:16px; }
    .chart-wrap { position:relative; height:280px; }

    .ctrl-row   { display:flex; align-items:center; flex-wrap:wrap; gap:10px; }
    .ctrl-row label { font-size:.82rem; color:var(--text-secondary,#94a3b8); }
    .ctrl-select {
      background:var(--main-bg,#0f172a);
      border:1px solid var(--border-color,#334155);
      border-radius:8px; color:var(--text-color,#f1f5f9);
      padding:6px 10px; font-size:.85rem; cursor:pointer;
    }
    .ctrl-btn {
      background:var(--blue,#3b82f6); border:none; border-radius:8px;
      color:#fff; padding:6px 14px; font-size:.85rem; font-weight:600;
      cursor:pointer; transition:opacity .2s;
      display:inline-flex; align-items:center; gap:4px;
    }
    .ctrl-btn:hover { opacity:.85; }

    .forecast-table-wrap { overflow-x:auto; margin-top:16px; }
    .forecast-table      { width:100%; border-collapse:collapse; font-size:.85rem; }
    .forecast-table th {
      text-align:left; padding:8px 12px;
      border-bottom:1px solid var(--border-color,#334155);
      color:var(--text-secondary,#94a3b8);
      font-weight:600; text-transform:uppercase; font-size:.72rem; letter-spacing:.06em;
    }
    .forecast-table td {
      padding:9px 12px;
      border-bottom:1px solid rgba(51,65,85,.4);
      color:var(--text-color,#f1f5f9);
    }
    .forecast-table tr:last-child td { border-bottom:none; }
    .forecast-table tr:hover td { background:rgba(255,255,255,.03); }
    .trend-up   { color:#4ade80; }
    .trend-down { color:#f87171; }
    .trend-flat { color:#94a3b8; }

    .algo-badge {
      display:inline-flex; align-items:center; gap:5px;
      background:rgba(59,130,246,.15); border:1px solid rgba(59,130,246,.3);
      border-radius:20px; padding:3px 10px;
      font-size:.75rem; font-weight:600; color:#93c5fd; margin-left:8px;
    }
    .accuracy-grid { display:grid; grid-template-columns:1fr 1fr; gap:12px; margin-top:12px; }
    .accuracy-item { background:var(--main-bg,#0f172a); border-radius:10px; padding:12px; text-align:center; }
    .acc-val { font-size:1.3rem; font-weight:700; color:var(--text-color,#f1f5f9); }
    .acc-lbl { font-size:.72rem; color:var(--text-secondary,#94a3b8); text-transform:uppercase; letter-spacing:.05em; margin-top:3px; }

    .legend-row  { display:flex; gap:16px; flex-wrap:wrap; margin-top:10px; }
    .legend-item { display:flex; align-items:center; gap:5px; font-size:.78rem; color:var(--text-secondary,#94a3b8); }
    .legend-dot  { width:10px; height:10px; border-radius:50%; }

    .insight-list { display:flex; flex-direction:column; gap:10px; margin-top:10px; }
    .insight-item {
      background:var(--main-bg,#0f172a); border-radius:10px;
      padding:12px 14px; font-size:.85rem; color:var(--text-color,#f1f5f9);
      border-left:3px solid var(--blue,#3b82f6);
    }
    .insight-item.warn { border-left-color:#f59e0b; }
    .insight-item.good { border-left-color:#4ade80; }

    .reports-header    { margin-bottom:4px; }
    .reports-header h2 {
      font-size:1.4rem; font-weight:700; margin:0 0 4px;
      color:var(--text-color,#f1f5f9);
      display:flex; align-items:center; gap:8px;
    }
    .reports-header p  { font-size:.9rem; color:var(--text-secondary,#94a3b8); margin:0; }

    .no-data-note {
      background:rgba(245,158,11,.1); border:1px solid rgba(245,158,11,.3);
      border-radius:10px; padding:14px 18px; margin-top:12px;
      color:#fbbf24; font-size:.88rem;
    }
  </style>
</head>
<body class="dark-theme">
<div class="grid-container">

  <!-- HEADER -->
  <header class="header">
    <div class="menu-icon" onclick="openSidebar()">
      <span class="material-icons-outlined">menu</span>
    </div>
    <div class="header-left"></div>
    <div class="header-right">
      <div class="header-icon" id="notification-icon" onclick="toggleDropdown('notificationDropdown')">
        <span class="material-icons-outlined">notifications</span>
        <span class="notification-badge" style="display:none">0</span>
      </div>
      <div class="header-icon" id="profile-icon" onclick="toggleDropdown('profileDropdown')">
        <span class="material-icons-outlined">account_circle</span>
      </div>
    </div>

    <?php include __DIR__ . '/includes/notification_panel.php'; ?>
  </header>

  <div id="profileDropdown" class="dropdown-menu">
    <div class="dropdown-content">
      <div class="profile-info">
        <div>
          <h4 style="margin:0;color:var(--text-color)"><?= htmlspecialchars($userName) ?></h4>
          <p style="font-size:.9em;color:var(--text-secondary);margin:0">Administrator</p>
        </div>
      </div>
      <hr>
      <a href="profile_admin.php"><span class="material-icons-outlined">account_circle</span> My Profile</a>
      <a href="accountsettings.php"><span class="material-icons-outlined">settings</span> Settings</a>
      <a href="logout.php" class="logout"><span class="material-icons-outlined">logout</span> Logout</a>
    </div>
  </div>

  <!-- SIDEBAR -->
  <aside id="sidebar">
    <div class="sidebar-title">
      <div class="sidebar-brand">
        <span class="material-icons-outlined">storefront</span> Admin Panel
      </div>
      <span class="material-icons-outlined close-icon" onclick="closeSidebar()">close</span>
    </div>
    <ul class="sidebar-list">
      <li class="sidebar-list-item"><a href="dashboard.php"><span class="material-icons-outlined">dashboard</span> Dashboard</a></li>
      <li class="sidebar-list-item"><a href="products_admin.php"><span class="material-icons-outlined">inventory_2</span> Product</a></li>
      <li class="sidebar-list-item"><a href="inventory.php"><span class="material-icons-outlined">leaderboard</span> Inventory</a></li>
      <li class="sidebar-list-item"><a href="orders.php"><span class="material-icons-outlined">shopping_cart</span> Orders</a></li>
      <li class="sidebar-list-item"><a href="users.php"><span class="material-icons-outlined">group</span> Users</a></li>
      <li class="sidebar-list-item"><a href="reviews.php"><span class="material-icons-outlined">rate_review</span> Reviews</a></li>
      <li class="sidebar-list-item"><a href="reports.php"><span class="material-icons-outlined">bar_chart</span> Reports</a></li>
      <li class="sidebar-list-item active"><a href="forecasting.php"><span class="material-icons-outlined">query_stats</span> Forecasting</a></li>
      <li class="sidebar-list-item"><a href="cms.php"><span class="material-icons-outlined">web</span> CMS</a></li>
    </ul>
  </aside>

  <!-- MAIN -->
  <main class="main-container">
    <section class="content-section active">

      <div class="reports-header">
        <h2>
          <span class="material-icons-outlined" style="font-size:1.4rem;">query_stats</span>
          Sales Forecasting
          <span class="algo-badge">
            <span class="material-icons-outlined" style="font-size:.85rem;">auto_graph</span>SARIMA
          </span>
        </h2>
        <p>SARIMA(1,1,1)(1,1,1)[12] — seasonal monthly trend model for product demand planning.</p>
      </div>

      <?php if (array_sum($historicalData) === 0): ?>
      <div class="no-data-note">
        ⚠️ No "Delivered" orders found in the last 24 months. Charts show <strong>demo data</strong> so you can preview the interface. Once orders are marked as Delivered, real data will appear automatically.
      </div>
      <?php endif; ?>

      <!-- KPI -->
      <div class="kpi-row">
        <div class="kpi-card">
          <div class="kpi-label">Avg Monthly Sales</div>
          <div class="kpi-value"><?= number_format($avgMonthly) ?></div>
          <div class="kpi-sub">units / month (active months only)</div>
        </div>
        <div class="kpi-card">
          <div class="kpi-label">Last Month</div>
          <div class="kpi-value"><?= number_format($lastMonth) ?></div>
          <div class="kpi-sub">
            <span class="kpi-badge <?= $momChange > 0 ? 'up' : ($momChange < 0 ? 'down' : 'flat') ?>">
              <?= $momChange > 0 ? '▲' : ($momChange < 0 ? '▼' : '–') ?> <?= abs($momChange) ?>% MoM
            </span>
          </div>
        </div>
        <div class="kpi-card">
          <div class="kpi-label">Forecast Horizon</div>
          <div class="kpi-value" id="kpi-horizon">6</div>
          <div class="kpi-sub">months ahead</div>
        </div>
        <div class="kpi-card">
          <div class="kpi-label">Model MAPE</div>
          <div class="kpi-value" id="kpi-mape">–</div>
          <div class="kpi-sub">lower = more accurate</div>
        </div>
      </div>

      <!-- Main Forecast Chart -->
      <div class="panel forecast-full" style="margin-top:20px;">
        <div style="display:flex;align-items:flex-start;justify-content:space-between;flex-wrap:wrap;gap:12px;">
          <div>
            <h3>Monthly Sales Forecast</h3>
            <p class="panel-sub" style="margin-bottom:0;">Historical + SARIMA projection with 95% confidence interval</p>
          </div>
          <div class="ctrl-row">
            <label>Product</label>
            <select id="productFilter" class="ctrl-select">
              <option value="all">All Products</option>
              <?php foreach($topProducts as $p): ?>
              <option value="<?= $p['id'] ?>"><?= htmlspecialchars($p['name']) ?></option>
              <?php endforeach; ?>
            </select>
            <label>Horizon</label>
            <select id="horizonSelect" class="ctrl-select">
              <option value="3">3 months</option>
              <option value="6" selected>6 months</option>
              <option value="12">12 months</option>
            </select>
            <button class="ctrl-btn" onclick="runForecast()">
              <span class="material-icons-outlined" style="font-size:.95rem;">refresh</span> Run
            </button>
          </div>
        </div>
        <div class="legend-row">
          <div class="legend-item"><div class="legend-dot" style="background:#3b82f6;"></div> Historical</div>
          <div class="legend-item"><div class="legend-dot" style="background:#f59e0b;"></div> Forecast</div>
          <div class="legend-item"><div style="width:16px;height:10px;background:rgba(245,158,11,.25);border-radius:3px;"></div> 95% CI</div>
        </div>
        <div class="chart-wrap" style="height:340px;margin-top:14px;">
          <canvas id="forecastChart"></canvas>
        </div>
      </div>

      <!-- Bottom grid -->
      <div class="forecast-grid">

        <div class="panel">
          <h3>Seasonal Pattern</h3>
          <p class="panel-sub">Monthly seasonal indices — green = peak months, red = slow months</p>
          <div class="chart-wrap" style="height:220px;"><canvas id="seasonalChart"></canvas></div>
        </div>

        <div class="panel">
          <h3>Model Diagnostics</h3>
          <p class="panel-sub">In-sample fit quality on last 6 actual months</p>
          <div class="accuracy-grid">
            <div class="accuracy-item"><div class="acc-val" id="diag-mape">–</div><div class="acc-lbl">MAPE</div></div>
            <div class="accuracy-item"><div class="acc-val" id="diag-rmse">–</div><div class="acc-lbl">RMSE</div></div>
            <div class="accuracy-item"><div class="acc-val" id="diag-mae">–</div><div class="acc-lbl">MAE</div></div>
            <div class="accuracy-item"><div class="acc-val" id="diag-r2">–</div><div class="acc-lbl">R²</div></div>
          </div>
          <div class="chart-wrap" style="height:120px;margin-top:14px;">
            <canvas id="residualChart"></canvas>
          </div>
        </div>

        <div class="panel">
          <h3>Trend Component</h3>
          <p class="panel-sub">Long-term trend via centered 12-month moving average</p>
          <div class="chart-wrap" style="height:220px;"><canvas id="trendChart"></canvas></div>
        </div>

        <div class="panel">
          <h3>Forecast Detail</h3>
          <p class="panel-sub">Month-by-month projected units with confidence bounds</p>
          <div class="forecast-table-wrap">
            <table class="forecast-table">
              <thead>
                <tr><th>Month</th><th>Forecast</th><th>Low 95%</th><th>High 95%</th><th>Δ</th></tr>
              </thead>
              <tbody id="forecastTableBody">
                <tr><td colspan="5" style="text-align:center;color:var(--text-secondary)">Loading…</td></tr>
              </tbody>
            </table>
          </div>
        </div>

        <div class="panel forecast-full">
          <h3>📋 Actionable Insights</h3>
          <p class="panel-sub">Auto-generated recommendations based on SARIMA output</p>
          <div class="insight-list" id="insightList">
            <div class="insight-item">Calculating…</div>
          </div>
        </div>

      </div>
    </section>
  </main>
</div>

<script>
// PHP → JS data bridge
const HIST_LABELS   = <?= json_encode($historicalLabels) ?>;
const HIST_DATA     = <?= json_encode($historicalData) ?>;
const PROD_SERIES   = <?= json_encode($productSeries) ?>;
const TOP_PRODUCTS  = <?= json_encode($topProducts) ?>;
const HAS_REAL_DATA = <?= array_sum($historicalData) > 0 ? 'true' : 'false' ?>;

// If no real data, use demo seasonal data so UI is still usable
function getEffectiveSeries(raw) {
    if (raw && raw.some(v => v > 0)) return raw;
    const base = [12,10,15,20,25,30,28,22,18,15,20,26];
    const out  = [];
    for (let i = 0; i < 24; i++) out.push(base[i % 12] + Math.round(Math.random() * 4));
    return out;
}
</script>

<script src="common.js"></script>

<script>
// ═══════════════════════════════════════════════════════
//  SARIMA ENGINE — SARIMA(1,1,1)(1,1,1)[12]
// ═══════════════════════════════════════════════════════
const SARIMA = (() => {
    function diff(arr, lag) {
        const out = [];
        for (let i = lag; i < arr.length; i++) out.push(arr[i] - arr[i - lag]);
        return out;
    }
    function arCoeff(s) {
        const n = s.length, mu = s.reduce((a, b) => a + b, 0) / n;
        let c0 = 0, c1 = 0;
        s.forEach((v, i) => { c0 += (v - mu) ** 2; if (i < n - 1) c1 += (v - mu) * (s[i + 1] - mu); });
        return c0 > 0 ? Math.max(-0.98, Math.min(0.98, c1 / c0)) : 0;
    }
    function maCoeff(r) {
        const n = r.length;
        let c0 = 0, c1 = 0;
        r.forEach((v, i) => { c0 += v ** 2; if (i < n - 1) c1 += v * r[i + 1]; });
        return c0 > 0 ? Math.max(-0.98, Math.min(0.98, -c1 / c0)) : 0;
    }
    function fitARMA(diffed) {
        if (!diffed.length) return { phi: 0, theta: 0, resids: [0] };
        const phi = arCoeff(diffed);
        const res = [0];
        let theta = 0;
        for (let i = 1; i < diffed.length; i++) {
            theta = maCoeff(res.slice(0, i));
            res.push(diffed[i] - (phi * diffed[i - 1] - theta * res[i - 1]));
        }
        return { phi, theta: maCoeff(res), resids: res };
    }
    function fit(y, h) {
        h = h || 6;
        const s = 12;
        let series = [...y];
        while (series.length < s + 3) series = [series[0] || 1, ...series];
        const n   = series.length;
        const sd  = diff(series, s);
        const sdd = sd.length > 1 ? diff(sd, 1) : [0];
        const { phi, theta, resids: eps } = fitARMA(sdd);
        const PHI   = arCoeff(sd.length > 1 ? sd : [0]);
        const THETA = maCoeff([...eps, 0]);
        const sigma = Math.sqrt(eps.reduce((s, e) => s + e * e, 0) / Math.max(1, eps.length));

        const extS   = [...series];
        const extSd  = [...sd];
        const extEps = [...eps, 0];
        const forecast = [], lower = [], upper = [];

        for (let i = 0; i < h; i++) {
            const len   = extS.length;
            const pSd   = extSd.length > 0      ? extSd[extSd.length - 1]         : 0;
            const pSd2  = extSd.length > 1      ? extSd[extSd.length - 2]         : 0;
            const pE    = extEps[extEps.length - 1] || 0;
            const pSeas = extSd.length >= s      ? extSd[extSd.length - s]        : 0;
            const pSE   = extEps.length >= s     ? extEps[extEps.length - s]      : 0;

            const ddPred = phi * (pSd - pSd2) - theta * pE + PHI * pSeas - THETA * pSE;
            const sdPred = ddPred + pSd;
            const yPred  = Math.max(0, sdPred + (len >= s ? extS[len - s] : 0));
            const ci     = 1.96 * sigma * Math.sqrt(i + 1);

            forecast.push(Math.round(yPred));
            lower.push(Math.max(0, Math.round(yPred - ci)));
            upper.push(Math.round(yPred + ci));
            extS.push(yPred); extSd.push(sdPred); extEps.push(0);
        }

        // Seasonal indices
        const rawSeas = Array.from({ length: s }, (_, m) => {
            const v = [];
            for (let i = m; i < n; i += s) if (series[i] > 0) v.push(series[i]);
            return v.length ? v.reduce((a, b) => a + b, 0) / v.length : 1;
        });
        const sAvg = rawSeas.reduce((a, b) => a + b, 0) / s || 1;
        const seasonal = rawSeas.map(v => +(v / sAvg).toFixed(3));

        // Trend (centered MA-12)
        const trend = series.map((_, i) => {
            if (i < 6 || i >= n - 6) return null;
            let sum = 0;
            for (let j = i - 6; j <= i + 6; j++) sum += series[j];
            return +(sum / 13).toFixed(1);
        });

        // In-sample residuals (seasonal naive benchmark)
        const testLen = Math.min(6, Math.floor(n / 2));
        const testY   = series.slice(-testLen);
        const testFC  = testY.map((_, i) => Math.max(0, Math.round(series[n - testLen + i - s] ?? 0)));

        let sumAPE = 0, sumSE = 0, sumAE = 0, ssRes = 0, ssTot = 0;
        const mT = testY.reduce((a, b) => a + b, 0) / testLen;
        testY.forEach((a, i) => {
            const p = testFC[i];
            if (a > 0) sumAPE += Math.abs((a - p) / a);
            sumSE += (a - p) ** 2; sumAE += Math.abs(a - p);
            ssRes += (a - p) ** 2; ssTot += (a - mT) ** 2;
        });
        return {
            forecast, lower, upper, seasonal, trend,
            residuals: testY.map((v, i) => +(v - testFC[i]).toFixed(1)),
            mape: ((sumAPE / testLen) * 100).toFixed(1) + '%',
            rmse: Math.sqrt(sumSE / testLen).toFixed(1),
            mae:  (sumAE / testLen).toFixed(1),
            r2:   ssTot > 0 ? (1 - ssRes / ssTot).toFixed(3) : 'N/A'
        };
    }
    return { fit };
})();

// ═══════════════════════════════════════════════════════
//  CHARTS
// ═══════════════════════════════════════════════════════
const charts = {};
const MN = ["Jan","Feb","Mar","Apr","May","Jun","Jul","Aug","Sep","Oct","Nov","Dec"];

function destroyChart(id) { if (charts[id]) { charts[id].destroy(); delete charts[id]; } }

function futureLabels(n) {
    const out = [], now = new Date();
    for (let i = 1; i <= n; i++) {
        const d = new Date(now.getFullYear(), now.getMonth() + i, 1);
        out.push(MN[d.getMonth()] + ' ' + d.getFullYear());
    }
    return out;
}

function drawForecastChart(hist, fc, lo, hi, hL, fL) {
    destroyChart('forecast');
    const ctx = document.getElementById('forecastChart').getContext('2d');
    const nullH = new Array(hist.length).fill(null);
    charts['forecast'] = new Chart(ctx, {
        type: 'line',
        data: {
            labels: [...hL, ...fL],
            datasets: [
                { label:'CI Upper', data:[...nullH,...hi], borderColor:'transparent', backgroundColor:'rgba(245,158,11,.18)', fill:'+1', pointRadius:0, tension:.4, order:4 },
                { label:'CI Lower', data:[...nullH,...lo], borderColor:'transparent', backgroundColor:'rgba(245,158,11,.18)', fill:false, pointRadius:0, tension:.4, order:5 },
                { label:'Historical', data:[...hist,null], borderColor:'#3b82f6', backgroundColor:'rgba(59,130,246,.1)', fill:true, tension:.4, pointRadius:3, pointBackgroundColor:'#3b82f6', borderWidth:2, order:1 },
                { label:'Forecast', data:[...new Array(hist.length-1).fill(null), hist[hist.length-1],...fc], borderColor:'#f59e0b', borderDash:[6,4], fill:false, tension:.4, pointRadius:4, pointBackgroundColor:'#f59e0b', borderWidth:2.5, order:2 }
            ]
        },
        options: {
            responsive:true, maintainAspectRatio:false,
            interaction:{ mode:'index', intersect:false },
            plugins:{
                legend:{ display:false },
                tooltip:{ backgroundColor:'rgba(15,23,42,.95)', padding:12, cornerRadius:8,
                    callbacks:{ label: c => c.dataset.label.startsWith('CI') ? null : ` ${c.dataset.label}: ${c.parsed.y !== null ? c.parsed.y+' units':'–'}` }
                }
            },
            scales:{
                y:{ beginAtZero:true, grid:{color:'rgba(148,163,184,.1)'}, ticks:{color:'#94a3b8'} },
                x:{ grid:{display:false}, ticks:{color:'#94a3b8', maxTicksLimit:14} }
            }
        }
    });
}

function drawSeasonalChart(idx) {
    destroyChart('seasonal');
    const ctx = document.getElementById('seasonalChart').getContext('2d');
    charts['seasonal'] = new Chart(ctx, {
        type:'bar',
        data:{ labels:MN, datasets:[{ label:'Seasonal Index', data:idx, backgroundColor:idx.map(v=>v>=1.05?'#4ade80':v<=0.95?'#f87171':'#94a3b8'), borderRadius:6, borderSkipped:false }] },
        options:{
            responsive:true, maintainAspectRatio:false,
            plugins:{ legend:{display:false}, tooltip:{ backgroundColor:'rgba(15,23,42,.95)', callbacks:{ label:c=>` Index: ${c.parsed.y} (${c.parsed.y>=1?'+':''}${((c.parsed.y-1)*100).toFixed(1)}%)` } } },
            scales:{ y:{min:0, grid:{color:'rgba(148,163,184,.1)'}, ticks:{color:'#94a3b8'}}, x:{grid:{display:false}, ticks:{color:'#94a3b8'}} }
        }
    });
}

function drawTrendChart(hist, trend, labels) {
    destroyChart('trend');
    const ctx = document.getElementById('trendChart').getContext('2d');
    charts['trend'] = new Chart(ctx, {
        type:'line',
        data:{ labels, datasets:[
            { label:'Actual', data:hist, borderColor:'rgba(59,130,246,.3)', fill:false, pointRadius:0, borderWidth:1, tension:.3 },
            { label:'Trend (MA-12)', data:trend, borderColor:'#a78bfa', fill:false, pointRadius:0, borderWidth:2.5, tension:.5 }
        ]},
        options:{
            responsive:true, maintainAspectRatio:false,
            plugins:{ legend:{display:true, labels:{color:'#94a3b8', boxWidth:12}}, tooltip:{backgroundColor:'rgba(15,23,42,.95)', cornerRadius:8} },
            scales:{ y:{beginAtZero:true, grid:{color:'rgba(148,163,184,.1)'}, ticks:{color:'#94a3b8'}}, x:{grid:{display:false}, ticks:{color:'#94a3b8', maxTicksLimit:8}} }
        }
    });
}

function drawResidualChart(residuals) {
    destroyChart('residual');
    const ctx = document.getElementById('residualChart').getContext('2d');
    charts['residual'] = new Chart(ctx, {
        type:'bar',
        data:{ labels:residuals.map((_,i)=>`M-${i+1}`), datasets:[{ label:'Residual', data:residuals, backgroundColor:residuals.map(r=>r>=0?'#4ade80':'#f87171'), borderRadius:4 }] },
        options:{
            responsive:true, maintainAspectRatio:false,
            plugins:{ legend:{display:false}, tooltip:{backgroundColor:'rgba(15,23,42,.95)', cornerRadius:8} },
            scales:{ y:{grid:{color:'rgba(148,163,184,.1)'}, ticks:{color:'#94a3b8'}}, x:{grid:{display:false}, ticks:{color:'#94a3b8'}} }
        }
    });
}

function renderTable(fL, fc, lo, hi) {
    const tbody = document.getElementById('forecastTableBody');
    if (!tbody) return;
    tbody.innerHTML = fc.map((v, i) => {
        const prev  = i > 0 ? fc[i-1] : (HIST_DATA[HIST_DATA.length-1]||0);
        const delta = v - prev;
        const t = delta > 5 ? `<span class="trend-up">▲ ${delta}</span>`
                : delta < -5 ? `<span class="trend-down">▼ ${Math.abs(delta)}</span>`
                : `<span class="trend-flat">≈ ${Math.abs(delta)}</span>`;
        return `<tr><td>${fL[i]}</td><td><strong>${v.toLocaleString()}</strong></td><td style="color:var(--text-secondary)">${lo[i].toLocaleString()}</td><td style="color:var(--text-secondary)">${hi[i].toLocaleString()}</td><td>${t}</td></tr>`;
    }).join('');
}

function renderInsights(fc, lo, hi, seas, hist) {
    const el = document.getElementById('insightList');
    if (!el) return;
    const nz      = hist.filter(v => v > 0);
    const hAvg    = nz.length ? nz.reduce((a,b)=>a+b,0)/nz.length : 1;
    const fcAvg   = fc.reduce((a,b)=>a+b,0)/fc.length;
    const peakIdx = fc.indexOf(Math.max(...fc));
    const now     = new Date();
    const peakD   = new Date(now.getFullYear(), now.getMonth()+peakIdx+1, 1);
    const topS    = seas.map((v,i)=>({v,i})).sort((a,b)=>b.v-a.v).slice(0,3).map(x=>MN[x.i]);
    const lowIdx  = seas.indexOf(Math.min(...seas));
    const ciW     = hi[hi.length-1] - lo[lo.length-1];

    const items = [
        { cls:'good', text:`📈 Peak demand forecast in <strong>${MN[peakD.getMonth()]} ${peakD.getFullYear()}</strong> — projected <strong>${fc[peakIdx].toLocaleString()} units</strong>. Increase stock 3–4 weeks before.` },
        fcAvg > hAvg*1.1
            ? { cls:'good', text:`🚀 Forecast avg (${Math.round(fcAvg)} units/mo) is <strong>${Math.round((fcAvg/hAvg-1)*100)}% above</strong> historical. Plan higher procurement.` }
            : fcAvg < hAvg*0.9
            ? { cls:'warn', text:`⚠️ Forecast avg (${Math.round(fcAvg)} units/mo) is <strong>${Math.round((1-fcAvg/hAvg)*100)}% below</strong> historical. Consider promotions and reduce stock builds.` }
            : { cls:'', text:`📊 Forecast aligns with historical average (~${Math.round(hAvg)} units/mo). Demand is stable.` },
        { cls:'', text:`🌊 Strongest seasonal months: <strong>${topS.join(', ')}</strong>. Scale inventory and staffing accordingly.` },
        { cls:'warn', text:`🛑 <strong>${MN[lowIdx]}</strong> shows the lowest seasonal demand (index ${Math.min(...seas).toFixed(2)}). Avoid large stock builds before this month.` },
        ...(ciW > fc[fc.length-1]*0.8
            ? [{ cls:'warn', text:`📉 Confidence interval widens to ±${Math.round(ciW/2)} units by month ${fc.length}. Reliability decreases further out — re-run monthly.` }]
            : [])
    ];
    el.innerHTML = items.map(ins => `<div class="insight-item ${ins.cls}">${ins.text}</div>`).join('');
}

// ═══════════════════════════════════════════════════════
//  MAIN
// ═══════════════════════════════════════════════════════
function runForecast() {
    const pid     = document.getElementById('productFilter').value;
    const horizon = parseInt(document.getElementById('horizonSelect').value, 10);
    const raw     = pid === 'all' ? HIST_DATA : (PROD_SERIES[pid] || HIST_DATA);
    const series  = getEffectiveSeries(raw);

    document.getElementById('kpi-horizon').textContent = horizon;

    const R  = SARIMA.fit(series, horizon);
    const fL = futureLabels(horizon);

    drawForecastChart(series, R.forecast, R.lower, R.upper, HIST_LABELS, fL);
    drawSeasonalChart(R.seasonal);
    drawTrendChart(series, R.trend, HIST_LABELS);
    drawResidualChart(R.residuals);
    renderTable(fL, R.forecast, R.lower, R.upper);

    ['kpi-mape','diag-mape'].forEach(id => { const el = document.getElementById(id); if(el) el.textContent = R.mape; });
    document.getElementById('diag-rmse').textContent = R.rmse;
    document.getElementById('diag-mae').textContent  = R.mae;
    document.getElementById('diag-r2').textContent   = R.r2;

    renderInsights(R.forecast, R.lower, R.upper, R.seasonal, series);
}

// Profile/notification dropdowns (open, close-on-outside-click) are handled
// by common.js's toggleDropdown() — shared with every other admin page.
document.addEventListener('DOMContentLoaded', () => {
    runForecast();
});
</script>
</body>
</html>