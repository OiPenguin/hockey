<?php
declare(strict_types=1);
krev_rolle(2);

$pdo    = db();
$lag_id = aktiv_lag_id();
$lag    = aktiv_lag();

// Sjekk status for hvert steg
$ant_spillere = (int)$pdo->prepare('SELECT COUNT(*) FROM lag_spillere WHERE lag_id = ? AND aktiv = 1')
    ->execute([$lag_id]) ? (int)$pdo->prepare('SELECT COUNT(*) FROM lag_spillere WHERE lag_id = ? AND aktiv = 1')
    ->execute([$lag_id]) : 0;

$sp_stmt = $pdo->prepare('SELECT COUNT(*) FROM lag_spillere WHERE lag_id = ? AND aktiv = 1');
$sp_stmt->execute([$lag_id]);
$ant_spillere = (int)$sp_stmt->fetchColumn();

$st_stmt = $pdo->prepare('SELECT COUNT(*) FROM steder WHERE aktiv = 1 AND (lag_id IS NULL OR lag_id = ?)');
$st_stmt->execute([$lag_id]);
$ant_steder = (int)$st_stmt->fetchColumn();

$tr_stmt = $pdo->prepare("SELECT COUNT(*) FROM treninger WHERE lag_id = ? AND type = 'trening'");
$tr_stmt->execute([$lag_id]);
$ant_treninger = (int)$tr_stmt->fetchColumn();

$rek_stmt = $pdo->prepare('SELECT COUNT(*) FROM rekker r JOIN treninger t ON t.id = r.trening_id WHERE t.lag_id = ?');
$rek_stmt->execute([$lag_id]);
$ant_rekker = (int)$rek_stmt->fetchColumn();

$standard_sted_ok = (int)innstilling('standard_sted_id', '0') > 0;

$steg = [
    [
        'nr' => 1,
        'tittel' => 'Legg til spillere',
        'ferdig' => $ant_spillere > 0,
        'info' => $ant_spillere > 0 ? "$ant_spillere spillere registrert." : 'Ingen spillere registrert ennå.',
        'lenker' => [
            ['url' => 'admin/import',   'tekst' => 'Importer fra Spond (xlsx/tekst)'],
            ['url' => 'admin/spillere', 'tekst' => 'Se og rediger spillerliste'],
        ],
        'hint' => 'Importer spillerlisten fra Spond (xlsx) eller lim inn navn. Legg til nivå (1–10) og posisjon for best mulig rekker.',
    ],
    [
        'nr' => 2,
        'tittel' => 'Legg til treningssted',
        'ferdig' => $ant_steder > 0,
        'info' => $ant_steder > 0 ? "$ant_steder sted(er) registrert." : 'Ingen steder registrert ennå.',
        'lenker' => [
            ['url' => 'admin/steder', 'tekst' => 'Treningssteder'],
        ],
        'hint' => 'Legg til ishallen eller anlegget dere bruker. Sett den som standard så forhåndsvelges stedet ved nye treninger.',
    ],
    [
        'nr' => 3,
        'tittel' => 'Sett standard treningssted',
        'ferdig' => $standard_sted_ok,
        'info' => $standard_sted_ok ? 'Standard sted er satt.' : 'Ingen standard satt ennå.',
        'lenker' => $ant_steder > 0 ? [
            ['url' => 'admin/steder', 'tekst' => 'Treningssteder – sett standard'],
        ] : [],
        'hint' => 'Klikk "Sett standard" på ditt vanligste treningssted. Det forhåndsvelges da automatisk ved nye treninger og kamper.',
    ],
    [
        'nr' => 4,
        'tittel' => 'Opprett første trening',
        'ferdig' => $ant_treninger > 0,
        'info' => $ant_treninger > 0 ? "$ant_treninger trening(er) registrert." : 'Ingen treninger ennå.',
        'lenker' => [
            ['url' => 'rekker/ny', 'tekst' => 'Ny trening'],
        ],
        'hint' => 'Opprett en trening med dato og sted. Lim inn deltakerlisten fra Spond direkte – spillerne matches automatisk.',
    ],
    [
        'nr' => 5,
        'tittel' => 'Sett opp rekker',
        'ferdig' => $ant_rekker > 0,
        'info' => $ant_rekker > 0 ? 'Rekker er satt opp for minst én trening.' : 'Ingen lagrede rekker ennå.',
        'lenker' => [
            ['url' => 'rekker', 'tekst' => 'Treningsoversikt'],
        ],
        'hint' => 'Åpne en trening og klikk "Sett opp rekker". Rekker genereres automatisk – du kan justere ved å dra spillere mellom posisjoner.',
    ],
];

$ant_ferdig = count(array_filter(array_column($steg, 'ferdig')));
$alle_ferdig = $ant_ferdig === count($steg);

$sidetittel = 'Kom i gang';
require __DIR__ . '/../../includes/header.php';
?>
<div class="side-innhold side-innhold--bred">
    <div class="admin-layout">

        <?php require __DIR__ . '/sidemeny.php'; ?>

        <div>
            <div class="sidetopp">
                <h1 class="sidetopp__tittel">Kom i gang</h1>
                <span class="merke merke--gra"><?= $ant_ferdig ?>/<?= count($steg) ?> steg fullført</span>
            </div>

            <?php if ($alle_ferdig): ?>
            <div class="melding melding--ok" style="margin-bottom:1.5rem">
                Alt er satt opp. Laget er klart til bruk!
                <a href="<?= url('rekker') ?>" style="margin-left:0.75rem" class="knapp knapp--sekunder knapp--liten">Åpne treninger</a>
            </div>
            <?php else: ?>
            <p style="color:var(--gra-600);margin-bottom:1.5rem">Følg stegene nedenfor for å sette opp <strong><?= h($lag['navn'] ?? 'laget') ?></strong>.</p>
            <?php endif; ?>

            <?php foreach ($steg as $s): ?>
            <div class="kort" style="margin-bottom:1rem">
                <div style="display:flex;align-items:center;gap:1rem">
                    <div style="flex-shrink:0;width:36px;height:36px;border-radius:50%;background:<?= $s['ferdig'] ? 'var(--farge-ok,#1a7a4a)' : 'var(--gra-200)' ?>;color:<?= $s['ferdig'] ? '#fff' : 'var(--gra-500)' ?>;font-weight:700;font-size:1rem;display:flex;align-items:center;justify-content:center">
                        <?= $s['ferdig'] ? '✓' : $s['nr'] ?>
                    </div>
                    <div style="flex:1">
                        <div style="font-weight:700;font-size:1rem<?= $s['ferdig'] ? ';color:var(--gra-500)' : '' ?>">
                            <?= h($s['tittel']) ?>
                            <?php if ($s['ferdig']): ?>
                                <span style="font-size:0.8rem;font-weight:normal;color:var(--gra-500);margin-left:0.5rem"><?= h($s['info']) ?></span>
                            <?php endif; ?>
                        </div>
                        <?php if (!$s['ferdig']): ?>
                            <p style="font-size:0.875rem;color:var(--gra-600);margin:0.25rem 0 0"><?= h($s['hint']) ?></p>
                        <?php endif; ?>
                    </div>
                    <?php if (!$s['ferdig'] && !empty($s['lenker'])): ?>
                    <div style="flex-shrink:0">
                        <?php foreach ($s['lenker'] as $lenke): ?>
                            <a href="<?= url($lenke['url']) ?>" class="knapp knapp--primaer knapp--liten" style="display:block;margin-bottom:0.3rem;white-space:nowrap"><?= h($lenke['tekst']) ?></a>
                        <?php endforeach; ?>
                    </div>
                    <?php elseif ($s['ferdig'] && !empty($s['lenker'])): ?>
                    <div style="flex-shrink:0">
                        <a href="<?= url($s['lenker'][0]['url']) ?>" class="knapp knapp--sekunder knapp--liten" style="white-space:nowrap"><?= h($s['lenker'][0]['tekst']) ?></a>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
            <?php endforeach; ?>

            <div class="kort" style="margin-top:1.5rem;background:var(--gra-50)">
                <div class="kort__tittel">Hjelp og veiledning</div>
                <div class="knapp-rad" style="margin-top:0.5rem">
                    <a href="<?= url('admin/hjelp') ?>" class="knapp knapp--sekunder">Hjelp og dokumentasjon</a>
                    <a href="<?= url('rekker/regler') ?>" class="knapp knapp--sekunder">Rekke-regler</a>
                </div>
            </div>

        </div>
    </div>
</div>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
