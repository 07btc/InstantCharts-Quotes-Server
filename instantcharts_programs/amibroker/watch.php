<?php
// Watches MySQL for queries coming from AmiBroker ODBC (view ab_bars).
$m = new mysqli('127.0.0.1', 'root', 'gthdsq', 'instantcharts', 3306);
if ($m->connect_errno) { fwrite(STDERR, "connect: {$m->connect_error}\n"); exit(1); }
$seen = [];
$deadline = time() + 1800;
while (time() < $deadline) {
    $r = $m->query("SELECT id, host, db, command, info FROM information_schema.processlist
                    WHERE info LIKE '%ab_bars%' OR db='instantcharts' AND command<>'Sleep'");
    while ($row = $r->fetch_assoc()) {
        $key = $row['id'] . '|' . substr((string)$row['info'], 0, 120);
        if (!isset($seen[$key])) {
            $seen[$key] = 1;
            echo date('H:i:s') . " id={$row['id']} host={$row['host']} db={$row['db']} "
               . str_replace(["\n", "\r"], ' ', (string)$row['info']) . "\n";
            flush();
        }
    }
    sleep(2);
}
echo "watch finished\n";
