<?php
// DIAGNOSESKRIPT – slett etter bruk
$tester = [
    ['127.0.0.1', '3306', 'hockey',          'kuffokex-hockey', 'UMU9EGl6'],
    ['localhost',  '3306', 'hockey',          'kuffokex-hockey', 'UMU9EGl6'],
    ['127.0.0.1', '3306', 'kuffokex_hockey', 'kuffokex_hockey', 'UMU9EGl6'],
    ['localhost',  '3306', 'kuffokex_hockey', 'kuffokex_hockey', 'UMU9EGl6'],
];

echo '<pre style="font-family:monospace;font-size:0.9rem;padding:1rem">';
echo 'PHP-bruker: ' . get_current_user() . "\n";
echo 'PHP-versjon: ' . PHP_VERSION . "\n\n";

foreach ($tester as [$h, $p, $db, $u, $pw]) {
    echo "Test: host={$h} db={$db} user={$u}\n";
    try {
        $pdo = new PDO("mysql:host={$h};port={$p};dbname={$db};charset=utf8mb4", $u, $pw,
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        echo "  SUKSESS\n\n";
    } catch (PDOException $e) {
        echo "  FEIL: " . $e->getMessage() . "\n\n";
    }
}
echo '</pre>';
