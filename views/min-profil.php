<?php
declare(strict_types=1);
krev_rolle(1);

$bruker = innlogget_bruker();
$feil   = [];

$lag_id = aktiv_lag_id();
$spiller_stmt = db()->prepare(
    'SELECT s.*, ls.posisjon1, ls.posisjon2, ls.posisjon3,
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
        $data = [
            'epost'   => strtolower(trim($_POST['epost'] ?? '')) ?: null,
            'telefon' => trim($_POST['telefon'] ?? '') ?: null,
            'adresse' => trim($_POST['adresse'] ?? '') ?: null,
            'posisjon1' => $_POST['posisjon1'] ?? null ?: null,
            'posisjon2' => $_POST['posisjon2'] ?? null ?: null,
            'posisjon3' => $_POST['posisjon3'] ?? null ?: null,
            'foretrukket_medspiller1' => (int)($_POST['medspiller1'] ?? 0) ?: null,
            'foretrukket_medspiller2' => (int)($_POST['medspiller2'] ?? 0) ?: null,
        ];
        db()->prepare(
            'UPDATE lag_spillere SET posisjon1=?, posisjon2=?, posisjon3=?,
             foretrukket_medspiller1=?, foretrukket_medspiller2=?
             WHERE spiller_id=? AND lag_id=?'
        )->execute([
            $data['posisjon1'], $data['posisjon2'], $data['posisjon3'],
            $data['foretrukket_medspiller1'], $data['foretrukket_medspiller2'],
            $spiller['id'], $lag_id
        ]);
        db()->prepare('UPDATE spillere SET epost=?, telefon=?, adresse=? WHERE id=?')
            ->execute([$data['epost'], $data['telefon'], $data['adresse'], $spiller['id']]);
        flash_sett('ok', 'Spillerprofil oppdatert.');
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
        <span class="merke merke--gra"><?= h(rollenavn((int)($_SESSION['bruker_rolle'] ?? 0))) ?> – <?= h($bruker['epost']) ?></span>
    </div>

    <?php if (!empty($feil)): ?>
        <div class="melding melding--feil">
            <?php foreach ($feil as $f): ?><p><?= h($f) ?></p><?php endforeach; ?>
        </div>
    <?php endif; ?>

    <div class="profilseksjoner">

        <div class="kort">
            <div class="kort__tittel">Visningsnavn</div>
            <form method="POST">
                <?= csrf_felt() ?>
                <input type="hidden" name="handling" value="brukernavn">
                <div class="felt" style="margin-bottom:var(--gap-m)">
                    <label for="navn">Navn som vises i appen</label>
                    <input type="text" id="navn" name="navn" value="<?= h($bruker['navn']) ?>" required autofocus>
                </div>
                <button class="knapp knapp--primaer" type="submit">Lagre navn</button>
            </form>
        </div>

        <div class="kort">
            <div class="kort__tittel">Endre passord</div>
            <form method="POST">
                <?= csrf_felt() ?>
                <input type="hidden" name="handling" value="passord">
                <div class="felt" style="margin-bottom:var(--gap-m)">
                    <label for="gammelt_passord">Nåværende passord</label>
                    <div class="passord-wrapper">
                        <input type="password" id="gammelt_passord" name="gammelt_passord" autocomplete="current-password">
                        <?= passord_toggle_knapp('gammelt_passord') ?>
                    </div>
                </div>
                <div class="felt" style="margin-bottom:var(--gap-m)">
                    <label for="nytt_passord">Nytt passord <span class="hint" style="display:inline;margin-left:0.5rem">(minst 10 tegn)</span></label>
                    <div class="passord-wrapper">
                        <input type="password" id="nytt_passord" name="nytt_passord" autocomplete="new-password">
                        <?= passord_toggle_knapp('nytt_passord') ?>
                    </div>
                </div>
                <div class="felt" style="margin-bottom:var(--gap-m)">
                    <label for="nytt_passord2">Gjenta nytt passord</label>
                    <div class="passord-wrapper">
                        <input type="password" id="nytt_passord2" name="nytt_passord2" autocomplete="new-password">
                        <?= passord_toggle_knapp('nytt_passord2') ?>
                    </div>
                </div>
                <button class="knapp knapp--primaer" type="submit">Endre passord</button>
            </form>
        </div>

    </div>

    <?php if ($spiller): ?>
    <form method="POST" class="kort" style="margin-top:var(--gap-l)">
        <div class="kort__tittel">Spillerprofil</div>
        <?= csrf_felt() ?>
        <input type="hidden" name="handling" value="spiller">

        <div class="felt-rad" style="grid-template-columns:1fr 1fr 1fr">
            <?php foreach (['posisjon1' => 'Foretrukket posisjon', 'posisjon2' => 'Andrevalg', 'posisjon3' => 'Tredjevalg'] as $felt => $etikett): ?>
            <div class="felt" style="margin-bottom:var(--gap-m)">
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

        <div class="felt-rad" style="grid-template-columns:1fr 1fr 1fr 1fr">
            <div class="felt" style="margin-bottom:var(--gap-m)">
                <label for="epost">E-post</label>
                <input type="email" id="epost" name="epost" value="<?= h((string)($spiller['epost'] ?? '')) ?>">
            </div>
            <div class="felt" style="margin-bottom:var(--gap-m)">
                <label for="telefon">Telefon</label>
                <input type="tel" id="telefon" name="telefon" value="<?= h((string)($spiller['telefon'] ?? '')) ?>">
            </div>
            <?php foreach (['medspiller1' => 'Foretrukket medspiller', 'medspiller2' => 'Andrevalg'] as $felt => $etikett): ?>
            <div class="felt" style="margin-bottom:var(--gap-m)">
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

        <div class="felt" style="margin-bottom:var(--gap-m)">
            <label for="adresse">Adresse</label>
            <input type="text" id="adresse" name="adresse" value="<?= h((string)($spiller['adresse'] ?? '')) ?>">
        </div>

        <button class="knapp knapp--primaer" type="submit">Lagre spillerprofil</button>
    </form>
    <?php else: ?>
    <div class="melding melding--info" style="margin-top:var(--gap-l)">
        Ingen spillerprofil er koblet til denne kontoen.
        <?php if (har_rolle(2)): ?>
            En administrator kan koble profilen under <a href="<?= url('admin/spillere') ?>">spillerredigering</a>.
        <?php endif; ?>
    </div>
    <?php endif; ?>

<?php if (har_rolle(2)): ?>
    </div>
</div>
<?php endif; ?>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
