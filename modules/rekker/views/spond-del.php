<?php
declare(strict_types=1);
krev_rolle(2);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('rekker');
}

csrf_verifiser();

$pdo        = db();
$team_id    = aktiv_lag_id();
$trening_id = (int)($_POST['trening_id'] ?? 0);

if (!$trening_id) {
    flash_sett('feil', 'Trenings-ID mangler.');
    redirect('rekker');
}

$trening = $pdo->prepare('SELECT * FROM treninger WHERE id = ? AND lag_id = ?');
$trening->execute([$trening_id, $team_id]);
$trening = $trening->fetch();

if (!$trening) {
    flash_sett('feil', 'Trening ikke funnet.');
    redirect('rekker');
}

if (!$trening['spond_event_id']) {
    flash_sett('feil', 'Denne treningsøkten er ikke koblet til en Spond-hendelse.');
    redirect('rekker/vis?trening_id=' . $trening_id);
}

require_once __DIR__ . '/../../../includes/spond.php';

$klient = spond_klient_innlogget();
if (!$klient) {
    flash_sett('feil', 'Spond-integrasjon er ikke konfigurert. Gå til Spond-konfigurasjon i menyen.');
    redirect('rekker/vis?trening_id=' . $trening_id);
}

$fra        = $_POST['fra'] ?? 'vis';
$rekker_url = rtrim(APP_URL, '/') . '/' . aktiv_lag()['slug'] . '/rekker/vis?trening_id=' . $trening_id;
$dato_no    = dato_no($trening['dato']);
$er_kamp    = ($trening['type'] ?? 'trening') === 'kamp';

// Bygg meldingstekst
if ($er_kamp) {
    $melding = "Rekker til kampen {$dato_no}: {$rekker_url}";
    // Legg til kampsekretariat-lenker hvis de finnes
    try {
        $k_stmt = $pdo->prepare('SELECT deling_token FROM kampsekretariat_kamper WHERE trening_id = ? LIMIT 1');
        $k_stmt->execute([$trening_id]);
        $kamp_rad = $k_stmt->fetch();
        if ($kamp_rad && $kamp_rad['deling_token']) {
            $slug      = aktiv_lag()['slug'];
            $live_url  = rtrim(APP_URL, '/') . '/' . $slug . '/kampsekretariat/live-pub?t='  . urlencode($kamp_rad['deling_token']);
            $tavle_url = rtrim(APP_URL, '/') . '/' . $slug . '/kampsekretariat/scoreboard?t=' . urlencode($kamp_rad['deling_token']);
            $melding  .= "\n\nLive: {$live_url}\nResultattavle: {$tavle_url}";
        }
    } catch (Exception $_e) {}
} else {
    $melding = "Rekker til treningsøkten {$dato_no}: {$rekker_url}";
}

// Slett gammel melding hvis finnes
if ($trening['spond_rekker_message_id']) {
    $klient->slettMelding($trening['spond_event_id'], $trening['spond_rekker_message_id']);
    $pdo->prepare('UPDATE treninger SET spond_rekker_message_id = NULL WHERE id = ?')
        ->execute([$trening_id]);
}

// Post ny melding
$meldings_id = $klient->postMelding($trening['spond_event_id'], $melding);

if (!$meldings_id) {
    $feil = $klient->sisteFeil ?: ('HTTP ' . $klient->sisteHttpKode);
    flash_sett('feil', 'Kunne ikke poste til Spond: ' . $feil);
    if ($fra === 'kamp-rediger') redirect('rekker/kamp-rediger?trening_id=' . $trening_id);
    if ($fra === 'rediger')      redirect('rekker/rediger?trening_id=' . $trening_id);
    redirect('rekker/vis?trening_id=' . $trening_id);
}

$pdo->prepare('UPDATE treninger SET spond_rekker_message_id = ? WHERE id = ?')
    ->execute([$meldings_id, $trening_id]);

flash_sett('ok', 'Rekker publisert til Spond.');
if ($fra === 'kamp-rediger') redirect('rekker/kamp-rediger?trening_id=' . $trening_id);
if ($fra === 'rediger')      redirect('rekker/rediger?trening_id=' . $trening_id);
redirect('rekker/vis?trening_id=' . $trening_id);
