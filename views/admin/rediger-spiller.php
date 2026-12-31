<?php
declare(strict_types=1);
krev_rolle(2);

$pdo = db();
$id     = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$lag_id = aktiv_lag_id();
$spiller = null;
if ($id) {
    $s_stmt = $pdo->prepare(
        'SELECT s.*, ls.nivaa, ls.draktnummer, ls.posisjon1, ls.posisjon2, ls.posisjon3,
                ls.spillerstatus, ls.foretrukket_medspiller1, ls.foretrukket_medspiller2,
                ls.bruker_id, ls.aktiv AS lag_aktiv, ls.skjul_statistikk
         FROM spillere s
         JOIN lag_spillere ls ON ls.spiller_id = s.id AND ls.lag_id = ?
         WHERE s.id = ?'
    );
    $s_stmt->execute([$lag_id, $id]);
    $spiller = $s_stmt->fetch();
    if (!$spiller) {
        flash_sett('feil', 'Spiller ikke funnet i dette laget.');
        redirect('admin/spillere');
    }
}
$er_ny = !$id;

// Bevar filter-tilstand fra spillerlisten
parse_str($_GET['tilbake'] ?? $_POST['tilbake'] ?? '', $tilbake_params);
$safe_tilbake_qs = array_filter(array_intersect_key($tilbake_params, array_flip(['sorter', 'ret', 'inaktive', 'status', 'pos'])));
$tilbake_url = 'admin/spillere' . ($safe_tilbake_qs ? '?' . http_build_query($safe_tilbake_qs) : '');

// Navigasjons-kontekst (forrige/neste gjennom filtrert liste)
$ids_raw   = $_GET['ids'] ?? $_POST['ids'] ?? '';
$ids       = $ids_raw ? array_values(array_filter(array_map('intval', explode(',', $ids_raw)))) : [];
$nav_pos   = $ids ? array_search($id, $ids) : false;
$prev_id   = ($nav_pos !== false && $nav_pos > 0)                ? $ids[$nav_pos - 1] : null;
$next_id   = ($nav_pos !== false && $nav_pos < count($ids) - 1)  ? $ids[$nav_pos + 1] : null;
$ids_param = implode(',', $ids);

// Filter-beskrivelse for visning
$filter_etiketter = [];
$_status_labels = ['lag' => 'Lag', 'gjest' => 'Gjest', 'passiv' => 'Passiv', 'lagledelse' => 'Lagledelse'];
$_pos_labels    = ['keeper' => 'Keeper', 'venstre_wing' => 'V-ving', 'senter' => 'Senter',
                   'hoeyre_wing' => 'H-ving', 'venstre_back' => 'V-back', 'hoeyre_back' => 'H-back'];
if (!empty($safe_tilbake_qs['status']))   $filter_etiketter[] = 'Status: ' . ($_status_labels[$safe_tilbake_qs['status']] ?? $safe_tilbake_qs['status']);
if (!empty($safe_tilbake_qs['pos']))      $filter_etiketter[] = 'Posisjon: ' . ($_pos_labels[$safe_tilbake_qs['pos']] ?? $safe_tilbake_qs['pos']);
if (!empty($safe_tilbake_qs['inaktive'])) $filter_etiketter[] = 'Inkl. inaktive';

$feil = [];
$duplikat_advarsel = null;
$posisjon_navn = [
    'keeper'       => 'Keeper',
    'venstre_back' => 'Venstre back',
    'hoeyre_back'  => 'Høyre back',
    'venstre_wing' => 'Venstre ving',
    'senter'       => 'Senter',
    'hoeyre_wing'  => 'Høyre ving',
];
$sp_stmt = $pdo->prepare(
    "SELECT s.id, s.fornavn, s.etternavn FROM spillere s
     JOIN lag_spillere ls ON ls.spiller_id = s.id AND ls.lag_id = ? AND ls.aktiv = 1
     WHERE s.aktiv = 1 AND ls.spillerstatus IN ('lag', 'gjest')
     ORDER BY s.etternavn, s.fornavn"
);
$sp_stmt->execute([$lag_id]);
$alle_spillere = $sp_stmt->fetchAll();
$alle_brukere  = $pdo->query('SELECT id, navn, epost FROM brukere WHERE aktiv = 1 ORDER BY navn')->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['handling'] ?? '') === 'toggle_statistikk') {
    csrf_verifiser();
    $toggle_id = (int)($_POST['spiller_id'] ?? $_GET['id'] ?? 0);
    if ($toggle_id > 0) {
        $pdo->prepare(
            'UPDATE lag_spillere SET skjul_statistikk = CASE WHEN skjul_statistikk = 1 THEN 0 ELSE 1 END WHERE spiller_id = ? AND lag_id = ?'
        )->execute([$toggle_id, $lag_id]);
        redirect('admin/spillere/rediger?' . http_build_query(array_filter([
            'id'      => $toggle_id,
            'ids'     => $ids_param ?: null,
            'tilbake' => http_build_query($safe_tilbake_qs) ?: null,
        ])));
    }
    redirect($tilbake_url);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verifiser();

    $data = [
        'fornavn'    => trim($_POST['fornavn']    ?? ''),
        'etternavn'  => trim($_POST['etternavn']  ?? ''),
        'visningsnavn' => trim($_POST['visningsnavn'] ?? ''),
        'epost'      => strtolower(trim($_POST['epost'] ?? '')) ?: null,
        'telefon'    => trim($_POST['telefon']    ?? '') ?: null,
        'adresse'    => trim($_POST['adresse']    ?? '') ?: null,
        'posisjon1'  => $_POST['posisjon1']  ?? null ?: null,
        'posisjon2'  => $_POST['posisjon2']  ?? null ?: null,
        'posisjon3'  => $_POST['posisjon3']  ?? null ?: null,
        'nivaa'      => max(1, min(10, (int)($_POST['nivaa'] ?? 5))),
        'foretrukket_medspiller1' => (int)($_POST['medspiller1'] ?? 0) ?: null,
        'foretrukket_medspiller2' => (int)($_POST['medspiller2'] ?? 0) ?: null,
        'spillerstatus' => in_array($_POST['spillerstatus'] ?? '', ['lag','gjest','passiv','lagledelse']) ? $_POST['spillerstatus'] : 'lag',
        'draktnummer' => ((int)($_POST['draktnummer'] ?? 0)) > 0 ? (int)$_POST['draktnummer'] : null,
        'bruker_id'  => (int)($_POST['bruker_id'] ?? 0) ?: null,
        'notat'      => trim($_POST['notat'] ?? '') ?: null,
        'aktiv'      => isset($_POST['aktiv']) ? 1 : 0,
    ];

    if (!$data['fornavn'])   $feil[] = 'Fornavn er påkrevd.';
    if (!$data['etternavn']) $feil[] = 'Etternavn er påkrevd.';

    // Duplikatsjekk ved ny spiller (eksakt match + samme ord i annen rekkefølge)
    $duplikat_advarsel = null;
    if ($er_ny && $data['fornavn'] && $data['etternavn'] && empty($feil) && !isset($_POST['bekreft_duplikat'])) {
        $dup_rad = null;
        $dup = $pdo->prepare('SELECT id FROM spillere WHERE fornavn = ? AND etternavn = ? AND aktiv = 1 LIMIT 1');
        $dup->execute([$data['fornavn'], $data['etternavn']]);
        $dup_rad = $dup->fetch() ?: null;
        if (!$dup_rad) {
            // Sjekk om samme ord finnes i annen rekkefølge (f.eks. Yazdan Panah ↔ Panah, Aedin Yazdan)
            $ord_ny = array_unique(array_filter(preg_split('/\s+/', mb_strtolower(trim($data['fornavn'] . ' ' . $data['etternavn'])))));
            sort($ord_ny);
            if (count($ord_ny) >= 2) {
                $alle_stmt = $pdo->prepare("SELECT id, fornavn, etternavn FROM spillere WHERE aktiv = 1");
                $alle_stmt->execute();
                foreach ($alle_stmt->fetchAll() as $eks) {
                    $ord_eks = array_unique(array_filter(preg_split('/\s+/', mb_strtolower(trim($eks['fornavn'] . ' ' . $eks['etternavn'])))));
                    sort($ord_eks);
                    if ($ord_ny === $ord_eks) { $dup_rad = $eks; break; }
                }
            }
        }
        if ($dup_rad) {
            $duplikat_advarsel = $dup_rad['id'];
            $feil[] = '__duplikat__';
        }
    }

    // Auto-generer visningsnavn hvis tomt
    if (!$data['visningsnavn'] && $data['fornavn'] && $data['etternavn']) {
        $data['visningsnavn'] = visningsnavn_generer($data['fornavn'], $data['etternavn']);
    }

    if (empty($feil)) {
        $global = [
            'fornavn'      => $data['fornavn'],
            'etternavn'    => $data['etternavn'],
            'visningsnavn' => $data['visningsnavn'],
            'epost'        => $data['epost'],
            'telefon'      => $data['telefon'],
            'adresse'      => $data['adresse'],
            'notat'        => $data['notat'],
            'aktiv'        => $data['aktiv'],
        ];
        $lag_sp = [
            'posisjon1'               => $data['posisjon1'],
            'posisjon2'               => $data['posisjon2'],
            'posisjon3'               => $data['posisjon3'],
            'nivaa'                   => $data['nivaa'],
            'draktnummer'             => $data['draktnummer'],
            'foretrukket_medspiller1' => $data['foretrukket_medspiller1'],
            'foretrukket_medspiller2' => $data['foretrukket_medspiller2'],
            'spillerstatus'           => $data['spillerstatus'],
            'bruker_id'               => $data['bruker_id'],
            'aktiv'                   => $data['aktiv'],
        ];

        if ($er_ny) {
            $pdo->prepare(
                'INSERT INTO spillere (fornavn, etternavn, visningsnavn, epost, telefon, adresse, notat, aktiv)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
            )->execute(array_values($global));
            $ny_id = $pdo->lastInsertId();
            $pdo->prepare(
                'INSERT INTO lag_spillere (lag_id, spiller_id, posisjon1, posisjon2, posisjon3, nivaa,
                 draktnummer, foretrukket_medspiller1, foretrukket_medspiller2, spillerstatus, bruker_id, aktiv)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            )->execute(array_merge([$lag_id, $ny_id], array_values($lag_sp)));
            flash_sett('ok', 'Spiller lagt til.');
        } else {
            $pdo->prepare(
                'UPDATE spillere SET fornavn=?, etternavn=?, visningsnavn=?, epost=?, telefon=?, adresse=?, notat=?, aktiv=?
                 WHERE id=?'
            )->execute([...array_values($global), $id]);
            $pdo->prepare(
                'UPDATE lag_spillere SET posisjon1=?, posisjon2=?, posisjon3=?, nivaa=?,
                 draktnummer=?, foretrukket_medspiller1=?, foretrukket_medspiller2=?, spillerstatus=?, bruker_id=?, aktiv=?
                 WHERE spiller_id=? AND lag_id=?'
            )->execute([...array_values($lag_sp), $id, $lag_id]);
            $navigate_to = (int)($_POST['navigate_to'] ?? 0);
            if ($navigate_to && in_array($navigate_to, $ids, true)) {
                $nav_qs = http_build_query(array_filter([
                    'id'      => $navigate_to,
                    'ids'     => $ids_param,
                    'tilbake' => http_build_query($safe_tilbake_qs),
                ]));
                redirect('admin/spillere/rediger?' . $nav_qs);
            }
            flash_sett('ok', 'Spiller oppdatert.');
        }
        redirect($tilbake_url);
    }

    // Gjenfyll $spiller ved feil
    $spiller = $data;
}

$s = $spiller ?? [];
$sidetittel = $er_ny ? 'Ny spiller' : 'Rediger spiller';
require __DIR__ . '/../../includes/header.php';
?>
<div class="side-innhold side-innhold--bred">
    <div class="admin-layout">
        <?php require __DIR__ . '/sidemeny.php'; ?>
        <div>
            <div class="sidetopp">
                <h1 class="sidetopp__tittel"><?= $er_ny ? 'Ny spiller' : 'Rediger spiller' ?></h1>
                <?php if (!$er_ny && ($spiller['bruker_id'] ?? null)): ?>
                    <a href="<?= url('admin/brukere/rediger') ?>?id=<?= (int)$spiller['bruker_id'] ?>" class="knapp knapp--sekunder knapp--liten" style="margin-right:0.5rem">
                        ← Brukerkonto
                    </a>
                <?php endif; ?>
                <?php if (!$er_ny): ?>
                    <form method="POST" style="display:inline">
                        <?= csrf_felt() ?>
                        <input type="hidden" name="aktiv" value="0">
                        <?php foreach (['fornavn','etternavn','visningsnavn','epost','telefon','posisjon1','posisjon2','posisjon3','nivaa','draktnummer','medspiller1','medspiller2','spillerstatus','bruker_id','notat'] as $felt): ?>
                            <input type="hidden" name="<?= $felt ?>" value="<?= h((string)($s[$felt] ?? $spiller[$felt] ?? '')) ?>">
                        <?php endforeach; ?>
                        <button type="submit" class="knapp knapp--fare knapp--liten"
                                data-slett-bekreft="Sett spilleren som inaktiv?">
                            Deaktiver
                        </button>
                    </form>
                <?php endif; ?>
            </div>

            <?php if (!$er_ny && $ids): ?>
            <div style="display:flex;align-items:center;justify-content:space-between;gap:1rem;margin-bottom:1rem;padding:0.5rem 0.75rem;background:var(--gra-50,#f4f6f8);border:1px solid var(--gra-200);border-radius:var(--radius-s);flex-wrap:wrap">
                <div style="display:flex;align-items:center;gap:0.5rem;flex-wrap:wrap">
                    <?php if ($filter_etiketter): ?>
                        <span style="font-size:0.8rem;color:var(--gra-500)">Filter:</span>
                        <?php foreach ($filter_etiketter as $e): ?>
                            <span class="merke"><?= h($e) ?></span>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <span style="font-size:0.8rem;color:var(--gra-400)">Alle spillere</span>
                    <?php endif; ?>
                </div>
                <?php if ($nav_pos !== false): ?>
                    <span style="font-size:0.8rem;color:var(--gra-500)"><?= ($nav_pos + 1) ?> av <?= count($ids) ?></span>
                <?php endif; ?>
            </div>
            <?php endif; ?>

            <?php
            $virkelige_feil = array_filter($feil, fn($f) => $f !== '__duplikat__');
            if ($virkelige_feil): ?>
                <div class="melding melding--feil">
                    <?php foreach ($virkelige_feil as $f): ?><p><?= h($f) ?></p><?php endforeach; ?>
                </div>
            <?php endif; ?>

            <?php if (!$er_ny): ?>
            <div class="kort kort--kompakt" style="margin-bottom:1rem">
                <div style="display:flex;align-items:center;gap:1rem;flex-wrap:wrap">
                    <div id="spiller-avatar-vis">
                        <?= spiller_avatar_html($spiller['bilde'] ?? null, ($spiller['fornavn'] ?? '') . ' ' . ($spiller['etternavn'] ?? ''), 80) ?>
                    </div>
                    <div>
                        <div style="font-weight:600;margin-bottom:0.3rem"><?= h(t('profilbilde')) ?></div>
                        <div style="display:flex;gap:0.5rem;flex-wrap:wrap;align-items:center">
                            <label class="knapp knapp--sekunder knapp--liten" style="cursor:pointer">
                                <?= h($spiller['bilde'] ? t('bytt_bilde') : t('last_opp_bilde')) ?>
                                <input type="file" id="bilde-fil" accept="image/*" style="display:none">
                            </label>
                            <?php if ($spiller['bilde']): ?>
                            <button type="button" id="bilde-slett-knapp" class="knapp knapp--fare knapp--liten"><?= h(t('slett_bilde')) ?></button>
                            <?php endif; ?>
                            <span id="bilde-status" style="font-size:0.85rem;color:var(--gra-500)"></span>
                        </div>
                        <div class="hint" style="margin-top:0.3rem"><?= h(t('bilde_tips')) ?></div>
                    </div>
                </div>
            </div>
            <?php endif; ?>

            <?php if (!$er_ny): ?>
            <?php $er_skjult = !empty($spiller['skjul_statistikk']); ?>
            <div class="kort kort--kompakt" style="margin-bottom:1rem;border-left:3px solid <?= $er_skjult ? 'var(--farge-adv,#b7791f)' : 'var(--gra-200)' ?>">
                <div style="display:flex;align-items:center;justify-content:space-between;gap:1rem;flex-wrap:wrap">
                    <div>
                        <?php if ($er_skjult): ?>
                            <span style="font-weight:600;color:var(--farge-adv,#b7791f)">🔒 Skjult fra statistikk</span>
                            <span style="font-size:0.85rem;color:var(--gra-500);display:block;margin-top:0.15rem">Spillerens data er ikke synlig for andre enn admin.</span>
                        <?php else: ?>
                            <span style="font-weight:600">Synlig i statistikk</span>
                            <span style="font-size:0.85rem;color:var(--gra-500);display:block;margin-top:0.15rem">Spillerens data vises normalt i statistikksidene.</span>
                        <?php endif; ?>
                    </div>
                    <form method="POST" action="<?= url('admin/spillere/rediger') ?>?id=<?= $id ?>" style="flex-shrink:0">
                        <?= csrf_felt() ?>
                        <input type="hidden" name="handling" value="toggle_statistikk">
                        <input type="hidden" name="spiller_id" value="<?= $id ?>">
                        <input type="hidden" name="ids" value="<?= h($ids_param) ?>">
                        <input type="hidden" name="tilbake" value="<?= h(http_build_query($safe_tilbake_qs)) ?>">
                        <button type="submit" class="knapp <?= $er_skjult ? 'knapp--primaer' : 'knapp--sekunder' ?> knapp--liten">
                            <?= $er_skjult ? 'Vis i statistikk' : 'Skjul fra statistikk' ?>
                        </button>
                    </form>
                </div>
            </div>
            <?php endif; ?>

            <form method="POST" class="kort">
                <?= csrf_felt() ?>
                <input type="hidden" name="tilbake" value="<?= h(http_build_query($safe_tilbake_qs)) ?>">
                <input type="hidden" name="ids" value="<?= h($ids_param) ?>">
                <?php if (!$er_ny): ?>
                    <input type="hidden" name="aktiv" value="<?= (int)($s['lag_aktiv'] ?? 1) ?>">
                <?php else: ?>
                    <input type="hidden" name="aktiv" value="1">
                <?php endif; ?>

                <div class="felt-rad">
                    <div class="felt">
                        <label for="fornavn">Fornavn *</label>
                        <input type="text" id="fornavn" name="fornavn" value="<?= h((string)($s['fornavn'] ?? '')) ?>" required autofocus>
                    </div>
                    <div class="felt">
                        <label for="etternavn">Etternavn *</label>
                        <input type="text" id="etternavn" name="etternavn" value="<?= h((string)($s['etternavn'] ?? '')) ?>" required>
                    </div>
                </div>

                <div class="felt">
                    <label for="visningsnavn">Visningsnavn</label>
                    <input type="text" id="visningsnavn" name="visningsnavn" value="<?= h((string)($s['visningsnavn'] ?? '')) ?>">
                    <div class="hint">Foreslås automatisk (Fornavn E.). Brukes i rekker og lister.</div>
                </div>

                <div class="felt-rad">
                    <div class="felt">
                        <label for="epost">E-post</label>
                        <input type="email" id="epost" name="epost" value="<?= h((string)($s['epost'] ?? '')) ?>">
                    </div>
                    <div class="felt">
                        <label for="telefon">Telefon</label>
                        <input type="tel" id="telefon" name="telefon" value="<?= h((string)($s['telefon'] ?? '')) ?>">
                    </div>
                </div>

                <div class="felt">
                    <label for="adresse">Adresse</label>
                    <input type="text" id="adresse" name="adresse" value="<?= h((string)($s['adresse'] ?? '')) ?>"
                           placeholder="Gateadresse, Postnummer By">
                </div>

                <div class="felt-rad">
                    <?php foreach (['posisjon1' => 'Foretrukket posisjon', 'posisjon2' => 'Andrevalg', 'posisjon3' => 'Tredjevalg'] as $felt => $etikett): ?>
                    <div class="felt">
                        <label for="<?= $felt ?>"><?= $etikett ?></label>
                        <select id="<?= $felt ?>" name="<?= $felt ?>">
                            <option value="">– Ikke satt –</option>
                            <?php foreach ($posisjon_navn as $v => $n): ?>
                                <option value="<?= h($v) ?>" <?= ($s[$felt] ?? '') === $v ? 'selected' : '' ?>><?= h($n) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <?php endforeach; ?>
                </div>

                <div class="felt-rad">
                    <div class="felt">
                        <label for="nivaa">Nivå (1–10)</label>
                        <input type="range" id="nivaa" name="nivaa" min="1" max="10"
                               value="<?= (int)($s['nivaa'] ?? 5) ?>"
                               oninput="document.getElementById('nivaa-vis').textContent = this.value"
                               style="width:200px">
                        <span id="nivaa-vis" style="margin-left:0.5rem;font-weight:600"><?= (int)($s['nivaa'] ?? 5) ?></span>
                        <div class="hint">1 = lavest, 10 = høyest</div>
                    </div>
                    <div class="felt">
                        <label for="draktnummer">Draktnummer</label>
                        <input type="number" id="draktnummer" name="draktnummer" min="1" max="99"
                               value="<?= (int)($s['draktnummer'] ?? 0) ?: '' ?>"
                               placeholder="–" style="width:80px">
                        <div class="hint">Valgfritt</div>
                    </div>
                </div>

                <div class="felt-rad">
                    <?php foreach (['medspiller1' => 'Foretrukket medspiller', 'medspiller2' => 'Andrevalg medspiller'] as $felt => $etikett): ?>
                    <div class="felt">
                        <label for="<?= $felt ?>"><?= $etikett ?></label>
                        <input type="text" placeholder="Søk etter navn…"
                               oninput="filtrerMedspillere(this,'<?= $felt ?>')"
                               style="margin-bottom:0.25rem;padding:0.4rem 0.6rem;border:1px solid var(--gra-200);border-radius:var(--radius-s);width:100%;font-size:inherit;box-sizing:border-box"
                               autocomplete="off">
                        <select id="<?= $felt ?>" name="<?= $felt ?>">
                            <option value="">– Ingen –</option>
                            <?php $db_felt = str_replace('medspiller', 'foretrukket_medspiller', $felt); ?>
                            <?php foreach ($alle_spillere as $ms): ?>
                                <?php if ($ms['id'] === $id) continue; ?>
                                <option value="<?= $ms['id'] ?>" <?= (int)($s[$db_felt] ?? 0) === $ms['id'] ? 'selected' : '' ?>>
                                    <?= h($ms['fornavn'] . ' ' . $ms['etternavn']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <?php endforeach; ?>
                </div>

                <div class="felt-rad">
                    <div class="felt">
                        <label for="spillerstatus">Spillerstatus</label>
                        <select id="spillerstatus" name="spillerstatus">
                            <option value="lag"        <?= ($s['spillerstatus'] ?? 'lag') === 'lag'        ? 'selected' : '' ?>>Lag (aktiv spiller)</option>
                            <option value="gjest"      <?= ($s['spillerstatus'] ?? '') === 'gjest'      ? 'selected' : '' ?>>Gjest</option>
                            <option value="passiv"     <?= ($s['spillerstatus'] ?? '') === 'passiv'     ? 'selected' : '' ?>>Passiv (ikke i rekker)</option>
                            <option value="lagledelse" <?= ($s['spillerstatus'] ?? '') === 'lagledelse' ? 'selected' : '' ?>>Lagledelse</option>
                        </select>
                    </div>
                    <div class="felt">
                        <label for="bruker_id">Innloggingskonto</label>
                        <select id="bruker_id" name="bruker_id">
                            <option value="">– Ikke koblet –</option>
                            <?php foreach ($alle_brukere as $b): ?>
                                <option value="<?= $b['id'] ?>" <?= (int)($s['bruker_id'] ?? 0) === $b['id'] ? 'selected' : '' ?>>
                                    <?= h($b['navn']) ?> (<?= h($b['epost']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <div class="hint">Kobler spillerprofil til innloggingskonto for selvbetjening.</div>
                    </div>
                </div>

                <div class="felt">
                    <label for="notat">Notat (internt)</label>
                    <textarea id="notat" name="notat" rows="3"><?= h((string)($s['notat'] ?? '')) ?></textarea>
                </div>

                <?php if (!empty($duplikat_advarsel)): ?>
                <div class="melding melding--advarsel" style="margin-bottom:var(--gap-m)">
                    En spiller med dette navnet finnes allerede.
                    <a href="<?= url('admin/spillere/rediger') ?>?id=<?= $duplikat_advarsel ?>" target="_blank">Åpne eksisterende spiller</a> —
                    eller huk av for å lagre likevel:
                    <label style="margin-left:0.5rem;font-weight:600">
                        <input type="checkbox" name="bekreft_duplikat" value="1"> Lagre som ny spiller
                    </label>
                </div>
                <?php endif; ?>

                <div class="knapp-rad">
                    <?php if (!$er_ny && $prev_id): ?>
                        <button type="submit" name="navigate_to" value="<?= $prev_id ?>" class="knapp knapp--sekunder">← Forrige</button>
                    <?php endif; ?>
                    <button type="submit" class="knapp knapp--primaer"><?= $er_ny ? 'Legg til spiller' : 'Lagre endringer' ?></button>
                    <?php if (!$er_ny && $next_id): ?>
                        <button type="submit" name="navigate_to" value="<?= $next_id ?>" class="knapp knapp--sekunder">Neste →</button>
                    <?php endif; ?>
                    <a href="<?= url($tilbake_url) ?>" class="knapp knapp--sekunder">Avbryt</a>
                </div>
            </form>
        </div>
    </div>
</div>
<?php if (!$er_ny): ?>
<dialog id="crop-dialog" style="border:none;border-radius:var(--radius);box-shadow:0 8px 32px rgba(0,0,0,.2);padding:1.5rem;max-width:380px;width:95vw">
    <div style="font-weight:600;margin-bottom:1rem">Beskjær bilde</div>
    <canvas id="crop-canvas" width="300" height="300"
            style="display:block;margin:0 auto 1rem;cursor:move;border-radius:var(--radius-s);border:2px solid var(--gra-200);touch-action:none;max-width:100%"></canvas>
    <div style="margin-bottom:0.75rem">
        <label style="font-size:0.8rem;color:var(--gra-500);display:block;margin-bottom:0.3rem">Zoom</label>
        <input type="range" id="crop-zoom" min="1" max="3" step="0.05" value="1" style="width:100%">
    </div>
    <p style="font-size:0.8rem;color:var(--gra-500);margin-bottom:1rem">Dra bildet for å posisjonere, zoom for å tilpasse.</p>
    <div style="display:flex;gap:0.5rem;justify-content:flex-end">
        <button type="button" id="crop-avbryt" class="knapp knapp--sekunder">Avbryt</button>
        <button type="button" id="crop-bekreft" class="knapp knapp--primaer">Bekreft</button>
    </div>
</dialog>
<?php endif; ?>
<script>
<?php if (!$er_ny): ?>
(function () {
    const SPILLER_ID  = <?= $id ?>;
    const CSRF        = <?= json_encode(csrf_generer()) ?>;
    const API_URL     = <?= json_encode(url('admin/spillere/bilde')) ?>;
    const filInput    = document.getElementById('bilde-fil');
    const avVis       = document.getElementById('spiller-avatar-vis');
    const statusEl    = document.getElementById('bilde-status');
    const slettKnapp  = document.getElementById('bilde-slett-knapp');

    function visStatus(melding, feil = false) {
        statusEl.textContent = melding;
        statusEl.style.color = feil ? 'var(--farge-fare,#c0392b)' : 'var(--gra-500)';
    }

    function oppdaterAvatar(url) {
        if (url) {
            avVis.innerHTML = '<img src="' + url + '" class="spiller-avatar" style="width:80px;height:80px" data-lightbox="' + url + '">';
            if (slettKnapp) slettKnapp.style.display = '';
        } else {
            location.reload();
        }
    }

    // Crop-håndtering
    const cropDlg    = document.getElementById('crop-dialog');
    const cropCanvas = document.getElementById('crop-canvas');
    const cropCtx    = cropCanvas.getContext('2d');
    const cropZoom   = document.getElementById('crop-zoom');
    const cropImg    = new Image();
    let panX = 0, panY = 0, zoomF = 1;
    let isDragging = false, lastX = 0, lastY = 0;

    function baseScale() {
        return Math.max(300 / cropImg.naturalWidth, 300 / cropImg.naturalHeight);
    }
    function tegnCrop() {
        const scale = zoomF * baseScale();
        const iw = cropImg.naturalWidth * scale;
        const ih = cropImg.naturalHeight * scale;
        cropCtx.clearRect(0, 0, 300, 300);
        cropCtx.drawImage(cropImg, panX + (300 - iw) / 2, panY + (300 - ih) / 2, iw, ih);
    }
    function begrens() {
        const scale = zoomF * baseScale();
        const iw = cropImg.naturalWidth * scale;
        const ih = cropImg.naturalHeight * scale;
        panX = Math.max(-(iw - 300) / 2, Math.min((iw - 300) / 2, panX));
        panY = Math.max(-(ih - 300) / 2, Math.min((ih - 300) / 2, panY));
    }

    cropCanvas.addEventListener('mousedown', e => { isDragging = true; lastX = e.clientX; lastY = e.clientY; });
    document.addEventListener('mousemove', e => {
        if (!isDragging) return;
        panX += e.clientX - lastX; panY += e.clientY - lastY;
        lastX = e.clientX; lastY = e.clientY;
        begrens(); tegnCrop();
    });
    document.addEventListener('mouseup', () => { isDragging = false; });
    cropCanvas.addEventListener('touchstart', e => { e.preventDefault(); const t = e.touches[0]; lastX = t.clientX; lastY = t.clientY; }, {passive:false});
    cropCanvas.addEventListener('touchmove', e => { e.preventDefault(); const t = e.touches[0]; panX += t.clientX - lastX; panY += t.clientY - lastY; lastX = t.clientX; lastY = t.clientY; begrens(); tegnCrop(); }, {passive:false});
    cropZoom.addEventListener('input', () => { zoomF = parseFloat(cropZoom.value); begrens(); tegnCrop(); });

    function aapneCropDialog(file) {
        panX = panY = 0; zoomF = 1; cropZoom.value = 1;
        const reader = new FileReader();
        reader.onload = e => { cropImg.onload = () => { begrens(); tegnCrop(); }; cropImg.src = e.target.result; };
        reader.readAsDataURL(file);
        cropDlg.showModal();
    }

    document.getElementById('crop-bekreft').addEventListener('click', async () => {
        cropDlg.close();
        visStatus('Laster opp…');
        cropCanvas.toBlob(async blob => {
            const fd = new FormData();
            fd.append('handling', 'last_opp');
            fd.append('spiller_id', SPILLER_ID);
            fd.append('csrf_token', CSRF);
            fd.append('bilde', blob, 'crop.jpg');
            try {
                const svar = await fetch(API_URL, { method: 'POST', body: fd });
                const data = await svar.json();
                if (data.ok) { oppdaterAvatar(data.url); visStatus('Bilde lagret.'); }
                else { visStatus(data.feil || 'Feil ved opplasting', true); }
            } catch (e) { visStatus('Nettverksfeil', true); }
        }, 'image/jpeg', 0.9);
    });
    document.getElementById('crop-avbryt').addEventListener('click', () => { cropDlg.close(); filInput.value = ''; });

    if (filInput) {
        filInput.addEventListener('change', () => {
            const f = filInput.files[0];
            if (f) aapneCropDialog(f);
        });
    }

    if (slettKnapp) {
        slettKnapp.addEventListener('click', async () => {
            if (!confirm('Slette profilbildet?')) return;
            visStatus('Sletter…');
            const fd = new FormData();
            fd.append('handling', 'slett');
            fd.append('spiller_id', SPILLER_ID);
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
    const valgt = sel.options[sel.selectedIndex];
    if (valgt && valgt.value && valgt.hidden) sel.value = '';
    if (filter && treff === 1 && eneste) sel.value = eneste.value;
}
</script>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
