<?php
declare(strict_types=1);

require_once __DIR__ . '/instantcharts_config.php';
mysqli_report(MYSQLI_REPORT_OFF);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$limit = isset($_GET['limit']) ? max(1, min(500, (int)$_GET['limit'])) : 100;

$out = [
    'time'    => gmdate('Y-m-d H:i:s'),
    'server'  => ['working' => false, 'port' => false, 'clients' => 0],
    'symbols' => 0,
    'last'    => null,
    'age'     => null,
    'quotes'  => [],
    'error'   => null,
];

$out['server']['port'] = @fsockopen('127.0.0.1', 2189, $errno, $errstr, 2) !== false;

$stateFile = __DIR__ . '/instantcharts/instantcharts_12c297ea/07btc_com_clients.json';
if (is_file($stateFile)) {
    $state = json_decode((string)@file_get_contents($stateFile), true);
    foreach ((array)($state['clients'] ?? []) as $client) {
        if (!empty($client['ready'])) { $out['server']['clients']++; }
    }
}

$db = @mysqli_connect(QUOTES_MYSQL_IP, QUOTES_MYSQL_USER, QUOTES_MYSQL_PASS, QUOTES_DB, QUOTES_MYSQL_PORT);
if (!$db) {
    $out['error'] = mysqli_connect_error();
    echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

mysqli_set_charset($db, 'utf8');
$table = '`' . str_replace('`', '``', QUOTES_TABLE) . '`';

$res = @mysqli_query($db, "SELECT COUNT(*) AS n, MAX(date) AS d, TIMESTAMPDIFF(SECOND, MAX(date), UTC_TIMESTAMP()) AS age FROM {$table}");
if ($res) {
    $row = mysqli_fetch_assoc($res);
    $out['symbols'] = (int)$row['n'];
    $out['last']    = $row['d'];
    $out['age']     = $row['age'] === null ? null : (int)$row['age'];
} else {
    $out['error'] = mysqli_error($db);
}

$top = ['BTCUSDT','ETHUSDT','BNBUSDT','SOLUSDT','XRPUSDT','DOGEUSDT','ADAUSDT','AVAXUSDT','LINKUSDT','DOTUSDT'];
if (isset($_GET['top'])) {
    $in  = "'" . implode("','", $top) . "'";
    $sql = "SELECT symbol, last, o AS open, b AS bid, a AS ask, v AS volume, date FROM {$table} WHERE symbol IN ({$in}) AND last > 0 ORDER BY FIELD(symbol, {$in}) LIMIT {$limit}";
} else {
    $sql = "SELECT symbol, last, o AS open, b AS bid, a AS ask, v AS volume, date FROM {$table} WHERE last > 0 ORDER BY symbol LIMIT {$limit}";
}
$res = @mysqli_query($db, $sql);
if ($res) {
    while ($row = mysqli_fetch_assoc($res)) { $out['quotes'][] = $row; }
}

mysqli_close($db);

$out['server']['working'] = $out['server']['port']
    && $out['error'] === null
    && $out['age'] !== null
    && $out['age'] <= 15;

echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
