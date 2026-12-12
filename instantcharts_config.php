<?php

const MYSQL_IP = "localhost";
const MYSQL_USER = "root";
const MYSQL_PASS = "CHANGE_ME";

define('QUOTES_STATUS_NAME', 'MESSAGE_STATUS');

define('QUOTES_DB',         'instantcharts');
define('QUOTES_TABLE',      'binance_ft');

define('QUOTES_EXCHANGE',   'binance');
$exchange = strtolower(trim((string)QUOTES_EXCHANGE));
$exchangeFile = __DIR__ . '/_' . $exchange . '.php';

if (!is_file($exchangeFile)) {
    throw new RuntimeException('Unknown exchange "' . $exchange . '": file _' . $exchange . '.php not found');
}

$exchangeConfig = require $exchangeFile;

if (empty($exchangeConfig['implemented'])) {
    throw new RuntimeException('Exchange "' . $exchange . '" is not implemented yet: the quote parser supports Binance message format only');
}

define('QUOTES_ACTIVE_EXCHANGE', $exchange);
define('QUOTES_REST_TICKER', $exchangeConfig['rest_ticker']);
define('QUOTES_REST_BOOK', $exchangeConfig['rest_book']);
define('QUOTES_PING', $exchangeConfig['ping']);
define('QUOTES_WS_STREAM', $exchangeConfig['ws']);

define('QUOTES_MYSQL_IP',   'localhost');
define('QUOTES_MYSQL_PORT', 3306);
define('QUOTES_MYSQL_USER', 'admin');
define('QUOTES_MYSQL_PASS', 'CHANGE_ME');

define('TELEGRAM_API_KEY',  '');
define('TELEGRAM_ID_ADMIN', '');
define('TELEGRAM_ID_GROUP', '');
define('TELEGRAM_REPORT_INTERVAL', 3600);

define('QUOTES_SRC_LAST',   'auto');
define('QUOTES_SRC_OHL',    'auto');
define('QUOTES_SRC_N',      'auto');
define('QUOTES_SRC_V',      'auto');
define('QUOTES_SRC_BOOK',   'auto');
