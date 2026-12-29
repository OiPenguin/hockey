<?php
declare(strict_types=1);
krev_rolle(2);
csrf_verifiser();

$id    = (int)($_POST['id'] ?? 0);
$felt  = $_POST['felt'] ?? '';
$verdi = $_POST['verdi'] ?? '';

parse_str($_POST['tilbake_qs'] ?? '', $tilbake_params);
$safe_qs = array_filter(array_intersect_key($tilbake_params, array_flip(['sorter', 'ret', 'inaktive', 'status', 'pos', 'akt'])));
$tilbake = 'admin/spillere' . ($safe_qs ? '?' . http_build_query($safe_qs) : '');

$tillattefelt_lag      = ['spillerstatus', 'nivaa', 'posisjon1', 'foretrukket_medspiller1', 'foretrukket_medspiller2', 'draktnummer', 'aktiv'];
$tillattefelt_spiller  = ['visningsnavn'];

if (!$id || (!in_array($felt, $tillattefelt_lag, true) && !in_array($felt, $tillattefelt_spiller, true))) {
    flash_sett('feil', 'Ugyldig forespørsel.');
    redirect($tilbake);
}

if ($felt === 'spillerstatus' && !in_array($verdi, ['lag', 'gjest', 'lagledelse', 'passiv'], true)) {
    flash_sett('feil', 'Ugyldig status.');
    redirect($tilbake);
}

if ($felt === 'nivaa') {
    $verdi = (string)max(1, min(10, (int)$verdi));
}

if ($felt === 'draktnummer') {
    $n = (int)$verdi;
    $verdi = $n >= 1 && $n <= 99 ? (string)$n : null;
}

if ($felt === 'posisjon1' && !in_array($verdi, ['', 'keeper', 'venstre_wing', 'senter', 'hoeyre_wing', 'venstre_back', 'hoeyre_back'], true)) {
    flash_sett('feil', 'Ugyldig posisjon.');
    redirect($tilbake);
}

if (in_array($felt, ['foretrukket_medspiller1', 'foretrukket_medspiller2'], true)) {
    $verdi = (int)$verdi > 0 ? (string)(int)$verdi : null;
}

if ($felt === 'aktiv') {
    $verdi = $verdi === '1' ? '1' : '0';
    flash_sett('ok', $verdi === '1' ? 'Spiller aktivert.' : 'Spiller deaktivert.');
}

$pdo = db();

if (in_array($felt, $tillattefelt_spiller, true)) {
    $pdo->prepare("UPDATE spillere SET {$felt} = ? WHERE id = ?")
        ->execute([$verdi === '' ? null : $verdi, $id]);
} else {
    $pdo->prepare("UPDATE lag_spillere SET {$felt} = ? WHERE spiller_id = ? AND lag_id = ?")
        ->execute([$verdi === '' ? null : $verdi, $id, aktiv_lag_id()]);
}

redirect($tilbake);
