<?php
declare(strict_types=1);
krev_rolle(1);

$pdo    = db();
$lag_id = aktiv_lag_id();
$kamp_id = (int)($_GET['kamp_id'] ?? 0);

$kamp = null;
if ($kamp_id) {
    $s = $pdo->prepare('SELECT * FROM kampsekretariat_kamper WHERE id = ? AND lag_id = ?');
    $s->execute([$kamp_id, $lag_id]);
    $kamp = $s->fetch();
}
if (!$kamp) {
    flash_sett('feil', 'Kamp ikke funnet.');
    redirect('kampsekretariat');
}

// Mål per periode
$maal_stmt = $pdo->prepare(
    "SELECT m.*, s.visningsnavn AS scorer_navn, a1.visningsnavn AS assist1_navn, a2.visningsnavn AS assist2_navn
     FROM kampsekretariat_maal m
     LEFT JOIN spillere s  ON s.id = m.scorer_id
     LEFT JOIN spillere a1 ON a1.id = m.assist1_id
     LEFT JOIN spillere a2 ON a2.id = m.assist2_id
     WHERE m.kamp_id = ?
     ORDER BY m.periode, m.tid_sek, m.id"
);
$maal_stmt->execute([$kamp_id]);
$alle_maal = $maal_stmt->fetchAll();

$maal_hjemme = count(array_filter($alle_maal, fn($m) => $m['lag'] === 'hjemme'));
$maal_borte  = count(array_filter($alle_maal, fn($m) => $m['lag'] === 'borte'));

// Aktiv periode
$per_stmt = $pdo->prepare(
    'SELECT * FROM kampsekretariat_perioder WHERE kamp_id = ? ORDER BY periode DESC LIMIT 1'
);
$per_stmt->execute([$kamp_id]);
$aktiv_periode = $per_stmt->fetch();

// Periode-info for JS-timer
$periode_nr      = (int)($aktiv_periode['periode'] ?? 0);
$periode_startet = $aktiv_periode['startet'] ?? null;
$periode_avsluttet = $aktiv_periode['avsluttet'] ?? null;
$periode_aktiv   = $periode_startet && !$periode_avsluttet;

// Server-tid for å kalibrere timer
$server_tid_ms = (int)(microtime(true) * 1000);
$start_tid_ms  = $periode_aktiv ? (int)(strtotime($periode_startet) * 1000) : 0;
$forloept_sek  = $periode_aktiv ? max(0, (int)(($server_tid_ms - $start_tid_ms) / 1000)) : 0;

// Spillerliste for scorervalg
$spillere_stmt = $pdo->prepare(
    "SELECT s.id, s.visningsnavn, s.fornavn, s.etternavn, ls.draktnummer
     FROM spillere s
     JOIN lag_spillere ls ON ls.spiller_id = s.id AND ls.lag_id = ? AND ls.aktiv = 1
     WHERE s.aktiv = 1 AND ls.spillerstatus IN ('lag', 'gjest')
     ORDER BY ls.draktnummer IS NULL, ls.draktnummer, s.etternavn, s.fornavn"
);
$spillere_stmt->execute([$lag_id]);
$spillerliste = $spillere_stmt->fetchAll();

// Rekker-kobling for intern treningskamp
$er_intern        = empty($kamp['motstander']) || $kamp['motstander'] === 'Intern';
$spillere_hjemme  = $spillerliste;
$spillere_borte   = [];

$er_avsluttet = $kamp['status'] === 'avsluttet';
$lag_navn     = innstilling('sitenavn', 'Hjemmelaget');
$motstander   = $kamp['motstander'] ?: 'Intern';
$hjemme_navn  = $kamp['hjemme'] ? $lag_navn : $motstander;
$borte_navn   = $kamp['hjemme'] ? $motstander : $lag_navn;

if ($kamp['trening_id']) {
    $rr = $pdo->prepare('SELECT * FROM rekker WHERE trening_id = ?');
    $rr->execute([$kamp['trening_id']]);
    $rekker_rader = $rr->fetchAll();

    if ($rekker_rader) {
        $lag_navn_map    = [];
        $lag_id_spillere = [1 => [], 2 => []];
        $posisjonskol    = ['keeper','venstre_back','hoeyre_back','venstre_wing','senter','hoeyre_wing'];

        foreach ($rekker_rader as $rekke) {
            $lid = (int)$rekke['lag_id'];
            if (!isset($lag_navn_map[$lid]) && $rekke['lag_navn']) {
                $lag_navn_map[$lid] = $rekke['lag_navn'];
            }
            foreach ($posisjonskol as $kol) {
                if ($rekke[$kol]) $lag_id_spillere[$lid][(int)$rekke[$kol]] = true;
            }
        }

        $hjemme_ids      = array_keys($lag_id_spillere[1]);
        $borte_ids       = array_keys($lag_id_spillere[2]);
        $spillere_hjemme = array_values(array_filter($spillerliste, fn($s) => in_array((int)$s['id'], $hjemme_ids)));
        $spillere_borte  = array_values(array_filter($spillerliste, fn($s) => in_array((int)$s['id'], $borte_ids)));

        if (isset($lag_navn_map[1])) $hjemme_navn = $lag_navn_map[1];
        if (isset($lag_navn_map[2])) $borte_navn  = $lag_navn_map[2];
        // $er_intern settes kun fra motstander-sjekken, ikke overstyr til false her
    }
}

// Generer deling_token hvis kamp mangler ett (eldre kamper)
if (!($kamp['deling_token'] ?? '')) {
    $deling_token = bin2hex(random_bytes(8));
    $pdo->prepare('UPDATE kampsekretariat_kamper SET deling_token = ? WHERE id = ?')
        ->execute([$deling_token, $kamp_id]);
    $kamp['deling_token'] = $deling_token;
}
$pub_url = url('kampsekretariat/live-pub') . '?t=' . urlencode($kamp['deling_token']);
$sb_url  = url('kampsekretariat/scoreboard') . '?t=' . urlencode($kamp['deling_token']);

$sidetittel = t('ks_tittel') . ' — ' . ($er_intern ? "$hjemme_navn vs $borte_navn" : $motstander);
require __DIR__ . '/../../../includes/header.php';
?>
<style>
/* Kampledelse live-visning */
.ks-live {
    max-width: 540px;
    margin: 0 auto;
    padding: var(--gap-m);
    display: flex;
    flex-direction: column;
    gap: var(--gap-m);
}
.ks-scoreboard {
    background: var(--farge-primaer, #1a5276);
    color: #fff;
    border-radius: var(--radius-m, 8px);
    padding: 1.5rem 1rem 1rem;
    text-align: center;
}
.ks-scoreboard__lag {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 1rem;
    margin-bottom: 0.5rem;
}
.ks-scoreboard__navn {
    font-size: 0.9rem;
    opacity: 0.85;
    flex: 1;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}
.ks-scoreboard__navn--borte { text-align: right; }
.ks-score {
    font-size: 3.5rem;
    font-weight: 700;
    letter-spacing: 0.05em;
    line-height: 1;
}
.ks-scoreboard__meta {
    font-size: 0.8rem;
    opacity: 0.7;
    margin-top: 0.5rem;
}
.ks-timer {
    font-size: 2rem;
    font-weight: 600;
    font-variant-numeric: tabular-nums;
    margin-top: 0.25rem;
    letter-spacing: 0.04em;
}
.ks-maal-knapper {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: var(--gap-s);
}
.ks-maal-knapp {
    padding: 1.2rem 0.5rem;
    font-size: 1.1rem;
    font-weight: 600;
    border: none;
    border-radius: var(--radius-m, 8px);
    cursor: pointer;
    touch-action: manipulation;
    transition: opacity 0.1s;
}
.ks-maal-knapp:active { opacity: 0.75; }
.ks-maal-knapp--hjemme { background: var(--farge-primaer, #1a5276); color: #fff; }
.ks-maal-knapp--borte  { background: var(--farge-primaer, #1a5276); color: #fff; }
.ks-kontroller {
    display: flex;
    gap: var(--gap-s);
    flex-wrap: wrap;
}
.ks-kontroller .knapp { flex: 1; min-width: 120px; justify-content: center; }
.ks-maal-liste { list-style: none; margin: 0; padding: 0; }
.ks-maal-liste li {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    padding: 0.4rem 0;
    border-bottom: 1px solid var(--gra-100);
    font-size: 0.9rem;
}
.ks-maal-liste li:last-child { border-bottom: none; }
.ks-maal-tid {
    font-variant-numeric: tabular-nums;
    color: var(--gra-500);
    min-width: 48px;
    font-size: 0.8rem;
}
.ks-maal-lag {
    font-weight: 600;
    min-width: 60px;
}
.ks-maal-lag--hjemme { color: var(--farge-primaer, #1a5276); }
.ks-maal-lag--borte  { color: var(--gra-700, #333); }

/* Wake Lock toggle */
.ks-wakelock-rad { display: flex; align-items: center; gap: 0.6rem; padding-top: 0.5rem; border-top: 1px solid var(--gra-100); margin-top: 0.25rem; font-size: 0.82rem; color: var(--gra-500); }
.ks-wakelock-toggle { position: relative; width: 40px; height: 22px; flex-shrink: 0; }
.ks-wakelock-toggle input { opacity: 0; width: 0; height: 0; position: absolute; }
.ks-wakelock-spor { position: absolute; cursor: pointer; inset: 0; background: #ccc; border-radius: 22px; transition: background 0.2s; }
.ks-wakelock-spor:before { content: ''; position: absolute; width: 16px; height: 16px; left: 3px; bottom: 3px; background: #fff; border-radius: 50%; transition: transform 0.2s; }
.ks-wakelock-toggle input:checked + .ks-wakelock-spor { background: #2ecc71; }
.ks-wakelock-toggle input:checked + .ks-wakelock-spor:before { transform: translateX(18px); }

/* Mål-modal */
dialog.ks-modal {
    border: none;
    border-radius: var(--radius-m, 8px);
    padding: 1.5rem;
    max-width: 420px;
    width: 90vw;
    box-shadow: 0 8px 32px rgba(0,0,0,0.25);
    margin: auto;
}
dialog.ks-modal::backdrop { background: rgba(0,0,0,0.5); }
dialog.ks-modal h2 { margin: 0 0 1rem; font-size: 1.1rem; }
.ks-spiller-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(100px, 1fr));
    gap: 0.5rem;
    max-height: 50vh;
    overflow-y: auto;
    margin-bottom: 1rem;
}
.ks-spiller-btn {
    padding: 0.6rem 0.4rem;
    text-align: center;
    border: 2px solid var(--gra-200);
    border-radius: var(--radius-s, 4px);
    cursor: pointer;
    background: none;
    font-size: 0.85rem;
    touch-action: manipulation;
    transition: border-color 0.1s, background 0.1s;
}
.ks-spiller-btn:hover, .ks-spiller-btn.valgt {
    border-color: var(--farge-primaer, #1a5276);
    background: var(--farge-primaer, #1a5276);
    color: #fff;
}
.ks-spiller-btn .ks-nr {
    display: block;
    font-size: 1.1rem;
    font-weight: 700;
    line-height: 1.2;
}
@media (orientation: landscape) and (max-width: 900px) {
    .ks-live { padding: 0.5rem; gap: 0.5rem; }
    .ks-score { font-size: 2.5rem; }
    .ks-timer { font-size: 1.5rem; }
    .ks-maal-knapp { padding: 0.9rem 0.5rem; font-size: 1rem; }
}
</style>

<div class="side-innhold">
    <div class="ks-live">

        <!-- Scoretavle -->
        <div class="ks-scoreboard">
            <div style="text-align:center;margin-bottom:0.25rem">
                <span class="ks-score" id="ks-score"><?= $maal_hjemme ?> – <?= $maal_borte ?></span>
            </div>
            <div style="display:flex;flex-direction:column;align-items:center;gap:0.4rem;margin-top:0.25rem">
                <div class="ks-timer" id="ks-timer">00:00</div>
                <?php if (!$er_avsluttet): ?>
                <button id="klokke-toggle" onclick="toggleNedtelling()"
                        style="font-size:0.85rem;background:rgba(255,255,255,0.2);border:1px solid rgba(255,255,255,0.4);color:#fff;border-radius:5px;padding:0.35rem 1.2rem;cursor:pointer;touch-action:manipulation">
                    Tell opp
                </button>
                <?php endif; ?>
            </div>
            <div class="ks-scoreboard__meta" id="ks-meta">
                <?php if ($periode_nr > 0): ?>
                    <?= t('ks_periode') ?> <?= $periode_nr ?> / <?= (int)$kamp['periode_ant'] ?>
                    <?php if ($er_avsluttet): ?> — <?= h(t('ks_avsluttet')) ?><?php endif; ?>
                <?php else: ?>
                    Klar til start
                <?php endif; ?>
            </div>
        </div>

        <?php if (!$er_avsluttet && har_rolle(2)): ?>
        <!-- Mål-knapper -->
        <div class="ks-maal-knapper">
            <button class="ks-maal-knapp ks-maal-knapp--hjemme"
                    onclick="aapneMaalModal('hjemme')" id="knapp-maal-hjemme">
                <?= h(t('ks_maal_hjemme')) ?>
            </button>
            <button class="ks-maal-knapp ks-maal-knapp--borte"
                    onclick="<?= $er_intern ? "aapneMaalModal('borte')" : 'registrerMaalBorte()' ?>"
                    id="knapp-maal-borte">
                <?= h(t('ks_maal_borte')) ?>
            </button>
        </div>

        <!-- Periode-/kampkontroller -->
        <div class="ks-kontroller">
            <?php if (!$periode_aktiv && $periode_nr < (int)$kamp['periode_ant'] && $kamp['status'] !== 'avsluttet'): ?>
                <button class="knapp knapp--primaer" onclick="startPeriode()">
                    <?= h(t('ks_start_periode')) ?> <?= $periode_nr + 1 ?>
                </button>
            <?php elseif ($periode_aktiv): ?>
                <button class="knapp knapp--sekunder" id="knapp-avslutt-periode"
                        onclick="avsluttPeriode()">
                    <?= h(t('ks_avslutt_periode')) ?> <?= $periode_nr ?>
                </button>
            <?php endif; ?>

            <?php if ($periode_nr >= (int)$kamp['periode_ant'] && !$periode_aktiv && $kamp['status'] !== 'avsluttet'): ?>
                <button class="knapp knapp--fare" onclick="avsluttKamp()">
                    <?= h(t('ks_avslutt_kamp')) ?>
                </button>
            <?php endif; ?>

            <a href="<?= url('kampsekretariat') ?>" class="knapp knapp--sekunder">← Liste</a>
            <?php if ($alle_maal): ?>
            <?php $siste_maal = end($alle_maal); ?>
            <button class="knapp knapp--sekunder" onclick="slettMaal(<?= $siste_maal['id'] ?>, true)" title="Fjern siste mål">↩ Angre mål</button>
            <?php endif; ?>
        </div>
        <?php else: ?>
        <div class="ks-kontroller">
            <a href="<?= url('kampsekretariat') ?>" class="knapp knapp--sekunder">← Liste</a>
        </div>
        <?php endif; ?>

        <!-- Delingslenker -->
        <?php if (har_rolle(2)): ?>
        <div class="kort kort--kompakt" style="font-size:0.85rem">
            <div class="kort__tittel" style="margin-bottom:0.5rem">Del kamp</div>
            <div style="display:flex;flex-direction:column;gap:0.35rem">
                <div>
                    <div style="color:var(--gra-500);font-size:0.8rem;margin-bottom:0.1rem">Live-oppdatering</div>
                    <div style="color:var(--gra-400);font-size:0.72rem;margin-bottom:0.2rem">Enkel mobilvisning med mållogg — deles med tilskuere, lastes på nytt hvert 20. sekund</div>
                    <a href="<?= h($pub_url) ?>" target="_blank" style="font-family:var(--font-mono,monospace);font-size:0.78rem;word-break:break-all"><?= h($pub_url) ?></a>
                </div>
                <div>
                    <div style="color:var(--gra-500);font-size:0.8rem;margin-bottom:0.1rem">Resultavtavle</div>
                    <div style="color:var(--gra-400);font-size:0.72rem;margin-bottom:0.2rem">Stor skjerm til rink eller vegg — JavaScript-polling hvert 5. sekund, ingen sidereload</div>
                    <a href="<?= h($sb_url) ?>" target="_blank" style="font-family:var(--font-mono,monospace);font-size:0.78rem;word-break:break-all"><?= h($sb_url) ?></a>
                </div>
            </div>
            <div class="ks-wakelock-rad" id="ks-wakelock-rad">
                <label class="ks-wakelock-toggle">
                    <input type="checkbox" id="ks-wakelock-cb">
                    <span class="ks-wakelock-spor"></span>
                </label>
                <span>Behold skjermen på under kampen</span>
            </div>
        </div>
        <?php endif; ?>

        <!-- Mållogg -->
        <?php if ($alle_maal): ?>
        <div class="kort">
            <div class="kort__tittel">Mållogg</div>
            <ul class="ks-maal-liste" id="ks-maal-liste">
                <?php foreach ($alle_maal as $m): ?>
                <?php
                $min = intdiv((int)$m['tid_sek'], 60);
                $sek = (int)$m['tid_sek'] % 60;
                $tid_str = str_pad((string)$min, 2, '0', STR_PAD_LEFT) . ':' . str_pad((string)$sek, 2, '0', STR_PAD_LEFT);
                ?>
                <li id="maal-<?= $m['id'] ?>">
                    <span class="ks-maal-tid">P<?= (int)$m['periode'] ?> <?= h($tid_str) ?></span>
                    <span class="ks-maal-lag ks-maal-lag--<?= h($m['lag']) ?>">
                        <?= $m['lag'] === 'hjemme' ? 'Hjemme' : 'Borte' ?>
                    </span>
                    <span style="flex:1">
                        <?php if ($m['scorer_id']): ?>
                            <?= h($m['scorer_navn'] ?? 'Ukjent') ?>
                            <?php if ($m['assist1_id']): ?>
                                <span style="color:var(--gra-500);font-size:0.8rem">
                                    (<?= h($m['assist1_navn'] ?? '') ?><?= $m['assist2_id'] ? ', ' . h($m['assist2_navn'] ?? '') : '' ?>)
                                </span>
                            <?php endif; ?>
                        <?php endif; ?>
                    </span>
                    <?php if (!$er_avsluttet && har_rolle(2)): ?>
                    <div style="display:flex;gap:0.2rem">
                    <button onclick="redigerMaal(<?= $m['id'] ?>, <?= (int)($m['scorer_id'] ?? 0) ?>, <?= (int)($m['assist1_id'] ?? 0) ?>, <?= (int)($m['assist2_id'] ?? 0) ?>, '<?= h($m['lag']) ?>', <?= (int)$m['tid_sek'] ?>)"
                            class="knapp knapp--sekunder knapp--liten"
                            title="Rediger mål">✎</button>
                    <button onclick="slettMaal(<?= $m['id'] ?>)"
                            class="knapp knapp--fare knapp--liten"
                            title="<?= h(t('ks_slett_maal')) ?>">✕</button>
                    </div>
                    <?php endif; ?>
                </li>
                <?php endforeach; ?>
            </ul>
        </div>
        <?php endif; ?>

    </div>
</div>

<!-- Mål-modal (hjemme) -->
<dialog class="ks-modal" id="maal-modal">
    <h2 id="modal-tittel"><?= h(t('ks_maal_hjemme')) ?></h2>
    <div id="modal-tid-rad" style="display:none;margin-bottom:1rem">
        <label style="font-size:0.85rem;color:var(--gra-500);display:block;margin-bottom:0.3rem">Tidspunkt (min:sek)</label>
        <input type="text" id="modal-tid-input" placeholder="00:00" maxlength="5"
               style="width:80px;font-family:var(--font-mono,monospace);font-size:1rem;padding:0.3rem 0.5rem;border:1px solid var(--gra-300);border-radius:4px">
    </div>
    <div id="modal-steg-scorer">
        <p style="font-size:0.85rem;color:var(--gra-500);margin-bottom:0.5rem"><?= h(t('ks_scorer')) ?></p>
        <div class="ks-spiller-grid" id="scorer-grid"></div>
        <button class="knapp knapp--sekunder" onclick="velgScorer(null)" style="width:100%;margin-bottom:0.75rem">
            Ukjent scorer
        </button>
        <button class="knapp knapp--sekunder" style="width:100%" onclick="lukkModal()">
            <?= h(t('avbryt')) ?>
        </button>
    </div>
    <div id="modal-steg-assist" style="display:none">
        <p style="font-size:0.85rem;color:var(--gra-500);margin-bottom:0.5rem"><?= h(t('ks_assist1')) ?></p>
        <div class="ks-spiller-grid" id="assist1-grid"></div>
        <button class="knapp knapp--sekunder" onclick="velgAssist1(null)" style="width:100%;margin-bottom:0.75rem">
            <?= h(t('ks_ingen_assist')) ?>
        </button>
        <button class="knapp knapp--sekunder" style="width:100%" onclick="tilbakeScorer()">
            ← <?= h(t('tilbake')) ?>
        </button>
    </div>
    <div id="modal-steg-assist2" style="display:none">
        <p style="font-size:0.85rem;color:var(--gra-500);margin-bottom:0.5rem"><?= h(t('ks_assist2')) ?></p>
        <div class="ks-spiller-grid" id="assist2-grid"></div>
        <button class="knapp knapp--sekunder" onclick="bekreftMaal(null)" style="width:100%;margin-bottom:0.75rem">
            <?= h(t('ks_ingen_assist')) ?>
        </button>
        <button class="knapp knapp--sekunder" style="width:100%" onclick="tilbakeAssist1()">
            ← <?= h(t('tilbake')) ?>
        </button>
    </div>
</dialog>

<script>
const KAMP_ID     = <?= (int)$kamp_id ?>;
const KS_URL      = <?= json_encode(url('api/ks-live')) ?>;
const CSRF        = <?= json_encode(csrf_generer()) ?>;
const PERIODE_ANT = <?= (int)$kamp['periode_ant'] ?>;
const PERIODE_MIN = <?= (int)$kamp['periode_min'] ?>;
const ER_AKTIV    = <?= $periode_aktiv ? 'true' : 'false' ?>;
const ER_INTERN     = <?= $er_intern ? 'true' : 'false' ?>;
const TITTEL_HJEMME = <?= json_encode(t('ks_maal_hjemme')) ?>;
const TITTEL_BORTE  = <?= json_encode(t('ks_maal_borte')) ?>;

// Spillerlister
<?php
$mapSp = fn($sp) => [
    'id'   => (int)$sp['id'],
    'navn' => $sp['visningsnavn'] ?: ($sp['fornavn'] . ' ' . $sp['etternavn']),
    'nr'   => $sp['draktnummer'] ? '#' . $sp['draktnummer'] : '',
];
?>
const SPILLERE        = <?= json_encode(array_values(array_map($mapSp, $spillerliste))) ?>;
const SPILLERE_HJEMME = <?= json_encode(array_values(array_map($mapSp, $spillere_hjemme))) ?>;
const SPILLERE_BORTE  = <?= json_encode(array_values(array_map($mapSp, $spillere_borte))) ?>;

// ─── Timer ───────────────────────────────────────────────────
let timerInterval = null;
let startMs       = <?= $start_tid_ms ?>;
let timerAktiv    = ER_AKTIV;
let forloeptSek   = <?= $forloept_sek ?>;
let nedtelling    = localStorage.getItem('ks_nedtelling') === '1';

function formatTid(sek) {
    const m = Math.floor(sek / 60);
    const s = sek % 60;
    return String(m).padStart(2, '0') + ':' + String(s).padStart(2, '0');
}

function visTid() {
    const vis = nedtelling
        ? formatTid(Math.max(0, PERIODE_MIN * 60 - forloeptSek))
        : formatTid(forloeptSek);
    document.getElementById('ks-timer').textContent = vis;
    const btn = document.getElementById('klokke-toggle');
    if (btn) btn.textContent = nedtelling ? 'Tell ned' : 'Tell opp';
}

function toggleNedtelling() {
    nedtelling = !nedtelling;
    localStorage.setItem('ks_nedtelling', nedtelling ? '1' : '0');
    visTid();
}

function startTimer() {
    if (timerInterval) return;
    timerInterval = setInterval(() => {
        forloeptSek = Math.floor((Date.now() - startMs) / 1000);
        visTid();
    }, 500);
}

function stoppTimer() {
    clearInterval(timerInterval);
    timerInterval = null;
}

visTid();
if (timerAktiv) startTimer();

// ─── Wake Lock ───────────────────────────────────────────────
(function () {
    const rad = document.getElementById('ks-wakelock-rad');
    if (!rad || !('wakeLock' in navigator)) { if (rad) rad.style.display = 'none'; return; }
    const cb = document.getElementById('ks-wakelock-cb');
    let wakeLock = null;
    async function aktiverWakeLock() {
        try { wakeLock = await navigator.wakeLock.request('screen'); } catch (_) {}
    }
    function deaktiverWakeLock() {
        if (wakeLock) { wakeLock.release(); wakeLock = null; }
    }
    cb.addEventListener('change', () => {
        if (cb.checked) { aktiverWakeLock(); localStorage.setItem('hockey_wakelock', '1'); }
        else { deaktiverWakeLock(); localStorage.removeItem('hockey_wakelock'); }
    });
    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'visible' && cb.checked) aktiverWakeLock();
    });
    if (localStorage.getItem('hockey_wakelock') === '1') { cb.checked = true; aktiverWakeLock(); }
})();

// ─── API-kall ───────────────────────────────────────────────
async function ksPost(data) {
    const res = await fetch(KS_URL, {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: new URLSearchParams({ ...data, kamp_id: KAMP_ID, csrf_token: CSRF }),
    });
    return res.json();
}

// ─── Periode-håndtering ─────────────────────────────────────
async function startPeriode() {
    const json = await ksPost({ handling: 'periode_start' });
    if (json.ok) location.reload();
}

async function avsluttPeriode() {
    if (!confirm('Avslutte perioden?')) return;
    const json = await ksPost({ handling: 'periode_slutt' });
    if (json.ok) location.reload();
}

async function avsluttKamp() {
    if (!confirm('Avslutte kampen?')) return;
    const json = await ksPost({ handling: 'kamp_slutt' });
    if (json.ok) location.reload();
}

// ─── Mål-modal ──────────────────────────────────────────────
let valgtScorer     = null;
let valgtAssist1    = null;
let aktivtLag       = null;
let aktivSpillere   = SPILLERE;
let redigerMaalId   = null;
let redigerTidSek   = 0;
let preValgtAssist2 = null;

function spillerlisteForLag(lag) {
    if (!ER_INTERN) return SPILLERE;
    return lag === 'hjemme'
        ? (SPILLERE_HJEMME.length ? SPILLERE_HJEMME : SPILLERE)
        : (SPILLERE_BORTE.length  ? SPILLERE_BORTE  : SPILLERE);
}

function byggSpillerGrid(containerId, spillere, klikk, unntatt = [], preValgt = null) {
    const container = document.getElementById(containerId);
    container.innerHTML = '';
    spillere.forEach(sp => {
        if (unntatt.includes(sp.id)) return;
        const btn = document.createElement('button');
        btn.className = 'ks-spiller-btn' + (preValgt && sp.id === preValgt ? ' valgt' : '');
        btn.type = 'button';
        btn.innerHTML = sp.nr ? `<span class="ks-nr">${sp.nr}</span>${sp.navn}` : sp.navn;
        btn.onclick = () => klikk(sp.id);
        container.appendChild(btn);
    });
}

function aapneMaalModal(lag) {
    redigerMaalId   = null;
    redigerTidSek   = 0;
    preValgtAssist2 = null;
    aktivtLag       = lag;
    valgtScorer     = null;
    valgtAssist1    = null;
    aktivSpillere   = spillerlisteForLag(lag);
    document.getElementById('modal-tittel').textContent = lag === 'hjemme' ? TITTEL_HJEMME : TITTEL_BORTE;
    document.getElementById('modal-tid-rad').style.display = 'none';
    document.getElementById('modal-steg-scorer').style.display = '';
    document.getElementById('modal-steg-assist').style.display = 'none';
    document.getElementById('modal-steg-assist2').style.display = 'none';
    byggSpillerGrid('scorer-grid', aktivSpillere, velgScorer);
    document.getElementById('maal-modal').showModal();
}

function redigerMaal(maalId, scorerId, assist1Id, assist2Id, lag, tidSek) {
    redigerMaalId   = maalId;
    redigerTidSek   = tidSek || 0;
    aktivtLag       = lag;
    valgtScorer     = scorerId  || null;
    valgtAssist1    = assist1Id || null;
    preValgtAssist2 = assist2Id || null;
    aktivSpillere   = spillerlisteForLag(lag);
    document.getElementById('modal-tittel').textContent = 'Rediger mål';
    const tidInput = document.getElementById('modal-tid-input');
    const m = Math.floor(redigerTidSek / 60), s = redigerTidSek % 60;
    tidInput.value = String(m).padStart(2, '0') + ':' + String(s).padStart(2, '0');
    document.getElementById('modal-tid-rad').style.display = '';
    document.getElementById('modal-steg-scorer').style.display = '';
    document.getElementById('modal-steg-assist').style.display = 'none';
    document.getElementById('modal-steg-assist2').style.display = 'none';
    byggSpillerGrid('scorer-grid', aktivSpillere, velgScorer, [], valgtScorer);
    document.getElementById('maal-modal').showModal();
}

function getTidSekFraInput() {
    const val = document.getElementById('modal-tid-input').value.trim();
    const parts = val.split(':');
    if (parts.length === 2) {
        const m = parseInt(parts[0], 10), s = parseInt(parts[1], 10);
        if (!isNaN(m) && !isNaN(s)) return m * 60 + s;
    }
    return redigerTidSek;
}

function lukkModal() {
    document.getElementById('maal-modal').close();
}

function velgScorer(id) {
    valgtScorer = id;
    document.getElementById('modal-steg-scorer').style.display = 'none';
    document.getElementById('modal-steg-assist').style.display = '';
    byggSpillerGrid('assist1-grid', aktivSpillere, velgAssist1, id ? [id] : [], valgtAssist1);
}

function tilbakeScorer() {
    valgtScorer = null;
    document.getElementById('modal-steg-assist').style.display = 'none';
    document.getElementById('modal-steg-scorer').style.display = '';
    byggSpillerGrid('scorer-grid', aktivSpillere, velgScorer);
}

function velgAssist1(id) {
    valgtAssist1 = id;
    if (!id) { bekreftMaal(null); return; }
    document.getElementById('modal-steg-assist').style.display = 'none';
    document.getElementById('modal-steg-assist2').style.display = '';
    byggSpillerGrid('assist2-grid', aktivSpillere, bekreftMaal, [valgtScorer, id].filter(Boolean), preValgtAssist2);
}

function tilbakeAssist1() {
    valgtAssist1 = null;
    document.getElementById('modal-steg-assist2').style.display = 'none';
    document.getElementById('modal-steg-assist').style.display = '';
}

async function bekreftMaal(assist2Id) {
    lukkModal();
    const data = redigerMaalId
        ? { handling: 'maal_rediger', maal_id: redigerMaalId,
            scorer_id: valgtScorer ?? '', assist1_id: valgtAssist1 ?? '', assist2_id: assist2Id ?? '',
            tid_sek: getTidSekFraInput() }
        : { handling: 'maal', lag: aktivtLag,
            scorer_id: valgtScorer ?? '', assist1_id: valgtAssist1 ?? '', assist2_id: assist2Id ?? '',
            tid_sek: Math.max(0, forloeptSek) };
    const json = await ksPost(data);
    if (json.ok) {
        if (navigator.vibrate) navigator.vibrate(150);
        location.reload();
    } else {
        alert('Feil ved lagring av mål.');
    }
}

async function registrerMaalBorte() {
    const json = await ksPost({
        handling: 'maal',
        lag:      'borte',
        tid_sek:  Math.max(0, forloeptSek),
    });
    if (json.ok) location.reload();
    else alert('Feil ved lagring av mål.');
}

async function slettMaal(maalId, stille = false) {
    if (!stille && !confirm('Fjerne dette målet?')) return;
    const json = await ksPost({ handling: 'maal_slett', maal_id: maalId });
    if (json.ok) location.reload();
}
</script>
<?php require __DIR__ . '/../../../includes/footer.php'; ?>
