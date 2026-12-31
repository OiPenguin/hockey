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
            s.fornavn, s.etternavn, s.visningsnavn, s.bilde,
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

// === Statistikk-data ===
$siste_aktiviteter = [];
$opp_per_lag       = [];
$gp_intern = $gp_ekstern = 0;
$g_int = $a_int = $pim_int = $seire_int = $tap_int = $pm_int = 0;
$g_eks = $a_eks = $pim_eks = $seire_eks = $tap_eks = $pm_eks = 0;

if ($spiller) {
    $sp_id = (int)$spiller['spillere_id'];
    $pdo   = db();

    // Siste 5 treninger (type=trening, bare oppmøte)
    $tr_stmt = $pdo->prepare("
        SELECT t.dato, l.navn AS lag_navn
        FROM deltakelse d
        JOIN treninger t ON t.id = d.trening_id
        JOIN lag l ON l.id = t.lag_id
        WHERE d.spiller_id = ? AND t.dato <= date('now') AND t.type = 'trening'
        ORDER BY t.dato DESC, t.id DESC
        LIMIT 5
    ");
    $tr_stmt->execute([$sp_id]);
    $siste_treninger_liste = $tr_stmt->fetchAll();

    // Siste 5 kamper (type=kamp eller avsluttet ks-kamp, med scoring-data)
    $kamp_stmt = $pdo->prepare("
        SELECT t.dato, t.type AS t_type, t.id AS trening_id, l.navn AS lag_navn,
               k.id AS kamp_id, k.motstander, k.hjemme
        FROM deltakelse d
        JOIN treninger t ON t.id = d.trening_id
        JOIN lag l ON l.id = t.lag_id
        LEFT JOIN kampsekretariat_kamper k ON k.trening_id = t.id
            AND (k.er_demo = 0 OR k.er_demo IS NULL) AND k.status = 'avsluttet'
        WHERE d.spiller_id = ? AND t.dato <= date('now')
          AND (t.type = 'kamp' OR k.id IS NOT NULL)
        GROUP BY t.id
        ORDER BY t.dato DESC, t.id DESC
        LIMIT 5
    ");
    $kamp_stmt->execute([$sp_id]);
    foreach ($kamp_stmt->fetchAll() as $akt) {
        $is_intern = $akt['kamp_id'] && ($akt['motstander'] === null || $akt['motstander'] === '' || $akt['motstander'] === 'Intern');
        $entry = [
            'dato'      => $akt['dato'],
            'type'      => $akt['kamp_id'] ? ($is_intern ? 'intern' : 'kamp') : 'kamp',
            'lag_navn'  => $akt['lag_navn'],
            'kamp_id'   => $akt['kamp_id'],
            'motstander'=> $akt['motstander'],
            'maal' => null, 'ass' => null, 'pim' => null,
            'vi' => null, 'de' => null,
        ];
        if ($akt['kamp_id']) {
            $sc = $pdo->prepare("SELECT
                SUM(CASE WHEN scorer_id = ? THEN 1 ELSE 0 END) AS maal,
                SUM(CASE WHEN assist1_id = ? OR assist2_id = ? THEN 1 ELSE 0 END) AS ass
                FROM kampsekretariat_maal WHERE kamp_id = ?");
            $sc->execute([$sp_id, $sp_id, $sp_id, $akt['kamp_id']]);
            $scr = $sc->fetch();
            $entry['maal'] = (int)($scr['maal'] ?? 0);
            $entry['ass']  = (int)($scr['ass']  ?? 0);
            $pimq = $pdo->prepare("SELECT
                SUM(CASE WHEN varighet_type NOT IN ('match','dobbel_3_9') THEN CAST(varighet_min AS INTEGER) ELSE 0 END) AS pim
                FROM kampsekretariat_utvisninger
                WHERE kamp_id = ? AND spiller_id = ? AND (opphevet = 0 OR opphevet IS NULL)");
            $pimq->execute([$akt['kamp_id'], $sp_id]);
            $pimr = $pimq->fetch();
            $entry['pim'] = (int)($pimr['pim'] ?? 0);
            if (!$is_intern) {
                $resq = $pdo->prepare("SELECT
                    SUM(CASE WHEN lag='hjemme' THEN 1 ELSE 0 END) AS hm,
                    SUM(CASE WHEN lag='borte'  THEN 1 ELSE 0 END) AS bm
                    FROM kampsekretariat_maal WHERE kamp_id = ?");
                $resq->execute([$akt['kamp_id']]);
                $resr = $resq->fetch();
                $entry['vi'] = (bool)$akt['hjemme'] ? (int)$resr['hm'] : (int)$resr['bm'];
                $entry['de'] = (bool)$akt['hjemme'] ? (int)$resr['bm'] : (int)$resr['hm'];
            }
        }
        $siste_aktiviteter[] = $entry;
    }

    // Oppmøte per lag
    foreach ($lag_profiler as $lp) {
        $lid  = (int)$lp['id'];
        $totq = $pdo->prepare("SELECT COUNT(*) FROM treninger WHERE lag_id = ? AND type = 'trening' AND dato <= date('now')");
        $totq->execute([$lid]);
        $tot  = (int)$totq->fetchColumn();
        $delq = $pdo->prepare("SELECT COUNT(*) FROM deltakelse d JOIN treninger t ON t.id = d.trening_id WHERE t.lag_id = ? AND t.type = 'trening' AND t.dato <= date('now') AND d.spiller_id = ?");
        $delq->execute([$lid, $sp_id]);
        $del  = (int)$delq->fetchColumn();
        $opp_per_lag[] = ['lag_navn' => $lp['navn'], 'del' => $del, 'tot' => $tot];
    }

    // GP internkamper
    $q = $pdo->prepare("SELECT COUNT(DISTINCT k.id) FROM deltakelse d JOIN treninger t ON t.id = d.trening_id JOIN kampsekretariat_kamper k ON k.trening_id = t.id WHERE d.spiller_id = ? AND (k.er_demo = 0 OR k.er_demo IS NULL) AND k.status = 'avsluttet' AND (k.motstander IS NULL OR k.motstander IN ('','Intern'))");
    $q->execute([$sp_id]); $gp_intern = (int)$q->fetchColumn();

    // GP eksternkamper
    $q = $pdo->prepare("SELECT COUNT(DISTINCT k.id) FROM deltakelse d JOIN treninger t ON t.id = d.trening_id JOIN kampsekretariat_kamper k ON k.trening_id = t.id WHERE d.spiller_id = ? AND (k.er_demo = 0 OR k.er_demo IS NULL) AND k.status = 'avsluttet' AND k.motstander IS NOT NULL AND k.motstander NOT IN ('','Intern')");
    $q->execute([$sp_id]); $gp_ekstern = (int)$q->fetchColumn();

    // Scoring internkamper
    $q = $pdo->prepare("SELECT SUM(CASE WHEN km.scorer_id=? THEN 1 ELSE 0 END) AS maal, SUM(CASE WHEN km.assist1_id=? OR km.assist2_id=? THEN 1 ELSE 0 END) AS ass FROM kampsekretariat_maal km JOIN kampsekretariat_kamper k ON k.id=km.kamp_id WHERE (k.er_demo=0 OR k.er_demo IS NULL) AND k.status='avsluttet' AND (k.motstander IS NULL OR k.motstander IN ('','Intern'))");
    $q->execute([$sp_id, $sp_id, $sp_id]); $r = $q->fetch();
    $g_int = (int)($r['maal'] ?? 0); $a_int = (int)($r['ass'] ?? 0);

    // Scoring eksternkamper (bare mål for vårt lag)
    $q = $pdo->prepare("SELECT SUM(CASE WHEN km.scorer_id=? THEN 1 ELSE 0 END) AS maal, SUM(CASE WHEN km.assist1_id=? OR km.assist2_id=? THEN 1 ELSE 0 END) AS ass FROM kampsekretariat_maal km JOIN kampsekretariat_kamper k ON k.id=km.kamp_id WHERE (k.er_demo=0 OR k.er_demo IS NULL) AND k.status='avsluttet' AND k.motstander IS NOT NULL AND k.motstander NOT IN ('','Intern') AND ((k.hjemme=1 AND km.lag='hjemme') OR (k.hjemme=0 AND km.lag='borte'))");
    $q->execute([$sp_id, $sp_id, $sp_id]); $r = $q->fetch();
    $g_eks = (int)($r['maal'] ?? 0); $a_eks = (int)($r['ass'] ?? 0);

    // PIM (intern + ekstern, opphevet utvisninger telles ikke)
    $q = $pdo->prepare("SELECT
        SUM(CASE WHEN (k.motstander IS NULL OR k.motstander IN ('','Intern')) AND u.varighet_type NOT IN ('match','dobbel_3_9') THEN CAST(u.varighet_min AS INTEGER) ELSE 0 END) AS pim_int,
        SUM(CASE WHEN k.motstander IS NOT NULL AND k.motstander NOT IN ('','Intern') AND u.varighet_type NOT IN ('match','dobbel_3_9') THEN CAST(u.varighet_min AS INTEGER) ELSE 0 END) AS pim_eks
        FROM kampsekretariat_utvisninger u JOIN kampsekretariat_kamper k ON k.id=u.kamp_id
        WHERE u.spiller_id=? AND (k.er_demo=0 OR k.er_demo IS NULL) AND k.status='avsluttet'
          AND (u.opphevet=0 OR u.opphevet IS NULL)");
    $q->execute([$sp_id]); $r = $q->fetch();
    $pim_int = (int)($r['pim_int'] ?? 0); $pim_eks = (int)($r['pim_eks'] ?? 0);

    // V-T/+/- eksternkamper (via deltakelse)
    $q = $pdo->prepare("
        SELECT
            SUM(CASE WHEN (k.hjemme=1 AND COALESCE(g.hm,0)>COALESCE(g.bm,0)) OR (k.hjemme=0 AND COALESCE(g.bm,0)>COALESCE(g.hm,0)) THEN 1 ELSE 0 END) AS seire,
            SUM(CASE WHEN (k.hjemme=1 AND COALESCE(g.hm,0)<COALESCE(g.bm,0)) OR (k.hjemme=0 AND COALESCE(g.bm,0)<COALESCE(g.hm,0)) THEN 1 ELSE 0 END) AS tap,
            SUM(CASE WHEN k.hjemme=1 THEN COALESCE(g.hm,0)-COALESCE(g.bm,0) ELSE COALESCE(g.bm,0)-COALESCE(g.hm,0) END) AS pm
        FROM deltakelse d
        JOIN treninger t ON t.id=d.trening_id
        JOIN kampsekretariat_kamper k ON k.trening_id=t.id
            AND k.motstander IS NOT NULL AND k.motstander NOT IN ('','Intern')
            AND (k.er_demo=0 OR k.er_demo IS NULL) AND k.status='avsluttet'
        LEFT JOIN (SELECT kamp_id, SUM(CASE WHEN lag='hjemme' THEN 1 ELSE 0 END) AS hm, SUM(CASE WHEN lag='borte' THEN 1 ELSE 0 END) AS bm FROM kampsekretariat_maal GROUP BY kamp_id) g ON g.kamp_id=k.id
        WHERE d.spiller_id=?");
    $q->execute([$sp_id]); $r = $q->fetch();
    $seire_eks = (int)($r['seire'] ?? 0); $tap_eks = (int)($r['tap'] ?? 0); $pm_eks = (int)($r['pm'] ?? 0);

    // V-T/+/- internkamper (via rekker-oppstilling)
    try {
        $q = $pdo->prepare("
            SELECT
                SUM(CASE WHEN (ra.lag_id=1 AND COALESCE(res.lag_a_maal,0)>COALESCE(res.lag_b_maal,0)) OR (ra.lag_id=2 AND COALESCE(res.lag_b_maal,0)>COALESCE(res.lag_a_maal,0)) THEN 1 ELSE 0 END) AS seire,
                SUM(CASE WHEN (ra.lag_id=1 AND COALESCE(res.lag_a_maal,0)<COALESCE(res.lag_b_maal,0)) OR (ra.lag_id=2 AND COALESCE(res.lag_b_maal,0)<COALESCE(res.lag_a_maal,0)) THEN 1 ELSE 0 END) AS tap,
                SUM(CASE WHEN ra.lag_id=1 THEN COALESCE(res.lag_a_maal,0)-COALESCE(res.lag_b_maal,0) ELSE COALESCE(res.lag_b_maal,0)-COALESCE(res.lag_a_maal,0) END) AS pm
            FROM (
                SELECT MIN(r2.lag_id) AS lag_id, r2.trening_id FROM (
                    SELECT trening_id, lag_id FROM rekker WHERE keeper=?
                    UNION ALL SELECT trening_id, lag_id FROM rekker WHERE venstre_back=?
                    UNION ALL SELECT trening_id, lag_id FROM rekker WHERE hoeyre_back=?
                    UNION ALL SELECT trening_id, lag_id FROM rekker WHERE venstre_wing=?
                    UNION ALL SELECT trening_id, lag_id FROM rekker WHERE senter=?
                    UNION ALL SELECT trening_id, lag_id FROM rekker WHERE hoeyre_wing=?
                ) r2 GROUP BY r2.trening_id
            ) ra
            JOIN treninger tr ON tr.id=ra.trening_id
            JOIN kampsekretariat_kamper k ON k.trening_id=tr.id
                AND (k.motstander IS NULL OR k.motstander IN ('','Intern'))
                AND (k.er_demo=0 OR k.er_demo IS NULL) AND k.status='avsluttet'
            LEFT JOIN treningsresultat res ON res.trening_id=tr.id");
        $q->execute([$sp_id, $sp_id, $sp_id, $sp_id, $sp_id, $sp_id]); $r = $q->fetch();
        $seire_int = (int)($r['seire'] ?? 0); $tap_int = (int)($r['tap'] ?? 0); $pm_int = (int)($r['pm'] ?? 0);
    } catch (Exception $e) {}
}

// Varsler-innstillinger (admin/superadmin)
$varsler_lag = [];
$varsler_paa = [];
if (har_rolle(2)) {
    if (har_rolle(3)) {
        $vs = db()->prepare('SELECT id, navn FROM lag WHERE aktiv = 1 ORDER BY navn');
        $vs->execute();
        $varsler_lag = $vs->fetchAll();
    } else {
        $vs = db()->prepare('SELECT id, navn FROM lag WHERE id = ? LIMIT 1');
        $vs->execute([$bruker['lag_id']]);
        $varsler_lag = $vs->fetchAll();
    }
    $bv = db()->prepare("SELECT lag_id, aktiv FROM bruker_varsler WHERE bruker_id = ? AND varsel_type = 'registrering'");
    $bv->execute([$bruker['id']]);
    foreach ($bv->fetchAll() as $bvr) $varsler_paa[(int)$bvr['lag_id']] = (bool)$bvr['aktiv'];
}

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
            db()->prepare(
                'UPDATE lag_spillere SET posisjon1=?, posisjon2=?, posisjon3=?,
                 foretrukket_medspiller1=?, foretrukket_medspiller2=?
                 WHERE spiller_id=? AND lag_id=?'
            )->execute([
                $_POST['posisjon1'] ?? null ?: null,
                $_POST['posisjon2'] ?? null ?: null,
                $_POST['posisjon3'] ?? null ?: null,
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

    } elseif ($handling === 'varsler' && har_rolle(2)) {
        $pa_lag = array_map('intval', (array)($_POST['varsel_lag'] ?? []));
        foreach ($varsler_lag as $vl) {
            $lid    = (int)$vl['id'];
            $aktiv  = in_array($lid, $pa_lag) ? 1 : 0;
            db()->prepare(
                "INSERT INTO bruker_varsler (bruker_id, varsel_type, lag_id, aktiv) VALUES (?, 'registrering', ?, ?)
                 ON CONFLICT(bruker_id, varsel_type, lag_id) DO UPDATE SET aktiv = excluded.aktiv"
            )->execute([$bruker['id'], $lid, $aktiv]);
        }
        flash_sett('ok', t('varsler_lagret'));
        redirect('min-profil?fane=varsler');
    }
}

// Valider aktiv fane mot tilgjengelige
$gyldige = ['personalia'];
if ($spiller) $gyldige[] = 'statistikk';
foreach ($lag_profiler as $lp) $gyldige[] = 'lag-' . $lp['id'];
if (har_rolle(2)) $gyldige[] = 'varsler';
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
        <?php if ($spiller): ?>
        <button class="fane-knapp<?= $aktiv_fane === 'statistikk' ? ' fane-knapp--aktiv' : '' ?>"
                data-fane="statistikk">
            <?= h(t('mp_statistikk_fane')) ?>
        </button>
        <?php endif; ?>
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
        <?php if (har_rolle(2)): ?>
        <button class="fane-knapp<?= $aktiv_fane === 'varsler' ? ' fane-knapp--aktiv' : '' ?>"
                data-fane="varsler">
            <?= h(t('varsler_fane')) ?>
        </button>
        <?php endif; ?>
    </div>

    <!-- FANE: Personalia -->
    <div id="fane-personalia" class="fane-innhold" <?= $aktiv_fane !== 'personalia' ? 'hidden' : '' ?>>

        <!-- Profilbilde -->
        <?php if ($spiller): ?>
        <div class="kort kort--kompakt" style="margin-bottom:var(--gap-m)">
            <div style="display:flex;align-items:center;gap:1rem;flex-wrap:wrap">
                <div id="mp-avatar-vis">
                    <?= spiller_avatar_html($spiller['bilde'] ?? null, ($spiller['fornavn'] ?? '') . ' ' . ($spiller['etternavn'] ?? ''), 80) ?>
                </div>
                <div>
                    <div style="font-weight:600;margin-bottom:0.3rem"><?= h(t('profilbilde')) ?></div>
                    <div style="display:flex;gap:0.5rem;flex-wrap:wrap;align-items:center">
                        <label class="knapp knapp--sekunder knapp--liten" style="cursor:pointer">
                            <?= h(($spiller['bilde'] ?? null) ? t('bytt_bilde') : t('last_opp_bilde')) ?>
                            <input type="file" id="mp-bilde-fil" accept="image/*" style="display:none">
                        </label>
                        <?php if ($spiller['bilde'] ?? null): ?>
                        <button type="button" id="mp-bilde-slett" class="knapp knapp--fare knapp--liten"><?= h(t('slett_bilde')) ?></button>
                        <?php endif; ?>
                        <span id="mp-bilde-status" style="font-size:0.85rem;color:var(--gra-500)"></span>
                    </div>
                    <div class="hint" style="margin-top:0.3rem"><?= h(t('bilde_tips')) ?></div>
                </div>
            </div>
        </div>
        <?php endif; ?>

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

    <!-- FANE: Statistikk -->
    <?php if ($spiller): ?>
    <div id="fane-statistikk" class="fane-innhold" <?= $aktiv_fane !== 'statistikk' ? 'hidden' : '' ?>>

        <?php
        $tot_del = array_sum(array_column($opp_per_lag, 'del'));
        $tot_all = array_sum(array_column($opp_per_lag, 'tot'));
        $oppm_pct = $tot_all > 0 ? round($tot_del / $tot_all * 100) : 0;
        $tot_maal  = $g_int + $g_eks;
        $tot_ass   = $a_int + $a_eks;
        $tot_poeng = $tot_maal + $tot_ass;
        ?>

        <!-- Nøkkeltall -->
        <div class="statistikk-rad" style="margin-bottom:1.5rem">
            <div class="statistikk-kort">
                <span class="statistikk-kort__tall"><?= $tot_del ?>/<?= $tot_all ?></span>
                <span class="statistikk-kort__etikett"><?= h(t('mp_oppmote_treninger')) ?> (<?= $oppm_pct ?>%)</span>
            </div>
            <div class="statistikk-kort">
                <span class="statistikk-kort__tall"><?= $tot_maal ?: '–' ?></span>
                <span class="statistikk-kort__etikett"><?= h(t('maal_header')) ?></span>
            </div>
            <div class="statistikk-kort">
                <span class="statistikk-kort__tall"><?= $tot_ass ?: '–' ?></span>
                <span class="statistikk-kort__etikett"><?= h(t('ast_header')) ?></span>
            </div>
            <div class="statistikk-kort">
                <span class="statistikk-kort__tall"><?= $tot_poeng ?: '–' ?></span>
                <span class="statistikk-kort__etikett"><?= h(t('poeng_header')) ?></span>
            </div>
        </div>

        <!-- Siste kamper -->
        <div class="kort" style="margin-bottom:1.5rem">
            <div class="kort__tittel">Siste kamper</div>
            <?php if (empty($siste_aktiviteter)): ?>
                <p style="color:var(--gra-500);font-size:0.9rem;margin-top:0.75rem"><?= h(t('ingen_kamper_reg')) ?></p>
            <?php else: ?>
            <div class="tabell-wrapper" style="margin-top:0.75rem">
                <table class="tabell tabell--kompakt">
                    <thead><tr>
                        <th><?= h(t('dato')) ?></th>
                        <th><?= h(t('type')) ?></th>
                        <th><?= h(t('lag')) ?></th>
                        <th title="Mål"><?= h(t('maal_header')) ?></th>
                        <th title="Assists"><?= h(t('ast_header')) ?></th>
                        <th title="Straffeминutter">PIM</th>
                        <th><?= h(t('resultat')) ?></th>
                    </tr></thead>
                    <tbody>
                        <?php foreach ($siste_aktiviteter as $akt): ?>
                        <tr>
                            <td><?= h(dato_no($akt['dato'])) ?></td>
                            <td><?php
                                if ($akt['type'] === 'kamp') {
                                    echo '<span class="merke merke--ok" style="font-size:0.75rem">' . h(t('kamp_type')) . '</span>';
                                } else {
                                    echo '<span class="merke merke--gra" style="font-size:0.75rem">' . h(t('mp_intern_kamp')) . '</span>';
                                }
                            ?></td>
                            <td style="font-size:0.875rem"><?= h($akt['lag_navn']) ?></td>
                            <td><?= $akt['maal'] !== null ? ($akt['maal'] ?: '–') : '<span style="color:var(--gra-300)">–</span>' ?></td>
                            <td><?= $akt['ass']  !== null ? ($akt['ass']  ?: '–') : '<span style="color:var(--gra-300)">–</span>' ?></td>
                            <td style="color:var(--gra-600)"><?= $akt['pim'] !== null ? ($akt['pim'] ?: '–') : '<span style="color:var(--gra-300)">–</span>' ?></td>
                            <td><?php
                                if ($akt['vi'] !== null) {
                                    $seier = $akt['vi'] > $akt['de'];
                                    $tap_a = $akt['vi'] < $akt['de'];
                                    $farge = $seier ? 'var(--farge-ok,#1a7a4a)' : ($tap_a ? 'var(--farge-feil,#c0392b)' : 'inherit');
                                    echo '<span style="font-weight:600;color:' . $farge . '">' . $akt['vi'] . '–' . $akt['de'] . '</span>';
                                    if ($akt['motstander']) echo ' <span style="font-size:0.8rem;color:var(--gra-500)">mot ' . h($akt['motstander']) . '</span>';
                                } else {
                                    echo '<span style="color:var(--gra-300)">–</span>';
                                }
                            ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>
        </div>

        <!-- Siste treninger -->
        <div class="kort" style="margin-bottom:1.5rem">
            <div class="kort__tittel">Siste treninger</div>
            <?php if (empty($siste_treninger_liste)): ?>
                <p style="color:var(--gra-500);font-size:0.9rem;margin-top:0.75rem"><?= h(t('ingen_treninger_reg')) ?></p>
            <?php else: ?>
            <div class="tabell-wrapper" style="margin-top:0.75rem">
                <table class="tabell tabell--kompakt">
                    <thead><tr>
                        <th><?= h(t('dato')) ?></th>
                        <th><?= h(t('lag')) ?></th>
                    </tr></thead>
                    <tbody>
                        <?php foreach ($siste_treninger_liste as $tr): ?>
                        <tr>
                            <td><?= h(dato_no($tr['dato'])) ?></td>
                            <td><?= h($tr['lag_navn']) ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>
        </div>

        <!-- Karrierestatistikk -->
        <div class="kort" style="margin-bottom:1.5rem">
            <div class="kort__tittel"><?= h(t('mp_karrierestat')) ?></div>
            <div class="tabell-wrapper" style="margin-top:0.75rem">
                <table class="tabell tabell--kompakt">
                    <thead><tr>
                        <th></th>
                        <th title="Kamper spilt">GP</th>
                        <th title="Mål"><?= h(t('maal_header')) ?></th>
                        <th title="Assists"><?= h(t('ast_header')) ?></th>
                        <th title="Poeng"><?= h(t('poeng_header')) ?></th>
                        <th title="Straffeминutter">PIM</th>
                        <th title="Seire–Tap">V-T</th>
                        <th title="Pluss/minus">+/-</th>
                    </tr></thead>
                    <tbody>
                        <?php
                        $rows = [
                            ['label' => t('mp_intern_kamp_rad'), 'gp' => $gp_intern, 'g' => $g_int, 'a' => $a_int, 'pim' => $pim_int, 'seire' => $seire_int, 'tap' => $tap_int, 'pm' => $pm_int],
                            ['label' => t('mp_ekstern_kamp_rad'), 'gp' => $gp_ekstern, 'g' => $g_eks, 'a' => $a_eks, 'pim' => $pim_eks, 'seire' => $seire_eks, 'tap' => $tap_eks, 'pm' => $pm_eks],
                            ['label' => t('mp_total_rad'), 'gp' => $gp_intern + $gp_ekstern, 'g' => $tot_maal, 'a' => $tot_ass, 'pim' => $pim_int + $pim_eks, 'seire' => $seire_int + $seire_eks, 'tap' => $tap_int + $tap_eks, 'pm' => $pm_int + $pm_eks, 'bold' => true],
                        ];
                        foreach ($rows as $row):
                            $pts   = $row['g'] + $row['a'];
                            $pm    = $row['pm'];
                            $pm_f  = $pm > 0 ? 'var(--farge-ok,#1a7a4a)' : ($pm < 0 ? 'var(--farge-feil,#c0392b)' : 'var(--gra-500)');
                            $pm_s  = $pm > 0 ? "+{$pm}" : ($pm < 0 ? (string)$pm : '–');
                            $wl    = ($row['seire'] || $row['tap']) ? "{$row['seire']}–{$row['tap']}" : '–';
                        ?>
                        <tr<?= !empty($row['bold']) ? ' style="font-weight:700;border-top:2px solid var(--gra-200)"' : '' ?>>
                            <td style="color:var(--gra-700)"><?= h($row['label']) ?></td>
                            <td><?= $row['gp'] ?: '–' ?></td>
                            <td style="font-weight:600"><?= $row['g'] ?: '–' ?></td>
                            <td><?= $row['a'] ?: '–' ?></td>
                            <td style="color:var(--farge-primaer)"><?= $pts ?: '–' ?></td>
                            <td style="color:var(--gra-600)"><?= $row['pim'] ?: '–' ?></td>
                            <td><?= $wl ?></td>
                            <td style="color:<?= $pm_f ?>"><?= $pm_s ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <p style="font-size:0.75rem;color:var(--gra-500);margin-top:0.5rem">V-T og +/- for internkamper er basert på lagoppstilling fra rekker. Eksternkamper beregnes fra kampresultat og deltakerliste.</p>
        </div>

        <!-- Treningsoppmøte per lag -->
        <div class="kort" style="margin-bottom:1.5rem">
            <div class="kort__tittel"><?= h(t('mp_oppmote_treninger')) ?></div>
            <div style="margin-top:0.75rem;display:flex;flex-direction:column;gap:0.5rem">
                <?php foreach ($opp_per_lag as $opp):
                    $pct = $opp['tot'] > 0 ? round($opp['del'] / $opp['tot'] * 100) : 0;
                    $farge = $pct >= 80 ? 'var(--farge-ok,#1a7a4a)' : ($pct >= 50 ? 'var(--farge-primaer)' : 'var(--farge-adv,#b7791f)');
                ?>
                <div>
                    <div style="display:flex;justify-content:space-between;font-size:0.85rem;margin-bottom:0.3rem">
                        <span style="font-weight:500"><?= h($opp['lag_navn']) ?></span>
                        <span style="color:var(--gra-600)"><?= $opp['del'] ?>/<?= $opp['tot'] ?> (<?= $pct ?>%)</span>
                    </div>
                    <div style="background:var(--gra-100);border-radius:3px;height:10px;overflow:hidden">
                        <div style="width:<?= $pct ?>%;background:<?= $farge ?>;height:100%;border-radius:3px;transition:width 0.3s"></div>
                    </div>
                </div>
                <?php endforeach; ?>
                <?php if (empty($opp_per_lag)): ?>
                    <p style="color:var(--gra-500);font-size:0.9rem"><?= h(t('ingen_data')) ?></p>
                <?php endif; ?>
            </div>
        </div>

    </div><!-- /fane-statistikk -->
    <?php endif; ?>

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

            <!-- Draktnummer (kun visning) -->
            <?php if ((int)($lp['draktnummer'] ?? 0) > 0): ?>
            <div class="felt-rad" style="margin-bottom:var(--gap-m)">
                <div class="felt" style="margin:0">
                    <div style="font-size:0.8rem;font-weight:600;color:var(--gra-600);margin-bottom:0.25rem"><?= h(t('draktnummer')) ?></div>
                    <div style="font-size:1.1rem;font-weight:600">#<?= (int)$lp['draktnummer'] ?></div>
                </div>
            </div>
            <?php endif; ?>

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
    <!-- FANE: Varsler -->
    <div id="fane-varsler" class="fane-innhold" <?= $aktiv_fane !== 'varsler' ? 'hidden' : '' ?>>
        <div class="kort">
            <div class="kort__tittel"><?= h(t('varsler_registrering_tittel')) ?></div>
            <p style="color:var(--gra-500);font-size:0.9rem;margin:0.5rem 0 1rem">
                <?= h(t('varsler_registrering_beskrivelse')) ?>
            </p>
            <?php if (har_rolle(3) && count($varsler_lag) > 1): ?>
            <p style="font-size:0.875rem;font-weight:600;margin-bottom:0.75rem"><?= h(t('varsler_superadmin_intro')) ?></p>
            <?php endif; ?>
            <form method="POST" action="<?= url('min-profil') ?>?fane=varsler">
                <?= csrf_felt() ?>
                <input type="hidden" name="handling" value="varsler">
                <div style="display:flex;flex-direction:column;gap:0.75rem;margin-bottom:1.25rem">
                    <?php foreach ($varsler_lag as $vl):
                        $lid = (int)$vl['id'];
                        $paa = $varsler_paa[$lid] ?? true;
                    ?>
                    <label style="display:flex;align-items:center;gap:0.6rem;cursor:pointer;font-size:0.95rem">
                        <input type="checkbox" name="varsel_lag[]" value="<?= $lid ?>" <?= $paa ? 'checked' : '' ?>>
                        <?= h($vl['navn']) ?>
                    </label>
                    <?php endforeach; ?>
                </div>
                <button type="submit" class="knapp knapp--primaer"><?= h(t('lagre')) ?></button>
            </form>
        </div>
    </div>
    <?php endif; ?>

<?php if (har_rolle(2)): ?>
    </div>
</div>
<?php endif; ?>
</div>

<?php if ($spiller): ?>
<dialog id="mp-crop-dialog" style="border:none;border-radius:var(--radius);box-shadow:0 8px 32px rgba(0,0,0,.2);padding:1.5rem;max-width:380px;width:95vw">
    <div style="font-weight:600;margin-bottom:1rem"><?= h(t('profilbilde')) ?></div>
    <canvas id="mp-crop-canvas" width="300" height="300"
            style="display:block;margin:0 auto 1rem;cursor:move;border-radius:var(--radius-s);border:2px solid var(--gra-200);touch-action:none;max-width:100%"></canvas>
    <div style="margin-bottom:0.75rem">
        <label style="font-size:0.8rem;color:var(--gra-500);display:block;margin-bottom:0.3rem">Zoom</label>
        <input type="range" id="mp-crop-zoom" min="1" max="3" step="0.05" value="1" style="width:100%">
    </div>
    <p style="font-size:0.8rem;color:var(--gra-500);margin-bottom:1rem">Dra bildet for å posisjonere, zoom for å tilpasse.</p>
    <div style="display:flex;gap:0.5rem;justify-content:flex-end">
        <button type="button" id="mp-crop-avbryt" class="knapp knapp--sekunder"><?= h(t('avbryt')) ?></button>
        <button type="button" id="mp-crop-bekreft" class="knapp knapp--primaer"><?= h(t('lagre')) ?></button>
    </div>
</dialog>
<?php endif; ?>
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

<?php if ($spiller): ?>
(function () {
    const CSRF       = <?= json_encode(csrf_generer()) ?>;
    const API_URL    = <?= json_encode(url('min-profil/bilde')) ?>;
    const filInput   = document.getElementById('mp-bilde-fil');
    const avVis      = document.getElementById('mp-avatar-vis');
    const statusEl   = document.getElementById('mp-bilde-status');
    const slettKnapp = document.getElementById('mp-bilde-slett');
    const cropDlg    = document.getElementById('mp-crop-dialog');
    const cropCanvas = document.getElementById('mp-crop-canvas');
    const cropCtx    = cropCanvas.getContext('2d');
    const cropZoom   = document.getElementById('mp-crop-zoom');
    const cropImg    = new Image();
    let panX = 0, panY = 0, zoomF = 1;
    let isDragging = false, lastX = 0, lastY = 0;

    function visStatus(melding, feil = false) {
        if (!statusEl) return;
        statusEl.textContent = melding;
        statusEl.style.color = feil ? 'var(--farge-fare,#c0392b)' : 'var(--gra-500)';
    }
    function baseScale() { return Math.max(300 / cropImg.naturalWidth, 300 / cropImg.naturalHeight); }
    function tegnCrop() {
        const scale = zoomF * baseScale();
        const iw = cropImg.naturalWidth * scale, ih = cropImg.naturalHeight * scale;
        cropCtx.clearRect(0, 0, 300, 300);
        cropCtx.drawImage(cropImg, panX + (300 - iw) / 2, panY + (300 - ih) / 2, iw, ih);
    }
    function begrens() {
        const scale = zoomF * baseScale();
        const iw = cropImg.naturalWidth * scale, ih = cropImg.naturalHeight * scale;
        panX = Math.max(-(iw - 300) / 2, Math.min((iw - 300) / 2, panX));
        panY = Math.max(-(ih - 300) / 2, Math.min((ih - 300) / 2, panY));
    }
    cropCanvas.addEventListener('mousedown', e => { isDragging = true; lastX = e.clientX; lastY = e.clientY; });
    document.addEventListener('mousemove', e => { if (!isDragging) return; panX += e.clientX - lastX; panY += e.clientY - lastY; lastX = e.clientX; lastY = e.clientY; begrens(); tegnCrop(); });
    document.addEventListener('mouseup', () => { isDragging = false; });
    cropCanvas.addEventListener('touchstart', e => { e.preventDefault(); const t = e.touches[0]; lastX = t.clientX; lastY = t.clientY; }, {passive:false});
    cropCanvas.addEventListener('touchmove', e => { e.preventDefault(); const t = e.touches[0]; panX += t.clientX - lastX; panY += t.clientY - lastY; lastX = t.clientX; lastY = t.clientY; begrens(); tegnCrop(); }, {passive:false});
    cropZoom.addEventListener('input', () => { zoomF = parseFloat(cropZoom.value); begrens(); tegnCrop(); });

    if (filInput) {
        filInput.addEventListener('change', () => {
            const f = filInput.files[0];
            if (!f) return;
            panX = panY = 0; zoomF = 1; cropZoom.value = 1;
            const reader = new FileReader();
            reader.onload = e => { cropImg.onload = () => { begrens(); tegnCrop(); }; cropImg.src = e.target.result; };
            reader.readAsDataURL(f);
            cropDlg.showModal();
        });
    }
    document.getElementById('mp-crop-bekreft').addEventListener('click', async () => {
        cropDlg.close();
        visStatus('Laster opp…');
        cropCanvas.toBlob(async blob => {
            const fd = new FormData();
            fd.append('handling', 'last_opp');
            fd.append('csrf_token', CSRF);
            fd.append('bilde', blob, 'crop.jpg');
            try {
                const svar = await fetch(API_URL, { method: 'POST', body: fd });
                const data = await svar.json();
                if (data.ok) {
                    avVis.innerHTML = '<img src="' + data.url + '" class="spiller-avatar" style="width:80px;height:80px" data-lightbox="' + data.url + '">';
                    visStatus('Bilde lagret.');
                    if (slettKnapp) slettKnapp.style.display = '';
                } else { visStatus(data.feil || 'Feil ved opplasting', true); }
            } catch (e) { visStatus('Nettverksfeil', true); }
            if (filInput) filInput.value = '';
        }, 'image/jpeg', 0.9);
    });
    document.getElementById('mp-crop-avbryt').addEventListener('click', () => { cropDlg.close(); if (filInput) filInput.value = ''; });

    if (slettKnapp) {
        slettKnapp.addEventListener('click', async () => {
            if (!confirm('Slette profilbildet?')) return;
            visStatus('Sletter…');
            const fd = new FormData();
            fd.append('handling', 'slett');
            fd.append('csrf_token', CSRF);
            try {
                const svar = await fetch(API_URL, { method: 'POST', body: fd });
                const data = await svar.json();
                if (data.ok) { location.reload(); }
                else { visStatus(data.feil || 'Feil ved sletting', true); }
            } catch (e) { visStatus('Nettverksfeil', true); }
        });
    }
})();
<?php endif; ?>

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
