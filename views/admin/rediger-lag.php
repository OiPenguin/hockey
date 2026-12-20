<?php
declare(strict_types=1);
krev_rolle(3);

$pdo = db();
$id  = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$lag = null;
if ($id) {
    $s = $pdo->prepare('SELECT * FROM lag WHERE id = ?');
    $s->execute([$id]);
    $lag = $s->fetch();
    if (!$lag) { flash_sett('feil', 'Lag ikke funnet.'); redirect('admin/lag'); }
}
$er_ny = !$id;
$feil  = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verifiser();

    $slug  = preg_replace('/[^a-z0-9-]/', '', mb_strtolower(trim($_POST['slug'] ?? '')));
    $navn  = trim($_POST['navn'] ?? '');
    $aktiv = isset($_POST['aktiv']) ? 1 : 0;

    if (!$slug) $feil[] = 'Slug er påkrevd (kun a-z, 0-9, bindestrek).';
    if (!$navn) $feil[] = 'Navn er påkrevd.';

    // Duplikatkontroll på slug
    if ($slug) {
        $dup = $pdo->prepare('SELECT id FROM lag WHERE slug = ? AND id != ?');
        $dup->execute([$slug, $id]);
        if ($dup->fetch()) $feil[] = 'Slug er allerede i bruk av et annet lag.';
    }

    if (empty($feil)) {
        if ($er_ny) {
            $pdo->prepare('INSERT INTO lag (slug, navn, aktiv) VALUES (?, ?, ?)')
                ->execute([$slug, $navn, $aktiv]);
            $nytt_id = (int)$pdo->lastInsertId();
            // Legg til standardinnstillinger for nytt lag
            $pdo->prepare(
                "INSERT OR IGNORE INTO innstillinger (lag_id, nokkel, verdi) VALUES
                 (?, 'sitenavn', ?), (?, 'slogan', ''), (?, 'farge_primaer', '#1a5276'),
                 (?, 'farge_aksent', '#e74c3c'), (?, 'farge_bakgrunn', '#f4f6f8'),
                 (?, 'lag_a_navn', 'Lag A'), (?, 'lag_b_navn', 'Lag B'), (?, 'modul_rekker', '1')"
            )->execute([$nytt_id, $navn, $nytt_id, $nytt_id, $nytt_id, $nytt_id, $nytt_id, $nytt_id, $nytt_id]);
            // Sett db_versjon til samme som eksisterende lag (delt skjema)
            $gjeldende_db_versjon = $pdo->prepare("SELECT MAX(CAST(verdi AS INTEGER)) FROM innstillinger WHERE nokkel = 'db_versjon'");
            $gjeldende_db_versjon->execute();
            $db_ver = $gjeldende_db_versjon->fetchColumn() ?? 1;
            $pdo->prepare("INSERT OR IGNORE INTO innstillinger (lag_id, nokkel, verdi) VALUES (?, 'db_versjon', ?)")
                ->execute([$nytt_id, (string)$db_ver]);
            flash_sett('ok', 'Lag opprettet. URL: ' . rtrim(APP_URL, '/') . '/' . $slug . '/');
        } else {
            $pdo->prepare('UPDATE lag SET slug=?, navn=?, aktiv=? WHERE id=?')
                ->execute([$slug, $navn, $aktiv, $id]);
            flash_sett('ok', 'Lag oppdatert.');
        }
        redirect('admin/lag');
    }

    $lag = ['slug' => $slug, 'navn' => $navn, 'aktiv' => $aktiv];
}

$sidetittel = $er_ny ? 'Nytt lag' : 'Rediger lag';
require __DIR__ . '/../../includes/header.php';
?>
<div class="side-innhold side-innhold--bred">
    <div class="admin-layout">
        <?php require __DIR__ . '/sidemeny.php'; ?>
        <div>
            <div class="sidetopp">
                <h1 class="sidetopp__tittel"><?= $er_ny ? 'Nytt lag' : 'Rediger lag' ?></h1>
                <a href="<?= url('admin/lag') ?>" class="knapp knapp--sekunder">← Tilbake</a>
            </div>

            <?php if (!empty($feil)): ?>
                <div class="melding melding--feil">
                    <?php foreach ($feil as $f): ?><p><?= h($f) ?></p><?php endforeach; ?>
                </div>
            <?php endif; ?>

            <form method="POST" class="kort">
                <?= csrf_felt() ?>

                <div class="felt">
                    <label for="slug">URL-slug *</label>
                    <input type="text" id="slug" name="slug"
                           value="<?= h($lag['slug'] ?? '') ?>"
                           pattern="[a-z0-9-]+" required
                           placeholder="f.eks. furusetveteran">
                    <div class="hint">Kun små bokstaver, tall og bindestrek. Brukes i URL: /hockey/{slug}/</div>
                </div>

                <div class="felt">
                    <label for="navn">Lagnavn *</label>
                    <input type="text" id="navn" name="navn"
                           value="<?= h($lag['navn'] ?? '') ?>"
                           required placeholder="f.eks. Furuset-veteraner">
                </div>

                <?php if (!$er_ny): ?>
                <div class="felt">
                    <label style="display:inline-flex;align-items:center;gap:0.5rem;font-weight:600">
                        <input type="checkbox" name="aktiv" <?= ($lag['aktiv'] ?? 1) ? 'checked' : '' ?>>
                        Aktivt lag
                    </label>
                    <div class="hint">Inaktive lag er ikke tilgjengelige via URL.</div>
                </div>
                <?php else: ?>
                    <input type="hidden" name="aktiv" value="1">
                <?php endif; ?>

                <div class="knapp-rad">
                    <button type="submit" class="knapp knapp--primaer"><?= $er_ny ? 'Opprett lag' : 'Lagre' ?></button>
                    <a href="<?= url('admin/lag') ?>" class="knapp knapp--sekunder">Avbryt</a>
                </div>
            </form>
        </div>
    </div>
</div>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
