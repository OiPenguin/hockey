<?php
declare(strict_types=1);
krev_rolle(2);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('rekker');
}

csrf_verifiser();

$pdo        = db();
$lag_id     = aktiv_lag_id();
$trening_id = (int)($_POST['trening_id'] ?? 0);

if (!$trening_id) {
    flash_sett('feil', 'Ugyldig trenings-ID.');
    redirect('rekker');
}

$trening_st = $pdo->prepare('SELECT * FROM treninger WHERE id = ? AND lag_id = ?');
$trening_st->execute([$trening_id, $lag_id]);
$trening_data = $trening_st->fetch();
if (!$trening_data || ($trening_data['type'] ?? 'trening') !== 'kamp') {
    redirect('rekker');
}

$deltakere_st = $pdo->prepare(
    'SELECT s.id, s.fornavn, s.etternavn, s.visningsnavn,
            ls.nivaa, ls.posisjon1, ls.posisjon2, ls.posisjon3
     FROM spillere s
     JOIN lag_spillere ls ON ls.spiller_id = s.id AND ls.lag_id = ?
     JOIN deltakelse d ON d.spiller_id = s.id AND d.trening_id = ?
     WHERE s.aktiv = 1 AND ls.aktiv = 1'
);
$deltakere_st->execute([$lag_id, $trening_id]);
$spillere = $deltakere_st->fetchAll();

usort($spillere, fn($a, $b) => ($b['nivaa'] ?? 0) <=> ($a['nivaa'] ?? 0));

// Skill ut keeper
$keeper_id    = null;
$feltspillere = [];
foreach ($spillere as $sp) {
    if (($sp['posisjon1'] ?? '') === 'keeper' && $keeper_id === null) {
        $keeper_id = (int)$sp['id'];
    } else {
        $feltspillere[] = $sp;
    }
}

$felt_pos = ['venstre_wing', 'senter', 'hoeyre_wing', 'venstre_back', 'hoeyre_back'];

// Posisjonsprioritet: foretrukket posisjon → liste over foretrukne slots i rekken
$pos_pri = [
    'venstre_wing'  => ['venstre_wing', 'hoeyre_wing', 'senter', 'venstre_back', 'hoeyre_back'],
    'hoeyre_wing'   => ['hoeyre_wing', 'venstre_wing', 'senter', 'hoeyre_back', 'venstre_back'],
    'senter'        => ['senter', 'venstre_wing', 'hoeyre_wing', 'venstre_back', 'hoeyre_back'],
    'wing'          => ['venstre_wing', 'hoeyre_wing', 'senter', 'venstre_back', 'hoeyre_back'],
    'venstre_back'  => ['venstre_back', 'hoeyre_back', 'venstre_wing', 'hoeyre_wing', 'senter'],
    'hoeyre_back'   => ['hoeyre_back', 'venstre_back', 'hoeyre_wing', 'venstre_wing', 'senter'],
    'back'          => ['venstre_back', 'hoeyre_back', 'venstre_wing', 'hoeyre_wing', 'senter'],
];

// Bestem antall rekker (5 feltspillere per rekke, overskudd går til ventesone)
$antall_rekker = max(1, min(6, (int)ceil(count($feltspillere) / 5)));

// Initialiser tomme slots
$slots = [];
for ($r = 1; $r <= $antall_rekker; $r++) {
    $slots[$r] = array_fill_keys($felt_pos, null);
}

// Fordel spillere til rekker (topp 5 til rekke 1, neste 5 til rekke 2, osv.)
// Overskytende spillere over antall_rekker * 5 vises i ventesone
foreach ($feltspillere as $idx => $sp) {
    $rekke = (int)floor($idx / 5) + 1;
    if ($rekke > $antall_rekker) break;

    // Bygg posisjonsrekkefølge for denne spilleren
    $pref = [];
    foreach (['posisjon1', 'posisjon2', 'posisjon3'] as $pk) {
        $p = $sp[$pk] ?? '';
        if ($p && $p !== 'keeper' && isset($pos_pri[$p])) {
            foreach ($pos_pri[$p] as $slot) {
                if (!in_array($slot, $pref, true)) $pref[] = $slot;
            }
        }
    }
    // Legg til resterende posisjoner som fallback
    foreach ($felt_pos as $slot) {
        if (!in_array($slot, $pref, true)) $pref[] = $slot;
    }

    foreach ($pref as $slot) {
        if ($slots[$rekke][$slot] === null) {
            $slots[$rekke][$slot] = (int)$sp['id'];
            break;
        }
    }
}

// Lagre rekker
$pdo->prepare('DELETE FROM rekker WHERE trening_id = ?')->execute([$trening_id]);

$stmt = $pdo->prepare(
    'INSERT INTO rekker (trening_id, lag_id, lag_navn, rekke_nr,
     keeper, venstre_back, hoeyre_back, venstre_wing, senter, hoeyre_wing)
     VALUES (?, 1, ?, ?, ?, ?, ?, ?, ?, ?)'
);

for ($r = 1; $r <= $antall_rekker; $r++) {
    $stmt->execute([
        $trening_id,
        'Rekker',
        $r,
        $r === 1 ? $keeper_id : null,
        $slots[$r]['venstre_back'],
        $slots[$r]['hoeyre_back'],
        $slots[$r]['venstre_wing'],
        $slots[$r]['senter'],
        $slots[$r]['hoeyre_wing'],
    ]);
}

flash_sett('ok', 'Rekker foreslått – kontroller og juster ved behov.');
redirect('rekker/kamp-rediger?trening_id=' . $trening_id);
