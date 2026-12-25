<?php
declare(strict_types=1);
krev_rolle(3);

$sidetittel = 'Rekke-regler';
require __DIR__ . '/../../../includes/header.php';
?>
<div class="side-innhold side-innhold--bred">
    <div class="admin-layout">
        <?php require __DIR__ . '/../../../views/admin/sidemeny.php'; ?>
        <div>
            <div class="sidetopp">
                <h1 class="sidetopp__tittel">Rekke-regler</h1>
            </div>

            <div class="kort" style="margin-bottom:1.5rem">
                <div class="kort__tittel">Algoritme – slik fordeles spillerne</div>
                <ol style="margin:0.75rem 0 0 1.5rem;line-height:2">
                    <li><strong>Keepere separeres.</strong> Sorteres etter nivå. Beste keeper til Lag A, nest beste til Lag B. Overskytende keepere i ventesone.</li>
                    <li><strong>Slots beregnes.</strong> Basert på antall feltspillere beregnes antall rekker og ledige plasser per posisjon. Standard er 20 feltspillere = 2 rekker × 5 spillere per lag. Ved over 20 spillere opprettes rekke 3, 4 osv. automatisk.</li>
                    <li><strong>Spillere sorteres etter nivå</strong> (høyest først). Spillere med likt nivå stokkes tilfeldig (seed-basert, ny ved regenerering).</li>
                    <li><strong>Foretrukne medspillere holdes på samme lag.</strong> Når en partner allerede er plassert i et lag, følger spilleren dit. Plasseringen er nøytral — par fordeles jevnt mellom Lag A og Lag B basert på snake-draft-rekkefølgen.</li>
                    <li><strong>Snake-draft</strong> fordeler resten mellom lagene. Startlaget varierer med seed for å unngå at Lag A alltid favoriseres. Nivåbalansering: det laget med lavest nivå-sum velges neste.</li>
                    <li><strong>Spillere plasseres i rekker</strong> på sin foretrukne posisjon (posisjon1 → posisjon2 → tilfeldig ledig plass).</li>
                </ol>
            </div>

            <div class="kort" style="margin-bottom:1.5rem">
                <div class="kort__tittel">Spillertall og posisjonskutt</div>
                <p style="margin-bottom:0.75rem">Plassene fjernes bakfra (høyeste rekkenummer, backer og senter først):</p>
                <div class="tabell-wrapper">
                    <table class="tabell tabell--kompakt">
                        <thead><tr><th>Feltspillere</th><th>Rekker</th><th>Hva mangler</th></tr></thead>
                        <tbody>
                            <tr><td>20</td><td>2</td><td>Standard (fullt)</td></tr>
                            <tr><td>19</td><td>2</td><td>Lag A mangler én back (rekke 2)</td></tr>
                            <tr><td>18</td><td>2</td><td>Begge lag mangler én back (rekke 2)</td></tr>
                            <tr><td>17</td><td>2</td><td>Lag A mangler to backer</td></tr>
                            <tr><td>16</td><td>2</td><td>Begge lag mangler to backer</td></tr>
                            <tr><td>15</td><td>2</td><td>Lag A mangler senter (rekke 2)</td></tr>
                            <tr><td>14</td><td>2</td><td>Begge lag mangler senter (rekke 2)</td></tr>
                            <tr><td>...</td><td>2</td><td>Fortsetter nedover (vinger sist)</td></tr>
                            <tr><td>21–30</td><td>3</td><td>Rekke 3 opprettes, kuttes tilsvarende</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="kort" style="margin-bottom:1.5rem">
                <div class="kort__tittel">Posisjoner</div>
                <div class="tabell-wrapper">
                    <table class="tabell tabell--kompakt">
                        <thead><tr><th>Kode</th><th>Posisjon</th><th>Per rekke</th><th>Merknad</th></tr></thead>
                        <tbody>
                            <tr><td><strong>K</strong></td><td>Keeper</td><td>1</td><td>Plasseres utenfor rekke-strukturen</td></tr>
                            <tr><td><strong>VB / HB</strong></td><td>Venstre back / Høyre back</td><td>1 + 1</td><td>Fjernes først ved kutt</td></tr>
                            <tr><td><strong>VV / C / HV</strong></td><td>Venstre ving / Senter / Høyre ving</td><td>1 + 1 + 1</td><td>Fjernes sist ved kutt</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="kort" style="margin-bottom:1.5rem">
                <div class="kort__tittel">Spillerdata som påvirker resultatet</div>
                <ul style="margin:0.5rem 0 0 1.5rem;line-height:2">
                    <li><strong>Nivå (1–10)</strong> – Viktigste faktor. Brukes til å balansere lagene.</li>
                    <li><strong>Posisjon 1–3</strong> – Prioritert rekkefølge for plassering. Spiller 1 brukes alltid om mulig.</li>
                    <li><strong>Foretrukket medspiller 1–2</strong> – Spillerne plasseres på samme lag. Kun første par er garantert.</li>
                </ul>
                <p style="margin-top:1rem;color:var(--gra-600);font-size:0.9rem">
                    Rediger spillerdata i <a href="<?= url('admin/spillere') ?>">spillerlisten</a> for best mulig fordeling.
                </p>
            </div>

            <div class="kort">
                <div class="kort__tittel">Regenerer og manuell redigering</div>
                <p>Trykk <strong>Regenerer</strong> i rekke-editoren for å lage et nytt forslag med annen tilfeldig fordeling (ny seed).
                   Rekkene kan alltid justeres manuelt ved å dra spillere mellom posisjonene.</p>
                <p style="margin-top:0.75rem">Statistikk (seier-rate) er tilgjengelig under
                   <a href="<?= url('rekker/statistikk') ?>">Statistikk</a>, men påvirker ikke algoritmen automatisk —
                   juster nivå manuelt basert på utvikling.</p>
            </div>

        </div>
    </div>
</div>
<?php require __DIR__ . '/../../../includes/footer.php'; ?>
