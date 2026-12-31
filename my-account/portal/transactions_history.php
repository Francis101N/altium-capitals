<?php
ob_start();
session_start();

include('connect.php');

if (!isset($_SESSION['account_user']) || empty($_SESSION['account_user'])) {
  header("Location: ../../account/index?error=session_expired");
  exit;
}

$username = $_SESSION['account_user'] ?? ''; // logged-in user

$userStmt = $conn->prepare("SELECT * FROM registration WHERE username = ? LIMIT 1");
$userStmt->bind_param("s", $username);
$userStmt->execute();
$userRow = $userStmt->get_result()->fetch_assoc() ?: [];
$userStmt->close();

// Default filters
$from     = $_GET['from'] ?? '';
$to       = $_GET['to'] ?? '';
$currency = $_GET['currency'] ?? 'All eCurrencies';

// Base query
$query = "SELECT type, currency, amount, description, created_at
          FROM transactions
          WHERE username = ?";

// Apply date filter
$params = [$username];
$types  = "s";

if (!empty($from)) {
  $query .= " AND created_at >= ?";
  $params[] = $from . " 00:00:00";
  $types .= "s";
}
if (!empty($to)) {
  $query .= " AND created_at <= ?";
  $params[] = $to . " 23:59:59";
  $types .= "s";
}

// Apply currency filter (case-insensitive to match legacy rows)
if ($currency && $currency !== 'All eCurrencies') {
  $query .= " AND UPPER(TRIM(currency)) = UPPER(TRIM(?))";
  $params[] = $currency;
  $types .= "s";
}

$query .= " ORDER BY id DESC";

// Prepare statement
$stmt = $conn->prepare($query);
$stmt->bind_param($types, ...$params);
$stmt->execute();
$result = $stmt->get_result();

$cumulativeTotal = 0.0;
$passportPath    = htmlspecialchars($userRow['passport'] ?? '', ENT_QUOTES, 'UTF-8');
$fullnameSafe    = htmlspecialchars($_SESSION['fullname'] ?? ($userRow['fullname'] ?? $username), ENT_QUOTES, 'UTF-8');
$usernameSafe    = htmlspecialchars($username, ENT_QUOTES, 'UTF-8');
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
  <meta
    name="viewport"
    content="width=device-width, initial-scale=1.0, user-scalable=no, minimum-scale=1.0, maximum-scale=1.0" />

  <title>Transactions History | Mapleaf Capital.</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">

  <meta name="description" content="" />

  <!-- Favicon -->
  <link rel="icon" type="image/x-icon" href="./img/trust-icon.png" />

  <!-- Fonts -->
  <link rel="preconnect" href="https://fonts.googleapis.com" />
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
  <link
    href="https://fonts.googleapis.com/css2?family=Public+Sans:ital,wght@0,300;0,400;0,500;0,600;0,700;1,300;1,400;1,500;1,600;1,700&display=swap"
    rel="stylesheet" />

  <!-- Icons -->
  <link rel="stylesheet" href="../assets/vendor/fonts/boxicons.css" />

  <!-- Core CSS -->
  <link rel="stylesheet" href="../assets/vendor/css/core.css" class="template-customizer-core-css" />
  <link rel="stylesheet" href="../assets/vendor/css/theme-default.css" class="template-customizer-theme-css" />
  <link rel="stylesheet" href="../assets/css/demo.css" />

  <!-- Vendors CSS -->
  <link rel="stylesheet" href="../assets/vendor/libs/perfect-scrollbar/perfect-scrollbar.css" />
  <link rel="stylesheet" href="../assets/vendor/libs/apex-charts/apex-charts.css" />
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

  <!-- Helpers -->
  <script src="../assets/vendor/js/helpers.js"></script>
  <script src="../assets/js/config.js"></script>
</head>
<style>
  body {
    background-color: #f8fafc;
    font-family: 'Poppins', sans-serif;
    color: #333;
  }

  .card-custom {
    background: #fff;
    border-radius: 15px;
    box-shadow: 0 3px 10px rgba(0, 0, 0, 0.1);
    padding: 20px;
    margin-top: 30px;
  }

  .section-header {
    display: flex;
    align-items: center;
    gap: 10px;
    border-bottom: 2px solid #2e95c4;
    padding-bottom: 10px;
    margin-bottom: 20px;
  }

  .section-header i {
    font-size: 1.7rem;
    color: #2e95c4;
  }

  .filter-bar label {
    font-weight: 500;
  }

  .table th {
    background-color: #2e95c4;
    color: #fff;
  }

  .no-transactions {
    color: #666;
    font-style: italic;
  }

  @media (max-width: 768px) {
    .filter-bar .col-md-3 {
      margin-bottom: 10px;
    }
  }
</style>

<body>
  <!-- Layout wrapper -->
  <div class="layout-wrapper layout-content-navbar">
    <div class="layout-container">
      <!-- Menu -->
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
          <li class="menu-item">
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

          <!-- HISTORIES -->
          <li class="menu-header small text-uppercase"><span class="menu-header-text">HISTORIES</span></li>

          <li class="menu-item active">
            <a href="transactions_history" class="menu-link">
              <i class="menu-icon tf-icons bx bx-list-check"></i>
              <div data-i18n="Basic">Transactions History</div>
            </a>
          </li>

          <!-- information -->
          <li class="menu-header small text-uppercase"><span class="menu-header-text">INFORMATION</span></li>

          <li class="menu-item">
            <a href="referrals" class="menu-link">
              <i class="menu-icon tf-icons bx bx-id-card"></i>
              <div data-i18n="Basic">Referrals</div>
            </a>
          </li>

          <!-- Misc -->
          <li class="menu-header small text-uppercase"><span class="menu-header-text">Misc</span></li>
          <li class="menu-item">
            <a href="customer-care" target="#" class="menu-link">
              <i class="menu-icon tf-icons bx bx-support"></i>
              <div data-i18n="Support">Customer Care</div>
            </a>
          </li>
        </ul>
      </aside>
      <!-- / Menu -->

      <!-- Layout container -->
      <div class="layout-page">
        <!-- Navbar -->
        <nav
          class="layout-navbar container-xxl navbar navbar-expand-xl navbar-detached align-items-center bg-navbar-theme"
          id="layout-navbar">
          <div class="layout-menu-toggle navbar-nav align-items-xl-center me-3 me-xl-0 d-xl-none">
            <a class="nav-item nav-link px-0 me-xl-4" href="javascript:void(0)">
              <i class="bx bx-menu bx-sm"></i>
            </a>
          </div>

          <div class="navbar-nav-right d-flex align-items-center" id="navbar-collapse">
            <div class="navbar-nav align-items-center">
              <div class="nav-item d-flex align-items-center">
                <i class="bx bx-search fs-4 lh-0"></i>
                <input
                  type="text"
                  class="form-control border-0 shadow-none"
                  placeholder="Search..."
                  aria-label="Search..." />
              </div>
            </div>

            <ul class="navbar-nav flex-row align-items-center ms-auto">
              <li class="nav-item navbar-dropdown dropdown-user dropdown">
                <a class="nav-link dropdown-toggle hide-arrow" href="javascript:void(0);" data-bs-toggle="dropdown">
                  <div class="avatar avatar-online">
                    <img src="../../<?php echo $passportPath; ?>" alt class="rounded-circle" />
                  </div>
                </a>
                <ul class="dropdown-menu dropdown-menu-end">
                  <li>
                    <a class="dropdown-item" href="#">
                      <div class="d-flex">
                        <div class="flex-shrink-0 me-3">
                          <div class="avatar avatar-online">
                            <img src="../../<?php echo $passportPath; ?>" alt class="rounded-circle" />
                          </div>
                        </div>
                        <div class="flex-grow-1">
                          <span class="fw-semibold d-block"><?php echo $fullnameSafe; ?></span>
                          <small class="text-muted"><?php echo $usernameSafe; ?></small>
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
        <!-- / Navbar -->

        <!-- Content wrapper -->
        <div class="content-wrapper">
          <div class="container py-4">

            <!-- Main Card Wrapper -->
            <div class="card border-0 shadow-sm rounded-4 overflow-hidden border" style="background: #ffffff; border-color: #e2e8f0 !important;">

              <!-- Card Header -->
              <div class="card-header bg-dark text-white py-3 px-4 d-flex align-items-center justify-content-between">
                <div class="d-flex align-items-center">
                  <div class="w-8 h-8 rounded-2 bg-secondary text-white d-flex align-items-center justify-content-center me-2">
                    <i class="bx bx-credit-card fs-5"></i>
                  </div>
                  <h5 class="mb-0 fw-bold text-white">Earnings / Deposit History</h5>
                </div>
                <span class="badge bg-primary-subtle text-primary font-mono fw-bold px-3 py-1.5 rounded-pill">Statement Log</span>
              </div>

              <div class="card-body p-4">
                <!-- Filter Form -->
                <form method="GET" class="row g-3 mb-4 p-3 bg-light rounded-3 border">

                  <!-- From Date -->
                  <div class="col-md-3 col-6">
                    <label for="fromDate" class="form-label fw-bold text-secondary small uppercase tracking-wider">From</label>
                    <input type="date" id="fromDate" name="from" class="form-control fw-semibold" value="<?= htmlspecialchars($from, ENT_QUOTES, 'UTF-8') ?>">
                  </div>

                  <!-- To Date -->
                  <div class="col-md-3 col-6">
                    <label for="toDate" class="form-label fw-bold text-secondary small uppercase tracking-wider">To</label>
                    <input type="date" id="toDate" name="to" class="form-control fw-semibold" value="<?= htmlspecialchars($to, ENT_QUOTES, 'UTF-8') ?>">
                  </div>

                  <!-- Currency Selector -->
                  <div class="col-md-3 col-6">
                    <label for="currency" class="form-label fw-bold text-secondary small uppercase tracking-wider">Currency</label>
                    <select id="currency" name="currency" class="form-select fw-semibold text-dark font-mono">
                      <?php
                      $currencyOptions = [
                        'All eCurrencies' => 'All eCurrencies',
                        'USD'             => 'USD',
                        'Bitcoin'         => 'Bitcoin (BTC)',
                        'Ethereum'        => 'Ethereum (ETH)',
                        'USDT (TRC20)'    => 'USDT (TRC20)',
                        'USDC (ERC20)'    => 'USDC (ERC20)',
                        'USDT (ERC20)'    => 'USDT (ERC20)',
                        'Tron'            => 'Tron (TRX)',
                      ];
                      foreach ($currencyOptions as $val => $label):
                        $selected = strcasecmp(trim($currency), $val) === 0 ? 'selected' : '';
                      ?>
                        <option value="<?= htmlspecialchars($val, ENT_QUOTES, 'UTF-8') ?>" <?= $selected ?>>
                          <?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?>
                        </option>
                      <?php endforeach; ?>
                    </select>
                  </div>

                  <!-- Submit Button -->
                  <div class="col-md-3 col-6 d-flex align-items-end">
                    <button type="submit" class="btn btn-primary w-100 fw-bold py-2 shadow-sm d-flex align-items-center justify-content-center" style="background-color: #3b82f6; border: none;">
                      <i class="bx bx-filter me-1 fs-5"></i> Filter Results
                    </button>
                  </div>

                </form>

                <!-- Transactions Table -->
                <div class="table-responsive rounded-3 border">
                  <table class="table table-hover align-middle text-center mb-0">
                    <thead class="bg-light text-muted uppercase font-mono" style="font-size: 0.75rem;">
                      <tr>
                        <th class="py-3">Type</th>
                        <th class="py-3">Currency</th>
                        <th class="py-3">Amount ($)</th>
                        <th class="py-3">Description</th>
                        <th class="py-3">Date</th>
                      </tr>
                    </thead>
                    <tbody>
                      <?php if (isset($result) && $result->num_rows > 0): ?>
                        <?php while ($tx = $result->fetch_assoc()):
                          $txType      = strtolower(trim($tx['type'] ?? ''));
                          $rawAmount   = abs((float)($tx['amount'] ?? 0));
                          $currencyStr = htmlspecialchars(strtoupper(trim($tx['currency'] ?? 'USD')), ENT_QUOTES, 'UTF-8');
                          $descStr     = htmlspecialchars($tx['description'] ?? '', ENT_QUOTES, 'UTF-8');

                          $cumulativeTotal += $rawAmount;

                          if (in_array($txType, ['daily_profit', 'profit', 'roi', 'earning'], true)) {
                            $badgeLabel   = 'Profit';
                            $badgeStyle   = 'background-color:#d1fae5; color:#047857;';
                            $amountPrefix = '+';
                            $amountColor  = '#198754';
                          } elseif ($txType === 'principal_return') {
                            $badgeLabel   = 'Principal';
                            $badgeStyle   = 'background-color:#d1fae5; color:#047857;';
                            $amountPrefix = '+';
                            $amountColor  = '#198754';
                          } elseif ($txType === 'deposit') {
                            $badgeLabel   = 'Deposit';
                            $badgeStyle   = 'background-color:#d1fae5; color:#047857;';
                            $amountPrefix = '+';
                            $amountColor  = '#198754';
                          } elseif ($txType === 'deposit_reversal') {
                            $badgeLabel   = 'Reversal';
                            $badgeStyle   = 'background-color:#fef3c7; color:#b45309;';
                            $amountPrefix = '-';
                            $amountColor  = '#b45309';
                          } else {
                            $badgeLabel   = 'Withdraw';
                            $badgeStyle   = 'background-color:#fee2e2; color:#dc2626;';
                            $amountPrefix = '-';
                            $amountColor  = '#dc2626';
                          }

                          $ts = !empty($tx['created_at']) ? strtotime($tx['created_at']) : false;
                          $dateStr = $ts ? date('d M Y, H:i', $ts) : 'Date unavailable';
                        ?>
                          <tr>
                            <td>
                              <span class="badge rounded-pill fw-bold px-3 py-1.5 text-uppercase" style="<?= $badgeStyle ?>">
                                <?= htmlspecialchars($badgeLabel, ENT_QUOTES, 'UTF-8') ?>
                              </span>
                            </td>
                            <td class="fw-bold text-dark font-mono"><?= $currencyStr ?></td>
                            <td class="fw-bold font-mono" style="color: <?= $amountColor ?>;">
                              <?= $amountPrefix ?>$<?= number_format($rawAmount, 2) ?>
                            </td>
                            <td class="small text-muted"><?= $descStr ?></td>
                            <td class="small font-mono text-secondary"><?= $dateStr ?></td>
                          </tr>
                        <?php endwhile; ?>
                      <?php else: ?>
                        <tr>
                          <td colspan="5" class="py-4 text-muted">
                            <i class="bx bx-info-circle me-1"></i> No transaction history found matching your query criteria.
                          </td>
                        </tr>
                      <?php endif; ?>
                    </tbody>
                  </table>
                </div>

                <!-- Filtered Cumulative Total Box -->
                <div class="d-flex justify-content-end mt-4">
                  <div class="px-4 py-3 bg-light rounded-3 border text-end">
                    <span class="d-block text-uppercase text-muted fw-bold small" style="font-size: 0.75rem;">Filtered Cumulative Total</span>
                    <span class="fs-4 fw-extrabold text-primary">
                      $<?= number_format($cumulativeTotal, 2) ?>
                    </span>
                  </div>
                </div>

              </div>
            </div>

          </div>
        </div>

        <!-- Footer -->
        <br><br>
        <footer class="content-footer footer bg-footer-theme">
          <div class="container-xxl py-2 d-flex justify-content-center text-center">
            <div>
              &copy;
              <script>
                document.write(new Date().getFullYear());
              </script>
              , <strong>Mapleaf Capital.</strong>
            </div>
          </div><br>
        </footer>

        <div class="content-backdrop fade"></div>
      </div>
    </div>

    <div class="layout-overlay layout-menu-toggle"></div>
  </div>

  <!-- Core JS -->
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