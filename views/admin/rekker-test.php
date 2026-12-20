<?php
declare(strict_types=1);
krev_rolle(3);

require_once __DIR__ . '/../../modules/rekker/includes/algoritme.php';

// ── Testspillere ─────────────────────────────────────────────────────────────
// 2 keepere + 18 feltspillere med variert nivå og posisjoner
function lag_testspillere(): array {
    $data = [
        // id, nivaa, posisjon1, posisjon2, med1, med2
        [1, 10, 'keeper',       null,          0,  0],
        [2,  7, 'keeper',       null,          0,  0],
        [3,  9, 'senter',       'hoeyre_wing', 4,  5],
        [4,  9, 'venstre_wing', 'senter',      3,  0],
        [5,  8, 'hoeyre_wing',  'senter',      3,  0],
        [6,  8, 'venstre_back', null,          7,  0],
        [7,  8, 'hoeyre_back',  'venstre_back',6,  0],
        [8,  7, 'senter',       null,          9, 10],
        [9,  7, 'venstre_wing', null,          8,  0],
        [10, 7, 'hoeyre_wing',  'senter',      8,  0],
        [11, 6, 'venstre_back', null,          0,  0],
        [12, 6, 'hoeyre_back',  null,          0,  0],
        [13, 6, 'senter',       'hoeyre_wing', 0,  0],
        [14, 5, 'venstre_wing', 'senter',      15, 0],
        [15, 5, 'hoeyre_wing',  null,          14, 0],
        [16, 5, 'venstre_back', 'hoeyre_back', 17, 0],
        [17, 5, 'hoeyre_back',  null,          16, 0],
        [18, 4, 'senter',       null,          19,20],
        [19, 4, 'venstre_wing', null,          18, 0],
        [20, 3, 'hoeyre_wing',  'senter',      18, 0],
    ];

    $spillere = [];
    foreach ($data as [$id, $niv, $p1, $p2, $m1, $m2]) {
        $spillere[] = [
            'id'                      => $id,
            'fornavn'                 => "Spiller",
            'etternavn'               => "#$id",
            'visningsnavn'            => "S$id",
            'nivaa'                   => $niv,
            'posisjon1'               => $p1,
            'posisjon2'               => $p2,
            'posisjon3'               => null,
            'spillerstatus'           => 'lag',
            'foretrukket_medspiller1' => $m1 ?: null,
            'foretrukket_medspiller2' => $m2 ?: null,
        ];
    }
    return $spillere;
}

function beregn_kvalitet(array $result, array $spillere): array {
    $lag = $result['lag'] ?? [];
    $nivaa = [1 => 0, 2 => 0];
    $antall = [1 => 0, 2 => 0];
    $keeper_niv = [1 => null, 2 => null];
    $plasserte = [];

    foreach ($lag as $l) {
        $lid = (int)$l['lag_id'];
        if ($l['keeper'] ?? null) {
            $keeper_niv[$lid]  = (int)$l['keeper']['nivaa'];
            $nivaa[$lid]  += (int)$l['keeper']['nivaa'];
            $antall[$lid] += 1;
            $plasserte[]   = (int)$l['keeper']['id'];
        }
        foreach ($l['rekker'] ?? [] as $rekke) {
            foreach (['venstre_back','hoeyre_back','venstre_wing','senter','hoeyre_wing'] as $pos) {
                if ($rekke[$pos] ?? null) {
                    $nivaa[$lid]  += (int)$rekke[$pos]['nivaa'];
                    $antall[$lid] += 1;
                    $plasserte[]   = (int)$rekke[$pos]['id'];
                }
            }
        }
    }

    // Nivåbalanse: differanse i gjennomsnittsnivå (signed: positiv = A sterkere)
    $snitt_a = $antall[1] > 0 ? $nivaa[1] / $antall[1] : 0;
    $snitt_b = $antall[2] > 0 ? $nivaa[2] / $antall[2] : 0;
    $niv_diff = round($snitt_a - $snitt_b, 3);

    // Medspilleroppfyllelse
    $krev_med = 0;
    $oppfylt  = 0;
    $plassert_sett = array_flip($plasserte);
    // Bygg lag-tilhørighet
    $spiller_lag = [];
    foreach ($lag as $l) {
        $lid = (int)$l['lag_id'];
        if ($l['keeper'] ?? null) $spiller_lag[(int)$l['keeper']['id']] = $lid;
        foreach ($l['rekker'] ?? [] as $rekke) {
            foreach (['venstre_back','hoeyre_back','venstre_wing','senter','hoeyre_wing'] as $pos) {
                if ($rekke[$pos] ?? null) $spiller_lag[(int)$rekke[$pos]['id']] = $lid;
            }
        }
    }
    foreach ($spillere as $s) {
        foreach (['foretrukket_medspiller1','foretrukket_medspiller2'] as $f) {
            $mid = (int)($s[$f] ?? 0);
            if ($mid) {
                $krev_med++;
                if (isset($spiller_lag[$s['id']]) && isset($spiller_lag[$mid])
                    && $spiller_lag[$s['id']] === $spiller_lag[$mid]) {
                    $oppfylt++;
                }
            }
        }
    }
    $med_pct = $krev_med > 0 ? round(100 * $oppfylt / $krev_med, 1) : 100;

    // Posisjonsdekning: antall spillere på riktig posisjon (posisjon1)
    $pos_ok = 0;
    $pos_tot = 0;
    foreach ($lag as $l) {
        foreach ($l['rekker'] ?? [] as $rekke) {
            foreach (['venstre_back','hoeyre_back','venstre_wing','senter','hoeyre_wing'] as $pos) {
                if ($rekke[$pos] ?? null) {
                    $pos_tot++;
                    if (($rekke[$pos]['posisjon1'] ?? '') === $pos || ($rekke[$pos]['posisjon2'] ?? '') === $pos) {
                        $pos_ok++;
                    }
                }
            }
        }
    }
    $pos_pct = $pos_tot > 0 ? round(100 * $pos_ok / $pos_tot, 1) : 0;

    return [
        'niv_diff'    => $niv_diff,
        'niv_a'       => round($snitt_a, 2),
        'niv_b'       => round($snitt_b, 2),
        'keeper_a'    => $keeper_niv[1],
        'keeper_b'    => $keeper_niv[2],
        'med_pct'     => $med_pct,
        'pos_pct'     => $pos_pct,
        'ventesone'   => count($result['ventesone'] ?? []),
    ];
}

// ── Kjør 50 iterasjoner ──────────────────────────────────────────────────────
$antall_runs = 50;
$spillere    = lag_testspillere();
$resultater  = [];
$tidstart    = microtime(true);

for ($seed = 0; $seed < $antall_runs; $seed++) {
    $r = RekkeAlgoritme::generer($spillere, ['seed' => $seed, 'lag_a_navn' => 'Lag A', 'lag_b_navn' => 'Lag B']);
    $resultater[$seed] = beregn_kvalitet($r, $spillere);
}

$tid_ms = round((microtime(true) - $tidstart) * 1000, 1);

// Beregn statistikk
$niv_diff_arr = array_column($resultater, 'niv_diff');
$med_arr      = array_column($resultater, 'med_pct');
$pos_arr      = array_column($resultater, 'pos_pct');

function stat_avg(array $a): float { return count($a) ? round(array_sum($a) / count($a), 2) : 0; }
function stat_min(array $a): float { return count($a) ? round(min($a), 2) : 0; }
function stat_max(array $a): float { return count($a) ? round(max($a), 2) : 0; }
function stat_std(array $a): float {
    $n = count($a); if ($n < 2) return 0.0;
    $m = array_sum($a) / $n;
    $v = array_sum(array_map(fn($x) => ($x - $m) ** 2, $a)) / ($n - 1);
    return round(sqrt($v), 2);
}

$sidetittel = 'Rekke-algoritme test';
require __DIR__ . '/../../includes/header.php';
?>
<div class="side-innhold side-innhold--bred">
    <div class="admin-layout">
        <?php require __DIR__ . '/sidemeny.php'; ?>
        <div>
            <div class="sidetopp">
                <h1 class="sidetopp__tittel">Rekke-algoritme test</h1>
            </div>

            <div class="melding melding--info">
                Kjørt <?= $antall_runs ?> iterasjoner med seed 0–<?= $antall_runs - 1 ?> på <?= count($spillere) ?> testspillere (<?= count(array_filter($spillere, fn($s) => $s['posisjon1'] === 'keeper')) ?> keepere + <?= count(array_filter($spillere, fn($s) => $s['posisjon1'] !== 'keeper')) ?> feltspillere).
                Tidsbruk: <strong><?= $tid_ms ?> ms</strong> totalt (<?= round($tid_ms / $antall_runs, 2) ?> ms/run).
            </div>

            <div class="to-kol" style="margin-top:1rem;align-items:start">
                <div class="kort">
                    <div class="kort__tittel">Sammendrag – kvalitetsmål</div>
                    <table class="tabell tabell--kompakt" style="margin-top:0.75rem">
                        <thead>
                            <tr>
                                <th>Mål</th>
                                <th style="text-align:right">Snitt</th>
                                <th style="text-align:right">Min</th>
                                <th style="text-align:right">Maks</th>
                                <th style="text-align:right">Std.avvik</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td>Nivåbalanse (snitt A – snitt B, signed)</td>
                                <td style="text-align:right"><strong><?= stat_avg($niv_diff_arr) ?></strong> <span style="color:var(--gra-500);font-size:0.8rem">≈0 = bra</span></td>
                                <td style="text-align:right"><?= stat_min($niv_diff_arr) ?></td>
                                <td style="text-align:right"><?= stat_max($niv_diff_arr) ?></td>
                                <td style="text-align:right"><?= stat_std($niv_diff_arr) ?></td>
                            </tr>
                            <tr>
                                <td>Medspilleroppfyllelse (%)</td>
                                <td style="text-align:right"><strong><?= stat_avg($med_arr) ?></strong></td>
                                <td style="text-align:right"><?= stat_min($med_arr) ?></td>
                                <td style="text-align:right"><?= stat_max($med_arr) ?></td>
                                <td style="text-align:right"><?= stat_std($med_arr) ?></td>
                            </tr>
                            <tr>
                                <td>Posisjonsdekning (%)</td>
                                <td style="text-align:right"><strong><?= stat_avg($pos_arr) ?></strong></td>
                                <td style="text-align:right"><?= stat_min($pos_arr) ?></td>
                                <td style="text-align:right"><?= stat_max($pos_arr) ?></td>
                                <td style="text-align:right"><?= stat_std($pos_arr) ?></td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div class="kort">
                    <div class="kort__tittel">Testspillere (<?= count($spillere) ?>)</div>
                    <table class="tabell tabell--kompakt" style="margin-top:0.75rem">
                        <thead><tr><th>ID</th><th>Nivå</th><th>Posisjon</th><th>Medspiller</th></tr></thead>
                        <tbody>
                            <?php foreach ($spillere as $s): ?>
                            <tr>
                                <td><?= $s['id'] ?></td>
                                <td><?= $s['nivaa'] ?></td>
                                <td><?= h($s['posisjon1'] ?? '–') ?><?= $s['posisjon2'] ? ' / ' . h($s['posisjon2']) : '' ?></td>
                                <td style="color:var(--gra-500);font-size:0.8rem"><?= $s['foretrukket_medspiller1'] ? '#' . $s['foretrukket_medspiller1'] : '' ?><?= $s['foretrukket_medspiller2'] ? ', #' . $s['foretrukket_medspiller2'] : '' ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="kort" style="margin-top:1rem">
                <div class="kort__tittel">Per iterasjon</div>
                <div class="tabell-wrapper">
                <table class="tabell tabell--kompakt" style="margin-top:0.75rem">
                    <thead>
                        <tr>
                            <th>Seed</th>
                            <th style="text-align:right">Keep.A</th>
                            <th style="text-align:right">Keep.B</th>
                            <th style="text-align:right">Snitt A</th>
                            <th style="text-align:right">Snitt B</th>
                            <th style="text-align:right">Diff (A–B)</th>
                            <th style="text-align:right">Medspiller %</th>
                            <th style="text-align:right">Posisjon %</th>
                            <th style="text-align:right">Ventesone</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($resultater as $seed => $r): ?>
                        <?php $abs_diff = abs($r['niv_diff']); $farge = $abs_diff < 0.15 ? 'var(--farge-ok-lys,#eafaf1)' : ($abs_diff < 0.4 ? '' : 'var(--farge-advarsel-lys,#fef9e7)'); ?>
                        <tr<?= $farge ? ' style="background:' . $farge . '"' : '' ?>>
                            <td><?= $seed ?></td>
                            <td style="text-align:right;font-weight:<?= ($r['keeper_a'] ?? 0) > ($r['keeper_b'] ?? 0) ? '700' : '400' ?>"><?= $r['keeper_a'] ?? '–' ?></td>
                            <td style="text-align:right;font-weight:<?= ($r['keeper_b'] ?? 0) > ($r['keeper_a'] ?? 0) ? '700' : '400' ?>"><?= $r['keeper_b'] ?? '–' ?></td>
                            <td style="text-align:right"><?= $r['niv_a'] ?></td>
                            <td style="text-align:right"><?= $r['niv_b'] ?></td>
                            <td style="text-align:right"><strong><?= $r['niv_diff'] > 0 ? '+' : '' ?><?= $r['niv_diff'] ?></strong></td>
                            <td style="text-align:right"><?= $r['med_pct'] ?>%</td>
                            <td style="text-align:right"><?= $r['pos_pct'] ?>%</td>
                            <td style="text-align:right"><?= $r['ventesone'] ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                </div>
            </div>

        </div>
    </div>
</div>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
