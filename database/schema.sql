-- JY Trading Journal database schema
-- Run this after creating the jy_trading_journal database.
-- To use a different database name, change the USE statement and config.php.

USE jy_trading_journal;

CREATE TABLE IF NOT EXISTS jy_accounts (
    account_number BIGINT NOT NULL PRIMARY KEY,
    account_name VARCHAR(100) NOT NULL DEFAULT 'Trader',
    broker VARCHAR(100) NOT NULL DEFAULT 'Broker',
    server VARCHAR(100) NOT NULL DEFAULT '',
    currency VARCHAR(10) NOT NULL DEFAULT 'USD',
    leverage INT NOT NULL DEFAULT 100,
    is_cent TINYINT(1) NOT NULL DEFAULT 0,
    initial_deposit DECIMAL(20,2) NOT NULL DEFAULT 0,
    total_deposit DECIMAL(20,2) NOT NULL DEFAULT 0,
    total_withdrawal DECIMAL(20,2) NOT NULL DEFAULT 0,
    balance DECIMAL(20,2) NOT NULL DEFAULT 0,
    equity DECIMAL(20,2) NOT NULL DEFAULT 0,
    margin DECIMAL(20,2) NOT NULL DEFAULT 0,
    free_margin DECIMAL(20,2) NOT NULL DEFAULT 0,
    margin_level DECIMAL(20,2) NOT NULL DEFAULT 0,
    last_updated DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_accounts_last_updated (last_updated)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS jy_open_positions (
    ticket BIGINT UNSIGNED NOT NULL,
    account_number BIGINT NOT NULL,
    symbol VARCHAR(30) NOT NULL,
    type VARCHAR(10) NOT NULL,
    volume DECIMAL(12,2) NOT NULL DEFAULT 0,
    open_time DATETIME NOT NULL,
    open_price DECIMAL(20,8) NOT NULL DEFAULT 0,
    current_price DECIMAL(20,8) NOT NULL DEFAULT 0,
    sl DECIMAL(20,8) NOT NULL DEFAULT 0,
    tp DECIMAL(20,8) NOT NULL DEFAULT 0,
    swap DECIMAL(20,2) NOT NULL DEFAULT 0,
    profit DECIMAL(20,2) NOT NULL DEFAULT 0,
    PRIMARY KEY (ticket, account_number),
    KEY idx_open_account_time (account_number, open_time)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS jy_pending_orders (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS jy_trades (
    ticket BIGINT UNSIGNED NOT NULL,
    account_number BIGINT NOT NULL,
    symbol VARCHAR(30) NOT NULL,
    type VARCHAR(10) NOT NULL,
    volume DECIMAL(12,2) NOT NULL DEFAULT 0,
    open_time DATETIME NOT NULL,
    close_time DATETIME NOT NULL,
    open_price DECIMAL(20,8) NOT NULL DEFAULT 0,
    close_price DECIMAL(20,8) NOT NULL DEFAULT 0,
    sl DECIMAL(20,8) NOT NULL DEFAULT 0,
    tp DECIMAL(20,8) NOT NULL DEFAULT 0,
    commission DECIMAL(20,2) NOT NULL DEFAULT 0,
    swap DECIMAL(20,2) NOT NULL DEFAULT 0,
    profit DECIMAL(20,2) NOT NULL DEFAULT 0,
    pips DECIMAL(20,2) NOT NULL DEFAULT 0,
    duration_seconds INT NOT NULL DEFAULT 0,
    comment VARCHAR(255) NOT NULL DEFAULT '',
    PRIMARY KEY (ticket, account_number),
    KEY idx_trades_account_close (account_number, close_time)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS jy_balance_ops (
    ticket BIGINT UNSIGNED NOT NULL,
    account_number BIGINT NOT NULL,
    type VARCHAR(20) NOT NULL,
    amount DECIMAL(20,2) NOT NULL DEFAULT 0,
    op_time DATETIME NOT NULL,
    comment VARCHAR(255) NOT NULL DEFAULT '',
    PRIMARY KEY (ticket, account_number),
    KEY idx_balance_account_time (account_number, op_time)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
