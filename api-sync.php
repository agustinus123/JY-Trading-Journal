<?php
// api-sync.php
header('Content-Type: application/json; charset=utf-8');
header('X-LiteSpeed-Cache-Control: no-cache');

// Tangkap semua error agar tampil jelas sebagai JSON jika terjadi masalah
set_error_handler(function($severity, $message, $file, $line) {
    throw new ErrorException($message, 0, $severity, $file, $line);
});

try {
    require_once __DIR__ . '/config.php';

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode(['status' => 'error', 'message' => 'Method Not Allowed']);
        exit;
    }

    // Baca payload JSON
    $raw_input = file_get_contents('php://input');
    $data = json_decode($raw_input, true);

    // Ambil token dari Query URL (?token=...), Body JSON, atau Header (Anti-strip OpenLiteSpeed)
    $client_token = $_GET['token'] 
        ?? ($data['token'] ?? '') 
        ?? ($_SERVER['HTTP_X_JY_TOKEN'] ?? '');

    if (!hash_equals(JY_API_TOKEN, (string)$client_token)) {
        http_response_code(401);
        echo json_encode(['status' => 'error', 'message' => 'Unauthorized Token']);
        exit;
    }

    if (!$data || !isset($data['account']['account_number'])) {
        http_response_code(400);
        echo json_encode(['status' => 'error', 'message' => 'Invalid JSON Payload']);
        exit;
    }

    $pdo = jy_get_db();
    $pdo->exec("CREATE TABLE IF NOT EXISTS jy_pending_orders (
        ticket BIGINT UNSIGNED NOT NULL,
        account_number BIGINT NOT NULL,
        symbol VARCHAR(30) NOT NULL,
        type VARCHAR(20) NOT NULL,
        volume DECIMAL(12,2) NOT NULL DEFAULT 0,
        setup_time DATETIME NOT NULL,
        price DECIMAL(20,8) NOT NULL DEFAULT 0,
        sl DECIMAL(20,8) NOT NULL DEFAULT 0,
        tp DECIMAL(20,8) NOT NULL DEFAULT 0,
        PRIMARY KEY (ticket, account_number),
        KEY idx_pending_account_time (account_number, setup_time)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->beginTransaction();

    $acc = $data['account'];
    $account_number = (int)$acc['account_number'];

    // A. Simpan / Update Info Akun
    $sql_acc = "INSERT INTO jy_accounts 
        (account_number, account_name, broker, server, currency, leverage, is_cent, initial_deposit, total_deposit, total_withdrawal, balance, equity, margin, free_margin, margin_level, last_updated)
        VALUES (:acc_num, :name, :broker, :server, :curr, :lev, :is_cent, :init_dep, :tot_dep, :tot_wd, :bal, :eq, :mar, :fmar, :mlev, NOW())
        ON DUPLICATE KEY UPDATE
        account_name = VALUES(account_name),
        broker = VALUES(broker),
        server = VALUES(server),
        currency = VALUES(currency),
        leverage = VALUES(leverage),
        initial_deposit = VALUES(initial_deposit),
        total_deposit = VALUES(total_deposit),
        total_withdrawal = VALUES(total_withdrawal),
        balance = VALUES(balance),
        equity = VALUES(equity),
        margin = VALUES(margin),
        free_margin = VALUES(free_margin),
        margin_level = VALUES(margin_level),
        last_updated = NOW()";

    $stmt_acc = $pdo->prepare($sql_acc);
    $stmt_acc->execute([
        ':acc_num'  => $account_number,
        ':name'     => substr(trim($acc['account_name'] ?? 'Trader'), 0, 100),
        ':broker'   => substr(trim($acc['broker'] ?? 'Broker'), 0, 100),
        ':server'   => substr(trim($acc['server'] ?? ''), 0, 100),
        ':curr'     => substr(trim($acc['currency'] ?? 'USC'), 0, 10),
        ':lev'      => (int)($acc['leverage'] ?? 100),
        ':is_cent'  => (int)($acc['is_cent'] ?? 1),
        ':init_dep' => (float)($acc['initial_deposit'] ?? 0),
        ':tot_dep'  => (float)($acc['total_deposit'] ?? 0),
        ':tot_wd'   => (float)($acc['total_withdrawal'] ?? 0),
        ':bal'      => (float)($acc['balance'] ?? 0),
        ':eq'       => (float)($acc['equity'] ?? 0),
        ':mar'      => (float)($acc['margin'] ?? 0),
        ':fmar'     => (float)($acc['free_margin'] ?? 0),
        ':mlev'     => (float)($acc['margin_level'] ?? 0),
    ]);

    // B. Sinkronisasi Open Positions
    $stmt_del_open = $pdo->prepare("DELETE FROM jy_open_positions WHERE account_number = :acc_num");
    $stmt_del_open->execute([':acc_num' => $account_number]);

    if (!empty($data['open_positions']) && is_array($data['open_positions'])) {
        $sql_open = "INSERT INTO jy_open_positions 
            (ticket, account_number, symbol, type, volume, open_time, open_price, current_price, sl, tp, swap, profit)
            VALUES (:ticket, :acc_num, :symbol, :type, :vol, :otime, :oprice, :cprice, :sl, :tp, :swap, :profit)";
        $stmt_open = $pdo->prepare($sql_open);

        foreach ($data['open_positions'] as $pos) {
            $stmt_open->execute([
                ':ticket'  => (int)$pos['ticket'],
                ':acc_num' => $account_number,
                ':symbol'  => substr(trim($pos['symbol']), 0, 30),
                ':type'    => strtoupper($pos['type']) === 'SELL' ? 'SELL' : 'BUY',
                ':vol'     => (float)$pos['volume'],
                ':otime'   => $pos['open_time'],
                ':oprice'  => (float)$pos['open_price'],
                ':cprice'  => (float)$pos['current_price'],
                ':sl'      => (float)($pos['sl'] ?? 0),
                ':tp'      => (float)($pos['tp'] ?? 0),
                ':swap'    => (float)($pos['swap'] ?? 0),
                ':profit'  => (float)($pos['profit'] ?? 0),
            ]);
        }
    }

    // C. Sinkronisasi Pending Orders
    $stmt_del_pending = $pdo->prepare("DELETE FROM jy_pending_orders WHERE account_number = :acc_num");
    $stmt_del_pending->execute([':acc_num' => $account_number]);

    if (!empty($data['pending_orders']) && is_array($data['pending_orders'])) {
        $stmt_pending = $pdo->prepare("INSERT INTO jy_pending_orders
            (ticket, account_number, symbol, type, volume, setup_time, price, sl, tp)
            VALUES (:ticket, :acc_num, :symbol, :type, :vol, :setup, :price, :sl, :tp)");
        foreach ($data['pending_orders'] as $order) {
            $stmt_pending->execute([
                ':ticket' => (int)$order['ticket'],
                ':acc_num' => $account_number,
                ':symbol' => substr(trim($order['symbol'] ?? ''), 0, 30),
                ':type' => substr(strtoupper(trim($order['type'] ?? '')), 0, 20),
                ':vol' => (float)($order['volume'] ?? 0),
                ':setup' => $order['setup_time'],
                ':price' => (float)($order['price'] ?? 0),
                ':sl' => (float)($order['sl'] ?? 0),
                ':tp' => (float)($order['tp'] ?? 0),
            ]);
        }
    }

    // C. Simpan / Update Closed Trades
    if (!empty($data['closed_trades']) && is_array($data['closed_trades'])) {
        $sql_trade = "INSERT INTO jy_trades 
            (ticket, account_number, symbol, type, volume, open_time, close_time, open_price, close_price, sl, tp, commission, swap, profit, pips, duration_seconds, comment)
            VALUES (:ticket, :acc_num, :symbol, :type, :vol, :otime, :ctime, :oprice, :cprice, :sl, :tp, :comm, :swap, :profit, :pips, :dur, :comment)
            ON DUPLICATE KEY UPDATE
            close_time = VALUES(close_time),
            close_price = VALUES(close_price),
            commission = VALUES(commission),
            swap = VALUES(swap),
            profit = VALUES(profit),
            pips = VALUES(pips),
            duration_seconds = VALUES(duration_seconds)";
        $stmt_trade = $pdo->prepare($sql_trade);

        foreach ($data['closed_trades'] as $tr) {
            $stmt_trade->execute([
                ':ticket'  => (int)$tr['ticket'],
                ':acc_num' => $account_number,
                ':symbol'  => substr(trim($tr['symbol']), 0, 30),
                ':type'    => strtoupper($tr['type']) === 'SELL' ? 'SELL' : 'BUY',
                ':vol'     => (float)$tr['volume'],
                ':otime'   => $tr['open_time'],
                ':ctime'   => $tr['close_time'],
                ':oprice'  => (float)$tr['open_price'],
                ':cprice'  => (float)$tr['close_price'],
                ':sl'      => (float)($tr['sl'] ?? 0),
                ':tp'      => (float)($tr['tp'] ?? 0),
                ':comm'    => (float)($tr['commission'] ?? 0),
                ':swap'    => (float)($tr['swap'] ?? 0),
                ':profit'  => (float)$tr['profit'],
                ':pips'    => (float)($tr['pips'] ?? 0),
                ':dur'     => (int)($tr['duration_seconds'] ?? 0),
                ':comment' => substr(trim($tr['comment'] ?? ''), 0, 255),
            ]);
        }
    }

    // D. Simpan / Update Riwayat Deposit & Withdrawal
    if (!empty($data['balance_ops']) && is_array($data['balance_ops'])) {
        $sql_bal = "INSERT INTO jy_balance_ops 
            (ticket, account_number, type, amount, op_time, comment)
            VALUES (:ticket, :acc_num, :type, :amount, :op_time, :comment)
            ON DUPLICATE KEY UPDATE
            amount = VALUES(amount),
            op_time = VALUES(op_time),
            comment = VALUES(comment)";
        $stmt_bal = $pdo->prepare($sql_bal);

        foreach ($data['balance_ops'] as $op) {
            $stmt_bal->execute([
                ':ticket'  => (int)$op['ticket'],
                ':acc_num' => $account_number,
                ':type'    => strtoupper($op['type']) === 'WITHDRAWAL' ? 'WITHDRAWAL' : 'DEPOSIT',
                ':amount'  => (float)$op['amount'],
                ':op_time' => $op['op_time'],
                ':comment' => substr(trim($op['comment'] ?? ''), 0, 255),
            ]);
        }
    }

    $pdo->commit();
    @file_put_contents(__DIR__ . '/last_sync.txt', microtime(true));

    echo json_encode([
        'status'        => 'success',
        'message'       => 'Sync completed',
        'synced_trades' => count($data['closed_trades'] ?? []),
        'synced_open'   => count($data['open_positions'] ?? []),
        'synced_pending' => count($data['pending_orders'] ?? []),
        'synced_bal'    => count($data['balance_ops'] ?? [])
    ]);

} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    http_response_code(500);
    echo json_encode([
        'status'  => 'error',
        'message' => $e->getMessage(),
        'line'    => $e->getLine()
    ]);
}