<?php
declare(strict_types=1);

$pdo        = db();
$team_id    = aktiv_lag_id();
$trening_id = (int)($_GET['trening_id'] ?? 0);

// Offentlig side — ingen innlogging kreves
if (!$trening_id) {
    http_response_code(404);
    die('Trenings-ID mangler.');
}

require_once __DIR__ . '/../includes/resultat.php';
$kan_redigere = har_rolle(2);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['handling'] ?? '') === 'resultat' && $kan_redigere) {
    csrf_verifiser();
    resultat_lagre_fra_post($trening_id);
    redirect('rekker/vis?trening_id=' . $trening_id);
}

$trening = $pdo->prepare(
    'SELECT t.*, s.navn AS sted_navn FROM treninger t LEFT JOIN steder s ON s.id = t.sted_id WHERE t.id = ? AND t.lag_id = ?'
);
$trening->execute([$trening_id, $team_id]);
$trening = $trening->fetch();

if (!$trening) {
    flash_sett('feil', 'Trening ikke funnet.');
    redirect('rekker');
}

require_once __DIR__ . '/../includes/algoritme.php';

$sp_stmt = $pdo->prepare(
    'SELECT s.id, s.fornavn, s.etternavn, s.visningsnavn, s.bilde, ls.posisjon1, ls.nivaa, ls.draktnummer
     FROM spillere s
     JOIN lag_spillere ls ON ls.spiller_id = s.id AND ls.lag_id = ?
     WHERE s.aktiv = 1
     ORDER BY s.etternavn, s.fornavn'
);
$sp_stmt->execute([$team_id]);
$alle_spillere  = $sp_stmt->fetchAll();
$alle_sp_indeks = array_column($alle_spillere, null, 'id');

$lagrede_rekker = $pdo->prepare('SELECT * FROM rekker WHERE trening_id = ? ORDER BY lag_id, rekke_nr');
$lagrede_rekker->execute([$trening_id]);
$lagrede_rekker = $lagrede_rekker->fetchAll();

$deltakere = $pdo->prepare(
    'SELECT s.id, s.fornavn, s.etternavn, s.visningsnavn, s.bilde, ls.posisjon1, ls.nivaa,
            ls.draktnummer, ls.spillerstatus, ls.foretrukket_medspiller1, ls.foretrukket_medspiller2
     FROM spillere s
     JOIN lag_spillere ls ON ls.spiller_id = s.id AND ls.lag_id = ?
     JOIN deltakelse d ON d.spiller_id = s.id AND d.trening_id = ?
     WHERE s.aktiv = 1 AND ls.aktiv = 1'
);
$deltakere->execute([$team_id, $trening_id]);
$deltakere = $deltakere->fetchAll();

$lag_a_navn = innstilling('lag_a_navn', 'Lag A');
$lag_b_navn = innstilling('lag_b_navn', 'Lag B');
foreach ($lagrede_rekker as $_r) {
    if ((int)$_r['lag_id'] === 1 && $_r['lag_navn']) $lag_a_navn = $_r['lag_navn'];
    if ((int)$_r['lag_id'] === 2 && $_r['lag_navn']) $lag_b_navn = $_r['lag_navn'];
}

if (!empty($lagrede_rekker)) {
    $result = ['lag' => [], 'ventesone' => [], 'antall' => count($deltakere)];
    for ($lag_id = 1; $lag_id <= 2; $lag_id++) {
        $lag_rekker = array_filter($lagrede_rekker, fn($r) => (int)$r['lag_id'] === $lag_id);
        $lag_data   = ['lag_id' => $lag_id, 'navn' => $lag_id === 1 ? $lag_a_navn : $lag_b_navn, 'rekker' => [], 'keeper' => null];
        foreach ($lag_rekker as $r) {
            $nr = (int)$r['rekke_nr'];
            $lag_data['rekker'][$nr] = [
                'venstre_back' => $r['venstre_back'] ? ($alle_sp_indeks[(int)$r['venstre_back']] ?? null) : null,
                'hoeyre_back'  => $r['hoeyre_back']  ? ($alle_sp_indeks[(int)$r['hoeyre_back']]  ?? null) : null,
                'venstre_wing' => $r['venstre_wing'] ? ($alle_sp_indeks[(int)$r['venstre_wing']] ?? null) : null,
                'senter'       => $r['senter']       ? ($alle_sp_indeks[(int)$r['senter']]        ?? null) : null,
                'hoeyre_wing'  => $r['hoeyre_wing']  ? ($alle_sp_indeks[(int)$r['hoeyre_wing']]  ?? null) : null,
                'keeper'       => $r['keeper']       ? ($alle_sp_indeks[(int)$r['keeper']]        ?? null) : null,
            ];
            if ($r['keeper'] && isset($alle_sp_indeks[(int)$r['keeper']])) {
                $lag_data['keeper'] = $alle_sp_indeks[(int)$r['keeper']];
            }
        }
        $result['lag'][] = $lag_data;
    }
} else {
    $result = null;
}

$visningsnavn = bygg_visningsnavn($alle_spillere);
$kopi_tekst   = $result ? RekkeAlgoritme::til_tekst($result, $visningsnavn) : '';

$posisjoner = [
    'venstre_wing' => 'V-ving', 'senter' => 'Senter', 'hoeyre_wing' => 'H-ving',
    'venstre_back' => 'V-back', 'hoeyre_back' => 'H-back',
];

$er_kamp_vis = ($trening['type'] ?? 'trening') === 'kamp';
$sidetittel  = ($er_kamp_vis ? 'Kamp' : 'Rekker') . ' – ' . dato_no($trening['dato']);
require __DIR__ . '/../../../includes/header.php';
?>
<div class="side-innhold side-innhold--bred">

    <div class="sidetopp">
        <div>
            <h1 class="sidetopp__tittel">
                <?= $er_kamp_vis ? 'Kamp' : 'Rekker' ?> – <?= h(dato_no($trening['dato'])) ?>
                <?php if ($trening['starttid']): ?> kl. <?= h(substr($trening['starttid'], 0, 5)) ?><?php endif; ?>
            </h1>
            <p style="color:var(--gra-600);font-size:0.9rem">
                <?= $trening['sted_navn'] ? h($trening['sted_navn']) . ' &nbsp;·&nbsp; ' : '' ?>
                <?= count($deltakere) ?> deltakere
            </p>
        </div>
        <div class="knapp-rad" style="margin-top:0;flex-wrap:wrap">
            <?php
            $del_url = rtrim(APP_URL, '/') . '/' . aktiv_lag()['slug'] . '/rekker/vis?trening_id=' . $trening_id;
            ?>
            <button class="knapp knapp--sekunder" id="del-lenke-knapp"
                    onclick="navigator.clipboard.writeText(<?= h(json_encode($del_url)) ?>).then(()=>{this.textContent='✓ Lenke kopiert!';setTimeout(()=>{this.textContent='Del lenke'},2000)})">
                Del lenke
            </button>
            <?php if ($kan_redigere): ?>
            <a href="<?= url($er_kamp_vis ? 'rekker/kamp-rediger' : 'rekker/rediger') ?>?trening_id=<?= $trening_id ?>" class="knapp knapp--sekunder">Rediger</a>
            <a href="<?= url('rekker/sjekkinn') ?>?trening_id=<?= $trening_id ?>" class="knapp knapp--sekunder"><?= h(t('meny_sjekkinn')) ?></a>
            <?php if ($result && $trening['spond_event_id'] && innstilling('spond_epost', '')): ?>
            <form method="post" action="<?= url('rekker/spond-del') ?>" style="display:inline">
                <?= csrf_felt() ?>
                <input type="hidden" name="trening_id" value="<?= $trening_id ?>">
                <input type="hidden" name="fra" value="vis">
                <button type="submit" class="knapp knapp--sekunder"
                        onclick="return confirm('<?= $trening['spond_rekker_message_id'] ? 'Oppdater rekker-lenke i Spond?' : 'Send rekker-lenke til Spond?' ?>')"
                        <?= $trening['spond_rekker_message_id'] ? 'title="Erstatter tidligere sendt melding"' : '' ?>>
                    📣 <?= $trening['spond_rekker_message_id'] ? 'Oppdater i Spond' : 'Del i Spond' ?>
                </button>
            </form>
            <?php endif; ?>
            <?php endif; ?>
            <?php if (er_innlogget()): ?>
            <a href="<?= url('rekker') ?>" class="knapp knapp--sekunder">← Tilbake</a>
            <?php endif; ?>
        </div>
    </div>

    <?php resultat_boks($trening, resultat_hent($trening_id), 'rekker/vis', $kan_redigere, $lag_a_navn, $lag_b_navn); ?>

    <?php if (!$result): ?>
        <div class="kort" style="text-align:center;padding:2rem">
            <p style="color:var(--gra-600)">Ingen rekker er satt opp for denne aktiviteten ennå.</p>
        </div>
    <?php elseif ($er_kamp_vis): ?>

    <?php
    // Kamp-visning: enkeltlag, rekker stablet vertikalt
    // Hent kamp-rekker (lag_id=1) fra DB direkte
    $kamp_rekker_vis = $pdo->prepare('SELECT * FROM rekker WHERE trening_id = ? AND lag_id = 1 ORDER BY rekke_nr');
    $kamp_rekker_vis->execute([$trening_id]);
    $kamp_rekker_vis = $kamp_rekker_vis->fetchAll();

    $kamp_keeper_vis = null;
    foreach ($kamp_rekker_vis as $kr) {
        if ($kr['keeper'] && isset($alle_sp_indeks[(int)$kr['keeper']])) {
            $kamp_keeper_vis = $alle_sp_indeks[(int)$kr['keeper']];
        }
    }
    ?>

    <?php if ($kamp_keeper_vis): ?>
    <div class="kort" style="margin-bottom:1rem;padding:var(--gap-m) var(--gap-l)">
        <div style="display:flex;align-items:center;gap:var(--gap-m)">
            <div class="keeper-etikett">Keeper</div>
            <div class="spiller-brikke" style="pointer-events:none">
                <?= spiller_avatar_html($kamp_keeper_vis['bilde'] ?? null, $visningsnavn[$kamp_keeper_vis['id']] ?? $kamp_keeper_vis['fornavn'], 22) ?>
                <span class="posisjon-slot__navn"><?= h($visningsnavn[$kamp_keeper_vis['id']] ?? $kamp_keeper_vis['fornavn']) ?></span>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <?php foreach ($kamp_rekker_vis as $kr):
        $nr = (int)$kr['rekke_nr'];
    ?>
    <div class="lag-kolonne" style="margin-bottom:1rem">
        <div class="lag-header"><span>Rekke <?= $nr ?></span></div>
        <div class="rekke-seksjon">
            <div class="posisjon-rad" style="margin-bottom:var(--gap-s)">
                <?php foreach (['venstre_wing', 'senter', 'hoeyre_wing'] as $pos): ?>
                <?php $spiller = $kr[$pos] ? ($alle_sp_indeks[(int)$kr[$pos]] ?? null) : null; ?>
                <div class="posisjon-slot <?= $spiller ? 'har-spiller' : '' ?>" style="pointer-events:none">
                    <div class="posisjon-slot__etikett"><?= h($posisjoner[$pos]) ?></div>
                    <?php if ($spiller): ?>
                        <div class="spiller-brikke">
                            <?= spiller_avatar_html($spiller['bilde'] ?? null, $visningsnavn[$spiller['id']] ?? $spiller['fornavn'], 22) ?>
                            <?php if ($spiller['draktnummer'] ?? null): ?><span style="font-size:0.68rem;color:var(--gra-400);font-weight:600;white-space:nowrap">#<?= (int)$spiller['draktnummer'] ?></span><?php endif; ?>
                            <span class="posisjon-slot__navn"><?= h($visningsnavn[$spiller['id']] ?? $spiller['fornavn']) ?></span>
                        </div>
                    <?php else: ?><div class="posisjon-slot__navn" style="color:var(--gra-200)">–</div><?php endif; ?>
                </div>
                <?php endforeach; ?>
            </div>
            <div class="posisjon-rad posisjon-rad--to">
                <?php foreach (['venstre_back', 'hoeyre_back'] as $pos): ?>
                <?php $spiller = $kr[$pos] ? ($alle_sp_indeks[(int)$kr[$pos]] ?? null) : null; ?>
                <div class="posisjon-slot <?= $spiller ? 'har-spiller' : '' ?>" style="pointer-events:none">
                    <div class="posisjon-slot__etikett"><?= h($posisjoner[$pos]) ?></div>
                    <?php if ($spiller): ?>
                        <div class="spiller-brikke">
                            <?= spiller_avatar_html($spiller['bilde'] ?? null, $visningsnavn[$spiller['id']] ?? $spiller['fornavn'], 22) ?>
                            <?php if ($spiller['draktnummer'] ?? null): ?><span style="font-size:0.68rem;color:var(--gra-400);font-weight:600;white-space:nowrap">#<?= (int)$spiller['draktnummer'] ?></span><?php endif; ?>
                            <span class="posisjon-slot__navn"><?= h($visningsnavn[$spiller['id']] ?? $spiller['fornavn']) ?></span>
                        </div>
                    <?php else: ?><div class="posisjon-slot__navn" style="color:var(--gra-200)">–</div><?php endif; ?>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
    <?php endforeach; ?>

    <?php if (!empty($result['ventesone'])): ?>
    <div class="ventesone">
        <div class="ventesone__tittel">Ventesone</div>
        <div class="ventesone__liste">
            <?php foreach ($result['ventesone'] as $s): ?>
                <div class="spiller-brikke" style="pointer-events:none">
                    <?= h($visningsnavn[$s['id']] ?? $s['fornavn']) ?>
                    
                </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>

    <?php else: // Trening-visning: to lag side om side ?>

    <div class="rekke-wrapper rekke-wrapper--vis">
        <?php foreach ($result['lag'] as $lag): ?>
        <div class="lag-kolonne">
            <div class="lag-header">
                <span><?= h($lag['navn']) ?></span>
            </div>

            <?php foreach ([2, 1] as $nr): ?>
            <?php $rekke = $lag['rekker'][$nr] ?? []; ?>
            <div class="rekke-seksjon">
                <div class="rekke-etikett">Rekke <?= $nr ?></div>
                <div class="posisjon-rad" style="margin-bottom:var(--gap-s)">
                    <?php foreach (['venstre_wing', 'senter', 'hoeyre_wing'] as $pos): ?>
                    <?php $spiller = $rekke[$pos] ?? null; ?>
                    <div class="posisjon-slot <?= $spiller ? 'har-spiller' : '' ?>" style="pointer-events:none">
                        <div class="posisjon-slot__etikett"><?= h($posisjoner[$pos]) ?></div>
                        <?php if ($spiller): ?>
                            <div class="spiller-brikke">
                                <span class="posisjon-slot__navn"><?= h($visningsnavn[$spiller['id']] ?? $spiller['fornavn']) ?></span>
                                
                            </div>
                        <?php else: ?>
                            <div class="posisjon-slot__navn" style="color:var(--gra-200)">–</div>
                        <?php endif; ?>
                    </div>
                    <?php endforeach; ?>
                </div>
                <div class="posisjon-rad posisjon-rad--to">
                    <?php foreach (['venstre_back', 'hoeyre_back'] as $pos): ?>
                    <?php $spiller = $rekke[$pos] ?? null; ?>
                    <div class="posisjon-slot <?= $spiller ? 'har-spiller' : '' ?>" style="pointer-events:none">
                        <div class="posisjon-slot__etikett"><?= h($posisjoner[$pos]) ?></div>
                        <?php if ($spiller): ?>
                            <div class="spiller-brikke">
                                <span class="posisjon-slot__navn"><?= h($visningsnavn[$spiller['id']] ?? $spiller['fornavn']) ?></span>
                                
                            </div>
                        <?php else: ?>
                            <div class="posisjon-slot__navn" style="color:var(--gra-200)">–</div>
                        <?php endif; ?>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endforeach; ?>

            <div class="keeper-slot">
                <?php $keeper = $lag['keeper'] ?? null; ?>
                <div class="keeper-etikett">Keeper</div>
                <div class="posisjon-slot <?= $keeper ? 'har-spiller' : '' ?>" style="pointer-events:none;min-width:120px">
                    <?php if ($keeper): ?>
                        <div class="spiller-brikke">
                            <?= spiller_avatar_html($keeper['bilde'] ?? null, $visningsnavn[$keeper['id']] ?? $keeper['fornavn'], 22) ?>
                            <span class="posisjon-slot__navn"><?= h($visningsnavn[$keeper['id']] ?? $keeper['fornavn']) ?></span>
                        </div>
                    <?php else: ?>
                        <div class="posisjon-slot__navn" style="color:var(--gra-200)">–</div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>

    <?php if (!empty($result['ventesone'])): ?>
    <div class="ventesone">
        <div class="ventesone__tittel">Ventesone</div>
        <div class="ventesone__liste">
            <?php foreach ($result['ventesone'] as $s): ?>
                <div class="spiller-brikke" style="pointer-events:none">
                    <?= h($visningsnavn[$s['id']] ?? $s['fornavn']) ?>
                    
                </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>

    <?php endif; ?>
</div>
<?php require __DIR__ . '/../../../includes/footer.php'; ?>
