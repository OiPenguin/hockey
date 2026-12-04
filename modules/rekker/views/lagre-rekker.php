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
    flash_sett('feil', 'Ugyldig trening-ID.');
    redirect('rekker');
}

// Slett eksisterende rekker for denne treningsøkten
$pdo->prepare('DELETE FROM rekker WHERE trening_id = ?')->execute([$trening_id]);

// Bygg rekker fra POST-data
// Forventet feltnavn: lag{1|2}_rekke{1|2}_{posisjon} og lag{1|2}_keeper
$lag_navn = [
    1 => innstilling('lag_a_navn', 'Lag A'),
    2 => innstilling('lag_b_navn', 'Lag B'),
];

$stmt = $pdo->prepare(
    'INSERT INTO rekker (trening_id, lag_id, lag_navn, rekke_nr,
     keeper, venstre_back, hoeyre_back, venstre_wing, senter, hoeyre_wing)
     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
);

$spillerpos = ['venstre_back', 'hoeyre_back', 'venstre_wing', 'senter', 'hoeyre_wing'];

for ($lag = 1; $lag <= 2; $lag++) {
    $keeper_id = (int)($_POST["lag{$lag}_keeper"] ?? 0) ?: null;

    for ($rekke = 1; $rekke <= 2; $rekke++) {
        $verdier = [];
        foreach ($spillerpos as $pos) {
            $verdier[$pos] = (int)($_POST["lag{$lag}_rekke{$rekke}_{$pos}"] ?? 0) ?: null;
        }

        // Bare lagre rekken hvis minst én spiller er plassert
        $har_spillere = $keeper_id !== null || array_filter($verdier) !== [];
        if ($lag === 1 && $rekke === 1) $har_spillere = true; // Alltid lagre minst rekke 1 for lag 1

        $stmt->execute([
            $trening_id,
            $lag,
            $lag_navn[$lag],
            $rekke,
            $rekke === 1 ? $keeper_id : null, // Keeper bare på rekke 1
            $verdier['venstre_back'],
            $verdier['hoeyre_back'],
            $verdier['venstre_wing'],
            $verdier['senter'],
            $verdier['hoeyre_wing'],
        ]);
    }
}

flash_sett('ok', 'Rekker lagret.');
redirect('rekker/rediger?trening_id=' . $trening_id);
