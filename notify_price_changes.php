<?php
// notify_price_changes.php - Compare today's vs yesterday's prices and send Slack notification
// Called by an external job/cron once daily AFTER check.php has finished.

header('Content-Type: text/plain; charset=utf-8');
require_once 'db.php';

// --- Configuration (loaded from config.php) ---
$configFile = __DIR__ . '/config.php';
if (!file_exists($configFile)) {
    echo "ERROR: config.php not found. Create it with SLACK_BOT_TOKEN and SLACK_CHANNEL.\n";
    echo "Example:\n  <?php\n  define('SLACK_BOT_TOKEN', 'xoxb-your-token');\n  define('SLACK_CHANNEL', '@your-username');\n";
    exit(1);
}
require_once $configFile;

$slackBotToken = SLACK_BOT_TOKEN;
$slackChannel  = SLACK_CHANNEL;

// --- Helper: normalize price string to a comparable float ---
function normalizePrice($raw) {
    $cleaned = preg_replace('/\s+/', '', $raw);       // "1 699" -> "1699"
    $cleaned = str_replace(',', '.', $cleaned);        // "1699,50" -> "1699.50"
    $cleaned = preg_replace('/[^0-9.]/', '', $cleaned);
    return (float) $cleaned;
}

// --- Helper: format price for display ---
function formatPrice($raw) {
    return trim($raw) . ' Kč';
}

// --- Helper: send Slack message via Bot API ---
function sendSlackMessage($token, $channel, $text) {
    $payload = json_encode([
        'channel' => $channel,
        'text'    => $text,
    ], JSON_UNESCAPED_UNICODE);

    $ch = curl_init();
    curl_setopt_array($ch, [
        CURLOPT_URL            => 'https://www.slack.com/api/chat.postMessage',
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 30,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $payload,
        CURLOPT_HTTPHEADER     => [
            'Authorization: Bearer ' . $token,
            'Content-Type: application/json; charset=utf-8',
        ],
    ]);

    $response = curl_exec($ch);
    $error    = curl_error($ch);

    if ($error) {
        echo "Slack cURL error: $error\n";
        return false;
    }

    $data = json_decode($response, true);
    if (!empty($data['ok'])) {
        echo "Slack message sent successfully.\n";
        return true;
    } else {
        echo "Slack API error: " . ($data['error'] ?? 'unknown') . "\n";
        echo "Response: $response\n";
        return false;
    }
}

// --- Main: detect price changes ---
echo "[" . date('Y-m-d H:i:s') . "] Starting price change detection...\n";

// Get the two most recent distinct check dates
$datesStmt = $db->query("SELECT DISTINCT check_date FROM price_history ORDER BY check_date DESC LIMIT 2");
$dates = $datesStmt->fetchAll(PDO::FETCH_COLUMN);

if (count($dates) < 2) {
    echo "Not enough price history data (need at least 2 different dates). Found: " . count($dates) . "\n";
    echo "Done. No notification sent.\n";
    exit;
}

$today     = $dates[0];
$yesterday = $dates[1];
echo "Comparing: $today (latest) vs $yesterday (previous)\n";

// Fetch prices for both dates, joined with product and store names
$sql = "
    SELECT
        ph_new.product_id,
        ph_new.store_id,
        p.name AS product_name,
        s.name AS store_name,
        ph_old.price AS old_price,
        ph_new.price AS new_price
    FROM price_history ph_new
    JOIN price_history ph_old
        ON ph_old.product_id = ph_new.product_id
        AND ph_old.store_id = ph_new.store_id
        AND ph_old.check_date = :yesterday
    JOIN products p ON p.id = ph_new.product_id
    JOIN stores s ON s.id = ph_new.store_id
    WHERE ph_new.check_date = :today
";

$stmt = $db->prepare($sql);
$stmt->execute([':today' => $today, ':yesterday' => $yesterday]);
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

$changes = [];
$unchanged = 0;

foreach ($rows as $row) {
    $oldNorm = normalizePrice($row['old_price']);
    $newNorm = normalizePrice($row['new_price']);

    if ($oldNorm !== $newNorm) {
        $diff = $newNorm - $oldNorm;
        $pct  = $oldNorm > 0 ? round(($diff / $oldNorm) * 100, 1) : 0;

        $changes[] = [
            'product'   => $row['product_name'],
            'store'     => $row['store_name'],
            'old_price' => $row['old_price'],
            'new_price' => $row['new_price'],
            'diff'      => $diff,
            'pct'       => $pct,
        ];

        $arrow = $diff > 0 ? '↑' : '↓';
        echo "  CHANGED: {$row['product_name']} @ {$row['store_name']}: "
            . formatPrice($row['old_price']) . " → " . formatPrice($row['new_price'])
            . " ($arrow " . abs($pct) . "%)\n";
    } else {
        $unchanged++;
    }
}

echo "Summary: " . count($changes) . " changed, $unchanged unchanged.\n";

// --- Send Slack notification if there are changes ---
if (empty($changes)) {
    echo "No price changes detected. No notification sent.\n";
    echo "Done.\n";
    exit;
}

// Build Slack message
$lines = [];
$lines[] = "🔔 *Hlídač cen — změny ze dne $today*";
$lines[] = "_(porovnání s $yesterday)_";
$lines[] = "";

foreach ($changes as $c) {
    $arrow = $c['diff'] > 0 ? '📈' : '📉';
    $sign  = $c['diff'] > 0 ? '+' : '';
    $lines[] = "$arrow *{$c['product']}* ({$c['store']})";
    $lines[] = "    " . formatPrice($c['old_price']) . " → " . formatPrice($c['new_price'])
        . "  ({$sign}{$c['pct']}%)";
}

$lines[] = "";
$lines[] = "Celkem " . count($changes) . " " . (count($changes) === 1 ? 'změna' : (count($changes) < 5 ? 'změny' : 'změn')) . ".";

$message = implode("\n", $lines);
echo "\n--- Slack message ---\n$message\n--- end ---\n\n";

sendSlackMessage($slackBotToken, $slackChannel, $message);

echo "Done.\n";
