<?php
declare(strict_types=1);
krev_rolle(3);

require_once __DIR__ . '/../../includes/epost.php';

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

    // Admin-bruker-felt (kun ved nytt lag)
    $admin_navn  = trim($_POST['admin_navn']  ?? '');
    $admin_epost = strtolower(trim($_POST['admin_epost'] ?? ''));
    $opprette_admin = $er_ny && $admin_epost;

    if (!$slug) $feil[] = 'Slug er påkrevd (kun a-z, 0-9, bindestrek).';
    if (!$navn) $feil[] = 'Lagnavn er påkrevd.';
    if ($slug) {
        $dup = $pdo->prepare('SELECT id FROM lag WHERE slug = ? AND id != ?');
        $dup->execute([$slug, $id]);
        if ($dup->fetch()) $feil[] = 'Slug er allerede i bruk av et annet lag.';
    }
    if ($opprette_admin) {
        if (!$admin_navn) $feil[] = 'Navn på admin er påkrevd når e-post er oppgitt.';
        if (!filter_var($admin_epost, FILTER_VALIDATE_EMAIL)) $feil[] = 'Ugyldig e-postadresse for admin.';
        else {
            $dup2 = $pdo->prepare('SELECT id FROM brukere WHERE epost = ?');
            $dup2->execute([$admin_epost]);
            if ($dup2->fetch()) $feil[] = 'En bruker med denne e-postadressen finnes allerede.';
        }
    }

    if (empty($feil)) {
        if ($er_ny) {
            $pdo->prepare('INSERT INTO lag (slug, navn, aktiv) VALUES (?, ?, ?)')->execute([$slug, $navn, $aktiv]);
            $nytt_id = (int)$pdo->lastInsertId();

            $pdo->prepare(
                "INSERT OR IGNORE INTO innstillinger (lag_id, nokkel, verdi) VALUES
                 (?, 'sitenavn', ?), (?, 'slogan', ''), (?, 'farge_primaer', '#1a5276'),
                 (?, 'farge_aksent', '#e74c3c'), (?, 'farge_bakgrunn', '#f4f6f8'),
                 (?, 'lag_a_navn', 'Lag A'), (?, 'lag_b_navn', 'Lag B'), (?, 'modul_rekker', '1')"
            )->execute([$nytt_id, $navn, $nytt_id, $nytt_id, $nytt_id, $nytt_id, $nytt_id, $nytt_id, $nytt_id]);

            // db_versjon: kopier fra eksisterende lag (felles skjema)
            $dbv = $pdo->prepare("SELECT MAX(CAST(verdi AS INTEGER)) FROM innstillinger WHERE nokkel = 'db_versjon'");
            $dbv->execute();
            $pdo->prepare("INSERT OR IGNORE INTO innstillinger (lag_id, nokkel, verdi) VALUES (?, 'db_versjon', ?)")
                ->execute([$nytt_id, (string)($dbv->fetchColumn() ?: 1)]);

            // Seed 2026/27-sesong
            $aar = (int)date('Y');
            $sesong_navn = date('m') >= 7 ? "{$aar}/" . ($aar + 1 - 2000) : ($aar - 1) . "/" . ($aar - 2000);
            $sesong_start = date('m') >= 7 ? "{$aar}-08-01" : ($aar - 1) . "-08-01";
            $sesong_slutt = date('m') >= 7 ? ($aar + 1) . "-05-31" : "{$aar}-05-31";
            $pdo->prepare('INSERT OR IGNORE INTO sesonger (lag_id, navn, start_dato, slutt_dato, aktiv) VALUES (?, ?, ?, ?, 1)')
                ->execute([$nytt_id, $sesong_navn, $sesong_start, $sesong_slutt]);

            $melding = 'Lag opprettet. URL: ' . rtrim(APP_URL, '/') . '/' . $slug . '/';

            if ($opprette_admin) {
                $tmp_passord = bin2hex(random_bytes(16));
                $pdo->prepare('INSERT INTO brukere (lag_id, navn, epost, passord_hash, rolle) VALUES (?, ?, ?, ?, 2)')
                    ->execute([$nytt_id, $admin_navn, $admin_epost, password_hash($tmp_passord, PASSWORD_BCRYPT)]);
                $bruker_id = (int)$pdo->lastInsertId();

                $token = bin2hex(random_bytes(32));
                $pdo->prepare("DELETE FROM passord_tokens WHERE bruker_id = ? AND type = 'reset'")->execute([$bruker_id]);
                $pdo->prepare("INSERT INTO passord_tokens (bruker_id, token, type, utloper) VALUES (?, ?, 'reset', datetime('now', '+7 days'))")
                    ->execute([$bruker_id, $token]);

                $inv_url = rtrim(APP_URL, '/') . '/' . $slug . '/nytt-passord?token=' . $token;
                $app     = $navn;
                $html    = "<h2 style=\"color:#1a5276\">Velkommen til " . htmlspecialchars($app) . "</h2>
<p>Hei <strong>" . htmlspecialchars($admin_navn) . "</strong>,</p>
<p>Du er satt opp som administrator for <strong>" . htmlspecialchars($app) . "</strong>.</p>
<p style=\"margin:1.5rem 0\">
  <a href=\"{$inv_url}\" style=\"background:#1a5276;color:#fff;padding:12px 24px;text-decoration:none;border-radius:5px;display:inline-block\">
    Sett passord og logg inn
  </a>
</p>
<p style=\"color:#888;font-size:0.875em\">Lenken er gyldig i 7 dager.</p>";
                $tekst = "Hei {$admin_navn},\n\nDu er satt opp som administrator for {$app}.\n\nSett passord: {$inv_url}\n\nLenken er gyldig i 7 dager.";
                $epost_sendt = send_epost($admin_epost, "Invitasjon til {$app}", $tekst, $html);
                $melding .= $epost_sendt
                    ? " Admin-bruker opprettet og invitert på e-post ({$admin_epost})."
                    : " Admin-bruker opprettet, men e-post feilet. Invitasjonslenke: {$inv_url}";
            }

            flash_sett('ok', $melding);
        } else {
            $pdo->prepare('UPDATE lag SET slug=?, navn=?, aktiv=? WHERE id=?')->execute([$slug, $navn, $aktiv, $id]);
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

                <?php if ($er_ny): ?>
                <hr style="border:none;border-top:1px solid var(--gra-200);margin:1.25rem 0">
                <div style="font-weight:600;margin-bottom:0.75rem;color:var(--gra-700)">Admin-bruker (valgfritt)</div>
                <p style="color:var(--gra-600);font-size:0.875rem;margin-bottom:1rem">
                    Fyll inn for å opprette admin-brukeren og sende invitasjons-e-post med passord-lenke nå.
                    Kan utelates og gjøres via Adminbrukere senere.
                </p>
                <div class="to-kol">
                    <div class="felt">
                        <label for="admin_navn">Navn</label>
                        <input type="text" id="admin_navn" name="admin_navn"
                               value="<?= h($_POST['admin_navn'] ?? '') ?>"
                               placeholder="Ola Nordmann">
                    </div>
                    <div class="felt">
                        <label for="admin_epost">E-post</label>
                        <input type="email" id="admin_epost" name="admin_epost"
                               value="<?= h($_POST['admin_epost'] ?? '') ?>"
                               placeholder="ola@eksempel.no">
                        <div class="hint">Invitasjons-e-post sendes automatisk</div>
                    </div>
                </div>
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
