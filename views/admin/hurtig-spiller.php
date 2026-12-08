<?php
declare(strict_types=1);
krev_rolle(2);
csrf_verifiser();

$id    = (int)($_POST['id'] ?? 0);
$felt  = $_POST['felt'] ?? '';
$verdi = $_POST['verdi'] ?? '';

$tillattefelt_lag      = ['spillerstatus', 'nivaa', 'posisjon1', 'foretrukket_medspiller1', 'foretrukket_medspiller2', 'aktiv'];
$tillattefelt_spiller  = ['visningsnavn'];

if (!$id || (!in_array($felt, $tillattefelt_lag, true) && !in_array($felt, $tillattefelt_spiller, true))) {
    flash_sett('feil', 'Ugyldig forespørsel.');
    redirect('admin/spillere');
}

if ($felt === 'spillerstatus' && !in_array($verdi, ['lag', 'gjest', 'lagledelse', 'passiv'], true)) {
    flash_sett('feil', 'Ugyldig status.');
    redirect('admin/spillere');
}

if ($felt === 'nivaa') {
    $verdi = (string)max(1, min(10, (int)$verdi));
}

if ($felt === 'posisjon1' && !in_array($verdi, ['', 'keeper', 'venstre_wing', 'senter', 'hoeyre_wing', 'venstre_back', 'hoeyre_back'], true)) {
    flash_sett('feil', 'Ugyldig posisjon.');
    redirect('admin/spillere');
}

if (in_array($felt, ['foretrukket_medspiller1', 'foretrukket_medspiller2'], true)) {
    $verdi = (int)$verdi > 0 ? (string)(int)$verdi : null;
}

if ($felt === 'aktiv') {
    $verdi = $verdi === '1' ? '1' : '0';
}

$pdo = db();

if (in_array($felt, $tillattefelt_spiller, true)) {
    $pdo->prepare("UPDATE spillere SET {$felt} = ? WHERE id = ?")
        ->execute([$verdi === '' ? null : $verdi, $id]);
} else {
    $pdo->prepare("UPDATE lag_spillere SET {$felt} = ? WHERE spiller_id = ? AND lag_id = ?")
        ->execute([$verdi === '' ? null : $verdi, $id, aktiv_lag_id()]);
}

redirect('admin/spillere');
