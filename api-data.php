<?php
// api-data.php
header('Content-Type: application/json; charset=utf-8');
header('X-LiteSpeed-Cache-Control: no-cache');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
require_once __DIR__ . '/config.php';

$pdo = jy_get_db();

$stmt_accounts = $pdo->query("SELECT account_number, account_name, broker, server, currency, leverage, last_updated FROM jy_accounts ORDER BY last_updated DESC");
$accounts = $stmt_accounts->fetchAll();

$acc_num = isset($_GET['account']) ? (int)$_GET['account'] : 0;
if ($acc_num > 0) {
    $stmt = $pdo->prepare("SELECT *, UNIX_TIMESTAMP(last_updated) AS last_updated_epoch FROM jy_accounts WHERE account_number = ?");
    $stmt->execute([$acc_num]);
    $account = $stmt->fetch();
}
if (empty($account)) {
    $stmt = $pdo->query("SELECT *, UNIX_TIMESTAMP(last_updated) AS last_updated_epoch FROM jy_accounts ORDER BY last_updated DESC LIMIT 1");
    $account = $stmt->fetch();
}

if (!$account) {
    echo json_encode(['status' => 'empty', 'message' => 'Belum ada data akun. Pastikan EA MT5 sudah sync.']);
    exit;
}

$acc_id = (int)$account['account_number'];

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

// Ambil Open Positions
$stmt_open =$pdo->prepare("SELECT * FROM jy_open_positions WHERE account_number = ? ORDER BY open_time DESC");
$stmt_open->execute([$acc_id]);
$open_positions =$stmt_open->fetchAll();

$stmt_pending = $pdo->prepare("SELECT * FROM jy_pending_orders WHERE account_number = ? ORDER BY setup_time DESC");
$stmt_pending->execute([$acc_id]);
$pending_orders = $stmt_pending->fetchAll();


// Ambil Closed Trades
$stmt_trades =$pdo->prepare("SELECT * FROM jy_trades WHERE account_number = ? ORDER BY close_time ASC, ticket ASC");
$stmt_trades->execute([$acc_id]);
$trades =$stmt_trades->fetchAll();

// Ambil Riwayat Deposit & Withdrawal
$stmt_bal =$pdo->prepare("SELECT * FROM jy_balance_ops WHERE account_number = ? ORDER BY op_time DESC, ticket DESC");
$stmt_bal->execute([$acc_id]);
$balance_ops =$stmt_bal->fetchAll();

// =========================================================================
// KALKULASI METRIK STATISTIK ALA MQL5
// =========================================================================
$total_trades = count($trades);$win_trades = 0;
$loss_trades = 0;
$gross_profit = 0.0;
$gross_loss = 0.0;
$net_profit = 0.0;
$best_trade = 0.0;
$worst_trade = 0.0;
$total_duration = 0;
$long_trades = 0;
$long_wins = 0;
$short_trades = 0;
$short_wins = 0;
$total_pips = 0.0;
$total_lots = 0.0;

$cur_win_streak = 0;
$cur_win_money = 0.0;
$max_consec_wins = 0;
$max_consec_wins_money = 0.0;
$max_profit_streak_money = 0.0;
$max_profit_streak_count = 0;

$cur_loss_streak = 0;
$cur_loss_money = 0.0;
$max_consec_losses = 0;
$max_consec_losses_money = 0.0;
$max_loss_streak_money = 0.0;
$max_loss_streak_count = 0;

$init_dep = (float)$account['initial_deposit'];
if ($init_dep <= 0) {$sum_all_profit = 0.0;
    foreach ($trades as$t) {
        $sum_all_profit += (float)$t['profit'] + (float)$t['commission'] + (float)$t['swap'];
    }
    $init_dep = max(1, (float)$account['balance'] -$sum_all_profit);
}

$running_balance =$init_dep;
$peak_balance =$init_dep;
$max_dd_abs = 0.0;
$max_dd_rel = 0.0;

$curve = [
    [
        'index' => 0,
        'date' => 'Start',
        'balance' => round($init_dep, 2),
        'growth' => 0.0,
        'profit' => 0.0,
        'symbol' => 'Initial Deposit'
    ]
];

$symbols_map = [];$returns_list = [];

foreach ($trades as $idx =>$t) {
    $net = (float)$t['profit'] + (float)$t['commission'] + (float)$t['swap'];
    $vol = (float)$t['volume'];
    $dur = (int)$t['duration_seconds'];
    $sym =$t['symbol'];
    $type =$t['type'];

    $net_profit +=$net;
    $total_pips += (float)$t['pips'];
    $total_lots +=$vol;
    $total_duration +=$dur;

    if ($init_dep > 0) {$returns_list[] = ($net / $init_dep) * 100;
    }

    if ($type === 'BUY') {$long_trades++;
        if ($net >= 0)$long_wins++;
    } else {
        $short_trades++;
        if ($net >= 0)$short_wins++;
    }

    if ($net >= 0) {$win_trades++;
        $gross_profit +=$net;
        if ($net >$best_trade) $best_trade =$net;

        $cur_win_streak++;
        $cur_win_money +=$net;
        if ($cur_win_streak >$max_consec_wins) {
            $max_consec_wins =$cur_win_streak;
            $max_consec_wins_money =$cur_win_money;
        }
        if ($cur_win_money >$max_profit_streak_money) {
            $max_profit_streak_money =$cur_win_money;
            $max_profit_streak_count =$cur_win_streak;
        }
        $cur_loss_streak = 0;
        $cur_loss_money = 0.0; } else {$loss_trades++;
        $gross_loss += abs($net);
        if ($net <$worst_trade) $worst_trade =$net;

        $cur_loss_streak++;
        $cur_loss_money += abs($net);
        if ($cur_loss_streak >$max_consec_losses) {
            $max_consec_losses =$cur_loss_streak;
            $max_consec_losses_money =$cur_loss_money;
        }
        if ($cur_loss_money >$max_loss_streak_money) {
            $max_loss_streak_money =$cur_loss_money;
            $max_loss_streak_count =$cur_loss_streak;
        }
        $cur_win_streak = 0;
        $cur_win_money = 0.0;
    }

    $running_balance +=$net;
    if ($running_balance >$peak_balance) {
        $peak_balance =$running_balance;
    }
    $dd_abs = $peak_balance -$running_balance;
    $dd_rel = ($peak_balance > 0) ? ($dd_abs / $peak_balance) * 100 : 0;

    if ($dd_abs >$max_dd_abs) $max_dd_abs =$dd_abs;
    if ($dd_rel >$max_dd_rel) $max_dd_rel =$dd_rel;

    $growth_pct = ($init_dep > 0) ? (($running_balance - $init_dep) /$init_dep) * 100 : 0;

    $curve[] = [
        'index' => $idx + 1, 'date' => date('d M H:i', strtotime($t['close_time'])),
        'balance' => round($running_balance, 2), 'growth' => round($growth_pct, 2),
        'profit' => round($net, 2), 'symbol' =>$sym
    ];

    if (!isset($symbols_map[$sym])) {
        $symbols_map[$sym] = [
            'symbol' => $sym,
            'trades' => 0,
            'wins' => 0,
            'lots' => 0.0,
            'pips' => 0.0,
            'profit' => 0.0
        ];
    }
    $symbols_map[$sym]['trades']++;
    if ($net >= 0)$symbols_map[$sym]['wins']++;$symbols_map[$sym]['lots'] +=$vol;
    $symbols_map[$sym]['pips'] += (float)$t['pips'];$symbols_map[$sym]['profit'] +=$net;
}

$win_rate =$total_trades > 0 ? ($win_trades / $total_trades) * 100 : 0;
$loss_rate =$total_trades > 0 ? ($loss_trades / $total_trades) * 100 : 0;
$profit_factor = $gross_loss > 0 ? ($gross_profit / $gross_loss) : ($gross_profit > 0 ? 99.99 : 0);
$expected_payoff =$total_trades > 0 ? ($net_profit / $total_trades) : 0;
$avg_profit =$win_trades > 0 ? ($gross_profit / $win_trades) : 0;
$avg_loss =$loss_trades > 0 ? (-$gross_loss / $loss_trades) : 0;
$recovery_factor =$max_dd_abs > 0 ? ($net_profit / $max_dd_abs) : 0;
$total_growth =$init_dep > 0 ? (($net_profit / $init_dep) * 100) : 0;
$avg_holding_sec =$total_trades > 0 ? round($total_duration / $total_trades) : 0;

$sharpe_ratio = 0.0;
if (count($returns_list) > 1) {
    $mean_ret = array_sum($returns_list) / count($returns_list);$variance = 0.0;
    foreach ($returns_list as$r) {
        $variance += pow($r - $mean_ret, 2); }$std_dev = sqrt($variance / (count($returns_list) - 1));
    if ($std_dev > 0) {$sharpe_ratio = $mean_ret / $std_dev;
    }
}

usort($symbols_map, function($a,$b) {
    return $b['trades'] <=>$a['trades'];
});
$history_desc = array_reverse($trades);

echo json_encode([
    'status' => 'success',
    'account' => $account,
    'accounts' => $accounts,
    'stats' => [
        'initial_deposit' => round($init_dep, 2), 'total_deposit' => round((float)$account['total_deposit'], 2),
        'total_withdrawal' => round((float)$account['total_withdrawal'], 2), 'net_profit' => round($net_profit, 2),
        'gross_profit' => round($gross_profit, 2), 'gross_loss' => round(-$gross_loss, 2),
        'total_growth' => round($total_growth, 2), 'total_trades' =>$total_trades,
        'win_trades' => $win_trades,
        'loss_trades' => $loss_trades,
        'win_rate' => round($win_rate, 2),
        'loss_rate' => round($loss_rate, 2), 'profit_factor' => round($profit_factor, 2),
        'expected_payoff' => round($expected_payoff, 2), 'recovery_factor' => round($recovery_factor, 2),
        'sharpe_ratio' => round($sharpe_ratio, 2), 'best_trade' => round($best_trade, 2),
        'worst_trade' => round($worst_trade, 2), 'avg_profit' => round($avg_profit, 2),
        'avg_loss' => round($avg_loss, 2), 'max_dd_abs' => round($max_dd_abs, 2),
        'max_dd_rel' => round($max_dd_rel, 2), 'long_trades' =>$long_trades,
        'long_wins' => $long_wins,
        'long_win_rate' => $long_trades > 0 ? round(($long_wins / $long_trades) * 100, 1) : 0, 'short_trades' =>$short_trades,
        'short_wins' => $short_wins,
        'short_win_rate' => $short_trades > 0 ? round(($short_wins / $short_trades) * 100, 1) : 0, 'max_consec_wins' =>$max_consec_wins,
        'max_consec_wins_money' => round($max_consec_wins_money, 2),
        'max_profit_streak_money' => round($max_profit_streak_money, 2), 'max_profit_streak_count' =>$max_profit_streak_count,
        'max_consec_losses' => $max_consec_losses,
        'max_consec_losses_money' => round(-$max_consec_losses_money, 2),
        'max_loss_streak_money' => round(-$max_loss_streak_money, 2), 'max_loss_streak_count' =>$max_loss_streak_count,
        'avg_holding_sec' => $avg_holding_sec,
        'total_pips' => round($total_pips, 1),
        'total_lots' => round($total_lots, 2), 'floating_profit' => round((float)$account['equity'] - (float)$account['balance'], 2) ], 'curve' =>$curve,
    'open_positions' => $open_positions,
    'pending_orders' => $pending_orders,
    'history' => $history_desc,
    'symbols' => $symbols_map,
    'balance_ops' => $balance_ops
]);
