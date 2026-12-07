<?php
declare(strict_types=1);
// Fletter to brukere til én. Bevarer den med høyest rolle / lengst fartstid.
// Token-beskyttet, kun for superadmin-bruk. Slett etter bruk.

if (!file_exists(dirname(__DIR__) . '/config.php')) { die('Ikke installert.'); }
require_once dirname(__DIR__) . '/config.php';

$forventet = substr(hash('sha256', APP_SECRET . 'brukere_flett'), 0, 20);
if (!hash_equals($forventet, $_GET['t'] ?? '')) {
    http_response_code(403); die('Ugyldig token.');
}

header('Content-Type: text/plain; charset=utf-8');

$db_fil = dirname(__DIR__) . '/data/hockey.sqlite';
$db     = new SQLite3($db_fil);
$db->enableExceptions(true);

echo date('d.m.Y H:i:s') . " – Bruker-fletting\n\n";

// List alle brukere
$res = $db->query('SELECT id, navn, epost, rolle, lag_id, aktiv, opprettet FROM brukere ORDER BY id');
echo "Alle brukere:\n";
while ($r = $res->fetchArray(SQLITE3_ASSOC)) {
    echo sprintf("  ID %d | rolle=%d | lag_id=%s | aktiv=%d | %s <%s> | registrert %s\n",
        $r['id'], $r['rolle'], $r['lag_id'] ?? 'NULL', $r['aktiv'],
        $r['navn'], $r['epost'], $r['opprettet']);
}

// Finn duplikater på navn
$duplikat_res = $db->query("SELECT navn, COUNT(*) AS antall FROM brukere GROUP BY navn HAVING antall > 1");
$duplikater = [];
while ($r = $duplikat_res->fetchArray(SQLITE3_ASSOC)) {
    $duplikater[] = $r['navn'];
}

if (empty($duplikater)) {
    echo "\nIngen duplikate navn funnet.\n";
    $db->close();
    exit;
}

echo "\nDuplikate navn: " . implode(', ', $duplikater) . "\n";

if (($_GET['bekreft'] ?? '') !== 'ja') {
    echo "\nLegg til ?bekreft=ja i URL-en for å utføre flettingen.\n";
    echo "Regelen: beholder høyest rolle, lavest ID som «vinner»-ID, kopierer inn data fra begge.\n";
    $db->close();
    exit;
}

// Flett for hvert duplikat-navn
foreach ($duplikater as $navn) {
    $rader = [];
    $r = $db->query("SELECT * FROM brukere WHERE navn = '" . SQLite3::escapeString($navn) . "' ORDER BY rolle DESC, id ASC");
    while ($rad = $r->fetchArray(SQLITE3_ASSOC)) {
        $rader[] = $rad;
    }

    if (count($rader) < 2) continue;

    $behold = $rader[0]; // høyest rolle, lavest ID
    $slett  = array_slice($rader, 1);

    echo "\n--- Fletter $navn ---\n";
    echo "  Beholder ID {$behold['id']} (rolle={$behold['rolle']})\n";

    // Superadmin: sørg for rolle=3 og lag_id=NULL
    if ($behold['rolle'] < 3) {
        foreach ($rader as $r2) {
            if ($r2['rolle'] > $behold['rolle']) {
                $behold['rolle'] = $r2['rolle'];
            }
        }
    }

    // Fjern lag_id om superadmin
    $ny_lag_id = ($behold['rolle'] >= 3) ? 'NULL' : (string)($behold['lag_id'] ?? 'NULL');
    $db->exec("UPDATE brukere SET rolle={$behold['rolle']}, lag_id=$ny_lag_id WHERE id={$behold['id']}");
    echo "  Satt rolle={$behold['rolle']}, lag_id=$ny_lag_id\n";

    foreach ($slett as $dup) {
        echo "  Sletter duplikat ID {$dup['id']}\n";
        // Flytt tokens
        $db->exec("UPDATE innlogging_tokens SET bruker_id={$behold['id']} WHERE bruker_id={$dup['id']}");
        $db->exec("UPDATE passord_tokens    SET bruker_id={$behold['id']} WHERE bruker_id={$dup['id']}");
        $db->exec("DELETE FROM brukere WHERE id={$dup['id']}");
    }
    echo "  Ferdig.\n";
}

echo "\n--- Sluttliste ---\n";
$res = $db->query('SELECT id, navn, epost, rolle, lag_id, aktiv FROM brukere ORDER BY id');
while ($r = $res->fetchArray(SQLITE3_ASSOC)) {
    echo sprintf("  ID %d | rolle=%d | lag_id=%s | %s <%s>\n",
        $r['id'], $r['rolle'], $r['lag_id'] ?? 'NULL', $r['navn'], $r['epost']);
}

$db->close();
echo "\nFerdig. Slett setup/brukere_flett.php\n";
