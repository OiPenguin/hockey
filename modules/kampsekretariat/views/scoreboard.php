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
    'SELECT m.*, s.visningsnavn, s.fornavn, s.etternavn
     FROM kampsekretariat_maal m
     LEFT JOIN spillere s ON s.id = m.scorer_id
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
if ($er_intern && $kamp['trening_id']) {
    $rr = $pdo->prepare('SELECT lag_id, lag_navn FROM rekker WHERE trening_id = ? AND lag_navn IS NOT NULL AND lag_navn != "" GROUP BY lag_id');
    $rr->execute([$kamp['trening_id']]);
    foreach ($rr->fetchAll() as $r) {
        if ((int)$r['lag_id'] === 1) $hjemme_navn = $r['lag_navn'];
        if ((int)$r['lag_id'] === 2) $borte_navn  = $r['lag_navn'];
    }
}

// Siste mål tekst
$siste_maal_txt = '';
if ($alle_maal) {
    $m    = end($alle_maal);
    $navn = trim($m['visningsnavn'] ?: ($m['fornavn'] . ' ' . $m['etternavn']));
    $min  = intdiv((int)$m['tid_sek'], 60);
    $sek  = (int)$m['tid_sek'] % 60;
    $tid  = str_pad((string)$min, 2, '0', STR_PAD_LEFT) . ':' . str_pad((string)$sek, 2, '0', STR_PAD_LEFT);
    $siste_maal_txt = 'Mål ' . ($m['lag'] === 'hjemme' ? 'hjemme' : 'borte') . '  P' . $m['periode'] . ' ' . $tid;
    if ($navn) $siste_maal_txt .= ' — ' . $navn;
}

$api_url = url('api/ks-pub') . '?t=' . urlencode($token);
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
    .sb-siste {
        font-size: clamp(0.9rem, 2.4vw, 1.3rem);
        opacity: 0.65;
        margin-top: 0.75rem;
        letter-spacing: 0.03em;
    }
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
    <div class="sb-siste" id="sb-siste"><?= h($siste_maal_txt) ?></div>
</div>

<?php if ($sitenavn): ?><div class="sb-merke"><?= h($sitenavn) ?></div><?php endif; ?>
<div class="sb-ctrl">
    <a href="<?= h(url('kampsekretariat/live-pub') . '?t=' . urlencode($token)) ?>" target="_blank">↗ Detaljer</a>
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
    'maal_hjemme'    => t('ks_maal_hjemme'),
    'maal_borte'     => t('ks_maal_borte'),
]) ?>;
let startMs      = <?= $start_tid_ms ?>;
let forloeptSek  = <?= $forloept_sek ?>;
let periodeAktiv = <?= $periode_aktiv ? 'true' : 'false' ?>;
let erAvsluttet  = <?= $er_avsluttet ? 'true' : 'false' ?>;
let timerIv      = null;

function fmt(sek) {
    const m = Math.floor(sek / 60), s = sek % 60;
    return String(m).padStart(2, '0') + ':' + String(s).padStart(2, '0');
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

        if (d.siste_maal) {
            const m = d.siste_maal;
            const tid = fmt(m.tid_sek);
            let txt = (m.lag === 'hjemme' ? SB_T.maal_hjemme : SB_T.maal_borte) + '  P' + m.periode + ' ' + tid;
            if (m.scorer) txt += ' — ' + m.scorer;
            document.getElementById('sb-siste').textContent = txt;
        }
    } catch (_) {}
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
