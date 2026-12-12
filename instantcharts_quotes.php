<?php



date_default_timezone_set('UTC');
ini_set('error_reporting', E_ALL);
ini_set('display_errors', 1);
ini_set('log_errors', 1);
ini_set('error_log', './instantcharts_12c297ea/07btc_com_quotes.log');








$quotes_acl = __DIR__ . '/instantcharts_config.php';

if (!is_file($quotes_acl)) {
    throw new RuntimeException('quotes_acl.php configuration file not found');
}

require_once $quotes_acl;

foreach (['QUOTES_DB', 'QUOTES_TABLE', 'QUOTES_MYSQL_IP', 'QUOTES_MYSQL_PORT', 'QUOTES_MYSQL_USER', 'QUOTES_MYSQL_PASS'] as $required_setting) {
    if (!defined($required_setting)) {
        throw new RuntimeException('Parameter not set ' . $required_setting . ' in quotes_acl.php');
    }
}
defined('QUOTES_DBC_ENABLED')  || define('QUOTES_DBC_ENABLED', 1);
defined('QUOTES_DBC_HOST')     || define('QUOTES_DBC_HOST', '0.0.0.0');
defined('QUOTES_DBC_PORT')     || define('QUOTES_DBC_PORT', 2189);
defined('QUOTES_DBC_INTERVAL') || define('QUOTES_DBC_INTERVAL', 1.0);


$is_cli = (PHP_SAPI === 'cli');
$params = [];

if ($is_cli) {
    $argv = isset($_SERVER['argv']) ? $_SERVER['argv'] : [];

    foreach (array_slice($argv, 1) as $arg) {
        if ($arg === '--help' || $arg === '-h' || $arg === 'help') {
            $params['help'] = 1;
            continue;
        }

        if (strpos($arg, '=') === false) {
            if (strtolower($arg) === 'status') {
                $params['action'] = 'status';
            } elseif (strtolower($arg) === 'clients') {
                $params['action'] = 'clients';
            }

            continue;
        }

        list($key, $value) = explode('=', $arg, 2);
        $params[ltrim($key, '-')] = $value;
    }
} else {
    $params = $_GET;
}

$usage = "Usage:\\n"
       . "  php quotes.php [duration=0] [flush=2] [refresh=60] [life=21600] [all=0] [mode=auto] [debug=1]\n"
       . "                 [src_last=auto] [src_ohl=auto] [src_n=auto] [src_v=auto] [src_book=auto]\n"
       . "                 [dbc_enabled=1] [dbc_host=0.0.0.0] [dbc_port=2189] [dbc_interval=1]\n"
       . "  php quotes.php status [max_age=15]\n"
       . "  php quotes.php snapshot [format=csv|json|html] [fields=...] [symbols=...]\n"
       . "\n"
       . "HTTP:\n"
       . "  quotes.php?duration=55\n"
       . "  quotes.php?action=status\n"
       . "  quotes.php?action=snapshot&format=csv&fields=symbol,last,bid,ask,volume,time\n";

if (isset($params['help'])) {
    echo($usage);
    exit(0);
}

$action = isset($params['action']) ? strtolower(trim((string)$params['action'])) : 'run';


@chdir(__DIR__);

require_once __DIR__ . '/instantcharts_4e37afd9.php';

qcd4410d();

if ($action === 'clients') {
    $state_file = __DIR__ . '/instantcharts_12c297ea/07btc_com_clients.json';
    $state      = is_file($state_file)
        ? json_decode((string)@file_get_contents($state_file), true)
        : null;
    $clients    = is_array($state) && isset($state['clients']) && is_array($state['clients'])
        ? $state['clients']
        : [];

    if (!$is_cli) {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate');
    }

    echo(json_encode([
        'ok'      => true,
        'updated' => is_array($state) ? ($state['updated'] ?? null) : null,
        'count'   => count($clients),
        'clients' => $clients,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL);

    exit(0);
}



if (function_exists('mysqli_report')) {
    mysqli_report(MYSQLI_REPORT_OFF);
}

try {
    $connect = @mysqli_connect(QUOTES_MYSQL_IP, QUOTES_MYSQL_USER, QUOTES_MYSQL_PASS, QUOTES_DB, QUOTES_MYSQL_PORT);
} catch (Throwable $e) {
    $connect = false;
}

if (!$connect) {
    $message = 'No database connection ' . QUOTES_DB . ': ' . mysqli_connect_error();

    if ($action === 'status') {
        if (!$is_cli) {
            header('Content-Type: text/plain; charset=utf-8');
            header('HTTP/1.1 503 Service Unavailable', true, 503);
        }

        echo("status: DB_ERROR\n");
        echo('message: ' . $message . PHP_EOL);

        exit(3);
    }

    if ($is_cli) {
        fwrite(STDERR, $message . PHP_EOL);
    } else {
        header('HTTP/1.1 500 Internal Server Error', true, 500);
        echo($message);
    }

    exit(2);
}





if ($action === 'status') {
    $max_age = isset($params['max_age']) ? (int)$params['max_age'] : 15;
    $status  = q08b7703($connect, $max_age);

    @mysqli_close($connect);

    if (!$is_cli) {
        header('Content-Type: text/plain; charset=utf-8');
        header(
            'HTTP/1.1 ' . ($status['code'] === 0 ? '200 OK' : '503 Service Unavailable'),
            true,
            ($status['code'] === 0 ? 200 : 503)
        );
    }

    echo('status: ' . $status['status'] . PHP_EOL);
    echo('running: ' . ($status['running'] ? 'yes' : 'no') . PHP_EOL);
    echo('symbols: ' . $status['symbols'] . PHP_EOL);
    echo('last_quote: ' . ($status['last'] === null ? '-' : $status['last']) . PHP_EOL);
    echo('age_sec: ' . ($status['age'] === null ? '-' : $status['age']) . PHP_EOL);
    echo('max_age: ' . $status['max_age'] . PHP_EOL);
    $dbc_state_file = __DIR__ . '/instantcharts_12c297ea/07btc_com_clients.json';
    $dbc_state      = is_file($dbc_state_file) ? json_decode((string)@file_get_contents($dbc_state_file), true) : null;
    $clients        = is_array($dbc_state) && isset($dbc_state['clients']) && is_array($dbc_state['clients']) ? $dbc_state['clients'] : [];
    $dbc_ips        = [];
    foreach ($clients as $client) {
        if (!empty($dbc_client['ready']) && !empty($dbc_client['ip'])) {
            $dbc_ips[] = $dbc_client['ip'];
        }
    }

    echo('clients: ' . count($dbc_ips) . PHP_EOL);
    echo('client_ips: ' . (count($dbc_ips) > 0 ? implode(',', $dbc_ips) : '-') . PHP_EOL);
    echo('message: ' . $status['message'] . PHP_EOL);

    exit((int)$status['code']);
}










if ($action === 'snapshot') {
    $format  = strtolower(trim((string)(isset($params['format']) ? $params['format'] : 'csv')));
    $sep     = (isset($params['sep']) && $params['sep'] !== '') ? substr((string)$params['sep'], 0, 1) : ';';
    $header  = !isset($params['header']) || (int)$params['header'] === 1;
    $max_age = isset($params['max_age']) ? max(1, (int)$params['max_age']) : 15;
    $symbols = isset($params['symbols']) ? (string)$params['symbols'] : '';
    $fields  = q199f435(isset($params['fields']) ? $params['fields'] : 'symbol,last,bid,ask,volume,time');
    $rows    = q135d110($connect, $fields, $symbols, $max_age);

    @mysqli_close($connect);

    if (!$is_cli) {
        header('Cache-Control: no-store, no-cache, must-revalidate');

        $types = ['json' => 'application/json', 'html' => 'text/html', 'csv' => 'text/csv'];

        header('Content-Type: ' . (isset($types[$format]) ? $types[$format] : 'text/csv') . '; charset=utf-8');
    }

    if ($format === 'json') {
        echo(json_encode(
            ['time' => date('Y-m-d H:i:s'), 'count' => count($rows), 'rows' => $rows],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        ) . PHP_EOL);
    } else if ($format === 'html') {
        
        echo('<!doctype html><html><head><meta charset="utf-8"><title>quotes</title></head><body>');
        echo('<table id="quotes" border="1"><thead><tr>');

        foreach ($fields as $field) {
            echo('<th>' . htmlspecialchars($field, ENT_QUOTES, 'UTF-8') . '</th>');
        }

        echo('</tr></thead><tbody>');

        foreach ($rows as $row) {
            echo('<tr>');

            foreach ($row as $value) {
                echo('<td>' . htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8') . '</td>');
            }

            echo('</tr>');
        }

        echo('</tbody></table></body></html>' . PHP_EOL);
    } else {
        $escape = function ($value) use ($sep) {
            $value = (string)$value;

            if (
                strpos($value, $sep) !== false
                || strpos($value, '"') !== false
                || strpos($value, "\n") !== false
                || strpos($value, "\r") !== false
            ) {
                return('"' . str_replace('"', '""', $value) . '"');
            }

            return($value);
        };

        if ($header) {
            echo(implode($sep, $fields) . PHP_EOL);
        }

        foreach ($rows as $row) {
            echo(implode($sep, array_map($escape, array_values($row))) . PHP_EOL);
        }
    }

    exit(0);
}

if (!$is_cli) {
    set_time_limit(0);
    ignore_user_abort(true);

    header('Content-Type: text/plain; charset=utf-8');

    
    if (!isset($params['duration']) || $params['duration'] === '') {
        $params['duration'] = 55;
    }
}

$opt = [
    'duration'      => isset($params['duration'])      ? (int)$params['duration']        : 0,
    'flush'         => isset($params['flush'])         ? (float)$params['flush']         : 2.0,
    'refresh'       => isset($params['refresh'])       ? (int)$params['refresh']         : 60,
    'life'          => isset($params['life'])          ? (int)$params['life']            : 21600,
    'all'           => isset($params['all'])           ? (int)$params['all']             : 0,
    'debug'         => isset($params['debug'])         ? (int)$params['debug']           : 0,
    'verify'        => isset($params['verify'])        ? (int)$params['verify']          : 1,
    'url'           => isset($params['url'])           ? (string)$params['url']          : '',
    'mode'          => isset($params['mode'])          ? (string)$params['mode']         : 'auto',
    'ws_probe'      => isset($params['ws_probe'])      ? (int)$params['ws_probe']        : 10,
    'rest_interval' => isset($params['rest_interval']) ? (int)$params['rest_interval']   : 5,
    'src_last'      => isset($params['src_last'])      ? (string)$params['src_last']     : '',
    'src_ohl'       => isset($params['src_ohl'])       ? (string)$params['src_ohl']      : '',
    'src_n'         => isset($params['src_n'])         ? (string)$params['src_n']        : '',
    'src_v'         => isset($params['src_v'])         ? (string)$params['src_v']        : '',
    'src_book'      => isset($params['src_book'])      ? (string)$params['src_book']     : '',
    'dbc_enabled'   => isset($params['dbc_enabled'])   ? (int)$params['dbc_enabled']     : (int)QUOTES_DBC_ENABLED,
    'dbc_host'      => isset($params['dbc_host'])      ? (string)$params['dbc_host']     : (string)QUOTES_DBC_HOST,
    'dbc_port'      => isset($params['dbc_port'])      ? (int)$params['dbc_port']        : (int)QUOTES_DBC_PORT,
    'dbc_interval'  => isset($params['dbc_interval'])  ? (float)$params['dbc_interval']  : (float)QUOTES_DBC_INTERVAL,
    'dbc_data_dir'  => __DIR__ . '/instantcharts_217e6e85',
];

if (!$is_cli) {
    
    $opt['debug'] = 0;
}

$result = q880785e($connect, $opt);

@mysqli_close($connect);

if ($is_cli) {
    echo('Result: ' . $result . PHP_EOL);
} else {
    echo('OK ' . $result . PHP_EOL);
}

exit(0);
