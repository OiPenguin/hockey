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

$aktiv_lag_data = aktiv_lag();
$alle_lag_liste = [];
$al = db()->query('SELECT id, navn, slug FROM lag WHERE aktiv = 1 ORDER BY navn');
$alle_lag_liste = $al->fetchAll();

$sidetittel = 'Moduler';
require __DIR__ . '/../../includes/header.php';
?>
<div class="side-innhold side-innhold--bred">
    <div class="admin-layout">
        <?php require __DIR__ . '/sidemeny.php'; ?>
        <div>
            <h1>Moduler</h1>
            <div class="melding melding--info" style="margin-bottom:1rem;display:flex;align-items:center;gap:1rem;flex-wrap:wrap">
                <span><?= h(t('innstillinger_for_lag', ['lag' => $aktiv_lag_data['navn'] ?? '?'])) ?></span>
                <?php if (count($alle_lag_liste) > 1): ?>
                <select style="padding:0.3rem 0.5rem;border:1px solid var(--gra-300);border-radius:4px;font-size:0.875rem"
                        onchange="location.href=this.value">
                    <?php foreach ($alle_lag_liste as $l):
                        $url = rtrim(APP_URL, '/') . '/' . h($l['slug']) . '/admin/moduler';
                    ?>
                    <option value="<?= $url ?>" <?= ($aktiv_lag_data['id'] ?? 0) == $l['id'] ? 'selected' : '' ?>>
                        <?= h($l['navn']) ?>
                    </option>
                    <?php endforeach; ?>
                </select>
                <?php endif; ?>
            </div>
            <p style="color:var(--gra-600);margin-bottom:1.5rem">
                Aktiver eller deaktiver moduler. Deaktiverte moduler vises ikke i menyen og ruter er ikke tilgjengelige.
                Innstillingene gjelder for valgt lag.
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
