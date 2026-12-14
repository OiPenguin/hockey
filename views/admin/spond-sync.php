<?php
declare(strict_types=1);
krev_rolle(2);

require_once __DIR__ . '/../../includes/spond.php';

$pdo    = db();
$lag_id = aktiv_lag_id();

$gruppe_id = innstilling('spond_gruppe_id', '');
if (!$gruppe_id) {
    flash_sett('feil', 'Ingen Spond-gruppe konfigurert. Gå til Spond-integrasjon og sett opp gruppe-ID.');
    redirect('admin/spond');
}

$handling = $_POST['handling'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verifiser();

    if ($handling === 'auto_koble') {
        $klient_ak = spond_klient_innlogget();
        if (!$klient_ak) {
            flash_sett('feil', 'Spond-innlogging feilet.');
            redirect('admin/spond-sync');
        }
        $gruppe_ak = $klient_ak->hentGruppeDetaljer($gruppe_id);
        $koblet = 0;
        foreach ($gruppe_ak['members'] ?? [] as $m) {
            $profil_id = $m['profile']['id'] ?? $m['id'] ?? null;
            if (!$profil_id) continue;
            // Hopp over allerede-koblede
            $chk = $pdo->prepare('SELECT id FROM spillere WHERE spond_id = ?');
            $chk->execute([$profil_id]);
            if ($chk->fetchColumn()) continue;

            $fn   = trim($m['profile']['firstName'] ?? $m['firstName'] ?? '');
            $en   = trim($m['profile']['lastName']  ?? $m['lastName']  ?? '');
            $ep   = trim($m['profile']['email']     ?? $m['email']     ?? '');
            $match = null;

            // 1. E-post-match
            if ($ep) {
                $s = $pdo->prepare(
                    'SELECT s.id FROM spillere s
                     JOIN lag_spillere ls ON ls.spiller_id = s.id AND ls.lag_id = ?
                     WHERE s.epost = ? AND s.aktiv = 1 AND s.spond_id IS NULL LIMIT 1'
                );
                $s->execute([$lag_id, $ep]);
                $match = $s->fetchColumn() ?: null;
            }
            // 2. Navne-match (eksakt)
            if (!$match && $fn && $en) {
                $s = $pdo->prepare(
                    'SELECT s.id FROM spillere s
                     JOIN lag_spillere ls ON ls.spiller_id = s.id AND ls.lag_id = ?
                     WHERE s.fornavn = ? AND s.etternavn = ? AND s.aktiv = 1 AND s.spond_id IS NULL LIMIT 1'
                );
                $s->execute([$lag_id, $fn, $en]);
                $match = $s->fetchColumn() ?: null;
            }
            if ($match) {
                $pdo->prepare('UPDATE spillere SET spond_id = ? WHERE id = ?')
                    ->execute([$profil_id, $match]);
                $koblet++;
            }
        }
        flash_sett('ok', "Auto-kobling fullført: $koblet spillere koblet til Spond-ID.");
        redirect('admin/spond-sync');
    }

    if ($handling === 'godkjenn_ny') {
        $fornavn   = trim($_POST['fornavn']      ?? '');
        $etternavn = trim($_POST['etternavn']     ?? '');
        $epost     = trim($_POST['epost']         ?? '');
        $telefon   = trim($_POST['telefon']       ?? '');
        $spond_id  = trim($_POST['spond_id']      ?? '');
        $status    = trim($_POST['spillerstatus'] ?? 'lag');
        if (!in_array($status, ['lag', 'gjest', 'passiv', 'lagledelse'], true)) $status = 'lag';

        if ($fornavn && $spond_id) {
            $s = $pdo->prepare('SELECT id FROM spillere WHERE spond_id = ?');
            $s->execute([$spond_id]);
            $global_id = $s->fetchColumn() ?: null;

            if ($global_id) {
                $ls = $pdo->prepare('SELECT id, aktiv FROM lag_spillere WHERE lag_id = ? AND spiller_id = ?');
                $ls->execute([$lag_id, $global_id]);
                $ls_row = $ls->fetch();
                if ($ls_row && !(int)$ls_row['aktiv']) {
                    $pdo->prepare('UPDATE lag_spillere SET aktiv = 1, spillerstatus = ? WHERE lag_id = ? AND spiller_id = ?')
                        ->execute([$status, $lag_id, $global_id]);
                } elseif (!$ls_row) {
                    $pdo->prepare('INSERT INTO lag_spillere (lag_id, spiller_id, spillerstatus) VALUES (?,?,?)')
                        ->execute([$lag_id, $global_id, $status]);
                }
            } else {
                $pdo->prepare('INSERT INTO spillere (fornavn, etternavn, epost, telefon, spond_id) VALUES (?,?,?,?,?)')
                    ->execute([$fornavn, $etternavn, $epost ?: null, $telefon ?: null, $spond_id]);
                $spiller_id = (int)$pdo->lastInsertId();
                $pdo->prepare('INSERT INTO lag_spillere (lag_id, spiller_id, spillerstatus) VALUES (?,?,?)')
                    ->execute([$lag_id, $spiller_id, $status]);
            }
            flash_sett('ok', $fornavn . ' ' . $etternavn . ' lagt til i laget.');
        }
        redirect('admin/spond-sync');
    }

    if ($handling === 'godkjenn_slett') {
        $spiller_id = (int)($_POST['spiller_id'] ?? 0);
        if ($spiller_id) {
            $pdo->prepare('UPDATE lag_spillere SET aktiv = 0 WHERE lag_id = ? AND spiller_id = ?')
                ->execute([$lag_id, $spiller_id]);
            flash_sett('ok', 'Spiller deaktivert i dette laget.');
        }
        redirect('admin/spond-sync');
    }

    if ($handling === 'godkjenn_status') {
        $spiller_id = (int)($_POST['spiller_id'] ?? 0);
        $ny_status  = trim($_POST['ny_status']   ?? '');
        if ($spiller_id && in_array($ny_status, ['lag', 'gjest', 'passiv', 'lagledelse'], true)) {
            $pdo->prepare('UPDATE lag_spillere SET spillerstatus = ? WHERE lag_id = ? AND spiller_id = ?')
                ->execute([$ny_status, $lag_id, $spiller_id]);
            flash_sett('ok', 'Spillerstatus oppdatert.');
        }
        redirect('admin/spond-sync');
    }
}

// ── Hent fra Spond ────────────────────────────────────────────────────────────
$feil       = [];
$klient     = spond_klient_innlogget();
$ug_navn    = [];
$spond_kart = [];

if (!$klient) {
    $feil[] = 'Spond-innlogging feilet. Sjekk innstillingene under Spond-integrasjon.';
} else {
    $gruppe = $klient->hentGruppeDetaljer($gruppe_id);
    if (!$gruppe) {
        $feil[] = 'Gruppe ikke funnet i Spond (ID: ' . $gruppe_id . ').';
    } else {
        foreach ($gruppe['subGroups'] ?? [] as $ug) {
            $ug_navn[$ug['id']] = $ug['name'] ?? $ug['id'];
        }
        foreach ($gruppe['members'] ?? [] as $m) {
            $profil_id = $m['profile']['id'] ?? $m['id'] ?? null;
            if (!$profil_id) continue;
            $spond_kart[$profil_id] = [
                'fornavn'      => $m['profile']['firstName']   ?? $m['firstName']   ?? '',
                'etternavn'    => $m['profile']['lastName']    ?? $m['lastName']    ?? '',
                'epost'        => $m['profile']['email']       ?? $m['email']       ?? '',
                'telefon'      => $m['profile']['phoneNumber'] ?? $m['phoneNumber'] ?? '',
                'profil_id'    => $profil_id,
                'undergrupper' => $m['subGroupIds'] ?? [],
            ];
        }
    }
}

$ugmap = json_decode(innstilling('spond_subgruppe_map', '{}'), true) ?? [];

// Prioritet: mer spesifikk status slår Lag når en spiller er i flere undergrupper
$status_vekt = ['gjest' => 3, 'passiv' => 2, 'lagledelse' => 1, 'lag' => 0];

// ── Last DB-spillere for dette laget ─────────────────────────────────────────
$ls_stmt = $pdo->prepare(
    'SELECT s.id AS spiller_id, s.fornavn, s.etternavn, s.epost, s.spond_id,
            ls.spillerstatus
     FROM spillere s
     JOIN lag_spillere ls ON ls.spiller_id = s.id AND ls.lag_id = ?
     WHERE s.aktiv = 1 AND ls.aktiv = 1'
);
$ls_stmt->execute([$lag_id]);
$db_spillere  = $ls_stmt->fetchAll();
$db_spond_map = [];
foreach ($db_spillere as $row) {
    if ($row['spond_id']) $db_spond_map[$row['spond_id']] = $row;
}

// ── Beregn avvik ─────────────────────────────────────────────────────────────
$nye = [];
foreach ($spond_kart as $profil_id => $m) {
    if (isset($db_spond_map[$profil_id])) continue;
    $status = 'lag';
    $maks_vekt = -1;
    foreach ($m['undergrupper'] as $ugid) {
        if (isset($ugmap[$ugid])) {
            $vekt = $status_vekt[$ugmap[$ugid]] ?? 0;
            if ($vekt > $maks_vekt) { $status = $ugmap[$ugid]; $maks_vekt = $vekt; }
        }
    }
    $nye[] = array_merge($m, ['forventet_status' => $status]);
}

$fjernet = [];
foreach ($db_spond_map as $spond_id => $row) {
    if (!isset($spond_kart[$spond_id])) $fjernet[] = $row;
}

$status_endret = [];
foreach ($db_spond_map as $spond_id => $row) {
    if (!isset($spond_kart[$spond_id])) continue;
    $m          = $spond_kart[$spond_id];
    $forventet  = null;
    $maks_vekt  = -1;
    foreach ($m['undergrupper'] as $ugid) {
        if (isset($ugmap[$ugid])) {
            $vekt = $status_vekt[$ugmap[$ugid]] ?? 0;
            if ($vekt > $maks_vekt) { $forventet = $ugmap[$ugid]; $maks_vekt = $vekt; }
        }
    }
    if ($forventet !== null && $forventet !== $row['spillerstatus']) {
        $status_endret[] = array_merge($row, [
            'forventet_status' => $forventet,
            'profil_id'        => $spond_id,
        ]);
    }
}

$status_navn = [
    'lag'        => 'Lag',
    'gjest'      => 'Gjest',
    'passiv'     => 'Passiv',
    'lagledelse' => 'Lagledelse',
];

$sidetittel = 'Synkroniser Spond';
require __DIR__ . '/../../includes/header.php';
?>
<div class="side-innhold side-innhold--bred">
    <div class="admin-layout">
        <?php require __DIR__ . '/sidemeny.php'; ?>
        <div>
            <div class="sidetopp">
                <h1 class="sidetopp__tittel">Synkroniser Spond</h1>
                <div class="knapp-rad" style="margin-top:0">
                    <a href="<?= url('admin/spond') ?>" class="knapp knapp--sekunder knapp--liten">← Spond-innstillinger</a>
                </div>
            </div>

            <?php foreach ($feil as $f): ?>
                <div class="melding melding--feil"><?= h($f) ?></div>
            <?php endforeach; ?>

            <?php if (!empty($feil)): ?>
                <p><a href="<?= url('admin/spond') ?>">Gå til Spond-innstillinger</a> for å fikse problemet.</p>
            <?php else: ?>

            <?php if (empty($nye) && empty($fjernet) && empty($status_endret)): ?>
                <div class="melding melding--ok">
                    <strong>Alt er synkronisert.</strong> Ingen avvik mellom Spond og spillerlisten.
                </div>
            <?php endif; ?>

            <!-- Nye i Spond -->
            <?php if (!empty($nye)): ?>
            <div class="kort" style="margin-bottom:1.5rem">
                <div class="kort__tittel" style="display:flex;align-items:center;gap:0.5rem;flex-wrap:wrap">
                    Nye i Spond
                    <span class="merke merke--ok"><?= count($nye) ?></span>
                    <form method="POST" style="margin-left:auto">
                        <?= csrf_felt() ?>
                        <input type="hidden" name="handling" value="auto_koble">
                        <button class="knapp knapp--sekunder knapp--liten" type="submit"
                                title="Kobler automatisk mot eksisterende spillere via e-post eller navn">
                            Auto-koble eksisterende
                        </button>
                    </form>
                </div>
                <p style="color:var(--gra-600);font-size:0.9rem;margin-bottom:1rem">
                    Disse finnes i Spond-gruppen men ikke i spillerlisten (uten Spond-ID-kobling).
                    Bruk «Auto-koble» for å matche mot allerede importerte spillere via e-post eller navn.
                </p>
                <?php foreach ($nye as $m): ?>
                <div style="display:flex;align-items:center;justify-content:space-between;gap:1rem;padding:0.6rem 0;border-top:1px solid var(--gra-200);flex-wrap:wrap">
                    <div style="flex:1 1 auto;min-width:180px">
                        <strong><?= h($m['fornavn'] . ' ' . $m['etternavn']) ?></strong>
                        <?php if ($m['epost']): ?>
                            <span style="color:var(--gra-600);font-size:0.85rem;margin-left:0.5rem"><?= h($m['epost']) ?></span>
                        <?php endif; ?>
                        <?php if (!empty($m['undergrupper'])): ?>
                        <div style="font-size:0.8rem;margin-top:0.25rem;display:flex;gap:0.3rem;flex-wrap:wrap">
                            <?php foreach ($m['undergrupper'] as $ugid): ?>
                                <span class="merke merke--gra"><?= h($ug_navn[$ugid] ?? $ugid) ?></span>
                            <?php endforeach; ?>
                        </div>
                        <?php endif; ?>
                    </div>
                    <form method="POST" style="display:flex;align-items:center;gap:0.5rem;flex-shrink:0;flex-wrap:wrap">
                        <?= csrf_felt() ?>
                        <input type="hidden" name="handling"  value="godkjenn_ny">
                        <input type="hidden" name="fornavn"   value="<?= h($m['fornavn']) ?>">
                        <input type="hidden" name="etternavn" value="<?= h($m['etternavn']) ?>">
                        <input type="hidden" name="epost"     value="<?= h($m['epost']) ?>">
                        <input type="hidden" name="telefon"   value="<?= h($m['telefon'] ?? '') ?>">
                        <input type="hidden" name="spond_id"  value="<?= h($m['profil_id']) ?>">
                        <select name="spillerstatus" class="felt__input" style="padding:0.3rem 0.5rem;font-size:0.85rem">
                            <?php foreach ($status_navn as $val => $lbl): ?>
                                <option value="<?= $val ?>" <?= $m['forventet_status'] === $val ? 'selected' : '' ?>><?= h($lbl) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <button class="knapp knapp--primaer knapp--liten" type="submit">Legg til</button>
                    </form>
                </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>

            <!-- Fjernet fra Spond -->
            <?php if (!empty($fjernet)): ?>
            <div class="kort" style="margin-bottom:1.5rem">
                <div class="kort__tittel" style="display:flex;align-items:center;gap:0.5rem">
                    Fjernet fra Spond
                    <span class="merke merke--feil"><?= count($fjernet) ?></span>
                </div>
                <p style="color:var(--gra-600);font-size:0.9rem;margin-bottom:1rem">
                    Disse spillerne har en Spond-ID-kobling men finnes ikke lenger i Spond-gruppen.
                </p>
                <?php foreach ($fjernet as $row): ?>
                <div style="display:flex;align-items:center;justify-content:space-between;gap:1rem;padding:0.6rem 0;border-top:1px solid var(--gra-200);flex-wrap:wrap">
                    <div style="flex:1 1 auto">
                        <strong><?= h($row['fornavn'] . ' ' . $row['etternavn']) ?></strong>
                        <?php if ($row['epost']): ?>
                            <span style="color:var(--gra-600);font-size:0.85rem;margin-left:0.5rem"><?= h($row['epost']) ?></span>
                        <?php endif; ?>
                        <div style="font-size:0.8rem;color:var(--gra-500);margin-top:0.2rem">
                            Status: <?= h($status_navn[$row['spillerstatus']] ?? $row['spillerstatus']) ?>
                        </div>
                    </div>
                    <form method="POST" style="display:flex;gap:0.5rem;flex-shrink:0">
                        <?= csrf_felt() ?>
                        <input type="hidden" name="handling"   value="godkjenn_slett">
                        <input type="hidden" name="spiller_id" value="<?= (int)$row['spiller_id'] ?>">
                        <button class="knapp knapp--sekunder knapp--liten" type="submit"
                                onclick="return confirm('Deaktiver <?= h(addslashes($row['fornavn'] . ' ' . $row['etternavn'])) ?> i dette laget?')">
                            Deaktiver
                        </button>
                    </form>
                </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>

            <!-- Endret undergruppe / status -->
            <?php if (!empty($status_endret)): ?>
            <div class="kort" style="margin-bottom:1.5rem">
                <div class="kort__tittel" style="display:flex;align-items:center;gap:0.5rem">
                    Endret undergruppe
                    <span class="merke merke--adv"><?= count($status_endret) ?></span>
                </div>
                <p style="color:var(--gra-600);font-size:0.9rem;margin-bottom:1rem">
                    Undergruppen i Spond tilsier en annen spillerstatus enn det som er registrert.
                </p>
                <?php foreach ($status_endret as $row): ?>
                <div style="display:flex;align-items:center;justify-content:space-between;gap:1rem;padding:0.6rem 0;border-top:1px solid var(--gra-200);flex-wrap:wrap">
                    <div style="flex:1 1 auto">
                        <strong><?= h($row['fornavn'] . ' ' . $row['etternavn']) ?></strong>
                        <span style="color:var(--gra-600);font-size:0.85rem;margin-left:0.5rem">
                            <?= h($status_navn[$row['spillerstatus']] ?? $row['spillerstatus']) ?>
                            &rarr;
                            <?= h($status_navn[$row['forventet_status']] ?? $row['forventet_status']) ?>
                        </span>
                    </div>
                    <form method="POST" style="display:flex;gap:0.5rem;flex-shrink:0">
                        <?= csrf_felt() ?>
                        <input type="hidden" name="handling"   value="godkjenn_status">
                        <input type="hidden" name="spiller_id" value="<?= (int)$row['spiller_id'] ?>">
                        <input type="hidden" name="ny_status"  value="<?= h($row['forventet_status']) ?>">
                        <button class="knapp knapp--primaer knapp--liten" type="submit">Oppdater</button>
                    </form>
                </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>

            <?php endif; // !empty($feil) ?>
        </div>
    </div>
</div>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
