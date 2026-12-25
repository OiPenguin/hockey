<?php
declare(strict_types=1);
krev_rolle(3);

// ── Last ned backup ──────────────────────────────────────────────────────────
if (isset($_GET['hent'])) {
    $filnavn = basename($_GET['hent']);
    // Godkjenn kun forventet filnavnformat
    if (!preg_match('/^hockey_\d{4}-\d{2}-\d{2}_\d{2}-\d{2}\.sqlite$/', $filnavn)) {
        http_response_code(400);
        exit('Ugyldig filnavn.');
    }
    $sti = BACKUP_MAPPE . '/' . $filnavn;
    if (!file_exists($sti)) {
        http_response_code(404);
        exit('Filen finnes ikke.');
    }
    header('Content-Type: application/octet-stream');
    header('Content-Disposition: attachment; filename="' . $filnavn . '"');
    header('Content-Length: ' . filesize($sti));
    header('Cache-Control: no-cache');
    readfile($sti);
    exit;
}

// ── Lag backup ───────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verifiser();
    if (($_POST['handling'] ?? '') === 'lag_backup') {
        try {
            $filnavn = backup_lag();
            flash_sett('ok', "Backup opprettet: {$filnavn}");
        } catch (Exception $e) {
            flash_sett('feil', 'Backup feilet: ' . $e->getMessage());
        }
        redirect('admin/backup');
    }
    if (($_POST['handling'] ?? '') === 'slett_backup') {
        $filnavn = basename($_POST['filnavn'] ?? '');
        if (preg_match('/^hockey_\d{4}-\d{2}-\d{2}_\d{2}-\d{2}\.sqlite$/', $filnavn)) {
            $sti = BACKUP_MAPPE . '/' . $filnavn;
            if (file_exists($sti)) @unlink($sti);
            flash_sett('ok', 'Backup slettet.');
        }
        redirect('admin/backup');
    }
}

$backuper   = backup_liste();
$cron_token = innstilling_global('cron_token', '');
$backup_url = rtrim(APP_URL, '/') . '/api/backup-cron?token=' . urlencode($cron_token);

$sidetittel = 'Databasebackup';
require __DIR__ . '/../../includes/header.php';
?>
<div class="side-innhold side-innhold--bred">
    <div class="admin-layout">
        <?php require __DIR__ . '/sidemeny.php'; ?>
        <div>
            <div class="sidetopp">
                <h1 class="sidetopp__tittel">Databasebackup</h1>
                <form method="POST">
                    <?= csrf_felt() ?>
                    <input type="hidden" name="handling" value="lag_backup">
                    <button type="submit" class="knapp knapp--primaer">Lag backup nå</button>
                </form>
            </div>

            <!-- Liste over backuper -->
            <div class="kort" style="margin-bottom:1.5rem">
                <div class="kort__tittel">Eksisterende backuper (<?= count($backuper) ?>)</div>
                <?php if (empty($backuper)): ?>
                    <p style="color:var(--gra-500);font-size:0.9rem">Ingen backuper ennå. Klikk «Lag backup nå» for å opprette den første.</p>
                <?php else: ?>
                <table class="tabell tabell--kompakt">
                    <thead>
                        <tr>
                            <th>Tidspunkt</th>
                            <th>Filnavn</th>
                            <th style="text-align:right">Størrelse</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($backuper as $i => $b): ?>
                        <tr>
                            <td>
                                <?= h($b['dato_vis']) ?>
                                <?php if ($i === 0): ?><span class="merke merke--ok" style="font-size:0.7rem;margin-left:0.4rem">Siste</span><?php endif; ?>
                            </td>
                            <td style="font-family:var(--font-mono);font-size:0.8rem;color:var(--gra-600)"><?= h($b['filnavn']) ?></td>
                            <td style="text-align:right;color:var(--gra-500);font-size:0.875rem">
                                <?= round($b['storrelse'] / 1024) ?> KB
                            </td>
                            <td style="white-space:nowrap">
                                <div style="display:flex;align-items:center;gap:0.35rem">
                                    <a href="<?= h(url('admin/backup') . '?hent=' . urlencode($b['filnavn'])) ?>"
                                       class="knapp knapp--sekunder knapp--liten">Last ned</a>
                                    <form method="POST" style="display:contents">
                                        <?= csrf_felt() ?>
                                        <input type="hidden" name="handling" value="slett_backup">
                                        <input type="hidden" name="filnavn" value="<?= h($b['filnavn']) ?>">
                                        <button type="submit" class="knapp knapp--fare knapp--liten"
                                                data-slett-bekreft="Slette backup <?= h($b['dato_vis']) ?>?">Slett</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <?php endif; ?>
            </div>

            <!-- Info og cron-oppsett -->
            <div class="melding melding--info" style="margin-bottom:1rem">
                Backuper lagres i <code>data/backups/</code> (utilgjengelig fra nettet).
                De 7 siste bevares daglig; i tillegg beholdes én per uke for de siste 7 ukene (maks 14 backuper totalt).
            </div>

            <!-- Automatisk backup (cron) -->
            <?php if ($cron_token): ?>
            <div class="kort kort--kompakt">
                <div class="kort__tittel">Automatisk backup (cron)</div>
                <p style="font-size:0.875rem;color:var(--gra-600);margin-bottom:0.75rem">
                    Lim inn denne kommandoen i Plesk Scheduled Tasks (daglig kl. 02:00 anbefalt):
                </p>
                <div style="background:var(--gra-100);border-radius:var(--radius-s);padding:0.75rem 1rem;font-family:var(--font-mono);font-size:0.8rem;word-break:break-all">
                    curl -s <?= h('"' . $backup_url . '"') ?>
                </div>
            </div>
            <?php else: ?>
            <div class="melding melding--adv">
                Cron-token ikke konfigurert. Gå til <a href="<?= url('admin/innstillinger') ?>">Innstillinger</a> og generer cron-token for å aktivere automatisk backup.
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
