<?php
declare(strict_types=1);
krev_rolle(1);

$bruker = innlogget_bruker();
$feil   = [];

// Hent alle lag bruker har spillerprofil i
$lp_stmt = db()->prepare(
    'SELECT l.id, l.navn, l.slug,
            ls.posisjon1, ls.posisjon2, ls.posisjon3, ls.draktnummer,
            ls.foretrukket_medspiller1, ls.foretrukket_medspiller2, ls.spiller_id,
            s.fornavn, s.etternavn, s.visningsnavn,
            s.epost AS spiller_epost, s.telefon, s.adresse, s.id AS spillere_id
     FROM lag_spillere ls
     JOIN lag l ON l.id = ls.lag_id AND l.aktiv = 1
     JOIN spillere s ON s.id = ls.spiller_id AND s.aktiv = 1
     WHERE ls.bruker_id = ?
     ORDER BY l.id'
);
$lp_stmt->execute([$bruker['id']]);
$lag_profiler = $lp_stmt->fetchAll();

// Hent fargeinnstillinger per lag
$lag_farger = [];
foreach ($lag_profiler as $lp) {
    $ins = db()->prepare("SELECT nokkel, verdi FROM innstillinger WHERE lag_id = ? AND nokkel IN ('farge_primaer','farge_aksent','farge_bakgrunn')");
    $ins->execute([$lp['id']]);
    $lag_farger[$lp['id']] = array_column($ins->fetchAll(), 'verdi', 'nokkel');
}

// Medspillere per lag
$alle_spillere_per_lag = [];
foreach ($lag_profiler as $lp) {
    $sp = db()->prepare(
        'SELECT s.id, s.fornavn, s.etternavn FROM spillere s
         JOIN lag_spillere ls ON ls.spiller_id = s.id AND ls.lag_id = ? AND ls.aktiv = 1
         WHERE s.aktiv = 1 ORDER BY s.etternavn, s.fornavn'
    );
    $sp->execute([$lp['id']]);
    $alle_spillere_per_lag[$lp['id']] = $sp->fetchAll();
}

$posisjon_navn = [
    'keeper'       => 'Keeper',
    'venstre_back' => 'Venstre back',
    'hoeyre_back'  => 'Høyre back',
    'venstre_wing' => 'Venstre ving',
    'senter'       => 'Senter',
    'hoeyre_wing'  => 'Høyre ving',
];

// Global spillerinfo (fra første lag, spillere er globale)
$spiller = $lag_profiler[0] ?? null;

// Aktiv fane — standard personalia; POST-feil styrer til riktig fane
$aktiv_fane = $_GET['fane'] ?? 'personalia';

// Selvsletting
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['handling'] ?? '') === 'slett_meg') {
    csrf_verifiser();
    $bruker_id = (int)($_SESSION['bruker_id'] ?? 0);
    if ($bruker_id && !har_rolle(3)) {
        require_once __DIR__ . '/../includes/epost.php';
        // Varsle admins
        $adm_stmt = db()->prepare("SELECT epost, navn FROM brukere WHERE lag_id = ? AND rolle >= 2 AND aktiv = 1");
        $adm_stmt->execute([aktiv_lag_id()]);
        foreach ($adm_stmt->fetchAll() as $adm) {
            $navn_bruker = $bruker['navn'] ?? '';
            send_epost($adm['epost'], 'Bruker har slettet sin konto',
                "Bruker {$navn_bruker} har slettet sin konto i " . innstilling('sitenavn', 'Hockey-app') . '.');
        }
        // Fjern koblet spillerprofil (løsner kobling, beholder spiller)
        db()->prepare('UPDATE lag_spillere SET bruker_id = NULL WHERE bruker_id = ?')->execute([$bruker_id]);
        db()->prepare("DELETE FROM passord_tokens WHERE bruker_id = ?")->execute([$bruker_id]);
        db()->prepare("DELETE FROM innlogging_tokens WHERE bruker_id = ?")->execute([$bruker_id]);
        db()->prepare('DELETE FROM brukere WHERE id = ?')->execute([$bruker_id]);
        session_destroy();
        header('Location: ' . rtrim(APP_URL, '/') . '/' . aktiv_lag()['slug'] . '?slettet=1');
        exit;
    }
}

// POST-håndtering
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verifiser();
    $handling = $_POST['handling'] ?? '';

    if ($handling === 'personalia') {
        $navn = trim($_POST['navn'] ?? '');
        if (!$navn) {
            $feil[] = t('navn_paakrevd');
            $aktiv_fane = 'personalia';
        } else {
            db()->prepare('UPDATE brukere SET navn = ? WHERE id = ?')->execute([$navn, $bruker['id']]);
            $_SESSION['bruker']['navn'] = $navn;
            if ($spiller) {
                db()->prepare('UPDATE spillere SET epost=?, telefon=?, adresse=? WHERE id=?')
                    ->execute([
                        strtolower(trim($_POST['spiller_epost'] ?? '')) ?: null,
                        trim($_POST['telefon'] ?? '') ?: null,
                        trim($_POST['adresse'] ?? '') ?: null,
                        $spiller['spillere_id'],
                    ]);
            }
            flash_sett('ok', t('personalia_oppdatert'));
            redirect('min-profil?fane=personalia');
        }

    } elseif ($handling === 'passord') {
        $aktiv_fane = 'personalia';
        $gammelt = $_POST['gammelt_passord'] ?? '';
        $nytt    = $_POST['nytt_passord']    ?? '';
        $nytt2   = $_POST['nytt_passord2']   ?? '';

        $rad = db()->prepare('SELECT passord_hash FROM brukere WHERE id = ?');
        $rad->execute([$bruker['id']]);
        $row = $rad->fetch();

        if (!$row || !password_verify($gammelt, $row['passord_hash'])) {
            $feil[] = t('naavaerende_passord_feil');
        } elseif (strlen($nytt) < 10) {
            $feil[] = t('nytt_passord_min');
        } elseif ($nytt !== $nytt2) {
            $feil[] = t('passord_mismatch');
        } else {
            db()->prepare('UPDATE brukere SET passord_hash = ? WHERE id = ?')
               ->execute([password_hash($nytt, PASSWORD_BCRYPT), $bruker['id']]);
            flash_sett('ok', t('passord_endret'));
            redirect('min-profil?fane=personalia');
        }

    } elseif ($handling === 'lag_profil') {
        $post_lag_id = (int)($_POST['lag_id'] ?? 0);
        $aktiv_fane  = 'lag-' . $post_lag_id;
        $lp_match    = null;
        foreach ($lag_profiler as $lp) {
            if ((int)$lp['id'] === $post_lag_id) { $lp_match = $lp; break; }
        }
        if ($lp_match) {
            $dn = (int)($_POST['draktnummer'] ?? 0);
            db()->prepare(
                'UPDATE lag_spillere SET posisjon1=?, posisjon2=?, posisjon3=?, draktnummer=?,
                 foretrukket_medspiller1=?, foretrukket_medspiller2=?
                 WHERE spiller_id=? AND lag_id=?'
            )->execute([
                $_POST['posisjon1'] ?? null ?: null,
                $_POST['posisjon2'] ?? null ?: null,
                $_POST['posisjon3'] ?? null ?: null,
                $dn >= 1 && $dn <= 99 ? $dn : null,
                (int)($_POST['medspiller1'] ?? 0) ?: null,
                (int)($_POST['medspiller2'] ?? 0) ?: null,
                $lp_match['spiller_id'], $post_lag_id,
            ]);
            flash_sett('ok', t('lagprofil_oppdatert'));
            redirect('min-profil?fane=lag-' . $post_lag_id);
        }

    } elseif ($handling === 'spraak') {
        $aktiv_fane = 'personalia';
        $ny_spraak  = in_array($_POST['spraak'] ?? '', ['nb', 'en']) ? $_POST['spraak'] : 'nb';
        db()->prepare('UPDATE brukere SET spraak = ?, spraak_tilpasset = 1 WHERE id = ?')
            ->execute([$ny_spraak, $bruker['id']]);
        $_SESSION['bruker']['spraak'] = $ny_spraak;
        flash_sett('ok', t('spraak_oppdatert'));
        redirect('min-profil?fane=personalia');

    } elseif ($handling === 'deaktiver_totp' && har_rolle(3)) {
        db()->prepare('UPDATE brukere SET totp_secret = NULL, totp_aktiv = 0, totp_backup_koder = NULL WHERE id = ?')
           ->execute([$bruker['id']]);
        flash_sett('ok', t('tofaktor_deaktivert'));
        redirect('min-profil?fane=personalia');
    }
}

// Valider aktiv fane mot tilgjengelige
$gyldige = ['personalia'];
foreach ($lag_profiler as $lp) $gyldige[] = 'lag-' . $lp['id'];
if (!in_array($aktiv_fane, $gyldige)) $aktiv_fane = 'personalia';

// Farger for Personalia (bruker aktiv lag sitt tema)
$p_prim = innstilling('farge_primaer', '#1a5276');
$p_aks  = innstilling('farge_aksent',  '#e74c3c');
$p_bg   = innstilling('farge_bakgrunn', '#f4f6f8');

$sidetittel = t('min_profil_tittel');
require __DIR__ . '/../includes/header.php';
?>
<div class="side-innhold<?= har_rolle(2) ? ' side-innhold--bred' : '' ?>">
<?php if (har_rolle(2)): ?>
<div class="admin-layout">
    <?php require __DIR__ . '/admin/sidemeny.php'; ?>
    <div>
<?php endif; ?>

    <div class="sidetopp">
        <h1 class="sidetopp__tittel"><?= h(t('min_profil_tittel')) ?></h1>
        <span class="merke merke--gra"><?= h(rollenavn((int)($_SESSION['bruker_rolle'] ?? 0))) ?></span>
    </div>

    <?php if (!empty($feil)): ?>
        <div class="melding melding--feil" style="margin-bottom:var(--gap-m)">
            <?php foreach ($feil as $f): ?><p><?= h($f) ?></p><?php endforeach; ?>
        </div>
    <?php endif; ?>

    <!-- Fane-navigasjon -->
    <div class="fane-nav" style="display:flex;gap:0;border-bottom:2px solid var(--gra-200);margin-bottom:1.5rem;overflow-x:auto;scrollbar-width:none;-ms-overflow-style:none">
        <button class="fane-knapp<?= $aktiv_fane === 'personalia' ? ' fane-knapp--aktiv' : '' ?>"
                data-fane="personalia">
            <?= h(t('personalia')) ?>
        </button>
        <?php foreach ($lag_profiler as $lp):
            $lf    = $lag_farger[$lp['id']] ?? [];
            $l_prim = $lf['farge_primaer'] ?? $p_prim;
            $fane_id = 'lag-' . $lp['id'];
            $er_aktiv = $aktiv_fane === $fane_id;
        ?>
        <button class="fane-knapp<?= $er_aktiv ? ' fane-knapp--aktiv' : '' ?>"
                data-fane="<?= h($fane_id) ?>"
                data-farge-primaer="<?= h($l_prim) ?>"
                <?= $er_aktiv ? 'style="--farge-primaer:' . h($l_prim) . ';border-bottom-color:' . h($l_prim) . '"' : '' ?>>
            <?= h($lp['navn']) ?>
        </button>
        <?php endforeach; ?>
    </div>

    <!-- FANE: Personalia -->
    <div id="fane-personalia" class="fane-innhold" <?= $aktiv_fane !== 'personalia' ? 'hidden' : '' ?>>

        <!-- Navn og kontakt -->
        <div class="kort kort--kompakt" style="margin-bottom:var(--gap-m)">
            <div class="kort__tittel"><?= h(t('personalia')) ?></div>
            <form method="POST" style="display:grid;gap:0.75rem;max-width:480px">
                <?= csrf_felt() ?>
                <input type="hidden" name="handling" value="personalia">
                <div class="felt" style="margin:0">
                    <label for="navn"><?= h(t('navn_i_appen')) ?></label>
                    <input type="text" id="navn" name="navn" value="<?= h($bruker['navn']) ?>" required autocomplete="name">
                    <div class="felt__hint"><?= h(t('innlogging_label')) ?>: <?= h($bruker['epost']) ?></div>
                </div>
                <?php if ($spiller): ?>
                <div style="font-size:0.8rem;font-weight:600;color:var(--gra-600);margin-top:0.25rem"><?= h(t('kontaktinformasjon')) ?></div>
                <div class="felt-rad">
                    <div class="felt" style="margin:0">
                        <label for="spiller_epost"><?= h(t('kontakt_epost')) ?></label>
                        <input type="email" id="spiller_epost" name="spiller_epost"
                               value="<?= h($spiller['spiller_epost'] ?? '') ?>" placeholder="din@epost.no" autocomplete="email">
                    </div>
                    <div class="felt" style="margin:0">
                        <label for="telefon"><?= h(t('telefon')) ?></label>
                        <input type="tel" id="telefon" name="telefon"
                               value="<?= h($spiller['telefon'] ?? '') ?>" placeholder="+47 000 00 000" autocomplete="tel">
                    </div>
                    <div class="felt" style="margin:0">
                        <label for="adresse"><?= h(t('adresse')) ?></label>
                        <input type="text" id="adresse" name="adresse"
                               value="<?= h($spiller['adresse'] ?? '') ?>" placeholder="Gateadresse, poststed">
                    </div>
                </div>
                <?php endif; ?>
                <div>
                    <button class="knapp knapp--primaer" type="submit"><?= h(t('lagre')) ?></button>
                </div>
            </form>
        </div>

        <!-- Passord -->
        <div class="kort kort--kompakt" style="margin-bottom:var(--gap-m)">
            <div class="kort__tittel"><?= h(t('endre_passord')) ?></div>
            <form method="POST" style="display:grid;gap:0.5rem;max-width:380px">
                <?= csrf_felt() ?>
                <input type="hidden" name="handling" value="passord">
                <div class="felt" style="margin:0">
                    <label for="gammelt_passord"><?= h(t('naavaerende_passord')) ?></label>
                    <div class="passord-wrapper">
                        <input type="password" id="gammelt_passord" name="gammelt_passord" autocomplete="current-password">
                        <?= passord_toggle_knapp('gammelt_passord') ?>
                    </div>
                </div>
                <div class="felt" style="margin:0">
                    <label for="nytt_passord"><?= h(t('nytt_passord_label')) ?> <span class="hint">(<?= h(t('passord_hint')) ?>)</span></label>
                    <div class="passord-wrapper">
                        <input type="password" id="nytt_passord" name="nytt_passord" autocomplete="new-password" data-1p-ignore data-lpignore="true">
                        <?= passord_toggle_knapp('nytt_passord') ?>
                    </div>
                </div>
                <div class="felt" style="margin:0">
                    <label for="nytt_passord2"><?= h(t('gjenta_nytt_passord')) ?></label>
                    <div class="passord-wrapper">
                        <input type="password" id="nytt_passord2" name="nytt_passord2" autocomplete="new-password" data-1p-ignore data-lpignore="true">
                        <?= passord_toggle_knapp('nytt_passord2') ?>
                    </div>
                </div>
                <div>
                    <button class="knapp knapp--primaer" type="submit"><?= h(t('endre_passord_btn')) ?></button>
                </div>
            </form>
        </div>

        <!-- Språk -->
        <div class="kort kort--kompakt" style="margin-bottom:var(--gap-m)">
            <div class="kort__tittel"><?= h(t('spraak_language')) ?></div>
            <form method="POST" style="display:flex;gap:0.5rem;align-items:flex-end;flex-wrap:wrap">
                <?= csrf_felt() ?>
                <input type="hidden" name="handling" value="spraak">
                <div class="felt" style="margin:0;flex:1;min-width:140px">
                    <label for="spraak"><?= h(t('visningssprak')) ?></label>
                    <select id="spraak" name="spraak">
                        <option value="nb" <?= ($bruker['spraak'] ?? 'nb') === 'nb' ? 'selected' : '' ?>>Norsk bokmål</option>
                        <option value="en" <?= ($bruker['spraak'] ?? 'nb') === 'en' ? 'selected' : '' ?>>English</option>
                    </select>
                </div>
                <button class="knapp knapp--sekunder" type="submit" style="white-space:nowrap"><?= h(t('lagre')) ?></button>
            </form>
        </div>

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
            <div class="kort__tittel"><?= h(t('tofaktorautentisering')) ?></div>
            <?php if ($totp_aktiv): ?>
            <div style="display:flex;align-items:center;gap:0.5rem;margin-bottom:0.75rem">
                <span class="merke merke--ok"><?= h(t('aktiv')) ?></span>
                <span style="font-size:0.875rem;color:var(--gra-600)"><?= h(t('backup_koder_igjen', ['ant' => $backup_ant])) ?></span>
            </div>
            <div class="knapp-rad" style="margin:0">
                <a href="<?= url('totp-oppsett') ?>?retur=tving" class="knapp knapp--sekunder knapp--liten"><?= h(t('generer_backup_koder')) ?></a>
                <form method="POST" style="display:contents">
                    <?= csrf_felt() ?>
                    <input type="hidden" name="handling" value="deaktiver_totp">
                    <button type="submit" class="knapp knapp--fare knapp--liten"
                            data-slett-bekreft="<?= h(t('deaktiver_totp_bekreft')) ?>">
                        <?= h(t('deaktiver_totp_btn')) ?>
                    </button>
                </form>
            </div>
            <?php else: ?>
            <p style="font-size:0.875rem;color:var(--gra-600);margin-bottom:1rem">
                <?= h(t('totp_beskrivelse')) ?>
            </p>
            <a href="<?= url('totp-oppsett') ?>" class="knapp knapp--primaer knapp--liten"><?= h(t('aktiver_totp_btn')) ?></a>
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <?php if (empty($lag_profiler)): ?>
        <div class="melding melding--info">
            <?= h(t('ingen_spillerprofil')) ?>
            <?php if (har_rolle(2)): ?>
                <?= t('spillerprofil_koble_hint', ['url' => h(url('admin/spillere'))]) ?>
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <?php if (!har_rolle(3)): ?>
        <div class="kort kort--kompakt" style="margin-top:var(--gap-m);border-left:4px solid var(--farge-fare,#c0392b)">
            <div class="kort__tittel" style="color:var(--farge-fare,#c0392b)">Slett min konto</div>
            <p style="font-size:0.875rem;color:var(--gra-600);margin-bottom:0.75rem">Kontoen slettes permanent. Spillerprofilen din beholdes i laget.</p>
            <form method="POST" onsubmit="return confirm('Er du sikker? Dette kan ikke angres.')">
                <?= csrf_felt() ?>
                <input type="hidden" name="handling" value="slett_meg">
                <button type="submit" class="knapp knapp--fare knapp--liten">Slett min konto</button>
            </form>
        </div>
        <?php endif; ?>

    </div><!-- /fane-personalia -->

    <!-- FANE(R): Per lag -->
    <?php foreach ($lag_profiler as $lp):
        $fane_id = 'lag-' . $lp['id'];
        $lf      = $lag_farger[$lp['id']] ?? [];
        $l_prim  = $lf['farge_primaer'] ?? $p_prim;
        $l_aks   = $lf['farge_aksent']  ?? $p_aks;
        $l_bg    = $lf['farge_bakgrunn'] ?? $p_bg;
        $med_sp  = $alle_spillere_per_lag[$lp['id']] ?? [];
    ?>
    <div id="fane-<?= h($fane_id) ?>" class="fane-innhold"
         style="--farge-primaer:<?= h($l_prim) ?>;--farge-aksent:<?= h($l_aks) ?>;--farge-bakgrunn:<?= h($l_bg) ?>"
         <?= $aktiv_fane !== $fane_id ? 'hidden' : '' ?>>

        <form method="POST" class="kort kort--kompakt" style="margin-bottom:var(--gap-m)">
            <?= csrf_felt() ?>
            <input type="hidden" name="handling" value="lag_profil">
            <input type="hidden" name="lag_id" value="<?= (int)$lp['id'] ?>">
            <div class="kort__tittel"><?= h($lp['navn']) ?></div>

            <!-- Draktnummer -->
            <div class="felt-rad" style="margin-bottom:var(--gap-m)">
                <div class="felt" style="margin:0;max-width:120px">
                    <label for="draktnummer-<?= $lp['id'] ?>"><?= h(t('draktnummer')) ?></label>
                    <input type="number" id="draktnummer-<?= $lp['id'] ?>" name="draktnummer"
                           min="1" max="99" placeholder="–"
                           value="<?= (int)($lp['draktnummer'] ?? 0) ?: '' ?>"
                           style="width:80px">
                </div>
            </div>

            <!-- Foretrukket posisjon -->
            <div style="font-size:0.8rem;font-weight:600;color:var(--gra-600);margin-bottom:0.4rem"><?= h(t('foretrukket_posisjon')) ?></div>
            <div class="felt-rad" style="margin-bottom:var(--gap-m)">
                <?php foreach ([
                    'posisjon1' => t('posisjon_1_valg'),
                    'posisjon2' => t('posisjon_2_valg'),
                    'posisjon3' => t('posisjon_3_valg'),
                ] as $felt => $etikett): ?>
                <div class="felt" style="margin:0">
                    <label for="<?= $felt ?>-<?= $lp['id'] ?>"><?= h($etikett) ?></label>
                    <select id="<?= $felt ?>-<?= $lp['id'] ?>" name="<?= $felt ?>">
                        <option value=""><?= h(t('ikke_satt')) ?></option>
                        <?php foreach ($posisjon_navn as $v => $n): ?>
                            <option value="<?= h($v) ?>" <?= ($lp[$felt] ?? '') === $v ? 'selected' : '' ?>><?= h($n) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php endforeach; ?>
            </div>

            <!-- Foretrukket medspiller -->
            <div style="font-size:0.8rem;font-weight:600;color:var(--gra-600);margin-bottom:0.4rem"><?= h(t('foretrukket_medspiller')) ?></div>
            <div class="felt-rad" style="margin-bottom:var(--gap-m)">
                <?php foreach ([
                    'medspiller1' => [t('posisjon_1_valg'), 'foretrukket_medspiller1'],
                    'medspiller2' => [t('posisjon_2_valg'), 'foretrukket_medspiller2'],
                ] as $felt => [$etikett, $db_felt]): ?>
                <?php $sel_id = $felt . '-' . $lp['id']; ?>
                <div class="felt" style="margin:0">
                    <label for="<?= $sel_id ?>"><?= h($etikett) ?></label>
                    <input type="text" placeholder="Søk etter navn…"
                           oninput="filtrerMedspillere(this,'<?= $sel_id ?>')"
                           style="margin-bottom:0.25rem;padding:0.4rem 0.6rem;border:1px solid var(--gra-200);border-radius:var(--radius-s);width:100%;font-size:inherit;box-sizing:border-box"
                           autocomplete="off">
                    <select id="<?= $sel_id ?>" name="<?= $felt ?>">
                        <option value=""><?= h(t('ingen_medspiller')) ?></option>
                        <?php foreach ($med_sp as $ms): ?>
                            <?php if ($ms['id'] === $lp['spiller_id']) continue; ?>
                            <option value="<?= $ms['id'] ?>" <?= (int)($lp[$db_felt] ?? 0) === $ms['id'] ? 'selected' : '' ?>>
                                <?= h($ms['fornavn'] . ' ' . $ms['etternavn']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php endforeach; ?>
            </div>

            <button class="knapp knapp--primaer" type="submit"><?= h(t('lagre_lagprofil')) ?></button>
        </form>

    </div><!-- /fane-lag-<?= $lp['id'] ?> -->
    <?php endforeach; ?>

<?php if (har_rolle(2)): ?>
    </div>
</div>
<?php endif; ?>
</div>

<style>
.fane-knapp {
    padding: 0.5rem 1rem;
    font-size: 0.875rem;
    font-weight: 500;
    color: var(--gra-500);
    border: none;
    border-bottom: 2px solid transparent;
    background: none;
    cursor: pointer;
    white-space: nowrap;
    transition: color 0.15s;
}
.fane-knapp:hover { color: var(--svart); }
.fane-knapp--aktiv { color: var(--farge-primaer); border-bottom-color: var(--farge-primaer); font-weight: 600; }
.fane-nav::-webkit-scrollbar { display: none; }
</style>
<script>
function filtrerMedspillere(inp, selectId) {
    const filter = inp.value.toLowerCase().trim();
    const sel = document.getElementById(selectId);
    let treff = 0, eneste = null;
    sel.querySelectorAll('option').forEach(opt => {
        if (!opt.value) return;
        const navn = opt.textContent.trim().toLowerCase();
        const skjul = filter.length > 0 && !navn.includes(filter);
        opt.hidden = skjul;
        if (!skjul) { treff++; eneste = opt; }
    });
    // Fjern valget hvis det valgte alternativet er blitt skjult
    const valgt = sel.options[sel.selectedIndex];
    if (valgt && valgt.value && valgt.hidden) sel.value = '';
    // Auto-velg ved nøyaktig ett treff
    if (filter && treff === 1 && eneste) sel.value = eneste.value;
}

document.querySelectorAll('.fane-knapp').forEach(btn => {
    btn.addEventListener('click', () => {
        const fane = btn.dataset.fane;
        document.querySelectorAll('.fane-knapp').forEach(b => {
            b.classList.remove('fane-knapp--aktiv');
            b.style.removeProperty('--farge-primaer');
            b.style.removeProperty('border-bottom-color');
        });
        document.querySelectorAll('.fane-innhold').forEach(el => el.hidden = true);
        btn.classList.add('fane-knapp--aktiv');
        const lagFarge = btn.dataset.fargePrimaer;
        if (lagFarge) {
            btn.style.setProperty('--farge-primaer', lagFarge);
            btn.style.borderBottomColor = lagFarge;
        }
        const el = document.getElementById('fane-' + fane);
        if (el) el.hidden = false;
    });
});
</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
