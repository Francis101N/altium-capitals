<?php
ob_start();
session_start();

include('connect.php');

// 1. Session Guard Check
if (!isset($_SESSION['account_user']) || empty($_SESSION['account_user'])) {
  header("Location: ../../account/index?error=session_expired");
  exit;
}

$username = $_SESSION['account_user'];

// 2. Fetch User Account Registration Record securely
try {
  if (isset($pdo)) {
    $stmtUser = $pdo->prepare("SELECT * FROM registration WHERE username = :username LIMIT 1");
    $stmtUser->execute(['username' => $username]);
    $userRow = $stmtUser->fetch(PDO::FETCH_ASSOC);
  } else {
    $stmtUser = mysqli_prepare($conn, "SELECT * FROM registration WHERE username = ? LIMIT 1");
    mysqli_stmt_bind_param($stmtUser, "s", $username);
    mysqli_stmt_execute($stmtUser);
    $resUser = mysqli_stmt_get_result($stmtUser);
    $userRow = mysqli_fetch_assoc($resUser);
  }
} catch (Exception $e) {
  error_log("Account fetch error: " . $e->getMessage());
  $userRow = [];
}

$planDefaults = [
  'Starter Plan' => ['rate' => 0.020, 'days' => 6,  'badge' => 'bg-primary'],
  'Growth Plan'  => ['rate' => 0.035, 'days' => 12, 'badge' => 'bg-primary'],
  'Premium Plan' => ['rate' => 0.050, 'days' => 20, 'badge' => 'bg-dark'],
];

function fetchApprovedTierDeposits(mysqli $conn, string $username, string $package): array
{
  $sql = "
    SELECT
      id,
      package,
      amount,
      profit,
      daily_rate,
      duration_days,
      days_paid,
      total_profit_paid,
      last_profit_at,
      created_at
    FROM deposit
    WHERE username = ?
      AND package = ?
      AND status = 'Approved'
    ORDER BY created_at DESC
  ";
  $stmt = $conn->prepare($sql);
  $stmt->bind_param("ss", $username, $package);
  $stmt->execute();
  $res = $stmt->get_result();

  $rows = [];
  while ($r = $res->fetch_assoc()) {
    $rows[] = $r;
  }
  $stmt->close();
  return $rows;
}

$starterDeposits = fetchApprovedTierDeposits($conn, $username, 'Starter Plan');
$growthDeposits  = fetchApprovedTierDeposits($conn, $username, 'Growth Plan');
$premiumDeposits = fetchApprovedTierDeposits($conn, $username, 'Premium Plan');

// Total active deposits & total profit received across approved deposits
$total_deposit = 0.00;
$total_profit_received = 0.00;
$calcStmt = $conn->prepare("
  SELECT
    SUM(amount) AS total_deposit,
    SUM(COALESCE(total_profit_paid, 0)) AS total_profit_received
  FROM deposit
  WHERE username = ? AND status = 'Approved'
");
if ($calcStmt) {
  $calcStmt->bind_param("s", $username);
  $calcStmt->execute();
  $calcRes = $calcStmt->get_result();
  if ($calcRow = $calcRes->fetch_assoc()) {
    $total_deposit         = floatval($calcRow['total_deposit'] ?? 0);
    $total_profit_received = floatval($calcRow['total_profit_received'] ?? 0);
  }
  $calcStmt->close();
}

function renderDepositTierRows(array $rows, string $packageName, string $badgeClass, array $defaults): void
{
  if (empty($rows)) {
    echo '<tr>
      <td colspan="6" class="py-4 text-muted">
        <i class="bx bx-info-circle me-1"></i> No approved deposits under the ' . htmlspecialchars($packageName, ENT_QUOTES, 'UTF-8') . ' yet.
      </td>
    </tr>';
    return;
  }

  foreach ($rows as $rowItem) {
    $amount    = (float)($rowItem['amount'] ?? 0);
    $rate      = (float)($rowItem['daily_rate'] ?? 0);
    $duration  = (int)($rowItem['duration_days'] ?? 0);
    $daysPaid  = (int)($rowItem['days_paid'] ?? 0);
    $paidTotal = (float)($rowItem['total_profit_paid'] ?? 0);

    if ($rate <= 0) {
      $rate = $defaults['rate'];
    }
    if ($duration <= 0) {
      $duration = $defaults['days'];
    }

    $dailyProfit = (float)($rowItem['profit'] ?? 0) > 0
      ? (float)$rowItem['profit']
      : round($amount * $rate, 2);

    $pct         = $duration > 0 ? min(100, (int)round(($daysPaid / $duration) * 100)) : 0;
    $isCompleted = ($duration > 0 && $daysPaid >= $duration);
    $barClass    = $isCompleted ? 'bg-info' : 'bg-success';

    echo '<tr>
      <td><span class="badge ' . $badgeClass . ' fw-bold px-3 py-1.5 rounded-pill">' . htmlspecialchars($packageName, ENT_QUOTES, 'UTF-8') . '</span></td>
      <td class="fw-bold text-dark">$' . number_format($amount, 2) . '</td>
      <td>
        <div class="fw-bold text-primary">' . number_format($rate * 100, 1) . '% / day</div>
        <small class="text-muted">$' . number_format($dailyProfit, 2) . ' est. / day</small>
      </td>
      <td style="min-width: 180px;">
        <div class="d-flex justify-content-between small mb-1">
          <span class="fw-semibold">' . $daysPaid . ' / ' . $duration . ' days</span>
          <span class="badge ' . ($isCompleted ? 'bg-info-subtle text-info' : 'bg-success-subtle text-success') . '">' . ($isCompleted ? 'Completed' : $pct . '%') . '</span>
        </div>
        <div class="progress" style="height: 7px;">
          <div class="progress-bar ' . $barClass . '" role="progressbar" style="width: ' . $pct . '%;" aria-valuenow="' . $pct . '" aria-valuemin="0" aria-valuemax="100"></div>
        </div>';
    if (!empty($rowItem['last_profit_at'])) {
      echo '<small class="text-muted d-block mt-1">Last payout: ' . htmlspecialchars(date('M d, Y H:i', strtotime($rowItem['last_profit_at'])), ENT_QUOTES, 'UTF-8') . '</small>';
    }
    echo '</td>
      <td class="fw-bold text-success">$' . number_format($paidTotal, 2) . '</td>
      <td class="text-muted small">' . htmlspecialchars(date('M d, Y', strtotime($rowItem['created_at'])), ENT_QUOTES, 'UTF-8') . '</td>
    </tr>';
  }
}
?>
<!DOCTYPE html>
<html
  lang="en"
  class="light-style layout-menu-fixed"
  dir="ltr"
  data-theme="theme-default"
  data-assets-path="../assets/"
  data-template="vertical-menu-template-free">

<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0, user-scalable=no, minimum-scale=1.0, maximum-scale=1.0" />

  <title>Deposit List | Mapleaf Capital.</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">

  <link rel="icon" type="image/x-icon" href="./img/trust-icon.png" />

  <link rel="preconnect" href="https://fonts.googleapis.com" />
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
  <link href="https://fonts.googleapis.com/css2?family=Public+Sans:ital,wght@0,300;0,400;0,500;0,600;0,700;1,300;1,400;1,500;1,600;1,700&display=swap" rel="stylesheet" />

  <link rel="stylesheet" href="../assets/vendor/fonts/boxicons.css" />
  <link rel="stylesheet" href="../assets/vendor/css/core.css" class="template-customizer-core-css" />
  <link rel="stylesheet" href="../assets/vendor/css/theme-default.css" class="template-customizer-theme-css" />
  <link rel="stylesheet" href="../assets/css/demo.css" />
  <link rel="stylesheet" href="../assets/vendor/libs/perfect-scrollbar/perfect-scrollbar.css" />
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

  <script src="../assets/vendor/js/helpers.js"></script>
  <script src="../assets/js/config.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
</head>

<style>
  body {
    background-color: #f8f9fa;
    font-family: 'Public Sans', sans-serif;
  }

  .card {
    border: 1px solid #e2e8f0 !important;
  }
</style>

<body>
  <div class="layout-wrapper layout-content-navbar">
    <div class="layout-container">

      <aside id="layout-menu" class="layout-menu menu-vertical menu bg-menu-theme">
        <div class="app-brand demo">
          <a href="index.html" class="app-brand-link">
            <span class="app-brand-logo demo">
              <img src="./img/mapleaf-logo.png" alt="" width="130px">
            </span>
          </a>
          <a href="javascript:void(0);" class="layout-menu-toggle menu-link text-large ms-auto d-block d-xl-none">
            <i class="bx bx-chevron-left bx-sm align-middle"></i>
          </a>
        </div>

        <div class="menu-inner-shadow"></div>

        <ul class="menu-inner py-1">
          <li class="menu-item mt-2">
            <a href="https://mapleafcapital.com/" class="menu-link">
              <i class="menu-icon tf-icons bx bx-home-circle"></i>
              <div data-i18n="Homepage">Home Page</div>
            </a>
          </li>
          <li class="menu-item">
            <a href="index" class="menu-link">
              <i class="menu-icon tf-icons bx bx-grid-alt"></i>
              <div data-i18n="Analytics">Dashboard</div>
            </a>
          </li>

          <li class="menu-header small text-uppercase">
            <span class="menu-header-text">ACCOUNT</span>
          </li>

          <li class="menu-item">
            <a href="deposit" class="menu-link">
              <i class="menu-icon tf-icons bx bx-wallet"></i>
              <div data-i18n="#">Deposit</div>
            </a>
          </li>
          <li class="menu-item active">
            <a href="deposit-list" class="menu-link">
              <i class="menu-icon tf-icons bx bx-list-check"></i>
              <div data-i18n="#">Deposit List</div>
            </a>
          </li>
          <li class="menu-item">
            <a href="withdraw" class="menu-link">
              <i class="menu-icon tf-icons bx bx-export"></i>
              <div data-i18n="#">Withdraw</div>
            </a>
          </li>

          <li class="menu-header small text-uppercase"><span class="menu-header-text">HISTORIES</span></li>
          <li class="menu-item">
            <a href="transactions_history" class="menu-link">
              <i class="menu-icon tf-icons bx bx-list-check"></i>
              <div data-i18n="Basic">Transactions History</div>
            </a>
          </li>

          <li class="menu-header small text-uppercase"><span class="menu-header-text">INFORMATION</span></li>
          <li class="menu-item">
            <a href="referrals" class="menu-link">
              <i class="menu-icon tf-icons bx bx-id-card"></i>
              <div data-i18n="Basic">Referrals</div>
            </a>
          </li>

          <li class="menu-header small text-uppercase"><span class="menu-header-text">Misc</span></li>
          <li class="menu-item">
            <a href="customer-care" target="#" class="menu-link">
              <i class="menu-icon tf-icons bx bx-support"></i>
              <div data-i18n="Support">Customer Care</div>
            </a>
          </li>
        </ul>
      </aside>

      <div class="layout-page">
        <nav class="layout-navbar container-xxl navbar navbar-expand-xl navbar-detached align-items-center bg-navbar-theme" id="layout-navbar">
          <div class="layout-menu-toggle navbar-nav align-items-xl-center me-3 me-xl-0 d-xl-none">
            <a class="nav-item nav-link px-0 me-xl-4" href="javascript:void(0)">
              <i class="bx bx-menu bx-sm"></i>
            </a>
          </div>

          <div class="navbar-nav-right d-flex align-items-center" id="navbar-collapse">
            <ul class="navbar-nav flex-row align-items-center ms-auto">
              <li class="nav-item navbar-dropdown dropdown-user dropdown">
                <a class="nav-link dropdown-toggle hide-arrow" href="javascript:void(0);" data-bs-toggle="dropdown">
                  <div class="avatar avatar-online">
                    <img src="../../<?php echo htmlspecialchars($userRow['passport'] ?? 'assets/img/avatars/1.png', ENT_QUOTES, 'UTF-8'); ?>" alt class="rounded-circle" />
                  </div>
                </a>
                <ul class="dropdown-menu dropdown-menu-end">
                  <li>
                    <a class="dropdown-item" href="#">
                      <div class="d-flex">
                        <div class="flex-shrink-0 me-3">
                          <div class="avatar avatar-online">
                            <img src="../../<?php echo htmlspecialchars($userRow['passport'] ?? 'assets/img/avatars/1.png', ENT_QUOTES, 'UTF-8'); ?>" alt class="rounded-circle" />
                          </div>
                        </div>
                        <div class="flex-grow-1">
                          <span class="fw-semibold d-block"><?php echo htmlspecialchars($_SESSION['fullname'] ?? $userRow['fullname'] ?? 'Investor', ENT_QUOTES, 'UTF-8'); ?></span>
                          <small class="text-muted"><?php echo htmlspecialchars($_SESSION['account_user'], ENT_QUOTES, 'UTF-8'); ?></small>
                        </div>
                      </div>
                    </a>
                  </li>
                  <li>
                    <div class="dropdown-divider"></div>
                  </li>
                  <li>
                    <a class="dropdown-item" href="account-profile">
                      <i class="bx bx-user me-2"></i>
                      <span class="align-middle">My Profile</span>
                    </a>
                  </li>
                  <li>
                    <a class="dropdown-item" href="update_password">
                      <i class="menu-icon tf-icons bx bx-lock"></i>
                      <span class="align-middle">Change Password</span>
                    </a>
                  </li>
                  <li>
                    <div class="dropdown-divider"></div>
                  </li>
                  <li>
                    <a class="dropdown-item"
                      href="logout"
                      onclick="return confirm('Are you sure you want to log out of your account?');">
                      <i class="bx bx-power-off me-2"></i>
                      <span class="align-middle">Log Out</span>
                    </a>
                  </li>
                </ul>
              </li>
            </ul>
          </div>
        </nav>

        <div class="content-wrapper">
          <div class="container-xxl flex-grow-1 container-p-y py-4">

            <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 pb-3 border-bottom gap-3">
              <div>
                <h2 class="fw-bold text-dark mb-1">Your Active Deposits</h2>
                <p class="text-muted small mb-0">Overview of your active portfolio allocations and 24-hour accrual progress.</p>
              </div>
              <div class="d-flex flex-wrap gap-3">
                <div class="px-4 py-2 bg-primary-subtle border border-primary-subtle rounded-3 text-center">
                  <span class="d-block text-uppercase text-primary font-mono fw-bold" style="font-size: 0.75rem;">Total Active Deposits</span>
                  <span class="fs-4 fw-extrabold text-primary">$<?php echo number_format($total_deposit, 2); ?></span>
                </div>
                <div class="px-4 py-2 bg-success-subtle border border-success-subtle rounded-3 text-center">
                  <span class="d-block text-uppercase text-success font-mono fw-bold" style="font-size: 0.75rem;">Total Profit Received</span>
                  <span class="fs-4 fw-extrabold text-success">$<?php echo number_format($total_profit_received, 2); ?></span>
                </div>
              </div>
            </div>

            <!-- 1. STARTER PLAN -->
            <div class="card border-0 shadow-sm rounded-4 overflow-hidden mb-4">
              <div class="card-header bg-light py-3 px-4 d-flex align-items-center justify-content-between border-bottom">
                <div class="d-flex align-items-center">
                  <div class="w-8 h-8 rounded-2 bg-primary-subtle text-primary d-flex align-items-center justify-content-center me-2">
                    <i class="bx bx-rocket fs-5"></i>
                  </div>
                  <h5 class="mb-0 fw-bold text-dark">Starter Plan</h5>
                </div>
                <span class="badge bg-primary-subtle text-primary fw-bold px-3 py-1.5 rounded-pill">2.0% Daily &middot; 6 Days</span>
              </div>

              <div class="card-body p-0">
                <div class="table-responsive">
                  <table class="table table-hover align-middle mb-0 text-center">
                    <thead class="bg-light text-muted uppercase font-mono" style="font-size: 0.75rem;">
                      <tr>
                        <th class="py-3">Plan Package</th>
                        <th class="py-3">Amount Deposited ($)</th>
                        <th class="py-3">Daily Rate</th>
                        <th class="py-3">Cycle Progress</th>
                        <th class="py-3">Total Profit Paid ($)</th>
                        <th class="py-3">Date Created</th>
                      </tr>
                    </thead>
                    <tbody>
                      <?php renderDepositTierRows($starterDeposits, 'Starter Plan', 'bg-primary', $planDefaults['Starter Plan']); ?>
                    </tbody>
                  </table>
                </div>
              </div>
            </div>

            <!-- 2. GROWTH PLAN -->
            <div class="card border-2 shadow-sm rounded-4 overflow-hidden mb-4" style="border-color: #3b82f6 !important;">
              <div class="card-header bg-primary text-white py-3 px-4 d-flex align-items-center justify-content-between">
                <div class="d-flex align-items-center">
                  <div class="w-8 h-8 rounded-2 bg-white text-primary d-flex align-items-center justify-content-center me-2">
                    <i class="bx bx-trending-up fs-5"></i>
                  </div>
                  <h5 class="mb-0 fw-bold text-white">Growth Plan</h5>
                </div>
                <span class="badge bg-warning text-dark fw-bold px-3 py-1.5 rounded-pill">3.5% Daily &middot; 12 Days</span>
              </div>

              <div class="card-body p-0">
                <div class="table-responsive">
                  <table class="table table-hover align-middle mb-0 text-center">
                    <thead class="bg-light text-muted uppercase font-mono" style="font-size: 0.75rem;">
                      <tr>
                        <th class="py-3">Plan Package</th>
                        <th class="py-3">Amount Deposited ($)</th>
                        <th class="py-3">Daily Rate</th>
                        <th class="py-3">Cycle Progress</th>
                        <th class="py-3">Total Profit Paid ($)</th>
                        <th class="py-3">Date Created</th>
                      </tr>
                    </thead>
                    <tbody>
                      <?php renderDepositTierRows($growthDeposits, 'Growth Plan', 'bg-primary', $planDefaults['Growth Plan']); ?>
                    </tbody>
                  </table>
                </div>
              </div>
            </div>

            <!-- 3. PREMIUM PLAN -->
            <div class="card border-0 shadow-sm rounded-4 overflow-hidden mb-4">
              <div class="card-header bg-dark text-white py-3 px-4 d-flex align-items-center justify-content-between">
                <div class="d-flex align-items-center">
                  <div class="w-8 h-8 rounded-2 bg-secondary text-white d-flex align-items-center justify-content-center me-2">
                    <i class="bx bx-diamond fs-5"></i>
                  </div>
                  <h5 class="mb-0 fw-bold text-white">Premium Plan</h5>
                </div>
                <span class="badge bg-warning text-dark fw-bold px-3 py-1.5 rounded-pill">5.0% Daily &middot; 20 Days</span>
              </div>

              <div class="card-body p-0">
                <div class="table-responsive">
                  <table class="table table-hover align-middle mb-0 text-center">
                    <thead class="bg-light text-muted uppercase font-mono" style="font-size: 0.75rem;">
                      <tr>
                        <th class="py-3">Plan Package</th>
                        <th class="py-3">Amount Deposited ($)</th>
                        <th class="py-3">Daily Rate</th>
                        <th class="py-3">Cycle Progress</th>
                        <th class="py-3">Total Profit Paid ($)</th>
                        <th class="py-3">Date Created</th>
                      </tr>
                    </thead>
                    <tbody>
                      <?php renderDepositTierRows($premiumDeposits, 'Premium Plan', 'bg-dark', $planDefaults['Premium Plan']); ?>
                    </tbody>
                  </table>
                </div>
              </div>
            </div>

          </div>

          <footer class="content-footer footer bg-footer-theme py-3 mt-4">
            <div class="container-xxl d-flex justify-content-center text-center">
              <div>
                &copy; <script>
                  document.write(new Date().getFullYear());
                </script>, <strong>Mapleaf Capital.</strong> All Rights Reserved.
              </div>
            </div>
          </footer>

          <div class="content-backdrop fade"></div>
        </div>
      </div>
    </div>

    <div class="layout-overlay layout-menu-toggle"></div>
  </div>

  <script src="../assets/vendor/libs/jquery/jquery.js"></script>
  <script src="../assets/vendor/libs/popper/popper.js"></script>
  <script src="../assets/vendor/js/bootstrap.js"></script>
  <script src="../assets/vendor/libs/perfect-scrollbar/perfect-scrollbar.js"></script>
  <script src="../assets/vendor/js/menu.js"></script>
  <script src="../assets/vendor/libs/apex-charts/apexcharts.js"></script>
  <script src="../assets/js/main.js"></script>
  <script src="../assets/js/dashboards-analytics.js"></script>
  <script async defer src="https://buttons.github.io/buttons.js"></script>
</body>

</html>