<?php
declare(strict_types=1);
krev_rolle(2);

require_once __DIR__ . '/../../includes/spond.php';

$pdo    = db();
$lag_id = aktiv_lag_id();
$bruker = innlogget_bruker();

$gruppe_id = innstilling('spond_gruppe_id', '');
if (!$gruppe_id) {
    flash_sett('feil', 'Ingen Spond-gruppe konfigurert. Gå til Spond-integrasjon og sett opp gruppe-ID.');
    redirect('admin/spond');
}

$feil = [];

/** Aktiviteter før i dag er historikk: kun visning, ingen import eller synkronisering. */
if (!function_exists('spond_er_historisk')) {
    function spond_er_historisk(array $h): bool {
        $start = spond_tid($h['startTimestamp'] ?? null);
        return !$start || $start < new DateTimeImmutable('today', new DateTimeZone('Europe/Oslo'));
    }
}

// ── Synkroniser deltakere for allerede importert trening ─────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['handling'] ?? '') === 'spond_sync') {
    csrf_verifiser();
    $sync_hendelse_id = trim($_POST['hendelse_id'] ?? '');
    $sync_trening_id  = (int)($_POST['trening_id'] ?? 0);
    if (!$sync_hendelse_id || !$sync_trening_id) {
        flash_sett('feil', 'Ugyldig forespørsel.');
        redirect('admin/spond-aktiviteter');
    }
    $klient = spond_klient_innlogget();
    if (!$klient) { flash_sett('feil', 'Spond-innlogging feilet.'); redirect('admin/spond-aktiviteter'); }
    $h = $klient->hentHendelse($sync_hendelse_id);
    if (!$h) { flash_sett('feil', 'Kunne ikke hente hendelsen fra Spond. ' . $klient->sisteFeil); redirect('admin/spond-aktiviteter'); }
    if (spond_er_historisk($h)) { flash_sett('feil', 'Tidligere aktiviteter synkroniseres ikke.'); redirect('admin/spond-aktiviteter'); }
    $pameldte = spond_finn_pameldte($klient, $h, $gruppe_id, $lag_id);
    if ($pameldte === null) { flash_sett('feil', 'Kunne ikke hente deltakerliste fra Spond. ' . $klient->sisteFeil); redirect('admin/spond-aktiviteter'); }
    $tel = $pdo->prepare('SELECT COUNT(*) FROM deltakelse WHERE trening_id = ?');
    $tel->execute([$sync_trening_id]);
    $for = (int)$tel->fetchColumn();
    $ins = $pdo->prepare('INSERT OR IGNORE INTO deltakelse (trening_id, spiller_id) VALUES (?, ?)');
    foreach (array_keys($pameldte['spillere']) as $sid) { $ins->execute([$sync_trening_id, $sid]); }
    $tel->execute([$sync_trening_id]);
    $lagt_til = (int)$tel->fetchColumn() - $for;
    $melding  = $lagt_til > 0
        ? "{$lagt_til} ny" . ($lagt_til === 1 ? '' : 'e') . " deltaker" . ($lagt_til === 1 ? '' : 'e') . " lagt til."
        : "Ingen nye påmeldte i Spond siden sist.";
    flash_sett('ok', $melding . spond_ukjente_tekst($pameldte['ukjente']));
    redirect('admin/spond-aktiviteter');
}

// ── Endre type for allerede importert trening/kamp ───────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['handling'] ?? '') === 'endre_type') {
    csrf_verifiser();
    $e_trening_id = (int)($_POST['trening_id'] ?? 0);
    $ny_type      = ($_POST['ny_type'] ?? '') === 'kamp' ? 'kamp' : 'trening';
    if (!$e_trening_id) { flash_sett('feil', 'Ugyldig forespørsel.'); redirect('admin/spond-aktiviteter'); }
    $pdo->prepare('UPDATE treninger SET type = ? WHERE id = ? AND lag_id = ?')
        ->execute([$ny_type, $e_trening_id, $lag_id]);
    flash_sett('ok', 'Type endret til ' . ($ny_type === 'kamp' ? 'Kamp' : 'Trening') . '.');
    redirect('admin/spond-aktiviteter');
}

// ── Import av Spond-hendelse som trening ──────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verifiser();
    $hendelse_id   = trim($_POST['hendelse_id'] ?? '');
    // Auto-detekter kamp fra overskriften hvis ikke eksplisitt valgt
    $post_type = $_POST['type'] ?? '';
    if ($post_type === 'kamp') {
        $import_type = 'kamp';
    } elseif ($post_type === 'trening') {
        $import_type = 'trening';
    } else {
        // Prøv å detektere fra Spond-hendelsens overskrift og sted
        $heading_check  = strtolower(trim($_POST['heading'] ?? ''));
        $sted_check     = strtolower(trim($_POST['sted'] ?? ''));
        $hjemmebane_lc  = strtolower(trim(innstilling('hjemmebane', '')));
        $kamp_nokler    = ['kamp', 'match', 'cup', 'serie', ' vs ', ' vs.', ' mot ', 'turnering', 'hjemmekamp', 'bortekamp'];
        $er_kamp        = false;
        foreach ($kamp_nokler as $nkl) {
            if (str_contains($heading_check, $nkl)) { $er_kamp = true; break; }
        }
        // Hvis hjemmebane er konfigurert og stedet er et annet sted → sannsynlig kamp
        if (!$er_kamp && $hjemmebane_lc && $sted_check && !str_contains($sted_check, $hjemmebane_lc)) {
            $er_kamp = true;
        }
        $import_type = $er_kamp ? 'kamp' : 'trening';
    }
    if (!$hendelse_id) { flash_sett('feil', 'Ugyldig hendelse-ID.'); redirect('admin/spond-aktiviteter'); }

    // Sjekk om allerede importert
    $eks = $pdo->prepare('SELECT id FROM treninger WHERE lag_id = ? AND spond_event_id = ?');
    $eks->execute([$lag_id, $hendelse_id]);
    if ($eks->fetchColumn()) {
        flash_sett('feil', 'Denne aktiviteten er allerede importert.');
        redirect('admin/spond-aktiviteter');
    }

    $klient = spond_klient_innlogget();
    if (!$klient) { flash_sett('feil', 'Spond-innlogging feilet.'); redirect('admin/spond-aktiviteter'); }

    $h = $klient->hentHendelse($hendelse_id);
    $start = spond_tid($h['startTimestamp'] ?? null);
    if (!$h || !$start) { flash_sett('feil', 'Kunne ikke hente hendelsen fra Spond. ' . $klient->sisteFeil); redirect('admin/spond-aktiviteter'); }
    if (spond_er_historisk($h)) { flash_sett('feil', 'Tidligere aktiviteter importeres ikke.'); redirect('admin/spond-aktiviteter'); }

    // Finn deltakerne før noe lagres, slik at en API-feil ikke gir en tom trening
    $pameldte = spond_finn_pameldte($klient, $h, $gruppe_id, $lag_id);
    if ($pameldte === null) { flash_sett('feil', 'Kunne ikke hente medlemslisten fra Spond. ' . $klient->sisteFeil); redirect('admin/spond-aktiviteter'); }

    $dato     = $start->format('Y-m-d');
    $starttid = $start->format('H:i');
    $sluttid  = spond_tid($h['endTimestamp'] ?? null)?->format('H:i');

    // Match Spond-lokasjon mot steder-tabellen, opprett ny om ukjent
    $loc             = $h['location'] ?? [];
    $spond_sted_navn = trim($loc['feature'] ?? '');
    // Spond kan ha en adresse i location-objektet
    $spond_adresse   = trim($loc['address'] ?? $loc['streetAddress'] ?? $loc['street'] ?? '');
    $sted_id = null;
    if ($spond_sted_navn) {
        $st = $pdo->prepare('SELECT id, adresse FROM steder WHERE aktiv = 1 AND (lag_id IS NULL OR lag_id = ?) AND LOWER(navn) = LOWER(?) LIMIT 1');
        $st->execute([$lag_id, $spond_sted_navn]);
        $eksisterende_sted = $st->fetch();
        $sted_id = $eksisterende_sted['id'] ?? null;
        if (!$sted_id) {
            $pdo->prepare('INSERT INTO steder (lag_id, navn, adresse) VALUES (?, ?, ?)')->execute([$lag_id, $spond_sted_navn, $spond_adresse ?: null]);
            $sted_id = (int)$pdo->lastInsertId();
        } elseif ($spond_adresse && empty($eksisterende_sted['adresse'])) {
            // Fyll inn adressen hvis vi har den fra Spond og stedet mangler den
            $pdo->prepare('UPDATE steder SET adresse = ? WHERE id = ?')->execute([$spond_adresse, $sted_id]);
        }
    }

    $tittel_type = $import_type === 'kamp' ? 'Kamp' : 'Trening';
    $pdo->prepare(
        'INSERT INTO treninger (lag_id, dato, starttid, sluttid, sted_id, spond_event_id, type, opprettet_av)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
    )->execute([$lag_id, $dato, $starttid, $sluttid, $sted_id, $hendelse_id, $import_type, $bruker['id']]);
    $trening_id = (int)$pdo->lastInsertId();

    $ins_d = $pdo->prepare('INSERT OR IGNORE INTO deltakelse (trening_id, spiller_id) VALUES (?, ?)');
    foreach (array_keys($pameldte['spillere']) as $sid) $ins_d->execute([$trening_id, $sid]);

    flash_sett('ok', "{$tittel_type} importert ({$dato}) med " . count($pameldte['spillere']) . ' deltakere.'
        . spond_ukjente_tekst($pameldte['ukjente']));
    redirect('rekker/rediger?trening_id=' . $trening_id);
}

// ── Hent hendelser fra Spond ─────────────────────────────────────────────────
$kommende  = [];
$tidligere = [];
$klient    = spond_klient_innlogget();
if (!$klient) {
    $feil[] = 'Spond-innlogging feilet. Sjekk innstillingene under Spond-integrasjon.';
} else {
    // Ett kall for hele perioden; dagens aktiviteter regnes som kommende hele dagen
    $i_dag = new DateTimeImmutable('today', new DateTimeZone('Europe/Oslo'));
    $alle  = $klient->hentHendelserMellom($gruppe_id, $i_dag->modify('-14 days'), $i_dag->modify('+15 days'), 100);
    if ($klient->sisteFeil) $feil[] = 'Kunne ikke hente aktiviteter. ' . $klient->sisteFeil;
    foreach ($alle as $h) {
        if (spond_tid($h['startTimestamp']) >= $i_dag) $kommende[] = $h;
        else array_unshift($tidligere, $h); // nyeste først
    }
}

// Allerede importerte aktiviteter, med eventuelt resultat
$importerte = [];
$imp_stmt = $pdo->prepare(
    'SELECT t.spond_event_id, t.id, t.type, t.dato, t.starttid, tr.lag_a_maal, tr.lag_b_maal
     FROM treninger t LEFT JOIN treningsresultat tr ON tr.trening_id = t.id
     WHERE t.lag_id = ? AND t.spond_event_id IS NOT NULL'
);
$imp_stmt->execute([$lag_id]);
foreach ($imp_stmt->fetchAll() as $r) {
    $importerte[$r['spond_event_id']] = $r;
}

// Auto-merk avlyste Spond-hendelser i DB
if (!$feil && $alle) {
    $upd_avlyst = $pdo->prepare('UPDATE treninger SET avlyst = ? WHERE lag_id = ? AND spond_event_id = ? AND avlyst != ?');
    foreach ($alle as $h) {
        $hid = $h['id'] ?? '';
        if (!isset($importerte[$hid])) continue;
        $er_avlyst = !empty($h['cancelled']) ? 1 : 0;
        $upd_avlyst->execute([$er_avlyst, $lag_id, $hid, $er_avlyst]);
    }
}

$sidetittel = 'Spond-aktiviteter';
require __DIR__ . '/../../includes/header.php';
?>
<div class="side-innhold side-innhold--bred">
    <div class="admin-layout">
        <?php require __DIR__ . '/sidemeny.php'; ?>
        <div>
            <div class="sidetopp">
                <h1 class="sidetopp__tittel">Spond-aktiviteter</h1>
                <a href="<?= url('admin/spond') ?>" class="knapp knapp--sekunder knapp--liten">← Spond-innstillinger</a>
            </div>

            <?php foreach ($feil as $f): ?>
                <div class="melding melding--feil"><?= h($f) ?></div>
            <?php endforeach; ?>

            <?php if (!$feil): ?>

            <div style="margin-bottom:var(--gap-m)">
                <button type="button" id="skjul-avlyste-knapp" class="knapp knapp--sekunder knapp--liten"
                        onclick="document.querySelectorAll('.rad-avlyst').forEach(r=>r.classList.toggle('skjult'));this.textContent=this.textContent.trim()==='Skjul avlyste'?'Vis avlyste':'Skjul avlyste'">
                    Skjul avlyste
                </button>
            </div>

            <?php foreach ([
                ['I dag og to uker fram', $kommende,  'Ingen aktiviteter i dag eller de neste to ukene.', false],
                ['Siste to uker',         $tidligere, 'Ingen aktiviteter de siste to ukene.', true],
            ] as [$boks_tittel, $hendelser, $tom_tekst, $historisk]): ?>
            <div class="kort" style="margin-bottom:1.5rem">
            <div class="kort__tittel"><?= h($boks_tittel) ?></div>
            <?php if ($historisk && $hendelser): ?>
                <p style="color:var(--gra-600);font-size:0.85rem;margin:-0.5rem 0 0.75rem">Kun oversikt. Tidligere aktiviteter importeres og synkroniseres ikke.</p>
            <?php endif; ?>
            <?php if (empty($hendelser)): ?>
                <p style="color:var(--gra-600);font-size:0.9rem"><?= h($tom_tekst) ?></p>
            <?php else: ?>
            <div class="tabell-wrapper">
                <table class="tabell">
                    <thead>
                        <tr>
                            <th>Dato</th>
                            <th>Tid</th>
                            <th>Aktivitet</th>
                            <th>Sted</th>
                            <th style="text-align:right">Påmeldt</th>
                            <th>Resultat</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                            $hjemmebane_lc_tbl = strtolower(trim(innstilling('hjemmebane', '')));
                            $kamp_nokler_tbl   = ['kamp', 'match', 'cup', 'serie', ' vs ', ' vs.', ' mot ', 'turnering', 'hjemmekamp', 'bortekamp'];
                        ?>
                        <?php foreach ($hendelser as $h): ?>
                        <?php
                            $start  = spond_tid($h['startTimestamp']);
                            $hid    = $h['id'] ?? '';
                            $imp    = $importerte[$hid] ?? null;
                            $imp_id = $imp ? (int)$imp['id'] : null;
                            $vis_url = $imp ? url($imp['type'] === 'kamp' ? 'rekker/kamp-maal' : 'rekker/vis') . '?trening_id=' . $imp_id : '';
                            $res_url = $vis_url ? $vis_url . '#resultat' : '';
                            $pameldt = count($h['responses']['acceptedIds'] ?? []);
                            $totalt  = $pameldt + count($h['responses']['declinedIds'] ?? []) + count($h['responses']['unansweredIds'] ?? []);
                            // Auto-detekter kamp for å vise riktig knapp fremst
                            $h_heading_lc = strtolower($h['heading'] ?? '');
                            $h_sted_lc    = strtolower(trim(($h['location'] ?? [])['feature'] ?? ''));
                            $auto_kamp    = false;
                            foreach ($kamp_nokler_tbl as $nkl) {
                                if (str_contains($h_heading_lc, $nkl)) { $auto_kamp = true; break; }
                            }
                            if (!$auto_kamp && $hjemmebane_lc_tbl && $h_sted_lc && !str_contains($h_sted_lc, $hjemmebane_lc_tbl)) {
                                $auto_kamp = true;
                            }
                        ?>
                        <?php $avlyst = !empty($h['_avlyst']); ?>
                        <tr<?= $avlyst ? ' class="rad-avlyst" style="opacity:0.5"' : '' ?>>
                            <td><?= $start->format('d.m.Y') ?></td>
                            <td style="color:var(--gra-600)"><?= $start->format('H:i') ?></td>
                            <td><strong><?= h($h['heading'] ?? '–') ?></strong><?= $avlyst ? ' <span class="merke merke--gra" style="font-size:0.75rem;vertical-align:middle">Avlyst</span>' : '' ?></td>
                            <?php
                                $loc      = $h['location'] ?? [];
                                $feature  = trim($loc['feature'] ?? '');
                                $sted_vis = $feature ? trim(explode("\n", $feature)[0]) : '–';
                                $lat      = $loc['latitude']  ?? null;
                                $lng      = $loc['longitude'] ?? null;
                                $maps_url = ($lat && $lng) ? 'https://maps.google.com/?q=' . $lat . ',' . $lng : ($feature ? 'https://maps.google.com/?q=' . urlencode($sted_vis) : null);
                            ?>
                            <td style="font-size:0.85rem;color:var(--gra-600);max-width:160px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">
                                <?= h($sted_vis) ?>
                                <?php if ($maps_url && $feature): ?>
                                    <a href="<?= h($maps_url) ?>" target="_blank" rel="noopener" title="Åpne i Google Maps" style="color:var(--gra-400);margin-left:0.3rem">🗺</a>
                                <?php endif; ?>
                            </td>
                            <td style="text-align:right;font-size:0.9rem">
                                <?= $pameldt ?><?= $totalt ? ' / ' . $totalt : '' ?>
                            </td>
                            <td style="white-space:nowrap">
                                <?php if ($imp && $imp['lag_a_maal'] !== null): ?>
                                    <a href="<?= h($res_url) ?>" style="font-weight:700;text-decoration:none"><?= (int)$imp['lag_a_maal'] ?> – <?= (int)$imp['lag_b_maal'] ?></a>
                                <?php elseif ($imp && aktivitet_startet($imp['dato'], $imp['starttid'])): ?>
                                    <a href="<?= h($res_url) ?>" style="font-size:0.85rem">Registrer</a>
                                <?php else: ?>
                                    <span style="color:var(--gra-400)">–</span>
                                <?php endif; ?>
                            </td>
                            <td style="text-align:right">
                                <?php if ($imp_id && $historisk): ?>
                                    <a href="<?= h($vis_url) ?>" class="merke merke--ok" style="text-decoration:none">Importert</a>
                                <?php elseif ($historisk): ?>
                                    <span class="merke merke--gra">Ikke importert</span>
                                <?php elseif ($imp_id): ?>
                                    <div style="display:flex;flex-direction:column;align-items:flex-end;gap:0.25rem">
                                        <a href="<?= url('rekker/rediger') ?>?trening_id=<?= $imp_id ?>" class="merke merke--ok" style="text-decoration:none">Importert (<?= $imp['type'] === 'kamp' ? 'Kamp' : 'Trening' ?>)</a>
                                        <form method="POST">
                                            <?= csrf_felt() ?>
                                            <input type="hidden" name="handling" value="spond_sync">
                                            <input type="hidden" name="hendelse_id" value="<?= h($hid) ?>">
                                            <input type="hidden" name="trening_id" value="<?= $imp_id ?>">
                                            <button type="submit" class="knapp knapp--sekunder knapp--liten" title="Hent nye påmeldte fra Spond">↻ Synkroniser</button>
                                        </form>
                                        <form method="POST">
                                            <?= csrf_felt() ?>
                                            <input type="hidden" name="handling" value="endre_type">
                                            <input type="hidden" name="trening_id" value="<?= $imp_id ?>">
                                            <input type="hidden" name="ny_type" value="<?= $imp['type'] === 'kamp' ? 'trening' : 'kamp' ?>">
                                            <button type="submit" class="knapp knapp--sekunder knapp--liten">
                                                → Gjør til <?= $imp['type'] === 'kamp' ? 'trening' : 'kamp' ?>
                                            </button>
                                        </form>
                                    </div>
                                <?php elseif ($avlyst): ?>
                                    <span class="merke merke--gra">Avlyst</span>
                                <?php else: ?>
                                    <div style="display:flex;flex-direction:column;align-items:flex-end;gap:0.25rem">
                                        <?php if ($auto_kamp): ?>
                                        <form method="POST">
                                            <?= csrf_felt() ?>
                                            <input type="hidden" name="hendelse_id" value="<?= h($hid) ?>">
                                            <input type="hidden" name="heading" value="<?= h($h['heading'] ?? '') ?>">
                                            <input type="hidden" name="sted" value="<?= h($h_sted_lc) ?>">
                                            <input type="hidden" name="type" value="kamp">
                                            <button type="submit" class="knapp knapp--primaer knapp--liten">Importer kamp</button>
                                        </form>
                                        <form method="POST">
                                            <?= csrf_felt() ?>
                                            <input type="hidden" name="hendelse_id" value="<?= h($hid) ?>">
                                            <input type="hidden" name="heading" value="<?= h($h['heading'] ?? '') ?>">
                                            <input type="hidden" name="sted" value="<?= h($h_sted_lc) ?>">
                                            <input type="hidden" name="type" value="trening">
                                            <button type="submit" class="knapp knapp--sekunder knapp--liten">Importer trening</button>
                                        </form>
                                        <?php else: ?>
                                        <form method="POST">
                                            <?= csrf_felt() ?>
                                            <input type="hidden" name="hendelse_id" value="<?= h($hid) ?>">
                                            <input type="hidden" name="heading" value="<?= h($h['heading'] ?? '') ?>">
                                            <input type="hidden" name="sted" value="<?= h($h_sted_lc) ?>">
                                            <input type="hidden" name="type" value="trening">
                                            <button type="submit" class="knapp knapp--primaer knapp--liten">Importer trening</button>
                                        </form>
                                        <form method="POST">
                                            <?= csrf_felt() ?>
                                            <input type="hidden" name="hendelse_id" value="<?= h($hid) ?>">
                                            <input type="hidden" name="heading" value="<?= h($h['heading'] ?? '') ?>">
                                            <input type="hidden" name="sted" value="<?= h($h_sted_lc) ?>">
                                            <input type="hidden" name="type" value="kamp">
                                            <button type="submit" class="knapp knapp--sekunder knapp--liten">Importer kamp</button>
                                        </form>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>
            </div>
            <?php endforeach; ?>

            <?php endif; // !$feil ?>
        </div>
    </div>
</div>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
