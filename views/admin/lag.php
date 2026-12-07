<?php
declare(strict_types=1);
krev_rolle(3);

$pdo  = db();
$lags = $pdo->query('SELECT l.*, COUNT(ls.id) AS ant_spillere FROM lag l LEFT JOIN lag_spillere ls ON ls.lag_id = l.id AND ls.aktiv = 1 GROUP BY l.id ORDER BY l.id')->fetchAll();

$sidetittel = 'Lag';
require __DIR__ . '/../../includes/header.php';
?>
<div class="side-innhold side-innhold--bred">
    <div class="admin-layout">
        <?php require __DIR__ . '/sidemeny.php'; ?>
        <div>
            <div class="sidetopp">
                <h1 class="sidetopp__tittel">Lag</h1>
                <a href="<?= url('admin/lag/rediger') ?>" class="knapp knapp--primaer">+ Nytt lag</a>
            </div>

            <div class="tabell-wrapper">
                <table class="tabell">
                    <thead>
                        <tr>
                            <th>Slug (URL)</th>
                            <th>Navn</th>
                            <th>Spillere</th>
                            <th>Status</th>
                            <th>Opprettet</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($lags as $l): ?>
                        <tr>
                            <td><code><?= h($l['slug']) ?></code></td>
                            <td><strong><?= h($l['navn']) ?></strong></td>
                            <td><?= (int)$l['ant_spillere'] ?></td>
                            <td>
                                <?php if ($l['aktiv']): ?>
                                    <span class="merke merke--ok">Aktiv</span>
                                <?php else: ?>
                                    <span class="merke merke--gra">Inaktiv</span>
                                <?php endif; ?>
                            </td>
                            <td><?= h(dato_no($l['opprettet'])) ?></td>
                            <td>
                                <a href="<?= url('admin/lag/rediger') ?>?id=<?= $l['id'] ?>" class="knapp knapp--sekunder knapp--liten">Rediger</a>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div class="melding melding--info" style="margin-top:1.5rem">
                URL-struktur: <code><?= h(rtrim(APP_URL, '/')) ?>/{slug}/</code>
                &nbsp;–&nbsp; Brukere med admin-rolle knyttes til ett lag og har kun tilgang til det.
            </div>
        </div>
    </div>
</div>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
