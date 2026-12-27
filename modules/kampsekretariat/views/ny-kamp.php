<?php
declare(strict_types=1);
krev_rolle(2);

$pdo    = db();
$lag_id = aktiv_lag_id();
$feil   = [];

$trening_id  = (int)($_GET['trening_id'] ?? 0) ?: null;
$trening     = null;

if ($trening_id) {
    $ts = $pdo->prepare('SELECT * FROM treninger WHERE id = ? AND lag_id = ?');
    $ts->execute([$trening_id, $lag_id]);
    $trening = $ts->fetch() ?: null;
    if (!$trening) $trening_id = null;

    // Redirect to existing kamp if one already exists for this trening
    if ($trening) {
        $eks = $pdo->prepare('SELECT id FROM kampsekretariat_kamper WHERE trening_id = ? AND lag_id = ?');
        $eks->execute([$trening_id, $lag_id]);
        $eksisterende = $eks->fetch();
        if ($eksisterende) {
            redirect('kampsekretariat/live?kamp_id=' . $eksisterende['id']);
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verifiser();
    $motstander  = trim($_POST['motstander'] ?? '');
    $dato        = trim($_POST['dato'] ?? '');
    $starttid    = trim($_POST['starttid'] ?? '') ?: null;
    $hjemme      = ($_POST['hjemme'] ?? '1') === '1' ? 1 : 0;
    $periode_ant = max(1, min(5, (int)($_POST['periode_ant'] ?? 2)));
    $periode_min = max(5, min(60, (int)($_POST['periode_min'] ?? 20)));
    $post_trening_id = (int)($_POST['trening_id'] ?? 0) ?: null;

    if (!$dato) $feil[] = 'Dato er påkrevd.';

    // Kamp uten treningsøkt er alltid demo — ellers kan data ikke kobles til riktig trening
    $er_demo = (!$post_trening_id) ? 1 : (!empty($_POST['er_demo']) ? 1 : 0);

    if (empty($feil)) {
        $deling_token = generer_kamptoken();
        $pdo->prepare(
            'INSERT INTO kampsekretariat_kamper (lag_id, motstander, hjemme, dato, starttid, periode_ant, periode_min, trening_id, er_demo, deling_token)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([$lag_id, $motstander, $hjemme, $dato, $starttid, $periode_ant, $periode_min, $post_trening_id, $er_demo, $deling_token]);
        $kamp_id = (int)$pdo->lastInsertId();
        flash_sett('ok', 'Kamp opprettet.');
        redirect('kampsekretariat/live?kamp_id=' . $kamp_id);
    }
}

$dato_default    = $trening ? $trening['dato']     : date('Y-m-d');
$starttid_default = $trening ? ($trening['starttid'] ?? '') : '';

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

            <?php if ($trening): ?>
            <div class="melding melding--info" style="margin-bottom:1rem">
                Kampen knyttes til treningsøkten <?= h(dato_no($trening['dato'])) ?>
                <?= $trening['starttid'] ? ' kl. ' . h(substr($trening['starttid'], 0, 5)) : '' ?>.
            </div>
            <?php endif; ?>

            <?php if ($feil): ?>
                <div class="melding melding--feil">
                    <?php foreach ($feil as $f): ?><p><?= h($f) ?></p><?php endforeach; ?>
                </div>
            <?php endif; ?>

            <form method="POST" class="kort">
                <?= csrf_felt() ?>
                <?php if ($trening_id): ?>
                    <input type="hidden" name="trening_id" value="<?= $trening_id ?>">
                <?php else: ?>
                <?php
                    $komm_stmt = $pdo->prepare(
                        'SELECT t.id, t.dato, t.starttid, s.navn AS sted
                         FROM treninger t
                         LEFT JOIN steder s ON s.id = t.sted_id
                         LEFT JOIN kampsekretariat_kamper kk ON kk.trening_id = t.id AND kk.lag_id = t.lag_id
                         WHERE t.lag_id = ? AND t.dato >= ? AND kk.id IS NULL
                         ORDER BY t.dato, t.starttid LIMIT 20'
                    );
                    $komm_stmt->execute([$lag_id, date('Y-m-d')]);
                    $kommende_treninger = $komm_stmt->fetchAll();
                ?>
                <?php if ($kommende_treninger): ?>
                <div class="felt">
                    <label for="trening_id">Koble til treningsøkt (valgfritt)</label>
                    <select id="trening_id" name="trening_id">
                        <option value="">– Ikke koblet til treningsøkt –</option>
                        <?php foreach ($kommende_treninger as $tr): ?>
                            <option value="<?= $tr['id'] ?>">
                                <?= h(dato_no($tr['dato'])) ?>
                                <?= $tr['starttid'] ? ' kl. ' . h(substr($tr['starttid'], 0, 5)) : '' ?>
                                <?= $tr['sted'] ? ' – ' . h($tr['sted']) : '' ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <div class="hint">Kobler kampen til Spond-aktiviteten, slik at automatiske meldinger fungerer</div>
                </div>
                <?php endif; ?>
                <?php endif; ?>

                <div class="felt">
                    <label for="motstander"><?= h(t('ks_motstander')) ?></label>
                    <input type="text" id="motstander" name="motstander"
                           value="<?= h($_POST['motstander'] ?? '') ?>" autofocus
                           placeholder="Motstander — la stå blank for intern treningskamp">
                    <div class="hint">La stå blank hvis det er en intern kamp under trening</div>
                </div>

                <div class="felt-rad">
                    <div class="felt">
                        <label for="dato"><?= h(t('dato')) ?> *</label>
                        <input type="date" id="dato" name="dato"
                               value="<?= h($_POST['dato'] ?? $dato_default) ?>" required>
                    </div>
                    <div class="felt">
                        <label for="starttid"><?= h(t('starttid')) ?></label>
                        <input type="text" id="starttid" name="starttid"
                               value="<?= h(substr($_POST['starttid'] ?? $starttid_default, 0, 5)) ?>"
                               placeholder="12:15" pattern="^([01]?[0-9]|2[0-3]):[0-5][0-9]$"
                               title="Format: TT:MM (f.eks. 14:30)" style="width:90px">
                    </div>
                    <?php if (!$trening_id): ?>
                    <div class="felt">
                        <label for="hjemme"><?= h(t('ks_hjemme')) ?> / <?= h(t('ks_borte')) ?></label>
                        <select id="hjemme" name="hjemme">
                            <option value="1" <?= ($_POST['hjemme'] ?? '1') === '1' ? 'selected' : '' ?>>Hjemmekamp</option>
                            <option value="0" <?= ($_POST['hjemme'] ?? '1') === '0' ? 'selected' : '' ?>>Bortekamp</option>
                        </select>
                    </div>
                    <?php else: ?>
                        <input type="hidden" name="hjemme" value="1">
                    <?php endif; ?>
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

                <?php if ($trening_id || !empty($_POST['trening_id'])): ?>
                <div class="felt felt--rad">
                    <label style="display:flex;align-items:center;gap:0.5rem;cursor:pointer">
                        <input type="checkbox" name="er_demo" value="1" <?= !empty($_POST['er_demo']) ? 'checked' : '' ?>>
                        Demokamp <span class="hint">(kan nullstilles og kjøres på nytt)</span>
                    </label>
                </div>
                <?php else: ?>
                <div class="melding melding--advarsel" style="margin-bottom:1rem">
                    Kamp uten treningsøkt blir automatisk merket som <strong>demo</strong>. For å logge en ekte kamp eller trening, gå til
                    <a href="<?= url('rekker') ?>" style="color:inherit;font-weight:600">aktivitetslisten</a>
                    og bruk «Sekr.»-knappen på riktig økt.
                </div>
                <input type="hidden" name="er_demo" value="1">
                <?php endif; ?>

                <div class="knapp-rad">
                    <button type="submit" class="knapp knapp--primaer">Opprett og start</button>
                    <a href="<?= url('kampsekretariat') ?>" class="knapp knapp--sekunder"><?= h(t('avbryt')) ?></a>
                </div>
            </form>
        </div>
    </div>
</div>
<?php require __DIR__ . '/../../../includes/footer.php'; ?>
