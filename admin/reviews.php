<?php
require_once __DIR__ . '/../includes/security.php';
enforce_https();
secure_session_start();

if (empty($_SESSION['loggedIn']) || strcasecmp($_SESSION['role'] ?? '', 'admin') !== 0) {
    header('Location: /auth/login.php');
    exit;
}
enforce_admin_idle_timeout();

require_once __DIR__ . '/../config/db_connect.php';
log_admin_access($conn);

function ensure_reviews_schema(mysqli $conn): void
{
    $createSql = "
        CREATE TABLE IF NOT EXISTS product_reviews (
            id         INT AUTO_INCREMENT PRIMARY KEY,
            product_id INT NOT NULL,
            user_id    INT NOT NULL,
            rating     TINYINT NOT NULL,
            comment    TEXT NOT NULL,
            status     ENUM('pending','approved','blocked') NOT NULL DEFAULT 'pending',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uniq_product_user (product_id, user_id),
            INDEX idx_product (product_id),
            INDEX idx_user    (user_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ";
    if (!$conn->query($createSql)) {
        error_log('product_reviews table creation failed: ' . $conn->error);
    }

    $statusCheck = $conn->query("SHOW COLUMNS FROM product_reviews LIKE 'status'");
    if ($statusCheck && $statusCheck->num_rows === 0) {
        $conn->query("ALTER TABLE product_reviews
            ADD COLUMN status ENUM('pending','approved','blocked') NOT NULL DEFAULT 'pending'
            AFTER comment");
    }
    if ($statusCheck) $statusCheck->free();
}

ensure_reviews_schema($conn);

// ── Summary counts ───────────────────────────────────────────────
$statusCounts   = ['pending' => 0, 'approved' => 0, 'blocked' => 0];
$totalReviews   = 0;
$lastReviewedAt = null;

if ($cRes = $conn->query("SELECT status, COUNT(*) AS total FROM product_reviews GROUP BY status")) {
    while ($row = $cRes->fetch_assoc()) {
        $s = $row['status'] ?? 'pending';
        $statusCounts[$s] = (int)$row['total'];
        $totalReviews    += (int)$row['total'];
    }
    $cRes->free();
}

if ($lRes = $conn->query("SELECT updated_at FROM product_reviews ORDER BY updated_at DESC LIMIT 1")) {
    if ($lRes->num_rows) $lastReviewedAt = $lRes->fetch_assoc()['updated_at'];
    $lRes->free();
}

// ── Filter ───────────────────────────────────────────────────────
$validStatuses = ['approved', 'blocked', 'all'];
$statusFilter  = $_GET['status'] ?? 'all';
if (!in_array($statusFilter, $validStatuses, true)) $statusFilter = 'all';

// ── Fetch reviews ─────────────────────────────────────────────────
$query = "
    SELECT pr.id, pr.product_id, pr.user_id, pr.rating, pr.comment, pr.status,
           pr.created_at, pr.updated_at,
           p.name  AS product_name,
           CONCAT(u.first_name, ' ', u.last_name) AS user_name,
           u.email
    FROM   product_reviews pr
    JOIN   products p ON pr.product_id = p.id
    JOIN   users    u ON pr.user_id    = u.id
";
if ($statusFilter !== 'all') $query .= " WHERE pr.status = ? ";
$query .= " ORDER BY pr.created_at DESC";

$reviews = [];
if ($stmt = $conn->prepare($query)) {
    if ($statusFilter !== 'all') $stmt->bind_param('s', $statusFilter);
    $stmt->execute();
    $reviews = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
}

$adminName    = $_SESSION['first_name'] ?? 'Admin';
$current_page = 'reviews.php';

$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Review Moderation — Admin Panel</title>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<link href="https://fonts.googleapis.com/icon?family=Material+Icons+Outlined" rel="stylesheet">
<link rel="stylesheet" href="style.css?v=<?= time() ?>">
<link rel="stylesheet" href="dashboard.css?v=<?= time() ?>">
<link rel="stylesheet" href="reviews.css?v=<?= time() ?>">
<style>
/* ── Extra styles for AJAX moderation UI ── */
.toast-admin{
    position:fixed;bottom:28px;right:28px;z-index:9999;
    display:flex;align-items:center;gap:10px;
    padding:13px 20px;border-radius:14px;
    font-family:inherit;font-size:13.5px;font-weight:600;
    box-shadow:0 12px 36px rgba(90,60,20,.22);
    animation:toastUp .3s ease both;max-width:340px;
    border-left:4px solid;
}
.toast-admin.success{background:#eef5e8;color:#2e5c20;border-color:#5a7f4a;}
.toast-admin.error  {background:#f8edeb;color:#8a3020;border-color:#a84832;}
.toast-admin.info   {background:#f0ebe0;color:#6b5c47;border-color:#c4a46a;}
@keyframes toastUp{from{opacity:0;transform:translateY(14px)}to{opacity:1;transform:none}}

/* Row transition */
.review-row{transition:background .25s,opacity .35s,transform .35s;}
.review-row.removing{opacity:0;transform:translateX(24px);}

/* Action buttons loading state */
.review-actions button.loading{
    opacity:.6;pointer-events:none;position:relative;
}
.review-actions button.loading::before{
    content:'';position:absolute;inset:0;
    border-radius:inherit;
    background:rgba(255,255,255,.25);
}

/* Status chip transition */
.status-chip{transition:background .2s,color .2s,border-color .2s;}

/* Star display */
.star-filled{color:#b8892a;}
.star-empty {color:#d0c4b0;}

/* Counts badge in filter */
.count-badge{
    display:inline-flex;align-items:center;justify-content:center;
    min-width:22px;height:22px;padding:0 6px;
    border-radius:999px;font-size:11px;font-weight:700;
    background:rgba(90,127,74,.15);color:#3a6028;
    border:1px solid rgba(90,127,74,.25);
    margin-left:6px;transition:background .3s,color .3s;
}
.count-badge.pending {background:rgba(184,120,42,.15);color:#8a6828;border-color:rgba(184,120,42,.3);}
.count-badge.approved{background:rgba(74,112,56,.15);color:#3a6028;border-color:rgba(74,112,56,.3);}
.count-badge.blocked {background:rgba(168,72,50,.15);color:#8a3020;border-color:rgba(168,72,50,.3);}
.count-badge.total   {background:rgba(90,60,20,.1); color:#6b5c47;border-color:rgba(90,60,20,.2);}

/* Live metric values */
.metric-value{transition:color .3s;}
.metric-value.flash{color:#5a7f4a;}

/* Empty-state (for when all reviews in current filter are moderated away) */
.js-empty-state{
    display:none;
    padding:48px 26px;text-align:center;
    border-radius:16px;
    background:rgba(90,127,74,.05);
    border:1px dashed rgba(90,127,74,.35);
    color:#6b5c47;margin:16px;
}
.js-empty-state .material-icons-outlined{font-size:52px;opacity:.25;color:#5a7f4a;display:block;margin-bottom:12px;}
.js-empty-state strong{display:block;font-size:1.05rem;color:#2e2416;margin-bottom:6px;}
.js-empty-state p{font-size:.88rem;color:#a8957e;}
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
  </header>

  <?php include __DIR__ . '/includes/notification_panel.php'; ?>

  <div id="profileDropdown" class="dropdown-menu">
    <div class="dropdown-content">
      <div class="profile-info">
        <img src="assets/default-avatar.png" alt="Profile" class="profile-avatar">
        <div>
          <h4 style="margin:0;"><?= htmlspecialchars($adminName) ?></h4>
          <p style="margin:0;font-size:.9em;">Administrator</p>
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
      <div class="sidebar-brand"><span class="material-icons-outlined">storefront</span> Admin Panel</div>
      <span class="material-icons-outlined close-icon" onclick="closeSidebar()">close</span>
    </div>
    <ul class="sidebar-list">
      <li class="sidebar-list-item"><a href="dashboard.php"><span class="material-icons-outlined">dashboard</span> Dashboard</a></li>
      <li class="sidebar-list-item"><a href="products_admin.php"><span class="material-icons-outlined">inventory_2</span> Product</a></li>
      <li class="sidebar-list-item"><a href="inventory.php"><span class="material-icons-outlined">leaderboard</span> Inventory</a></li>
      <li class="sidebar-list-item"><a href="orders.php"><span class="material-icons-outlined">shopping_cart</span> Orders</a></li>
      <li class="sidebar-list-item"><a href="users.php"><span class="material-icons-outlined">group</span> Users</a></li>
      <li class="sidebar-list-item active"><a href="reviews.php"><span class="material-icons-outlined">rate_review</span> Reviews</a></li>
      <li class="sidebar-list-item"><a href="reports.php"><span class="material-icons-outlined">bar_chart</span> Reports</a></li>
      <li class="sidebar-list-item"><a href="forecasting.php"><span class="material-icons-outlined">query_stats</span> Forecasting</a></li>
      <li class="sidebar-list-item"><a href="cms.php"><span class="material-icons-outlined">web</span> CMS</a></li>
    </ul>
  </aside>

  <!-- MAIN -->
  <main class="main-container fade-in-up" data-active-status="<?= htmlspecialchars($statusFilter) ?>">
    <section class="content-section active">

      <!-- Page head -->
      <div class="page-head fade-in-up">
        <div>
          <div class="main-title"><h2>Review Moderation</h2></div>
          <p class="muted">Approve, block, or triage reviews to keep product feedback useful.</p>
        </div>
        <div id="statusFilterCard" class="filter-card fade-in-up delay-1">
          <div>
            <label for="status">Filter by status</label>
            <p class="muted">
              <span id="liveTotal"><?= $totalReviews ?></span> total review<?= $totalReviews !== 1 ? 's' : '' ?>
              &nbsp;·&nbsp;
              <span class="count-badge approved" id="badgeApproved"><?= $statusCounts['approved'] ?></span> approved
              <span class="count-badge blocked" id="badgeBlocked"><?= $statusCounts['blocked'] ?></span> blocked
            </p>
          </div>
          <form method="get" id="filterForm">
            <select id="status" name="status" onchange="this.form.submit()">
              <option value="approved" <?= $statusFilter === 'approved' ? 'selected' : '' ?>>Approved</option>
              <option value="blocked"  <?= $statusFilter === 'blocked'  ? 'selected' : '' ?>>Blocked</option>
              <option value="all"      <?= $statusFilter === 'all'      ? 'selected' : '' ?>>All</option>
            </select>
          </form>
        </div>
      </div>

      <!-- Summary cards -->
      <div class="main-cards reviews-summary">
        <div class="card fade-in-up">
          <span class="material-icons-outlined metric-icon">reviews</span>
          <span class="metric-label">Total Reviews</span>
          <span class="metric-value" id="metricTotal"><?= number_format($totalReviews) ?></span>
          <span class="metric-sub">
            <span class="material-icons-outlined" style="font-size:18px">schedule</span>
            <?= $lastReviewedAt
              ? 'Last update ' . date('M j, Y g:i A', strtotime($lastReviewedAt))
              : 'No activity yet' ?>
          </span>
        </div>
        <div class="card fade-in-up delay-2">
          <span class="material-icons-outlined metric-icon">verified</span>
          <span class="metric-label">Approved</span>
          <span class="metric-value" id="metricApproved"><?= number_format($statusCounts['approved']) ?></span>
          <span class="metric-sub">Visible to shoppers</span>
        </div>
        <div class="card fade-in-up delay-3">
          <span class="material-icons-outlined metric-icon">report</span>
          <span class="metric-label">Blocked</span>
          <span class="metric-value" id="metricBlocked"><?= number_format($statusCounts['blocked']) ?></span>
          <span class="metric-sub">Hidden from storefront</span>
        </div>
      </div>

      <!-- JS empty-state (shown when all rows moderated away in current filter) -->
      <div class="js-empty-state" id="jsEmptyState">
        <span class="material-icons-outlined">rate_review</span>
        <strong>No reviews to show</strong>
        <p>All reviews in this filter have been moderated. Use the filter above to switch views.</p>
      </div>

      <?php if (empty($reviews)): ?>
        <div class="empty-state fade-in-up delay-1">
          <strong>No reviews found for this filter.</strong>
          <?= $totalReviews === 0
            ? 'Once customers share feedback, it will appear here for moderation.'
            : 'Try switching to another status tab to view more reviews.' ?>
        </div>
      <?php else: ?>
        <div class="reviews-table-container fade-in-up delay-1" id="reviewsTableContainer">
          <table class="reviews-table" id="reviewsTable">
            <thead>
              <tr>
                <th>Product</th>
                <th>Customer</th>
                <th>Rating</th>
                <th>Review</th>
                <th>Status</th>
                <th>Submitted</th>
                <th>Actions</th>
              </tr>
            </thead>
            <tbody id="reviewsTbody">
<?php foreach ($reviews as $rv):
  $stars = str_repeat('<span class="star-filled">★</span>', (int)$rv['rating'])
         . str_repeat('<span class="star-empty">☆</span>',  5 - (int)$rv['rating']);
  $chipIcon = match($rv['status']) {
    'approved' => 'verified',
    'blocked'  => 'block',
    default    => 'hourglass_top',
  };
?>
              <tr class="review-row" data-id="<?= (int)$rv['id'] ?>" data-status="<?= htmlspecialchars($rv['status']) ?>">
                <td data-label="Product">
                  <strong><?= htmlspecialchars($rv['product_name']) ?></strong><br>
                  <span class="muted">#<?= (int)$rv['product_id'] ?></span>
                </td>
                <td data-label="Customer">
                  <?= htmlspecialchars($rv['user_name'] ?? 'Customer') ?><br>
                  <span class="muted"><?= htmlspecialchars($rv['email'] ?? '') ?></span>
                </td>
                <td data-label="Rating"><?= $stars ?></td>
                <td data-label="Review">
                  <div class="review-comment"><?= nl2br(htmlspecialchars($rv['comment'])) ?></div>
                </td>
                <td data-label="Status">
                  <div class="status-stack">
                    <span class="status-chip <?= htmlspecialchars($rv['status']) ?>" id="chip-<?= (int)$rv['id'] ?>">
                      <span class="material-icons-outlined"><?= $chipIcon ?></span>
                      <?= ucfirst($rv['status']) ?>
                    </span>
                    <span class="status-meta muted" id="meta-<?= (int)$rv['id'] ?>">
                      <span class="material-icons-outlined">schedule</span>
                      Updated <?= date('M j, Y H:i', strtotime($rv['updated_at'])) ?>
                    </span>
                  </div>
                </td>
                <td data-label="Submitted"><?= date('M j, Y H:i', strtotime($rv['created_at'])) ?></td>
                <td data-label="Actions">
                  <div class="review-actions" id="actions-<?= (int)$rv['id'] ?>">
                    <button type="button" class="approve" onclick="moderateReview(<?= (int)$rv['id'] ?>, 'approved', this)">
                      <span class="material-icons-outlined" style="font-size:14px">verified</span>Approve
                    </button>
                    <button type="button" class="block" onclick="moderateReview(<?= (int)$rv['id'] ?>, 'blocked', this)">
                      <span class="material-icons-outlined" style="font-size:14px">block</span>Block
                    </button>
                  </div>
                </td>
              </tr>
<?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>

    </section>
  </main>
</div><!-- /grid-container -->

<script src="common.js?v=<?= time() ?>"></script>
<script>
/* ================================================================
   REVIEW MODERATION — AJAX + live UI update
   ================================================================ */

const CURRENT_FILTER = <?= json_encode($statusFilter) ?>;

/* ── Toast ───────────────────────────────────────────────────────── */
function showAdminToast(msg, type = 'success') {
    document.querySelector('.toast-admin')?.remove();
    const el = document.createElement('div');
    el.className = `toast-admin ${type}`;
    const icons = { success: 'check_circle', error: 'error', info: 'info' };
    el.innerHTML = `<span class="material-icons-outlined" style="font-size:20px">${icons[type]||'info'}</span>${msg}`;
    document.body.appendChild(el);
    setTimeout(() => { el.style.transition = 'opacity .3s'; el.style.opacity = '0'; setTimeout(() => el.remove(), 320); }, 3500);
}

/* ── Update summary cards & badges ──────────────────────────────── */
function updateCounts(counts) {
    const keys = ['approved', 'blocked'];
    const metrics = { approved: 'metricApproved', blocked: 'metricBlocked' };
    const badges  = { approved: 'badgeApproved',  blocked: 'badgeBlocked'  };

    keys.forEach(k => {
        const val = (counts[k] ?? 0).toLocaleString();
        // Metric cards
        const mEl = document.getElementById(metrics[k]);
        if (mEl) { mEl.textContent = val; mEl.classList.add('flash'); setTimeout(() => mEl.classList.remove('flash'), 500); }
        // Inline badges
        const bEl = document.getElementById(badges[k]);
        if (bEl) bEl.textContent = counts[k] ?? 0;
    });
    const tot = counts.total ?? (counts.pending + counts.approved + counts.blocked);
    const mTot = document.getElementById('metricTotal');
    if (mTot) { mTot.textContent = tot.toLocaleString(); }
    const lTot = document.getElementById('liveTotal');
    if (lTot) lTot.textContent = tot;
}

/* ── Update a row's chip + meta text without removing it ─────────── */
function updateRowChip(id, newStatus, updatedAt) {
    const chipEl = document.getElementById(`chip-${id}`);
    const metaEl = document.getElementById(`meta-${id}`);
    const row    = document.querySelector(`.review-row[data-id="${id}"]`);
    if (!chipEl || !row) return;

    const icons = { pending: 'hourglass_top', approved: 'verified', blocked: 'block' };
    chipEl.className = `status-chip ${newStatus}`;
    chipEl.innerHTML = `<span class="material-icons-outlined">${icons[newStatus]||'info'}</span>${newStatus.charAt(0).toUpperCase()+newStatus.slice(1)}`;
    if (metaEl && updatedAt) metaEl.innerHTML = `<span class="material-icons-outlined">schedule</span> Updated ${updatedAt}`;
    row.setAttribute('data-status', newStatus);
}

/* ── Check if tbody is now empty in current filter ───────────────── */
function checkEmpty() {
    if (CURRENT_FILTER === 'all') return; // 'all' never filters rows away
    const tbody = document.getElementById('reviewsTbody');
    if (!tbody) return;
    const remaining = tbody.querySelectorAll(`.review-row[data-status="${CURRENT_FILTER}"]`);
    // Count visible rows (those not removing)
    const visibleRows = [...tbody.querySelectorAll('.review-row')].filter(r => !r.classList.contains('removing'));
    const jsEmpty = document.getElementById('jsEmptyState');
    const tableContainer = document.getElementById('reviewsTableContainer');
    if (visibleRows.length === 0 && jsEmpty && tableContainer) {
        tableContainer.style.display = 'none';
        jsEmpty.style.display = 'block';
    }
}

/* ── Main moderation function ────────────────────────────────────── */
async function moderateReview(reviewId, newStatus, triggerBtn) {
    const row = document.querySelector(`.review-row[data-id="${reviewId}"]`);
    const currentStatus = row?.getAttribute('data-status');

    // No-op if already that status
    if (currentStatus === newStatus) {
        showAdminToast(`Review is already ${newStatus}.`, 'info');
        return;
    }

    // Disable all action buttons for this row
    const actionBtns = document.querySelectorAll(`#actions-${reviewId} button`);
    actionBtns.forEach(b => b.classList.add('loading'));

    try {
        const res  = await fetch('update_review_status.php', {
            method:  'POST',
            headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            body:    JSON.stringify({ review_id: reviewId, action: newStatus }),
        });
        const data = await res.json();

        if (data.success) {
            // In filtered views (not 'all'), slide the row out since it no longer belongs
            if (CURRENT_FILTER !== 'all' && CURRENT_FILTER !== newStatus) {
                row?.classList.add('removing');
                setTimeout(() => { row?.remove(); checkEmpty(); }, 380);
            } else {
                // In 'all' view (or same filter), just update the chip
                const fmtDate = data.review?.updated_at
                    ? new Date(data.review.updated_at + ' UTC').toLocaleString('en-PH', { month:'short', day:'numeric', year:'numeric', hour:'2-digit', minute:'2-digit' })
                    : '';
                updateRowChip(reviewId, newStatus, fmtDate);
            }
            if (data.counts) updateCounts(data.counts);
            showAdminToast(data.message || `Review marked as ${newStatus}.`, 'success');
        } else {
            showAdminToast(data.message || 'Something went wrong.', 'error');
        }
    } catch (err) {
        console.error(err);
        showAdminToast('Network error. Please try again.', 'error');
    } finally {
        actionBtns.forEach(b => b.classList.remove('loading'));
    }
}

/* ── Theme tinting (kept from original) ─────────────────────────── */
(function () {
    const STATUS_CONFIG = {
        pending:  { colors: ['rgba(77,145,255,.38)',  '#4C8DFF'] },
        approved: { colors: ['rgba(38,198,218,.38)',  '#26C6DA'] },
        blocked:  { colors: ['rgba(240,98,146,.38)',  '#F06292'] },
        all:      { colors: ['rgba(139,92,246,.38)',  '#8B5CF6'] },
    };

    function applyTheme(key) {
        const cfg = STATUS_CONFIG[key] || STATUS_CONFIG.pending;
        const [start, end] = cfg.colors;
        document.documentElement.style.setProperty('--review-gradient-start', start);
        document.documentElement.style.setProperty('--review-gradient-end',   end);
        document.documentElement.style.setProperty('--review-accent-border',  end);
        document.documentElement.style.setProperty('--review-accent-shadow',  end + '44');

        const summaryCards = document.querySelectorAll('.reviews-summary .card');
        summaryCards.forEach((card, i) => {
            card.style.borderColor  = `${end}55`;
            card.style.boxShadow    = `0 12px 30px ${end}22`;
            card.style.background   = `linear-gradient(160deg,${start} 0%,rgba(255,255,255,.96) 70%)`;
            const icon = card.querySelector('.metric-icon');
            if (icon) icon.style.color = end;
            card.style.animationDelay = `${i * 0.08}s`;
        });
    }

    document.addEventListener('DOMContentLoaded', () => {
        const sel = document.getElementById('status');
        if (sel) {
            applyTheme(sel.value);
            sel.addEventListener('change', () => {
                applyTheme(sel.value);
                const fc = document.getElementById('statusFilterCard');
                fc?.classList.remove('active');
                void fc?.offsetWidth;
                fc?.classList.add('active');
            });
        }
    });
})();
</script>
</body>
</html>