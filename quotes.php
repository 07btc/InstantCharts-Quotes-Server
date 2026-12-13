<?php
declare(strict_types=1);
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

require_once __DIR__ . '/instantcharts_config.php';
mysqli_report(MYSQLI_REPORT_OFF);

$limit = isset($_GET['limit']) ? max(1, min(500, (int)$_GET['limit'])) : 50;
$rows = [];
$dbError = '';

$db = @mysqli_connect(QUOTES_MYSQL_IP, QUOTES_MYSQL_USER, QUOTES_MYSQL_PASS, QUOTES_DB, QUOTES_MYSQL_PORT);
if ($db) {
    mysqli_set_charset($db, 'utf8');
    $table = '`' . str_replace('`', '``', QUOTES_TABLE) . '`';
    $res = @mysqli_query($db, "SELECT symbol, last, o, b, a, v, date FROM {$table} WHERE last > 0 ORDER BY symbol LIMIT {$limit}");
    if ($res) {
        while ($row = mysqli_fetch_assoc($res)) { $rows[] = $row; }
    } else {
        $dbError = mysqli_error($db);
    }
    mysqli_close($db);
} else {
    $dbError = mysqli_connect_error();
}

$fmt = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$num = static function ($v): string {
    $f = (float)$v;
    if ($f >= 1000) { return number_format($f, 2, '.', ' '); }
    if ($f >= 1)    { return number_format($f, 2, '.', ' '); }
    return rtrim(rtrim(number_format($f, 8, '.', ''), '0'), '.');
};
$vol = static function ($v): string {
    $f = (float)$v;
    if ($f >= 1e9) { return number_format($f / 1e9, 2, '.', ' ') . ' B'; }
    if ($f >= 1e6) { return number_format($f / 1e6, 2, '.', ' ') . ' M'; }
    if ($f >= 1e3) { return number_format($f / 1e3, 1, '.', ' ') . ' K'; }
    return number_format($f, 0, '.', ' ');
};
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta http-equiv="refresh" content="10">
<title>All quotes - 03btc.com</title>
<style>
 :root{--bg:#0b0e11;--panel:#151a21;--panel2:#1c232c;--line:#252d38;--text:#eaecef;--muted:#848e9c;--green:#0ecb81;--red:#f6465d;--accent:#f0b90b}
 *{box-sizing:border-box}
 body{margin:0;background:var(--bg);color:var(--text);font-family:Segoe UI,Roboto,Arial,sans-serif}
 .wrap{max-width:1060px;margin:0 auto;padding:28px 20px 48px}
 header{display:flex;align-items:center;justify-content:space-between;margin-bottom:20px}
 .brand{display:flex;align-items:baseline;gap:10px}
 .brand b{font-size:20px} .brand span{color:var(--muted);font-size:13px}
 .panel{background:var(--panel);border:1px solid var(--line);border-radius:14px;overflow:hidden}
 table{width:100%;border-collapse:collapse;font-variant-numeric:tabular-nums}
 th,td{padding:10px 16px;font-size:14px;text-align:right;border-bottom:1px solid var(--line)}
 th:first-child,td:first-child{text-align:left}
 th{color:var(--muted);font-size:11px;text-transform:uppercase;letter-spacing:.05em}
 tbody tr:hover{background:var(--panel2)}
 .sym{font-weight:600}
 .up{color:var(--green)} .down{color:var(--red)} .muted{color:var(--muted)}
 footer{margin-top:18px;display:flex;gap:20px;font-size:14px}
 .top-nav{display:flex;gap:20px;font-size:14px;margin:0 0 14px}
 a{color:var(--accent);text-decoration:none} a:hover{text-decoration:underline}
</style>
</head>
<body>
<div class="wrap">
  <header>
    <div class="brand"><b>All quotes</b><span><?= count($rows) ?> symbols, refresh 10 s</span></div>
  </header>
  <nav class="top-nav"><a href="index.php">Home</a><a href="workers.php">Clients</a></nav>
  <div class="panel">
    <?php if ($dbError !== ''): ?>
      <p class="down" style="padding:16px">Database: <?= $fmt($dbError) ?></p>
    <?php elseif (!$rows): ?>
      <p class="muted" style="padding:16px">No quotes yet.</p>
    <?php else: ?>
    <table>
      <thead><tr><th>Symbol</th><th>Last</th><th>24h</th><th>Bid</th><th>Ask</th><th>Volume</th><th>UTC</th></tr></thead>
      <tbody>
      <?php foreach ($rows as $r):
            $last = (float)$r['last']; $open = (float)$r['o'];
            $change = ($open > 0) ? (($last - $open) / $open) * 100 : 0.0;
            $cls = $change >= 0 ? 'up' : 'down';
      ?>
      <tr>
        <td class="sym"><?= $fmt($r['symbol']) ?></td>
        <td><?= $fmt($num($last)) ?></td>
        <td class="<?= $cls ?>"><?= ($change >= 0 ? '+' : '') . number_format($change, 2, '.', '') ?>%</td>
        <td class="muted"><?= $fmt($num($r['b'])) ?></td>
        <td class="muted"><?= $fmt($num($r['a'])) ?></td>
        <td class="muted"><?= $fmt($vol($r['v'])) ?></td>
        <td class="muted"><?= $fmt(substr((string)$r['date'], 11)) ?></td>
      </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    <?php endif; ?>
  </div>
</div>
</body>
</html>
