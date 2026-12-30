<?php
session_start();
include('connect.php');
require_once('PHPMailer/PHPMailerAutoload.php');

if (!isset($_SESSION['admin_user'])) {
    header("Location: index");
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id             = intval($_POST['id']);
    $username       = trim($_POST['username']);
    $package        = trim($_POST['package']);
    $payment_method = strtoupper(trim($_POST['payment_method']));
    $amount         = floatval($_POST['amount']);
    $profit         = floatval($_POST['profit']);
    $wallet_address = trim($_POST['wallet_address']);
    $status         = trim($_POST['status']);

    if ($id <= 0) {
        header("Location: deposits?error=" . urlencode("Invalid deposit ID."));
        exit;
    }

    $allowedStatuses = ['Pending', 'Approved', 'Rejected'];
    if (!in_array($status, $allowedStatuses, true)) {
        header("Location: edit_deposit.php?id=$id&error=" . urlencode("Invalid deposit status value."));
        exit;
    }

    // 3-tier plan defaults (fallback if older deposit rows lack daily_rate / duration_days)
    $planDefaults = [
        'Starter Plan' => ['rate' => 0.0200, 'days' => 6],
        'Growth Plan'  => ['rate' => 0.0350, 'days' => 12],
        'Premium Plan' => ['rate' => 0.0500, 'days' => 20],
    ];

    // Fetch user email and account_id from registration table using username
    $user_stmt = $conn->prepare("SELECT email, account_id FROM registration WHERE username = ? LIMIT 1");
    $user_stmt->bind_param("s", $username);
    $user_stmt->execute();
    $user_result = $user_stmt->get_result();
    if ($user_result->num_rows === 0) {
        $user_stmt->close();
        header("Location: edit_deposit.php?id=$id&error=" . urlencode("User email not found."));
        exit;
    }
    $user = $user_result->fetch_assoc();
    $email = $user['email'];
    $account_id = $user['account_id'];
    $user_stmt->close();

    // Fetch current deposit state to prevent double-crediting & preserve plan lock
    $current_stmt = $conn->prepare("
        SELECT status, amount, username, daily_rate, duration_days, approved_at
        FROM deposit
        WHERE id = ?
        LIMIT 1
    ");
    $current_stmt->bind_param("i", $id);
    $current_stmt->execute();
    $current_result = $current_stmt->get_result();
    if ($current_result->num_rows === 0) {
        $current_stmt->close();
        header("Location: edit_deposit.php?id=$id&error=" . urlencode("Deposit record not found."));
        exit;
    }
    $current_deposit = $current_result->fetch_assoc();
    $current_stmt->close();

    $old_status      = $current_deposit['status'];
    $old_amount      = floatval($current_deposit['amount']);
    $target_username = $current_deposit['username'] ?: $username;

    $daily_rate = floatval($current_deposit['daily_rate'] ?? 0);
    if ($daily_rate <= 0 && isset($planDefaults[$package])) {
        $daily_rate = $planDefaults[$package]['rate'];
    }

    $duration_days = intval($current_deposit['duration_days'] ?? 0);
    if ($duration_days <= 0 && isset($planDefaults[$package])) {
        $duration_days = $planDefaults[$package]['days'];
    }

    // Recalculate expected daily profit if admin didn't override it manually
    if ($profit <= 0 && $daily_rate > 0) {
        $profit = round($amount * $daily_rate, 2);
    }

    // Calculate balance delta for registration.account_balance
    $was_approved = (strcasecmp($old_status, 'Approved') === 0);
    $is_approved  = (strcasecmp($status, 'Approved') === 0);

    $balance_delta = 0.0;
    if (!$was_approved && $is_approved) {
        $balance_delta = $amount;
    } elseif ($was_approved && $is_approved) {
        $balance_delta = $amount - $old_amount;
    } elseif ($was_approved && !$is_approved) {
        $balance_delta = -$old_amount;
    }

    $set_approved_at_sql = (!$was_approved && $is_approved)
        ? ", approved_at = COALESCE(approved_at, NOW())"
        : "";

    $conn->begin_transaction();

    try {
        // 1. Update deposit record (keeps locked daily_rate & duration_days)
        // Types: s=package, s=payment_method, d=amount, d=profit, d=daily_rate, i=duration_days, s=wallet_address, s=status, i=id
        $stmt = $conn->prepare("UPDATE deposit 
            SET package=?, payment_method=?, amount=?, profit=?, daily_rate=?, duration_days=?, wallet_address=?, status=?
                {$set_approved_at_sql}
            WHERE id=?");
        if (!$stmt) {
            throw new Exception($conn->error);
        }
        $stmt->bind_param(
            "ssdddissi",
            $package,
            $payment_method,
            $amount,
            $profit,
            $daily_rate,
            $duration_days,
            $wallet_address,
            $status,
            $id
        );
        if (!$stmt->execute()) {
            throw new Exception($stmt->error);
        }
        $stmt->close();

        // 2. Update registration.account_balance and log to transactions only when delta is non-zero
        if (abs($balance_delta) > 0.00001) {
            $bal_stmt = $conn->prepare("UPDATE registration 
                SET account_balance = CAST(COALESCE(NULLIF(TRIM(account_balance), ''), '0') AS DECIMAL(18,2)) + ? 
                WHERE username = ? LIMIT 1");
            if (!$bal_stmt) {
                throw new Exception($conn->error);
            }
            $bal_stmt->bind_param("ds", $balance_delta, $target_username);
            if (!$bal_stmt->execute() || $bal_stmt->affected_rows === 0) {
                throw new Exception("Failed to update client account_balance.");
            }
            $bal_stmt->close();

            // 3. Insert record into transactions table (idempotent by reference)
            $tx_currency = $payment_method !== '' ? $payment_method : 'USD';
            $tx_amount   = abs($balance_delta);

            if ($balance_delta > 0) {
                $tx_type        = 'Deposit';
                $tx_reference   = 'DEP-' . $id;
                $tx_description = "Deposit approved - Package: {$package} ({$tx_currency}, {$duration_days}d)";
            } else {
                $tx_type        = 'Deposit_reversal';
                $tx_reference   = 'DEP-' . $id . '-REV';
                $tx_description = "Deposit reversal - Package: {$package} ({$tx_currency})";
            }

            $chk_stmt = $conn->prepare("SELECT id FROM transactions WHERE reference = ? LIMIT 1");
            if (!$chk_stmt) {
                throw new Exception($conn->error);
            }
            $chk_stmt->bind_param("s", $tx_reference);
            $chk_stmt->execute();
            $chk_exists = $chk_stmt->get_result()->num_rows > 0;
            $chk_stmt->close();

            if (!$chk_exists) {
                $insertSQL = "INSERT INTO transactions (account_id, username, type, currency, amount, reference, description, created_at)
                              VALUES (?, ?, ?, ?, ?, ?, ?, NOW())";
                $tx_stmt = $conn->prepare($insertSQL);
                if (!$tx_stmt) {
                    throw new Exception($conn->error);
                }
                $tx_stmt->bind_param(
                    "ssssdss",
                    $account_id,
                    $target_username,
                    $tx_type,
                    $tx_currency,
                    $tx_amount,
                    $tx_reference,
                    $tx_description
                );
                if (!$tx_stmt->execute()) {
                    throw new Exception($tx_stmt->error);
                }
                $tx_stmt->close();
            }
        }

        $conn->commit();
    } catch (Exception $e) {
        $conn->rollback();
        header("Location: edit_deposit.php?id=$id&error=" . urlencode($e->getMessage()));
        exit;
    }

    // Send email notification (after DB commit so failed SMTP doesn't roll back approval)
    $mail = new PHPMailer();
    $mail->isSMTP();
    $mail->Host       = 'mail.mapleafcapital.com';
    $mail->SMTPAuth   = true;
    $mail->Username   = 'notification@mapleafcapital.com';
    $mail->Password   = 'MAPLEAFcapital2026@@$$';
    $mail->SMTPSecure = 'ssl';
    $mail->Port       = 465;

    $mail->setFrom('notification@mapleafcapital.com', 'Mapleaf Capital');
    $mail->addAddress($email, $username);
    $mail->isHTML(true);

    $ratePct = number_format($daily_rate * 100, 1);

    if ($status === 'Approved') {
        $mail->Subject = "Deposit Approved & Active - Mapleaf Capital";
        $mail->Body = "
        <div style='font-family: \"Plus Jakarta Sans\", Arial, sans-serif; max-width: 600px; margin: 0 auto; background-color: #ffffff; border: 1px solid #e2e8f0; border-radius: 12px; overflow: hidden;'>
            <div style='background-color: #0f172a; padding: 24px; text-align: center;'>
                <h2 style='color: #ffffff; margin: 0; font-size: 20px; font-weight: 700;'>Mapleaf Capital</h2>
                <span style='color: #3b82f6; font-size: 12px; font-weight: 600; text-transform: uppercase; letter-spacing: 1px;'>Investment Confirmation</span>
            </div>
            <div style='padding: 32px; color: #334155; line-height: 1.6;'>
                <h3 style='color: #0f172a; margin-top: 0;'>Dear " . htmlspecialchars($username) . ",</h3>
                <p style='font-size: 15px;'>We are pleased to inform you that your deposit request has been successfully verified and approved into your portfolio.</p>
                
                <div style='background-color: #f8fafc; border-left: 4px solid #10b981; padding: 16px; margin: 20px 0; border-radius: 6px;'>
                    <table style='width: 100%; font-size: 14px;'>
                        <tr>
                            <td style='padding: 4px 0; color: #64748b;'><strong>Package:</strong></td>
                            <td style='padding: 4px 0; text-align: right; font-weight: 600; color: #0f172a;'>" . htmlspecialchars($package) . "</td>
                        </tr>
                        <tr>
                            <td style='padding: 4px 0; color: #64748b;'><strong>Duration:</strong></td>
                            <td style='padding: 4px 0; text-align: right; font-weight: 600; color: #0f172a;'>{$duration_days} Days ({$ratePct}% Daily)</td>
                        </tr>
                        <tr>
                            <td style='padding: 4px 0; color: #64748b;'><strong>Deposit Amount:</strong></td>
                            <td style='padding: 4px 0; text-align: right; font-weight: 600; color: #0f172a;'>$" . number_format($amount, 2) . "</td>
                        </tr>
                        <tr>
                            <td style='padding: 4px 0; color: #64748b;'><strong>Expected Daily Return:</strong></td>
                            <td style='padding: 4px 0; text-align: right; font-weight: 700; color: #10b981;'>$" . number_format($profit, 2) . "</td>
                        </tr>
                        <tr>
                            <td style='padding: 4px 0; color: #64748b;'><strong>Status:</strong></td>
                            <td style='padding: 4px 0; text-align: right; font-weight: 700; color: #10b981;'>APPROVED & ACTIVE</td>
                        </tr>
                    </table>
                </div>
                
                <p style='font-size: 14px;'>Your 24-hour investment yield cycle is now active. You can track real-time daily returns directly on your executive dashboard.</p>
                <p style='font-size: 14px; margin-bottom: 0;'>Thank you for choosing Mapleaf Capital.</p>
            </div>
            <div style='background-color: #f1f5f9; padding: 16px; text-align: center; border-top: 1px solid #e2e8f0; font-size: 12px; color: #64748b;'>
                Regards,<br>
                <strong style='color: #0f172a;'>Mapleaf Capital Executive Desk</strong>
            </div>
        </div>
        ";
    } elseif ($status === 'Rejected') {
        $mail->Subject = "Deposit Status Update - Mapleaf Capital";
        $mail->Body = "
        <div style='font-family: \"Plus Jakarta Sans\", Arial, sans-serif; max-width: 600px; margin: 0 auto; background-color: #ffffff; border: 1px solid #e2e8f0; border-radius: 12px; overflow: hidden;'>
            <div style='background-color: #0f172a; padding: 24px; text-align: center;'>
                <h2 style='color: #ffffff; margin: 0; font-size: 20px; font-weight: 700;'>Mapleaf Capital</h2>
                <span style='color: #ef4444; font-size: 12px; font-weight: 600; text-transform: uppercase; letter-spacing: 1px;'>Transaction Notice</span>
            </div>
            <div style='padding: 32px; color: #334155; line-height: 1.6;'>
                <h3 style='color: #0f172a; margin-top: 0;'>Dear " . htmlspecialchars($username) . ",</h3>
                <p style='font-size: 15px;'>We regret to inform you that your recent deposit request of <strong>$" . number_format($amount, 2) . "</strong> for the <strong>" . htmlspecialchars($package) . "</strong> could not be completed and has been <span style='color: #ef4444; font-weight: 700;'>rejected</span>.</p>
                
                <div style='background-color: #fef2f2; border-left: 4px solid #ef4444; padding: 16px; margin: 20px 0; border-radius: 6px;'>
                    <p style='margin: 0; font-size: 14px; color: #991b1b;'>
                        <strong>Reason:</strong> Transfer transaction could not be confirmed on the blockchain network or contained incomplete details.
                    </p>
                </div>
                
                <p style='font-size: 14px;'>If you believe this is an error or need further assistance, please contact our support team at <a href='mailto:support@mapleafcapital.com' style='color: #3b82f6;'>support@mapleafcapital.com</a>.</p>
            </div>
            <div style='background-color: #f1f5f9; padding: 16px; text-align: center; border-top: 1px solid #e2e8f0; font-size: 12px; color: #64748b;'>
                Regards,<br>
                <strong style='color: #0f172a;'>Mapleaf Capital Support Team</strong>
            </div>
        </div>
        ";
    }

    $mail->send();

    header("Location: edit_deposit.php?id=$id&success=1");
    exit;
}
