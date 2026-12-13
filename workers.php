<?php
declare(strict_types=1);
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

require_once __DIR__ . '/instantcharts_config.php';
mysqli_report(MYSQLI_REPORT_OFF);

$apache = [];
$raw = @file_get_contents('https://localhost/server-status?auto', false, stream_context_create([
    'ssl'  => ['verify_peer' => false, 'verify_peer_name' => false],
    'http' => ['timeout' => 5],
]));

if ($raw !== false) {
    foreach (preg_split('/\r?\n/', $raw) as $line) {
        if (str_contains($line, ':')) {
            [$k, $v] = explode(':', $line, 2);
            $apache[trim($k)] = trim($v);
        }
    }
}

$serverPort = @fsockopen('127.0.0.1', 2189, $errno, $errstr, 2) !== false;

$stateFile = __DIR__ . '/instantcharts_12c297ea/07btc_com_clients.json';
$clients = [];
if (is_file($stateFile)) {
    $state = json_decode((string)@file_get_contents($stateFile), true);
    $clients = (array)($state['clients'] ?? []);
}

$db = @mysqli_connect(QUOTES_MYSQL_IP, QUOTES_MYSQL_USER, QUOTES_MYSQL_PASS, QUOTES_DB, QUOTES_MYSQL_PORT);
$symbols = 0;
$lastQuote = '';
$age = null;
$dbError = '';

if ($db) {
    mysqli_set_charset($db, 'utf8');
    $table = '`' . str_replace('`', '``', QUOTES_TABLE) . '`';
    $res = @mysqli_query($db, "SELECT COUNT(*) AS n, MAX(date) AS d, TIMESTAMPDIFF(SECOND, MAX(date), UTC_TIMESTAMP()) AS age FROM {$table}");
    if ($res) {
        $row = mysqli_fetch_assoc($res);
        $symbols   = (int)$row['n'];
        $lastQuote = (string)$row['d'];
        $age       = $row['age'] === null ? null : (int)$row['age'];
    } else {
        $dbError = mysqli_error($db);
    }
    mysqli_close($db);
} else {
    $dbError = mysqli_connect_error();
}

$fresh   = $age !== null && $age <= 15;
$working = $serverPort && $dbError === '' && $fresh;

$fmt = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta http-equiv="refresh" content="10">
<title>Clients - 03btc.com</title>
<style>
 :root{--bg:#0b0e11;--panel:#151a21;--panel2:#1c232c;--line:#252d38;--text:#eaecef;--muted:#848e9c;--green:#0ecb81;--red:#f6465d;--accent:#f0b90b}
 *{box-sizing:border-box}
 body{margin:0;background:var(--bg);color:var(--text);font-family:Segoe UI,Roboto,Arial,sans-serif}
 .wrap{max-width:920px;margin:0 auto;padding:28px 20px 48px}
 header{display:flex;align-items:center;justify-content:space-between;margin-bottom:20px}
 .brand{display:flex;align-items:baseline;gap:10px}.brand b{font-size:20px}.brand span{color:var(--muted);font-size:13px}
 .pill{display:inline-flex;align-items:center;gap:8px;padding:7px 14px;border-radius:999px;font-size:13px;font-weight:600;
       background:rgba(14,203,129,.12);color:var(--green);border:1px solid rgba(14,203,129,.35)}
 .pill.off{background:rgba(246,70,93,.12);color:var(--red);border-color:rgba(246,70,93,.35)}
 .dot{width:8px;height:8px;border-radius:50%;background:currentColor;box-shadow:0 0 10px currentColor}
 .panel{background:var(--panel);border:1px solid var(--line);border-radius:14px;overflow:hidden;margin-bottom:16px}
 .panel h2{margin:0;padding:14px 18px;font-size:12px;letter-spacing:.08em;text-transform:uppercase;color:var(--muted);border-bottom:1px solid var(--line)}
 table{width:100%;border-collapse:collapse;font-variant-numeric:tabular-nums}
 th,td{padding:10px 18px;font-size:14px;text-align:left;border-bottom:1px solid var(--line)}
 th{color:var(--muted);font-size:11px;text-transform:uppercase;letter-spacing:.05em}
 tbody tr:hover{background:var(--panel2)}
 .k{color:var(--muted);width:46%}
 .ok{color:var(--green);font-weight:600}.bad{color:var(--red);font-weight:600}.muted{color:var(--muted)}
 footer{margin-top:18px;display:flex;gap:20px;font-size:14px}
 a{color:var(--accent);text-decoration:none} a:hover{text-decoration:underline}
 .top-nav{display:flex;gap:20px;font-size:14px;margin:0 0 14px}
</style>
</head>
<body>
<div class="wrap">
  <header>
    <div class="brand"><b>Clients</b><span>connected machines and server state</span></div>
    <div class="pill <?= $working ? '' : 'off' ?>"><span class="dot"></span><?= $working ? 'live' : 'offline' ?></div>
  </header>

  <nav class="top-nav"><a href="index.php">Home</a><a href="quotes.php">All quotes</a></nav>

  <div class="panel">
    <h2>Server</h2>
    <table>
      <tr><td class="k">Working</td><td class="<?= $working ? 'ok' : 'bad' ?>"><?= $working ? 'yes' : 'no' ?></td></tr>
      <tr><td class="k">Port 2189</td><td class="<?= $serverPort ? 'ok' : 'bad' ?>"><?= $serverPort ? 'listening' : 'closed' ?></td></tr>
      <tr><td class="k">Last quote</td><td><?= $lastQuote !== '' ? $fmt($lastQuote) : '-' ?><?= $age !== null ? ' (' . (int)$age . ' s ago)' : '' ?></td></tr>
      <tr><td class="k">Symbols</td><td><?= (int)$symbols ?></td></tr>
      <?php if ($dbError !== ''): ?><tr><td class="k">Error</td><td class="bad"><?= $fmt($dbError) ?></td></tr><?php endif; ?>
      <tr><td class="k">Apache workers (busy / idle)</td><td><?= $fmt($apache['BusyWorkers'] ?? '?') ?> / <?= $fmt($apache['IdleWorkers'] ?? '?') ?></td></tr>
    </table>
  </div>

  <div class="panel">
    <h2>Connected machines</h2>
    <?php if ($clients): ?>
    <table>
      <thead><tr><th>IP</th><th>Peer</th><th>Ready</th><th>Connected at</th></tr></thead>
      <tbody>
      <?php foreach ($clients as $c): ?>
      <tr>
        <td><?= $fmt($c['ip'] ?? '-') ?></td>
        <td class="muted"><?= $fmt($c['peer'] ?? '-') ?></td>
        <td class="<?= !empty($c['ready']) ? 'ok' : 'muted' ?>"><?= !empty($c['ready']) ? 'yes' : 'no' ?></td>
        <td class="muted"><?= $fmt($c['connected_at'] ?? '-') ?></td>
      </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    <?php else: ?>
      <p class="muted" style="padding:16px">No clients connected.</p>
    <?php endif; ?>
  </div>

</div>
</body>
</html>
