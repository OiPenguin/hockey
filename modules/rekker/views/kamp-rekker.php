<?php
declare(strict_types=1);
krev_rolle(2);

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
    $spiller_id    = (int)($_POST['spiller_id'] ?? 0);
    $deltaker_hndl = $_POST['deltaker_handling'] ?? '';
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
    redirect('rekker/kamp-rediger?trening_id=' . $trening_id);
}

// ── POST: Synkroniser deltakere fra Spond ────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['handling'] ?? '') === 'spond_sync') {
    csrf_verifiser();
    $sync_stmt = $pdo->prepare('SELECT spond_event_id FROM treninger WHERE id = ? AND lag_id = ?');
    $sync_stmt->execute([$trening_id, $lag_id]);
    $sync_spond_id = $sync_stmt->fetchColumn();
    if (!$sync_spond_id) {
        flash_sett('feil', 'Kampen er ikke koblet til Spond.');
        redirect('rekker/kamp-rediger?trening_id=' . $trening_id);
    }
    require_once __DIR__ . '/../../../includes/spond.php';
    $gruppe_id = innstilling('spond_gruppe_id', '');
    $klient    = $gruppe_id ? spond_klient_innlogget() : null;
    if (!$klient) {
        flash_sett('feil', 'Spond-innlogging feilet.');
        redirect('rekker/kamp-rediger?trening_id=' . $trening_id);
    }
    $h = $klient->hentHendelse($sync_spond_id);
    if (!$h) {
        flash_sett('feil', 'Kunne ikke hente hendelsen fra Spond. ' . $klient->sisteFeil);
        redirect('rekker/kamp-rediger?trening_id=' . $trening_id);
    }
    $pameldte = spond_finn_pameldte($klient, $h, $gruppe_id, $lag_id);
    if ($pameldte === null) {
        flash_sett('feil', 'Kunne ikke hente deltakerliste fra Spond.');
        redirect('rekker/kamp-rediger?trening_id=' . $trening_id);
    }
    $tel = $pdo->prepare('SELECT COUNT(*) FROM deltakelse WHERE trening_id = ?');
    $tel->execute([$trening_id]);
    $for = (int)$tel->fetchColumn();
    $ins = $pdo->prepare('INSERT OR IGNORE INTO deltakelse (trening_id, spiller_id) VALUES (?, ?)');
    foreach (array_keys($pameldte['spillere']) as $sid) { $ins->execute([$trening_id, $sid]); }
    $tel->execute([$trening_id]);
    $lagt_til = (int)$tel->fetchColumn() - $for;
    $melding  = $lagt_til > 0
        ? "{$lagt_til} ny" . ($lagt_til === 1 ? '' : 'e') . " deltaker" . ($lagt_til === 1 ? '' : 'e') . " lagt til fra Spond."
        : "Ingen nye påmeldte i Spond siden sist.";
    flash_sett('ok', $melding . spond_ukjente_tekst($pameldte['ukjente']));
    redirect('rekker/kamp-rediger?trening_id=' . $trening_id);
}

// ── POST: Lagre treningsresultat ─────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['handling'] ?? '') === 'resultat') {
    csrf_verifiser();
    resultat_lagre_fra_post($trening_id);
    redirect('rekker/kamp-rediger?trening_id=' . $trening_id);
}

// ── POST: Slett rekker ───────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['handling'] ?? '') === 'slett_rekker') {
    csrf_verifiser();
    $pdo->prepare('DELETE FROM rekker WHERE trening_id = (SELECT id FROM treninger WHERE id = ? AND lag_id = ?)
    ')->execute([$trening_id, $lag_id]);
    redirect('rekker/kamp-rediger?trening_id=' . $trening_id . '&tom=1');
}

// ── Hent trening ─────────────────────────────────────────────────────────────
$trening = $pdo->prepare(
    'SELECT t.*, s.navn AS sted_navn, s.adresse AS sted_adresse
     FROM treninger t LEFT JOIN steder s ON s.id = t.sted_id
     WHERE t.id = ? AND t.lag_id = ?'
);
$trening->execute([$trening_id, $lag_id]);
$trening = $trening->fetch();

if (!$trening) {
    flash_sett('feil', 'Kamp ikke funnet.');
    redirect('rekker');
}

// Hvis ikke kamp, omdiriger til trening-editor
if (($trening['type'] ?? 'trening') !== 'kamp') {
    redirect('rekker/rediger?trening_id=' . $trening_id);
}

$treningsresultat = resultat_hent($trening_id);

// ── Hent spillerdata ─────────────────────────────────────────────────────────
$deltakere = $pdo->prepare(
    'SELECT s.id, s.fornavn, s.etternavn, s.visningsnavn,
            ls.nivaa, ls.posisjon1, ls.posisjon2, ls.posisjon3,
            ls.spillerstatus, ls.foretrukket_medspiller1, ls.foretrukket_medspiller2
     FROM spillere s
     JOIN lag_spillere ls ON ls.spiller_id = s.id AND ls.lag_id = ?
     JOIN deltakelse d ON d.spiller_id = s.id AND d.trening_id = ?
     WHERE s.aktiv = 1 AND ls.aktiv = 1
     ORDER BY s.etternavn, s.fornavn'
);
$deltakere->execute([$lag_id, $trening_id]);
$deltakere = $deltakere->fetchAll();

$sp_stmt = $pdo->prepare(
    'SELECT s.id, s.fornavn, s.etternavn, s.visningsnavn, ls.posisjon1, ls.nivaa
     FROM spillere s
     JOIN lag_spillere ls ON ls.spiller_id = s.id AND ls.lag_id = ? AND ls.aktiv = 1
     WHERE s.aktiv = 1 ORDER BY s.etternavn, s.fornavn'
);
$sp_stmt->execute([$lag_id]);
$alle_spillere = $sp_stmt->fetchAll();

// ── Hent lagrede rekker (bare lag_id=1 for kamp) ─────────────────────────────
$lagrede_rekker = $pdo->prepare(
    'SELECT * FROM rekker WHERE trening_id = ? AND lag_id = 1 ORDER BY rekke_nr'
);
$lagrede_rekker->execute([$trening_id]);
$lagrede_rekker = $lagrede_rekker->fetchAll();

$har_lagrede = !empty($lagrede_rekker);
$antall_rekker = $har_lagrede ? max(array_column($lagrede_rekker, 'rekke_nr')) : 3;

// Slett og vis tomt oppsett
$vis_tom = !empty($_GET['tom']);
if ($vis_tom) {
    $lagrede_rekker = [];
    $har_lagrede    = false;
    $antall_rekker  = 3;
}

// ── Auto-sync fra Spond ───────────────────────────────────────────────────────
$auto_sync_nye = 0;
if (!$vis_tom && !empty($trening['spond_event_id']) && $_SERVER['REQUEST_METHOD'] !== 'POST') {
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
                    $d2 = $pdo->prepare(
                        'SELECT s.id, s.fornavn, s.etternavn, s.visningsnavn,
                                ls.nivaa, ls.posisjon1, ls.posisjon2, ls.posisjon3,
                                ls.spillerstatus, ls.foretrukket_medspiller1, ls.foretrukket_medspiller2
                         FROM spillere s
                         JOIN lag_spillere ls ON ls.spiller_id = s.id AND ls.lag_id = ?
                         JOIN deltakelse d ON d.spiller_id = s.id AND d.trening_id = ?
                         WHERE s.aktiv = 1 AND ls.aktiv = 1 ORDER BY s.etternavn, s.fornavn'
                    );
                    $d2->execute([$lag_id, $trening_id]);
                    $deltakere = $d2->fetchAll();
                    $auto_sync_nye = count($deltakere) - $count_foer;
                }
            }
        }
    } catch (Exception $_e) {}
}

// ── Bygg oppslagsverk ─────────────────────────────────────────────────────────
$alle_sp_indeks = array_column($alle_spillere, null, 'id');
$alle_sp_indeks += array_column($deltakere, null, 'id');

// ── Bygg resultat-struktur ────────────────────────────────────────────────────
if (!empty($lagrede_rekker)) {
    $result = ['rekker' => [], 'ventesone' => [], 'keeper' => null];
    $fordelt_ids = [];

    foreach ($lagrede_rekker as $r) {
        $nr = (int)$r['rekke_nr'];
        $result['rekker'][$nr] = [
            'venstre_wing' => $r['venstre_wing'] ? ($alle_sp_indeks[(int)$r['venstre_wing']] ?? null) : null,
            'senter'       => $r['senter']        ? ($alle_sp_indeks[(int)$r['senter']]        ?? null) : null,
            'hoeyre_wing'  => $r['hoeyre_wing']   ? ($alle_sp_indeks[(int)$r['hoeyre_wing']]   ?? null) : null,
            'venstre_back' => $r['venstre_back']  ? ($alle_sp_indeks[(int)$r['venstre_back']]  ?? null) : null,
            'hoeyre_back'  => $r['hoeyre_back']   ? ($alle_sp_indeks[(int)$r['hoeyre_back']]   ?? null) : null,
        ];
        if ($r['keeper'] && isset($alle_sp_indeks[(int)$r['keeper']])) {
            $result['keeper'] = $alle_sp_indeks[(int)$r['keeper']];
            $fordelt_ids[] = (int)$r['keeper'];
        }
        foreach (['venstre_back','hoeyre_back','venstre_wing','senter','hoeyre_wing'] as $pos) {
            if (!empty($r[$pos])) $fordelt_ids[] = (int)$r[$pos];
        }
    }

    foreach ($deltakere as $d) {
        if (!in_array((int)$d['id'], $fordelt_ids, true)) {
            $result['ventesone'][] = $d;
        }
    }
} else {
    $result = ['rekker' => [], 'ventesone' => $deltakere, 'keeper' => null];
    for ($i = 1; $i <= $antall_rekker; $i++) {
        $result['rekker'][$i] = [];
    }
}

$visningsnavn = bygg_visningsnavn($alle_spillere);

$posisjoner = [
    'venstre_wing' => 'V-ving', 'senter' => 'Senter', 'hoeyre_wing' => 'H-ving',
    'venstre_back' => 'V-back', 'hoeyre_back' => 'H-back',
];

$spond_konfigurert = !empty($trening['spond_event_id']) && innstilling('spond_epost', '');

$sidetittel = 'Kamp-rekker – ' . dato_no($trening['dato']);
require __DIR__ . '/../../../includes/header.php';
?>
<div class="side-innhold side-innhold--bred">

    <div class="sidetopp">
        <div>
            <h1 class="sidetopp__tittel">
                Kamp – <?= h(dato_no($trening['dato'])) ?>
                <?php if ($trening['starttid']): ?> kl. <?= h(substr($trening['starttid'], 0, 5)) ?><?php endif; ?>
            </h1>
            <p style="color:var(--gra-600);font-size:0.9rem">
                <?php if (!empty($trening['motstander'])): ?>mot <strong><?= h($trening['motstander']) ?></strong> &nbsp;·&nbsp; <?php endif; ?>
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
                <form method="POST" action="<?= url('rekker/forslag-kamp') ?>" style="display:inline">
                    <?= csrf_felt() ?>
                    <input type="hidden" name="trening_id" value="<?= $trening_id ?>">
                    <button type="submit" class="knapp knapp--sekunder"
                            <?= $har_lagrede ? 'onclick="return confirm(\'Erstatte eksisterende rekker med nytt forslag?\')"' : '' ?>>
                        Foreslå rekker
                    </button>
                </form>
            <?php endif; ?>
            <?php if ($har_lagrede): ?>
                <form method="POST" action="<?= url('rekker/kamp-rediger') ?>?trening_id=<?= $trening_id ?>" style="display:inline">
                    <?= csrf_felt() ?>
                    <input type="hidden" name="handling" value="slett_rekker">
                    <button type="submit" class="knapp knapp--fare"
                            data-slett-bekreft="Slette rekkene? Deltakere og resultat beholdes.">Slett rekker</button>
                </form>
            <?php endif; ?>
            <?php if ($har_lagrede && $spond_konfigurert): ?>
                <form method="POST" action="<?= url('rekker/spond-del') ?>" style="display:inline">
                    <?= csrf_felt() ?>
                    <input type="hidden" name="trening_id" value="<?= $trening_id ?>">
                    <input type="hidden" name="fra" value="kamp-rediger">
                    <button type="submit" class="knapp knapp--primaer"
                            onclick="return confirm('<?= $trening['spond_rekker_message_id'] ? 'Oppdater rekker-lenke i Spond?' : 'Publiser rekker-lenke til Spond?' ?>')">
                        📣 <?= $trening['spond_rekker_message_id'] ? 'Oppdater i Spond' : 'Publiser til Spond' ?>
                    </button>
                </form>
            <?php endif; ?>
            <?php if (modul_aktiv('kampsekretariat')): ?>
                <a href="<?= url('kampsekretariat/ny') ?>?trening_id=<?= $trening_id ?>" class="knapp knapp--sekunder">🏒 Kampsekretariat</a>
            <?php endif; ?>
            <a href="<?= url('rekker') ?>" class="knapp knapp--sekunder">← Aktiviteter</a>
        </div>
    </div>

    <?php if ($auto_sync_nye > 0): ?>
    <div class="melding melding--advarsel" style="margin-bottom:1rem">
        <strong><?= $auto_sync_nye ?> ny<?= $auto_sync_nye > 1 ? 'e' : '' ?> deltaker<?= $auto_sync_nye > 1 ? 'e' : '' ?> hentet fra Spond.</strong>
        <?= $har_lagrede ? 'Dra dem fra ventesonen inn i rekkene.' : 'Dra spillere fra ventesonen inn i rekkene.' ?>
    </div>
    <?php endif; ?>

    <?php if ($har_lagrede && !empty($trening['spond_event_id'])): ?>
    <div style="margin-bottom:1rem;display:flex;justify-content:flex-end">
        <form method="POST" action="<?= url('rekker/kamp-rediger') ?>?trening_id=<?= $trening_id ?>" style="margin:0">
            <?= csrf_felt() ?>
            <input type="hidden" name="handling" value="spond_sync">
            <input type="hidden" name="trening_id" value="<?= $trening_id ?>">
            <button type="submit" class="knapp knapp--sekunder knapp--liten">↻ Synkroniser deltakere fra Spond</button>
        </form>
    </div>
    <?php elseif (!$har_lagrede && !empty($deltakere)): ?>
    <div class="melding melding--advarsel" style="margin-bottom:1rem;display:flex;align-items:center;justify-content:space-between;gap:1rem;flex-wrap:wrap">
        <span>Dra spillere fra ventesonen inn i rekkene, eller bruk «Foreslå rekker» for automatisk fordeling.</span>
        <div style="display:flex;gap:0.5rem;flex-wrap:wrap">
            <?php if (!empty($trening['spond_event_id'])): ?>
            <form method="POST" action="<?= url('rekker/kamp-rediger') ?>?trening_id=<?= $trening_id ?>" style="margin:0">
                <?= csrf_felt() ?>
                <input type="hidden" name="handling" value="spond_sync">
                <input type="hidden" name="trening_id" value="<?= $trening_id ?>">
                <button type="submit" class="knapp knapp--sekunder knapp--liten">↻ Synkroniser fra Spond</button>
            </form>
            <?php endif; ?>
        </div>
    </div>
    <?php endif; ?>

    <!-- Legg til deltaker -->
    <details style="margin-bottom:1.5rem">
        <summary style="cursor:pointer;font-weight:600;padding:0.5rem 0;color:var(--farge-primaer)">
            + Legg til / fjern deltakere (<?= count($deltakere) ?> registrert)
        </summary>
        <div class="kort" style="margin-top:1rem">
            <form method="POST" action="<?= url('rekker/kamp-rediger') ?>?trening_id=<?= $trening_id ?>">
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
                        <form method="POST" action="<?= url('rekker/kamp-rediger') ?>?trening_id=<?= $trening_id ?>" style="display:inline">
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
    <form method="POST" action="<?= url('rekker/lagre-kamp') ?>" id="rekke-form">
        <?= csrf_felt() ?>
        <input type="hidden" name="trening_id" value="<?= $trening_id ?>">
        <input type="hidden" id="antall_rekker" name="antall_rekker" value="<?= $antall_rekker ?>">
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

        <!-- Keeper -->
        <div class="kort" style="margin-bottom:1rem;padding:var(--gap-m) var(--gap-l)">
            <div class="keeper-slot" style="display:flex;align-items:center;gap:var(--gap-m)">
                <div class="keeper-etikett" style="white-space:nowrap">Keeper</div>
                <select name="keeper_id" style="flex:1;min-width:0">
                    <option value="">– Ingen keeper –</option>
                    <?php foreach ($alle_spillere as $ks): ?>
                        <?php if (($ks['posisjon1'] ?? '') !== 'keeper') continue; ?>
                        <option value="<?= $ks['id'] ?>"
                            <?= ($result['keeper'] && (int)$result['keeper']['id'] === (int)$ks['id']) ? 'selected' : '' ?>>
                            <?= h($visningsnavn[$ks['id']] ?? ($ks['fornavn'] . ' ' . $ks['etternavn'])) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <!-- Rekker (enkeltlag) -->
        <div id="rekker-container">
            <?php for ($nr = 1; $nr <= $antall_rekker; $nr++):
                $rekke = $result['rekker'][$nr] ?? [];
            ?>
            <div class="kamp-rekke-seksjon" data-rekke-nr="<?= $nr ?>">
                <div class="rekke-etikett">Rekke <?= $nr ?></div>

                <div class="posisjon-rad" style="margin-bottom:var(--gap-s)">
                    <?php foreach (['venstre_wing', 'senter', 'hoeyre_wing'] as $pos): ?>
                    <?php $spiller = $rekke[$pos] ?? null; ?>
                    <div class="posisjon-slot <?= $spiller ? 'har-spiller' : '' ?>"
                         data-posisjon="<?= $pos ?>"
                         data-inputnavn="rekke<?= $nr ?>_<?= $pos ?>"
                         data-container="slot">
                        <div class="posisjon-slot__etikett"><?= h($posisjoner[$pos]) ?></div>
                        <?php if ($spiller): ?>
                            <div class="spiller-brikke" draggable="true"
                                 data-spiller-id="<?= $spiller['id'] ?>"
                                 title="<?= h($spiller['fornavn'] . ' ' . $spiller['etternavn']) ?>">
                                <span class="posisjon-slot__navn"><?= h($visningsnavn[$spiller['id']] ?? $spiller['fornavn']) ?></span>
                            </div>
                        <?php else: ?>
                            <div class="posisjon-slot__navn" style="color:var(--gra-200)">–</div>
                        <?php endif; ?>
                    </div>
                    <input type="hidden" name="rekke<?= $nr ?>_<?= $pos ?>"
                           value="<?= $spiller ? $spiller['id'] : '' ?>">
                    <?php endforeach; ?>
                </div>

                <div class="posisjon-rad posisjon-rad--to">
                    <?php foreach (['venstre_back', 'hoeyre_back'] as $pos): ?>
                    <?php $spiller = $rekke[$pos] ?? null; ?>
                    <div class="posisjon-slot <?= $spiller ? 'har-spiller' : '' ?>"
                         data-posisjon="<?= $pos ?>"
                         data-inputnavn="rekke<?= $nr ?>_<?= $pos ?>"
                         data-container="slot">
                        <div class="posisjon-slot__etikett"><?= h($posisjoner[$pos]) ?></div>
                        <?php if ($spiller): ?>
                            <div class="spiller-brikke" draggable="true"
                                 data-spiller-id="<?= $spiller['id'] ?>"
                                 title="<?= h($spiller['fornavn'] . ' ' . $spiller['etternavn']) ?>">
                                <span class="posisjon-slot__navn"><?= h($visningsnavn[$spiller['id']] ?? $spiller['fornavn']) ?></span>
                            </div>
                        <?php else: ?>
                            <div class="posisjon-slot__navn" style="color:var(--gra-200)">–</div>
                        <?php endif; ?>
                    </div>
                    <input type="hidden" name="rekke<?= $nr ?>_<?= $pos ?>"
                           value="<?= $spiller ? $spiller['id'] : '' ?>">
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endfor; ?>
        </div>

        <!-- Juster antall rekker -->
        <div class="knapp-rad" style="margin-top:0.5rem;margin-bottom:1.5rem">
            <button type="button" onclick="leggTilRekke()" class="knapp knapp--sekunder knapp--liten">+ Legg til rekke</button>
            <button type="button" onclick="fjernRekke()" id="fjern-rekke-knapp" class="knapp knapp--sekunder knapp--liten"
                    <?= $antall_rekker <= 1 ? 'disabled' : '' ?>>– Fjern siste rekke</button>
        </div>

        <div class="knapp-rad">
            <button type="submit" class="knapp knapp--primaer knapp--stor">💾 Lagre rekker</button>
        </div>
    </form>

    <?php resultat_boks($trening, $treningsresultat, 'rekker/kamp-rediger', true, aktiv_lag()['navn'], ''); ?>

</div>

<script>
var ANTALL_REKKER = <?= $antall_rekker ?>;
var MAX_REKKER = 6;

var POSISJONER_TEKST = {
    'venstre_wing': 'V-ving', 'senter': 'Senter', 'hoeyre_wing': 'H-ving',
    'venstre_back': 'V-back', 'hoeyre_back': 'H-back'
};

function byggRekkeSeksjonHtml(nr) {
    var fw = ['venstre_wing', 'senter', 'hoeyre_wing'];
    var bk = ['venstre_back', 'hoeyre_back'];
    var html = '<div class="rekke-etikett">Rekke ' + nr + '</div>';

    html += '<div class="posisjon-rad" style="margin-bottom:var(--gap-s)">';
    fw.forEach(function(pos) {
        var navn = 'rekke' + nr + '_' + pos;
        html += '<div class="posisjon-slot" data-posisjon="' + pos + '" data-inputnavn="' + navn + '" data-container="slot">';
        html += '<div class="posisjon-slot__etikett">' + POSISJONER_TEKST[pos] + '</div>';
        html += '<div class="posisjon-slot__navn" style="color:var(--gra-200)">–</div>';
        html += '</div><input type="hidden" name="' + navn + '" value="">';
    });
    html += '</div>';

    html += '<div class="posisjon-rad posisjon-rad--to">';
    bk.forEach(function(pos) {
        var navn = 'rekke' + nr + '_' + pos;
        html += '<div class="posisjon-slot" data-posisjon="' + pos + '" data-inputnavn="' + navn + '" data-container="slot">';
        html += '<div class="posisjon-slot__etikett">' + POSISJONER_TEKST[pos] + '</div>';
        html += '<div class="posisjon-slot__navn" style="color:var(--gra-200)">–</div>';
        html += '</div><input type="hidden" name="' + navn + '" value="">';
    });
    html += '</div>';

    return html;
}

function leggTilRekke() {
    if (ANTALL_REKKER >= MAX_REKKER) return;
    ANTALL_REKKER++;
    document.getElementById('antall_rekker').value = ANTALL_REKKER;

    var div = document.createElement('div');
    div.className = 'kamp-rekke-seksjon';
    div.dataset.rekkeNr = ANTALL_REKKER;
    div.innerHTML = byggRekkeSeksjonHtml(ANTALL_REKKER);
    document.getElementById('rekker-container').appendChild(div);

    div.querySelectorAll('.posisjon-slot').forEach(oppdaterSlotKlasse);
    document.getElementById('fjern-rekke-knapp').disabled = false;
}

function fjernRekke() {
    if (ANTALL_REKKER <= 1) return;
    var container = document.getElementById('rekker-container');
    var siste = container.querySelector('[data-rekke-nr="' + ANTALL_REKKER + '"]');
    if (siste) {
        siste.querySelectorAll('.spiller-brikke[data-spiller-id]').forEach(function(brikke) {
            document.querySelector('.ventesone__liste').appendChild(brikke);
        });
        container.removeChild(siste);
    }
    ANTALL_REKKER--;
    document.getElementById('antall_rekker').value = ANTALL_REKKER;
    oppdaterInputFelter();
    document.getElementById('fjern-rekke-knapp').disabled = (ANTALL_REKKER <= 1);
}
</script>

<?php require __DIR__ . '/../../../includes/footer.php'; ?>
