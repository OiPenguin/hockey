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

// Standard: siste trening
if (!$trening_id && !empty($treninger)) {
    $trening_id = (int)$treninger[0]['id'];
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
            <span class="sjekkinn-teller" id="sjekkinn-teller">
                <?= count($deltakere_ids) ?> valgt
            </span>
            <button type="submit" class="knapp knapp--primaer knapp--stor">Lagre</button>
            <?php if (!empty($deltakere_ids)): ?>
            <a href="<?= url('rekker/rediger') ?>?trening_id=<?= $trening_id ?>"
               class="knapp knapp--sekunder">Generer rekker →</a>
            <?php endif; ?>
        </div>
    </form>

    <!-- Hent påmeldte fra Spond API -->
    <?php if (innstilling('spond_gruppe_id', '')): ?>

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

    <!-- Lim inn fra Spond -->
    <details id="spond-panel" style="margin-bottom:1.5rem">
        <summary style="cursor:pointer;font-weight:600;padding:0.5rem 0;color:var(--farge-primaer)">
            📋 Lim inn påmeldingsliste fra Spond
        </summary>
        <div class="kort" style="margin-top:0.75rem">
            <div class="felt">
                <label for="spond-tekst">Lim inn tekst fra Spond-deltakerlisten:</label>
                <textarea id="spond-tekst" rows="8"
                    style="width:100%;font-family:var(--font-mono);font-size:0.85rem;resize:vertical"
                    placeholder="Ola Nordmann&#10;  Betalt 0 kr&#10;Kari Hansen&#10;  Betalt 50 kr&#10;…"></textarea>
            </div>
            <div style="display:flex;gap:0.5rem;align-items:center;flex-wrap:wrap">
                <button type="button" class="knapp knapp--primaer" onclick="analysertSpond()">Analyser og merk</button>
                <span id="spond-resultat" style="font-size:0.9rem;color:var(--gra-600)"></span>
            </div>
            <div id="spond-ukjente" style="display:none;margin-top:0.75rem">
                <div style="font-size:0.85rem;font-weight:600;color:var(--farge-adv);margin-bottom:0.4rem">
                    Navn som ikke ble matchet – merk manuelt:
                </div>
                <div id="spond-ukjente-liste" style="display:flex;flex-wrap:wrap;gap:0.4rem"></div>
            </div>
        </div>
    </details>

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
    if (el) el.textContent = document.querySelectorAll('.sjekkinn-cb:checked').length + ' valgt';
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

// ─── Spond-import ─────────────────────────────────────────────────────────────

const SPILLERE_DB = <?= json_encode(array_map(fn($s) => [
    'id'       => $s['id'],
    'fornavn'  => mb_strtolower($s['fornavn']),
    'etternavn'=> mb_strtolower($s['etternavn']),
    'vn'       => mb_strtolower($s['visningsnavn'] ?? ''),
], $alle_spillere), JSON_UNESCAPED_UNICODE) ?>;

function rensSpond(tekst) {
    return tekst.split('\n')
        .map(l => l.trim())
        .filter(l => l &&
            !l.match(/^betalt/i) &&
            !l.match(/^\d+\s*kr/i) &&
            !l.match(/@/) &&
            !l.match(/^[+\d][\d\s\-]{6,}$/) &&
            !l.match(/^https?:\/\//)
        )
        .map(l => l
            .replace(/\(.*?\)/g, '')
            .replace(/[-–—].*$/, '')
            .replace(/^\d+\.\s*/, '')
            .replace(/\s+/g, ' ')
            .trim()
        )
        .filter(l => l.length > 2 && l.includes(' '));
}

function levenshtein(a, b) {
    const m = a.length, n = b.length;
    const dp = Array.from({length: m+1}, (_, i) => Array.from({length: n+1}, (_, j) => i || j));
    for (let i = 1; i <= m; i++)
        for (let j = 1; j <= n; j++)
            dp[i][j] = a[i-1] === b[j-1] ? dp[i-1][j-1]
                : 1 + Math.min(dp[i-1][j], dp[i][j-1], dp[i-1][j-1]);
    return dp[m][n];
}

function matchNavn(inputNavn) {
    const inp = inputNavn.toLowerCase().trim();
    const deler = inp.split(/\s+/);
    const fornavn0 = deler[0];
    const sistOrd  = deler[deler.length - 1];

    // 1. Eksakt match på fullt navn eller visningsnavn
    for (const s of SPILLERE_DB) {
        if (s.fornavn + ' ' + s.etternavn === inp || s.vn === inp) return s.id;
    }

    // 2. Levenshtein ≤ 2 på fullt navn
    for (const s of SPILLERE_DB) {
        if (levenshtein(s.fornavn + ' ' + s.etternavn, inp) <= 2) return s.id;
    }

    // 3. Fornavn-match (første ord ≤ 1 edit) + etternavn inneholder siste ord
    if (deler.length >= 2) {
        for (const s of SPILLERE_DB) {
            if (levenshtein(s.fornavn.split(' ')[0], fornavn0) <= 1 &&
                (s.etternavn.includes(sistOrd) || levenshtein(s.etternavn, sistOrd) <= 2)) {
                return s.id;
            }
        }
    }

    // 4. Fullt navn (fra Spond) matchet mot fornavn+etternavn med 3 edits (grov fallback)
    if (inp.length > 6) {
        let best = null, bestDist = 4;
        for (const s of SPILLERE_DB) {
            const d = levenshtein(s.fornavn + ' ' + s.etternavn, inp);
            if (d < bestDist) { bestDist = d; best = s.id; }
        }
        if (best) return best;
    }

    return null;
}

function analysertSpond() {
    const tekst = document.getElementById('spond-tekst').value;
    const linjer = rensSpond(tekst);
    if (!linjer.length) {
        document.getElementById('spond-resultat').textContent = 'Ingen navn funnet i teksten.';
        return;
    }

    // Fjern alle avkrysninger, start friskt
    document.querySelectorAll('.sjekkinn-cb').forEach(cb => {
        merkSpiller(cb, false);
    });

    let matchet = 0, ukjente = [];
    linjer.forEach(navn => {
        const id = matchNavn(navn);
        if (id) {
            const cb = document.querySelector(`.sjekkinn-cb[value="${id}"]`);
            if (cb) {
                merkSpiller(cb, true);
                matchet++;
            }
        } else {
            ukjente.push(navn);
        }
    });

    sokFelt.value = '';
    filtrerSpillere('');
    oppdaterTeller();
    document.getElementById('spond-resultat').textContent =
        matchet + ' av ' + linjer.length + ' navn matchet.';

    const ukjEl    = document.getElementById('spond-ukjente');
    const ukjListe = document.getElementById('spond-ukjente-liste');
    if (ukjente.length) {
        ukjEl.style.display = 'block';
        ukjListe.innerHTML = '';
        ukjente.forEach(navn => {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'knapp knapp--sekunder knapp--liten';
            btn.textContent = navn;
            btn.title = 'Søk etter ' + navn + ' i listen under';
            btn.onclick = () => fremhevSoek(navn);
            ukjListe.appendChild(btn);
        });
    } else {
        ukjEl.style.display = 'none';
        ukjListe.innerHTML = '';
    }
}
</script>

<?php require __DIR__ . '/../../../includes/footer.php'; ?>
