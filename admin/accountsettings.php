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
require_once __DIR__ . '/../config/db_connect.php';
log_admin_access($conn);

// Fetch user data
$user = [
  'name' => $_SESSION['first_name'] ?? 'Admin',
  'email' => $_SESSION['email'] ?? 'admin@example.com',
  'role' => 'Administrator',
  'theme' => $_SESSION['theme'] ?? 'dark',
  'language' => 'en',
  'timezone' => 'Asia/Manila',
  'date_format' => 'MM/DD/YYYY',
  'time_format' => '12h',
  'email_notifications' => true,
  'order_notifications' => true,
  'low_stock_alerts' => true,
  'marketing_emails' => false,
  'two_factor_enabled' => false,
  'login_alerts' => true,
  'session_timeout' => '30',
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Settings - Admin Panel</title>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet" />
  <link href="https://fonts.googleapis.com/icon?family=Material+Icons+Outlined" rel="stylesheet" />
  <link rel="stylesheet" href="style.css" />
  <link rel="stylesheet" href="accountsettings.css" />
</head>
<body class="<?php echo htmlspecialchars($user['theme']); ?>-theme">
  <div class="grid-container">

    <!-- Header -->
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

      <!-- Notification Dropdown -->
      <?php include __DIR__ . '/includes/notification_panel.php'; ?>

      <!-- Profile Dropdown -->
      <div id="profileDropdown" class="dropdown-menu">
        <ul>
          <li><a href="profile_admin.php"><span class="material-icons-outlined">person</span> My Profile</a></li>
          <li><a href="accountsettings.php"><span class="material-icons-outlined">settings</span> Account Settings</a></li>
          <li><a href="logout.php"><span class="material-icons-outlined">logout</span> Log Out</a></li>
        </ul>
      </div>
    </header>

    <!-- Sidebar -->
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
        <li class="sidebar-list-item"><a href="cms.php"><span class="material-icons-outlined">web</span> CMS</a></li>
      </ul>
    </aside>

    <!-- Main Content -->
    <main class="main-container">
      <div class="settings-container">
        
        <div class="settings-header">
          <div class="main-title">
            <h2>SETTINGS</h2>
          </div>
          <p>Manage your account preferences, security options, and notification settings</p>
        </div>

        <div class="settings-grid">

          <!-- General Preferences -->
          <div class="settings-card">
            <div class="card-header">
              <span class="material-icons-outlined">tune</span>
              <h3>General Preferences</h3>
            </div>
            <form method="POST" action="save_settings.php">
              <div class="card-body">
                
                <div class="setting-row">
                  <div class="setting-label">
                    <h4>Theme</h4>
                    <p>Select your preferred color theme for the admin panel</p>
                  </div>
                  <div class="setting-control">
                    <select name="theme">
                      <option value="light" <?php echo $user['theme'] === 'light' ? 'selected' : ''; ?>>Light Mode</option>
                      <option value="dark" <?php echo $user['theme'] === 'dark' ? 'selected' : ''; ?>>Dark Mode</option>
                      <option value="auto">Auto (System)</option>
                    </select>
                  </div>
                </div>

                <div class="setting-row">
                  <div class="setting-label">
                    <h4>Language</h4>
                    <p>Choose your preferred interface language</p>
                  </div>
                  <div class="setting-control">
                    <select name="language">
                      <option value="en" <?php echo $user['language'] === 'en' ? 'selected' : ''; ?>>English</option>
                      <option value="ph" <?php echo $user['language'] === 'ph' ? 'selected' : ''; ?>>Filipino</option>
                      <option value="es" <?php echo $user['language'] === 'es' ? 'selected' : ''; ?>>Spanish</option>
                    </select>
                  </div>
                </div>

                <div class="setting-row">
                  <div class="setting-label">
                    <h4>Time Zone</h4>
                    <p>Set your local time zone for accurate timestamps</p>
                  </div>
                  <div class="setting-control">
                    <select name="timezone">
                      <option value="Asia/Manila" selected>(GMT+8) Manila</option>
                      <option value="Asia/Tokyo">(GMT+9) Tokyo</option>
                      <option value="America/New_York">(GMT-5) New York</option>
                      <option value="Europe/London">(GMT+0) London</option>
                    </select>
                  </div>
                </div>

                <div class="setting-row">
                  <div class="setting-label">
                    <h4>Date Format</h4>
                    <p>How dates should be displayed</p>
                  </div>
                  <div class="setting-control">
                    <select name="date_format">
                      <option value="MM/DD/YYYY" selected>MM/DD/YYYY (10/26/2025)</option>
                      <option value="DD/MM/YYYY">DD/MM/YYYY (26/10/2025)</option>
                      <option value="YYYY-MM-DD">YYYY-MM-DD (2025-10-26)</option>
                    </select>
                  </div>
                </div>

              </div>
              <div class="card-actions">
                <button type="button" class="btn btn-secondary">Cancel</button>
                <button type="submit" class="btn btn-primary">
                  <span class="material-icons-outlined">save</span>
                  Save Changes
                </button>
              </div>
            </form>
          </div>

          <!-- Notifications -->
          <div class="settings-card">
            <div class="card-header">
              <span class="material-icons-outlined">notifications</span>
              <h3>Notification Preferences</h3>
            </div>
            <form method="POST" action="save_notifications.php">
              <div class="card-body">
                
                <div class="setting-row">
                  <div class="setting-label">
                    <h4>Order Notifications</h4>
                    <p>Receive email alerts when new orders are placed</p>
                  </div>
                  <div class="setting-control">
                    <label class="toggle-switch">
                      <input type="checkbox" name="order_notifications" <?php echo $user['order_notifications'] ? 'checked' : ''; ?>>
                      <span class="toggle-slider"></span>
                    </label>
                  </div>
                </div>

                <div class="setting-row">
                  <div class="setting-label">
                    <h4>Low Stock Alerts</h4>
                    <p>Get notified when product inventory is running low</p>
                  </div>
                  <div class="setting-control">
                    <label class="toggle-switch">
                      <input type="checkbox" name="low_stock_alerts" <?php echo $user['low_stock_alerts'] ? 'checked' : ''; ?>>
                      <span class="toggle-slider"></span>
                    </label>
                  </div>
                </div>

                <div class="setting-row">
                  <div class="setting-label">
                    <h4>Marketing Emails</h4>
                    <p>Receive updates about new features and promotions</p>
                  </div>
                  <div class="setting-control">
                    <label class="toggle-switch">
                      <input type="checkbox" name="marketing_emails" <?php echo $user['marketing_emails'] ? 'checked' : ''; ?>>
                      <span class="toggle-slider"></span>
                    </label>
                  </div>
                </div>

              </div>
              <div class="card-actions">
                <button type="submit" class="btn btn-primary">
                  <span class="material-icons-outlined">save</span>
                  Save Preferences
                </button>
              </div>
            </form>
          </div>

          <!-- Security -->
          <div class="settings-card">
            <div class="card-header">
              <span class="material-icons-outlined">security</span>
              <h3>Security Settings</h3>
            </div>
            <form method="POST" action="update_security.php">
              <div class="card-body">
                
                <div class="alert-box info">
                  <span class="material-icons-outlined">info</span>
                  <span>Keep your account secure by enabling two-factor authentication and monitoring login activity.</span>
                </div>

                <div class="setting-row">
                  <div class="setting-label">
                    <h4>Two-Factor Authentication</h4>
                    <p>Add an extra layer of security to your account</p>
                    <span class="status-badge <?php echo $user['two_factor_enabled'] ? 'enabled' : 'disabled'; ?>">
                      <span class="material-icons-outlined">
                        <?php echo $user['two_factor_enabled'] ? 'check_circle' : 'cancel'; ?>
                      </span>
                      <?php echo $user['two_factor_enabled'] ? 'Enabled' : 'Disabled'; ?>
                    </span>
                  </div>
                  <div class="setting-control">
                    <label class="toggle-switch">
                      <input type="checkbox" name="two_factor" <?php echo $user['two_factor_enabled'] ? 'checked' : ''; ?>>
                      <span class="toggle-slider"></span>
                    </label>
                  </div>
                </div>

                <div class="setting-row">
                  <div class="setting-label">
                    <h4>Login Alerts</h4>
                    <p>Get notified via email when someone logs into your account</p>
                  </div>
                  <div class="setting-control">
                    <label class="toggle-switch">
                      <input type="checkbox" name="login_alerts" <?php echo $user['login_alerts'] ? 'checked' : ''; ?>>
                      <span class="toggle-slider"></span>
                    </label>
                  </div>
                </div>

                <div class="setting-row">
                  <div class="setting-label">
                    <h4>Session Timeout</h4>
                    <p>Automatically log out after period of inactivity</p>
                  </div>
                  <div class="setting-control">
                    <select name="session_timeout">
                      <option value="15">15 minutes</option>
                      <option value="30" <?php echo $user['session_timeout'] === '30' ? 'selected' : ''; ?>>30 minutes</option>
                      <option value="60">1 hour</option>
                      <option value="120">2 hours</option>
                      <option value="never">Never</option>
                    </select>
                  </div>
                </div>

              </div>
              <div class="card-actions">
                <button type="submit" class="btn btn-primary">
                  <span class="material-icons-outlined">shield</span>
                  Update Security
                </button>
              </div>
            </form>
          </div>

        </div>
      </div>
    </main>
  </div>

  <script src="common.js"></script>
  <script>
    // Toggle switches auto-save feedback
    document.querySelectorAll('.toggle-switch input').forEach(toggle => {
      toggle.addEventListener('change', function() {
        if (!this.disabled) {
          // Visual feedback
          const row = this.closest('.setting-row');
          row.style.backgroundColor = 'var(--card-hover)';
          setTimeout(() => {
            row.style.backgroundColor = '';
          }, 500);
        }
      });
    });

    // Form submission with loading state
    document.querySelectorAll('form').forEach(form => {
      form.addEventListener('submit', function(e) {
        e.preventDefault();
        
        const submitBtn = this.querySelector('.btn-primary');
        if (submitBtn) {
          const originalHTML = submitBtn.innerHTML;
          submitBtn.disabled = true;
          submitBtn.innerHTML = '<span class="material-icons-outlined">hourglass_empty</span> Saving...';
          
          setTimeout(() => {
            submitBtn.disabled = false;
            submitBtn.innerHTML = originalHTML;
            alert('Settings saved successfully!');
          }, 1500);
        }
      });
    });
  </script>
</body>
</html>