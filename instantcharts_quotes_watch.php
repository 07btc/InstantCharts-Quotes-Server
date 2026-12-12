<?php

require_once __DIR__ . '/instantcharts_4e37afd9.php';

mysqli_report(MYSQLI_REPORT_OFF);

const WATCH_STATE_DIR  = "/var/lib/quotes-watch";
const WATCH_STATE_FILE = WATCH_STATE_DIR . "/state.json";

$messages   = require __DIR__ . '/instantcharts_messages.php';
$opt        = getopt("", ["age::", "cooldown::", "dry-run", "test", "chat::"]);
$age_limit  = isset($opt["age"]) ? (int)$opt["age"] : 30;
$cooldown   = isset($opt["cooldown"]) ? (int)$opt["cooldown"] : 900;
$dry_run    = isset($opt["dry-run"]);
$test_mode  = isset($opt["test"]);
$chat_arg   = isset($opt["chat"]) ? (string)$opt["chat"] : "";

$internet = q807713a("https://api.telegram.org") > 0;
$exchange = q807713a(QUOTES_PING) === 200;

$connect = @mysqli_connect(QUOTES_MYSQL_IP, QUOTES_MYSQL_USER, QUOTES_MYSQL_PASS, QUOTES_DB, QUOTES_MYSQL_PORT);

$quote_age   = null;
$quote_count = 0;
$quote_last  = "";
$db_error    = "";

if ($connect) {
    mysqli_set_charset($connect, "utf8");

    $table_sql = '`' . str_replace('`', '``', QUOTES_TABLE) . '`';
    $res = @mysqli_query($connect, "SELECT COUNT(*) AS n, MAX(date) AS d, TIMESTAMPDIFF(SECOND, MAX(date), UTC_TIMESTAMP()) AS age FROM {$table_sql} WHERE frozen=0");

    if ($res) {
        $row         = mysqli_fetch_assoc($res);
        $quote_count = (int)$row["n"];
        $quote_last  = (string)$row["d"];
        $quote_age   = ($row["age"] === null) ? null : (int)$row["age"];
    } else {
        $db_error = mysqli_error($connect);
    }
} else {
    $db_error = mysqli_connect_error();
}

$service = '';

if (PHP_OS_FAMILY === 'Windows') {
    $lines = [];
    @exec('sc query InstantChartsQuotes', $lines);
    $joined = strtoupper(implode(' ', $lines));

    if (str_contains($joined, 'RUNNING')) {
        $service = 'running';
    } else if (str_contains($joined, 'STOPPED')) {
        $service = 'stopped';
    } else {
        $service = 'unknown';
    }
} else {
    $service = trim((string)@shell_exec("systemctl is-active ft-ws-dbc.service 2>/dev/null"));
}

$problem     = false;
$reason      = "";
$details     = [];

if (!$internet) {
    q7130070("no internet - check skipped");
    exit(2);
}

$details[] = (string)$messages['detail_internet'];
$details[] = str_replace('{state}', $exchange ? "available" : "UNAVAILABLE", (string)$messages['detail_exchange']);
$details[] = str_replace('{state}', $service !== "" ? $service : "unknown", (string)$messages['detail_service']);

if (!$connect) {
    $problem   = true;
    $reason    = (string)$messages['reason_db'];
    $details[] = str_replace('{error}', (string)$db_error, (string)$messages['detail_db_error']);
} else if ($quote_age === null) {
    $problem   = true;
    $reason    = (string)$messages['reason_empty'];
    $details[] = str_replace('{count}', (string)$quote_count, (string)$messages['detail_rows']);
} else if ($quote_age > $age_limit) {
    $problem   = true;
    $reason    = (string)$messages['reason_stopped'];
    $details[] = str_replace(['{time}', '{age}'], [(string)$quote_last, (string)$quote_age], (string)$messages['detail_last']);
    $details[] = str_replace('{count}', (string)$quote_count, (string)$messages['detail_symbols']);
} else {
    $details[] = str_replace(['{time}', '{age}'], [(string)$quote_last, (string)$quote_age], (string)$messages['detail_last']);
}

$state = q885701b();
$now   = time();

$cfg        = q38fc127();
$token      = $cfg["TELEGRAM_API_KEY"] ?? "";
$chat_id    = $chat_arg !== "" ? $chat_arg : ($cfg["TELEGRAM_ID_ADMIN"] ?? ($cfg["TELEGRAM_ID_GROUP"] ?? ""));

if ($test_mode) {
    if ($token === "" || $chat_id === "") {
        q7130070("test impossible: no TELEGRAM_API_KEY or chat_id in instantcharts_config.php");
        exit(3);
    }

    $ok = qa16af8b($token, $chat_id, (string)$messages['test'], $dry_run);
    q7130070("test " . ($ok ? "sent" : "not sent") . " in " . $chat_id);

    exit($ok ? 0 : 3);
}

if ($problem) {
    q7130070(str_replace('{reason}', $reason, (string)$messages['problem']) . " | " . implode("; ", $details));

    $should_send = !$state["alert"] || ($now - (int)$state["last_alert"] >= $cooldown);

    if ($should_send) {
        if ($token === "" || $chat_id === "") {
            q7130070("nowhere to send: no TELEGRAM_API_KEY or chat_id");
        } else {
            $text = q707b1ad(
                $reason . PHP_EOL . PHP_EOL . implode(PHP_EOL, $details),
                (int)($quote_age ?? 0)
            );
            qa16af8b($token, $chat_id, $text, $dry_run);
            q7130070("alert sent to " . $chat_id);
        }

        $state["alert"]      = true;
        $state["last_alert"] = $now;
    } else {
        q7130070("alert suppressed (repeat not before " . $cooldown . " s)");
    }

    if (!$dry_run) {
        q0458bb9($state);
    }

    exit(1);
}

q7130070("OK | " . implode("; ", $details));

if ($state["alert"]) {
    if ($token !== "" && $chat_id !== "") {
        $text = q52f0cbc(implode(PHP_EOL, $details));
        qa16af8b($token, $chat_id, $text, $dry_run);
        q7130070("recovery message sent");
    }

    $state["alert"]       = false;
    $state["last_report"] = $now;
}

$report_interval = defined('TELEGRAM_REPORT_INTERVAL') ? (int)TELEGRAM_REPORT_INTERVAL : 0;
$last_report     = (int)($state["last_report"] ?? 0);

if ($report_interval > 0 && ($now - $last_report) >= $report_interval) {
    if ($token !== "" && $chat_id !== "") {
        qa16af8b(
            $token,
            $chat_id,
            q52f0cbc(implode(PHP_EOL, $details), 'quotes_ok_title'),
            $dry_run
        );
        q7130070("status report sent");
        $state["last_report"] = $now;
    } else {
        q7130070("status report skipped: no TELEGRAM_API_KEY or chat_id");
    }
}

$state["last_ok"] = $now;

if (!$dry_run) {
    q0458bb9($state);
}

exit(0);
