<?php
declare(strict_types=1);
krev_rolle(2);

require_once __DIR__ . '/../includes/algoritme.php';
require_once __DIR__ . '/../includes/resultat.php';

$pdo        = db();
$lag_id     = aktiv_lag_id();
$trening_id = (int)($_GET['trening_id'] ?? $_POST['trening_id'] ?? 0);

if (!$trening_id) {
    flash_sett('feil', 'Ingen trenings-ID oppgitt.');
    redirect('rekker');
}

// ── POST: Legg til / fjern deltaker ──────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['handling'] ?? '') === 'deltaker') {
    csrf_verifiser();
    $spiller_id      = (int)($_POST['spiller_id'] ?? 0);
    $deltaker_hndl   = $_POST['deltaker_handling'] ?? '';

    if ($spiller_id) {
        if ($deltaker_hndl === 'legg_til') {
            try {
                $pdo->prepare('INSERT OR IGNORE INTO deltakelse (trening_id, spiller_id) VALUES (?, ?)')
                    ->execute([$trening_id, $spiller_id]);
            } catch (Exception $e) {}
        } elseif ($deltaker_hndl === 'fjern') {
            $pdo->prepare('DELETE FROM deltakelse WHERE trening_id = ? AND spiller_id = ?')
                ->execute([$trening_id, $spiller_id]);
        }
    }
    redirect('rekker/rediger?trening_id=' . $trening_id);
}

// ── POST: Legg til ukjent Spond-deltaker i spillerlisten ─────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['handling'] ?? '') === 'spond_legg_til_spiller') {
    csrf_verifiser();
    $fornavn   = trim($_POST['fornavn']   ?? '');
    $etternavn = trim($_POST['etternavn'] ?? '');
    $epost     = trim($_POST['epost']     ?? '') ?: null;
    $telefon   = trim($_POST['telefon']   ?? '') ?: null;
    $spond_id  = trim($_POST['spond_id']  ?? '') ?: null;
    $idx       = (int)($_POST['ukjent_idx'] ?? -1);
    if ($fornavn && $etternavn) {
        $pdo->prepare('INSERT INTO spillere (fornavn, etternavn, epost, telefon, spond_id, aktiv) VALUES (?, ?, ?, ?, ?, 1)')
            ->execute([$fornavn, $etternavn, $epost, $telefon, $spond_id]);
        $spiller_id = (int)$pdo->lastInsertId();
        $pdo->prepare('INSERT OR IGNORE INTO lag_spillere (lag_id, spiller_id, aktiv) VALUES (?, ?, 1)')
            ->execute([$lag_id, $spiller_id]);
        $pdo->prepare('INSERT OR IGNORE INTO deltakelse (trening_id, spiller_id) VALUES (?, ?)')
            ->execute([$trening_id, $spiller_id]);
        $sess_key = 'spond_ukjente_' . $trening_id;
        if (isset($_SESSION[$sess_key][$idx])) {
            array_splice($_SESSION[$sess_key], $idx, 1);
            if (!$_SESSION[$sess_key]) unset($_SESSION[$sess_key]);
        }
        flash_sett('ok', "{$fornavn} {$etternavn} er lagt til i spillerlisten og treningen.");
    }
    redirect('rekker/rediger?trening_id=' . $trening_id);
}

// ── POST: Avvis ukjent Spond-deltaker (fjern fra session) ────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['handling'] ?? '') === 'spond_avvis_ukjent') {
    csrf_verifiser();
    $idx      = (int)($_POST['ukjent_idx'] ?? -1);
    $sess_key = 'spond_ukjente_' . $trening_id;
    if (isset($_SESSION[$sess_key][$idx])) {
        array_splice($_SESSION[$sess_key], $idx, 1);
        if (!$_SESSION[$sess_key]) unset($_SESSION[$sess_key]);
    }
    redirect('rekker/rediger?trening_id=' . $trening_id);
}

// ── POST: Synkroniser deltakere fra Spond ────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['handling'] ?? '') === 'spond_sync') {
    csrf_verifiser();
    $sync_stmt = $pdo->prepare('SELECT spond_event_id FROM treninger WHERE id = ? AND lag_id = ?');
    $sync_stmt->execute([$trening_id, aktiv_lag_id()]);
    $sync_spond_id = $sync_stmt->fetchColumn();
    if (!$sync_spond_id) {
        flash_sett('feil', 'Treningen er ikke koblet til Spond.');
        redirect('rekker/rediger?trening_id=' . $trening_id);
    }
    require_once __DIR__ . '/../../../includes/spond.php';
    $gruppe_id = innstilling('spond_gruppe_id', '');
    $klient    = $gruppe_id ? spond_klient_innlogget() : null;
    if (!$klient) {
        flash_sett('feil', 'Spond-innlogging feilet. Sjekk innstillingene.');
        redirect('rekker/rediger?trening_id=' . $trening_id);
    }
    $h = $klient->hentHendelse($sync_spond_id);
    if (!$h) {
        flash_sett('feil', 'Kunne ikke hente hendelsen fra Spond. ' . $klient->sisteFeil);
        redirect('rekker/rediger?trening_id=' . $trening_id);
    }
    $pameldte = spond_finn_pameldte($klient, $h, $gruppe_id, aktiv_lag_id());
    if ($pameldte === null) {
        flash_sett('feil', 'Kunne ikke hente deltakerliste fra Spond. ' . $klient->sisteFeil);
        redirect('rekker/rediger?trening_id=' . $trening_id);
    }
    $akseptert = array_keys($pameldte['spillere']);

    $tel = $pdo->prepare('SELECT COUNT(*) FROM deltakelse WHERE trening_id = ?');
    $tel->execute([$trening_id]);
    $for = (int)$tel->fetchColumn();
    $ins = $pdo->prepare('INSERT OR IGNORE INTO deltakelse (trening_id, spiller_id) VALUES (?, ?)');
    foreach ($akseptert as $sid) { $ins->execute([$trening_id, $sid]); }
    $tel->execute([$trening_id]);
    $lagt_til = (int)$tel->fetchColumn() - $for;

    // Fjern deltakere som er Spond-koblet men ikke lenger er påmeldt
    $koblet_stmt = $pdo->prepare(
        'SELECT d.spiller_id FROM deltakelse d
         JOIN spillere s ON s.id = d.spiller_id
         WHERE d.trening_id = ? AND s.spond_id IS NOT NULL'
    );
    $koblet_stmt->execute([$trening_id]);
    $fjern = array_diff(
        array_map('intval', array_column($koblet_stmt->fetchAll(), 'spiller_id')),
        $akseptert
    );
    $del_stmt = $pdo->prepare('DELETE FROM deltakelse WHERE trening_id = ? AND spiller_id = ?');
    foreach ($fjern as $sid) { $del_stmt->execute([$trening_id, $sid]); }
    $fjernet = count($fjern);

    $deler = [];
    if ($lagt_til > 0) $deler[] = "{$lagt_til} ny" . ($lagt_til === 1 ? '' : 'e') . " deltaker" . ($lagt_til === 1 ? '' : 'e') . " lagt til";
    if ($fjernet  > 0) $deler[] = "{$fjernet} fjernet";
    $melding = $deler ? implode(', ', $deler) . ' fra Spond.' : 'Ingen endringer i Spond siden sist.';
    // Lagre ukjente i session så de kan legges til uten å forlate siden
    $sess_key = 'spond_ukjente_' . $trening_id;
    if ($pameldte['ukjente']) {
        $_SESSION[$sess_key] = $pameldte['ukjente'];
    } else {
        unset($_SESSION[$sess_key]);
    }
    flash_sett('ok', $melding);
    redirect('rekker/rediger?trening_id=' . $trening_id);
}

// ── POST: Lagre treningsresultat ─────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['handling'] ?? '') === 'resultat') {
    csrf_verifiser();
    resultat_lagre_fra_post($trening_id);
    redirect('rekker/rediger?trening_id=' . $trening_id);
}

// ── POST: Slett rekker (nullstill) ───────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['handling'] ?? '') === 'slett_rekker') {
    csrf_verifiser();
    $pdo->prepare(
        'DELETE FROM rekker WHERE trening_id = (SELECT id FROM treninger WHERE id = ? AND lag_id = ?)'
    )->execute([$trening_id, $lag_id]);
    redirect('rekker/rediger?trening_id=' . $trening_id . '&tom=1');
}

$trening = $pdo->prepare(
    'SELECT t.*, s.navn AS sted_navn, s.adresse AS sted_adresse FROM treninger t LEFT JOIN steder s ON s.id = t.sted_id WHERE t.id = ? AND t.lag_id = ?'
);
$trening->execute([$trening_id, $lag_id]);
$trening = $trening->fetch();
if (!$trening) {
    flash_sett('feil', 'Trening ikke funnet.');
    redirect('rekker');
}

// Kamp-aktiviteter har eget oppsett
if (($trening['type'] ?? 'trening') === 'kamp') {
    redirect('rekker/kamp-rediger?trening_id=' . $trening_id);
}

$treningsresultat = resultat_hent($trening_id);
$spond_ukjente = $_SESSION['spond_ukjente_' . $trening_id] ?? [];

// Hent deltakere for denne treningsøkten (med per-lag data)
$deltakere = $pdo->prepare(
    'SELECT s.id, s.fornavn, s.etternavn, s.visningsnavn, s.bilde,
            ls.draktnummer, ls.nivaa, ls.posisjon1, ls.posisjon2, ls.posisjon3,
            ls.spillerstatus, ls.foretrukket_medspiller1, ls.foretrukket_medspiller2
     FROM spillere s
     JOIN lag_spillere ls ON ls.spiller_id = s.id AND ls.lag_id = ?
     JOIN deltakelse d ON d.spiller_id = s.id AND d.trening_id = ?
     WHERE s.aktiv = 1 AND ls.aktiv = 1
     ORDER BY s.etternavn, s.fornavn'
);
$deltakere->execute([$lag_id, $trening_id]);
$deltakere = $deltakere->fetchAll();
$bilder    = array_column($deltakere, 'bilde', 'id');
$numre     = array_column($deltakere, 'draktnummer', 'id');

// Hent alle aktive spillere for dette laget (for å legge til manuelt)
$sp_stmt = $pdo->prepare(
    'SELECT s.id, s.fornavn, s.etternavn, s.visningsnavn, ls.posisjon1, ls.nivaa
     FROM spillere s
     JOIN lag_spillere ls ON ls.spiller_id = s.id AND ls.lag_id = ? AND ls.aktiv = 1
     WHERE s.aktiv = 1 ORDER BY s.etternavn, s.fornavn'
);
$sp_stmt->execute([$lag_id]);
$alle_spillere = $sp_stmt->fetchAll();

// Hent allerede lagrede rekker
$lagrede_rekker = $pdo->prepare(
    'SELECT * FROM rekker WHERE trening_id = ? ORDER BY lag_id, rekke_nr'
);
$lagrede_rekker->execute([$trening_id]);
$lagrede_rekker = $lagrede_rekker->fetchAll();

// Bruk lagrede lagnavn (snapshot) om de finnes, ellers gjeldende innstilling
$lag_a_navn = innstilling('lag_a_navn', 'Lag A');
$lag_b_navn = innstilling('lag_b_navn', 'Lag B');
foreach ($lagrede_rekker as $_r) {
    if ((int)$_r['lag_id'] === 1 && $_r['lag_navn']) $lag_a_navn = $_r['lag_navn'];
    if ((int)$_r['lag_id'] === 2 && $_r['lag_navn']) $lag_b_navn = $_r['lag_navn'];
}
$lag_navn_map = [1 => $lag_a_navn, 2 => $lag_b_navn];

$har_lagrede = !empty($lagrede_rekker);

// Regenerer (Reshuffle): slett lagrede rekker og kjør algoritmen på nytt med ny seed
if (!empty($_GET['regenerer']) && $har_lagrede) {
    $pdo->prepare('DELETE FROM rekker WHERE trening_id = ?')->execute([$trening_id]);
    $lagrede_rekker = [];
    $har_lagrede = false;
}

// Juster: behold eksisterende rekker, fjern fraværende spillere, plasser nye
if (!empty($_GET['juster']) && $har_lagrede && !empty($deltakere)) {
    $deltaker_ids = array_column($deltakere, null, 'id');
    $alle_pos = ['keeper', 'venstre_back', 'hoeyre_back', 'venstre_wing', 'senter', 'hoeyre_wing'];

    // Bygg slot-struktur fra lagrede rekker
    $slots = [];
    foreach ($lagrede_rekker as $r) {
        $lnr = (int)$r['lag_id'];
        $rnr = (int)$r['rekke_nr'];
        foreach ($alle_pos as $pos) {
            $slots[$lnr][$rnr][$pos] = (int)$r[$pos] ?: null;
        }
    }

    // Fjern spillere som ikke er i deltakerlisten
    foreach ($slots as $lnr => &$rekker) {
        foreach ($rekker as $rnr => &$rekke) {
            foreach ($rekke as $pos => &$sp_id) {
                if ($sp_id !== null && !isset($deltaker_ids[$sp_id])) {
                    $sp_id = null;
                }
            }
        }
    }
    unset($rekker, $rekke, $sp_id);

    // Finn spillere som ikke er plassert
    $fordelt = [];
    foreach ($slots as $lnr => $rekker) {
        foreach ($rekker as $rnr => $rekke) {
            foreach ($rekke as $sp_id) {
                if ($sp_id !== null) $fordelt[$sp_id] = true;
            }
        }
    }
    $ufordelt = array_filter($deltakere, fn($d) => !isset($fordelt[(int)$d['id']]));
    usort($ufordelt, fn($a, $b) => ($b['nivaa'] ?? 5) <=> ($a['nivaa'] ?? 5));

    // Plasser ufordelte spillere i tomme slots etter posisjonsønske, med fallback til ledige slots
    $felt_pos_juster = ['venstre_back', 'hoeyre_back', 'venstre_wing', 'senter', 'hoeyre_wing'];
    foreach ($ufordelt as $sp) {
        $prefs = array_filter([$sp['posisjon1'] ?? '', $sp['posisjon2'] ?? '', $sp['posisjon3'] ?? '']);
        $plassert = false;
        // Forsøk foretrukne posisjoner
        foreach ($prefs as $pref_pos) {
            if (!in_array($pref_pos, $alle_pos, true)) continue;
            foreach ($slots as $lnr => &$rekker) {
                foreach ($rekker as $rnr => &$rekke) {
                    if (isset($rekke[$pref_pos]) && $rekke[$pref_pos] === null) {
                        $rekke[$pref_pos] = (int)$sp['id'];
                        $plassert = true;
                        break 3;
                    }
                }
            }
            unset($rekke, $rekker);
            if ($plassert) break;
        }
        // Fallback: plasser i første ledige feltsposisjon (ikke keeper)
        if (!$plassert) {
            foreach ($felt_pos_juster as $fallback_pos) {
                foreach ($slots as $lnr => &$rekker) {
                    foreach ($rekker as $rnr => &$rekke) {
                        if (isset($rekke[$fallback_pos]) && $rekke[$fallback_pos] === null) {
                            $rekke[$fallback_pos] = (int)$sp['id'];
                            $plassert = true;
                            break 3;
                        }
                    }
                }
                unset($rekke, $rekker);
                if ($plassert) break;
            }
        }
    }

    // Lagre justerte rekker til DB og omdiriger
    $pdo->prepare('DELETE FROM rekker WHERE trening_id = ?')->execute([$trening_id]);
    $ins = $pdo->prepare(
        'INSERT INTO rekker (trening_id, lag_id, lag_navn, rekke_nr, keeper,
         venstre_back, hoeyre_back, venstre_wing, senter, hoeyre_wing)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    foreach ($slots as $lnr => $rekker) {
        foreach ($rekker as $rnr => $rekke) {
            $ins->execute([
                $trening_id, $lnr, $lag_navn_map[$lnr] ?? "Lag $lnr", $rnr,
                $rnr === 1 ? $rekke['keeper'] : null,
                $rekke['venstre_back'], $rekke['hoeyre_back'],
                $rekke['venstre_wing'], $rekke['senter'], $rekke['hoeyre_wing'],
            ]);
        }
    }
    flash_sett('ok', 'Rekker justert basert på endringer i deltakerlisten.');
    redirect('rekker/rediger?trening_id=' . $trening_id);
}

// Etter «Slett rekker»: tomt oppsett med alle i ventesonen, uten nytt automatisk forslag
$vis_tom = !empty($_GET['tom']) && empty($lagrede_rekker);

// Auto-sync fra Spond ved hvert åpning av rekkeeditor (ikke ved POST, juster eller regenerer)
$auto_sync_nye = 0;
if (!$vis_tom && !empty($trening['spond_event_id']) && empty($_GET['juster']) && empty($_GET['regenerer']) && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    try {
        require_once __DIR__ . '/../../../includes/spond.php';
        $gruppe_id_as = innstilling('spond_gruppe_id', '');
        $klient_as    = $gruppe_id_as ? spond_klient_innlogget() : null;
        if ($klient_as) {
            $h_as = $klient_as->hentHendelse($trening['spond_event_id']);
            if ($h_as) {
                $pameldte_as = spond_finn_pameldte($klient_as, $h_as, $gruppe_id_as, $lag_id);
                if ($pameldte_as !== null) {
                    $count_foer = count($deltakere);
                    $ins_as = $pdo->prepare('INSERT OR IGNORE INTO deltakelse (trening_id, spiller_id) VALUES (?, ?)');
                    foreach (array_keys($pameldte_as['spillere']) as $sid) {
                        $ins_as->execute([$trening_id, $sid]);
                    }
                    // Hent deltakere på nytt etter sync
                    $d2 = $pdo->prepare(
                        'SELECT s.id, s.fornavn, s.etternavn, s.visningsnavn, s.bilde,
                                ls.draktnummer, ls.nivaa, ls.posisjon1, ls.posisjon2, ls.posisjon3,
                                ls.spillerstatus, ls.foretrukket_medspiller1, ls.foretrukket_medspiller2
                         FROM spillere s
                         JOIN lag_spillere ls ON ls.spiller_id = s.id AND ls.lag_id = ?
                         JOIN deltakelse d ON d.spiller_id = s.id AND d.trening_id = ?
                         WHERE s.aktiv = 1 AND ls.aktiv = 1
                         ORDER BY s.etternavn, s.fornavn'
                    );
                    $d2->execute([$lag_id, $trening_id]);
                    $deltakere = $d2->fetchAll();
                    $bilder    = array_column($deltakere, 'bilde', 'id');
                    $numre     = array_column($deltakere, 'draktnummer', 'id');
                    $auto_sync_nye = count($deltakere) - $count_foer;
                }
            }
        }
    } catch (Exception $_e) {}
}

$alle_sp_indeks = array_column($alle_spillere, null, 'id');
$alle_sp_indeks += array_column($deltakere, null, 'id');

if (!empty($lagrede_rekker)) {
    // Bygg resultat fra lagrede rekker
    $result = ['lag' => [], 'ventesone' => [], 'antall' => count($deltakere)];
    $fordelt_ids = [];

    for ($lagnr = 1; $lagnr <= 2; $lagnr++) {
        $lag_rekker = array_filter($lagrede_rekker, fn($r) => (int)$r['lag_id'] === $lagnr);
        $lag_data   = ['lag_id' => $lagnr, 'navn' => $lagnr === 1 ? $lag_a_navn : $lag_b_navn, 'rekker' => [], 'keeper' => null];

        foreach ($lag_rekker as $r) {
            $nr = (int)$r['rekke_nr'];
            $lag_data['rekker'][$nr] = [
                'venstre_back' => $r['venstre_back'] ? ($alle_sp_indeks[(int)$r['venstre_back']] ?? null) : null,
                'hoeyre_back'  => $r['hoeyre_back']  ? ($alle_sp_indeks[(int)$r['hoeyre_back']]  ?? null) : null,
                'venstre_wing' => $r['venstre_wing'] ? ($alle_sp_indeks[(int)$r['venstre_wing']] ?? null) : null,
                'senter'       => $r['senter']        ? ($alle_sp_indeks[(int)$r['senter']]        ?? null) : null,
                'hoeyre_wing'  => $r['hoeyre_wing']  ? ($alle_sp_indeks[(int)$r['hoeyre_wing']]  ?? null) : null,
                'keeper'       => $r['keeper']        ? ($alle_sp_indeks[(int)$r['keeper']]        ?? null) : null,
            ];
            if ($r['keeper'] && isset($alle_sp_indeks[(int)$r['keeper']])) {
                $lag_data['keeper'] = $alle_sp_indeks[(int)$r['keeper']];
            }
            // Samle IDs for alle plasserte spillere
            foreach (['venstre_back','hoeyre_back','venstre_wing','senter','hoeyre_wing','keeper'] as $pos) {
                if (!empty($r[$pos])) $fordelt_ids[] = (int)$r[$pos];
            }
        }
        $result['lag'][] = $lag_data;
    }

    // Spillere i deltakelse men ikke i noen lagret rekke → ventesone
    foreach ($deltakere as $d) {
        if (!in_array((int)$d['id'], $fordelt_ids, true)) {
            $result['ventesone'][] = $d;
        }
    }
} elseif (!empty($deltakere) && !$vis_tom) {
    // Last historikk for lærende system (siste 15 treninger)
    $historikk = [];
    try {
        $hist_stmt = $pdo->prepare("
            SELECT spiller_id,
                   SUM(CASE WHEN team_nr = 1 THEN 1 ELSE 0 END) AS t1,
                   SUM(CASE WHEN team_nr = 2 THEN 1 ELSE 0 END) AS t2
            FROM rekkers_historikk
            WHERE lag_id = ? AND trening_id IN (
                SELECT DISTINCT trening_id FROM rekkers_historikk WHERE lag_id = ?
                ORDER BY trening_id DESC LIMIT 15
            )
            GROUP BY spiller_id
        ");
        $hist_stmt->execute([$lag_id, $lag_id]);
        foreach ($hist_stmt->fetchAll() as $h) {
            $historikk[(int)$h['spiller_id']] = ['t1' => (int)$h['t1'], 't2' => (int)$h['t2']];
        }
    } catch (Exception $_e) {}

    // Generer automatisk fra deltakerlisten (med valgfri tilfeldig seed)
    $result = RekkeAlgoritme::generer($deltakere, [
        'lag_a_navn' => $lag_a_navn,
        'lag_b_navn' => $lag_b_navn,
        'seed'       => (int)($_GET['seed'] ?? 0),
        'historikk'  => $historikk,
    ]);
} else {
    $result = ['lag' => [
        ['lag_id' => 1, 'navn' => $lag_a_navn, 'rekker' => [1 => [], 2 => []], 'keeper' => null],
        ['lag_id' => 2, 'navn' => $lag_b_navn, 'rekker' => [1 => [], 2 => []], 'keeper' => null],
    ], 'ventesone' => $deltakere, 'antall' => count($deltakere)];
}

// Bygg visningsnavn
$visningsnavn = bygg_visningsnavn($alle_spillere);

// Kopierbar tekst
$kopi_tekst = !$vis_tom && (!empty($lagrede_rekker) || !empty($deltakere))
    ? RekkeAlgoritme::til_tekst($result, $visningsnavn)
    : '';

$posisjoner = [
    'venstre_wing' => 'V-ving', 'senter' => 'Senter', 'hoeyre_wing' => 'H-ving',
    'venstre_back' => 'V-back', 'hoeyre_back' => 'H-back',
];

$sidetittel = 'Rekker – ' . dato_no($trening['dato']);
require __DIR__ . '/../../../includes/header.php';
?>
<div class="side-innhold side-innhold--bred">

    <div class="sidetopp">
        <div>
            <h1 class="sidetopp__tittel">
                <?= (($trening['type'] ?? 'trening') === 'kamp') ? 'Kamp – ' : 'Rekker – ' ?><?= h(dato_no($trening['dato'])) ?>
                <?php if ($trening['starttid']): ?> kl. <?= h(substr($trening['starttid'], 0, 5)) ?><?php endif; ?>
            </h1>
            <p style="color:var(--gra-600);font-size:0.9rem">
                <?php if (($trening['type'] ?? 'trening') === 'kamp' && !empty($trening['motstander'])): ?>
                    mot <strong><?= h($trening['motstander']) ?></strong>
                    &nbsp;·&nbsp;
                <?php endif; ?>
                <?php if ($trening['sted_navn']): ?>
                    <?= h($trening['sted_navn']) ?>
                    <?php if ($trening['sted_adresse']): ?>
                        <a href="https://maps.google.com/?q=<?= urlencode($trening['sted_adresse']) ?>"
                           target="_blank" rel="noopener" title="Åpne i Google Maps"
                           style="color:var(--gra-400);margin-left:0.2rem">🗺</a>
                    <?php endif; ?>
                    &nbsp;·&nbsp;
                <?php endif; ?>
                <?= count($deltakere) ?> registrerte deltakere
            </p>
        </div>
        <div class="knapp-rad" style="margin-top:0;flex-wrap:wrap">
            <?php if (!empty($deltakere)): ?>
                <?php if ($har_lagrede): ?>
                    <button class="knapp knapp--aksent" onclick="genererJuster()" title="Juster rekker basert på hvem som er påmeldt nå">⚡ Juster</button>
                    <button class="knapp knapp--fare" onclick="genererPaNytt()">↻ Reshuffle</button>
                <?php else: ?>
                    <button class="knapp knapp--aksent" onclick="genererPaNytt()">
                        <?= $vis_tom ? 'Generer rekker' : '↻ Regenerer' ?>
                    </button>
                <?php endif; ?>
                <?php if (!$vis_tom && $har_lagrede): ?>
                <form method="POST" action="<?= url('rekker/rediger') ?>?trening_id=<?= $trening_id ?>" style="display:inline">
                    <?= csrf_felt() ?>
                    <input type="hidden" name="handling" value="slett_rekker">
                    <button type="submit" class="knapp knapp--fare"
                            data-slett-bekreft="Slette rekkene? Deltakere og resultat beholdes.">Slett rekker</button>
                </form>
                <?php endif; ?>
            <?php endif; ?>
            <?php
            $spond_konfigurert_tr = !empty($trening['spond_event_id']) && innstilling('spond_epost', '');
            if ($har_lagrede && $spond_konfigurert_tr): ?>
                <form method="POST" action="<?= url('rekker/spond-del') ?>" style="display:inline">
                    <?= csrf_felt() ?>
                    <input type="hidden" name="trening_id" value="<?= $trening_id ?>">
                    <input type="hidden" name="fra" value="rediger">
                    <button type="submit" class="knapp knapp--primaer"
                            onclick="return confirm('<?= $trening['spond_rekker_message_id'] ? 'Oppdater rekker-lenke i Spond?' : 'Publiser rekker-lenke til Spond?' ?>')">
                        📣 <?= $trening['spond_rekker_message_id'] ? 'Oppdater i Spond' : 'Publiser til Spond' ?>
                    </button>
                </form>
            <?php endif; ?>
            <a href="<?= url('rekker') ?>" class="knapp knapp--sekunder">← Aktiviteter</a>
            <?php if (modul_aktiv('kampsekretariat')): ?>
                <a href="<?= url('kampsekretariat/ny') ?>?trening_id=<?= $trening_id ?>" class="knapp knapp--sekunder">🏒 Kampsekretariat</a>
            <?php endif; ?>
        </div>
    </div>

    <!-- Auto-sync varsling -->
    <?php if ($auto_sync_nye > 0): ?>
    <div class="melding melding--advarsel" style="margin-bottom:1rem">
        <strong><?= $auto_sync_nye ?> ny<?= $auto_sync_nye > 1 ? 'e' : '' ?> deltaker<?= $auto_sync_nye > 1 ? 'e' : '' ?> hentet fra Spond.</strong>
        <?= $har_lagrede ? 'Klikk <strong>Juster</strong> for å plassere dem i rekkene.' : 'Rekker oppdateres automatisk.' ?>
    </div>
    <?php endif; ?>

    <!-- Status-banner -->
    <?php if (!empty($lagrede_rekker) && !empty($trening['spond_event_id'])): ?>
    <div style="margin-bottom:1rem;display:flex;justify-content:flex-end">
        <form method="POST" action="<?= url('rekker/rediger') ?>?trening_id=<?= $trening_id ?>" style="margin:0">
            <?= csrf_felt() ?>
            <input type="hidden" name="handling" value="spond_sync">
            <input type="hidden" name="trening_id" value="<?= $trening_id ?>">
            <button type="submit" class="knapp knapp--sekunder knapp--liten">↻ Synkroniser deltakere fra Spond</button>
        </form>
    </div>
    <?php elseif (!empty($deltakere)): ?>
    <div class="melding melding--advarsel" style="margin-bottom:1rem;display:flex;align-items:center;justify-content:space-between;gap:1rem;flex-wrap:wrap">
        <?php if ($vis_tom): ?>
        <span>Ingen rekker er satt. Dra spillere fra ventesonen, eller klikk <strong>Generer rekker</strong>.</span>
        <?php else: ?>
        <span>Rekker er automatisk generert, men ikke lagret ennå. Klikk <strong>Lagre rekker</strong> nedenfor.</span>
        <?php endif; ?>
        <?php if (!empty($trening['spond_event_id'])): ?>
        <form method="POST" action="<?= url('rekker/rediger') ?>?trening_id=<?= $trening_id ?>" style="margin:0">
            <?= csrf_felt() ?>
            <input type="hidden" name="handling" value="spond_sync">
            <input type="hidden" name="trening_id" value="<?= $trening_id ?>">
            <button type="submit" class="knapp knapp--sekunder knapp--liten">↻ Synkroniser deltakere fra Spond</button>
        </form>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <!-- Ukjente Spond-deltakere -->
    <?php foreach ($spond_ukjente as $idx => $uk): ?>
    <?php $uk_ukjent_navn = (($uk['fornavn'] ?? '') === '' && ($uk['etternavn'] ?? '') === ''); ?>
    <div class="melding melding--advarsel" style="margin-bottom:0.75rem;display:flex;align-items:center;justify-content:space-between;gap:1rem;flex-wrap:wrap">
        <span>⚠️ <?php if ($uk_ukjent_navn): ?><strong>Ukjent Spond-deltaker</strong> – fyll inn navn<?php else: ?><strong><?= h($uk['navn']) ?></strong><?= !empty($uk['ekstern']) ? ' (ekstern gjest)' : '' ?> er påmeldt i Spond, men mangler i spillerlisten<?php endif; ?>.</span>
        <div style="display:flex;gap:0.5rem">
            <button type="button" class="knapp knapp--primaer knapp--liten"
                    onclick="document.getElementById('modal-ukjent-<?= $idx ?>').showModal()">
                + Legg til spiller
            </button>
            <form method="POST" action="<?= url('rekker/rediger') ?>?trening_id=<?= $trening_id ?>" style="margin:0">
                <?= csrf_felt() ?>
                <input type="hidden" name="handling" value="spond_avvis_ukjent">
                <input type="hidden" name="trening_id" value="<?= $trening_id ?>">
                <input type="hidden" name="ukjent_idx" value="<?= $idx ?>">
                <button type="submit" class="knapp knapp--sekunder knapp--liten">Avvis</button>
            </form>
        </div>
    </div>
    <dialog id="modal-ukjent-<?= $idx ?>" style="border:none;border-radius:var(--radius);box-shadow:0 8px 32px rgba(0,0,0,.18);padding:1.5rem;max-width:420px;width:90vw">
        <form method="POST" action="<?= url('rekker/rediger') ?>?trening_id=<?= $trening_id ?>">
            <?= csrf_felt() ?>
            <input type="hidden" name="handling" value="spond_legg_til_spiller">
            <input type="hidden" name="trening_id" value="<?= $trening_id ?>">
            <input type="hidden" name="ukjent_idx" value="<?= $idx ?>">
            <input type="hidden" name="spond_id" value="<?= h($uk['spond_id']) ?>">
            <h3 style="margin:0 0 1rem">Legg til ny spiller</h3>
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:0.75rem;margin-bottom:0.75rem">
                <label style="display:flex;flex-direction:column;gap:0.25rem;font-size:0.85rem;font-weight:600">
                    Fornavn
                    <input class="input" name="fornavn" value="<?= h($uk['fornavn']) ?>" required style="font-size:1rem">
                </label>
                <label style="display:flex;flex-direction:column;gap:0.25rem;font-size:0.85rem;font-weight:600">
                    Etternavn
                    <input class="input" name="etternavn" value="<?= h($uk['etternavn']) ?>" required style="font-size:1rem">
                </label>
            </div>
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:0.75rem;margin-bottom:1.25rem">
                <label style="display:flex;flex-direction:column;gap:0.25rem;font-size:0.85rem;font-weight:600">
                    E-post
                    <input class="input" name="epost" type="email" value="<?= h($uk['epost'] ?? '') ?>" style="font-size:1rem">
                </label>
                <label style="display:flex;flex-direction:column;gap:0.25rem;font-size:0.85rem;font-weight:600">
                    Telefon
                    <input class="input" name="telefon" type="tel" value="<?= h($uk['telefon'] ?? '') ?>" style="font-size:1rem">
                </label>
            </div>
            <div style="display:flex;justify-content:flex-end;gap:0.5rem">
                <button type="button" class="knapp knapp--sekunder" onclick="this.closest('dialog').close()">Avbryt</button>
                <button type="submit" class="knapp knapp--primaer">Legg til og synkroniser</button>
            </div>
        </form>
    </dialog>
    <?php if ($uk_ukjent_navn): ?>
    <script>document.getElementById('modal-ukjent-<?= $idx ?>').showModal();</script>
    <?php endif; ?>
    <?php endforeach; ?>

    <!-- Legg til deltaker -->
    <details style="margin-bottom:1.5rem">
        <summary style="cursor:pointer;font-weight:600;padding:0.5rem 0;color:var(--farge-primaer)">
            + Legg til / fjern deltakere (<?= count($deltakere) ?> registrert)
        </summary>
        <div class="kort" style="margin-top:1rem">
            <form method="POST" action="<?= url('rekker/rediger') ?>?trening_id=<?= $trening_id ?>" id="deltaker-form">
                <?= csrf_felt() ?>
                <input type="hidden" name="handling" value="deltaker">
                <input type="hidden" name="trening_id" value="<?= $trening_id ?>">
                <div class="felt">
                    <label>Legg til spiller fra database</label>
                    <div style="display:flex;gap:0.5rem;flex-wrap:wrap">
                        <select name="spiller_id" style="flex:1;min-width:200px">
                            <option value="">– Velg spiller –</option>
                            <?php
                            $deltaker_ids = array_column($deltakere, 'id');
                            foreach ($alle_spillere as $sp):
                                if (in_array($sp['id'], $deltaker_ids)) continue;
                            ?>
                                <option value="<?= $sp['id'] ?>">
                                    <?= h($sp['etternavn'] . ', ' . $sp['fornavn']) ?>
                                    (<?= h($sp['posisjon1'] ?? '?') ?>, nivå <?= $sp['nivaa'] ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <button type="submit" name="deltaker_handling" value="legg_til" class="knapp knapp--primaer">Legg til</button>
                    </div>
                </div>
            </form>

            <?php if (!empty($deltakere)): ?>
            <div style="margin-top:1rem">
                <div style="font-weight:600;margin-bottom:0.5rem;font-size:0.9rem">Registrerte deltakere</div>
                <div style="display:flex;flex-wrap:wrap;gap:0.5rem">
                    <?php foreach ($deltakere as $d): ?>
                        <form method="POST" action="<?= url('rekker/rediger') ?>?trening_id=<?= $trening_id ?>" style="display:inline">
                            <?= csrf_felt() ?>
                            <input type="hidden" name="handling" value="deltaker">
                            <input type="hidden" name="trening_id" value="<?= $trening_id ?>">
                            <input type="hidden" name="spiller_id" value="<?= $d['id'] ?>">
                            <button type="submit" name="deltaker_handling" value="fjern"
                                    class="spiller-brikke" style="cursor:pointer;border:1px solid var(--gra-200)">
                                <?= h($visningsnavn[$d['id']] ?? $d['fornavn']) ?>
                                <span style="color:var(--gra-400);font-size:0.75rem">✕</span>
                            </button>
                        </form>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </details>

    <!-- Rekke-editor -->
    <form method="POST" action="<?= url('rekker/lagre') ?>" id="rekke-form">
        <?= csrf_felt() ?>
        <input type="hidden" name="trening_id" value="<?= $trening_id ?>">
        <input type="hidden" id="ventesone-input" name="ventesone_spillere" value="">

        <!-- Ventesone -->
        <div class="ventesone">
            <div class="ventesone__tittel">Ventesone – dra spillere hit eller ut</div>
            <div class="ventesone__liste" id="ventesone" data-container="ventesone">
                <?php foreach ($result['ventesone'] as $s): ?>
                    <div class="spiller-brikke" draggable="true"
                         data-spiller-id="<?= $s['id'] ?>"
                         title="<?= h($s['fornavn'] . ' ' . $s['etternavn']) ?> | <?= h($s['posisjon1'] ?? '?') ?>">
                        <?= h($visningsnavn[$s['id']] ?? $s['fornavn']) ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- Lag-kolonner -->
        <div class="rekke-wrapper">
            <?php foreach ($result['lag'] as $lag): ?>
            <div class="lag-kolonne">
                <div class="lag-header">
                    <span><?= h($lag['navn']) ?></span>
                    <span style="font-size:0.8rem;opacity:0.75">
                        Lag <?= $lag['lag_id'] === 1 ? 'A' : 'B' ?>
                    </span>
                </div>

                <?php foreach ([2, 1] as $nr): // Rekke 2 øverst ?>
                <?php $rekke = $lag['rekker'][$nr] ?? []; ?>
                <div class="rekke-seksjon">
                    <div class="rekke-etikett">Rekke <?= $nr ?></div>

                    <!-- Løpere -->
                    <div class="posisjon-rad" style="margin-bottom:var(--gap-s)">
                        <?php foreach (['venstre_wing', 'senter', 'hoeyre_wing'] as $pos): ?>
                        <?php $spiller = $rekke[$pos] ?? null; ?>
                        <div class="posisjon-slot <?= $spiller ? 'har-spiller' : '' ?>"
                             data-posisjon="<?= $pos ?>"
                             data-inputnavn="lag<?= $lag['lag_id'] ?>_rekke<?= $nr ?>_<?= $pos ?>"
                             data-container="slot">
                            <div class="posisjon-slot__etikett"><?= h($posisjoner[$pos]) ?></div>
                            <?php if ($spiller): ?>
                                <div class="spiller-brikke" draggable="true"
                                     data-spiller-id="<?= $spiller['id'] ?>"
                                     title="<?= h($spiller['fornavn'] . ' ' . $spiller['etternavn']) ?>">
                                    <?= spiller_avatar_html($bilder[$spiller['id']] ?? null, $visningsnavn[$spiller['id']] ?? $spiller['fornavn'], 22) ?>
                                    <?php if ($numre[$spiller['id']] ?? null): ?><span style="font-size:0.68rem;color:var(--gra-400);font-weight:600;white-space:nowrap">#<?= (int)$numre[$spiller['id']] ?></span><?php endif; ?>
                                    <span class="posisjon-slot__navn"><?= h($visningsnavn[$spiller['id']] ?? $spiller['fornavn']) ?></span>
                                </div>
                            <?php else: ?>
                                <div class="posisjon-slot__navn" style="color:var(--gra-200)">–</div>
                            <?php endif; ?>
                        </div>
                        <input type="hidden" name="lag<?= $lag['lag_id'] ?>_rekke<?= $nr ?>_<?= $pos ?>"
                               value="<?= $spiller ? $spiller['id'] : '' ?>">
                        <?php endforeach; ?>
                    </div>

                    <!-- Backer -->
                    <div class="posisjon-rad posisjon-rad--to">
                        <?php foreach (['venstre_back', 'hoeyre_back'] as $pos): ?>
                        <?php $spiller = $rekke[$pos] ?? null; ?>
                        <div class="posisjon-slot <?= $spiller ? 'har-spiller' : '' ?>"
                             data-posisjon="<?= $pos ?>"
                             data-inputnavn="lag<?= $lag['lag_id'] ?>_rekke<?= $nr ?>_<?= $pos ?>"
                             data-container="slot">
                            <div class="posisjon-slot__etikett"><?= h($posisjoner[$pos]) ?></div>
                            <?php if ($spiller): ?>
                                <div class="spiller-brikke" draggable="true"
                                     data-spiller-id="<?= $spiller['id'] ?>"
                                     title="<?= h($spiller['fornavn'] . ' ' . $spiller['etternavn']) ?>">
                                    <?= spiller_avatar_html($bilder[$spiller['id']] ?? null, $visningsnavn[$spiller['id']] ?? $spiller['fornavn'], 22) ?>
                                    <?php if ($numre[$spiller['id']] ?? null): ?><span style="font-size:0.68rem;color:var(--gra-400);font-weight:600;white-space:nowrap">#<?= (int)$numre[$spiller['id']] ?></span><?php endif; ?>
                                    <span class="posisjon-slot__navn"><?= h($visningsnavn[$spiller['id']] ?? $spiller['fornavn']) ?></span>
                                </div>
                            <?php else: ?>
                                <div class="posisjon-slot__navn" style="color:var(--gra-200)">–</div>
                            <?php endif; ?>
                        </div>
                        <input type="hidden" name="lag<?= $lag['lag_id'] ?>_rekke<?= $nr ?>_<?= $pos ?>"
                               value="<?= $spiller ? $spiller['id'] : '' ?>">
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endforeach; ?>

                <!-- Keeper -->
                <div class="keeper-slot">
                    <?php $keeper = $lag['keeper'] ?? null; ?>
                    <div class="keeper-etikett">Keeper</div>
                    <select name="lag<?= $lag['lag_id'] ?>_keeper" style="flex:1;min-width:0">
                        <option value="">– Ingen keeper –</option>
                        <?php foreach ($alle_spillere as $ks): ?>
                            <?php if (($ks['posisjon1'] ?? '') !== 'keeper') continue; ?>
                            <option value="<?= $ks['id'] ?>" <?= ($keeper && (int)$keeper['id'] === (int)$ks['id']) ? 'selected' : '' ?>>
                                <?= h($visningsnavn[$ks['id']] ?? ($ks['fornavn'] . ' ' . $ks['etternavn'])) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <?php endforeach; ?>
        </div>

        <div class="knapp-rad">
            <button type="submit" class="knapp knapp--primaer knapp--stor">💾 Lagre rekker</button>
        </div>
    </form>

    <?php if ($kopi_tekst): ?>
    <pre id="rekke-tekst-output" style="display:none"><?= h($kopi_tekst) ?></pre>
    <?php endif; ?>

    <?php resultat_boks($trening, $treningsresultat, 'rekker/rediger', true, $lag_a_navn, $lag_b_navn); ?>

</div>

<script>
function genererJuster() {
    window.location = '<?= url('rekker/rediger') ?>?trening_id=<?= $trening_id ?>&juster=1';
}

function genererPaNytt() {
    <?php if (!$vis_tom): ?>
    if (!confirm('Reshuffle rekker? Eksisterende oppsett slettes og et nytt forslag lages.')) return;
    <?php endif; ?>
    const seed = Math.floor(Math.random() * 100000);
    window.location = '<?= url('rekker/rediger') ?>?trening_id=<?= $trening_id ?>&regenerer=1&seed=' + seed;
}

// Håndter POST for deltaker-endringer
document.querySelectorAll('form[action*="rekker/rediger"]').forEach(form => {
    form.addEventListener('submit', () => {
        // La formen gå normalt
    });
});
</script>

<?php require __DIR__ . '/../../../includes/footer.php'; ?>
