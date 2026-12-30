<?php
session_start();
require('connect.php');
require_once('fns.php');

if (!isset($_SESSION['admin_user'])) {
    header("Location: index");
    exit;
}

$id = isset($_GET['id']) ? intval($_GET['id']) : 0;
if ($id <= 0) {
    die("<div class='alert alert-danger text-center mt-5'>Invalid deposit ID.</div>");
}

$stmt = $conn->prepare("SELECT * FROM deposit WHERE id = ? LIMIT 1");
if (!$stmt) {
    die("<div class='alert alert-danger text-center mt-5'>Database error.</div>");
}
$stmt->bind_param("i", $id);
$stmt->execute();
$result = $stmt->get_result();
$deposit = $result->fetch_assoc();
$stmt->close();

if (!$deposit) {
    die("<div class='alert alert-danger text-center mt-5'>Deposit not found.</div>");
}

$planDefaults = [
    'Starter Plan' => ['rate' => 0.020, 'days' => 6],
    'Growth Plan'  => ['rate' => 0.035, 'days' => 12],
    'Premium Plan' => ['rate' => 0.050, 'days' => 20],
];

$packageName = (string)($deposit['package'] ?? '');
$dailyRate   = (float)($deposit['daily_rate'] ?? 0);
if ($dailyRate <= 0 && isset($planDefaults[$packageName])) {
    $dailyRate = $planDefaults[$packageName]['rate'];
}

$durationDays = (int)($deposit['duration_days'] ?? 0);
if ($durationDays <= 0 && isset($planDefaults[$packageName])) {
    $durationDays = $planDefaults[$packageName]['days'];
}

$daysPaid     = (int)($deposit['days_paid'] ?? 0);
$paidTotal    = (float)($deposit['total_profit_paid'] ?? 0);
$ratePct      = number_format($dailyRate * 100, 1);
$paidTotalFmt = number_format($paidTotal, 2);

$adminUser  = htmlspecialchars((string)($_SESSION['admin_user'] ?? ''), ENT_QUOTES, 'UTF-8');
$adminEmail = htmlspecialchars((string)($_SESSION['admin_email'] ?? ''), ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
    <meta name="description" content="au theme template">
    <meta name="author" content="Hau Nguyen">
    <meta name="keywords" content="au theme template">

    <title>Edit Deposit | Admin panel</title>

    <link href="css/font-face.css" rel="stylesheet" media="all">
    <link href="vendor/font-awesome-4.7/css/font-awesome.min.css" rel="stylesheet" media="all">
    <link href="vendor/font-awesome-5/css/fontawesome-all.min.css" rel="stylesheet" media="all">
    <link href="vendor/mdi-font/css/material-design-iconic-font.min.css" rel="stylesheet" media="all">
    <link href="vendor/bootstrap-4.1/bootstrap.min.css" rel="stylesheet" media="all">
    <link href="vendor/animsition/animsition.min.css" rel="stylesheet" media="all">
    <link href="vendor/bootstrap-progressbar/bootstrap-progressbar-3.3.4.min.css" rel="stylesheet" media="all">
    <link href="vendor/wow/animate.css" rel="stylesheet" media="all">
    <link href="vendor/css-hamburgers/hamburgers.min.css" rel="stylesheet" media="all">
    <link href="vendor/slick/slick.css" rel="stylesheet" media="all">
    <link href="vendor/select2/select2.min.css" rel="stylesheet" media="all">
    <link href="vendor/perfect-scrollbar/perfect-scrollbar.css" rel="stylesheet" media="all">
    <link href="css/theme.css" rel="stylesheet" media="all">
</head>
<style>
    body {
        background: #f8f9fa;
        font-family: 'Segoe UI', sans-serif;
    }

    .edit-box {
        max-width: 600px;
        background: #fff;
        margin: 50px auto;
        padding: 30px;
        border-radius: 12px;
        box-shadow: 0 4px 20px rgba(0, 0, 0, 0.1);
    }

    .status {
        width: 100%;
        height: 35px;
    }
</style>

<body class="animsition">
    <div class="page-wrapper">
        <!-- HEADER MOBILE-->
        <header class="header-mobile d-block d-lg-none">
            <div class="header-mobile__bar">
                <div class="container-fluid">
                    <div class="header-mobile-inner">
                        <a class="logo" href="index">
                            <img src="images/mapleaf-logo.png" alt="CoolAdmin" width="130px" height="15px" />
                        </a>
                        <button class="hamburger hamburger--slider" type="button">
                            <span class="hamburger-box">
                                <span class="hamburger-inner"></span>
                            </span>
                        </button>
                    </div>
                </div>
            </div>
            <nav class="navbar-mobile">
                <div class="container-fluid">
                    <ul class="navbar-mobile__list list-unstyled">
                        <li class="has-sub">
                            <a class="js-arrow" href="dashboard">
                                <i class="fas fa-tachometer-alt"></i>Dashboard</a>
                        </li>
                        <li>
                            <a href="visitors">
                                <i class="fas fa-chart-bar"></i>Unique Visitors</a>
                        </li>
                        <li>
                            <a href="account_holders">
                                <i class="fas fa-table"></i>Account Holders</a>
                        </li>
                        <li>
                            <a href="deposits">
                                <i class="fas fa-table"></i>Deposits</a>
                        </li>
                        <li>
                            <a href="withdrawals">
                                <i class="fa fa-pencil-square-o"></i>Withdrawals</a>
                        </li>
                        <li>
                            <a href="update_account">
                                <i class="far fa-check-square"></i>Update Account</a>
                        </li>
                        <li class="has-sub">
                            <a class="js-arrow" href="#">
                                <i class="fa fa-download"></i>Backups</a>
                            <ul class="navbar-mobile-sub__list list-unstyled js-sub-list">
                                <li>
                                    <a href="export" target="_blank">Back up accounts</a>
                                </li>
                            </ul>
                        </li>
                    </ul>
                </div>
            </nav>
        </header>
        <!-- END HEADER MOBILE-->

        <!-- MENU SIDEBAR-->
        <aside class="menu-sidebar d-none d-lg-block">
            <div class="logo">
                <a href="#">
                    <img src="images/mapleaf-logo.png" alt="CoolAdmin" width="150px" height="10px" />
                </a>
            </div>
            <div class="menu-sidebar__content js-scrollbar1">
                <nav class="navbar-sidebar">
                    <ul class="list-unstyled navbar__list">
                        <li class="has-sub">
                            <a href="dashboard">
                                <i class="fas fa-tachometer-alt"></i>Dashboard</a>
                        </li>
                        <li>
                            <a href="visitors">
                                <i class="fas fa-chart-bar"></i>Unique Visitors</a>
                        </li>
                        <li>
                            <a href="account_holders">
                                <i class="fas fa-table"></i>Account Holders</a>
                        </li>
                        <li class="active">
                            <a href="deposits">
                                <i class="fas fa-table"></i>Deposits</a>
                        </li>
                        <li>
                            <a href="withdrawals">
                                <i class="fa fa-pencil-square-o"></i>Withdrawals</a>
                        </li>
                        <li>
                            <a href="update_account">
                                <i class="far fa-check-square"></i>Update Account</a>
                        </li>
                        <li>
                            <a class="js-arrow" href="#">
                                <i class="fa fa-download"></i>Backups</a>
                            <ul class="navbar-mobile__sub__list list-unstyled js-sub-list">
                                <li>
                                    <a href="export" target="_blank">Back up accounts</a>
                                </li>
                            </ul>
                        </li>
                    </ul>
                </nav>
            </div>
        </aside>
        <!-- END MENU SIDEBAR-->

        <!-- PAGE CONTAINER-->
        <div class="page-container">
            <!-- HEADER DESKTOP-->
            <header class="header-desktop">
                <div class="section__content section__content--p30">
                    <div class="container-fluid">
                        <div class="header-wrap">
                            <form class="form-header" action="" method="POST">
                                <input class="au-input au-input--xl" type="text" name="search"
                                    placeholder="Search for datas &amp; reports..." />
                                <button class="au-btn--submit bg-primary" type="submit">
                                    <i class="zmdi zmdi-search"></i>
                                </button>
                            </form>
                            <div class="header-button">
                                <div class="noti-wrap"></div>
                                <div class="account-wrap">
                                    <div class="account-item clearfix js-item-menu">
                                        <div class="image">
                                            <img src="images/icon/avatar-01.jpg" alt="John Doe" />
                                        </div>
                                        <div class="content">
                                            <a class="js-acc-btn" href="#">Admin <?php echo $adminUser; ?></a>
                                        </div>
                                        <div class="account-dropdown js-dropdown">
                                            <div class="info clearfix">
                                                <div class="image">
                                                    <a href="#">
                                                        <img src="images/icon/avatar-01.jpg" alt="John Doe" />
                                                    </a>
                                                </div>
                                                <div class="content">
                                                    <span class="email"><?php echo $adminEmail; ?></span>
                                                </div>
                                            </div>
                                            <div class="account-dropdown__body">
                                                <div class="account-dropdown__item">
                                                    <a href="account-profile">
                                                        <i class="zmdi zmdi-account"></i>Account</a>
                                                </div>
                                                <div class="account-dropdown__item">
                                                    <a href="changeAdmin_pass">
                                                        <i class="zmdi zmdi-settings"></i>Change admin password</a>
                                                </div>
                                            </div>
                                            <div class="account-dropdown__footer">
                                                <a href="logout">
                                                    <i class="zmdi zmdi-power"></i>Logout</a>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </header>
            <!-- END HEADER DESKTOP-->

            <!-- MAIN CONTENT-->
            <div class="main-content m-2">
                <div class="section__content section__content--p30">
                    <div class="row m-1">
                        <div class="col-lg-8 col-xl-6 mx-auto">
                            <div class="card border-0 shadow-sm rounded-4 overflow-hidden mb-4 bg-white" style="border: 1px solid #e2e8f0 !important;">
                                <div class="card-header bg-dark text-white py-3.5 px-4 d-flex align-items-center justify-content-between">
                                    <div class="d-flex align-items-center">
                                        <div class="rounded-3 bg-primary text-white d-flex align-items-center justify-content-center me-3 shadow-sm" style="width: 40px; height: 40px;">
                                            <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                                <path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path>
                                                <path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path>
                                            </svg>
                                        </div>
                                        <div>
                                            <h5 class="mb-0 fw-extrabold text-white fs-6">Edit Deposit Status</h5>
                                            <span class="text-muted small" style="font-size: 0.72rem;">Review and update investor deposit verification status</span>
                                        </div>
                                    </div>
                                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle font-mono fw-bold px-3 py-1.5 rounded-pill" style="font-size: 0.7rem;">
                                        Admin Terminal
                                    </span>
                                </div>

                                <div class="card-body p-4">
                                    <?php if (isset($_GET['success'])): ?>
                                        <div class="alert alert-success alert-dismissible fade show d-flex align-items-center mb-4 shadow-sm" role="alert">
                                            <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="me-2 flex-shrink-0">
                                                <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path>
                                                <polyline points="22 4 12 14.01 9 11.01"></polyline>
                                            </svg>
                                            <div>Deposit updated successfully!</div>
                                            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                                        </div>
                                    <?php elseif (isset($_GET['error'])): ?>
                                        <div class="alert alert-danger alert-dismissible fade show d-flex align-items-center mb-4 shadow-sm" role="alert">
                                            <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="me-2 flex-shrink-0">
                                                <circle cx="12" cy="12" r="10"></circle>
                                                <line x1="12" y1="8" x2="12" y2="12"></line>
                                                <line x1="12" y1="16" x2="12.01" y2="16"></line>
                                            </svg>
                                            <div>Error updating deposit: <?php echo htmlspecialchars((string)$_GET['error'], ENT_QUOTES, 'UTF-8'); ?></div>
                                            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                                        </div>
                                    <?php endif; ?>

                                    <form action="proc_edit_deposit" method="POST">
                                        <input type="hidden" name="id" value="<?php echo (int)($deposit['id'] ?? 0); ?>">

                                        <!-- 1. Username -->
                                        <div class="mb-3">
                                            <label class="form-label fw-bold text-dark small">Username</label>
                                            <div class="input-group">
                                                <span class="input-group-text bg-light text-secondary border-end-0">
                                                    <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                                        <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path>
                                                        <circle cx="12" cy="7" r="4"></circle>
                                                    </svg>
                                                </span>
                                                <input type="text" class="form-control font-mono bg-light text-muted fw-semibold" style="height: 48px;" value="<?php echo htmlspecialchars((string)($deposit['username'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>" name="username" readonly>
                                            </div>
                                        </div>

                                        <!-- 2. Package -->
                                        <div class="mb-3">
                                            <label class="form-label fw-bold text-dark small">Package</label>
                                            <div class="input-group">
                                                <span class="input-group-text bg-light text-secondary border-end-0">
                                                    <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                                        <path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"></path>
                                                        <polyline points="3.27 6.96 12 12.01 20.73 6.96"></polyline>
                                                        <line x1="12" y1="22.08" x2="12" y2="12"></line>
                                                    </svg>
                                                </span>
                                                <input type="text" name="package" class="form-control bg-light text-muted fw-semibold" style="height: 48px;" value="<?php echo htmlspecialchars((string)($deposit['package'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>" readonly>
                                            </div>
                                        </div>

                                        <!-- 3. Payment Method -->
                                        <div class="mb-3">
                                            <label class="form-label fw-bold text-dark small">Payment Method</label>
                                            <div class="input-group">
                                                <span class="input-group-text bg-light text-secondary border-end-0">
                                                    <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                                        <rect x="1" y="4" width="22" height="16" rx="2" ry="2"></rect>
                                                        <line x1="1" y1="10" x2="23" y2="10"></line>
                                                    </svg>
                                                </span>
                                                <input type="text" name="payment_method" class="form-control bg-light text-muted fw-semibold font-mono" style="height: 48px;" value="<?php echo htmlspecialchars((string)($deposit['payment_method'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>" readonly>
                                            </div>
                                        </div>

                                        <!-- 4. Amount -->
                                        <div class="mb-3">
                                            <label class="form-label fw-bold text-dark small">Amount (USD)</label>
                                            <div class="input-group">
                                                <span class="input-group-text bg-light text-success fw-bold border-end-0" style="width: 46px; justify-content: center;">$</span>
                                                <input type="number" name="amount" step="0.01" class="form-control bg-light text-muted fw-bold font-mono" style="height: 48px;" value="<?php echo htmlspecialchars((string)($deposit['amount'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>" readonly>
                                            </div>
                                        </div>

                                        <!-- 5. Expected Profit -->
                                        <div class="mb-3">
                                            <label class="form-label fw-bold text-dark small">Expected Profit (USD)</label>
                                            <div class="input-group">
                                                <span class="input-group-text bg-light text-success fw-bold border-end-0" style="width: 46px; justify-content: center;">$</span>
                                                <input type="number" name="profit" step="0.01" class="form-control bg-light text-muted fw-bold font-mono" style="height: 48px;" value="<?php echo htmlspecialchars((string)($deposit['profit'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>" readonly>
                                            </div>
                                        </div>

                                        <!-- 6. Wallet Address -->
                                        <div class="mb-3">
                                            <label class="form-label fw-bold text-dark small">Wallet Address</label>
                                            <div class="input-group">
                                                <span class="input-group-text bg-light text-secondary border-end-0">
                                                    <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                                        <path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"></path>
                                                        <path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"></path>
                                                    </svg>
                                                </span>
                                                <input type="text" name="wallet_address" class="form-control bg-light text-muted font-mono small" style="height: 48px;" value="<?php echo htmlspecialchars((string)($deposit['wallet_address'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>" readonly>
                                            </div>
                                        </div>

                                        <!-- Accrual Summary -->
                                        <div class="p-3 bg-light rounded-3 border mb-3 small">
                                            <div class="d-flex justify-content-between">
                                                <span class="text-muted">Locked Rate &amp; Term:</span>
                                                <span class="fw-bold text-dark"><?php echo $ratePct; ?>% / day &middot; <?php echo $durationDays; ?> days</span>
                                            </div>
                                            <div class="d-flex justify-content-between mt-1">
                                                <span class="text-muted">Accrual Progress:</span>
                                                <span class="fw-bold text-primary"><?php echo $daysPaid; ?> / <?php echo $durationDays; ?> days paid ($<?php echo $paidTotalFmt; ?>)</span>
                                            </div>
                                            <?php if (!empty($deposit['approved_at'])): ?>
                                                <div class="d-flex justify-content-between mt-1">
                                                    <span class="text-muted">Approved At:</span>
                                                    <span class="text-dark"><?php echo htmlspecialchars((string)$deposit['approved_at'], ENT_QUOTES, 'UTF-8'); ?></span>
                                                </div>
                                            <?php endif; ?>
                                            <?php if (!empty($deposit['last_profit_at'])): ?>
                                                <div class="d-flex justify-content-between mt-1">
                                                    <span class="text-muted">Last Profit Payout:</span>
                                                    <span class="text-dark"><?php echo htmlspecialchars((string)$deposit['last_profit_at'], ENT_QUOTES, 'UTF-8'); ?></span>
                                                </div>
                                            <?php endif; ?>
                                        </div>

                                        <!-- 7. Status -->
                                        <div class="mb-4">
                                            <label class="form-label fw-bold text-dark small">Status <span class="text-danger">*</span></label>
                                            <div class="input-group">
                                                <span class="input-group-text bg-light text-secondary border-end-0">
                                                    <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                                        <polyline points="9 11 12 14 22 4"></polyline>
                                                        <path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"></path>
                                                    </svg>
                                                </span>
                                                <select name="status" class="form-select fw-semibold" style="height: 48px;" required>
                                                    <option value="Pending" <?php if (($deposit['status'] ?? '') == 'Pending') echo 'selected'; ?>>Pending</option>
                                                    <option value="Approved" <?php if (($deposit['status'] ?? '') == 'Approved') echo 'selected'; ?>>Approved</option>
                                                    <option value="Rejected" <?php if (($deposit['status'] ?? '') == 'Rejected') echo 'selected'; ?>>Rejected</option>
                                                </select>
                                            </div>
                                        </div>

                                        <!-- Action Buttons -->
                                        <div class="d-flex gap-2 pt-3 border-top">
                                            <button type="submit" class="btn btn-primary px-4 py-2.5 fw-bold shadow-sm d-inline-flex align-items-center" style="height: 48px;">
                                                <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="me-2">
                                                    <path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"></path>
                                                    <polyline points="17 21 17 13 7 13 7 21"></polyline>
                                                    <polyline points="7 3 7 8 15 8"></polyline>
                                                </svg>
                                                Save Changes
                                            </button>
                                            <a href="deposits" class="btn btn-outline-secondary px-4 py-2.5 fw-semibold d-inline-flex align-items-center justify-content-center" style="height: 48px;">
                                                Cancel
                                            </a>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-12">
                            <div class="copyright">
                                <p>Copyright &copy; <?php echo date('Y'); ?> Mapleaf Capital All rights reserved.</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="vendor/jquery-3.2.1.min.js"></script>
    <script src="vendor/bootstrap-4.1/popper.min.js"></script>
    <script src="vendor/bootstrap-4.1/bootstrap.min.js"></script>
    <script src="vendor/slick/slick.min.js"></script>
    <script src="vendor/wow/wow.min.js"></script>
    <script src="vendor/animsition/animsition.min.js"></script>
    <script src="vendor/bootstrap-progressbar/bootstrap-progressbar.min.js"></script>
    <script src="vendor/counter-up/jquery.waypoints.min.js"></script>
    <script src="vendor/counter-up/jquery.counterup.min.js"></script>
    <script src="vendor/circle-progress/circle-progress.min.js"></script>
    <script src="vendor/perfect-scrollbar/perfect-scrollbar.js"></script>
    <script src="vendor/chartjs/Chart.bundle.min.js"></script>
    <script src="vendor/select2/select2.min.js"></script>
    <script src="js/main.js"></script>
</body>

</html>