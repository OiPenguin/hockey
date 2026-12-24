<?php
declare(strict_types=1);
krev_rolle(1);

$bruker = innlogget_bruker();
$feil   = [];

$lag_id = aktiv_lag_id();
$spiller_stmt = db()->prepare(
    'SELECT s.*, ls.posisjon1, ls.posisjon2, ls.posisjon3, ls.draktnummer,
            ls.foretrukket_medspiller1, ls.foretrukket_medspiller2
     FROM spillere s
     JOIN lag_spillere ls ON ls.spiller_id = s.id AND ls.lag_id = ? AND ls.bruker_id = ?
     WHERE s.aktiv = 1 LIMIT 1'
);
$spiller_stmt->execute([$lag_id, $bruker['id']]);
$spiller = $spiller_stmt->fetch() ?: null;

$sp_stmt = db()->prepare(
    'SELECT s.id, s.fornavn, s.etternavn FROM spillere s
     JOIN lag_spillere ls ON ls.spiller_id = s.id AND ls.lag_id = ? AND ls.aktiv = 1
     WHERE s.aktiv = 1 ORDER BY s.etternavn, s.fornavn'
);
$sp_stmt->execute([$lag_id]);
$alle_spillere = $sp_stmt->fetchAll();

$posisjon_navn = [
    'keeper'       => 'Keeper',
    'venstre_back' => 'Venstre back',
    'hoeyre_back'  => 'Høyre back',
    'venstre_wing' => 'Venstre ving',
    'senter'       => 'Senter',
    'hoeyre_wing'  => 'Høyre ving',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verifiser();
    $handling = $_POST['handling'] ?? '';

    if ($handling === 'brukernavn') {
        $navn = trim($_POST['navn'] ?? '');
        if (!$navn) {
            $feil[] = 'Navn er påkrevd.';
        } else {
            db()->prepare('UPDATE brukere SET navn = ? WHERE id = ?')->execute([$navn, $bruker['id']]);
            $_SESSION['bruker']['navn'] = $navn;
            flash_sett('ok', 'Navn oppdatert.');
            redirect('min-profil');
        }

    } elseif ($handling === 'passord') {
        $gammelt = $_POST['gammelt_passord'] ?? '';
        $nytt    = $_POST['nytt_passord']    ?? '';
        $nytt2   = $_POST['nytt_passord2']   ?? '';

        $rad = db()->prepare('SELECT passord_hash FROM brukere WHERE id = ?');
        $rad->execute([$bruker['id']]);
        $row = $rad->fetch();

        if (!$row || !password_verify($gammelt, $row['passord_hash'])) {
            $feil[] = 'Nåværende passord er feil.';
        } elseif (strlen($nytt) < 10) {
            $feil[] = 'Nytt passord må være minst 10 tegn.';
        } elseif ($nytt !== $nytt2) {
            $feil[] = 'De to passordene er ikke like.';
        } else {
            db()->prepare('UPDATE brukere SET passord_hash = ? WHERE id = ?')
               ->execute([password_hash($nytt, PASSWORD_BCRYPT), $bruker['id']]);
            flash_sett('ok', 'Passord endret.');
            redirect('min-profil');
        }

    } elseif ($handling === 'spiller' && $spiller) {
        $dn = (int)($_POST['draktnummer'] ?? 0);
        $data = [
            'epost'   => strtolower(trim($_POST['epost'] ?? '')) ?: null,
            'telefon' => trim($_POST['telefon'] ?? '') ?: null,
            'adresse' => trim($_POST['adresse'] ?? '') ?: null,
            'posisjon1' => $_POST['posisjon1'] ?? null ?: null,
            'posisjon2' => $_POST['posisjon2'] ?? null ?: null,
            'posisjon3' => $_POST['posisjon3'] ?? null ?: null,
            'draktnummer' => $dn >= 1 && $dn <= 99 ? $dn : null,
            'foretrukket_medspiller1' => (int)($_POST['medspiller1'] ?? 0) ?: null,
            'foretrukket_medspiller2' => (int)($_POST['medspiller2'] ?? 0) ?: null,
        ];
        db()->prepare(
            'UPDATE lag_spillere SET posisjon1=?, posisjon2=?, posisjon3=?, draktnummer=?,
             foretrukket_medspiller1=?, foretrukket_medspiller2=?
             WHERE spiller_id=? AND lag_id=?'
        )->execute([
            $data['posisjon1'], $data['posisjon2'], $data['posisjon3'], $data['draktnummer'],
            $data['foretrukket_medspiller1'], $data['foretrukket_medspiller2'],
            $spiller['id'], $lag_id
        ]);
        db()->prepare('UPDATE spillere SET epost=?, telefon=?, adresse=? WHERE id=?')
            ->execute([$data['epost'], $data['telefon'], $data['adresse'], $spiller['id']]);
        flash_sett('ok', 'Spillerprofil oppdatert.');
        redirect('min-profil');

    } elseif ($handling === 'spraak') {
        $ny_spraak = in_array($_POST['spraak'] ?? '', ['nb', 'en']) ? $_POST['spraak'] : 'nb';
        db()->prepare('UPDATE brukere SET spraak = ?, spraak_tilpasset = 1 WHERE id = ?')
            ->execute([$ny_spraak, $bruker['id']]);
        $_SESSION['bruker']['spraak'] = $ny_spraak;
        flash_sett('ok', 'Språk oppdatert.');
        redirect('min-profil');

    } elseif ($handling === 'deaktiver_totp' && har_rolle(3)) {
        db()->prepare('UPDATE brukere SET totp_secret = NULL, totp_aktiv = 0, totp_backup_koder = NULL WHERE id = ?')
           ->execute([$bruker['id']]);
        flash_sett('ok', 'Tofaktorautentisering deaktivert.');
        redirect('min-profil');
    }
}

$sidetittel = 'Min profil';
require __DIR__ . '/../includes/header.php';
?>
<div class="side-innhold<?= har_rolle(2) ? ' side-innhold--bred' : '' ?>">
<?php if (har_rolle(2)): ?>
<div class="admin-layout">
    <?php require __DIR__ . '/admin/sidemeny.php'; ?>
    <div>
<?php endif; ?>

    <div class="sidetopp">
        <h1 class="sidetopp__tittel">Min profil</h1>
        <span class="merke merke--gra"><?= h(rollenavn((int)($_SESSION['bruker_rolle'] ?? 0))) ?></span>
    </div>

    <?php if (!empty($feil)): ?>
        <div class="melding melding--feil" style="margin-bottom:var(--gap-m)">
            <?php foreach ($feil as $f): ?><p><?= h($f) ?></p><?php endforeach; ?>
        </div>
    <?php endif; ?>

    <!-- Visningsnavn -->
    <div class="kort kort--kompakt" style="margin-bottom:var(--gap-m)">
        <div class="kort__tittel">Visningsnavn</div>
        <form method="POST" style="display:flex;gap:0.5rem;align-items:flex-end">
            <?= csrf_felt() ?>
            <input type="hidden" name="handling" value="brukernavn">
            <div class="felt" style="margin:0;flex:1">
                <label for="navn">Navn i appen</label>
                <input type="text" id="navn" name="navn" value="<?= h($bruker['navn']) ?>" required>
            </div>
            <button class="knapp knapp--primaer" type="submit" style="white-space:nowrap">Lagre</button>
        </form>
        <p style="font-size:0.8rem;color:var(--gra-500);margin-top:0.4rem;margin-bottom:0">Innlogging: <?= h($bruker['epost']) ?></p>
    </div>

    <!-- Endre passord -->
    <div class="kort kort--kompakt" style="margin-bottom:var(--gap-m)">
        <div class="kort__tittel">Endre passord</div>
        <form method="POST" style="display:grid;gap:0.5rem;max-width:380px">
            <?= csrf_felt() ?>
            <input type="hidden" name="handling" value="passord">
            <div class="felt" style="margin:0">
                <label for="gammelt_passord">Nåværende passord</label>
                <div class="passord-wrapper">
                    <input type="password" id="gammelt_passord" name="gammelt_passord" autocomplete="current-password">
                    <?= passord_toggle_knapp('gammelt_passord') ?>
                </div>
            </div>
            <div class="felt" style="margin:0">
                <label for="nytt_passord">Nytt passord <span class="hint">(minst 10 tegn)</span></label>
                <div class="passord-wrapper">
                    <input type="password" id="nytt_passord" name="nytt_passord" autocomplete="new-password" data-1p-ignore data-lpignore="true">
                    <?= passord_toggle_knapp('nytt_passord') ?>
                </div>
            </div>
            <div class="felt" style="margin:0">
                <label for="nytt_passord2">Gjenta nytt passord</label>
                <div class="passord-wrapper">
                    <input type="password" id="nytt_passord2" name="nytt_passord2" autocomplete="new-password" data-1p-ignore data-lpignore="true">
                    <?= passord_toggle_knapp('nytt_passord2') ?>
                </div>
            </div>
            <div>
                <button class="knapp knapp--primaer" type="submit">Endre passord</button>
            </div>
        </form>
    </div>

    <?php if ($spiller): ?>
    <!-- Spillerprofil (kontakt + posisjoner + medspillere) -->
    <form method="POST" class="kort kort--kompakt" style="margin-bottom:var(--gap-m)">
        <div class="kort__tittel">Spillerprofil</div>
        <?= csrf_felt() ?>
        <input type="hidden" name="handling" value="spiller">

        <!-- Kontaktinformasjon -->
        <div style="font-size:0.8rem;font-weight:600;color:var(--gra-600);margin-bottom:0.4rem;margin-top:0.25rem">Kontaktinformasjon</div>
        <div class="felt-rad" style="margin-bottom:var(--gap-m)">
            <div class="felt" style="margin:0">
                <label for="epost">E-post</label>
                <input type="email" id="epost" name="epost" value="<?= h($spiller['epost'] ?? '') ?>" placeholder="din@epost.no" autocomplete="email">
            </div>
            <div class="felt" style="margin:0">
                <label for="telefon">Telefon</label>
                <input type="tel" id="telefon" name="telefon" value="<?= h($spiller['telefon'] ?? '') ?>" placeholder="+47 000 00 000" autocomplete="tel">
            </div>
            <div class="felt" style="margin:0">
                <label for="adresse">Adresse</label>
                <input type="text" id="adresse" name="adresse" value="<?= h($spiller['adresse'] ?? '') ?>" placeholder="Gateadresse, poststed" autocomplete="street-address">
            </div>
            <div class="felt" style="margin:0">
                <label for="draktnummer">Draktnummer</label>
                <input type="number" id="draktnummer" name="draktnummer" min="1" max="99"
                       value="<?= (int)($spiller['draktnummer'] ?? 0) ?: '' ?>"
                       placeholder="–" style="width:80px">
            </div>
        </div>

        <!-- Posisjonsønsker -->
        <div style="font-size:0.8rem;font-weight:600;color:var(--gra-600);margin-bottom:0.4rem">Foretrukket posisjon</div>
        <div class="felt-rad" style="margin-bottom:var(--gap-m)">
            <?php foreach (['posisjon1' => '1. valg', 'posisjon2' => '2. valg', 'posisjon3' => '3. valg'] as $felt => $etikett): ?>
            <div class="felt" style="margin:0">
                <label for="<?= $felt ?>"><?= $etikett ?></label>
                <select id="<?= $felt ?>" name="<?= $felt ?>">
                    <option value="">– Ikke satt –</option>
                    <?php foreach ($posisjon_navn as $v => $n): ?>
                        <option value="<?= h($v) ?>" <?= ($spiller[$felt] ?? '') === $v ? 'selected' : '' ?>><?= h($n) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php endforeach; ?>
        </div>

        <!-- Foretrukket medspiller -->
        <div style="font-size:0.8rem;font-weight:600;color:var(--gra-600);margin-bottom:0.4rem">Foretrukket medspiller</div>
        <div class="felt-rad" style="margin-bottom:var(--gap-m)">
            <?php foreach (['medspiller1' => '1. valg', 'medspiller2' => '2. valg'] as $felt => $etikett): ?>
            <div class="felt" style="margin:0">
                <label for="<?= $felt ?>"><?= $etikett ?></label>
                <select id="<?= $felt ?>" name="<?= $felt ?>">
                    <option value="">– Ingen –</option>
                    <?php $db_felt = str_replace('medspiller', 'foretrukket_medspiller', $felt); ?>
                    <?php foreach ($alle_spillere as $ms): ?>
                        <?php if ($ms['id'] === $spiller['id']) continue; ?>
                        <option value="<?= $ms['id'] ?>" <?= (int)($spiller[$db_felt] ?? 0) === $ms['id'] ? 'selected' : '' ?>>
                            <?= h($ms['fornavn'] . ' ' . $ms['etternavn']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php endforeach; ?>
        </div>

        <button class="knapp knapp--primaer" type="submit">Lagre spillerprofil</button>
    </form>
    <?php else: ?>
    <div class="melding melding--info" style="margin-bottom:var(--gap-m)">
        Ingen spillerprofil er koblet til denne kontoen.
        <?php if (har_rolle(2)): ?>
            En administrator kan koble profilen under <a href="<?= url('admin/spillere') ?>">spillerredigering</a>.
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <?php if (har_rolle(3)): ?>
    <!-- Tofaktorautentisering (superadmin) -->
    <?php
    try {
        $totp_bruker = db()->prepare('SELECT totp_aktiv, totp_backup_koder FROM brukere WHERE id = ? LIMIT 1');
        $totp_bruker->execute([$bruker['id']]);
        $totp_data = $totp_bruker->fetch();
    } catch (Exception $_e) { $totp_data = []; }
    $totp_aktiv = !empty($totp_data['totp_aktiv']);
    $backup_ant = $totp_aktiv ? count(json_decode($totp_data['totp_backup_koder'] ?? '[]', true) ?: []) : 0;
    ?>
    <div class="kort kort--kompakt" style="margin-bottom:var(--gap-m)">
        <div class="kort__tittel">Tofaktorautentisering</div>
        <?php if ($totp_aktiv): ?>
        <div style="display:flex;align-items:center;gap:0.5rem;margin-bottom:0.75rem">
            <span class="merke merke--ok">Aktiv</span>
            <span style="font-size:0.875rem;color:var(--gra-600)"><?= $backup_ant ?> backup-kode(r) igjen</span>
        </div>
        <p style="font-size:0.875rem;color:var(--gra-600);margin-bottom:1rem">
            Innlogging krever kode fra autentiserings-appen i tillegg til passord.
        </p>
        <div class="knapp-rad" style="margin:0">
            <a href="<?= url('totp-oppsett') ?>?retur=tving" class="knapp knapp--sekunder knapp--liten">Generer nye backup-koder</a>
            <form method="POST" style="display:contents">
                <?= csrf_felt() ?>
                <input type="hidden" name="handling" value="deaktiver_totp">
                <button type="submit" class="knapp knapp--fare knapp--liten"
                        data-slett-bekreft="Deaktiver tofaktorautentisering? Du kan aktivere det igjen når som helst.">
                    Deaktiver TOTP
                </button>
            </form>
        </div>
        <?php else: ?>
        <p style="font-size:0.875rem;color:var(--gra-600);margin-bottom:1rem">
            Legg til et ekstra lag sikkerhet ved innlogging. Krever en autentiserings-app på telefonen.
        </p>
        <a href="<?= url('totp-oppsett') ?>" class="knapp knapp--primaer knapp--liten">Aktiver tofaktorautentisering</a>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <!-- Språkvalg (alltid nederst) -->
    <div class="kort kort--kompakt" style="margin-bottom:var(--gap-m)">
        <div class="kort__tittel">Språk / Language</div>
        <form method="POST" style="display:flex;gap:0.5rem;align-items:flex-end;flex-wrap:wrap">
            <?= csrf_felt() ?>
            <input type="hidden" name="handling" value="spraak">
            <div class="felt" style="margin:0;flex:1;min-width:140px">
                <label for="spraak">Visningsspråk</label>
                <select id="spraak" name="spraak">
                    <option value="nb" <?= ($bruker['spraak'] ?? 'nb') === 'nb' ? 'selected' : '' ?>>Norsk bokmål</option>
                    <option value="en" <?= ($bruker['spraak'] ?? 'nb') === 'en' ? 'selected' : '' ?>>English</option>
                </select>
            </div>
            <button class="knapp knapp--sekunder" type="submit" style="white-space:nowrap">Lagre</button>
        </form>
    </div>

<?php if (har_rolle(2)): ?>
    </div>
</div>
<?php endif; ?>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
