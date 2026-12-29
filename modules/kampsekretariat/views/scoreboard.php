<?php
declare(strict_types=1);
// Fullskjerm resultavtavle – offentlig, ingen innlogging. Autentisering via deling_token.

$pdo    = db();
$lag_id = aktiv_lag_id();
$token  = trim($_GET['t'] ?? '');

if (!$token) {
    http_response_code(404);
    die('<!DOCTYPE html><html lang="nb"><head><meta charset="UTF-8"><title>404</title></head><body><p>Ugyldig lenke.</p></body></html>');
}

$s = $pdo->prepare('SELECT * FROM kampsekretariat_kamper WHERE deling_token = ? AND lag_id = ?');
$s->execute([$token, $lag_id]);
$kamp = $s->fetch();
if (!$kamp) {
    http_response_code(404);
    die('<!DOCTYPE html><html lang="nb"><head><meta charset="UTF-8"><title>404</title></head><body><p>Ugyldig lenke.</p></body></html>');
}

$kamp_id = (int)$kamp['id'];

$maal_stmt = $pdo->prepare(
    'SELECT m.*,
            s.visningsnavn AS scorer_naam, s.fornavn AS scorer_fn, s.etternavn AS scorer_en,
            a1.visningsnavn AS assist1_naam,
            a2.visningsnavn AS assist2_naam
     FROM kampsekretariat_maal m
     LEFT JOIN spillere s  ON s.id = m.scorer_id
     LEFT JOIN spillere a1 ON a1.id = m.assist1_id
     LEFT JOIN spillere a2 ON a2.id = m.assist2_id
     WHERE m.kamp_id = ?
     ORDER BY m.periode, m.tid_sek, m.id'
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

$lag_obj     = aktiv_lag();
$lag_navn    = $lag_obj['navn'] ?? innstilling('sitenavn', 'Hjemmelaget');
$sitenavn    = innstilling('sitenavn', '');
$motstander  = $kamp['motstander'] ?: 'Intern';
$hjemme_navn = $kamp['hjemme'] ? $lag_navn : $motstander;
$borte_navn  = $kamp['hjemme'] ? $motstander : $lag_navn;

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

// Bygg sortert hendelsesliste: mål + opphevede utvisninger
$sb_events = [];
foreach ($alle_maal as $m) {
    $sb_events[] = ['type' => 'maal', 'periode' => (int)$m['periode'], 'tid_sek' => (int)$m['tid_sek'], 'd' => $m];
}
foreach ($utv_alle as $u) {
    if (!empty($u['opphevet'])) {
        $sb_events[] = ['type' => 'utv_opphevet', 'periode' => (int)$u['periode'], 'tid_sek' => (int)$u['tid_sek'], 'd' => $u];
    }
}
usort($sb_events, fn($a, $b) => $a['periode'] <=> $b['periode'] ?: $a['tid_sek'] <=> $b['tid_sek']);

$maal_html = '';
$gjeldende_periode = 0;
$score_hjemme = 0;
$score_borte  = 0;
foreach ($sb_events as $ev) {
    $periode = $ev['periode'];
    if ($periode > $gjeldende_periode && $gjeldende_periode > 0) {
        $maal_html .= '<div class="sb-maal-divider">P' . $gjeldende_periode . ': ' . $score_hjemme . '–' . $score_borte . '</div>';
    }
    $gjeldende_periode = $periode;

    if ($ev['type'] === 'maal') {
        $m   = $ev['d'];
        $min  = intdiv((int)$m['tid_sek'], 60);
        $sek  = (int)$m['tid_sek'] % 60;
        $tid  = str_pad((string)$min, 2, '0', STR_PAD_LEFT) . ':' . str_pad((string)$sek, 2, '0', STR_PAD_LEFT);
        $scorer_navn = trim($m['scorer_naam'] ?: (($m['scorer_fn'] ?? '') . ' ' . ($m['scorer_en'] ?? '')));
        $info = h($tid) . ' · Skåring';
        if ($scorer_navn) $info .= ' ' . h($scorer_navn);
        $assists = [];
        if (!empty($m['assist1_naam'])) $assists[] = h($m['assist1_naam']);
        if (!empty($m['assist2_naam'])) $assists[] = h($m['assist2_naam']);
        if ($assists) $info .= '<span class="sb-maal-assist">(' . implode(', ', $assists) . ')</span>';
        if ($m['lag'] === 'hjemme') {
            $score_hjemme++;
            $maal_html .= '<div class="sb-maal-rad sb-maal-rad--hjemme">' . $info . '</div><div></div>';
        } else {
            $score_borte++;
            $maal_html .= '<div></div><div class="sb-maal-rad sb-maal-rad--borte">' . $info . '</div>';
        }
    } else {
        $u   = $ev['d'];
        $min = intdiv((int)$u['tid_sek'], 60);
        $sek = (int)$u['tid_sek'] % 60;
        $tid = str_pad((string)$min, 2, '0', STR_PAD_LEFT) . ':' . str_pad((string)$sek, 2, '0', STR_PAD_LEFT);
        $sp  = h($u['spiller_navn'] ?: '?');
        $var = match($u['varighet_type'] ?? '2') {
            'match' => 'matchstraff', 'dobbel_3_9' => '3+9',
            default => ($u['varighet_min'] ?? 2) . ' min',
        };
        $info = h($tid) . ' · Utv. ' . $sp . ' ' . h($var) . ' <span class="sb-maal-rad--utv-opphevet">Opphevet</span>';
        if ($u['lag'] === 'hjemme') {
            $maal_html .= '<div class="sb-maal-rad sb-maal-rad--hjemme sb-maal-rad--utv">' . $info . '</div><div></div>';
        } else {
            $maal_html .= '<div></div><div class="sb-maal-rad sb-maal-rad--borte sb-maal-rad--utv">' . $info . '</div>';
        }
    }
}

// Elapsed time for penalty display (corrected for finished/paused games)
if ($er_avsluttet) {
    $forloept_sek_utv = 99999;
} elseif (!$periode_aktiv && $periode_avsluttet && $periode_startet) {
    $forloept_sek_utv = max(0, (int)(strtotime($periode_avsluttet) - strtotime($periode_startet)));
} else {
    $forloept_sek_utv = $forloept_sek;
}

// Utvisninger for initial render
$utv_alle = [];
try {
    $us = $pdo->prepare("SELECT u.*, s.visningsnavn AS spiller_navn FROM kampsekretariat_utvisninger u LEFT JOIN spillere s ON s.id = u.spiller_id WHERE u.kamp_id = ? ORDER BY u.tid_sek, u.id");
    $us->execute([$kamp_id]);
    $utv_alle = $us->fetchAll();
} catch (\Exception $e) {}

// Kun aktive (ikke opphevede) utvisninger vises i straffelogg-klokker
$utv_hjemme = array_values(array_filter($utv_alle, fn($u) => $u['lag'] === 'hjemme' && empty($u['opphevet'])));
$utv_borte  = array_values(array_filter($utv_alle, fn($u) => $u['lag'] === 'borte'  && empty($u['opphevet'])));

$api_url = rtrim(APP_URL, '/') . '/api/ks-pub-global?t=' . urlencode($token);
?>
<!DOCTYPE html>
<html lang="nb">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Resultavtavle</title>
    <style>
    * { box-sizing: border-box; margin: 0; padding: 0; }
    html, body {
        width: 100%; height: 100%;
        background: #0d1b2a;
        color: #fff;
        font-family: system-ui, -apple-system, sans-serif;
        overflow: hidden;
        user-select: none;
    }
    .sb {
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        height: 100vh;
        gap: 0.5rem;
        text-align: center;
        padding: 1rem;
    }
    .sb-lag-rad {
        display: flex;
        justify-content: space-between;
        width: 100%;
        max-width: 800px;
        font-size: clamp(1rem, 3.5vw, 2.2rem);
        opacity: 0.6;
        font-weight: 500;
        letter-spacing: 0.03em;
    }
    .sb-score {
        font-size: clamp(5rem, 22vw, 16rem);
        font-weight: 900;
        letter-spacing: 0.04em;
        line-height: 1;
        font-variant-numeric: tabular-nums;
    }
    .sb-periode {
        font-size: clamp(0.9rem, 2.5vw, 1.4rem);
        opacity: 0.45;
        letter-spacing: 0.08em;
        text-transform: uppercase;
        margin-top: 0.25rem;
    }
    .sb-timer {
        font-size: clamp(2.5rem, 8vw, 6rem);
        font-weight: 600;
        font-variant-numeric: tabular-nums;
        letter-spacing: 0.04em;
        opacity: 0.85;
    }
    .sb-maal {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 0.15rem 1rem;
        margin-top: 0.6rem;
        width: 100%;
        max-width: 800px;
    }
    .sb-maal-rad {
        font-size: clamp(0.75rem, 1.8vw, 1rem);
        letter-spacing: 0.03em;
        opacity: 0.7;
    }
    .sb-maal-rad--hjemme { color: #e98080; text-align: left; }
    .sb-maal-rad--borte  { color: #aaa; text-align: right; }
    .sb-maal-rad--utv    { color: #d97706; }
    .sb-maal-rad--utv-opphevet { opacity: 0.5; font-style: italic; }
    .sb-ctrl {
        position: fixed;
        bottom: 1rem;
        right: 1rem;
        display: flex;
        gap: 0.5rem;
    }
    .sb-merke {
        position: fixed;
        bottom: 1rem;
        left: 1rem;
        font-size: 0.72rem;
        color: rgba(255,255,255,0.3);
        letter-spacing: 0.04em;
    }
    .sb-ctrl a, .sb-ctrl button {
        background: rgba(255,255,255,0.08);
        border: 1px solid rgba(255,255,255,0.15);
        color: rgba(255,255,255,0.5);
        padding: 0.4rem 0.75rem;
        border-radius: 5px;
        cursor: pointer;
        font-size: 0.75rem;
        text-decoration: none;
        display: inline-block;
    }
    .sb-ctrl a:hover, .sb-ctrl button:hover {
        background: rgba(255,255,255,0.15);
        color: #fff;
    }
    .sb-utv {
        display: flex;
        gap: 2rem;
        margin-top: 0.5rem;
        font-size: clamp(0.7rem, 1.6vw, 1rem);
        width: 100%;
        max-width: 800px;
    }
    .sb-utv-lag {
        flex: 1;
        display: flex;
        flex-direction: column;
        gap: 0.25rem;
    }
    .sb-utv-lag--borte { align-items: flex-end; text-align: right; }
    .sb-utv-rad {
        display: flex;
        align-items: center;
        gap: 0.4rem;
        background: rgba(217, 119, 6, 0.18);
        border: 1px solid rgba(217, 119, 6, 0.4);
        border-radius: 4px;
        padding: 0.2rem 0.5rem;
        color: #fbbf24;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
        max-width: 100%;
    }
    .sb-utv-rad--borte { flex-direction: row-reverse; }
    .sb-utv-tid {
        font-variant-numeric: tabular-nums;
        font-weight: 600;
        flex-shrink: 0;
    }
    .sb-utv-navn { opacity: 0.9; }
    .sb-utv-grunn { opacity: 0.6; font-style: italic; overflow: hidden; text-overflow: ellipsis; }
    .sb-utv-rad--ferdig { opacity: 0.4; }
    .sb-maal-divider {
        grid-column: 1 / -1;
        text-align: center;
        font-size: clamp(0.65rem, 1.4vw, 0.85rem);
        opacity: 0.4;
        letter-spacing: 0.06em;
        border-top: 1px solid rgba(255,255,255,0.1);
        padding-top: 0.2rem;
        margin-top: 0.1rem;
    }
    .sb-maal-assist {
        margin-left: 0.3em;
        opacity: 0.55;
        font-size: 0.88em;
    }
    </style>
</head>
<body>
<div class="sb">
    <div class="sb-lag-rad">
        <span id="sb-hjemme"><?= h($hjemme_navn) ?></span>
        <span id="sb-borte"><?= h($borte_navn) ?></span>
    </div>
    <div class="sb-score" id="sb-score"><?= $maal_hjemme ?> – <?= $maal_borte ?></div>
    <div class="sb-timer" id="sb-timer">00:00</div>
    <div class="sb-periode" id="sb-periode">
        <?php if ($er_avsluttet): ?>
            <?= h(t('ks_ferdig')) ?>
        <?php elseif ($periode_nr > 0): ?>
            <?= h(t('ks_periode')) ?> <?= $periode_nr ?> / <?= (int)$kamp['periode_ant'] ?>
            <?php if (!$periode_aktiv): ?> — <?= h(t('ks_pause')) ?><?php endif; ?>
        <?php else: ?>
            <?= h(t('ks_klar_til_start')) ?>
        <?php endif; ?>
    </div>
    <div class="sb-maal" id="sb-maal"><?= $maal_html ?></div>
    <div class="sb-utv" id="sb-utv">
        <div class="sb-utv-lag" id="sb-utv-hjemme">
            <?php foreach ($utv_hjemme as $u):
                $rem = $u['varighet_type'] === 'match' ? null : max(0, (int)$u['varighet_min'] * 60 - max(0, $forloept_sek_utv - (int)$u['tid_sek']));
                $ferdig = $rem !== null && $rem <= 0;
                $tidTxt = $ferdig ? '' : ($rem === null ? '∞' : intdiv($rem, 60) . ':' . str_pad((string)($rem % 60), 2, '0', STR_PAD_LEFT));
            ?>
            <div class="sb-utv-rad<?= $ferdig ? ' sb-utv-rad--ferdig' : '' ?>">
                <span class="sb-utv-tid"><?= h($tidTxt) ?></span>
                <span class="sb-utv-navn"><?= h($u['spiller_navn'] ?: '?') ?></span>
                <?php if (!empty($u['grunn'])): ?><span class="sb-utv-grunn"><?= h($u['grunn']) ?></span><?php endif; ?>
            </div>
            <?php endforeach; ?>
        </div>
        <div class="sb-utv-lag sb-utv-lag--borte" id="sb-utv-borte">
            <?php foreach ($utv_borte as $u):
                $rem = $u['varighet_type'] === 'match' ? null : max(0, (int)$u['varighet_min'] * 60 - max(0, $forloept_sek_utv - (int)$u['tid_sek']));
                $ferdig = $rem !== null && $rem <= 0;
                $tidTxt = $ferdig ? '' : ($rem === null ? '∞' : intdiv($rem, 60) . ':' . str_pad((string)($rem % 60), 2, '0', STR_PAD_LEFT));
            ?>
            <div class="sb-utv-rad sb-utv-rad--borte<?= $ferdig ? ' sb-utv-rad--ferdig' : '' ?>">
                <span class="sb-utv-tid"><?= h($tidTxt) ?></span>
                <span class="sb-utv-navn"><?= h($u['spiller_navn'] ?: '?') ?></span>
                <?php if (!empty($u['grunn'])): ?><span class="sb-utv-grunn"><?= h($u['grunn']) ?></span><?php endif; ?>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<?php if ($sitenavn): ?><div class="sb-merke"><?= h($sitenavn) ?></div><?php endif; ?>
<div class="sb-ctrl">
    <a href="<?= h(rtrim(APP_URL, '/') . '/live?t=' . urlencode($token)) ?>" target="_blank">↗ Detaljer</a>
    <button onclick="toggleFs()">⛶ Fullskjerm</button>
</div>

<script>
const SB_API    = <?= json_encode($api_url) ?>;
const PERIODE_MIN = <?= (int)$kamp['periode_min'] ?>;
const SB_T = <?= json_encode([
    'ferdig'         => t('ks_ferdig'),
    'klar_til_start' => t('ks_klar_til_start'),
    'pause'          => t('ks_pause'),
    'periode'        => t('ks_periode'),
    'ukjent'         => t('ks_ukjent_spiller'),
]) ?>;
const SB_PERIODE_NR = <?= $periode_nr ?>;
let startMs      = <?= $start_tid_ms ?>;
let forloeptSek  = <?= $forloept_sek ?>;
let periodeAktiv = <?= $periode_aktiv ? 'true' : 'false' ?>;
let erAvsluttet  = <?= $er_avsluttet ? 'true' : 'false' ?>;
let timerIv      = null;

function fmt(sek) {
    const m = Math.floor(sek / 60), s = sek % 60;
    return String(m).padStart(2, '0') + ':' + String(s).padStart(2, '0');
}
function esc(s) {
    return (s ?? '').toString().replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;');
}
function renderHendelser(maal, utvisninger) {
    const events = [];
    (maal || []).forEach(m => events.push({ type: 'maal', periode: m.periode, tid_sek: m.tid_sek, d: m }));
    (utvisninger || []).filter(u => u.opphevet).forEach(u => events.push({ type: 'utv', periode: u.periode, tid_sek: u.tid_sek, d: u }));
    events.sort((a, b) => (a.periode - b.periode) || (a.tid_sek - b.tid_sek));
    if (!events.length) return '';
    let html = '';
    let gjeldendePeriode = 0, scoreHjemme = 0, scoreBorte = 0;
    events.forEach(ev => {
        if (ev.periode > gjeldendePeriode && gjeldendePeriode > 0) {
            html += '<div class="sb-maal-divider">P' + gjeldendePeriode + ': ' + scoreHjemme + '–' + scoreBorte + '</div>';
        }
        gjeldendePeriode = ev.periode;
        const isHjemme = ev.d.lag === 'hjemme';
        const lagKlass = isHjemme ? 'sb-maal-rad--hjemme' : 'sb-maal-rad--borte';
        if (ev.type === 'maal') {
            const m = ev.d;
            let txt = fmt(m.tid_sek) + ' · Skåring';
            if (m.scorer) txt += ' ' + esc(m.scorer);
            const assists = [];
            if (m.assist1) assists.push(esc(m.assist1));
            if (m.assist2) assists.push(esc(m.assist2));
            if (assists.length) txt += '<span class="sb-maal-assist">(' + assists.join(', ') + ')</span>';
            const rad = '<div class="sb-maal-rad ' + lagKlass + '">' + txt + '</div>';
            if (isHjemme) { scoreHjemme++; html += rad + '<div></div>'; }
            else          { scoreBorte++;  html += '<div></div>' + rad; }
        } else {
            const u = ev.d;
            const var_ = u.varighet_type === 'match' ? 'matchstraff' : u.varighet_type === 'dobbel_3_9' ? '3+9' : (u.varighet_min + ' min');
            const txt = fmt(u.tid_sek) + ' · Utv. ' + esc(u.spiller_navn || '?') + ' ' + esc(var_) + ' <span class="sb-maal-rad--utv-opphevet">Opphevet</span>';
            const rad = '<div class="sb-maal-rad ' + lagKlass + ' sb-maal-rad--utv">' + txt + '</div>';
            if (isHjemme) html += rad + '<div></div>';
            else          html += '<div></div>' + rad;
        }
    });
    return html;
}
function visTid() {
    document.getElementById('sb-timer').textContent = fmt(forloeptSek);
}
function startTimer() {
    if (timerIv) return;
    timerIv = setInterval(() => {
        forloeptSek = Math.floor((Date.now() - startMs) / 1000);
        visTid();
    }, 500);
}
function stoppTimer() { clearInterval(timerIv); timerIv = null; }

visTid();
if (periodeAktiv && !erAvsluttet) startTimer();

async function poll() {
    if (erAvsluttet) return;
    try {
        const r = await fetch(SB_API);
        const d = await r.json();
        if (!d.ok) return;

        document.getElementById('sb-score').textContent = d.maal_hjemme + ' – ' + d.maal_borte;
        document.getElementById('sb-hjemme').textContent = d.hjemme_navn;
        document.getElementById('sb-borte').textContent  = d.borte_navn;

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

        if (d.status === 'avsluttet') {
            erAvsluttet = true;
            stoppTimer();
            document.getElementById('sb-periode').textContent = SB_T.ferdig;
        } else if (d.periode_nr > 0) {
            const pause = !d.periode_aktiv ? ' — ' + SB_T.pause : '';
            document.getElementById('sb-periode').textContent =
                SB_T.periode + ' ' + d.periode_nr + ' / ' + d.periode_ant + pause;
        } else {
            document.getElementById('sb-periode').textContent = SB_T.klar_til_start;
        }

        if (d.maal !== undefined) {
            const el = document.getElementById('sb-maal');
            if (el) el.innerHTML = renderHendelser(d.maal, d.utvisninger);
        }

        if (d.utvisninger) visPenalties(d.utvisninger.filter(u => !u.opphevet), d.periode_nr, forloeptSek);
    } catch (_) {}
}

function lagUtvRad(u, forloept, borte) {
    const elapsed = erAvsluttet ? 99999 : forloept;
    const rem = u.varighet_type === 'match' ? null
              : Math.max(0, u.varighet_min * 60 - Math.max(0, elapsed - u.tid_sek));
    const ferdig = rem !== null && rem <= 0;
    const tidTxt = ferdig ? '' : (rem === null ? '∞' : Math.floor(rem / 60) + ':' + String(rem % 60).padStart(2, '0'));
    const div = document.createElement('div');
    div.className = 'sb-utv-rad' + (borte ? ' sb-utv-rad--borte' : '') + (ferdig ? ' sb-utv-rad--ferdig' : '');
    const tid = document.createElement('span'); tid.className = 'sb-utv-tid'; tid.textContent = tidTxt;
    const navn = document.createElement('span'); navn.className = 'sb-utv-navn'; navn.textContent = u.spiller_navn || SB_T.ukjent;
    div.appendChild(tid); div.appendChild(navn);
    if (u.grunn) {
        const gr = document.createElement('span'); gr.className = 'sb-utv-grunn'; gr.textContent = u.grunn;
        div.appendChild(gr);
    }
    return div;
}

function visPenalties(utvisninger, periodeNr, forloept) {
    const h = document.getElementById('sb-utv-hjemme');
    const b = document.getElementById('sb-utv-borte');
    h.innerHTML = ''; b.innerHTML = '';
    utvisninger.forEach(u => {
        const rad = lagUtvRad(u, forloept, u.lag === 'borte');
        (u.lag === 'hjemme' ? h : b).appendChild(rad);
    });
}

if (!erAvsluttet) setInterval(poll, 5000);

function toggleFs() {
    if (!document.fullscreenElement) {
        document.documentElement.requestFullscreen().catch(() => {});
    } else {
        document.exitFullscreen();
    }
}

let wakeLock = null;
async function requestWakeLock() {
    if (!('wakeLock' in navigator)) return;
    try { wakeLock = await navigator.wakeLock.request('screen'); } catch (_) {}
}
document.addEventListener('visibilitychange', () => {
    if (document.visibilityState === 'visible') requestWakeLock();
});
requestWakeLock();
</script>
</body>
</html>
