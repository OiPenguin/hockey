<?php
declare(strict_types=1);
krev_rolle(2);

$sidetittel = 'Hjelp og om';
require __DIR__ . '/../../includes/header.php';
?>
<div class="side-innhold side-innhold--bred">
    <div class="admin-layout">

        <?php require __DIR__ . '/sidemeny.php'; ?>

        <div>
            <div class="sidetopp">
                <h1 class="sidetopp__tittel">Hjelp og om</h1>
            </div>

            <div class="kort">
                <div class="kort__tittel">Om Hockey-app</div>
                <p><strong><?= h(innstilling('sitenavn', 'Hockey-app')) ?></strong> er et verktøy for lagledere i amatørishockey.
                Appen hjelper deg med å sette opp rekker til treningsøkter basert på hvem som møter opp.</p>
                <p>Versjon: <strong><?= h(APP_VERSION) ?></strong></p>
                <p>Åpen kildekode – <a href="https://github.com/OiPenguin/hockey" target="_blank" rel="noopener">github.com/OiPenguin/hockey</a></p>
            </div>

            <div class="kort">
                <div class="kort__tittel">Rekke-modul</div>
                <h2>Slik bruker du rekke-modulen</h2>
                <p><strong>1. Legg inn spillere i databasen</strong><br>
                Gå til <a href="<?= url('admin/import') ?>">Importer spillere</a> og lim inn en navneliste fra Spond,
                eller legg til spillere manuelt under <a href="<?= url('admin/spillere') ?>">Spillere</a>.</p>

                <p><strong>2. Opprett en ny trening</strong><br>
                Gå til <a href="<?= url('rekker/ny') ?>">Ny trening</a>. Fyll inn dato, tid og sted.
                Lim inn deltakerlisten fra Spond direkte – spillerne matches automatisk mot databasen.</p>

                <p><strong>3. Rediger rekker</strong><br>
                Etter at treningen er opprettet, åpnes rekke-editoren automatisk.
                Rekker genereres automatisk basert på nivå og posisjoner.
                Dra spillere mellom posisjoner med mus eller finger. Bruk ventesonen for spillere som venter på plassering.</p>

                <p><strong>4. Lagre og kopier</strong><br>
                Lagre rekkene med «Lagre rekker»-knappen. Bruk «Kopier»-knappen for å kopiere teksten til utklippstavlen,
                klar til å lime inn i Spond-kommentarfeltet.</p>

                <h2 style="margin-top:1.5rem">Rekke-regler</h2>
                <p>Standard oppsett er 20 feltspillere (uten keeper) + 2 keepere. Reglene for reduksjon:</p>
                <ul style="margin:0.75rem 0 0 1.5rem;line-height:2">
                    <li>20 feltspillere: 2 rekker × 5 per lag (standard)</li>
                    <li>19: Lag A mangler én back</li>
                    <li>18: Begge lag mangler én back</li>
                    <li>17: Lag A mangler to backer (én per rekke)</li>
                    <li>16: Begge lag mangler to backer</li>
                    <li>15: Lag A mangler én senter</li>
                    <li>... og videre nedover</li>
                </ul>

                <h2 style="margin-top:1.5rem">Posisjoner</h2>
                <ul style="margin:0.75rem 0 0 1.5rem;line-height:2">
                    <li><strong>Keeper</strong> – Én per lag, automatisk fordelt</li>
                    <li><strong>Venstre back / Høyre back</strong> – To per rekke</li>
                    <li><strong>Venstre ving / Senter / Høyre ving</strong> – Tre løpere per rekke</li>
                </ul>
            </div>

            <div class="kort">
                <div class="kort__tittel">Spillerdatabase</div>
                <p>For best mulig rekke-generering, legg inn disse nøkkeldataene på spillerne:</p>
                <ul style="margin:0.75rem 0 0 1.5rem;line-height:2">
                    <li><strong>Foretrukket posisjon</strong> – Hva spilleren helst spiller</li>
                    <li><strong>Nivå (1–10)</strong> – Ferdighetsnivå. Brukes for å balansere lagene</li>
                    <li><strong>Foretrukket medspiller</strong> – To spillere som fungerer godt sammen plasseres på samme lag</li>
                </ul>
                <p style="margin-top:1rem">Dataene kan oppdateres når som helst fra <a href="<?= url('admin/spillere') ?>">spillerlisten</a>.</p>
            </div>

            <?php if (har_rolle(3)): ?>
            <div class="kort">
                <div class="kort__tittel">Superadmin</div>
                <ul style="margin:0.5rem 0 0 1.5rem;line-height:2">
                    <li><a href="<?= url('admin/innstillinger') ?>">Innstillinger</a> – Sitenavn, slogan, farger, lagnavn</li>
                    <li><a href="<?= url('admin/brukere') ?>">Brukere</a> – Administrer admin-logins</li>
                    <li><a href="<?= url('admin/moduler') ?>">Moduler</a> – Aktiver/deaktiver moduler</li>
                    <li><a href="<?= url('admin/migrering') ?>">Migrering</a> – Kjør databaseoppdateringer</li>
                </ul>
            </div>
            <?php endif; ?>

        </div>
    </div>
</div>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
