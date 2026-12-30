<?php
session_start();
include('connect.php');
require_once('../PHPMailer/PHPMailerAutoload.php');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Retrieve and sanitize form inputs
    $token = trim($_POST['token']);
    $username = trim($_POST['username']);
    $wallet_type = trim($_POST['wallet_type']);
    $amount = floatval($_POST['amount']);
    $reference = trim($_POST['reference']);
    $description = trim($_POST['description']);
    $status = trim($_POST['status']);

    // Fetch user email and account_id from registration table using username
    $user_stmt = $conn->prepare("SELECT email, account_id FROM registration WHERE username = ? LIMIT 1");
    $user_stmt->bind_param("s", $username);
    $user_stmt->execute();
    $user_result = $user_stmt->get_result();
    if ($user_result->num_rows === 0) {
        $user_stmt->close();
        header("Location: edit_withdrawal.php?token=" . urlencode($token) . "&error=" . urlencode("User email not found."));
        exit;
    }
    $user = $user_result->fetch_assoc();
    $email = $user['email'];
    $account_id = $user['account_id'];
    $user_stmt->close();

    // Fetch current withdrawal state to prevent double-deducting or duplicate inserts
    $current_stmt = $conn->prepare("SELECT status, amount, username, wallet_type, reference, description FROM withdrawal WHERE token = ? LIMIT 1");
    $current_stmt->bind_param("s", $token);
    $current_stmt->execute();
    $current_result = $current_stmt->get_result();
    if ($current_result->num_rows === 0) {
        $current_stmt->close();
        header("Location: edit_withdrawal.php?token=" . urlencode($token) . "&error=" . urlencode("Withdrawal record not found."));
        exit;
    }
    $current_withdrawal = $current_result->fetch_assoc();
    $current_stmt->close();

    $old_status = $current_withdrawal['status'];
    $withdrawal_amount = floatval($current_withdrawal['amount']);
    $target_username = $current_withdrawal['username'] ?: $username;
    $tx_currency = $wallet_type !== '' ? $wallet_type : ($current_withdrawal['wallet_type'] ?: 'USD');
    $tx_reference = $reference !== '' ? $reference : ($current_withdrawal['reference'] ?: $token);
    $tx_description = $description !== '' ? $description : ($current_withdrawal['description'] ?: "Withdrawal ($token)");

    $was_approved = (strcasecmp($old_status, 'Approved') === 0);
    $is_approved  = (strcasecmp($status, 'Approved') === 0);

    // Balance delta: negative = subtract from account_balance, positive = refund
    $balance_delta = 0.0;
    if (!$was_approved && $is_approved) {
        $balance_delta = -$withdrawal_amount;
    } elseif ($was_approved && !$is_approved) {
        $balance_delta = $withdrawal_amount;
    }

    $conn->begin_transaction();

    try {
        // 1. Update withdrawal status
        $stmt = $conn->prepare("UPDATE withdrawal SET status = ? WHERE token = ?");
        if (!$stmt) {
            throw new Exception($conn->error);
        }
        $stmt->bind_param("ss", $status, $token);
        if (!$stmt->execute()) {
            throw new Exception($stmt->error);
        }
        $stmt->close();

        // 2. Subtract or refund registration.account_balance
        if (abs($balance_delta) > 0.00001) {
            if ($balance_delta < 0) {
                $debit_amount = abs($balance_delta);
                $bal_stmt = $conn->prepare("UPDATE registration 
                    SET account_balance = CAST(COALESCE(NULLIF(TRIM(account_balance), ''), '0') AS DECIMAL(18,2)) - ? 
                    WHERE username = ? 
                      AND CAST(COALESCE(NULLIF(TRIM(account_balance), ''), '0') AS DECIMAL(18,2)) >= ?
                    LIMIT 1");
                if (!$bal_stmt) {
                    throw new Exception($conn->error);
                }
                $bal_stmt->bind_param("dsd", $debit_amount, $target_username, $debit_amount);
            } else {
                $bal_stmt = $conn->prepare("UPDATE registration 
                    SET account_balance = CAST(COALESCE(NULLIF(TRIM(account_balance), ''), '0') AS DECIMAL(18,2)) + ? 
                    WHERE username = ? LIMIT 1");
                if (!$bal_stmt) {
                    throw new Exception($conn->error);
                }
                $bal_stmt->bind_param("ds", $balance_delta, $target_username);
            }

            if (!$bal_stmt->execute() || $bal_stmt->affected_rows === 0) {
                throw new Exception("Insufficient client balance or failed to update account_balance.");
            }
            $bal_stmt->close();

            // 3. Record corresponding entry in transactions table
            $tx_type = ($balance_delta < 0) ? 'Withdraw' : 'withdrawal_reversal';
            $tx_desc = ($balance_delta < 0)
                ? $tx_description
                : "Reversal: " . $tx_description;
            $tx_ref  = ($balance_delta < 0)
                ? $tx_reference
                : $tx_reference . "-REV";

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
                $withdrawal_amount,
                $tx_ref,
                $tx_desc
            );
            if (!$tx_stmt->execute()) {
                throw new Exception($tx_stmt->error);
            }
            $tx_stmt->close();
        }

        $conn->commit();
    } catch (Exception $e) {
        $conn->rollback();
        header("Location: edit_withdrawal.php?token=" . urlencode($token) . "&error=" . urlencode($e->getMessage()));
        exit;
    }

    // Send email notification after DB commit
    $mail = new PHPMailer();
    $mail->isSMTP();
    $mail->Host = 'mail.mapleafcapital.com';
    $mail->SMTPAuth = true;
    $mail->Username = 'notification@mapleafcapital.com';
    $mail->Password = 'MAPLEAFcapital2026@@$$';
    $mail->SMTPSecure = 'ssl';
    $mail->Port = 465;

    $mail->setFrom('notification@mapleafcapital.com', 'Mapleaf Capital.');
    $mail->addAddress($email, $username);
    $mail->isHTML(true);

    $formatted_amount = number_format($withdrawal_amount, 2);

    if ($status === 'Approved') {
        $mail->Subject = "Withdrawal Approved - Trust Vault Global";
        $mail->Body = "
        <div style='font-family: Arial, sans-serif;'>
            <h3>Dear " . htmlspecialchars($username) . ",</h3>
            <p>Your Withdrawal of <strong>\$$formatted_amount</strong> has been <span style='color:green;'>approved</span>.</p>
            <p>Thank you for trusting Trust Vault Global.</p>
            <p style='color:#2e95c4;'>Regards,<br>Trust Vault Global Team</p>
        </div>
        ";
    } elseif ($status === 'Rejected') {
        $mail->Subject = "Withdrawal Rejected - Trust Vault Global";
        $mail->Body = "
        <div style='font-family: Arial, sans-serif;'>
            <h3>Dear " . htmlspecialchars($username) . ",</h3>
            <p>We regret to inform you that your Withdrawal of <strong>\$$formatted_amount</strong> has been <span style='color:red;'>rejected</span>.</p>
            <p>Please contact our support for further assistance.</p>
            <p style='color:#2e95c4;'>Regards,<br>Trust Vault Global Team</p>
        </div>
        ";
    }

    $mail->send();

    header("Location: edit_withdrawal.php?token=" . urlencode($token) . "&success=1");
    exit;
}
