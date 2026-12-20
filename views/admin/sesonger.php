<?php
declare(strict_types=1);
krev_rolle(2);

$pdo    = db();
$lag_id = aktiv_lag_id();
$feil   = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verifiser();
    $handling = $_POST['handling'] ?? '';

    if ($handling === 'opprett') {
        $navn  = trim($_POST['navn'] ?? '');
        $fra   = $_POST['start_dato'] ?? '';
        $til   = $_POST['slutt_dato'] ?? '';
        if (!$navn || !$fra || !$til) {
            $feil[] = 'Alle felt er påkrevd.';
        } elseif ($fra >= $til) {
            $feil[] = 'Startdato må være før sluttdato.';
        } else {
            $pdo->prepare('INSERT INTO sesonger (lag_id, navn, start_dato, slutt_dato) VALUES (?, ?, ?, ?)')
                ->execute([$lag_id, $navn, $fra, $til]);
            flash_sett('ok', "Sesong «{$navn}» opprettet.");
            redirect('admin/sesonger');
        }

    } elseif ($handling === 'aktiver') {
        $id = (int)($_POST['sesong_id'] ?? 0);
        $pdo->prepare('UPDATE sesonger SET aktiv = 0 WHERE lag_id = ?')->execute([$lag_id]);
        $pdo->prepare('UPDATE sesonger SET aktiv = 1 WHERE id = ? AND lag_id = ?')->execute([$id, $lag_id]);
        flash_sett('ok', 'Aktiv sesong endret.');
        redirect('admin/sesonger');

    } elseif ($handling === 'slett') {
        $id = (int)($_POST['sesong_id'] ?? 0);
        $pdo->prepare('DELETE FROM sesonger WHERE id = ? AND lag_id = ?')->execute([$id, $lag_id]);
        flash_sett('ok', 'Sesong slettet.');
        redirect('admin/sesonger');
    }
}

$sesonger = $pdo->prepare('SELECT * FROM sesonger WHERE lag_id = ? ORDER BY start_dato DESC');
$sesonger->execute([$lag_id]);
$sesonger = $sesonger->fetchAll();

$sidetittel = 'Sesonger';
require __DIR__ . '/../../includes/header.php';
?>
<div class="side-innhold side-innhold--bred">
<div class="admin-layout">
    <?php require __DIR__ . '/sidemeny.php'; ?>
    <div>
        <div class="sidetopp">
            <h1 class="sidetopp__tittel">Sesonger</h1>
        </div>

        <?php if (!empty($feil)): ?>
        <div class="melding melding--feil" style="margin-bottom:1rem">
            <?php foreach ($feil as $f): ?><p><?= h($f) ?></p><?php endforeach; ?>
        </div>
        <?php endif; ?>

        <!-- Eksisterende sesonger -->
        <?php if (!empty($sesonger)): ?>
        <div class="kort" style="margin-bottom:1.5rem">
            <div class="kort__tittel">Registrerte sesonger</div>
            <div class="tabell-wrapper" style="margin-top:0.75rem">
                <table class="tabell tabell--kompakt">
                    <thead>
                        <tr>
                            <th>Sesong</th>
                            <th>Fra</th>
                            <th>Til</th>
                            <th>Status</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($sesonger as $s): ?>
                        <tr>
                            <td><strong><?= h($s['navn']) ?></strong></td>
                            <td><?= h(dato_no($s['start_dato'])) ?></td>
                            <td><?= h(dato_no($s['slutt_dato'])) ?></td>
                            <td>
                                <?php if ($s['aktiv']): ?>
                                    <span class="merke merke--ok">Aktiv</span>
                                <?php else: ?>
                                    <span class="merke merke--gra">Inaktiv</span>
                                <?php endif; ?>
                            </td>
                            <td style="text-align:right">
                                <div class="knapp-rad" style="justify-content:flex-end;gap:0.5rem">
                                    <?php if (!$s['aktiv']): ?>
                                    <form method="POST" style="display:inline">
                                        <?= csrf_felt() ?>
                                        <input type="hidden" name="handling" value="aktiver">
                                        <input type="hidden" name="sesong_id" value="<?= $s['id'] ?>">
                                        <button class="knapp knapp--sekunder knapp--liten">Sett aktiv</button>
                                    </form>
                                    <form method="POST" style="display:inline">
                                        <?= csrf_felt() ?>
                                        <input type="hidden" name="handling" value="slett">
                                        <input type="hidden" name="sesong_id" value="<?= $s['id'] ?>">
                                        <button class="knapp knapp--fare knapp--liten"
                                                data-slett-bekreft="Slette sesongen «<?= h($s['navn']) ?>»? Statistikk beholdes, men sesongen forsvinner fra filteret.">Slett</button>
                                    </form>
                                    <?php else: ?>
                                    <span style="font-size:0.8rem;color:var(--gra-500)">Kan ikke slette aktiv sesong</span>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php endif; ?>

        <!-- Opprett ny sesong -->
        <div class="kort">
            <div class="kort__tittel">Opprett ny sesong</div>
            <form method="POST" style="margin-top:0.75rem">
                <?= csrf_felt() ?>
                <input type="hidden" name="handling" value="opprett">
                <div class="felt-rad">
                    <div class="felt" style="margin:0">
                        <label>Navn <span class="hint">f.eks. 2027/28</span></label>
                        <input type="text" name="navn" placeholder="2027/28" maxlength="20">
                    </div>
                    <div class="felt" style="margin:0">
                        <label>Startdato</label>
                        <input type="date" name="start_dato">
                    </div>
                    <div class="felt" style="margin:0">
                        <label>Sluttdato</label>
                        <input type="date" name="slutt_dato">
                    </div>
                </div>
                <button class="knapp knapp--primaer" style="margin-top:0.75rem" type="submit">Opprett sesong</button>
            </form>
        </div>

        <div class="melding melding--info" style="margin-top:1rem;font-size:0.875rem">
            Statistikk og rekker filtreres automatisk til den aktive sesongens datoperiode.
            Kun én sesong kan være aktiv om gangen.
        </div>
    </div>
</div>
</div>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
