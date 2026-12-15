<?php
declare(strict_types=1);
error_reporting(E_ALL);
ini_set('display_errors', '1');
register_shutdown_function(function () {
    $e = error_get_last();
    if ($e) {
        file_put_contents(
            __DIR__ . '/../../data/spond-akt-debug.log',
            date('Y-m-d H:i:s') . ' FATAL: ' . $e['type'] . ' ' . $e['message'] . ' in ' . $e['file'] . ':' . $e['line'] . "\n",
            FILE_APPEND
        );
    }
});
krev_rolle(2);

require_once __DIR__ . '/../../includes/spond.php';

$pdo    = db();
$lag_id = aktiv_lag_id();
$bruker = innlogget_bruker();

$gruppe_id = innstilling('spond_gruppe_id', '');
if (!$gruppe_id) {
    flash_sett('feil', 'Ingen Spond-gruppe konfigurert. Gå til Spond-integrasjon og sett opp gruppe-ID.');
    redirect('admin/spond');
}

$feil = [];

// ── Import av Spond-hendelse som trening ──────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verifiser();
    $hendelse_id = trim($_POST['hendelse_id'] ?? '');
    if (!$hendelse_id) { flash_sett('feil', 'Ugyldig hendelse-ID.'); redirect('admin/spond-aktiviteter'); }

    // Sjekk om allerede importert
    $eks = $pdo->prepare('SELECT id FROM treninger WHERE lag_id = ? AND spond_event_id = ?');
    $eks->execute([$lag_id, $hendelse_id]);
    if ($eks->fetchColumn()) {
        flash_sett('feil', 'Denne aktiviteten er allerede importert.');
        redirect('admin/spond-aktiviteter');
    }

    $klient = spond_klient_innlogget();
    if (!$klient) { flash_sett('feil', 'Spond-innlogging feilet.'); redirect('admin/spond-aktiviteter'); }

    $h = $klient->hentHendelse($hendelse_id);
    if (!$h) { flash_sett('feil', 'Hendelse ikke funnet i Spond.'); redirect('admin/spond-aktiviteter'); }

    // Parse tidspunkt
    $tz_oslo = new DateTimeZone('Europe/Oslo');
    $start   = new DateTimeImmutable($h['startTimestamp'] ?? 'now', $tz_oslo);
    $slutt   = isset($h['endTimestamp']) ? new DateTimeImmutable($h['endTimestamp'], $tz_oslo) : null;
    $dato    = $start->format('Y-m-d');
    $starttid = $start->format('H:i');
    $sluttid  = $slutt?->format('H:i');

    // Match Spond-lokasjon mot steder-tabellen, opprett ny om ukjent
    $spond_sted_navn = trim($h['location']['feature'] ?? '');
    $sted_id = null;
    if ($spond_sted_navn) {
        $st = $pdo->prepare('SELECT id FROM steder WHERE aktiv = 1 AND (lag_id IS NULL OR lag_id = ?) AND LOWER(navn) = LOWER(?) LIMIT 1');
        $st->execute([$lag_id, $spond_sted_navn]);
        $sted_id = $st->fetchColumn() ?: null;
        if (!$sted_id) {
            $pdo->prepare('INSERT INTO steder (lag_id, navn) VALUES (?, ?)')->execute([$lag_id, $spond_sted_navn]);
            $sted_id = (int)$pdo->lastInsertId();
        }
    }

    $pdo->prepare(
        'INSERT INTO treninger (lag_id, dato, starttid, sluttid, sted_id, spond_event_id, opprettet_av)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    )->execute([$lag_id, $dato, $starttid, $sluttid, $sted_id, $hendelse_id, $bruker['id']]);
    $trening_id = (int)$pdo->lastInsertId();

    // Importer deltakere: map acceptedIds via spillere.spond_id
    $pameldte = $h['responses']['acceptedIds'] ?? [];
    $ant_deltakere = 0;
    if ($pameldte) {
        $ins_d = $pdo->prepare('INSERT OR IGNORE INTO deltakelse (trening_id, spiller_id) VALUES (?, ?)');
        foreach ($pameldte as $profil_id) {
            $sp = $pdo->prepare(
                'SELECT s.id FROM spillere s
                 JOIN lag_spillere ls ON ls.spiller_id = s.id AND ls.lag_id = ?
                 WHERE s.spond_id = ? AND s.aktiv = 1 AND ls.aktiv = 1 LIMIT 1'
            );
            $sp->execute([$lag_id, $profil_id]);
            if ($sid = $sp->fetchColumn()) {
                $ins_d->execute([$trening_id, $sid]);
                $ant_deltakere += $ins_d->rowCount();
            }
        }
    }

    flash_sett('ok', "Trening importert ({$dato}). {$ant_deltakere} deltakere lagt til.");
    redirect('admin/spond-aktiviteter');
}

// ── Hent hendelser fra Spond ─────────────────────────────────────────────────
$vis_historiske = isset($_GET['historisk']);
$hendelser      = [];
$klient         = spond_klient_innlogget();
if (!$klient) {
    $feil[] = 'Spond-innlogging feilet. Sjekk innstillingene under Spond-integrasjon.';
} else {
    $hendelser = $vis_historiske
        ? $klient->hentTidligereHendelser($gruppe_id, 21, 30)
        : $klient->hentHendelser($gruppe_id, 30);
}

// Hent hvilke Spond-event-IDer som allerede er importert
$importerte = [];
$imp_stmt = $pdo->prepare('SELECT spond_event_id FROM treninger WHERE lag_id = ? AND spond_event_id IS NOT NULL');
$imp_stmt->execute([$lag_id]);
foreach ($imp_stmt->fetchAll() as $r) {
    $importerte[$r['spond_event_id']] = true;
}

$tz_oslo = new DateTimeZone('Europe/Oslo');

$sidetittel = 'Spond-aktiviteter';
require __DIR__ . '/../../includes/header.php';
?>
<div class="side-innhold side-innhold--bred">
    <div class="admin-layout">
        <?php require __DIR__ . '/sidemeny.php'; ?>
        <div>
            <div class="sidetopp">
                <h1 class="sidetopp__tittel">Spond-aktiviteter</h1>
                <a href="<?= url('admin/spond') ?>" class="knapp knapp--sekunder knapp--liten">← Spond-innstillinger</a>
            </div>

            <div style="display:flex;gap:0.5rem;margin-bottom:1.25rem">
                <a href="<?= url('admin/spond-aktiviteter') ?>"
                   class="knapp knapp--liten <?= !$vis_historiske ? 'knapp--primaer' : 'knapp--sekunder' ?>">
                    Kommende
                </a>
                <a href="<?= url('admin/spond-aktiviteter') ?>?historisk=1"
                   class="knapp knapp--liten <?= $vis_historiske ? 'knapp--primaer' : 'knapp--sekunder' ?>">
                    Siste 3 uker
                </a>
            </div>

            <?php foreach ($feil as $f): ?>
                <div class="melding melding--feil"><?= h($f) ?></div>
            <?php endforeach; ?>

            <?php if (!$feil): ?>

            <?php if (empty($hendelser)): ?>
                <div class="melding melding--info">
                    <?= $vis_historiske ? 'Ingen aktiviteter funnet de siste 3 ukene.' : 'Ingen kommende aktiviteter funnet i Spond-gruppen.' ?>
                </div>
            <?php else: ?>
            <div class="tabell-wrapper">
                <table class="tabell">
                    <thead>
                        <tr>
                            <th>Dato</th>
                            <th>Tid</th>
                            <th>Aktivitet</th>
                            <th>Sted</th>
                            <th style="text-align:right">Påmeldt</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($hendelser as $h): ?>
                        <?php
                            $start  = new DateTimeImmutable($h['startTimestamp'] ?? 'now', $tz_oslo);
                            $er_importert = isset($importerte[$h['id'] ?? '']);
                            $pameldt = count($h['responses']['acceptedIds'] ?? []);
                            $totalt  = $pameldt + count($h['responses']['declinedIds'] ?? []) + count($h['responses']['unansweredIds'] ?? []);
                        ?>
                        <tr>
                            <td><?= $start->format('d.m.Y') ?></td>
                            <td style="color:var(--gra-600)"><?= $start->format('H:i') ?></td>
                            <td><strong><?= h($h['heading'] ?? '–') ?></strong></td>
                            <td style="font-size:0.85rem;color:var(--gra-600)"><?= h($h['location']['feature'] ?? '–') ?></td>
                            <td style="text-align:right;font-size:0.9rem">
                                <?= $pameldt ?><?= $totalt ? ' / ' . $totalt : '' ?>
                            </td>
                            <td style="text-align:right">
                                <?php if ($er_importert): ?>
                                    <span class="merke merke--ok">Importert</span>
                                <?php else: ?>
                                    <form method="POST" style="display:inline">
                                        <?= csrf_felt() ?>
                                        <input type="hidden" name="hendelse_id" value="<?= h($h['id'] ?? '') ?>">
                                        <button type="submit" class="knapp knapp--primaer knapp--liten">Importer</button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>

            <?php endif; // !$feil ?>
        </div>
    </div>
</div>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
