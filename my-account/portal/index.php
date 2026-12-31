<?php
ob_start();
session_start();

include('connect.php');

if (!isset($_SESSION['account_user']) || empty($_SESSION['account_user'])) {
  header("Location: ../../signin");
  exit;
}

$username = $_SESSION['account_user'];

// Fetch user profile
$userStmt = $conn->prepare("SELECT * FROM registration WHERE username = ? LIMIT 1");
$userStmt->bind_param("s", $username);
$userStmt->execute();
$row = $userStmt->get_result()->fetch_assoc() ?: [];
$userStmt->close();

// Total deposits + profits/earnings/ROI/principal returns (case-insensitive)
$inflowStmt = $conn->prepare("
  SELECT COALESCE(SUM(amount), 0) AS total_inflow
  FROM transactions
  WHERE username = ?
    AND LOWER(TRIM(type)) IN ('deposit', 'daily_profit', 'profit', 'roi', 'earning', 'principal_return')
");
$inflowStmt->bind_param("s", $username);
$inflowStmt->execute();
$inflowRow = $inflowStmt->get_result()->fetch_assoc();
$total_deposit = (float)($inflowRow['total_inflow'] ?? 0);
$inflowStmt->close();

// Total withdrawals
$withdrawStmt = $conn->prepare("
  SELECT COALESCE(SUM(amount), 0) AS total_withdraw
  FROM transactions
  WHERE username = ?
    AND LOWER(TRIM(type)) IN ('withdraw', 'withdrawal')
");
$withdrawStmt->bind_param("s", $username);
$withdrawStmt->execute();
$withdrawRow = $withdrawStmt->get_result()->fetch_assoc();
$total_withdraw = (float)($withdrawRow['total_withdraw'] ?? 0);
$withdrawStmt->close();

// Pending withdrawals count
$pwStmt = $conn->prepare("SELECT COUNT(*) AS pending_count FROM withdrawal WHERE username = ? AND status = 'Pending'");
$pwStmt->bind_param("s", $username);
$pwStmt->execute();
$pending_count = (int)($pwStmt->get_result()->fetch_assoc()['pending_count'] ?? 0);
$pwStmt->close();

// Pending deposits count
$pdStmt = $conn->prepare("SELECT COUNT(*) AS pending_count FROM deposit WHERE username = ? AND status = 'Pending'");
$pdStmt->bind_param("s", $username);
$pdStmt->execute();
$pending_counts = (int)($pdStmt->get_result()->fetch_assoc()['pending_count'] ?? 0);
$pdStmt->close();
?>

<!DOCTYPE html>

<!-- =========================================================
* Sneat - Bootstrap 5 HTML Admin Template - Pro | v1.0.0
==============================================================

* Product Page: https://themeselection.com/products/sneat-bootstrap-html-admin-template/
* Created by: ThemeSelection
* License: You must have a valid license purchased in order to legally use the theme for your project.
* Copyright ThemeSelection (https://themeselection.com)

=========================================================
 -->
<!-- beautify ignore:start -->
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

  <title>Dashboard | Mapleaf Capital.</title>

  <meta name="description" content="" />

  <!-- Favicon -->
  <link rel="icon" type="image/x-icon" href="./img/edited.png" />

  <!-- Fonts -->
  <link rel="preconnect" href="https://fonts.googleapis.com" />
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
  <link
    href="https://fonts.googleapis.com/css2?family=Public+Sans:ital,wght@0,300;0,400;0,500;0,600;0,700;1,300;1,400;1,500;1,600;1,700&display=swap"
    rel="stylesheet" />

  <!-- Icons. Uncomment required icon fonts -->
  <link rel="stylesheet" href="../assets/vendor/fonts/boxicons.css" />

  <!-- Core CSS -->
  <link rel="stylesheet" href="../assets/vendor/css/core.css" class="template-customizer-core-css" />
  <link rel="stylesheet" href="../assets/vendor/css/theme-default.css" class="template-customizer-theme-css" />
  <link rel="stylesheet" href="../assets/css/demo.css" />

  <!-- Vendors CSS -->
  <link rel="stylesheet" href="../assets/vendor/libs/perfect-scrollbar/perfect-scrollbar.css" />

  <link rel="stylesheet" href="../assets/vendor/libs/apex-charts/apex-charts.css" />

  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">


  <!-- Page CSS -->

  <!-- Helpers -->
  <script src="../assets/vendor/js/helpers.js"></script>

  <script src="../assets/js/config.js"></script>

  <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

</head>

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
          <!-- Dashboard -->
          <li class="menu-item mt-2">
            <a href="https://mapleafcapital.com/" class="menu-link">
              <i class="menu-icon tf-icons bx bx-home-circle"></i>
              <div data-i18n="Homepage">Home Page</div>
            </a>
          </li>
          <li class="menu-item active ">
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

          <li class="menu-item">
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
            <a
              href="customer-care"
              target="#"
              class="menu-link">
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
            <!-- Search -->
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
            <!-- /Search -->

            <ul class="navbar-nav flex-row align-items-center ms-auto">
              <!-- Place this tag where you want the button to render. -->

              <!-- User -->
              <li class="nav-item navbar-dropdown dropdown-user dropdown">
                <a class="nav-link dropdown-toggle hide-arrow" href="javascript:void(0);" data-bs-toggle="dropdown">
                  <div class="avatar avatar-online">
                    <img src="../../<?php echo htmlspecialchars($row['passport'], ENT_QUOTES, 'UTF-8'); ?>" alt="Profile Photo" class="rounded-circle" />
                  </div>
                </a>
                <ul class="dropdown-menu dropdown-menu-end">
                  <li>
                    <a class="dropdown-item" href="#">
                      <div class="d-flex">
                        <div class="flex-shrink-0 me-3">
                          <div class="avatar avatar-online">
                            <img src="../../<?php echo htmlspecialchars($row['passport'], ENT_QUOTES, 'UTF-8'); ?>" alt="Profile Photo" class="rounded-circle" />
                          </div>
                        </div>
                        <div class="flex-grow-1">
                          <span class="fw-semibold d-block"><?php echo $_SESSION['fullname']; ?></span>
                          <small class="text-muted"><?php echo $_SESSION['account_user']; ?></small>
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
              <!--/ User -->
            </ul>
          </div>
        </nav>

        <!-- / Navbar -->

        <!-- Content wrapper -->
        <div class="content-wrapper">
          <!-- Content -->
          <div class="container-xxl flex-grow-1 container-p-y">
            <h3>DASHBOARD</h3>
            <div class="card border-0 shadow-lg text-white mb-4" style="background-color: #0e9aa7; border-radius: 16px; overflow: hidden;">
              <div class="card-body p-4 sm:p-5">

                <!-- Welcome Heading -->
                <h3 class="fw-bold mb-3" style="color: #d1fae5; font-size: 1.50rem;">
                  <marquee behavior="" direction="" class="text-primary">Welcome To Mapleaf Capital, <?php echo $_SESSION['account_user']; ?> 👋</marquee>
                </h3>
                <big class="text-primary fw-bold">ACCOUNT ID :</big> <span><b> <?php echo $row['account_id'] ?></span></b><br><br>

                <!-- Subtext Intro -->
                <p class="fs-6 mb-4 text-white-50" style="color: #f1f5f9 !important;">
                  Get familiar with Mapleaf Capital, here are some ways to get started.
                </p>

                <!-- Bullet List -->
                <ul class="list-unstyled mb-4 space-y-2" style="line-height: 1.8;">
                  <li class="d-flex align-items-start mb-2">
                    <span class="me-2 text-warning fw-bold">•</span>
                    <span>Choose the package you want to invest from deposit page</span>
                  </li>
                  <li class="d-flex align-items-start mb-2">
                    <span class="me-2 text-warning fw-bold">•</span>
                    <span>Select the e-currency you are suitable with.</span>
                  </li>
                  <li class="d-flex align-items-start">
                    <span class="me-2 text-warning fw-bold">•</span>
                    <span>Your earnings will be started according to the intervals of packages.</span>
                  </li>
                </ul>

                <!-- Action Button -->
                <div>
                  <a href="deposit.php" class="btn btn-warning fw-bold px-4 py-2.5 rounded-pill text-dark shadow-sm hover-shadow" style="background-color: #ffc107; border: none;">
                    Deposit
                  </a>
                </div>

              </div>
            </div>

            <!-- Executive Financial Metrics Grid -->
            <!-- Executive Financial Metrics Grid -->
            <div class="row g-4 mb-5">

              <!-- 1. Account Balance Card -->
              <div class="col-12 col-sm-6 col-xl-3">
                <div class="card border-0 rounded-4 shadow-sm h-100 overflow-hidden relative transition-all duration-300 hover:-translate-y-1 hover:shadow-lg" style="background: linear-gradient(145deg, #ffffff 0%, #f8fafc 100%); border: 1px solid #e2e8f0 !important;">
                  <div class="card-body p-4 d-flex flex-column justify-content-between">

                    <div class="d-flex align-items-center justify-content-between mb-4">
                      <div class="d-flex align-items-center justify-content-center rounded-3 p-3 shadow-sm" style="background: linear-gradient(135deg, #3b82f6 0%, #1d4ed8 100%); width: 48px; height: 48px;">
                        <i class="bx bx-wallet-alt text-white fs-4"></i>
                      </div>
                      <span class="badge bg-primary-subtle text-primary border border-primary-subtle rounded-pill font-mono fw-bold px-3 py-1.5" style="font-size: 0.7rem;">
                        <i class="bx bx-check-shield me-1"></i>Liquid
                      </span>
                    </div>

                    <div>
                      <span class="d-block text-uppercase text-secondary fw-bold mb-1" style="font-size: 0.72rem; letter-spacing: 0.5px;">Account Balance</span>
                      <h3 class="fw-extrabold text-dark mb-2 text-truncate tracking-tight" style="font-size: 1.65rem;">
                        <?php echo '$' . number_format((float)($row['account_balance'] ?? 0), 2); ?>
                      </h3>
                      <div class="d-flex align-items-center text-success small font-mono fw-bold">
                        <i class="bx bx-trending-up me-1"></i>
                        <span>+2.4% <span class="text-muted fw-normal ms-1">this week</span></span>
                      </div>
                    </div>

                  </div>
                </div>
              </div>

              <!-- 2. Total Deposit & Profits Card -->
              <div class="col-12 col-sm-6 col-xl-3">
                <div class="card border-0 rounded-4 shadow-sm h-100 overflow-hidden relative transition-all duration-300 hover:-translate-y-1 hover:shadow-lg" style="background: linear-gradient(145deg, #ffffff 0%, #f8fafc 100%); border: 1px solid #e2e8f0 !important;">
                  <div class="card-body p-4 d-flex flex-column justify-content-between">

                    <div class="d-flex align-items-center justify-content-between mb-4">
                      <div class="d-flex align-items-center justify-content-center rounded-3 p-3 shadow-sm" style="background: linear-gradient(135deg, #10b981 0%, #047857 100%); width: 48px; height: 48px;">
                        <i class="bx bx-down-arrow-circle text-white fs-4"></i>
                      </div>
                      <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill font-mono fw-bold px-3 py-1.5" style="font-size: 0.7rem;">
                        Active Capital
                      </span>
                    </div>

                    <div>
                      <span class="d-block text-uppercase text-secondary fw-bold mb-1" style="font-size: 0.72rem; letter-spacing: 0.5px;">Total Deposit &amp; Profits</span>
                      <h3 class="fw-extrabold text-dark mb-2 text-truncate tracking-tight" style="font-size: 1.65rem;">
                        <?php echo '$' . number_format($total_deposit, 2); ?>
                      </h3>
                      <div class="d-flex align-items-center text-primary small font-mono fw-bold">
                        <i class="bx bx-shield-check me-1"></i>
                        <span class="text-muted fw-semibold">Deposits + Daily ROI</span>
                      </div>
                    </div>

                  </div>
                </div>
              </div>

              <!-- 3. Total Withdrawal Card -->
              <div class="col-12 col-sm-6 col-xl-3">
                <div class="card border-0 rounded-4 shadow-sm h-100 overflow-hidden relative transition-all duration-300 hover:-translate-y-1 hover:shadow-lg" style="background: linear-gradient(145deg, #ffffff 0%, #f8fafc 100%); border: 1px solid #e2e8f0 !important;">
                  <div class="card-body p-4 d-flex flex-column justify-content-between">

                    <div class="d-flex align-items-center justify-content-between mb-4">
                      <div class="d-flex align-items-center justify-content-center rounded-3 p-3 shadow-sm" style="background: linear-gradient(135deg, #6366f1 0%, #4338ca 100%); width: 48px; height: 48px;">
                        <i class="bx bx-up-arrow-circle text-white fs-4"></i>
                      </div>
                      <span class="badge bg-indigo-subtle text-indigo border border-indigo-subtle rounded-pill font-mono fw-bold px-3 py-1.5" style="font-size: 0.7rem; color: #4338ca; background-color: #e0e7ff;">
                        Cleared Payouts
                      </span>
                    </div>

                    <div>
                      <span class="d-block text-uppercase text-secondary fw-bold mb-1" style="font-size: 0.72rem; letter-spacing: 0.5px;">Total Withdrawal</span>
                      <h3 class="fw-extrabold text-dark mb-2 text-truncate tracking-tight" style="font-size: 1.65rem;">
                        <?php echo '$' . number_format($total_withdraw, 2); ?>
                      </h3>
                      <div class="d-flex align-items-center text-muted small font-mono fw-semibold">
                        <i class="bx bx-time-five me-1"></i>
                        <span>Instant Settlement Log</span>
                      </div>
                    </div>

                  </div>
                </div>
              </div>

              <!-- 4. Pending Withdrawals Card -->
              <div class="col-12 col-sm-6 col-xl-3">
                <div class="card border-0 rounded-4 shadow-sm h-100 overflow-hidden relative transition-all duration-300 hover:-translate-y-1 hover:shadow-lg" style="background: linear-gradient(145deg, #ffffff 0%, #fffbeb 100%); border: 1px solid #fde68a !important;">
                  <div class="card-body p-4 d-flex flex-column justify-content-between">

                    <div class="d-flex align-items-center justify-content-between mb-4">
                      <div class="d-flex align-items-center justify-content-center rounded-3 shadow-sm" style="background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%); width: 48px; height: 48px;">
                        <svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="text-white">
                          <circle cx="12" cy="12" r="10"></circle>
                          <polyline points="12 6 12 12 16 14"></polyline>
                        </svg>
                      </div>
                      <span class="badge bg-warning-subtle text-warning border border-warning-subtle rounded-pill font-mono fw-bold px-3 py-1.5" style="font-size: 0.7rem;">
                        Processing
                      </span>
                    </div>

                    <div>
                      <span class="d-block text-uppercase text-secondary fw-bold mb-1" style="font-size: 0.72rem; letter-spacing: 0.5px;">Pending Withdrawals</span>
                      <h3 class="fw-extrabold text-warning mb-2 text-truncate tracking-tight" style="font-size: 1.65rem;">
                        <?php echo htmlspecialchars((string)$pending_count, ENT_QUOTES, 'UTF-8'); ?>
                      </h3>
                      <div class="d-flex align-items-center text-warning small font-mono fw-bold">
                        <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" class="me-1 animate-spin">
                          <path d="M21.5 2v6h-6"></path>
                          <path d="M21.34 15.57a10 10 0 1 1-.57-8.38l5.67-5.67"></path>
                        </svg>
                        <span>Awaiting Admin Signoff</span>
                      </div>
                    </div>

                  </div>
                </div>
              </div>

              <!-- 5. Pending Deposits Card -->
              <div class="col-12 col-sm-6 col-xl-3">
                <div class="card border-0 rounded-4 shadow-sm h-100 overflow-hidden relative transition-all duration-300 hover:-translate-y-1 hover:shadow-lg" style="background: linear-gradient(145deg, #ffffff 0%, #fffbeb 100%); border: 1px solid #fde68a !important;">
                  <div class="card-body p-4 d-flex flex-column justify-content-between">

                    <div class="d-flex align-items-center justify-content-between mb-4">
                      <div class="d-flex align-items-center justify-content-center rounded-3 shadow-sm" style="background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%); width: 48px; height: 48px;">
                        <svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="text-white">
                          <path d="M20 12V8H6a2 2 0 0 1-2-2c0-1.1.9-2 2-2h12v4"></path>
                          <path d="M4 6v12c0 1.1.9 2 2 2h14v-4"></path>
                          <path d="M18 12a2 2 0 0 0-2 2c0 1.1.9 2 2 2h4v-4h-4z"></path>
                        </svg>
                      </div>
                      <span class="badge bg-warning-subtle text-warning border border-warning-subtle rounded-pill font-mono fw-bold px-3 py-1.5" style="font-size: 0.7rem;">
                        Processing
                      </span>
                    </div>

                    <div>
                      <span class="d-block text-uppercase text-secondary fw-bold mb-1" style="font-size: 0.72rem; letter-spacing: 0.5px;">Pending Deposits</span>
                      <h3 class="fw-extrabold text-warning mb-2 text-truncate tracking-tight" style="font-size: 1.65rem;">
                        <?php echo htmlspecialchars((string)$pending_counts, ENT_QUOTES, 'UTF-8'); ?>
                      </h3>
                      <div class="d-flex align-items-center text-warning small font-mono fw-bold">
                        <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" class="me-1 animate-spin">
                          <path d="M21.5 2v6h-6"></path>
                          <path d="M21.34 15.57a10 10 0 1 1-.57-8.38l5.67-5.67"></path>
                        </svg>
                        <span>Awaiting Admin Signoff</span>
                      </div>
                    </div>

                  </div>
                </div>
              </div>

            </div>

            <div class="row">
              <!-- Order Statistics -->
              <div class="col-md-6 col-lg-4 col-xl-4 order-0 mb-4">

              </div>

              <!-- Live Currency Rates & Crypto Converter Section -->
              <section class="exchange-table-wrap py-5 bg-light">
                <div class="container">
                  <div class="row g-4 align-items-stretch">

                    <!-- 1. Live Currency Rates -->
                    <div class="col-lg-6 d-flex">
                      <div class="card border-0 shadow-sm rounded-4 overflow-hidden w-100 bg-white" style="border: 1px solid #e2e8f0 !important;">

                        <!-- Executive Card Header -->
                        <div class="card-header bg-dark text-white py-3.5 px-4 d-flex align-items-center justify-content-between">
                          <div class="d-flex align-items-center">
                            <div class="rounded-3 bg-primary text-white d-flex align-items-center justify-content-center me-3 shadow-sm" style="width: 40px; height: 40px;">
                              <!-- Coin/Trend SVG Icon -->
                              <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <circle cx="8" cy="8" r="6"></circle>
                                <path d="M18 8a6 6 0 0 1-6 6"></path>
                                <path d="M22 12a6 6 0 0 1-6 6"></path>
                              </svg>
                            </div>
                            <div>
                              <h5 class="mb-0 fw-extrabold text-white fs-6">Live Currency Rates</h5>
                              <span class="text-muted small" style="font-size: 0.72rem;">Real-time market valuation and asset price tracking</span>
                            </div>
                          </div>
                          <span class="badge bg-primary-subtle text-primary border border-primary-subtle font-mono fw-bold px-3 py-1.5 rounded-pill" style="font-size: 0.7rem;">
                            Live Feeds
                          </span>
                        </div>

                        <!-- Widget Body Container -->
                        <div class="card-body p-3 d-flex flex-column justify-content-center bg-dark rounded-bottom-4">
                          <script defer src="https://www.livecoinwatch.com/static/lcw-widget.js"></script>
                          <div class="livecoinwatch-widget-3 w-100 rounded-3 overflow-hidden"
                            lcw-base="USD"
                            lcw-d-head="true"
                            lcw-d-name="true"
                            lcw-d-code="true"
                            lcw-d-icon="true"
                            lcw-color-tx="#ffffff"
                            lcw-color-bg="#1f2434"
                            lcw-border-w="0">
                          </div>
                        </div>

                      </div>
                    </div>

                    <!-- 2. Crypto Currency Converter -->
                    <div class="col-lg-6 d-flex">
                      <div class="card border-0 shadow-sm rounded-4 overflow-hidden w-100 bg-white" style="border: 1px solid #e2e8f0 !important;">

                        <!-- Executive Card Header -->
                        <div class="card-header bg-dark text-white py-3.5 px-4 d-flex align-items-center justify-content-between">
                          <div class="d-flex align-items-center">
                            <div class="rounded-3 bg-success text-white d-flex align-items-center justify-content-center me-3 shadow-sm" style="width: 40px; height: 40px;">
                              <!-- Repeat / Exchange SVG Icon -->
                              <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <polyline points="17 1 21 5 17 9"></polyline>
                                <path d="M3 11V9a4 4 0 0 1 4-4h14"></path>
                                <polyline points="7 23 3 19 7 15"></polyline>
                                <path d="M21 13v2a4 4 0 0 1-4 4H3"></path>
                              </svg>
                            </div>
                            <div>
                              <h5 class="mb-0 fw-extrabold text-white fs-6">Crypto Currency Converter</h5>
                              <span class="text-muted small" style="font-size: 0.72rem;">Instant crypto-to-fiat exchange rate calculation</span>
                            </div>
                          </div>
                          <span class="badge bg-success-subtle text-success border border-success-subtle font-mono fw-bold px-3 py-1.5 rounded-pill" style="font-size: 0.7rem;">
                            Calculator
                          </span>
                        </div>

                        <!-- Widget Body Container -->
                        <div class="card-body p-0 d-flex flex-column justify-content-between bg-dark rounded-bottom-4" style="min-height: 350px;">
                          <div style="height: 326px; width: 100%; overflow: hidden;">
                            <iframe src="https://widget.coinlib.io/widget?type=converter&theme=dark&from=BTC&to=USD"
                              width="100%"
                              height="326px"
                              scrolling="no"
                              marginwidth="0"
                              marginheight="0"
                              frameborder="0"
                              border="0"
                              style="border: 0; margin: 0; padding: 0; width: 100%;">
                            </iframe>
                          </div>
                          <div class="px-3 py-1 text-end" style="background-color: #1B2030; font-size: 11px; font-family: Verdana, sans-serif;">
                            <a href="https://coinlib.io/converter/btc/usd" target="_blank" rel="nofollow" class="text-white-50 text-decoration-none fw-semibold">
                              Powered by Coinlib
                            </a>
                          </div>
                        </div>

                      </div>
                    </div>

                  </div>
                </div>
              </section>





            </div>
          </div>
          <!-- / Content -->
          <br>
          <div class=" container col-md-12 col-lg-12">
            <div class="card border-0 shadow-sm rounded-4 overflow-hidden border h-100" style="background: #ffffff; border-color: #e2e8f0 !important;">

              <!-- Card Header -->
              <div class="card-header bg-dark text-white py-3 px-4 d-flex align-items-center justify-content-between">
                <div class="d-flex align-items-center">
                  <div class="w-8 h-8 rounded-2 bg-primary text-white d-flex align-items-center justify-content-center me-2">
                    <i class="bx bx-history fs-5"></i>
                  </div>
                  <h5 class="mb-0 fw-bold text-white d-flex align-items-center">
                    Transactions
                    <img src="../assets/img/bell red.gif" alt="bell-img" style="width: 32px; height: 32px; object-fit: contain;" class="ms-2">
                  </h5>
                </div>
                <span class="badge bg-secondary font-mono">Top 5 Most Recent</span>
              </div>

              <!-- Card Body -->
              <div class="card-body p-4 d-flex flex-column">
                <div class="list-group list-group-flush flex-grow-1">
                  <?php
                  $account_id_clean = mysqli_real_escape_string($conn, $row['account_id']);

                  $query_t = "SELECT * FROM transactions
                    WHERE account_id = '{$account_id_clean}'
                    ORDER BY id DESC
                    LIMIT 5";

                  $result_t = mysqli_query($conn, $query_t);

                  if ($result_t && mysqli_num_rows($result_t) > 0) {
                    while ($row_t = mysqli_fetch_assoc($result_t)) {

                      $tx_type = strtolower(trim($row_t['type'] ?? ''));

                      $is_profit           = in_array($tx_type, ['daily_profit', 'profit', 'roi'], true);
                      $is_deposit          = in_array($tx_type, ['deposit', 'principal_return'], true);
                      $is_deposit_reversal = $tx_type === 'deposit_reversal';

                      if ($is_profit) {
                        $type_badge       = "<span class='badge rounded-pill fw-bold px-2 py-1 text-uppercase' style='font-size:0.65rem; background-color:#d1fae5; color:#047857;'>Profit</span>";
                        $amount_prefix    = '+';
                        $amount_color     = '#198754';
                        $icon_bg_color    = 'background-color:#d1fae5; color:#047857;';
                        $transaction_icon = 'bx-trending-up';
                      } elseif ($is_deposit) {
                        $badge_label      = $tx_type === 'principal_return' ? 'Principal' : 'Deposit';
                        $type_badge       = "<span class='badge rounded-pill fw-bold px-2 py-1 text-uppercase' style='font-size:0.65rem; background-color:#d1fae5; color:#047857;'>" . htmlspecialchars($badge_label, ENT_QUOTES, 'UTF-8') . "</span>";
                        $amount_prefix    = '+';
                        $amount_color     = '#198754';
                        $icon_bg_color    = 'background-color:#d1fae5; color:#047857;';
                        $transaction_icon = 'bx-down-arrow-alt';
                      } elseif ($is_deposit_reversal) {
                        $type_badge       = "<span class='badge rounded-pill fw-bold px-2 py-1 text-uppercase' style='font-size:0.65rem; background-color:#fef3c7; color:#b45309;'>Reversal</span>";
                        $amount_prefix    = '-';
                        $amount_color     = '#b45309';
                        $icon_bg_color    = 'background-color:#fef3c7; color:#b45309;';
                        $transaction_icon = 'bx-undo';
                      } else {
                        $type_badge       = "<span class='badge rounded-pill fw-bold px-2 py-1 text-uppercase' style='font-size:0.65rem; background-color:#fee2e2; color:#dc2626;'>Withdraw</span>";
                        $amount_prefix    = '-';
                        $amount_color     = '#dc2626';
                        $icon_bg_color    = 'background-color:#fee2e2; color:#dc2626;';
                        $transaction_icon = 'bx-up-arrow-alt';
                      }

                      // Safely format transaction details in uppercase
                      $currency    = htmlspecialchars(strtoupper(trim($row_t['currency'] ?? 'USD')), ENT_QUOTES, 'UTF-8');
                      $description = htmlspecialchars($row_t['description'] ?? '', ENT_QUOTES, 'UTF-8');
                      $amount      = number_format(abs((float)($row_t['amount'] ?? 0)), 2);

                      $timestamp = !empty($row_t['created_at'])
                        ? strtotime($row_t['created_at'])
                        : false;

                      $formatted_date = $timestamp
                        ? date('M d, Y h:i A', $timestamp)
                        : 'Date unavailable';

                      echo '
                <div class="py-3 border-bottom d-flex align-items-center justify-content-between">

                    <div class="d-flex align-items-start me-3">

                        <!-- Transaction Icon -->
                        <div class="rounded-circle d-flex align-items-center justify-content-center flex-shrink-0 me-3 mt-1 shadow-sm"
                             style="width:40px; height:40px; ' . $icon_bg_color . '">
                            <i class="bx ' . $transaction_icon . ' fs-4"></i>
                        </div>

                        <!-- Transaction Details -->
                        <div>
                            <div class="d-flex align-items-center gap-2 mb-1">
                                ' . $type_badge . '
                                <span class="fw-bold text-dark small">' . $currency . '</span>
                            </div>

                            <p class="mb-0 text-muted small text-truncate"
                               style="max-width:240px;">' . $description . '</p>
                        </div>

                    </div>

                    <!-- Amount and Date -->
                    <div class="text-end flex-shrink-0">
                        <h6 class="mb-1 fw-bold font-mono"
                            style="color:' . $amount_color . ';">
                            ' . $amount_prefix . '$' . $amount . '
                        </h6>

                        <span class="text-muted font-mono small"
                              style="font-size:0.72rem;">' . $formatted_date . '</span>
                    </div>

                </div>';
                    }
                  } else {
                    echo '
            <div class="text-center py-4 text-muted">
                <i class="bx bx-info-circle fs-3 mb-2 text-secondary"></i>
                <p class="small mb-0">No recent transactions available.</p>
            </div>';
                  }
                  ?>
                </div>

                <!-- View All Link -->
                <div class="pt-3 mt-2 text-center">
                  <a href="transactions_history" class="btn btn-outline-dark btn-sm rounded-pill px-4 fw-semibold d-inline-flex align-items-center gap-1">
                    <span>View All Transactions</span>
                    <i class="bx bx-right-arrow-alt fs-5"></i>
                  </a>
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

          <!-- / Footer -->

          <script>
            const ctx = document.getElementById('incomeExpenseChart').getContext('2d');
            const incomeExpenseChart = new Chart(ctx, {
              type: 'pie',
              data: {
                labels: ['Income', 'Expenses'],
                datasets: [{
                  label: 'Amount in USD',
                  data: [750, 500], // You can dynamically set these values
                  backgroundColor: ['#28a745', '#dc3545'],
                  borderColor: ['#fff', '#fff'],
                  borderWidth: 2
                }]
              },
              options: {
                responsive: true,
                plugins: {
                  legend: {
                    position: 'bottom'
                  },
                  tooltip: {
                    callbacks: {
                      label: function(context) {
                        const label = context.label || '';
                        const value = context.parsed || 0;
                        return `${label}: $${value.toLocaleString()}`;
                      }
                    }
                  }
                }
              }
            });
          </script>

          <div class="content-backdrop fade"></div>
        </div>
        <!-- Content wrapper -->
      </div>
      <!-- / Layout page -->
    </div>

    <!-- Overlay -->
    <div class="layout-overlay layout-menu-toggle"></div>
  </div>
  <!-- / Layout wrapper -->

  <!-- Core JS -->
  <!-- build:js assets/vendor/js/core.js -->
  <script src="../assets/vendor/libs/jquery/jquery.js"></script>
  <script src="../assets/vendor/libs/popper/popper.js"></script>
  <script src="../assets/vendor/js/bootstrap.js"></script>
  <script src="../assets/vendor/libs/perfect-scrollbar/perfect-scrollbar.js"></script>

  <script src="../assets/vendor/js/menu.js"></script>
  <!-- endbuild -->

  <!-- Vendors JS -->
  <script src="../assets/vendor/libs/apex-charts/apexcharts.js"></script>

  <!-- Main JS -->
  <script src="../assets/js/main.js"></script>

  <!-- Page JS -->
  <script src="../assets/js/dashboards-analytics.js"></script>

  <!-- Place this tag in your head or just before your close body tag. -->
  <script async defer src="https://buttons.github.io/buttons.js"></script>
</body>

</html>