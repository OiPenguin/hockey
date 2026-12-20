<?php
declare(strict_types=1);

/** Henter registrert resultat for en aktivitet, eller null. */
function resultat_hent(int $trening_id): ?array
{
    $stmt = db()->prepare('SELECT * FROM treningsresultat WHERE trening_id = ?');
    $stmt->execute([$trening_id]);
    return $stmt->fetch() ?: null;
}

/**
 * Lagrer resultat fra POST (lag_a_maal/lag_b_maal) og setter flash-melding.
 * Kalleren må ha sjekket rolle og CSRF. Aktiviteten må tilhøre aktivt lag.
 */
function resultat_lagre_fra_post(int $trening_id): void
{
    $pdo   = db();
    $eier  = $pdo->prepare('SELECT id FROM treninger WHERE id = ? AND lag_id = ?');
    $eier->execute([$trening_id, aktiv_lag_id()]);
    $valg  = ['options' => ['min_range' => 0, 'max_range' => 99]];
    $a     = filter_var($_POST['lag_a_maal'] ?? '', FILTER_VALIDATE_INT, $valg);
    $b     = filter_var($_POST['lag_b_maal'] ?? '', FILTER_VALIDATE_INT, $valg);

    if (!$eier->fetch()) {
        flash_sett('feil', 'Aktiviteten ble ikke funnet.');
        return;
    }
    if ($a === false || $b === false) {
        flash_sett('feil', 'Fyll inn mål for begge lag (0–99).');
        return;
    }
    $pdo->prepare(
        "INSERT INTO treningsresultat (trening_id, lag_a_maal, lag_b_maal) VALUES (?, ?, ?)
         ON CONFLICT(trening_id) DO UPDATE SET lag_a_maal = excluded.lag_a_maal,
             lag_b_maal = excluded.lag_b_maal, registrert = datetime('now', 'localtime')"
    )->execute([$trening_id, $a, $b]);
    flash_sett('ok', 'Resultat lagret.');
}

/** Resultatboks: viser resultatet, og skjema hvis $kan_redigere. Tom hvis ingen av delene. */
function resultat_boks(array $trening, ?array $resultat, string $rute, bool $kan_redigere, ?string $snap_a = null, ?string $snap_b = null): void
{
    if (!$resultat && !$kan_redigere) return;

    $er_kamp = ($trening['type'] ?? 'trening') === 'kamp';
    $navn_a  = $er_kamp ? innstilling('sitenavn', 'Oss') : ($snap_a ?? innstilling('lag_a_navn', 'Lag A'));
    $navn_b  = $er_kamp ? ($trening['motstander'] ?: 'Motstander') : ($snap_b ?? innstilling('lag_b_navn', 'Lag B'));
    $felt    = 'width:60px;text-align:center;font-size:1.1rem;padding:0.3rem';
    ?>
    <div class="kort" id="resultat" style="margin:1.5rem 0">
        <div class="kort__tittel">Resultat</div>
        <?php if ($resultat): ?>
        <p style="font-size:1.5rem;font-weight:700;margin:0.5rem 0">
            <?= h($navn_a) ?>
            <span style="color:var(--farge-primaer)"><?= (int)$resultat['lag_a_maal'] ?></span>
            <span style="color:var(--gra-400);font-size:1rem;margin:0 0.25rem">–</span>
            <span style="color:var(--farge-primaer)"><?= (int)$resultat['lag_b_maal'] ?></span>
            <?= h($navn_b) ?>
        </p>
        <?php endif; ?>
        <?php if ($kan_redigere): ?>
        <form method="POST" action="<?= url($rute) ?>?trening_id=<?= (int)$trening['id'] ?>">
            <?= csrf_felt() ?>
            <input type="hidden" name="handling" value="resultat">
            <div style="display:flex;align-items:center;gap:0.75rem;flex-wrap:wrap">
                <label for="lag_a_maal" style="font-weight:600"><?= h($navn_a) ?></label>
                <input type="number" id="lag_a_maal" name="lag_a_maal" min="0" max="99" required inputmode="numeric"
                       value="<?= $resultat ? (int)$resultat['lag_a_maal'] : '' ?>" style="<?= $felt ?>">
                <span style="color:var(--gra-600);font-weight:600">–</span>
                <input type="number" id="lag_b_maal" name="lag_b_maal" min="0" max="99" required inputmode="numeric"
                       value="<?= $resultat ? (int)$resultat['lag_b_maal'] : '' ?>" style="<?= $felt ?>">
                <label for="lag_b_maal" style="font-weight:600"><?= h($navn_b) ?></label>
                <button type="submit" class="knapp knapp--primaer">
                    <?= $resultat ? 'Oppdater' : 'Lagre resultat' ?>
                </button>
            </div>
        </form>
        <?php endif; ?>
    </div>
    <?php
}
