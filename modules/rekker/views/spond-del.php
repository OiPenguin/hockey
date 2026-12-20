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

$rekker_url = rtrim(APP_URL, '/') . '/' . aktiv_lag()['slug'] . '/rekker/vis?trening_id=' . $trening_id;

// Bygg meldingstekst
$dato_no     = dato_no($trening['dato']);
$melding     = "Rekker til treningsøkten {$dato_no}: {$rekker_url}";

// Slett gammel melding hvis finnes
if ($trening['spond_rekker_message_id']) {
    $klient->slettMelding($trening['spond_event_id'], $trening['spond_rekker_message_id']);
    // Nullstill uansett utfall (kan allerede være slettet)
    $pdo->prepare('UPDATE treninger SET spond_rekker_message_id = NULL WHERE id = ?')
        ->execute([$trening_id]);
}

// Post ny melding
$meldings_id = $klient->postMelding($trening['spond_event_id'], $melding);

if (!$meldings_id) {
    $feil = $klient->sisteFeil ?: ('HTTP ' . $klient->sisteHttpKode);
    flash_sett('feil', 'Kunne ikke poste til Spond: ' . $feil);
    redirect('rekker/vis?trening_id=' . $trening_id);
}

$pdo->prepare('UPDATE treninger SET spond_rekker_message_id = ? WHERE id = ?')
    ->execute([$meldings_id, $trening_id]);

flash_sett('ok', 'Rekker-lenke sendt til Spond.');
redirect('rekker/vis?trening_id=' . $trening_id);
