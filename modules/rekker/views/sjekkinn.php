<?php
declare(strict_types=1);
krev_rolle(2);

require_once __DIR__ . '/../../../includes/spond.php';

$pdo = db();
$lag_id = aktiv_lag_id();
$trening_id = (int)($_GET['trening_id'] ?? 0);

// Hent siste 10 treninger for dette laget
$tr_stmt = $pdo->prepare(
    'SELECT t.id, t.dato, t.starttid, s.navn AS sted_navn
     FROM treninger t LEFT JOIN steder s ON s.id = t.sted_id
     WHERE t.lag_id = ?
     ORDER BY t.dato DESC, t.id DESC LIMIT 10'
);
$tr_stmt->execute([$lag_id]);
$treninger = $tr_stmt->fetchAll();

// Standard: aktivitet nærmest i tid (fremtidig foretrekkes over fortid ved lik avstand)
if (!$trening_id && !empty($treninger)) {
    $i_dag_sek  = strtotime(date('Y-m-d'));
    $naermest   = $treninger[0];
    $beste_diff = PHP_INT_MAX;
    foreach ($treninger as $tr_v) {
        $diff   = strtotime($tr_v['dato']) - $i_dag_sek;
        $vektet = $diff >= 0 ? $diff : abs($diff) * 2; // fortid teller dobbelt
        if ($vektet < $beste_diff) {
            $beste_diff = $vektet;
            $naermest   = $tr_v;
        }
    }
    $trening_id = (int)$naermest['id'];
}

$trening = null;
if ($trening_id) {
    $stmt = $pdo->prepare(
        'SELECT t.*, s.navn AS sted_navn FROM treninger t
         LEFT JOIN steder s ON s.id = t.sted_id WHERE t.id = ? AND t.lag_id = ?'
    );
    $stmt->execute([$trening_id, $lag_id]);
    $trening = $stmt->fetch();
}

$handling = $_POST['handling'] ?? '';

/**
 * Setter deltakerlisten. Lagrede rekker slettes bare når listen faktisk er endret.
 * Deaktiverte spillere vises ikke i Sjekkinn og regnes derfor ikke som en endring.
 * Returnerer true hvis listen ble endret.
 */
function sjekkinn_sett_deltakere(int $trening_id, int $lag_id, array $nye): bool
{
    $pdo  = db();
    $stmt = $pdo->prepare(
        'SELECT d.spiller_id FROM deltakelse d
         JOIN spillere s ON s.id = d.spiller_id AND s.aktiv = 1
         JOIN lag_spillere ls ON ls.spiller_id = s.id AND ls.lag_id = ? AND ls.aktiv = 1
         WHERE d.trening_id = ?'
    );
    $stmt->execute([$lag_id, $trening_id]);
    $gamle = array_map('intval', array_column($stmt->fetchAll(), 'spiller_id'));
    $nye   = array_values(array_unique($nye));
    sort($gamle);
    sort($nye);
    if ($gamle === $nye) return false;

    $pdo->prepare('DELETE FROM deltakelse WHERE trening_id = ?')->execute([$trening_id]);
    $ins = $pdo->prepare('INSERT INTO deltakelse (trening_id, spiller_id) VALUES (?, ?)');
    foreach ($nye as $sid) $ins->execute([$trening_id, $sid]);
    $pdo->prepare('DELETE FROM rekker WHERE trening_id = ?')->execute([$trening_id]);
    return true;
}

// Spond-arrangement: importer påmeldte som deltakere
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $trening_id && $handling === 'spond_importer') {
    csrf_verifiser();
    $hendelse_id = trim($_POST['hendelse_id'] ?? '');
    $klient_sj   = spond_klient_innlogget();
    $hendelse    = ($trening && $hendelse_id && $klient_sj) ? $klient_sj->hentHendelse($hendelse_id) : null;
    $pameldte    = $hendelse
        ? spond_finn_pameldte($klient_sj, $hendelse, innstilling('spond_gruppe_id', ''), $lag_id)
        : null;

    if ($pameldte === null) {
        flash_sett('feil', 'Kunne ikke hente påmeldte fra Spond. Deltakerlisten er ikke endret. '
            . ($klient_sj ? $klient_sj->sisteFeil : 'Innlogging feilet.'));
    } elseif (!$pameldte['spillere']) {
        flash_sett('feil', 'Ingen påmeldte kunne kobles til spillerlisten. Deltakerlisten er ikke endret.'
            . spond_ukjente_tekst($pameldte['ukjente']));
    } else {
        $pdo->exec('BEGIN');
        try {
            $endret = sjekkinn_sett_deltakere($trening_id, $lag_id, array_map('intval', array_keys($pameldte['spillere'])));
            // Husk koblingen, med mindre aktiviteten alt hører til en annen trening
            $pdo->prepare(
                'UPDATE treninger SET spond_event_id = ?
                 WHERE id = ? AND spond_event_id IS NULL
                   AND NOT EXISTS (SELECT 1 FROM treninger WHERE lag_id = ? AND spond_event_id = ?)'
            )->execute([$hendelse_id, $trening_id, $lag_id, $hendelse_id]);
            $pdo->exec('COMMIT');
        } catch (Exception $e) {
            $pdo->exec('ROLLBACK');
            throw $e;
        }
        flash_sett('ok', count($pameldte['spillere']) . ' påmeldte hentet fra Spond. '
            . ($endret ? 'Deltakerlisten er endret, så rekkene er nullstilt.' : 'Ingen endringer, rekkene er beholdt.')
            . spond_ukjente_tekst($pameldte['ukjente']));
    }
    redirect('rekker/sjekkinn?trening_id=' . $trening_id);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $trening_id && $handling !== 'spond_importer') {
    csrf_verifiser();
    if (!$trening) {
        flash_sett('feil', 'Aktiviteten ble ikke funnet.');
        redirect('rekker/sjekkinn');
    }
    $valgte = array_values(array_unique(array_filter(array_map('intval', $_POST['spillere'] ?? []), fn($id) => $id > 0)));
    $pdo->exec('BEGIN');
    try {
        $endret = sjekkinn_sett_deltakere($trening_id, $lag_id, $valgte);
        $pdo->exec('COMMIT');
    } catch (Exception $e) {
        $pdo->exec('ROLLBACK');
        throw $e;
    }
    flash_sett('ok', count($valgte) . ' spillere sjekket inn. '
        . ($endret ? 'Deltakerlisten er endret, så rekkene er nullstilt.' : 'Ingen endringer, rekkene er beholdt.'));
    redirect('rekker/sjekkinn?trening_id=' . $trening_id);
}

// Hent alle aktive spillere for dette laget (lag først, deretter gjest)
$sp_stmt = $pdo->prepare(
    "SELECT s.id, s.fornavn, s.etternavn, s.visningsnavn, ls.posisjon1, ls.spillerstatus, ls.nivaa
     FROM spillere s
     JOIN lag_spillere ls ON ls.spiller_id = s.id AND ls.lag_id = ? AND ls.aktiv = 1
     WHERE s.aktiv = 1
     ORDER BY
         CASE ls.spillerstatus WHEN 'lag' THEN 0 WHEN 'gjest' THEN 1 ELSE 2 END,
         s.etternavn, s.fornavn"
);
$sp_stmt->execute([$lag_id]);
$alle_spillere = $sp_stmt->fetchAll();

// Hvem er allerede innsjekket?
$deltakere_ids = [];
if ($trening_id) {
    $d = $pdo->prepare('SELECT spiller_id FROM deltakelse WHERE trening_id = ?');
    $d->execute([$trening_id]);
    $deltakere_ids = array_map('intval', array_column($d->fetchAll(), 'spiller_id'));
}

$er_fortid = $trening && $trening['dato'] < date('Y-m-d');

// Opptelling per status for teller
$teller_lag = $teller_gjest = 0;
$har_lag_seksjon = $har_gjest_seksjon = false;
foreach ($alle_spillere as $sj) {
    if ($sj['spillerstatus'] === 'lag') {
        $har_lag_seksjon = true;
        if (in_array((int)$sj['id'], $deltakere_ids, true)) $teller_lag++;
    } elseif ($sj['spillerstatus'] === 'gjest') {
        $har_gjest_seksjon = true;
        if (in_array((int)$sj['id'], $deltakere_ids, true)) $teller_gjest++;
    }
}

$posisjon_visning = [
    'keeper'       => 'K',
    'venstre_back' => 'VB', 'hoeyre_back'  => 'HB',
    'venstre_wing' => 'VV', 'hoeyre_wing'  => 'HV', 'senter' => 'C',
];

$sidetittel = 'Sjekkinn';
require __DIR__ . '/../../../includes/header.php';
?>
<div class="side-innhold side-innhold--bred">
    <div class="admin-layout">
        <?php require __DIR__ . '/../../../views/admin/sidemeny.php'; ?>
        <div>
    <div class="sidetopp">
        <div>
            <h1 class="sidetopp__tittel">Sjekkinn</h1>
            <?php if ($trening): ?>
            <p style="color:var(--gra-600);font-size:0.9rem">
                <?= h(dato_no($trening['dato'])) ?>
                <?= $trening['starttid'] ? ' kl. ' . h(substr($trening['starttid'], 0, 5)) : '' ?>
                <?= $trening['sted_navn'] ? ' – ' . h($trening['sted_navn']) : '' ?>
            </p>
            <?php endif; ?>
        </div>
        <div class="knapp-rad" style="margin-top:0">
            <a href="<?= url('rekker/ny') ?>" class="knapp knapp--sekunder knapp--liten">+ Ny trening</a>
            <a href="<?= url('rekker') ?>" class="knapp knapp--sekunder knapp--liten">← Tilbake</a>
        </div>
    </div>

    <?php if (count($treninger) > 1): ?>
    <form method="GET" action="<?= url('rekker/sjekkinn') ?>" style="margin-bottom:var(--gap-m)">
        <label for="velg-trening" style="font-size:0.85rem;color:var(--gra-600)">Aktivitet:</label>
        <select id="velg-trening" name="trening_id" onchange="this.form.submit()">
            <?php if ($trening && !in_array($trening_id, array_map('intval', array_column($treninger, 'id')), true)): ?>
            <option value="<?= $trening_id ?>" selected><?= h(dato_no($trening['dato'])) ?></option>
            <?php endif; ?>
            <?php foreach ($treninger as $t): ?>
            <option value="<?= $t['id'] ?>" <?= (int)$t['id'] === $trening_id ? 'selected' : '' ?>>
                <?= h(dato_no($t['dato']) . ($t['sted_navn'] ? ' – ' . $t['sted_navn'] : '')) ?>
            </option>
            <?php endforeach; ?>
        </select>
    </form>
    <?php endif; ?>

    <?php if (!$trening): ?>
        <div class="melding melding--advarsel">
            Ingen trening funnet. <a href="<?= url('rekker/ny') ?>">Opprett en ny trening</a> for å komme i gang.
        </div>
    <?php else: ?>

    <div style="margin-bottom:0.75rem">
        <input type="search" id="spiller-sok" placeholder="Søk for å legge til andre…" autocomplete="off"
               style="width:100%;max-width:320px;padding:0.4rem 0.75rem;border:1px solid var(--gra-300);border-radius:6px;font-size:0.95rem"
               oninput="filtrerSpillere(this.value)">
        <p id="sjekkinn-tom" style="color:var(--gra-600);font-size:0.9rem;margin-top:0.75rem" hidden></p>
    </div>

    <form method="POST" id="sjekkinn-form">
        <?= csrf_felt() ?>
        <input type="hidden" name="trening_id" value="<?= $trening_id ?>">

        <?php
        $forrige_status = null;
        foreach ($alle_spillere as $s):
            if ($s['spillerstatus'] !== $forrige_status):
                if ($forrige_status !== null) echo '</div>'; // lukk forrige grid
                $seksjon = match($s['spillerstatus']) {
                    'lag'       => 'Lagspillere',
                    'gjest'     => 'Gjester',
                    'lagledelse'=> 'Lagledelse',
                    default     => ucfirst($s['spillerstatus']),
                };
        ?>
            <div class="sjekkinn-seksjon-tittel"><?= h($seksjon) ?></div>
            <div class="sjekkinn-grid">
        <?php $forrige_status = $s['spillerstatus']; endif;

            $er_med = in_array((int)$s['id'], $deltakere_ids, true);
            $vn = $s['visningsnavn'] ?: ($s['fornavn'] . ' ' . mb_strtoupper(mb_substr($s['etternavn'], 0, 1)) . '.');
            $pos_kort = $s['posisjon1'] ? ($posisjon_visning[$s['posisjon1']] ?? $s['posisjon1']) : '';
        ?>
                <label class="sjekkinn-kort <?= $er_med ? 'sjekkinn-kort--aktiv' : '' ?>"
                       data-sok="<?= h(mb_strtolower($s['fornavn'] . ' ' . $s['etternavn'] . ' ' . $vn)) ?>"
                       data-status="<?= h($s['spillerstatus']) ?>"
                       <?= $er_med ? 'data-vis' : 'hidden' ?>>
                    <input type="checkbox" name="spillere[]" value="<?= $s['id'] ?>"
                           <?= $er_med ? 'checked' : '' ?> class="sjekkinn-cb">
                    <span class="sjekkinn-kort__navn"><?= h($vn) ?></span>
                    <?php if ($pos_kort): ?>
                        <span class="sjekkinn-kort__pos"><?= h($pos_kort) ?></span>
                    <?php endif; ?>
                </label>
        <?php endforeach; ?>
        <?php if ($forrige_status !== null) echo '</div>'; ?>

        <div class="sjekkinn-bunn">
            <span class="sjekkinn-teller" id="sjekkinn-teller"><?php
                $teller_deler = [];
                if ($har_lag_seksjon)   $teller_deler[] = 'Lagspillere: ' . $teller_lag;
                if ($har_gjest_seksjon) $teller_deler[] = 'Gjester: '     . $teller_gjest;
                $teller_deler[] = 'Totalt: ' . count($deltakere_ids);
                echo h(implode(' | ', $teller_deler));
            ?></span>
            <button type="submit" class="knapp knapp--primaer knapp--stor">Lagre</button>
            <?php if (!empty($deltakere_ids) && !$er_fortid): ?>
            <a href="<?= url('rekker/rediger') ?>?trening_id=<?= $trening_id ?>"
               class="knapp knapp--sekunder">Generer rekker →</a>
            <?php endif; ?>
        </div>
    </form>

    <!-- Hent påmeldte fra Spond API -->
    <?php if (!$er_fortid && innstilling('spond_gruppe_id', '')): ?>

    <?php if (!empty($trening['spond_event_id'])): ?>
    <!-- Trening er importert fra Spond — vis direkte synkroniseringsknapp -->
    <div class="kort" style="margin-bottom:1.5rem;border-left:4px solid var(--farge-primaer)">
        <div style="display:flex;align-items:center;justify-content:space-between;gap:1rem;flex-wrap:wrap">
            <div>
                <div style="font-weight:600;margin-bottom:0.2rem">Synkroniser deltakere fra Spond</div>
                <div style="font-size:0.85rem;color:var(--gra-600)">Denne treningsøkten er importert fra Spond. Hent oppdatert påmeldingsliste direkte.</div>
            </div>
            <form method="POST" style="flex-shrink:0">
                <?= csrf_felt() ?>
                <input type="hidden" name="handling"    value="spond_importer">
                <input type="hidden" name="hendelse_id" value="<?= h($trening['spond_event_id']) ?>">
                <button class="knapp knapp--primaer" type="submit">Hent påmeldte fra Spond</button>
            </form>
        </div>
    </div>
    <?php else: ?>
    <!-- Velg fritt Spond-arrangement -->
    <details id="spond-api-panel" <?= isset($_GET['spond_vis']) ? 'open' : '' ?> style="margin-bottom:1.5rem">
        <summary style="cursor:pointer;font-weight:600;padding:0.5rem 0;color:var(--farge-primaer)">
            Hent påmeldte fra Spond-arrangement
        </summary>
        <div class="kort" style="margin-top:0.75rem">
            <?php if (!isset($_GET['spond_vis'])): ?>
                <a href="<?= url('rekker/sjekkinn') ?>?trening_id=<?= $trening_id ?>&spond_vis=1"
                   class="knapp knapp--sekunder">Last inn arrangement</a>
                <span style="color:var(--gra-600);font-size:0.85rem;margin-left:0.75rem">
                    Henter direkte fra Spond-API
                </span>
            <?php else:
                $spond_klient_sj = spond_klient_innlogget();
                // Fra treningens dato hvis den er passert, ellers fra i dag – to uker fram
                $spond_i_dag = new DateTimeImmutable('today', new DateTimeZone('Europe/Oslo'));
                $spond_fra   = min($spond_i_dag, new DateTimeImmutable($trening['dato'], new DateTimeZone('Europe/Oslo')));
                $spond_hendelser = $spond_klient_sj
                    ? $spond_klient_sj->hentHendelserMellom(innstilling('spond_gruppe_id', ''), $spond_fra, $spond_i_dag->modify('+15 days'))
                    : [];
            ?>
                <?php if (!$spond_klient_sj): ?>
                    <p style="color:var(--farge-adv)">Spond-innlogging feilet. Sjekk innstillingene.</p>
                <?php elseif ($spond_klient_sj->sisteFeil): ?>
                    <p style="color:var(--farge-adv)">Kunne ikke hente arrangement. <?= h($spond_klient_sj->sisteFeil) ?></p>
                <?php elseif (empty($spond_hendelser)): ?>
                    <p style="color:var(--gra-600)">Ingen kommende arrangement funnet i Spond.</p>
                <?php else: ?>
                    <div style="display:flex;flex-direction:column">
                    <?php foreach ($spond_hendelser as $h):
                        $h_dato   = spond_tid($h['startTimestamp'])->format('Y-m-d');
                        $h_tittel = $h['heading'] ?? '(uten tittel)';
                        $h_ant    = count($h['responses']['acceptedIds'] ?? []);
                    ?>
                    <div style="display:flex;align-items:center;justify-content:space-between;gap:1rem;padding:0.5rem 0;border-bottom:1px solid var(--gra-200)">
                        <div>
                            <strong><?= h($h_tittel) ?></strong>
                            <span style="color:var(--gra-600);font-size:0.85rem;margin-left:0.5rem">
                                <?= h(dato_no($h_dato)) ?> &middot; <?= $h_ant ?> påmeldte
                            </span>
                        </div>
                        <form method="POST" style="flex-shrink:0">
                            <?= csrf_felt() ?>
                            <input type="hidden" name="handling"    value="spond_importer">
                            <input type="hidden" name="hendelse_id" value="<?= h($h['id']) ?>">
                            <button class="knapp knapp--primaer knapp--liten" type="submit">Importer</button>
                        </form>
                    </div>
                    <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </details>
    <?php endif; ?>

    <?php endif; ?>

    <?php endif; ?>
        </div>
    </div>
</div>

<script>
const sokFelt = document.getElementById('spiller-sok');

// Påmeldte (data-vis) vises alltid. Andre dukker bare opp ved søk, til de er valgt.
document.querySelectorAll('.sjekkinn-cb').forEach(cb => {
    cb.addEventListener('change', () => {
        merkSpiller(cb, cb.checked);
        if (cb.checked && sokFelt.value) {
            sokFelt.value = '';
            sokFelt.focus();
        }
        filtrerSpillere(sokFelt.value);
        oppdaterTeller();
    });
});

// Enter i søkefeltet velger spilleren når det bare er ett treff
sokFelt?.addEventListener('keydown', e => {
    if (e.key !== 'Enter') return;
    e.preventDefault();
    const treff = document.querySelectorAll('.sjekkinn-kort:not([hidden]) .sjekkinn-cb');
    if (sokFelt.value.trim() && treff.length === 1 && !treff[0].checked) treff[0].click();
});

function merkSpiller(cb, valgt) {
    const kort = cb.closest('.sjekkinn-kort');
    cb.checked = valgt;
    kort.classList.toggle('sjekkinn-kort--aktiv', valgt);
    if (valgt) kort.dataset.vis = '';
}

function oppdaterTeller() {
    const el = document.getElementById('sjekkinn-teller');
    if (!el) return;
    const harLag   = !!document.querySelector('.sjekkinn-kort[data-status="lag"]');
    const harGjest = !!document.querySelector('.sjekkinn-kort[data-status="gjest"]');
    const lag      = document.querySelectorAll('.sjekkinn-kort[data-status="lag"] .sjekkinn-cb:checked').length;
    const gjest    = document.querySelectorAll('.sjekkinn-kort[data-status="gjest"] .sjekkinn-cb:checked').length;
    const totalt   = document.querySelectorAll('.sjekkinn-cb:checked').length;
    const deler    = [];
    if (harLag)   deler.push('Lagspillere: ' + lag);
    if (harGjest) deler.push('Gjester: ' + gjest);
    deler.push('Totalt: ' + totalt);
    el.textContent = deler.join(' | ');
}

function filtrerSpillere(q) {
    const qn = q.toLowerCase().trim();
    let antall = 0;
    document.querySelectorAll('.sjekkinn-kort').forEach(kort => {
        const vis = qn ? kort.dataset.sok.includes(qn) : 'vis' in kort.dataset;
        kort.hidden = !vis;
        if (vis) antall++;
    });
    // Skjul seksjoner uten synlige spillere
    document.querySelectorAll('.sjekkinn-grid').forEach(grid => {
        const tom = !grid.querySelector('.sjekkinn-kort:not([hidden])');
        grid.hidden = tom;
        grid.previousElementSibling.hidden = tom;
    });
    const info = document.getElementById('sjekkinn-tom');
    if (info) {
        info.hidden = antall > 0;
        info.textContent = qn ? 'Ingen spillere passer til søket.' : 'Ingen påmeldte ennå. Søk etter spillere for å legge dem til.';
    }
}
if (sokFelt) filtrerSpillere('');

function fremhevSoek(navn) {
    // Bruk første ord (fornavn) for søk
    const fornavn = navn.split(' ')[0];
    sokFelt.value = fornavn;
    filtrerSpillere(fornavn);
    sokFelt.scrollIntoView({behavior: 'smooth', block: 'start'});
    sokFelt.focus();
}

function rensSpond(dummy) { return []; // fjernet – bruk Spond API-import
}

</script>

<?php require __DIR__ . '/../../../includes/footer.php'; ?>
