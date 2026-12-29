<?php
declare(strict_types=1);
// Offentlig live-visning – ingen innlogging kreves. Autentisering via deling_token.

$pdo    = db();
$lag_id = aktiv_lag_id();
$token  = trim($_GET['t'] ?? '');

function pub_ugyldig(): never {
    http_response_code(404);
    die('<!DOCTYPE html><html lang="nb"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Ikke funnet</title><style>body{font-family:system-ui,sans-serif;text-align:center;padding:3rem;color:#555}</style></head><body><p>Lenken er ugyldig eller utløpt.</p></body></html>');
}

if (!$token) pub_ugyldig();

$s = $pdo->prepare('SELECT * FROM kampsekretariat_kamper WHERE deling_token = ? AND lag_id = ?');
$s->execute([$token, $lag_id]);
$kamp = $s->fetch();
if (!$kamp) pub_ugyldig();

$kamp_id = (int)$kamp['id'];

$api_url = rtrim(APP_URL, '/') . '/api/ks-pub-global?t=' . urlencode($token);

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
$alle_maal   = $maal_stmt->fetchAll();
$maal_hjemme = count(array_filter($alle_maal, fn($m) => $m['lag'] === 'hjemme'));
$maal_borte  = count(array_filter($alle_maal, fn($m) => $m['lag'] === 'borte'));

$per_stmt = $pdo->prepare('SELECT * FROM kampsekretariat_perioder WHERE kamp_id = ? ORDER BY periode DESC LIMIT 1');
$per_stmt->execute([$kamp_id]);
$aktiv_periode     = $per_stmt->fetch();
$periode_nr        = (int)($aktiv_periode['periode'] ?? 0);
$periode_startet   = $aktiv_periode['startet'] ?? null;
$periode_avsluttet = $aktiv_periode['avsluttet'] ?? null;
$periode_aktiv     = $periode_startet && !$periode_avsluttet;
$er_avsluttet      = $kamp['status'] === 'avsluttet';

$server_tid_ms = (int)(microtime(true) * 1000);
$start_tid_ms  = $periode_aktiv ? (int)(strtotime($periode_startet) * 1000) : 0;
$forloept_sek  = $periode_aktiv ? max(0, (int)(($server_tid_ms - $start_tid_ms) / 1000)) : 0;

// Elapsed time for penalty expiry (corrected for finished/paused games)
if ($er_avsluttet) {
    $forloept_sek_utv = 99999;
} elseif (!$periode_aktiv && $periode_avsluttet && $periode_startet) {
    $forloept_sek_utv = max(0, (int)(strtotime($periode_avsluttet) - strtotime($periode_startet)));
} else {
    $forloept_sek_utv = $forloept_sek;
}

$lag_obj       = aktiv_lag();
$lag_navn      = $lag_obj['navn'] ?? innstilling('sitenavn', 'Hjemmelaget');
$motstander    = $kamp['motstander'] ?: 'Intern';
$hjemme_navn   = $kamp['hjemme'] ? $lag_navn : $motstander;
$borte_navn    = $kamp['hjemme'] ? $motstander : $lag_navn;
$farge_primaer = innstilling('farge_primaer', '#1a5276');
$dato_vis      = $kamp['dato'] ? date('d.m.Y', strtotime($kamp['dato'])) : '';

$er_intern = empty($kamp['motstander']) || $kamp['motstander'] === 'Intern';
if ($er_intern) {
    $hjemme_navn = innstilling('lag_a_navn', 'Lag A');
    $borte_navn  = innstilling('lag_b_navn', 'Lag B');
    if ($kamp['trening_id']) {
        $rr = $pdo->prepare('SELECT lag_id, lag_navn FROM rekker WHERE trening_id = ? AND lag_navn IS NOT NULL AND lag_navn != "" GROUP BY lag_id');
        $rr->execute([$kamp['trening_id']]);
        foreach ($rr->fetchAll() as $r) {
            if ((int)$r['lag_id'] === 1) $hjemme_navn = $r['lag_navn'];
            if ((int)$r['lag_id'] === 2) $borte_navn  = $r['lag_navn'];
        }
    }
}

// Utvisninger
$alle_utvisninger = [];
try {
    $utv_stmt = $pdo->prepare(
        "SELECT u.*, s.visningsnavn AS spiller_navn
         FROM kampsekretariat_utvisninger u
         LEFT JOIN spillere s ON s.id = u.spiller_id
         WHERE u.kamp_id = ?
         ORDER BY u.periode, u.tid_sek, u.id"
    );
    $utv_stmt->execute([$kamp_id]);
    $alle_utvisninger = $utv_stmt->fetchAll();
} catch (\Exception $e) {}

// Merge og sorter kamphendelser (mål + utvisninger) etter periode/tid
$hendelser = [];
foreach ($alle_maal as $m) {
    $hendelser[] = [
        'type'    => 'maal',
        'lag'     => $m['lag'],
        'periode' => (int)$m['periode'],
        'tid_sek' => (int)$m['tid_sek'],
        'scorer'  => trim($m['scorer_navn'] ?? ''),
        'assist1' => $m['assist1_navn'] ?? '',
        'assist2' => $m['assist2_navn'] ?? '',
    ];
}
foreach ($alle_utvisninger as $u) {
    $opphevet_u = !empty($u['opphevet']);
    $rem    = $opphevet_u || $u['varighet_type'] === 'match' ? null
            : ((int)$u['varighet_min'] * 60 - max(0, $forloept_sek_utv - (int)$u['tid_sek']));
    $ferdig = $opphevet_u || ($rem !== null && $rem <= 0);
    $hendelser[] = [
        'type'          => 'utv',
        'lag'           => $u['lag'],
        'periode'       => (int)$u['periode'],
        'tid_sek'       => (int)$u['tid_sek'],
        'spiller_navn'  => $u['spiller_navn'] ?? '',
        'varighet_type' => $u['varighet_type'],
        'varighet_min'  => (int)$u['varighet_min'],
        'grunn'         => $u['grunn'] ?? '',
        'ferdig'        => $ferdig,
        'opphevet'      => $opphevet_u,
    ];
}
usort($hendelser, fn($a, $b) => $a['periode'] <=> $b['periode'] ?: $a['tid_sek'] <=> $b['tid_sek'] ?: ($a['type'] === 'maal' ? -1 : 1));

function fmt_sek_pub(int $sek): string {
    return str_pad((string)intdiv($sek, 60), 2, '0', STR_PAD_LEFT) . ':' . str_pad((string)($sek % 60), 2, '0', STR_PAD_LEFT);
}

function utv_etikett_pub2(string $type, int $min): string {
    return match($type) {
        'match'      => 'Match',
        'dobbel_3_9' => '3+9',
        'tilpasss'   => $min . ' min',
        default      => $type . ' min',
    };
}
?>
<!DOCTYPE html>
<html lang="nb">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Live: <?= h("$hjemme_navn – $borte_navn") ?></title>
    <style>
    * { box-sizing: border-box; margin: 0; padding: 0; }
    body { font-family: system-ui, -apple-system, sans-serif; background: #f0f2f5; color: #222; min-height: 100vh; }
    .pub-topp {
        background: <?= h($farge_primaer) ?>;
        color: #fff;
        padding: 1.25rem 1rem 1.5rem;
        text-align: center;
    }
    .pub-topp__meta { font-size: 0.8rem; opacity: 0.75; margin-bottom: 0.6rem; }
    .pub-lag-rad { display: flex; justify-content: space-between; align-items: center; margin-bottom: 0.5rem; font-size: 0.85rem; opacity: 0.85; }
    .pub-score { font-size: 4.5rem; font-weight: 800; letter-spacing: 0.04em; line-height: 1; font-variant-numeric: tabular-nums; }
    .pub-timer { font-size: 1.6rem; font-weight: 600; font-variant-numeric: tabular-nums; margin-top: 0.5rem; }
    .pub-periode { font-size: 0.8rem; opacity: 0.65; margin-top: 0.25rem; }
    .pub-live {
        display: inline-block; background: #e74c3c; color: #fff;
        font-size: 0.6rem; font-weight: 700; letter-spacing: 0.1em;
        padding: 0.1rem 0.4rem; border-radius: 3px; margin-left: 0.4rem; vertical-align: middle;
    }
    .pub-innhold { max-width: 540px; margin: 0 auto; padding: 1rem; }
    .pub-kort { background: #fff; border-radius: 10px; padding: 1rem; margin-bottom: 1rem; box-shadow: 0 1px 4px rgba(0,0,0,0.08); }
    .pub-kort__tittel { font-weight: 700; margin-bottom: 0.75rem; color: #333; font-size: 0.95rem; border-bottom: 1px solid #eee; padding-bottom: 0.5rem; }
    .pub-auto { font-size: 0.72rem; color: #bbb; text-align: center; padding: 0.75rem; }
    .pub-scoreboard-link { display: block; text-align: center; margin-top: 0.5rem; font-size: 0.8rem; color: #888; text-decoration: none; }
    .pub-scoreboard-link:hover { color: #555; }
    .pub-tom { color: #bbb; font-size: 0.9rem; }
    .wakelock-rad { display: flex; align-items: center; justify-content: center; gap: 0.6rem; padding: 0.5rem 0; font-size: 0.82rem; color: #888; }
    .wakelock-toggle { position: relative; width: 40px; height: 22px; flex-shrink: 0; }
    .wakelock-toggle input { opacity: 0; width: 0; height: 0; position: absolute; }
    .wakelock-spor { position: absolute; cursor: pointer; inset: 0; background: #ccc; border-radius: 22px; transition: background 0.2s; }
    .wakelock-spor:before { content: ''; position: absolute; width: 16px; height: 16px; left: 3px; bottom: 3px; background: #fff; border-radius: 50%; transition: transform 0.2s; }
    .wakelock-toggle input:checked + .wakelock-spor { background: #2ecc71; }
    .wakelock-toggle input:checked + .wakelock-spor:before { transform: translateX(18px); }
    .pub-fs-knapp { position: fixed; bottom: 0.75rem; right: 0.75rem; background: rgba(0,0,0,0.12); border: 1px solid rgba(0,0,0,0.15); color: #666; padding: 0.35rem 0.65rem; border-radius: 5px; font-size: 0.75rem; cursor: pointer; touch-action: manipulation; }
    .pub-fs-knapp:hover { background: rgba(0,0,0,0.2); color: #333; }
    /* Kamphendelser */
    .pub-periode-deler {
        font-size: 0.72rem; font-weight: 700; color: #aaa; letter-spacing: 0.06em;
        text-transform: uppercase; padding: 0.4rem 0 0.2rem; margin-top: 0.3rem;
        border-top: 1px solid #f0f0f0;
    }
    .pub-periode-deler:first-child { border-top: none; margin-top: 0; padding-top: 0; }
    .pub-hendelse {
        display: flex; align-items: baseline; gap: 0.5rem;
        padding: 0.35rem 0; border-bottom: 1px solid #f5f5f5; font-size: 0.88rem;
    }
    .pub-hendelse:last-child { border-bottom: none; }
    .pub-h-tid { color: #bbb; font-size: 0.75rem; font-variant-numeric: tabular-nums; min-width: 38px; flex-shrink: 0; }
    .pub-h-lag { font-size: 0.72rem; font-weight: 700; min-width: 54px; flex-shrink: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; max-width: 80px; }
    .pub-h-lag--hjemme { color: #e74c3c; }
    .pub-h-lag--borte  { color: #555; }
    .pub-h-info { flex: 1; min-width: 0; line-height: 1.35; }
    .pub-h-assist { color: #aaa; font-size: 0.82em; }
    .pub-h-straf { color: #d97706; font-size: 0.82em; font-weight: 600; margin-left: 0.3em; }
    .pub-hendelse--utv-ferdig { opacity: 0.4; }
    </style>
</head>
<body>
<div class="pub-topp">
    <div class="pub-lag-rad">
        <span><?= h($hjemme_navn) ?></span>
        <span><?= h($borte_navn) ?></span>
    </div>
    <div class="pub-score" id="pub-score"><?= $maal_hjemme ?> – <?= $maal_borte ?></div>
    <div class="pub-timer" id="pub-timer">00:00</div>
    <div class="pub-periode" id="pub-periode">
        <?php if ($er_avsluttet): ?>
            Kampen er ferdig
        <?php elseif ($periode_nr > 0): ?>
            Periode <?= $periode_nr ?> av <?= (int)$kamp['periode_ant'] ?>
            <?php if (!$periode_aktiv): ?> — Pause<?php endif; ?>
            <?php if (!$er_avsluttet): ?><span class="pub-live">LIVE</span><?php endif; ?>
        <?php else: ?>
            Kampen er ikke startet ennå
        <?php endif; ?>
    </div>
    <div class="pub-topp__meta" style="margin-top:0.5rem;margin-bottom:0">
        <?= h($dato_vis) ?><?= $kamp['starttid'] ? ' kl. ' . h(substr($kamp['starttid'], 0, 5)) : '' ?>
    </div>
</div>

<div class="pub-innhold">
    <div class="pub-kort">
        <div class="pub-kort__tittel">Kamphendelser</div>
        <div id="pub-hendelser">
        <?php if (empty($hendelser)): ?>
            <div class="pub-tom">Ingen hendelser ennå</div>
        <?php else: ?>
            <?php $siste_periode = 0; foreach ($hendelser as $ev): ?>
                <?php if ($ev['periode'] !== $siste_periode): $siste_periode = $ev['periode']; ?>
                    <div class="pub-periode-deler">Periode <?= $siste_periode ?></div>
                <?php endif; ?>
                <?php if ($ev['type'] === 'maal'): ?>
                    <div class="pub-hendelse">
                        <span class="pub-h-tid"><?= h(fmt_sek_pub($ev['tid_sek'])) ?></span>
                        <span class="pub-h-lag pub-h-lag--<?= $ev['lag'] === 'hjemme' ? 'hjemme' : 'borte' ?>">
                            <?= $ev['lag'] === 'hjemme' ? h($hjemme_navn) : h($borte_navn) ?>
                        </span>
                        <span class="pub-h-info">
                            <span class="pub-h-straf">Skåring</span><?= $ev['scorer'] ? ' ' . h($ev['scorer']) : '' ?>
                            <?php if ($ev['assist1']): ?>
                                <span class="pub-h-assist">(<?= h($ev['assist1']) ?><?= $ev['assist2'] ? ', ' . h($ev['assist2']) : '' ?>)</span>
                            <?php endif; ?>
                        </span>
                    </div>
                <?php else: ?>
                    <div class="pub-hendelse<?= $ev['ferdig'] ? ' pub-hendelse--utv-ferdig' : '' ?>">
                        <span class="pub-h-tid"><?= h(fmt_sek_pub($ev['tid_sek'])) ?></span>
                        <span class="pub-h-lag pub-h-lag--<?= $ev['lag'] === 'hjemme' ? 'hjemme' : 'borte' ?>">
                            <?= $ev['lag'] === 'hjemme' ? h($hjemme_navn) : h($borte_navn) ?>
                        </span>
                        <span class="pub-h-info">
                            <?= $ev['spiller_navn'] ? h($ev['spiller_navn']) : 'Ukjent' ?>
                            <span class="pub-h-straf"><?= h(utv_etikett_pub2($ev['varighet_type'], $ev['varighet_min'])) ?></span>
                            <?php if ($ev['grunn']): ?><span class="pub-h-assist"><?= h($ev['grunn']) ?></span><?php endif; ?>
                            <?php if ($ev['opphevet']): ?><span class="pub-h-assist">Opphevet</span><?php endif; ?>
                        </span>
                    </div>
                <?php endif; ?>
            <?php endforeach; ?>
        <?php endif; ?>
        </div>
    </div>

    <a href="<?= h(rtrim(APP_URL, '/') . '/tavle?t=' . urlencode($token)) ?>" class="pub-scoreboard-link" target="_blank">
        ⛶ Åpne stor resultavtavle
    </a>

    <?php if (!$er_avsluttet): ?>
    <div class="wakelock-rad" id="wakelock-rad">
        <label class="wakelock-toggle">
            <input type="checkbox" id="wakelock-cb">
            <span class="wakelock-spor"></span>
        </label>
        <span>Behold skjermen på under kampen</span>
    </div>
    <p class="pub-auto">Oppdateres automatisk</p>
    <?php endif; ?>
</div>

<button class="pub-fs-knapp" onclick="toggleFs()">⛶ Fullskjerm</button>

<script>
const PERIODE_MIN     = <?= (int)$kamp['periode_min'] ?>;
const ER_AKTIV        = <?= $periode_aktiv ? 'true' : 'false' ?>;
const PUB_API         = <?= json_encode($api_url) ?>;
const PUB_HJEMME_NAVN = <?= json_encode($hjemme_navn) ?>;
const PUB_BORTE_NAVN  = <?= json_encode($borte_navn) ?>;
let startMs           = <?= $start_tid_ms ?>;
let forloeptSek       = <?= $forloept_sek ?>;
let timerInterval     = null;
let periodeAktiv      = ER_AKTIV;
let erAvsluttet       = <?= $er_avsluttet ? 'true' : 'false' ?>;

function fmt(sek) {
    const m = Math.floor(sek / 60), s = sek % 60;
    return String(m).padStart(2,'0') + ':' + String(s).padStart(2,'0');
}
function visTid() { document.getElementById('pub-timer').textContent = fmt(forloeptSek); }
function startTimer() {
    if (timerInterval) return;
    timerInterval = setInterval(() => { forloeptSek = Math.floor((Date.now() - startMs) / 1000); visTid(); }, 500);
}
function stoppTimer() { clearInterval(timerInterval); timerInterval = null; }

visTid();
if (ER_AKTIV) startTimer();

function esc(s) {
    return (s ?? '').toString().replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}

function utvEtikett(type, min) {
    if (type === 'match') return 'Match';
    if (type === 'dobbel_3_9') return '3+9';
    if (type === 'tilpasss') return min + ' min';
    return type + ' min';
}

function renderKamphendelser(maal, utvisninger) {
    const hendelser = [];
    maal.forEach(m => hendelser.push({
        type: 'maal', lag: m.lag, periode: m.periode, tid_sek: m.tid_sek,
        scorer: m.scorer, assist1: m.assist1, assist2: m.assist2,
    }));
    const elapsed = erAvsluttet ? 99999 : forloeptSek;
    utvisninger.forEach(u => {
        const rem    = (u.opphevet || u.varighet_type === 'match') ? null : (u.varighet_min * 60 - Math.max(0, elapsed - u.tid_sek));
        const ferdig = u.opphevet || (rem !== null && rem <= 0);
        hendelser.push({
            type: 'utv', lag: u.lag, periode: u.periode, tid_sek: u.tid_sek,
            spiller_navn: u.spiller_navn, varighet_type: u.varighet_type,
            varighet_min: u.varighet_min, grunn: u.grunn, ferdig, opphevet: u.opphevet,
        });
    });
    hendelser.sort((a, b) => (a.periode - b.periode) || (a.tid_sek - b.tid_sek) || (a.type === 'maal' ? -1 : 1));

    if (!hendelser.length) return '<div class="pub-tom">Ingen hendelser ennå</div>';

    let html = '';
    let gjeldendePeriode = 0;
    hendelser.forEach(ev => {
        if (ev.periode !== gjeldendePeriode) {
            gjeldendePeriode = ev.periode;
            html += `<div class="pub-periode-deler">Periode ${gjeldendePeriode}</div>`;
        }
        const lagKlass = ev.lag === 'hjemme' ? 'hjemme' : 'borte';
        const lagNavn  = ev.lag === 'hjemme' ? esc(PUB_HJEMME_NAVN) : esc(PUB_BORTE_NAVN);
        if (ev.type === 'maal') {
            let info = '<span class="pub-h-straf">Skåring</span>';
            if (ev.scorer) info += ' ' + esc(ev.scorer);
            if (ev.assist1) {
                info += ` <span class="pub-h-assist">(${esc(ev.assist1)}${ev.assist2 ? ', ' + esc(ev.assist2) : ''})</span>`;
            }
            html += `<div class="pub-hendelse">
                <span class="pub-h-tid">${fmt(ev.tid_sek)}</span>
                <span class="pub-h-lag pub-h-lag--${lagKlass}">${lagNavn}</span>
                <span class="pub-h-info">${info}</span>
            </div>`;
        } else {
            const etikett    = esc(utvEtikett(ev.varighet_type, ev.varighet_min));
            const grunn      = ev.grunn ? ` <span class="pub-h-assist">${esc(ev.grunn)}</span>` : '';
            const ferdigKlas = ev.ferdig ? ' pub-hendelse--utv-ferdig' : '';
            const opphevet   = ev.opphevet ? ` <span class="pub-h-assist">Opphevet</span>` : '';
            html += `<div class="pub-hendelse${ferdigKlas}">
                <span class="pub-h-tid">${fmt(ev.tid_sek)}</span>
                <span class="pub-h-lag pub-h-lag--${lagKlass}">${lagNavn}</span>
                <span class="pub-h-info">${esc(ev.spiller_navn || 'Ukjent')} <span class="pub-h-straf">${etikett}</span>${grunn}${opphevet}</span>
            </div>`;
        }
    });
    return html;
}

async function poll() {
    if (erAvsluttet) return;
    try {
        const r = await fetch(PUB_API);
        const d = await r.json();
        if (!d.ok) return;

        const scoreEl = document.getElementById('pub-score');
        if (scoreEl) scoreEl.textContent = d.maal_hjemme + ' – ' + d.maal_borte;

        if (d.periode_aktiv && !periodeAktiv) {
            const skew = Date.now() - d.server_tid_ms;
            startMs = d.start_tid_ms + skew;
            forloeptSek = Math.floor((Date.now() - startMs) / 1000);
            periodeAktiv = true;
            startTimer();
        } else if (!d.periode_aktiv && periodeAktiv) {
            stoppTimer();
            periodeAktiv = false;
        }

        const perEl = document.getElementById('pub-periode');
        if (perEl) {
            if (d.status === 'avsluttet') {
                perEl.innerHTML = 'Kampen er ferdig';
            } else if (d.periode_nr > 0) {
                let txt = `Periode ${d.periode_nr} av ${d.periode_ant}`;
                if (!d.periode_aktiv) txt += ' — Pause';
                else txt += ' <span class="pub-live">LIVE</span>';
                perEl.innerHTML = txt;
            } else {
                perEl.textContent = 'Kampen er ikke startet ennå';
            }
        }

        if (d.maal !== undefined && d.utvisninger !== undefined) {
            const el = document.getElementById('pub-hendelser');
            if (el) el.innerHTML = renderKamphendelser(d.maal, d.utvisninger);
        }

        if (d.status === 'avsluttet') {
            erAvsluttet = true;
            stoppTimer();
        }
    } catch (_) {}
}

if (!erAvsluttet) setInterval(poll, 10000);

(function () {
    const rad = document.getElementById('wakelock-rad');
    if (!rad || !('wakeLock' in navigator)) { if (rad) rad.style.display = 'none'; return; }
    const cb = document.getElementById('wakelock-cb');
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

function toggleFs() {
    if (!document.fullscreenElement) {
        document.documentElement.requestFullscreen().catch(() => {});
    } else {
        document.exitFullscreen();
    }
}
</script>
</body>
</html>
