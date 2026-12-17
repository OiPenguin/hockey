<?php
declare(strict_types=1);
krev_rolle(1);
$kan_redigere = har_rolle(2);

$pdo    = db();
$lag_id = aktiv_lag_id();
$trening_id = (int)($_GET['trening_id'] ?? $_POST['trening_id'] ?? 0);

if (!$trening_id) {
    flash_sett('feil', 'Ingen kamp-ID oppgitt.');
    redirect('rekker/kamper');
}

// POST: Legg til mål
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['handling'] ?? '') === 'legg_til_maal' && $kan_redigere) {
    csrf_verifiser();
    $spiller_id = (int)($_POST['spiller_id'] ?? 0);
    $assist1_id = (int)($_POST['assist1_id'] ?? 0) ?: null;
    $assist2_id = (int)($_POST['assist2_id'] ?? 0) ?: null;
    $periode    = (int)($_POST['periode'] ?? 0) ?: null;
    if ($spiller_id) {
        $pdo->prepare(
            'INSERT INTO kamp_mal (trening_id, spiller_id, assist1_id, assist2_id, periode) VALUES (?, ?, ?, ?, ?)'
        )->execute([$trening_id, $spiller_id, $assist1_id, $assist2_id, $periode]);
        flash_sett('ok', 'Mål registrert.');
    }
    redirect('rekker/kamp-maal?trening_id=' . $trening_id);
}

// POST: Slett mål
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['handling'] ?? '') === 'slett_maal' && $kan_redigere) {
    csrf_verifiser();
    $maal_id = (int)($_POST['maal_id'] ?? 0);
    if ($maal_id) {
        $pdo->prepare('DELETE FROM kamp_mal WHERE id = ? AND trening_id = ?')
            ->execute([$maal_id, $trening_id]);
        flash_sett('ok', 'Mål slettet.');
    }
    redirect('rekker/kamp-maal?trening_id=' . $trening_id);
}

// POST: Lagre resultat manuelt
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['handling'] ?? '') === 'lagre_resultat' && $kan_redigere) {
    csrf_verifiser();
    $lag_a_maal = max(0, (int)($_POST['lag_a_maal'] ?? 0));
    $lag_b_maal = max(0, (int)($_POST['lag_b_maal'] ?? 0));
    $sjekk = $pdo->prepare('SELECT id FROM treningsresultat WHERE trening_id = ?');
    $sjekk->execute([$trening_id]);
    if ($sjekk->fetch()) {
        $pdo->prepare("UPDATE treningsresultat SET lag_a_maal = ?, lag_b_maal = ?, registrert = datetime('now','localtime') WHERE trening_id = ?")
            ->execute([$lag_a_maal, $lag_b_maal, $trening_id]);
    } else {
        $pdo->prepare('INSERT INTO treningsresultat (trening_id, lag_a_maal, lag_b_maal) VALUES (?, ?, ?)')
            ->execute([$trening_id, $lag_a_maal, $lag_b_maal]);
    }
    flash_sett('ok', 'Resultat lagret.');
    redirect('rekker/kamp-maal?trening_id=' . $trening_id);
}

$trening_stmt = $pdo->prepare(
    "SELECT t.*, s.navn AS sted_navn FROM treninger t
     LEFT JOIN steder s ON s.id = t.sted_id
     WHERE t.id = ? AND t.lag_id = ? AND t.type = 'kamp'"
);
$trening_stmt->execute([$trening_id, $lag_id]);
$trening = $trening_stmt->fetch();
if (!$trening) {
    flash_sett('feil', 'Kamp ikke funnet.');
    redirect('rekker/kamper');
}

// Registered goals with player names
$maal_stmt = $pdo->prepare("
    SELECT km.id, km.periode, km.spiller_id, km.assist1_id, km.assist2_id,
           COALESCE(s.visningsnavn, s.fornavn || ' ' || s.etternavn) AS scorer_navn,
           COALESCE(s1.visningsnavn, s1.fornavn || ' ' || s1.etternavn) AS assist1_navn,
           COALESCE(s2.visningsnavn, s2.fornavn || ' ' || s2.etternavn) AS assist2_navn
    FROM kamp_mal km
    JOIN spillere s ON s.id = km.spiller_id
    LEFT JOIN spillere s1 ON s1.id = km.assist1_id
    LEFT JOIN spillere s2 ON s2.id = km.assist2_id
    WHERE km.trening_id = ?
    ORDER BY km.id
");
$maal_stmt->execute([$trening_id]);
$maal_liste = $maal_stmt->fetchAll();

// Deltakere for dropdowns
$deltakere_stmt = $pdo->prepare(
    "SELECT s.id, COALESCE(s.visningsnavn, s.fornavn || ' ' || s.etternavn) AS navn, ls.posisjon1
     FROM spillere s
     JOIN lag_spillere ls ON ls.spiller_id = s.id AND ls.lag_id = ?
     JOIN deltakelse d ON d.spiller_id = s.id AND d.trening_id = ?
     WHERE s.aktiv = 1 AND ls.aktiv = 1
     ORDER BY s.etternavn, s.fornavn"
);
$deltakere_stmt->execute([$lag_id, $trening_id]);
$deltakere = $deltakere_stmt->fetchAll();

// Existing result
$res_stmt = $pdo->prepare('SELECT * FROM treningsresultat WHERE trening_id = ?');
$res_stmt->execute([$trening_id]);
$treningsresultat = $res_stmt->fetch() ?: null;

$ant_maal = count($maal_liste);

$sidetittel = 'Registrer mål';
require __DIR__ . '/../../../includes/header.php';
?>
<div class="side-innhold side-innhold--bred">
    <div class="admin-layout">
        <?php require __DIR__ . '/../../../views/admin/sidemeny.php'; ?>
        <div>

    <div class="sidetopp">
        <h1 class="sidetopp__tittel">Mål og assist</h1>
        <a href="<?= url('rekker/kamper') ?>" class="knapp knapp--sekunder">← Kamper</a>
    </div>

    <!-- Kamp-info -->
    <div class="kort" style="margin-bottom:1.5rem">
        <div style="display:flex;align-items:center;gap:1.5rem;flex-wrap:wrap">
            <div>
                <span style="font-size:0.8rem;color:var(--gra-500);text-transform:uppercase;letter-spacing:.05em">Dato</span><br>
                <strong><?= h(dato_no($trening['dato'])) ?></strong>
            </div>
            <?php if ($trening['motstander']): ?>
            <div>
                <span style="font-size:0.8rem;color:var(--gra-500);text-transform:uppercase;letter-spacing:.05em">Motstander</span><br>
                <strong><?= h($trening['motstander']) ?></strong>
            </div>
            <?php endif; ?>
            <?php if ($trening['sted_navn']): ?>
            <div>
                <span style="font-size:0.8rem;color:var(--gra-500);text-transform:uppercase;letter-spacing:.05em">Sted</span><br>
                <strong><?= h($trening['sted_navn']) ?></strong>
            </div>
            <?php endif; ?>
            <div>
                <span style="font-size:0.8rem;color:var(--gra-500);text-transform:uppercase;letter-spacing:.05em">Mål registrert</span><br>
                <strong><?= $ant_maal ?></strong>
            </div>
            <?php if ($treningsresultat): ?>
            <div>
                <span style="font-size:0.8rem;color:var(--gra-500);text-transform:uppercase;letter-spacing:.05em">Resultat</span><br>
                <strong style="font-size:1.2rem"><?= (int)$treningsresultat['lag_a_maal'] ?> – <?= (int)$treningsresultat['lag_b_maal'] ?></strong>
                <?php if ($trening['motstander']): ?>
                    <span style="font-size:0.8rem;color:var(--gra-500)">mot <?= h($trening['motstander']) ?></span>
                <?php endif; ?>
            </div>
            <?php endif; ?>
            <div style="margin-left:auto">
                <a href="<?= url('rekker/rediger') ?>?trening_id=<?= $trening_id ?>" class="knapp knapp--sekunder knapp--liten">Se rekker</a>
            </div>
        </div>
    </div>

    <div style="display:grid;grid-template-columns:1fr 1fr;gap:1.5rem;align-items:start">

        <!-- Målliste -->
        <div>
            <div class="kort">
                <div class="kort__tittel">Registrerte mål (<?= $ant_maal ?>)</div>
                <?php if (empty($maal_liste)): ?>
                    <p style="color:var(--gra-500);font-size:0.9rem;margin-top:0.75rem">Ingen mål registrert ennå.</p>
                <?php else: ?>
                    <div class="tabell-wrapper" style="margin-top:0.75rem">
                        <table class="tabell tabell--kompakt">
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>Scorer</th>
                                    <th>Assist 1</th>
                                    <th>Assist 2</th>
                                    <th>Per.</th>
                                    <?php if ($kan_redigere): ?><th></th><?php endif; ?>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($maal_liste as $i => $m): ?>
                                <tr>
                                    <td style="color:var(--gra-500)"><?= $i + 1 ?></td>
                                    <td><strong><?= h($m['scorer_navn']) ?></strong></td>
                                    <td><?= $m['assist1_navn'] ? h($m['assist1_navn']) : '<span style="color:var(--gra-400)">–</span>' ?></td>
                                    <td><?= $m['assist2_navn'] ? h($m['assist2_navn']) : '<span style="color:var(--gra-400)">–</span>' ?></td>
                                    <td><?= $m['periode'] ?? '<span style="color:var(--gra-400)">–</span>' ?></td>
                                    <?php if ($kan_redigere): ?>
                                    <td>
                                        <form method="POST" style="display:inline">
                                            <?= csrf_felt() ?>
                                            <input type="hidden" name="handling" value="slett_maal">
                                            <input type="hidden" name="trening_id" value="<?= $trening_id ?>">
                                            <input type="hidden" name="maal_id" value="<?= $m['id'] ?>">
                                            <button type="submit" class="knapp knapp--fare knapp--liten"
                                                    data-slett-bekreft="Slett mål av <?= h($m['scorer_navn']) ?>?">×</button>
                                        </form>
                                    </td>
                                    <?php endif; ?>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Resultat -->
            <?php if ($kan_redigere): ?>
            <div class="kort" id="resultat" style="margin-top:1rem">
                <div class="kort__tittel">Registrer resultat</div>
                <form method="POST" style="margin-top:0.75rem">
                    <?= csrf_felt() ?>
                    <input type="hidden" name="handling" value="lagre_resultat">
                    <input type="hidden" name="trening_id" value="<?= $trening_id ?>">
                    <div class="felt-rad">
                        <div class="felt">
                            <label>Våre mål</label>
                            <input type="number" name="lag_a_maal" min="0" style="max-width:80px"
                                   value="<?= $treningsresultat ? (int)$treningsresultat['lag_a_maal'] : $ant_maal ?>">
                        </div>
                        <div class="felt">
                            <label><?= $trening['motstander'] ? h($trening['motstander']) : 'Motstander' ?>s mål</label>
                            <input type="number" name="lag_b_maal" min="0" style="max-width:80px"
                                   value="<?= $treningsresultat ? (int)$treningsresultat['lag_b_maal'] : 0 ?>">
                        </div>
                    </div>
                    <button type="submit" class="knapp knapp--primaer">Lagre resultat</button>
                </form>
            </div>
            <?php endif; ?>
        </div>

        <!-- Legg til mål -->
        <?php if ($kan_redigere): ?>
        <div class="kort">
            <div class="kort__tittel">Legg til mål</div>
            <?php if (empty($deltakere)): ?>
                <p style="color:var(--gra-500);font-size:0.9rem;margin-top:0.75rem">
                    Ingen deltakere registrert for denne kampen.
                    <a href="<?= url('rekker/rediger') ?>?trening_id=<?= $trening_id ?>">Legg til via rekker-editoren.</a>
                </p>
            <?php else: ?>
            <form method="POST" style="margin-top:0.75rem">
                <?= csrf_felt() ?>
                <input type="hidden" name="handling" value="legg_til_maal">
                <input type="hidden" name="trening_id" value="<?= $trening_id ?>">

                <div class="felt">
                    <label for="spiller_id">Scorer *</label>
                    <select id="spiller_id" name="spiller_id" required>
                        <option value="">– Velg spiller –</option>
                        <?php foreach ($deltakere as $d): ?>
                            <option value="<?= $d['id'] ?>"><?= h($d['navn']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="felt">
                    <label for="assist1_id">Assist 1</label>
                    <select id="assist1_id" name="assist1_id">
                        <option value="">– Ingen –</option>
                        <?php foreach ($deltakere as $d): ?>
                            <option value="<?= $d['id'] ?>"><?= h($d['navn']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="felt">
                    <label for="assist2_id">Assist 2</label>
                    <select id="assist2_id" name="assist2_id">
                        <option value="">– Ingen –</option>
                        <?php foreach ($deltakere as $d): ?>
                            <option value="<?= $d['id'] ?>"><?= h($d['navn']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="felt">
                    <label for="periode">Periode</label>
                    <input type="number" id="periode" name="periode" min="1" max="9"
                           style="max-width:80px" placeholder="1–3">
                </div>

                <button type="submit" class="knapp knapp--primaer">Legg til mål</button>
            </form>
            <?php endif; ?>
        </div>
        <?php endif; ?>

    </div>

        </div>
    </div>
</div>
<?php require __DIR__ . '/../../../includes/footer.php'; ?>
