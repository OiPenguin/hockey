<?php
declare(strict_types=1);
krev_rolle(2);

$pdo           = db();
$er_superadmin = har_rolle(3);

if ($er_superadmin) {
    $brukere = $pdo->query(
        'SELECT b.id, b.navn, b.epost, b.rolle, b.aktiv, b.opprettet, l.navn AS lag_navn
         FROM brukere b LEFT JOIN lag l ON l.id = b.lag_id ORDER BY b.rolle DESC, b.navn ASC'
    )->fetchAll();
} else {
    $stmt = $pdo->prepare(
        'SELECT b.id, b.navn, b.epost, b.rolle, b.aktiv, b.opprettet, l.navn AS lag_navn
         FROM brukere b LEFT JOIN lag l ON l.id = b.lag_id WHERE b.lag_id = ? ORDER BY b.rolle DESC, b.navn ASC'
    );
    $stmt->execute([aktiv_lag_id()]);
    $brukere = $stmt->fetchAll();
}

$sidetittel = t('meny_adminbrukere');
require __DIR__ . '/../../includes/header.php';
?>
<div class="side-innhold side-innhold--bred">
    <div class="admin-layout">
        <?php require __DIR__ . '/sidemeny.php'; ?>
        <div>
            <div class="sidetopp">
                <h1 class="sidetopp__tittel"><?= h(t('meny_adminbrukere')) ?></h1>
                <?php if ($er_superadmin): ?>
                <a href="<?= url('admin/brukere/rediger') ?>" class="knapp knapp--primaer"><?= h(t('ny_bruker')) ?></a>
                <?php endif; ?>
            </div>

            <div style="margin-bottom:0.75rem">
                <input type="search" id="bruker-sok" placeholder="Søk på navn, e-post, rolle eller lag…"
                       oninput="filtrerBrukere()"
                       style="width:100%;max-width:400px;padding:0.45rem 0.75rem;border:1px solid var(--gra-200);border-radius:var(--radius-s);font-size:inherit">
            </div>

            <div class="tabell-wrapper">
                <table class="tabell" id="bruker-tabell">
                    <thead>
                        <tr>
                            <th class="sorterbar" data-kol="0" style="cursor:pointer;user-select:none"><?= h(t('navn')) ?> <span class="sort-pil">↕</span></th>
                            <th><?= h(t('epost')) ?></th>
                            <th class="sorterbar" data-kol="2" style="cursor:pointer;user-select:none"><?= h(t('rolle')) ?> <span class="sort-pil">↕</span></th>
                            <th class="sorterbar" data-kol="3" style="cursor:pointer;user-select:none"><?= h(t('lag')) ?> <span class="sort-pil">↕</span></th>
                            <th class="sorterbar" data-kol="4" style="cursor:pointer;user-select:none"><?= h(t('spillerstatus')) ?> <span class="sort-pil">↕</span></th>
                            <th class="sorterbar" data-kol="5" style="cursor:pointer;user-select:none"><?= h(t('registrert')) ?> <span class="sort-pil">↕</span></th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($brukere as $b): ?>
                        <tr data-rolle="<?= (int)$b['rolle'] ?>">
                            <td><strong><?= h($b['navn']) ?></strong></td>
                            <td style="max-width:220px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap" title="<?= h($b['epost']) ?>"><?= h($b['epost']) ?></td>
                            <td><span class="merke merke--primaer"><?= h(rollenavn((int)$b['rolle'])) ?></span></td>
                            <td><?= $b['lag_navn'] ? h($b['lag_navn']) : '<span style="color:var(--gra-400)">' . h(t('alle_lag')) . '</span>' ?></td>
                            <td>
                                <?php if ($b['aktiv']): ?>
                                    <span class="merke merke--ok"><?= h(t('aktiv')) ?></span>
                                <?php else: ?>
                                    <span class="merke merke--gra"><?= h(t('inaktiv')) ?></span>
                                <?php endif; ?>
                            </td>
                            <td data-iso="<?= h(substr($b['opprettet'] ?? '', 0, 10)) ?>"><?= h(dato_no($b['opprettet'])) ?></td>
                            <td>
                                <?php if ($er_superadmin): ?>
                                <a href="<?= url('admin/brukere/rediger') ?>?id=<?= $b['id'] ?>" class="knapp knapp--sekunder knapp--liten"><?= h(t('rediger')) ?></a>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <p id="bruker-antall" style="font-size:0.85rem;color:var(--gra-500);margin-top:0.5rem"></p>
        </div>
    </div>
</div>
<script>
(function () {
    const tabell = document.getElementById('bruker-tabell');
    const tbody  = tabell.querySelector('tbody');
    const teller = document.getElementById('bruker-antall');
    let sortKol = -1, sortAsc = true;

    function oppdaterTeller() {
        const synlige = tbody.querySelectorAll('tr:not([hidden])').length;
        const totalt  = tbody.querySelectorAll('tr').length;
        teller.textContent = synlige < totalt ? synlige + ' av ' + totalt + ' brukere' : totalt + ' brukere';
    }

    window.filtrerBrukere = function () {
        const q = document.getElementById('bruker-sok').value.toLowerCase().trim();
        tbody.querySelectorAll('tr').forEach(rad => {
            rad.hidden = q && !rad.textContent.toLowerCase().includes(q);
        });
        oppdaterTeller();
    };

    tabell.querySelectorAll('th.sorterbar').forEach(th => {
        th.addEventListener('click', () => {
            const kol = parseInt(th.dataset.kol);
            sortAsc = (kol === sortKol) ? !sortAsc : true;
            sortKol = kol;

            tabell.querySelectorAll('th .sort-pil').forEach(p => p.textContent = '↕');
            th.querySelector('.sort-pil').textContent = sortAsc ? '↑' : '↓';

            const rader = Array.from(tbody.querySelectorAll('tr'));
            rader.sort((a, b) => {
                const hA = a.children[kol], hB = b.children[kol];
                // Datokolonne: bruk data-iso
                const isoA = hA.dataset.iso, isoB = hB.dataset.iso;
                const tekstA = (isoA || hA.textContent).trim().toLowerCase();
                const tekstB = (isoB || hB.textContent).trim().toLowerCase();
                return sortAsc ? tekstA.localeCompare(tekstB, 'nb') : tekstB.localeCompare(tekstA, 'nb');
            });
            rader.forEach(r => tbody.appendChild(r));
        });
    });

    oppdaterTeller();
})();
</script>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
