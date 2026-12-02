<?php
require_once __DIR__ . '/../includes/security.php';
enforce_https();
secure_session_start();

// Redirect to login if not logged in
if (!isset($_SESSION['loggedIn']) || !$_SESSION['loggedIn'] || strcasecmp($_SESSION['role'] ?? '', 'admin') !== 0) {
    header("Location: /auth/login.php");
    exit;
}
enforce_admin_idle_timeout();

// Connect to database
$requirePath = __DIR__ . '/../config/db_connect.php';
if (file_exists($requirePath)) require_once $requirePath; else require_once __DIR__ . '/../customer/config.php';
log_admin_access($conn);
require_once __DIR__ . '/../includes/returns_helpers.php';
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

$ensureConn = $conn;
ensure_returns_schema($ensureConn);

$userName = $_SESSION['first_name'] ?? 'Admin';

// Fetch order statistics
$statsQuery = "SELECT 
    COUNT(*) as total_orders,
    SUM(CASE WHEN status = 'Pending' THEN 1 ELSE 0 END) as pending,
    SUM(CASE WHEN status = 'Processing' THEN 1 ELSE 0 END) as processing,
    SUM(CASE WHEN status = 'Shipped' THEN 1 ELSE 0 END) as shipped,
    SUM(CASE WHEN status = 'Delivered' THEN 1 ELSE 0 END) as delivered
FROM orders";
$statsResult = $conn->query($statsQuery);
$stats = $statsResult->fetch_assoc();

// Fetch all return/refund requests
$requests = [];
$requestSql = "
    SELECT rr.*, o.full_name, o.order_code
    FROM return_requests rr
    JOIN orders o ON rr.order_id = o.order_code 
    ORDER BY rr.request_date DESC
";
$requestResult = $conn->query($requestSql);
if ($requestResult->num_rows > 0) {
    while ($row = $requestResult->fetch_assoc()) {
        $requests[] = $row;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title>Order Management - Admin Panel</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet" />
    <link href="https://fonts.googleapis.com/icon?family=Material+Icons+Outlined" rel="stylesheet" />
    <link rel="stylesheet" href="style.css?v=<?= time() ?>">
    <link rel="stylesheet" href="orders.css?v=<?= time() ?>">
</head>
<body>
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

        <!-- PROFILE DROPDOWN -->
        <div id="profileDropdown" class="dropdown-menu">
            <div class="dropdown-content">
                <div class="profile-info">
                    <img src="assets/default-avatar.png" alt="Profile" class="profile-avatar">
                    <div>
                        <h4><?php echo htmlspecialchars($userName); ?></h4>
                        <p>Administrator</p>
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
                <li class="sidebar-list-item <?php echo ($current_page == 'dashboard.php' ? 'active' : ''); ?>">
                    <a href="dashboard.php"><span class="material-icons-outlined">dashboard</span> Dashboard</a>
                </li>
                <li class="sidebar-list-item <?php echo ($current_page == 'products_admin.php' ? 'active' : ''); ?>">
                    <a href="products_admin.php"><span class="material-icons-outlined">inventory_2</span> Product</a>
                </li>
                <li class="sidebar-list-item <?php echo ($current_page == 'inventory.php' ? 'active' : ''); ?>">
                    <a href="inventory.php"><span class="material-icons-outlined">leaderboard</span> Inventory</a>
                </li>
                <li class="sidebar-list-item <?php echo ($current_page == 'orders.php' ? 'active' : ''); ?>" id="orders-link">
                    <a href="orders.php"><span class="material-icons-outlined">shopping_cart</span> Orders</a>
                </li>
                <li class="sidebar-list-item" id="returns-link">
                    <a href="#" onclick="showContent('return-requests-content', this)">
                        <span class="material-icons-outlined">undo</span> Returns/Refunds
                    </a>
                </li>
                <li class="sidebar-list-item <?php echo ($current_page == 'users.php' ? 'active' : ''); ?>">
                    <a href="users.php"><span class="material-icons-outlined">group</span> Users</a>
                </li>
                <li class="sidebar-list-item <?php echo ($current_page == 'reviews.php' ? 'active' : ''); ?>">
                    <a href="reviews.php"><span class="material-icons-outlined">rate_review</span> Reviews</a>
                </li>
                <li class="sidebar-list-item <?php echo ($current_page == 'reports.php' ? 'active' : ''); ?>">
                    <a href="reports.php"><span class="material-icons-outlined">bar_chart</span> Reports</a>
                </li>
                <li class="sidebar-list-item">
                    <a href="forecasting.php"><span class="material-icons-outlined">query_stats</span> Forecasting</a>
                </li>
                <li class="sidebar-list-item <?php echo ($current_page == 'cms.php' ? 'active' : ''); ?>">
                    <a href="cms.php"><span class="material-icons-outlined">web</span> CMS</a>
                </li>
            </ul>
        </aside>

        <!-- MAIN CONTENT -->
        <main class="main-container">

            <!-- ============================
                 ORDERS SECTION
                 ============================ -->
            <section id="orders-content" class="content-section active">
                <div class="main-title">
                    <h2>ORDER MANAGEMENT</h2>
                </div>
                <p>View and manage all customer orders. Update order status, print invoices, and process returns efficiently.</p>

                <!-- Stats Cards -->
                <div class="stats-grid">
                    <div class="stat-card total">
                        <div class="stat-header">
                            <div>
                                <div class="stat-value"><?= $stats['total_orders'] ?></div>
                                <div class="stat-label">Total Orders</div>
                            </div>
                            <div class="stat-icon">
                                <span class="material-icons-outlined">shopping_bag</span>
                            </div>
                        </div>
                    </div>
                    <div class="stat-card pending">
                        <div class="stat-header">
                            <div>
                                <div class="stat-value"><?= $stats['pending'] ?></div>
                                <div class="stat-label">Pending</div>
                            </div>
                            <div class="stat-icon">
                                <span class="material-icons-outlined">schedule</span>
                            </div>
                        </div>
                    </div>
                    <div class="stat-card processing">
                        <div class="stat-header">
                            <div>
                                <div class="stat-value"><?= $stats['processing'] ?></div>
                                <div class="stat-label">Processing</div>
                            </div>
                            <div class="stat-icon">
                                <span class="material-icons-outlined">autorenew</span>
                            </div>
                        </div>
                    </div>
                    <div class="stat-card shipped">
                        <div class="stat-header">
                            <div>
                                <div class="stat-value"><?= $stats['shipped'] ?></div>
                                <div class="stat-label">Shipped</div>
                            </div>
                            <div class="stat-icon">
                                <span class="material-icons-outlined">local_shipping</span>
                            </div>
                        </div>
                    </div>
                    <div class="stat-card delivered">
                        <div class="stat-header">
                            <div>
                                <div class="stat-value"><?= $stats['delivered'] ?></div>
                                <div class="stat-label">Delivered</div>
                            </div>
                            <div class="stat-icon">
                                <span class="material-icons-outlined">check_circle</span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Filters -->
                <div class="filter-container">
                    <div class="filter-header">
                        <h3><span class="material-icons-outlined">filter_list</span> Filter Orders</h3>
                    </div>
                    <div class="filter-grid">
                        <div class="filter-group">
                            <label for="orderSearch">Search</label>
                            <input type="text" id="orderSearch" class="filter-input"
                                placeholder="Order ID, Customer, or Payment Method..."
                                onkeyup="filterTable('ordersTableBody')">
                        </div>
                        <div class="filter-group">
                            <label for="orderDateFilter">Date Range</label>
                            <select id="orderDateFilter" class="filter-select" onchange="filterTable('ordersTableBody')">
                                <option value="">All Dates</option>
                                <option value="today">Today</option>
                                <option value="yesterday">Yesterday</option>
                                <option value="last7days">Last 7 Days</option>
                                <option value="thismonth">This Month</option>
                            </select>
                        </div>
                        <div class="filter-group">
                            <label for="orderStatusFilter">Status</label>
                            <select id="orderStatusFilter" class="filter-select" onchange="filterTable('ordersTableBody')">
                                <option value="">All Statuses</option>
                                <option value="Pending">Pending</option>
                                <option value="Processing">Processing</option>
                                <option value="Shipped">Shipped</option>
                                <option value="Delivered">Delivered</option>
                                <option value="Cancelled">Cancelled</option>
                            </select>
                        </div>
                        <button class="reset-btn" onclick="resetFilters('ordersTableBody')">
                            <span class="material-icons-outlined">refresh</span>
                        </button>
                    </div>
                </div>

                <!-- Orders Table -->
                <div class="data-table-container">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Order ID</th>
                                <th>Customer</th>
                                <th>Total</th>
                                <th>Payment</th>
                                <th>Status</th>
                                <th>Date</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody id="ordersTableBody">
                            <?php
                            $sql = "SELECT * FROM orders ORDER BY order_date DESC";
                            $result = $conn->query($sql);

                            if ($result->num_rows > 0) {
                                while ($row = $result->fetch_assoc()) {
                                    $statusClass = strtolower($row['status']);
                                    $paymentLabel = htmlspecialchars($row['payment_mode']);
                                    if (!empty($row['payment_reference'])) {
                                        $paymentLabel .= "<br><small class='payment-ref'>Ref: " . htmlspecialchars($row['payment_reference']) . "</small>";
                                    }
                                    echo "
                                    <tr data-order-id='{$row['id']}'>
                                        <td><strong>{$row['order_code']}</strong></td>
                                        <td>{$row['full_name']}</td>
                                        <td><strong>₱" . number_format($row['total'], 2) . "</strong></td>
                                        <td>{$paymentLabel}</td>
                                        <td><span class='status-badge status-{$statusClass}'>{$row['status']}</span></td>
                                        <td>" . date("M d, Y H:i", strtotime($row['order_date'])) . "</td>
                                        <td>
                                            <div class='action-group'>
                                                <button class='btn-view' onclick='viewOrder({$row['id']})' title='View Order'>
                                                    <span class='material-icons-outlined'>visibility</span>
                                                    View
                                                </button>
                                                <button class='btn-print' onclick='printInvoice({$row['id']})' title='Print Invoice'>
                                                    <span class='material-icons-outlined'>print</span>
                                                    Print
                                                </button>
                                            </div>
                                        </td>
                                    </tr>";
                                }
                            } else {
                                echo "<tr><td colspan='7'>
                                    <div class='empty-state'>
                                        <span class='material-icons-outlined'>inbox</span>
                                        <p><strong>No orders found</strong></p>
                                        <p style='font-size: 14px;'>Orders will appear here once customers place them.</p>
                                    </div>
                                </td></tr>";
                            }
                            ?>
                        </tbody>
                    </table>
                </div>
            </section>

            <!-- ============================
                 RETURNS / REFUNDS SECTION
                 ============================ -->
            <section id="return-requests-content" class="content-section">
                <div class="main-title">
                    <h2>RETURN & REFUND REQUESTS</h2>
                </div>
                <p>Manage customer requests for returns and refunds. Review details and update request status promptly.</p>

                <!-- Filters -->
                <div class="filter-container">
                    <div class="filter-header">
                        <h3><span class="material-icons-outlined">filter_list</span> Filter Requests</h3>
                    </div>
                    <div class="filter-grid">
                        <div class="filter-group">
                            <label for="requestSearch">Search</label>
                            <input type="text" id="requestSearch" class="filter-input"
                                placeholder="Request ID, Order Code, or Customer..."
                                onkeyup="filterTable('requestsTableBody')">
                        </div>
                        <div class="filter-group">
                            <label for="requestStatusFilter">Status</label>
                            <select id="requestStatusFilter" class="filter-select" onchange="filterTable('requestsTableBody')">
                                <option value="">All Statuses</option>
                                <option value="Requested">Requested</option>
                                <option value="Approved">Approved</option>
                                <option value="Rejected">Rejected</option>
                            </select>
                        </div>
                        <div class="filter-group"></div>
                        <button class="reset-btn" onclick="resetFilters('requestsTableBody')">
                            <span class="material-icons-outlined">refresh</span>
                        </button>
                    </div>
                </div>

                <!-- Requests Table -->
                <div class="data-table-container">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Request ID</th>
                                <th>Order Code</th>
                                <th>Customer</th>
                                <th>Reason</th>
                                <th>Request Date</th>
                                <th>Status</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody id="requestsTableBody">
                            <?php if (!empty($requests)): ?>
                                <?php foreach ($requests as $request):
                                    $statusClass = strtolower($request['status']);
                                ?>
                                <tr data-request-id="<?= $request['id'] ?>">
                                    <td><strong>#<?= $request['id'] ?></strong></td>
                                    <td><?= htmlspecialchars($request['order_id']) ?></td>
                                    <td><?= htmlspecialchars($request['full_name']) ?></td>
                                    <td title="<?= htmlspecialchars($request['reason']) ?>">
                                        <?= htmlspecialchars(substr($request['reason'], 0, 50)) . (strlen($request['reason']) > 50 ? '...' : '') ?>
                                    </td>
                                    <td><?= date("M d, Y H:i", strtotime($request['request_date'])) ?></td>
                                    <td><span class="status-badge status-<?= $statusClass ?>"><?= $request['status'] ?></span></td>
                                    <td>
                                        <?php if ($request['status'] == 'Requested' || $request['status'] == 'Processing'): ?>
                                        <div class="action-group">
                                            <button class="btn-approve"
                                                data-id="<?= $request['id'] ?>"
                                                data-status="Approved"
                                                title="Approve Request">
                                                <span class="material-icons-outlined">check</span>
                                                Approve
                                            </button>
                                            <button class="btn-reject"
                                                data-id="<?= $request['id'] ?>"
                                                data-status="Rejected"
                                                title="Reject Request">
                                                <span class="material-icons-outlined">close</span>
                                                Reject
                                            </button>
                                        </div>
                                        <?php else: ?>
                                        <span class="status-badge status-<?= $statusClass ?>">
                                            <span class="material-icons-outlined" style="font-size: 14px;">lock</span>
                                            Finalized
                                        </span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr><td colspan="7">
                                    <div class="empty-state">
                                        <span class="material-icons-outlined">assignment_return</span>
                                        <p><strong>No return/refund requests</strong></p>
                                        <p style="font-size: 14px;">Customer requests will appear here for your review.</p>
                                    </div>
                                </td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>

        </main>
    </div>

    <!-- VIEW ORDER MODAL -->
    <div id="viewOrderModal" class="modal">
        <div class="modal-content">
            <a class="close-btn" onclick="closeModal('viewOrderModal')">&times;</a>
            <h3>Order Details</h3>
            <div id="orderDetailsContent"></div>
        </div>
    </div>

    <script src="common.js"></script>
    <script src="orders.js"></script>

    <script>
    // ── Update order status ──────────────────────────────────────────────────
    function updateOrderStatus(orderId) {
        const select   = document.getElementById('orderStatusUpdate');
        const newStatus = select.value;

        fetch('update_order_status.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ orderId, status: newStatus })
        })
        .then(res => res.json())
        .then(data => {
            if (data.success) {
                alert('✅ Order status updated!');
                const row = document.querySelector(`tr[data-order-id="${orderId}"]`);
                if (row) {
                    const badge = row.querySelector('.status-badge');
                    badge.textContent = newStatus;
                    badge.className   = 'status-badge status-' + newStatus.toLowerCase();
                }
            } else {
                alert('⚠️ ' + data.message);
            }
        })
        .catch(err => { console.error(err); alert('⚠️ Something went wrong!'); });
    }

    // ── Table filter ─────────────────────────────────────────────────────────
    function filterTable(tableBodyId) {
        const isOrders = tableBodyId === 'ordersTableBody';

        const searchInput  = document.getElementById(isOrders ? 'orderSearch'       : 'requestSearch').value.toLowerCase();
        const statusFilter = document.getElementById(isOrders ? 'orderStatusFilter' : 'requestStatusFilter').value.toLowerCase();
        const dateFilter   = isOrders ? document.getElementById('orderDateFilter').value : '';

        const rows = document.getElementById(tableBodyId).getElementsByTagName('tr');

        for (const row of rows) {
            const cells = row.getElementsByTagName('td');
            if (!cells.length) continue;

            let show = true;

            if (searchInput && !row.textContent.toLowerCase().includes(searchInput)) show = false;

            if (show && statusFilter) {
                const statusText = cells[isOrders ? 4 : 5].textContent.toLowerCase();
                if (!statusText.includes(statusFilter)) show = false;
            }

            if (show && dateFilter && isOrders) {
                const rowDate = new Date(cells[5].textContent);
                const today   = new Date(); today.setHours(0, 0, 0, 0);
                switch (dateFilter) {
                    case 'today':
                        if (rowDate < today) show = false;
                        break;
                    case 'yesterday': {
                        const y = new Date(today); y.setDate(y.getDate() - 1);
                        if (rowDate < y || rowDate >= today) show = false;
                        break;
                    }
                    case 'last7days': {
                        const w = new Date(today); w.setDate(w.getDate() - 7);
                        if (rowDate < w) show = false;
                        break;
                    }
                    case 'thismonth':
                        if (rowDate.getMonth()    !== today.getMonth() ||
                            rowDate.getFullYear() !== today.getFullYear()) show = false;
                        break;
                }
            }

            row.style.display = show ? '' : 'none';
        }
    }

    // ── Reset filters ────────────────────────────────────────────────────────
    function resetFilters(tableBodyId) {
        if (tableBodyId === 'ordersTableBody') {
            document.getElementById('orderSearch').value       = '';
            document.getElementById('orderStatusFilter').value = '';
            document.getElementById('orderDateFilter').value   = '';
        } else {
            document.getElementById('requestSearch').value        = '';
            document.getElementById('requestStatusFilter').value  = '';
        }
        filterTable(tableBodyId);
    }

    // ── Handle return approve / reject ───────────────────────────────────────
    function handleReturnAction(event) {
        const btn       = event.currentTarget;
        const requestId = btn.getAttribute('data-id');
        const newStatus = btn.getAttribute('data-status');
        if (!requestId || !newStatus) return;

        fetch('return_actions.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ request_id: requestId, status: newStatus })
        })
        .then(res => res.json())
        .then(data => {
            if (data.success) {
                alert('✅ ' + data.message);
                const row = document.querySelector(`tr[data-request-id="${requestId}"]`);
                if (row) {
                    const statusBadge = row.querySelector('td:nth-child(6) .status-badge');
                    statusBadge.textContent = newStatus;
                    statusBadge.className   = 'status-badge status-' + newStatus.toLowerCase();

                    row.querySelector('td:nth-child(7)').innerHTML =
                        `<span class="status-badge status-${newStatus.toLowerCase()}">
                            <span class="material-icons-outlined" style="font-size:14px;">lock</span>
                            Finalized
                        </span>`;
                }
            } else {
                alert('⚠️ ' + data.message);
            }
        })
        .catch(err => { console.error(err); alert('⚠️ Could not connect to the server.'); });
    }

    // ── View order modal ─────────────────────────────────────────────────────
    function viewOrder(orderId) {
        const modal       = document.getElementById('viewOrderModal');
        const contentArea = document.getElementById('orderDetailsContent');

        contentArea.innerHTML = `
            <div style="text-align:center;padding:40px;">
                <span class="material-icons-outlined" style="font-size:36px;color:var(--blue);animation:spin 1s linear infinite;">autorenew</span>
                <p style="margin-top:12px;color:var(--text-secondary);">Loading order details…</p>
            </div>`;
        modal.style.display = 'block';

        fetch(`fetch_order_details.php?id=${orderId}`)
            .then(res => {
                if (!res.ok) return res.text().then(t => Promise.reject(new Error(t)));
                return res.text();
            })
            .then(html  => { contentArea.innerHTML = html; })
            .catch(err  => {
                console.error(err);
                contentArea.innerHTML = `
                    <p style="text-align:center;color:var(--action-danger);padding:30px;">
                        ⚠️ Failed to load order details.<br>
                        <small>${err.message || 'Check console for details.'}</small>
                    </p>`;
            });
    }

    // ── Close modal ──────────────────────────────────────────────────────────
    function closeModal(id) {
        document.getElementById(id).style.display = 'none';
    }

    window.addEventListener('click', e => {
        const modal = document.getElementById('viewOrderModal');
        if (e.target === modal) modal.style.display = 'none';
    });

    // ── Bind return-action buttons on DOM ready ──────────────────────────────
    document.addEventListener('DOMContentLoaded', () => {
        document.querySelectorAll('.btn-approve, .btn-reject')
            .forEach(btn => btn.addEventListener('click', handleReturnAction));
    });
    </script>

    <style>
    @keyframes spin {
        from { transform: rotate(0deg); }
        to   { transform: rotate(360deg); }
    }
    </style>

</body>
</html>
<?php $conn->close(); ?>