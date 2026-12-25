<?php
declare(strict_types=1);

if (!er_innlogget()) redirect('logg-inn');

$bruker  = innlogget_bruker();
$lag_ids = array_values(array_filter(array_map('intval', $_SESSION['bruker_lag_ids'] ?? [(int)($_SESSION['bruker_lag_id'] ?? 0)])));

if (count($lag_ids) === 1) {
    $l = db()->prepare('SELECT slug FROM lag WHERE id = ? AND aktiv = 1 LIMIT 1');
    $l->execute([$lag_ids[0]]);
    $lag = $l->fetch();
    if ($lag) {
        header('Location: ' . rtrim(APP_URL, '/') . '/' . $lag['slug'] . '/');
        exit;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verifiser();
    $valgt = (int)($_POST['lag_id'] ?? 0);
    if ($valgt && in_array($valgt, $lag_ids)) {
        $_SESSION['bruker_lag_id']          = $valgt;
        $_SESSION['bruker']['lag_id']       = $valgt;
        $l = db()->prepare('SELECT slug FROM lag WHERE id = ? AND aktiv = 1 LIMIT 1');
        $l->execute([$valgt]);
        $lag = $l->fetch();
        if ($lag) {
            header('Location: ' . rtrim(APP_URL, '/') . '/' . $lag['slug'] . '/');
            exit;
        }
    }
}

$lager = [];
if (!empty($lag_ids)) {
    $placeholders = implode(',', array_fill(0, count($lag_ids), '?'));
    $stmt = db()->prepare("SELECT id, navn, slug FROM lag WHERE id IN ($placeholders) AND aktiv = 1 ORDER BY navn");
    $stmt->execute($lag_ids);
    $lager = $stmt->fetchAll();
}

$sitenavn = innstilling('sitenavn', 'Hockey-app');
$p  = innstilling('farge_primaer', '#1a5276');
$a  = innstilling('farge_aksent',  '#e74c3c');
$bg = innstilling('farge_bakgrunn', '#f4f6f8');
$_lang = aktiv_spraak();
?>
<!DOCTYPE html>
<html lang="<?= h($_lang) ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title><?= h(t('velg_lag_tittel')) ?> – <?= h($sitenavn) ?></title>
    <link rel="stylesheet" href="<?= asset_url('public/css/main.css') ?>?v=<?= APP_VERSION ?>">
    <style>:root { --farge-primaer: <?= h($p) ?>; --farge-aksent: <?= h($a) ?>; --farge-bakgrunn: <?= h($bg) ?>; }</style>
</head>
<body>
<main class="hoved-innhold logg-inn-side">
    <div class="logg-inn-kort">
        <div class="logg-inn-kort__tittel"><?= h($sitenavn) ?></div>
        <div class="logg-inn-kort__undertittel"><?= h(t('velg_lag_tittel')) ?></div>
        <p style="color:var(--gra-600);font-size:0.9rem;margin-bottom:1.25rem">
            <?= h(t('velg_lag_intro', ['navn' => $bruker['navn'] ?? ''])) ?>
        </p>
        <?php if (empty($lager)): ?>
            <div class="melding melding--advarsel"><?= h(t('ingen_lag_funnet')) ?></div>
        <?php else: ?>
        <form method="POST" style="display:grid;gap:0.75rem">
            <?= csrf_felt() ?>
            <?php foreach ($lager as $l): ?>
                <button type="submit" name="lag_id" value="<?= (int)$l['id'] ?>"
                        class="knapp knapp--primaer knapp--stor" style="width:100%">
                    <?= h($l['navn']) ?>
                </button>
            <?php endforeach; ?>
        </form>
        <?php endif; ?>
        <div class="logg-inn-lenker">
            <a href="<?= url('logg-ut') ?>"><?= h(t('logg_ut')) ?></a>
        </div>
    </div>
</main>
</body>
</html>
