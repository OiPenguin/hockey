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

// Lagre historikk for lærende system
try {
    $lag_id_hist = aktiv_lag_id();
    $pdo->prepare('DELETE FROM rekkers_historikk WHERE lag_id = ? AND trening_id = ?')
        ->execute([$lag_id_hist, $trening_id]);

    $hist_stmt = $pdo->prepare(
        'INSERT OR IGNORE INTO rekkers_historikk (lag_id, trening_id, spiller_id, team_nr) VALUES (?, ?, ?, ?)'
    );
    $spillerpos_all = ['keeper', 'venstre_back', 'hoeyre_back', 'venstre_wing', 'senter', 'hoeyre_wing'];
    for ($lag = 1; $lag <= 2; $lag++) {
        $team_spillere = [];
        for ($rekke = 1; $rekke <= 4; $rekke++) {
            foreach ($spillerpos_all as $pos) {
                $key = $pos === 'keeper' ? "lag{$lag}_keeper" : "lag{$lag}_rekke{$rekke}_{$pos}";
                $sp_id = (int)($_POST[$key] ?? 0) ?: null;
                if ($sp_id) $team_spillere[] = $sp_id;
            }
        }
        foreach (array_unique($team_spillere) as $sp_id) {
            $hist_stmt->execute([$lag_id_hist, $trening_id, $sp_id, $lag]);
        }
    }
} catch (Exception $_e) {}

// Spond-kommentar: post/oppdater rekker-lenke hver gang rekker lagres (slett gammel + post ny)
$spond_ok   = null; // null = ikke forsøkt, true = ok, false = feilet
$spond_feil = '';
try {
    $t = $pdo->prepare('SELECT * FROM treninger WHERE id = ?');
    $t->execute([$trening_id]);
    $trening = $t->fetch();
    if ($trening && $trening['spond_event_id']) {
        require_once __DIR__ . '/../../../includes/spond.php';
        $klient = spond_klient_innlogget();
        if (!$klient) {
            $spond_ok   = false;
            $spond_feil = 'Spond-innlogging feilet. Sjekk innstillingene.';
            error_log("Spond kommentar rekker: innlogging feilet for trening {$trening_id}");
        } else {
            // Slett gammel kommentar hvis den finnes (ignorer feil ved manuell sletting i Spond)
            if ($trening['spond_rekker_message_id']) {
                $klient->slettMelding($trening['spond_event_id'], $trening['spond_rekker_message_id']);
                $pdo->prepare('UPDATE treninger SET spond_rekker_message_id = NULL WHERE id = ?')
                    ->execute([$trening_id]);
            }
            $rekker_url = rtrim(APP_URL, '/') . '/' . aktiv_lag()['slug'] . '/rekker/vis?trening_id=' . $trening_id;
            $dato_no    = dato_no($trening['dato']);
            $k_stmt     = $pdo->prepare('SELECT deling_token FROM kampsekretariat_kamper WHERE trening_id = ? LIMIT 1');
            $k_stmt->execute([$trening_id]);
            $kamp_rad   = $k_stmt->fetch();
            $melding    = "Rekker for {$dato_no}: {$rekker_url}";
            if ($kamp_rad && $kamp_rad['deling_token']) {
                $live_url  = rtrim(APP_URL, '/') . '/live?t='  . urlencode($kamp_rad['deling_token']);
                $tavle_url = rtrim(APP_URL, '/') . '/tavle?t=' . urlencode($kamp_rad['deling_token']);
                $melding  .= "\n\nLive: {$live_url}\nResultattavle: {$tavle_url}";
            } else {
                $melding .= "\n\nLenke til live og resultattavle vil bli publisert når kampen starter.";
            }
            $mid = $klient->postMelding($trening['spond_event_id'], $melding);
            if ($mid) {
                $pdo->prepare('UPDATE treninger SET spond_rekker_message_id = ? WHERE id = ?')
                    ->execute([$mid, $trening_id]);
                $spond_ok = true;
            } else {
                $spond_ok   = false;
                $spond_feil = $klient->sisteFeil ?: 'Ukjent feil';
                error_log("Spond kommentar rekker feilet for trening {$trening_id}: {$spond_feil}");
            }
        }
    }
} catch (Exception $_e) {
    $spond_ok   = false;
    $spond_feil = $_e->getMessage();
    error_log("Spond kommentar rekker exception for trening {$trening_id}: {$spond_feil}");
}

if ($spond_ok === true) {
    flash_sett('ok', 'Rekker lagret. Lenke postet til Spond-aktiviteten.');
} elseif ($spond_ok === false) {
    flash_sett('advarsel', 'Rekker lagret, men Spond-kommentar feilet: ' . $spond_feil);
} else {
    flash_sett('ok', 'Rekker lagret.');
}

redirect('rekker/rediger?trening_id=' . $trening_id);
