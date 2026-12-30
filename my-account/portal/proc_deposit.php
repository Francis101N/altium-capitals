<?php
ob_start();
session_start();
include('connect.php');
require_once('PHPMailer/PHPMailerAutoload.php');

// Ensure user session is active
if (!isset($_SESSION['account_user']) || empty($_SESSION['account_user'])) {
    header("Location: ../../account/index.php?error=session_expired");
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: deposit");
    exit;
}

// Collect and sanitize form inputs
$package        = trim($_POST['package'] ?? '');
$payment_method = strtoupper(trim($_POST['payment_method'] ?? ''));
$amount         = floatval($_POST['amount'] ?? 0);
$username       = $_SESSION['account_user'];

// Define complete wallet addresses mapping
$wallets = [
    'BITCOIN'    => 'bc1qrzdnsecuv6j5yxapf2d879rt05hd52zltghc8n',
    'ETHEREUM'   => '0xd201F741769d742b52bCAc919b700DF6e692a380',
    'USDT'       => 'TQGoQYn54VzUgB8RumRMuLnyAisS31yoqW',       // TRC20
    'USDC_ERC20' => '0x7Cbfb53dD3fa08ac98c92cca034e0Cc0Ea7703BD', // ERC20
    'USDT_ERC20' => '0x7Cbfb53dD3fa08ac98c92cca034e0Cc0Ea7703BD', // ERC20
    'TRON'       => 'TQGoQYn54VzUgB8RumRMuLnyAisS31yoqW'        // TRX
];

$wallet_address = $wallets[$payment_method] ?? 'N/A';

// 3-tier plan configuration: daily rate (decimal) & duration in days
$planConfig = [
    'Starter Plan' => ['rate' => 0.0200, 'days' => 6,  'min' => 200,    'max' => 19999.99],
    'Growth Plan'  => ['rate' => 0.0350, 'days' => 12, 'min' => 20000,  'max' => 100000],
    'Premium Plan' => ['rate' => 0.0500, 'days' => 20, 'min' => 100000, 'max' => null],
];

if (!isset($planConfig[$package])) {
    header("Location: deposit?error=" . urlencode("Invalid investment package selected."));
    exit;
}

$plan          = $planConfig[$package];
$daily_rate    = $plan['rate'];
$duration_days = $plan['days'];
$withinMax     = ($plan['max'] === null) ? true : ($amount <= $plan['max']);

if ($amount < $plan['min'] || !$withinMax) {
    header("Location: deposit?error=" . urlencode("Amount does not match the selected package range."));
    exit;
}

// Expected daily return per 24-hour cycle
$profit = round($amount * $daily_rate, 2);
$days_paid = 0;
$total_profit_paid = 0.00;

// Insert deposit into database with locked daily_rate & duration_days
$stmt = $conn->prepare("
  INSERT INTO deposit (
    username,
    package,
    payment_method,
    amount,
    profit,
    daily_rate,
    duration_days,
    days_paid,
    total_profit_paid,
    wallet_address,
    status,
    created_at
  ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Pending', NOW())
");

if ($stmt) {
    $stmt->bind_param(
        "sssdddiids",
        $username,
        $package,
        $payment_method,
        $amount,
        $profit,
        $daily_rate,
        $duration_days,
        $days_paid,
        $total_profit_paid,
        $wallet_address
    );
    $executed = $stmt->execute();
    $stmt->close();

    if (!$executed) {
        header("Location: deposit?error=" . urlencode("Failed to save deposit request."));
        exit;
    }

    $usernameSafe      = htmlspecialchars($username, ENT_QUOTES, 'UTF-8');
    $packageSafe       = htmlspecialchars($package, ENT_QUOTES, 'UTF-8');
    $methodSafe        = htmlspecialchars($payment_method, ENT_QUOTES, 'UTF-8');
    $walletSafe        = htmlspecialchars($wallet_address, ENT_QUOTES, 'UTF-8');
    $amountFormatted   = number_format($amount, 2);
    $profitFormatted   = number_format($profit, 2);
    $ratePercent       = number_format($daily_rate * 100, 1);

    // ===================== ADMIN EMAIL NOTIFICATION =====================
    $admin = new PHPMailer();
    $admin->isSMTP();
    $admin->Host       = 'mail.mapleafcapital.com';
    $admin->SMTPAuth   = true;
    $admin->Port       = 465;
    $admin->SMTPSecure = 'ssl';
    $admin->Username   = 'notification@mapleafcapital.com';
    $admin->Password   = 'MAPLEAFcapital2026@@$$';
    $admin->From       = 'notification@mapleafcapital.com';
    $admin->FromName   = 'Mapleaf Capital';
    $admin->isHTML(true);
    $admin->addAddress('francisnwankwo1972@gmail.com', 'Mapleaf Capital Admin');
    $admin->Subject = "New Investment Deposit Request - " . $usernameSafe;

    $admin->Body = "
<!DOCTYPE html>
<html>
<head>
    <meta charset='UTF-8'>
    <meta name='viewport' content='width=device-width, initial-scale=1.0'>
    <title>New Deposit Notification</title>
</head>
<body style='margin: 0; padding: 0; background-color: #f8fafc; font-family: -apple-system, BlinkMacSystemFont, \"Segoe UI\", Roboto, Helvetica, Arial, sans-serif;'>
    <table border='0' cellpadding='0' cellspacing='0' width='100%' style='background-color: #f8fafc; padding: 30px 15px;'>
        <tr>
            <td align='center'>
                <table border='0' cellpadding='0' cellspacing='0' width='100%' style='max-width: 600px; background-color: #ffffff; border-radius: 12px; overflow: hidden; border: 1px solid #e2e8f0; box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.05);'>
                    <tr>
                        <td style='background-color: #1e293b; padding: 28px 32px;'>
                            <table border='0' cellpadding='0' cellspacing='0' width='100%'>
                                <tr>
                                    <td>
                                        <h2 style='color: #ffffff; margin: 0; font-size: 20px; font-weight: 800; letter-spacing: 0.5px;'>Mapleaf Capital</h2>
                                        <p style='color: #94a3b8; margin: 4px 0 0 0; font-size: 12px; font-weight: 500;'>Administrative Security & Telemetry Portal</p>
                                    </td>
                                    <td align='right'>
                                        <span style='background-color: rgba(245, 158, 11, 0.15); color: #f59e0b; border: 1px solid rgba(245, 158, 11, 0.3); padding: 5px 12px; border-radius: 20px; font-size: 11px; font-weight: 700; text-transform: uppercase;'>Pending Deposit</span>
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>
                    <tr>
                        <td style='padding: 32px;'>
                            <h3 style='color: #0f172a; font-size: 18px; font-weight: 700; margin-top: 0; margin-bottom: 8px;'>New Deposit Submitted</h3>
                            <p style='color: #64748b; font-size: 14px; margin-top: 0; margin-bottom: 24px; line-height: 1.5;'>An investor has submitted a new capital deposit request. Review the transaction parameters below:</p>

                            <table border='0' cellpadding='0' cellspacing='0' width='100%' style='background-color: #f8fafc; border-radius: 8px; border: 1px solid #cbd5e1; margin-bottom: 24px;'>
                                <tr>
                                    <td style='padding: 14px 18px; border-bottom: 1px solid #e2e8f0; font-size: 13px; color: #64748b; font-weight: 600;'>Investor Username</td>
                                    <td style='padding: 14px 18px; border-bottom: 1px solid #e2e8f0; font-size: 14px; color: #0f172a; font-weight: 700; font-family: monospace;'>{$usernameSafe}</td>
                                </tr>
                                <tr>
                                    <td style='padding: 14px 18px; border-bottom: 1px solid #e2e8f0; font-size: 13px; color: #64748b; font-weight: 600;'>Deposit Amount</td>
                                    <td style='padding: 14px 18px; border-bottom: 1px solid #e2e8f0; font-size: 16px; color: #16a34a; font-weight: 800; font-family: monospace;'>\${$amountFormatted}</td>
                                </tr>
                                <tr>
                                    <td style='padding: 14px 18px; border-bottom: 1px solid #e2e8f0; font-size: 13px; color: #64748b; font-weight: 600;'>Investment Package</td>
                                    <td style='padding: 14px 18px; border-bottom: 1px solid #e2e8f0; font-size: 14px; color: #0f172a; font-weight: 700;'>{$packageSafe} ({$ratePercent}% / day for {$duration_days} days)</td>
                                </tr>
                                <tr>
                                    <td style='padding: 14px 18px; border-bottom: 1px solid #e2e8f0; font-size: 13px; color: #64748b; font-weight: 600;'>Payment Method</td>
                                    <td style='padding: 14px 18px; border-bottom: 1px solid #e2e8f0; font-size: 14px; color: #0f172a; font-weight: 700;'>{$methodSafe}</td>
                                </tr>
                                <tr>
                                    <td style='padding: 14px 18px; border-bottom: 1px solid #e2e8f0; font-size: 13px; color: #64748b; font-weight: 600;'>Expected Daily Return</td>
                                    <td style='padding: 14px 18px; border-bottom: 1px solid #e2e8f0; font-size: 14px; color: #16a34a; font-weight: 700; font-family: monospace;'>\${$profitFormatted}</td>
                                </tr>
                                <tr>
                                    <td style='padding: 14px 18px; border-bottom: 1px solid #e2e8f0; font-size: 13px; color: #64748b; font-weight: 600;'>Target Wallet Address</td>
                                    <td style='padding: 14px 18px; border-bottom: 1px solid #e2e8f0; font-size: 12px; color: #334155; font-family: monospace; word-break: break-all;'>{$walletSafe}</td>
                                </tr>
                                <tr>
                                    <td style='padding: 14px 18px; font-size: 13px; color: #64748b; font-weight: 600;'>Timestamp</td>
                                    <td style='padding: 14px 18px; font-size: 13px; color: #475569; font-family: monospace;'>" . date('Y-m-d H:i:s') . " WAT</td>
                                </tr>
                            </table>

                            <table border='0' cellpadding='0' cellspacing='0' width='100%' style='margin-top: 28px; margin-bottom: 12px;'>
                                <tr>
                                    <td align='center'>
                                        <a href='https://mapleafcapital.com/cooladmin/' target='_blank' style='background-color: #2563eb; color: #ffffff; display: inline-block; padding: 14px 28px; font-size: 14px; font-weight: 700; text-decoration: none; border-radius: 8px; box-shadow: 0 2px 4px rgba(37, 99, 235, 0.2);'>Review Deposit in Admin Console &rarr;</a>
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>
                    <tr>
                        <td style='background-color: #f1f5f9; padding: 20px 32px; text-align: center; border-top: 1px solid #e2e8f0;'>
                            <p style='color: #94a3b8; font-size: 11px; margin: 0; line-height: 1.4;'>&copy; " . date('Y') . " Mapleaf Capital Ltd. Automated System Alert.<br>No reply is required for this transactional email.</p>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
";
    @$admin->send();

    // ===================== SUCCESS REDIRECT PAGE =====================
    echo '
    <!DOCTYPE html>
    <html lang="en">
    <head>
      <meta charset="UTF-8">
      <meta name="viewport" content="width=device-width, initial-scale=1.0">
      <title>Deposit Confirmation | Mapleaf Capital</title>
      <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
      <link href="https://unpkg.com/boxicons@2.1.4/css/boxicons.min.css" rel="stylesheet">
      <meta http-equiv="refresh" content="5;url=deposit-list.php">
      <style>
        body {
          background: linear-gradient(135deg, #f8fafc, #e2e8f0);
          height: 100vh;
          display: flex;
          align-items: center;
          justify-content: center;
        }
        .success-box {
          background: white;
          border-radius: 16px;
          padding: 40px;
          box-shadow: 0 10px 25px rgba(0,0,0,0.08);
          max-width: 480px;
          text-align: center;
          border: 1px solid #e2e8f0;
        }
      </style>
    </head>
    <body>
      <div class="success-box">
        <div class="w-16 h-16 rounded-circle text-success mx-auto mb-3 d-flex align-items-center justify-content-center" style="font-size: 2.5rem;">
          <i class="bx bx-check-circle"></i>
        </div>
        <h4 class="fw-extrabold text-dark mt-2">Deposit Saved Successfully!</h4>
        <p class="text-muted small">Your investment package will become active once Admin approves it.</p>
        <div class="p-3 bg-light rounded-3 my-3 text-start font-mono small">
          <div><strong>Plan:</strong> ' . $packageSafe . ' (' . $ratePercent . '%/day, ' . $duration_days . ' days)</div>
          <div><strong>Amount:</strong> $' . $amountFormatted . '</div>
          <div><strong>Expected Daily Return:</strong> $' . $profitFormatted . '</div>
          <div><strong>Method:</strong> ' . $methodSafe . '</div>
        </div>
        <p class="text-muted small mb-3">Redirecting to your deposit list...</p>
        <a href="deposit-list.php" class="btn btn-primary w-100 fw-bold py-2.5 rounded-3 shadow-sm" style="background-color: #3b82f6; border: none;">
          View Deposit History Now
        </a>
      </div>
    </body>
    </html>';
} else {
    echo '
    <div class="container py-5">
      <div class="alert alert-danger text-center shadow-sm rounded-4 p-4 max-w-lg mx-auto">
        <h5 class="fw-bold text-danger mb-2"><i class="bx bx-error-circle me-1"></i> Database Error!</h5>
        <p class="text-muted small mb-3">Something went wrong while recording your deposit request. Please try again later.</p>
        <a href="deposit" class="btn btn-secondary btn-sm fw-bold px-4">Return to Deposit Form</a>
      </div>
    </div>';
}
