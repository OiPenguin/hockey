<?php
declare(strict_types=1);

if (er_innlogget() && har_rolle(2)) {
    redirect('admin');
}

$sidenavn    = innstilling('sitenavn', 'Hockey-app');
$slogan      = innstilling('slogan', '');
$pdo         = db();
$lag_id      = aktiv_lag_id();
$redir_param = $_GET['redir'] ?? '';
$logg_inn_url = url('logg-inn') . ($redir_param ? '?redir=' . urlencode($redir_param) : '');

// Hent siste 3 treninger – kun for innloggede
$siste = [];
if (er_innlogget()) {
    $siste_stmt = $pdo->prepare(
        "SELECT t.dato, t.starttid, t.type, t.motstander, s.navn AS sted_navn,
                COUNT(d.id) AS antall
         FROM treninger t
         LEFT JOIN steder s ON s.id = t.sted_id
         LEFT JOIN deltakelse d ON d.trening_id = t.id
         WHERE t.lag_id = ?
         GROUP BY t.id
         ORDER BY t.dato DESC
         LIMIT 3"
    );
    $siste_stmt->execute([$lag_id]);
    $siste = $siste_stmt->fetchAll();
}

$sidetittel = $sidenavn;
require __DIR__ . '/../includes/header.php';
?>
<div class="hoved-innhold">

    <!-- Hero -->
    <div class="hjem-hero">
        <h1 class="hjem-hero__tittel"><?= h($sidenavn) ?></h1>
        <?php if ($slogan): ?>
            <p class="hjem-hero__slogan"><?= h($slogan) ?></p>
        <?php else: ?>
            <p class="hjem-hero__slogan">Rekker, kamper og statistikk for amatørishockey</p>
        <?php endif; ?>

        <?php if (!er_innlogget()): ?>
            <a href="<?= $logg_inn_url ?>" class="knapp knapp--primaer knapp--stor" style="margin-top:0.5rem">Logg inn</a>
        <?php else: ?>
            <div class="knapp-rad" style="justify-content:center;margin-top:0.5rem">
                <?php foreach (last_moduler() as $id => $modul): ?>
                    <?php if (!modul_aktiv($id) || !isset($modul['nav'])) continue; ?>
                    <a href="<?= url(h($modul['nav']['url'])) ?>" class="knapp knapp--primaer knapp--stor">
                        <?= h($modul['nav']['tittel']) ?>
                    </a>
                <?php endforeach; ?>
                <?php if (har_rolle(2)): ?>
                    <a href="<?= url('admin') ?>" class="knapp knapp--sekunder">Adminpanel</a>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>

    <!-- Hva er dette? -->
    <div style="max-width:900px;margin:0 auto;padding:0 1rem 2rem">

        <?php if (!er_innlogget()): ?>
        <!-- Funksjoner: 2×2 -->
        <div style="display:grid;grid-template-columns:repeat(2,1fr);gap:1.25rem;margin-bottom:3rem">

            <div class="kort" style="text-align:center">
                <div style="font-size:2rem;margin-bottom:0.5rem">🏒</div>
                <div style="font-weight:700;margin-bottom:0.4rem">Automatiske rekker</div>
                <p style="font-size:0.9rem;color:var(--gra-600);margin:0">
                    Koble til Spond – rekker settes opp automatisk basert på nivå og foretrukket posisjon, og justeres når deltakerlisten endres.
                </p>
            </div>

            <div class="kort" style="text-align:center">
                <div style="font-size:2rem;margin-bottom:0.5rem">🔗</div>
                <div style="font-weight:700;margin-bottom:0.4rem">Spond-integrasjon</div>
                <p style="font-size:0.9rem;color:var(--gra-600);margin:0">
                    Hent treninger og deltakere direkte fra Spond. Synkroniser spillerlisten og importer kamper uten manuelt arbeid.
                </p>
            </div>

            <div class="kort" style="text-align:center">
                <div style="font-size:2rem;margin-bottom:0.5rem">⚡</div>
                <div style="font-weight:700;margin-bottom:0.4rem">Kampregistrering</div>
                <p style="font-size:0.9rem;color:var(--gra-600);margin:0">
                    Registrer motstander, resultat, målskårere og assists. Hold styr på kampdata sesong for sesong.
                </p>
            </div>

            <div class="kort" style="text-align:center">
                <div style="font-size:2rem;margin-bottom:0.5rem">📊</div>
                <div style="font-weight:700;margin-bottom:0.4rem">Statistikk</div>
                <p style="font-size:0.9rem;color:var(--gra-600);margin:0">
                    Treningsfremmøte, kampstatistikk (mål, assist, poeng) og seier/tap – per spiller og per sesong.
                </p>
            </div>

        </div>
        <?php endif; ?>

        <!-- Siste aktivitet -->
        <?php if (!empty($siste)): ?>
        <div class="kort" style="margin-bottom:2rem">
            <div class="kort__tittel">Siste aktivitet</div>
            <div class="tabell-wrapper" style="margin-top:0.75rem">
                <table class="tabell tabell--kompakt">
                    <thead>
                        <tr>
                            <th>Dato</th>
                            <th>Type</th>
                            <th>Sted</th>
                            <th>Deltakere</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($siste as $t): ?>
                        <tr>
                            <td><?= h(dato_no($t['dato'])) ?></td>
                            <td>
                                <?php if ($t['type'] === 'kamp'): ?>
                                    <span class="merke merke--adv">Kamp</span>
                                    <?php if ($t['motstander']): ?> <?= h($t['motstander']) ?><?php endif; ?>
                                <?php else: ?>
                                    Trening
                                <?php endif; ?>
                            </td>
                            <td><?= $t['sted_navn'] ? h($t['sted_navn']) : '<span style="color:var(--gra-400)">–</span>' ?></td>
                            <td><?= (int)$t['antall'] ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php endif; ?>

        <?php if (!er_innlogget()): ?>
        <div style="text-align:center;padding:2rem 0">
            <p style="color:var(--gra-500);margin-bottom:1rem">Administrasjon krever innlogging</p>
            <a href="<?= $logg_inn_url ?>" class="knapp knapp--primaer">Logg inn</a>
        </div>
        <?php endif; ?>

    </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
