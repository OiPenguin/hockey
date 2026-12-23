<?php
declare(strict_types=1);
krev_rolle(2);

$pdo    = db();
$lag_id = aktiv_lag_id();
$feil   = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verifiser();
    $motstander  = trim($_POST['motstander'] ?? '');
    $dato        = trim($_POST['dato'] ?? '');
    $starttid    = trim($_POST['starttid'] ?? '') ?: null;
    $hjemme      = ($_POST['hjemme'] ?? '1') === '1' ? 1 : 0;
    $periode_ant = max(1, min(5, (int)($_POST['periode_ant'] ?? 2)));
    $periode_min = max(5, min(60, (int)($_POST['periode_min'] ?? 20)));

    if (!$motstander) $feil[] = 'Motstander er påkrevd.';
    if (!$dato)       $feil[] = 'Dato er påkrevd.';

    if (empty($feil)) {
        $pdo->prepare(
            'INSERT INTO kampsekretariat_kamper (lag_id, motstander, hjemme, dato, starttid, periode_ant, periode_min)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        )->execute([$lag_id, $motstander, $hjemme, $dato, $starttid, $periode_ant, $periode_min]);
        $kamp_id = (int)$pdo->lastInsertId();
        flash_sett('ok', 'Kamp opprettet.');
        redirect('kampsekretariat/live?kamp_id=' . $kamp_id);
    }
}

$sidetittel = t('ks_ny_kamp');
require __DIR__ . '/../../../includes/header.php';
?>
<div class="side-innhold side-innhold--bred">
    <div class="admin-layout">
        <?php require __DIR__ . '/../../../views/admin/sidemeny.php'; ?>
        <div>
            <div class="sidetopp">
                <h1 class="sidetopp__tittel"><?= h(t('ks_ny_kamp')) ?></h1>
                <a href="<?= url('kampsekretariat') ?>" class="knapp knapp--sekunder">← <?= h(t('ks_tittel')) ?></a>
            </div>

            <?php if ($feil): ?>
                <div class="melding melding--feil">
                    <?php foreach ($feil as $f): ?><p><?= h($f) ?></p><?php endforeach; ?>
                </div>
            <?php endif; ?>

            <form method="POST" class="kort">
                <?= csrf_felt() ?>

                <div class="felt">
                    <label for="motstander"><?= h(t('ks_motstander')) ?> *</label>
                    <input type="text" id="motstander" name="motstander"
                           value="<?= h($_POST['motstander'] ?? '') ?>" required autofocus>
                </div>

                <div class="felt-rad">
                    <div class="felt">
                        <label for="dato"><?= h(t('dato')) ?> *</label>
                        <input type="date" id="dato" name="dato"
                               value="<?= h($_POST['dato'] ?? date('Y-m-d')) ?>" required>
                    </div>
                    <div class="felt">
                        <label for="starttid"><?= h(t('starttid')) ?></label>
                        <input type="time" id="starttid" name="starttid"
                               value="<?= h($_POST['starttid'] ?? '') ?>">
                    </div>
                    <div class="felt">
                        <label for="hjemme"><?= h(t('ks_hjemme')) ?> / <?= h(t('ks_borte')) ?></label>
                        <select id="hjemme" name="hjemme">
                            <option value="1" <?= ($_POST['hjemme'] ?? '1') === '1' ? 'selected' : '' ?>>Hjemmekamp</option>
                            <option value="0" <?= ($_POST['hjemme'] ?? '1') === '0' ? 'selected' : '' ?>>Bortekamp</option>
                        </select>
                    </div>
                </div>

                <div class="felt-rad">
                    <div class="felt">
                        <label for="periode_ant">Antall perioder</label>
                        <select id="periode_ant" name="periode_ant">
                            <?php foreach ([1, 2, 3] as $n): ?>
                                <option value="<?= $n ?>" <?= (int)($_POST['periode_ant'] ?? 2) === $n ? 'selected' : '' ?>>
                                    <?= $n ?> <?= $n === 1 ? 'periode' : 'perioder' ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="felt">
                        <label for="periode_min">Minutter per periode</label>
                        <input type="number" id="periode_min" name="periode_min"
                               min="5" max="60" value="<?= (int)($_POST['periode_min'] ?? 20) ?>"
                               style="width:80px">
                    </div>
                </div>

                <div class="knapp-rad">
                    <button type="submit" class="knapp knapp--primaer">Opprett og start</button>
                    <a href="<?= url('kampsekretariat') ?>" class="knapp knapp--sekunder"><?= h(t('avbryt')) ?></a>
                </div>
            </form>
        </div>
    </div>
</div>
<?php require __DIR__ . '/../../../includes/footer.php'; ?>
