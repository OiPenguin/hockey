<?php
declare(strict_types=1);
krev_rolle(3);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verifiser();
    foreach (last_moduler() as $id => $modul) {
        $aktiv = isset($_POST['modul_' . $id]) ? '1' : '0';
        innstilling_sett('modul_' . $id, $aktiv);
    }
    flash_sett('ok', 'Modulinnstillinger lagret.');
    redirect('admin/moduler');
}

$sidetittel = 'Moduler';
require __DIR__ . '/../../includes/header.php';
?>
<div class="side-innhold side-innhold--bred">
    <div class="admin-layout">
        <?php require __DIR__ . '/sidemeny.php'; ?>
        <div>
            <h1>Moduler</h1>
            <p style="color:var(--gra-600);margin-bottom:1.5rem">
                Aktiver eller deaktiver moduler. Deaktiverte moduler vises ikke i menyen og ruter er ikke tilgjengelige.
            </p>

            <form method="POST" class="kort">
                <?= csrf_felt() ?>
                <table class="tabell" style="margin-bottom:1.5rem">
                    <thead>
                        <tr>
                            <th>Modul</th>
                            <th>Versjon</th>
                            <th>Beskrivelse</th>
                            <th>Aktiv</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach (last_moduler() as $id => $modul): ?>
                        <tr>
                            <td><strong><?= h($modul['navn'] ?? $id) ?></strong></td>
                            <td><?= h($modul['versjon'] ?? '') ?></td>
                            <td style="color:var(--gra-600);font-size:0.9rem"><?= h($modul['beskrivelse'] ?? '') ?></td>
                            <td>
                                <label style="display:inline-flex;align-items:center;gap:0.5rem;cursor:pointer">
                                    <input type="checkbox" name="modul_<?= h($id) ?>"
                                           <?= modul_aktiv($id) ? 'checked' : '' ?>>
                                    <?= modul_aktiv($id) ? 'Ja' : 'Nei' ?>
                                </label>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        <?php if (empty(last_moduler())): ?>
                        <tr><td colspan="4" style="color:var(--gra-400);text-align:center;padding:2rem">
                            Ingen moduler funnet i mappen <code>modules/</code>.
                        </td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
                <button type="submit" class="knapp knapp--primaer">Lagre</button>
            </form>
        </div>
    </div>
</div>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
