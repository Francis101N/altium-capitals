<?php
if (php_sapi_name() === 'cli') {
    $_SERVER['HTTP_HOST']   = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $_SERVER['REQUEST_URI'] = $_SERVER['REQUEST_URI'] ?? '/cron/accrue_daily_profit.php';
}
// require_once(__DIR__ . '/../connect.php');

date_default_timezone_set('Africa/Lagos');

require_once(__DIR__ . '/../connect.php');
require_once(__DIR__ . '/../PHPMailer/PHPMailerAutoload.php');

$planDefaults = [
    'Starter Plan' => ['rate' => 0.0200, 'days' => 6],
    'Growth Plan'  => ['rate' => 0.0350, 'days' => 12],
    'Premium Plan' => ['rate' => 0.0500, 'days' => 20],
];

/**
 * Send daily profit notification only after the database transaction commits.
 */
function sendDailyProfitEmail(array $item): bool
{
    $mail = new PHPMailer(true);

    try {
        $mail->isSMTP();
        $mail->Host       = 'mail.mapleafcapital.com';
        $mail->SMTPAuth   = true;
        $mail->Username   = 'notification@mapleafcapital.com';
        $mail->Password   = 'MAPLEAFcapital2026@@$$';
        $mail->SMTPSecure = 'ssl';
        $mail->Port       = 465;

        $mail->setFrom('notification@mapleafcapital.com', 'Mapleaf Capital');
        $mail->addAddress($item['email'], $item['username']);
        $mail->isHTML(true);

        $usernameSafe = htmlspecialchars($item['username'], ENT_QUOTES, 'UTF-8');
        $packageSafe  = htmlspecialchars($item['package'], ENT_QUOTES, 'UTF-8');
        $refSafe      = htmlspecialchars($item['reference'], ENT_QUOTES, 'UTF-8');
        $amountFmt    = number_format((float)$item['amount'], 2);
        $totalPaidFmt = number_format((float)$item['total_profit_paid'], 2);
        $dayNum       = (int)$item['day_num'];
        $durationDays = (int)$item['duration_days'];
        $cycleLabel   = $durationDays > 0 ? "Day {$dayNum} of {$durationDays}" : "Day {$dayNum}";

        $mail->Subject = "Daily Profit Credited (+\$$amountFmt) - Mapleaf Capital";
        $mail->Body = "
        <div style='font-family: \"Plus Jakarta Sans\", Arial, sans-serif; max-width: 600px; margin: 0 auto; background-color: #ffffff; border: 1px solid #e2e8f0; border-radius: 12px; overflow: hidden;'>
            <div style='background-color: #0f172a; padding: 24px; text-align: center;'>
                <h2 style='color: #ffffff; margin: 0; font-size: 20px; font-weight: 700;'>Mapleaf Capital</h2>
                <span style='color: #10b981; font-size: 12px; font-weight: 600; text-transform: uppercase; letter-spacing: 1px;'>Daily Yield Payout</span>
            </div>
            <div style='padding: 32px; color: #334155; line-height: 1.6;'>
                <h3 style='color: #0f172a; margin-top: 0;'>Dear {$usernameSafe},</h3>
                <p style='font-size: 15px;'>Your 24-hour investment cycle has completed and your daily profit has been credited to your account balance.</p>

                <div style='background-color: #f8fafc; border-left: 4px solid #10b981; padding: 16px; margin: 20px 0; border-radius: 6px;'>
                    <table style='width: 100%; font-size: 14px;'>
                        <tr>
                            <td style='padding: 4px 0; color: #64748b;'><strong>Package:</strong></td>
                            <td style='padding: 4px 0; text-align: right; font-weight: 600; color: #0f172a;'>{$packageSafe}</td>
                        </tr>
                        <tr>
                            <td style='padding: 4px 0; color: #64748b;'><strong>Cycle Progress:</strong></td>
                            <td style='padding: 4px 0; text-align: right; font-weight: 600; color: #0f172a;'>{$cycleLabel}</td>
                        </tr>
                        <tr>
                            <td style='padding: 4px 0; color: #64748b;'><strong>Profit Credited:</strong></td>
                            <td style='padding: 4px 0; text-align: right; font-weight: 700; color: #10b981;'>+\${$amountFmt}</td>
                        </tr>
                        <tr>
                            <td style='padding: 4px 0; color: #64748b;'><strong>Total Profit Paid:</strong></td>
                            <td style='padding: 4px 0; text-align: right; font-weight: 600; color: #0f172a;'>\${$totalPaidFmt}</td>
                        </tr>
                        <tr>
                            <td style='padding: 4px 0; color: #64748b;'><strong>Reference:</strong></td>
                            <td style='padding: 4px 0; text-align: right; color: #475569;'>{$refSafe}</td>
                        </tr>
                    </table>
                </div>

                <p style='font-size: 14px; margin-bottom: 0;'>You can review this entry anytime in your transaction history on Mapleaf Capital.</p>
            </div>
            <div style='background-color: #f1f5f9; padding: 16px; text-align: center; border-top: 1px solid #e2e8f0; font-size: 12px; color: #64748b;'>
                Regards,<br>
                <strong style='color: #0f172a;'>Mapleaf Capital Executive Desk</strong>
            </div>
        </div>
        ";

        return $mail->send();
    } catch (Exception $e) {
        error_log("Daily ROI email failed for {$item['username']} ({$item['reference']}): " . $mail->ErrorInfo);
        return false;
    }
}

$notifications = [];
$creditedCount = 0;

$conn->begin_transaction();

try {
    $sql = "
        SELECT
            d.id AS deposit_id,
            d.username,
            d.package,
            d.payment_method,
            d.amount,
            d.profit AS fallback_profit,
            d.daily_rate,
            d.days_paid,
            d.duration_days,
            d.total_profit_paid,
            r.account_id,
            r.email
        FROM deposit d
        INNER JOIN registration r ON r.username = d.username
        WHERE d.status = 'Approved'
          AND d.approved_at IS NOT NULL
          AND (
              (d.duration_days > 0 AND d.days_paid < d.duration_days)
              OR (
                  d.duration_days = 0
                  AND d.package IN ('Starter Plan', 'Growth Plan', 'Premium Plan')
                  AND d.days_paid < CASE d.package
                      WHEN 'Starter Plan' THEN 6
                      WHEN 'Growth Plan' THEN 12
                      WHEN 'Premium Plan' THEN 20
                      ELSE 0
                  END
              )
          )
          AND TIMESTAMPDIFF(HOUR, COALESCE(d.last_profit_at, d.approved_at), NOW()) >= 24
        FOR UPDATE
    ";

    $result = $conn->query($sql);
    if (!$result) {
        throw new Exception($conn->error);
    }

    while ($row = $result->fetch_assoc()) {
        $depositId = (int)$row['deposit_id'];
        $username  = (string)$row['username'];
        $email     = trim((string)$row['email']);
        $accountId = (string)$row['account_id'];
        $package   = (string)$row['package'];
        $amount    = (float)$row['amount'];
        $daysPaid  = (int)$row['days_paid'];
        $duration  = (int)$row['duration_days'];
        $rate      = (float)$row['daily_rate'];

        if ($duration <= 0 && isset($planDefaults[$package])) {
            $duration = $planDefaults[$package]['days'];
        }
        if ($rate <= 0 && isset($planDefaults[$package])) {
            $rate = $planDefaults[$package]['rate'];
        }

        if ($duration > 0 && $daysPaid >= $duration) {
            continue;
        }

        $nextDay     = $daysPaid + 1;
        $dailyProfit = $rate > 0
            ? round($amount * $rate, 2)
            : round((float)$row['fallback_profit'], 2);

        if ($dailyProfit <= 0) {
            continue;
        }

        $reference = 'ROI-' . $depositId . '-D' . $nextDay;

        // Idempotency check in case a prior run committed transactions partially
        $chkStmt = $conn->prepare("SELECT id FROM transactions WHERE reference = ? LIMIT 1");
        if (!$chkStmt) {
            throw new Exception($conn->error);
        }
        $chkStmt->bind_param("s", $reference);
        $chkStmt->execute();
        $alreadyPaid = $chkStmt->get_result()->num_rows > 0;
        $chkStmt->close();
        if ($alreadyPaid) {
            continue;
        }

        $newTotalPaid = round((float)$row['total_profit_paid'] + $dailyProfit, 2);
        $currency     = $row['payment_method'] ?: 'USD';
        $description  = "Daily profit ({$package}) - Day {$nextDay}" . ($duration > 0 ? "/{$duration}" : "") . " for deposit #{$depositId}";

        // 1. Credit investor account_balance
        $balStmt = $conn->prepare("
            UPDATE registration
            SET account_balance = CAST(COALESCE(NULLIF(TRIM(account_balance), ''), '0') AS DECIMAL(18,2)) + ?
            WHERE username = ?
            LIMIT 1
        ");
        if (!$balStmt) {
            throw new Exception($conn->error);
        }
        $balStmt->bind_param("ds", $dailyProfit, $username);
        if (!$balStmt->execute() || $balStmt->affected_rows === 0) {
            throw new Exception("Failed to credit account_balance for {$username}.");
        }
        $balStmt->close();

        // 2. Advance deposit payout counter, total_profit_paid, and 24h anchor
        $depStmt = $conn->prepare("
            UPDATE deposit
            SET days_paid = ?,
                duration_days = ?,
                total_profit_paid = ?,
                last_profit_at = NOW()
            WHERE id = ?
            LIMIT 1
        ");
        if (!$depStmt) {
            throw new Exception($conn->error);
        }
        $depStmt->bind_param("iidi", $nextDay, $duration, $newTotalPaid, $depositId);
        if (!$depStmt->execute()) {
            throw new Exception($depStmt->error);
        }
        $depStmt->close();

        // 3. Record audit ledger entry
        $txStmt = $conn->prepare("
            INSERT INTO transactions (account_id, username, type, currency, amount, reference, description, created_at)
            VALUES (?, ?, 'daily_profit', ?, ?, ?, ?, NOW())
        ");
        if (!$txStmt) {
            throw new Exception($conn->error);
        }
        $txStmt->bind_param("sssdss", $accountId, $username, $currency, $dailyProfit, $reference, $description);
        if (!$txStmt->execute()) {
            throw new Exception($txStmt->error);
        }
        $txStmt->close();

        $creditedCount++;

        if ($email !== '') {
            $notifications[] = [
                'email'             => $email,
                'username'          => $username,
                'package'           => $package,
                'day_num'           => $nextDay,
                'duration_days'     => $duration,
                'amount'            => $dailyProfit,
                'total_profit_paid' => $newTotalPaid,
                'reference'         => $reference,
            ];
        }
    }

    $conn->commit();
} catch (Exception $e) {
    $conn->rollback();
    error_log("Daily ROI cron error: " . $e->getMessage());
    fwrite(STDERR, "ERROR: " . $e->getMessage() . PHP_EOL);
    exit(1);
}

$sentCount = 0;
foreach ($notifications as $item) {
    if (sendDailyProfitEmail($item)) {
        $sentCount++;
    }
}

echo "[" . date('Y-m-d H:i:s') . "] Credited {$creditedCount} payout(s); sent {$sentCount}/" . count($notifications) . " email(s)." . PHP_EOL;
