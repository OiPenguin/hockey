<?php
declare(strict_types=1);
krev_rolle(2);

$pdo           = db();
$er_superadmin = har_rolle(3);

if ($er_superadmin) {
    $brukere = $pdo->query(
        'SELECT b.id, b.navn, b.epost, b.rolle, b.aktiv, b.opprettet, l.navn AS lag_navn
         FROM brukere b LEFT JOIN lag l ON l.id = b.lag_id ORDER BY b.rolle DESC, b.navn ASC'
    )->fetchAll();
} else {
    $stmt = $pdo->prepare(
        'SELECT b.id, b.navn, b.epost, b.rolle, b.aktiv, b.opprettet, l.navn AS lag_navn
         FROM brukere b LEFT JOIN lag l ON l.id = b.lag_id WHERE b.lag_id = ? ORDER BY b.rolle DESC, b.navn ASC'
    );
    $stmt->execute([aktiv_lag_id()]);
    $brukere = $stmt->fetchAll();
}

$sidetittel = 'Adminbrukere';
require __DIR__ . '/../../includes/header.php';
?>
<div class="side-innhold side-innhold--bred">
    <div class="admin-layout">
        <?php require __DIR__ . '/sidemeny.php'; ?>
        <div>
            <div class="sidetopp">
                <h1 class="sidetopp__tittel">Adminbrukere</h1>
                <?php if ($er_superadmin): ?>
                <a href="<?= url('admin/brukere/rediger') ?>" class="knapp knapp--primaer">+ Ny bruker</a>
                <?php endif; ?>
            </div>

            <div class="tabell-wrapper">
                <table class="tabell">
                    <thead>
                        <tr>
                            <th>Navn</th>
                            <th>E-post</th>
                            <th>Rolle</th>
                            <th>Lag</th>
                            <th>Status</th>
                            <th>Registrert</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($brukere as $b): ?>
                        <tr>
                            <td><strong><?= h($b['navn']) ?></strong></td>
                            <td style="max-width:220px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap" title="<?= h($b['epost']) ?>"><?= h($b['epost']) ?></td>
                            <td><span class="merke merke--primaer"><?= h(rollenavn((int)$b['rolle'])) ?></span></td>
                            <td><?= $b['lag_navn'] ? h($b['lag_navn']) : '<span style="color:var(--gra-400)">Alle lag</span>' ?></td>
                            <td>
                                <?php if ($b['aktiv']): ?>
                                    <span class="merke merke--ok">Aktiv</span>
                                <?php else: ?>
                                    <span class="merke merke--gra">Inaktiv</span>
                                <?php endif; ?>
                            </td>
                            <td><?= h(dato_no($b['opprettet'])) ?></td>
                            <td>
                                <?php if ($er_superadmin): ?>
                                <a href="<?= url('admin/brukere/rediger') ?>?id=<?= $b['id'] ?>" class="knapp knapp--sekunder knapp--liten">Rediger</a>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
