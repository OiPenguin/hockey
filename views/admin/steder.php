<?php
declare(strict_types=1);
krev_rolle(2);

$pdo    = db();
$lag_id = aktiv_lag_id();
$feil   = [];
$standard_sted_id = (int)innstilling('standard_sted_id', '0');

// ── Slett sted ───────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['handling'] ?? '') === 'slett') {
    csrf_verifiser();
    $slett_id = (int)($_POST['sted_id'] ?? 0);
    if ($slett_id) {
        $pdo->prepare('DELETE FROM steder WHERE id = ? AND (lag_id = ? OR lag_id IS NULL)')
            ->execute([$slett_id, $lag_id]);
        flash_sett('ok', 'Sted slettet. Treninger som brukte stedet har fått sted satt til –.');
    }
    redirect('admin/steder');
}

// ── Sett standard sted ───────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['handling'] ?? '') === 'sett_standard') {
    csrf_verifiser();
    $ny_std = (int)($_POST['sted_id'] ?? 0);
    if ($ny_std) {
        innstilling_sett('standard_sted_id', (string)$ny_std);
        flash_sett('ok', 'Standard treningssted oppdatert.');
    }
    redirect('admin/steder');
}

// ── Lagre adresse ────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['handling'] ?? '') === 'adresse') {
    csrf_verifiser();
    $sted_id = (int)($_POST['sted_id'] ?? 0);
    $adresse = trim($_POST['adresse'] ?? '') ?: null;
    if ($sted_id) {
        $pdo->prepare('UPDATE steder SET adresse = ? WHERE id = ? AND (lag_id = ? OR lag_id IS NULL)')
            ->execute([$adresse, $sted_id, $lag_id]);
        flash_sett('ok', 'Adresse oppdatert.');
    }
    redirect('admin/steder');
}

// ── Hent alle steder med treningsantall ──────────────────────────────────────
$st_stmt = $pdo->prepare(
    'SELECT s.id, s.navn, s.adresse, s.aktiv,
            COUNT(t.id) AS antall_treninger
     FROM steder s
     LEFT JOIN treninger t ON t.sted_id = s.id AND t.lag_id = ?
     WHERE s.lag_id = ? OR s.lag_id IS NULL
     GROUP BY s.id
     ORDER BY s.navn COLLATE NOCASE'
);
$st_stmt->execute([$lag_id, $lag_id]);
$steder = $st_stmt->fetchAll();

$sidetittel = 'Treningssteder';
require __DIR__ . '/../../includes/header.php';
?>
<div class="side-innhold side-innhold--bred">
    <div class="admin-layout">
        <?php require __DIR__ . '/sidemeny.php'; ?>
        <div>
            <div class="sidetopp">
                <h1 class="sidetopp__tittel">Treningssteder</h1>
            </div>

            <?php if (empty($steder)): ?>
                <div class="melding melding--info">Ingen steder registrert ennå. Legg til sted via ny trening.</div>
            <?php else: ?>
            <div class="tabell-wrapper">
                <table class="tabell">
                    <thead>
                        <tr>
                            <th>Navn</th>
                            <th>Adresse</th>
                            <th style="text-align:center">Treninger</th>
                            <th style="text-align:center">Standard</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($steder as $st): ?>
                        <tr id="sted-<?= $st['id'] ?>">
                            <td><strong><?= h($st['navn']) ?></strong></td>
                            <td>
                                <?php if ($st['adresse']): ?>
                                    <span style="color:var(--gra-700)"><?= h($st['adresse']) ?></span>
                                    <a href="https://maps.google.com/?q=<?= urlencode($st['adresse']) ?>"
                                       target="_blank" rel="noopener" title="Åpne i Google Maps"
                                       style="margin-left:0.3rem;font-size:0.8rem;color:var(--gra-400)">🗺</a>
                                <?php else: ?>
                                    <button type="button" class="knapp knapp--sekunder knapp--liten"
                                            onclick="visAdresseSkjema(<?= $st['id'] ?>)">
                                        + Legg til adresse
                                    </button>
                                    <form id="adresse-form-<?= $st['id'] ?>" method="POST"
                                          style="display:none;margin-top:0.5rem">
                                        <?= csrf_felt() ?>
                                        <input type="hidden" name="handling" value="adresse">
                                        <input type="hidden" name="sted_id" value="<?= $st['id'] ?>">
                                        <div style="display:flex;gap:0.5rem;align-items:center">
                                            <input type="text" name="adresse"
                                                   placeholder="Gateadresse, Postnummer By"
                                                   style="flex:1;padding:0.35rem 0.6rem;border:1px solid var(--gra-300);border-radius:5px;font-size:0.9rem">
                                            <button type="submit" class="knapp knapp--primaer knapp--liten">Lagre</button>
                                            <button type="button" class="knapp knapp--sekunder knapp--liten"
                                                    onclick="skjulAdresseSkjema(<?= $st['id'] ?>)">Avbryt</button>
                                        </div>
                                    </form>
                                <?php endif; ?>
                            </td>
                            <td style="text-align:center;color:<?= (int)$st['antall_treninger'] > 0 ? 'var(--gra-700)' : 'var(--gra-400)' ?>">
                                <?= (int)$st['antall_treninger'] ?>
                            </td>
                            <td style="text-align:center">
                                <?php if ($st['id'] === $standard_sted_id): ?>
                                    <span class="merke merke--ok">Standard</span>
                                <?php else: ?>
                                    <form method="POST" style="display:inline">
                                        <?= csrf_felt() ?>
                                        <input type="hidden" name="handling" value="sett_standard">
                                        <input type="hidden" name="sted_id" value="<?= $st['id'] ?>">
                                        <button type="submit" class="knapp knapp--sekunder knapp--liten">Sett standard</button>
                                    </form>
                                <?php endif; ?>
                            </td>
                            <td style="white-space:nowrap">
                                <form method="POST" style="display:inline">
                                    <?= csrf_felt() ?>
                                    <input type="hidden" name="handling" value="slett">
                                    <input type="hidden" name="sted_id" value="<?= $st['id'] ?>">
                                    <button type="submit" class="knapp knapp--fare knapp--liten"
                                            data-slett-bekreft="Slett «<?= h($st['navn']) ?>»?<?= (int)$st['antall_treninger'] > 0 ? ' ' . (int)$st['antall_treninger'] . ' trening(er) vil miste tilknyttet sted.' : '' ?>">
                                        Slett
                                    </button>
                                </form>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<script>
function visAdresseSkjema(id) {
    document.getElementById('adresse-form-' + id).style.display = 'block';
}
function skjulAdresseSkjema(id) {
    document.getElementById('adresse-form-' + id).style.display = 'none';
}
</script>

<?php require __DIR__ . '/../../includes/footer.php'; ?>
