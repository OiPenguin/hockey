<?php
declare(strict_types=1);
krev_rolle(2);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('rekker');
}

csrf_verifiser();

$pdo        = db();
$trening_id = (int)($_POST['trening_id'] ?? 0);

if (!$trening_id) {
    flash_sett('feil', 'Ugyldig trenings-ID.');
    redirect('rekker');
}

$antall_rekker = max(1, min(6, (int)($_POST['antall_rekker'] ?? 3)));
$keeper_id     = (int)($_POST['keeper_id'] ?? 0) ?: null;

// Slett eksisterende rekker for denne kampen (bare lag_id=1 for kamp, men slett alt for ryddighet)
$pdo->prepare('DELETE FROM rekker WHERE trening_id = ?')->execute([$trening_id]);

$stmt = $pdo->prepare(
    'INSERT INTO rekker (trening_id, lag_id, lag_navn, rekke_nr,
     keeper, venstre_back, hoeyre_back, venstre_wing, senter, hoeyre_wing)
     VALUES (?, 1, ?, ?, ?, ?, ?, ?, ?, ?)'
);

$spillerpos = ['venstre_back', 'hoeyre_back', 'venstre_wing', 'senter', 'hoeyre_wing'];

for ($rekke = 1; $rekke <= $antall_rekker; $rekke++) {
    $verdier = [];
    foreach ($spillerpos as $pos) {
        $verdier[$pos] = (int)($_POST["rekke{$rekke}_{$pos}"] ?? 0) ?: null;
    }

    $stmt->execute([
        $trening_id,
        'Rekker',
        $rekke,
        $rekke === 1 ? $keeper_id : null,
        $verdier['venstre_back'],
        $verdier['hoeyre_back'],
        $verdier['venstre_wing'],
        $verdier['senter'],
        $verdier['hoeyre_wing'],
    ]);
}

flash_sett('ok', 'Rekker lagret. Klikk «Publiser til Spond» for å dele med deltakerne.');
redirect('rekker/kamp-rediger?trening_id=' . $trening_id);
