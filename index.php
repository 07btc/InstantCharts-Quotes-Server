<?php
declare(strict_types=1);
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

require_once __DIR__ . '/instantcharts_config.php';
mysqli_report(MYSQLI_REPORT_OFF);

$symbols = 0;
$lastQuote = '';
$age = null;
$dbError = '';

$db = @mysqli_connect(QUOTES_MYSQL_IP, QUOTES_MYSQL_USER, QUOTES_MYSQL_PASS, QUOTES_DB, QUOTES_MYSQL_PORT);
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

$serverPort = @fsockopen('127.0.0.1', 2189, $errno, $errstr, 2) !== false;
$fresh   = $age !== null && $age <= 15;
$working = $serverPort && $dbError === '' && $fresh;

$fmt = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>03btc.com - Binance futures quotes</title>
<style>
 :root{--bg:#0b0e11;--panel:#151a21;--panel2:#1c232c;--line:#252d38;--text:#eaecef;--muted:#848e9c;--green:#0ecb81;--red:#f6465d;--accent:#f0b90b}
 *{box-sizing:border-box}
 body{margin:0;background:var(--bg);color:var(--text);font-family:Segoe UI,Roboto,Arial,sans-serif}
 .wrap{max-width:1000px;margin:0 auto;padding:28px 20px 48px}
 header{display:flex;align-items:center;justify-content:space-between;gap:16px;margin-bottom:22px}
 .brand{display:flex;align-items:baseline;gap:10px}
 .brand b{font-size:22px}
 .brand span{color:var(--muted);font-size:13px}
 .pill{display:inline-flex;align-items:center;gap:8px;padding:7px 14px;border-radius:999px;font-size:13px;font-weight:600;
       background:rgba(14,203,129,.12);color:var(--green);border:1px solid rgba(14,203,129,.35);transition:color .2s,background .2s,border-color .2s}
 .pill.off{background:rgba(246,70,93,.12);color:var(--red);border-color:rgba(246,70,93,.35)}
 .dot{width:8px;height:8px;border-radius:50%;background:currentColor;box-shadow:0 0 10px currentColor}
 .stats{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:12px;margin-bottom:22px}
 .stat{background:var(--panel);border:1px solid var(--line);border-radius:12px;padding:14px 16px}
 .stat .k{color:var(--muted);font-size:11px;text-transform:uppercase;letter-spacing:.06em}
 .stat .v{font-size:20px;font-weight:600;margin-top:6px}
 .panel{background:var(--panel);border:1px solid var(--line);border-radius:14px;overflow:hidden}
 .panel h2{margin:0;padding:16px 18px;font-size:13px;letter-spacing:.08em;text-transform:uppercase;
           color:var(--muted);border-bottom:1px solid var(--line);display:flex;justify-content:space-between}
 .panel h2 em{font-style:normal;font-size:12px;letter-spacing:0;text-transform:none;color:var(--muted)}
 table{width:100%;border-collapse:collapse;font-variant-numeric:tabular-nums}
 th,td{padding:11px 18px;font-size:14px;text-align:right;border-bottom:1px solid var(--line)}
 th:first-child,td:first-child,th:nth-child(2),td:nth-child(2){text-align:left}
 th{color:var(--muted);font-size:11px;text-transform:uppercase;letter-spacing:.05em}
 tbody tr{transition:background .2s}
 tbody tr:hover{background:var(--panel2)}
 td:first-child{color:var(--muted);width:34px}
 .sym{font-weight:600}
 .up{color:var(--green)} .down{color:var(--red)} .muted{color:var(--muted)}
 .flash-up{animation:fu .7s ease} .flash-down{animation:fd .7s ease}
 @keyframes fu{0%{background:rgba(14,203,129,.22)}100%{background:transparent}}
 @keyframes fd{0%{background:rgba(246,70,93,.22)}100%{background:transparent}}
 footer{margin-top:20px;display:flex;gap:20px;font-size:14px;flex-wrap:wrap}
 .top-nav{display:flex;gap:20px;font-size:14px;flex-wrap:wrap;margin:0 0 16px}
 a{color:var(--accent);text-decoration:none} a:hover{text-decoration:underline}
 .upd{color:var(--muted);font-size:12px;margin-top:10px}
</style>
</head>
<body>
<div class="wrap">
  <header>
    <div class="brand"><b>03btc.com</b><span>Binance futures quotes for TradeStation</span></div>
    <div class="pill" id="pill"><span class="dot"></span><span id="pill-text">connecting</span></div>
  </header>

  <nav class="top-nav"><a href="quotes.php">All quotes</a><a href="workers.php">Clients</a></nav>

  <div class="stats">
    <div class="stat"><div class="k">Symbols</div><div class="v" id="t-symbols"><?= (int)$symbols ?></div></div>
    <div class="stat"><div class="k">Last quote</div><div class="v" id="t-last"><?= $lastQuote !== '' ? $fmt(substr($lastQuote, 11)) : '-' ?>
        <span class="muted" style="font-size:12px">UTC</span></div></div>
    <div class="stat"><div class="k">Age</div><div class="v <?= $fresh ? 'up' : 'down' ?>" id="t-age"><?= $age !== null ? (int)$age . ' s' : '-' ?></div></div>
    <div class="stat"><div class="k">Port 2189</div><div class="v <?= $serverPort ? 'up' : 'down' ?>" id="t-port"><?= $serverPort ? 'open' : 'closed' ?></div></div>
  </div>

  <div class="panel">
    <h2>Top 10 <em id="upd">live · every 3 s</em></h2>
    <table>
      <thead><tr><th>#</th><th>Symbol</th><th>Last</th><th>24h</th><th>Volume</th><th>UTC</th></tr></thead>
      <tbody id="rows">
        <tr><td colspan="6" class="muted" style="padding:18px">loading…</td></tr>
      </tbody>
    </table>
  </div>

  <div class="upd" id="stamp">updated <?= $fmt(date('H:i:s')) ?> local</div>
</div>

<script>
const fmtNum = (v) => {
  const f = Number(v);
  if (!isFinite(f)) return '-';
  if (f >= 1000) return f.toLocaleString('ru-RU', {maximumFractionDigits: 2, minimumFractionDigits: 2});
  if (f >= 1) return f.toFixed(2);
  if (f >= 0.01) return f.toFixed(4);
  return f.toFixed(8).replace(/0+$/, '').replace(/\.$/, '');
};
const fmtVol = (v) => {
  const f = Number(v);
  if (!isFinite(f)) return '-';
  if (f >= 1e9) return (f/1e9).toFixed(2) + ' B';
  if (f >= 1e6) return (f/1e6).toFixed(2) + ' M';
  if (f >= 1e3) return (f/1e3).toFixed(1) + ' K';
  return String(Math.round(f));
};

let prevLast = {};

function render(quotes) {
  const tbody = document.getElementById('rows');
  if (!quotes.length) { tbody.innerHTML = '<tr><td colspan="6" class="muted" style="padding:18px">no data yet</td></tr>'; return; }
  tbody.innerHTML = quotes.map((q, i) => {
    const last = Number(q.last), open = Number(q.open || 0);
    const chg = open > 0 ? ((last - open) / open) * 100 : 0;
    const cls = chg >= 0 ? 'up' : 'down';
    const p = prevLast[q.symbol];
    let flash = '';
    if (p !== undefined && Number(p) !== last) flash = last > Number(p) ? ' flash-up' : ' flash-down';
    prevLast[q.symbol] = q.last;
    return `<tr class="${flash.trim()}">
      <td>${i + 1}</td>
      <td class="sym">${q.symbol}</td>
      <td>${fmtNum(last)}</td>
      <td class="${cls}">${(chg >= 0 ? '+' : '') + chg.toFixed(2)}%</td>
      <td class="muted">${fmtVol(q.volume)}</td>
      <td class="muted">${String(q.date).slice(11)}</td>
    </tr>`;
  }).join('');
}

async function tick() {
  const pill = document.getElementById('pill');
  try {
    const res = await fetch('api.php?top=1&limit=10', {cache: 'no-store'});
    const j = await res.json();
    render(j.quotes || []);

    document.getElementById('t-symbols').textContent = j.symbols;
    document.getElementById('t-last').innerHTML = (j.last ? String(j.last).slice(11) : '-') + ' <span class="muted" style="font-size:12px">UTC</span>';
    const ageEl = document.getElementById('t-age');
    ageEl.textContent = (j.age === null || j.age === undefined) ? '-' : j.age + ' s';
    ageEl.className = 'v ' + (j.age <= 15 ? 'up' : 'down');
    const portEl = document.getElementById('t-port');
    portEl.textContent = j.server.port ? 'open' : 'closed';
    portEl.className = 'v ' + (j.server.port ? 'up' : 'down');

    const ok = j.server.working;
    pill.className = 'pill' + (ok ? '' : ' off');
    document.getElementById('pill-text').textContent = ok ? 'live' : 'offline';
    document.getElementById('stamp').textContent = 'updated ' + new Date().toLocaleTimeString('ru-RU');
    document.getElementById('upd').textContent = 'live · every 3 s';
  } catch (e) {
    pill.className = 'pill off';
    document.getElementById('pill-text').textContent = 'no connection';
    document.getElementById('upd').textContent = 'retrying…';
  }
}

tick();
setInterval(tick, 3000);
</script>
</body>
</html>
