<?php
/**
 * ab_mysql_bars.php - 1-minute bars for AmiBroker (ODBC / ASCII), stored in MySQL.
 *
 * AmiBroker reads the view `ab_bars`:
 *   SQL query   : SELECT Symbol, Date, Open, High, Low, Close, Volume, OpenInt
 *                 FROM ab_bars WHERE Symbol='{SYMBOL}' ORDER BY Date ASC
 *   symbol list : SELECT DISTINCT Symbol FROM ab_bars ORDER BY Symbol
 *
 * Usage (PHP CLI):
 *   php ab_mysql_bars.php init
 *   php ab_mysql_bars.php backfill --days=30 [--symbols=BTCUSDT,ETHUSDT]
 *   php ab_mysql_bars.php update [--symbols=...]
 *   php ab_mysql_bars.php status
 */

const BINANCE_KLINES = 'https://fapi.binance.com/fapi/v1/klines';
const DB_HOST = '127.0.0.1';
const DB_PORT = 3306;
const DB_NAME = 'instantcharts';
const DB_USER = 'root';
const DB_PASS = 'gthdsq';

function db(): mysqli
{
    $m = @new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);
    if ($m->connect_errno) {
        fwrite(STDERR, "MySQL connect failed: {$m->connect_error}\n");
        exit(2);
    }
    $m->set_charset('utf8mb4');
    return $m;
}

function http_get(string $url): string
{
    $ctx = stream_context_create([
        'ssl'  => ['verify_peer' => false, 'verify_peer_name' => false],
        'http' => ['timeout' => 25, 'header' => "User-Agent: ab-bridge/1.0\r\n"],
    ]);
    $body = @file_get_contents($url, false, $ctx);
    if ($body === false) {
        $e = error_get_last();
        throw new RuntimeException('HTTP failed: ' . ($url ?? '') . ' ' . ($e['message'] ?? 'unknown'));
    }
    return $body;
}

/** @return array<int, array{symbol:string,ts:string,open:string,high:string,low:string,close:string,volume:string,trades:int}> */
function fetch_klines(string $symbol, int $startMs, int $limit = 1500): array
{
    $url = BINANCE_KLINES . '?' . http_build_query([
        'symbol'   => $symbol,
        'interval' => '1m',
        'startTime' => $startMs,
        'limit'    => $limit,
    ]);
    $raw = http_get($url);
    $rows = json_decode($raw, true);
    if (!is_array($rows)) {
        throw new RuntimeException("Bad JSON for {$symbol}: " . substr($raw, 0, 200));
    }
    $out = [];
    foreach ($rows as $k) {
        $out[] = [
            'symbol' => $symbol,
            'ts'     => gmdate('Y-m-d H:i:s', (int)($k[0] / 1000)),
            'open'   => (string)$k[1],
            'high'   => (string)$k[2],
            'low'    => (string)$k[3],
            'close'  => (string)$k[4],
            'volume' => (string)$k[5],
            'trades' => (int)($k[8] ?? 0),
        ];
    }
    return $out;
}

function create_objects(mysqli $m): void
{
    $m->query("
        CREATE TABLE IF NOT EXISTS binance_ft_1m (
            symbol VARCHAR(16) NOT NULL,
            ts     DATETIME NOT NULL,
            open   DECIMAL(18,8) NOT NULL,
            high   DECIMAL(18,8) NOT NULL,
            low    DECIMAL(18,8) NOT NULL,
            close  DECIMAL(18,8) NOT NULL,
            volume DECIMAL(28,8) NOT NULL DEFAULT 0,
            trades INT UNSIGNED NOT NULL DEFAULT 0,
            PRIMARY KEY (symbol, ts),
            KEY idx_ts (ts)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ") or die("create table: {$m->error}\n");

    $m->query("
        CREATE OR REPLACE VIEW ab_bars AS
        SELECT symbol AS Symbol, ts AS Date, open AS Open, high AS High,
               low AS Low, close AS Close, volume AS Volume, 0 AS OpenInt
        FROM binance_ft_1m
    ") or die("create view: {$m->error}\n");

    echo "ok: table binance_ft_1m, view ab_bars\n";
}

function symbols(mysqli $m, ?string $list): array
{
    if ($list !== null && $list !== '') {
        return array_values(array_filter(array_map('trim', explode(',', $list))));
    }
    $out = [];
    $r = $m->query("SELECT symbol FROM binance_ft WHERE symbol IS NOT NULL AND symbol<>'' ORDER BY symbol");
    while ($row = $r->fetch_row()) {
        $out[] = $row[0];
    }
    return $out;
}

function upsert(mysqli $m, array $bars): int
{
    if (!$bars) {
        return 0;
    }
    $sql = "INSERT INTO binance_ft_1m (symbol, ts, open, high, low, close, volume, trades)
            VALUES (?,?,?,?,?,?,?,?)
            ON DUPLICATE KEY UPDATE open=VALUES(open), high=VALUES(high), low=VALUES(low),
                                    close=VALUES(close), volume=VALUES(volume), trades=VALUES(trades)";
    $st = $m->prepare($sql) or die("prepare: {$m->error}\n");
    $n = 0;
    foreach ($bars as $b) {
        $st->bind_param('sssssssi', $b['symbol'], $b['ts'], $b['open'], $b['high'],
                        $b['low'], $b['close'], $b['volume'], $b['trades']);
        if (!$st->execute()) {
            fwrite(STDERR, "upsert failed for {$b['symbol']} {$b['ts']}: {$st->error}\n");
            continue;
        }
        $n++;
    }
    return $n;
}

function cmd_backfill(mysqli $m, int $days, ?string $list): void
{
    $symbols = symbols($m, $list);
    $startMs = (int)((time() - $days * 86400) * 1000);
    $startMs = $startMs - ($startMs % 60000);
    echo 'backfill: ' . count($symbols) . " symbols, {$days} days\n";
    foreach ($symbols as $i => $sym) {
        $cursor = $startMs;
        $total = 0;
        $guard = 0;
        while ($guard++ < 400) {
            try {
                $bars = fetch_klines($sym, $cursor, 1500);
            } catch (Throwable $e) {
                fwrite(STDERR, "[{$sym}] {$e->getMessage()}\n");
                usleep(1500000);
                continue 2;
            }
            if (!$bars) {
                break;
            }
            $total += upsert($m, $bars);
            $last = end($bars);
            $lastMs = (int)(strtotime($last['ts'] . ' UTC') * 1000);
            if ($lastMs < $cursor) {
                break;
            }
            $cursor = $lastMs + 60000;
            if (time() * 1000 - $cursor < 120000) {
                break; // reached the open candle
            }
            usleep(120000);
        }
        echo sprintf("[%d/%d] %s: %d bars\n", $i + 1, count($symbols), $sym, $total);
        usleep(80000);
    }
}

function cmd_update(mysqli $m, ?string $list): void
{
    $symbols = symbols($m, $list);
    $from = (int)((time() - 600) * 1000);
    $n = 0;
    foreach ($symbols as $sym) {
        try {
            $bars = fetch_klines($sym, $from, 10);
            $n += upsert($m, $bars);
        } catch (Throwable $e) {
            fwrite(STDERR, "[{$sym}] {$e->getMessage()}\n");
        }
    }
    echo "update: {$n} bars for " . count($symbols) . " symbols\n";
}

function cmd_status(mysqli $m): void
{
    $r = $m->query("SELECT COUNT(*) AS bars, COUNT(DISTINCT symbol) AS syms, MIN(ts) AS first_ts, MAX(ts) AS last_ts FROM binance_ft_1m");
    $row = $r->fetch_assoc();
    echo "bars={$row['bars']} symbols={$row['syms']} from={$row['first_ts']} to={$row['last_ts']}\n";
    $r = $m->query("SELECT symbol, COUNT(*) c FROM binance_ft_1m GROUP BY symbol ORDER BY c DESC LIMIT 5");
    while ($x = $r->fetch_assoc()) {
        echo "  {$x['symbol']}: {$x['c']}\n";
    }
}

function arg(array $argv, string $name, ?string $default = null): ?string
{
    foreach ($argv as $a) {
        if (str_starts_with($a, "--{$name}=")) {
            return substr($a, strlen($name) + 3);
        }
    }
    return $default;
}

$cmd = $argv[1] ?? 'status';
$m = db();
switch ($cmd) {
    case 'init':
        create_objects($m);
        break;
    case 'backfill':
        create_objects($m);
        cmd_backfill($m, max(1, (int)arg($argv, 'days', '30')), arg($argv, 'symbols'));
        break;
    case 'update':
        cmd_update($m, arg($argv, 'symbols'));
        break;
    case 'status':
        cmd_status($m);
        break;
    default:
        fwrite(STDERR, "usage: php ab_mysql_bars.php init|backfill --days=N [--symbols=A,B]|update|status\n");
        exit(1);
}
