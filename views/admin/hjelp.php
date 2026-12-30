<?php
declare(strict_types=1);
krev_rolle(1);

$seksjon = $_GET['s'] ?? 'oversikt';
$seksjoner = [
    'oversikt'     => 'Oversikt',
    'spillere'     => 'Spillere',
    'treninger'    => 'Treninger og rekker',
    'kamper'       => 'Kamper',
    'to_operatorer'=> 'To operatører i kamp',
    'spond'        => 'Spond-integrasjon',
    'innstilling'  => 'Innstillinger',
    'oversettelse' => 'Oversettelse',
    'systeminfo'   => 'Systeminformasjon',
    'endringslogg' => 'Endringslogg',
];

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

            <div class="to-kol hjelp-layout" style="align-items:start">

                <!-- Hjelp-navigasjon -->
                <nav style="position:sticky;top:5.5rem">
                    <div style="font-weight:700;font-size:0.9rem;color:var(--gra-800);padding:0 0.75rem 0.5rem;margin-bottom:0.3rem;border-bottom:1px solid var(--gra-200)">Hjelp og om</div>
                    <?php foreach ($seksjoner as $slug => $navn): ?>
                        <a href="?rute=<?= urlencode(trim($_GET['rute'] ?? 'admin/hjelp', '/')) ?>&s=<?= $slug ?>"
                           style="display:block;padding:0.45rem 0.75rem;border-radius:4px;font-size:0.9rem;text-decoration:none;margin-bottom:0.2rem;<?= $seksjon === $slug ? 'background:var(--gra-100);font-weight:600;color:var(--farge-primaer)' : 'color:var(--gra-600)' ?>">
                            <?= h($navn) ?>
                        </a>
                    <?php endforeach; ?>
                </nav>

                <!-- Innhold -->
                <div>

                <div style="position:sticky;top:5.5rem;z-index:8;background:var(--farge-bakgrunn);padding-bottom:0.75rem;margin-bottom:0.25rem">
                    <h1 class="sidetopp__tittel" style="margin:0"><?= h($seksjoner[$seksjon] ?? 'Hjelp og om') ?></h1>
                </div>

                <?php if ($seksjon === 'oversikt'): ?>

                    <div class="kort">
                        <div class="kort__tittel">Om Hockey-app</div>
                        <p><strong><?= h(innstilling('sitenavn', 'Hockey-app')) ?></strong> er et verktøy for lagledere og spillere i amatørishockey.
                        Appen organiserer treninger og kamper, genererer rekker automatisk, holder styr på statistikk og synkroniserer med Spond.</p>
                        <p style="margin-top:0.75rem">Versjon: <strong><?= h(APP_VERSION) ?></strong> &nbsp;·&nbsp;
                        <a href="<?= url('admin/hjelp') ?>?s=endringslogg">Endringslogg</a> &nbsp;·&nbsp;
                        <a href="https://github.com/OiPenguin/hockey" target="_blank" rel="noopener">Åpen kildekode på GitHub</a></p>
                    </div>

                    <div class="kort" style="margin-top:1rem">
                        <div class="kort__tittel">Nøkkelfunksjoner</div>
                        <div class="to-kol" style="gap:1rem;margin-top:0.75rem">
                            <div>
                                <strong>Aktiviteter</strong>
                                <ul style="margin:0.4rem 0 0 1.25rem;line-height:1.9;font-size:0.9rem;color:var(--gra-700)">
                                    <li>Automatisk rekke-generering fra deltakerliste</li>
                                    <li>Import fra Spond – med deltakerliste</li>
                                    <li>Resultat for treninger og kamper</li>
                                </ul>
                            </div>
                            <div>
                                <strong>Kamper</strong>
                                <ul style="margin:0.4rem 0 0 1.25rem;line-height:1.9;font-size:0.9rem;color:var(--gra-700)">
                                    <li>Kamper med motstander og resultat</li>
                                    <li>Registrer mål, assist 1 og 2 per kamp</li>
                                    <li>Kampstatistikk per spiller</li>
                                </ul>
                            </div>
                            <div>
                                <strong>Spillere</strong>
                                <ul style="margin:0.4rem 0 0 1.25rem;line-height:1.9;font-size:0.9rem;color:var(--gra-700)">
                                    <li>Spillerdatabase med nivå og posisjon</li>
                                    <li>Foretrukne medspillere</li>
                                    <li>Import og synkronisering via Spond</li>
                                </ul>
                            </div>
                            <div>
                                <strong>Spond-integrasjon</strong>
                                <ul style="margin:0.4rem 0 0 1.25rem;line-height:1.9;font-size:0.9rem;color:var(--gra-700)">
                                    <li>Importer aktiviteter direkte fra Spond</li>
                                    <li>Del rekker som melding i Spond-hendelsen</li>
                                    <li>Synkroniser spillerliste med Spond-gruppe</li>
                                </ul>
                            </div>
                        </div>
                    </div>

                    <div class="kort" style="margin-top:1rem">
                        <div class="kort__tittel">Om tjenesten og dine data</div>
                        <p style="font-size:0.9rem;color:var(--gra-700)"><?= h(t('velkommen_banner_intro')) ?></p>
                        <div style="display:flex;flex-direction:column;gap:0.4rem;font-size:0.875rem;color:var(--gra-700);margin-top:0.75rem">
                            <div><strong><?= h(t('velkommen_hva_lagres')) ?>:</strong> <?= h(t('velkommen_hva_lagres_tekst')) ?></div>
                            <div><strong><?= h(t('velkommen_hvem_ansvarlig')) ?>:</strong> <?= h(t('velkommen_hvem_ansvarlig_tekst')) ?></div>
                            <div><strong><?= h(t('velkommen_dine_rettigheter')) ?>:</strong> <?= h(t('velkommen_dine_rettigheter_tekst')) ?></div>
                        </div>
                    </div>

                    <div class="kort" style="margin-top:1rem">
                        <div class="kort__tittel">Kom i gang raskt</div>
                        <div style="display:flex;flex-direction:column;gap:0.6rem;margin-top:0.75rem">
                            <?php
                            $steg_rask = [
                                ['Konfigurer Spond-integrasjon', 'admin/spond'],
                                ['Importer spillere fra Spond', 'admin/import'],
                                ['Sett standard sted', 'admin/steder'],
                                ['Importer første aktivitet', 'admin/spond-aktiviteter'],
                            ];
                            foreach ($steg_rask as $i => $st):
                            ?>
                            <div style="display:flex;align-items:center;gap:0.75rem">
                                <div style="width:24px;height:24px;border-radius:50%;background:var(--farge-primaer);color:#fff;font-size:0.75rem;font-weight:700;display:flex;align-items:center;justify-content:center;flex-shrink:0"><?= $i + 1 ?></div>
                                <a href="<?= url($st[1]) ?>" style="font-size:0.9rem"><?= h($st[0]) ?></a>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>

                <?php elseif ($seksjon === 'spillere'): ?>

                    <div class="kort">
                        <div class="kort__tittel">Spillerdatabase</div>
                        <p>Spillere er globale individer — samme spiller kan være med i flere lag med ulike roller og nivåer.</p>

                        <h2 style="margin:1.5rem 0 0.5rem;font-size:1rem">Nøkkeldata for god rekke-generering</h2>
                        <table class="tabell tabell--kompakt" style="margin-top:0.5rem">
                            <thead><tr><th>Felt</th><th>Beskrivelse</th><th>Viktighet</th></tr></thead>
                            <tbody>
                                <tr><td>Nivå (1–10)</td><td>Ferdighetsnivå. 5 er standard. Brukes til å balansere lag.</td><td><strong>Høy</strong></td></tr>
                                <tr><td>Posisjon 1</td><td>Foretrukket spilleposisjon. Plasseres der om mulig.</td><td><strong>Høy</strong></td></tr>
                                <tr><td>Posisjon 2–3</td><td>Alternative posisjoner brukt ved behov.</td><td>Middels</td></tr>
                                <tr><td>Foretrukket medspiller 1–2</td><td>Forsøker å plassere disse på samme lag.</td><td>Lav</td></tr>
                                <tr><td>Spillerstatus</td><td>Lag / gjest / passiv / lagledelse</td><td>Middels</td></tr>
                            </tbody>
                        </table>

                        <h2 style="margin:1.5rem 0 0.5rem;font-size:1rem">Import fra Spond</h2>
                        <p>Dra og slipp xlsx-filen fra Spond direkte på importsiden. Gruppemedlemskap avgjør status (gjest/lag).
                        Eksisterende spillere gjenbrukes ved duplikater (matcher på navn).</p>

                        <div class="knapp-rad" style="margin-top:1rem">
                            <a href="<?= url('admin/import') ?>" class="knapp knapp--primaer">Importer spillere</a>
                            <a href="<?= url('admin/spillere') ?>" class="knapp knapp--sekunder">Spillerliste</a>
                        </div>
                    </div>

                <?php elseif ($seksjon === 'treninger'): ?>

                    <div class="kort">
                        <div class="kort__tittel">Trening og rekker – steg for steg</div>
                        <div style="display:flex;flex-direction:column;gap:1rem;margin-top:0.75rem">
                            <?php
                            $steg_tr = [
                                ['Importer fra Spond', 'Gå til Spond-aktiviteter og trykk "Importer" på en kommende trening – dato, sted og deltakere hentes automatisk.', 'admin/spond-aktiviteter'],
                                ['Rediger rekker', 'Rekker genereres automatisk fra deltakerlisten. Dra spillere mellom posisjoner med mus eller finger.', 'rekker'],
                                ['Del rekker i Spond', 'Trykk "Del i Spond" fra rekke-editoren for å sende rekkelenken som melding i Spond-hendelsen.', null],
                                ['Registrer resultat', 'Etter treningen: registrer resultatet (lag A vs lag B) fra rekke-editoren.', null],
                            ];
                            foreach ($steg_tr as $i => $st):
                            ?>
                            <div style="display:flex;gap:0.75rem;padding:0.75rem;background:var(--gra-50);border-radius:6px">
                                <div style="width:28px;height:28px;border-radius:50%;background:var(--farge-primaer);color:#fff;font-size:0.85rem;font-weight:700;display:flex;align-items:center;justify-content:center;flex-shrink:0;margin-top:0.1rem"><?= $i + 1 ?></div>
                                <div style="flex:1">
                                    <strong style="display:block;margin-bottom:0.2rem"><?= h($st[0]) ?></strong>
                                    <span style="font-size:0.875rem;color:var(--gra-600)"><?= h($st[1]) ?></span>
                                    <?php if ($st[2]): ?>
                                        <br><a href="<?= url($st[2]) ?>" style="font-size:0.85rem;margin-top:0.25rem;display:inline-block"><?= h($st[0]) ?> →</a>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <div class="kort" style="margin-top:1rem">
                        <div class="kort__tittel">Rekke-regler – slik fordeles spillerne</div>
                        <ol style="margin:0.75rem 0 0 1.5rem;line-height:2;font-size:0.9rem">
                            <li><strong>Keepere separeres.</strong> Sorteres etter nivå. Beste keeper til Lag A, nest beste til Lag B. Overskytende keepere i ventesone.</li>
                            <li><strong>Slots beregnes.</strong> Standard er 20 feltspillere = 2 rekker × 5 spillere per lag. Ved over 20 spillere opprettes rekke 3, 4 osv. automatisk.</li>
                            <li><strong>Spillere sorteres etter nivå</strong> (høyest først). Likt nivå stokkes tilfeldig (ny fordeling ved regenerering).</li>
                            <li><strong>Foretrukne medspillere holdes på samme lag.</strong> Når en partner allerede er plassert, følger spilleren dit.</li>
                            <li><strong>Snake-draft</strong> fordeler resten mellom lagene. Laget med lavest nivå-sum velges neste — holder lagene jevnt balansert.</li>
                            <li><strong>Spillere plasseres på posisjon</strong> i prioritert rekkefølge: posisjon 1 → posisjon 2 → tilfeldig ledig plass.</li>
                        </ol>

                        <h2 style="margin:1.5rem 0 0.5rem;font-size:0.95rem">Spillertall og posisjonskutt</h2>
                        <p style="font-size:0.875rem;color:var(--gra-600);margin-bottom:0.5rem">Plasser fjernes bakfra — backer forsvinner først, deretter sentere, og til slutt vinger.</p>
                        <div class="tabell-wrapper">
                            <table class="tabell tabell--kompakt">
                                <thead><tr><th>Feltspillere</th><th>Rekker</th><th>Hva mangler</th></tr></thead>
                                <tbody>
                                    <tr><td>20</td><td>2</td><td>Standard (fullt)</td></tr>
                                    <tr><td>19</td><td>2</td><td>Lag A mangler én back (rekke 2)</td></tr>
                                    <tr><td>18</td><td>2</td><td>Begge lag mangler én back (rekke 2)</td></tr>
                                    <tr><td>16</td><td>2</td><td>Begge lag mangler to backer</td></tr>
                                    <tr><td>14</td><td>2</td><td>Begge lag mangler senter (rekke 2)</td></tr>
                                    <tr><td>21–30</td><td>3</td><td>Rekke 3 opprettes, kuttes tilsvarende</td></tr>
                                </tbody>
                            </table>
                        </div>

                        <h2 style="margin:1.5rem 0 0.5rem;font-size:0.95rem">Posisjoner</h2>
                        <div class="tabell-wrapper">
                            <table class="tabell tabell--kompakt">
                                <thead><tr><th>Kode</th><th>Posisjon</th><th>Per rekke</th><th>Merknad</th></tr></thead>
                                <tbody>
                                    <tr><td><strong>K</strong></td><td>Keeper</td><td>1</td><td>Plasseres utenfor rekke-strukturen</td></tr>
                                    <tr><td><strong>VB / HB</strong></td><td>Venstre back / Høyre back</td><td>1 + 1</td><td>Fjernes først ved kutt</td></tr>
                                    <tr><td><strong>VV / C / HV</strong></td><td>Venstre / Senter / Høyre ving</td><td>1 + 1 + 1</td><td>Fjernes sist ved kutt</td></tr>
                                </tbody>
                            </table>
                        </div>

                        <h2 style="margin:1.5rem 0 0.5rem;font-size:0.95rem">Spillerdata som påvirker resultatet</h2>
                        <ul style="margin:0 0 0 1.5rem;line-height:2;font-size:0.9rem">
                            <li><strong>Nivå (1–10)</strong> – Viktigste faktor. Brukes til å balansere lagene.</li>
                            <li><strong>Posisjon 1–3</strong> – Prioritert rekkefølge. Posisjon 1 brukes alltid om mulig.</li>
                            <li><strong>Foretrukket medspiller 1–2</strong> – Holdes på samme lag. Kun første par er garantert.</li>
                        </ul>
                        <p style="margin-top:0.75rem;font-size:0.875rem;color:var(--gra-600)">
                            Trykk <strong>Regenerer</strong> i rekke-editoren for et nytt forslag med annen tilfeldig fordeling.
                            Rekkene kan alltid justeres manuelt ved å dra spillere mellom posisjonene.
                        </p>
                    </div>

                <?php elseif ($seksjon === 'kamper'): ?>

                    <div class="kort">
                        <div class="kort__tittel">Kamper – slik fungerer det</div>
                        <div style="display:flex;flex-direction:column;gap:1rem;margin-top:0.75rem">
                            <?php
                            $steg_ka = [
                                ['Opprett kamp', 'Velg "Kamp" som type, fyll inn motstander og dato. Fungerer ellers som en trening.', 'rekker/ny', '?type=kamp'],
                                ['Sett opp rekker', 'Rekker til kampen genereres automatisk – samme balanserte algoritme som trening.', null, null],
                                ['Registrer mål og assist', 'Åpne "Mål"-siden for kampen. Legg til scorer, 1. og 2. assist, og eventuelt periode.', 'rekker/kamper', null],
                                ['Lagre resultat', 'Fyll inn antall mål for oss og motstander. Kampstatistikk oppdateres automatisk.', null, null],
                            ];
                            foreach ($steg_ka as $i => $st):
                            ?>
                            <div style="display:flex;gap:0.75rem;padding:0.75rem;background:var(--gra-50);border-radius:6px">
                                <div style="width:28px;height:28px;border-radius:50%;background:var(--farge-aksent);color:#fff;font-size:0.85rem;font-weight:700;display:flex;align-items:center;justify-content:center;flex-shrink:0;margin-top:0.1rem"><?= $i + 1 ?></div>
                                <div style="flex:1">
                                    <strong style="display:block;margin-bottom:0.2rem"><?= h($st[0]) ?></strong>
                                    <span style="font-size:0.875rem;color:var(--gra-600)"><?= h($st[1]) ?></span>
                                    <?php if ($st[2]): ?>
                                        <br><a href="<?= url($st[2]) . ($st[3] ?? '') ?>" style="font-size:0.85rem;margin-top:0.25rem;display:inline-block"><?= h($st[0]) ?> →</a>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <div class="kort" style="margin-top:1rem">
                        <div class="kort__tittel">Kampstatistikk</div>
                        <p style="font-size:0.9rem">Kampstatistikk samler mål, assist og antall kamper per spiller.
                        Poeng = mål + assist. Spillere uten kampdeltakelse vises ikke.</p>
                        <a href="<?= url('rekker/kampstatistikk') ?>" class="knapp knapp--sekunder" style="margin-top:0.75rem">Se kampstatistikk</a>
                    </div>

                    <div class="kort" style="margin-top:1rem">
                        <div class="kort__tittel">Kampsekretariat</div>
                        <p style="font-size:0.9rem;margin-bottom:0.75rem">Kampsekretariat gir deg live-registrering av kampklokke, mål, assist og utvisninger — enten du spiller hjemme eller borte.</p>
                        <div style="display:flex;flex-direction:column;gap:0.5rem">
                            <?php foreach ([
                                ['Åpne under kamp', 'Gå til Kampsekretariat fra menyen eller fra kampens side. Du kontrollerer kampklokken og registrerer mål, assist og utvisninger.'],
                                ['Dele med tilskuere', 'Del live-lenken (hockey/live?t=KODE) med tilskuere. Siden oppdateres automatisk og trenger ingen innlogging.'],
                                ['Stor resultavtavle', 'Åpne scoreboard-lenken (hockey/tavle?t=KODE) på en stor skjerm. Oppdateres hvert 5. sekund uten reload.'],
                                ['Kampkoden', 'En seks-tegns kode (f.eks. ABC3TY) vises i «Del kamp»-blokken. Skriv inn hockey/live?t=KODE eller hockey/tavle?t=KODE for å åpne.'],
                                ['Hjemmekamp og bortekamp', 'For bortekamper vises vi som bortelag (høyre side), og mål registrert for oss i borte-kolonnen teller i statistikken.'],
                            ] as $ks): ?>
                            <div style="display:flex;gap:0.6rem;padding:0.6rem;background:var(--gra-50);border-radius:6px">
                                <div style="flex:1">
                                    <strong style="display:block;margin-bottom:0.2rem"><?= h($ks[0]) ?></strong>
                                    <span style="font-size:0.875rem;color:var(--gra-600)"><?= h($ks[1]) ?></span>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                        <a href="<?= url('kampsekretariat') ?>" class="knapp knapp--sekunder" style="margin-top:0.75rem">Åpne Kampsekretariat</a>
                    </div>

                <?php elseif ($seksjon === 'to_operatorer'): ?>

                    <div class="kort">
                        <div class="kort__tittel">Hva fungerer med to operatører?</div>
                        <p style="font-size:0.9rem;margin-bottom:0.75rem">Kampsekretariatet støtter to operatører som jobber på samme kamp fra hvert sitt nettbrett eller mobil. Systemet synkroniserer automatisk hvert 5. sekund og sperrer duplikater innen 4 sekunder.</p>
                        <div style="display:flex;flex-direction:column;gap:0.5rem">
                            <?php foreach ([
                                ['✅ Mål og utvisninger registreres uavhengig', 'Begge kan registrere hendelser samtidig uten at de krasjer i databasen.'],
                                ['✅ Automatisk oppdatering', 'Siden oppdaterer seg selv når den andre operatøren registrerer noe. En blå "Oppdaterer"-melding øverst varsler om dette.'],
                                ['✅ Duplikatbeskyttelse', 'Hvis begge trykker nøyaktig på samme hendelse (samme lag og scorer) innen 4 sekunder, avvises det andre forsøket.'],
                                ['✅ Periodestyring er trygg', 'Periode-start og -slutt er idempotente: trykker begge samtidig, lykkes bare én.'],
                                ['⚠️ Ikke trykk "Angre mål" fra begge samtidig', 'Angre-funksjonene retter på de seneste hendelsene og kan gi uventet resultat om begge bruker dem.'],
                                ['⚠️ Avslutning av kamp', 'Kun én bør avslutte kampen. Del oppgavene slik at dette er tydelig avklart på forhånd.'],
                            ] as $r): ?>
                            <div style="display:flex;gap:0.6rem;padding:0.6rem;background:var(--gra-50);border-radius:6px">
                                <div style="flex:1">
                                    <strong style="display:block;margin-bottom:0.2rem"><?= h($r[0]) ?></strong>
                                    <span style="font-size:0.875rem;color:var(--gra-600)"><?= h($r[1]) ?></span>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <div class="kort" style="margin-top:1rem">
                        <div class="kort__tittel">Anbefalt oppgavedeling</div>
                        <p style="font-size:0.9rem;margin-bottom:0.75rem">Velg én av disse modellene og avtal den på forhånd:</p>
                        <div style="display:flex;flex-direction:column;gap:1rem">
                            <div style="padding:0.75rem;background:var(--gra-50);border-radius:6px;border-left:3px solid var(--farge-primaer)">
                                <strong style="display:block;margin-bottom:0.3rem">Modell 1 – Lag A / Lag B</strong>
                                <span style="font-size:0.875rem;color:var(--gra-600)">Operatør 1 registrerer alt for Lag A (venstre side): mål, assist, utvisninger.<br>Operatør 2 gjør det samme for Lag B (høyre side).<br>Én av dere styrer kampklokken og avslutter kamp/perioder.</span>
                            </div>
                            <div style="padding:0.75rem;background:var(--gra-50);border-radius:6px;border-left:3px solid var(--farge-aksent)">
                                <strong style="display:block;margin-bottom:0.3rem">Modell 2 – Mål / Utvisninger</strong>
                                <span style="font-size:0.875rem;color:var(--gra-600)">Operatør 1 registrerer alle mål og assists for begge lag.<br>Operatør 2 registrerer alle utvisninger for begge lag + styrer kampklokken.</span>
                            </div>
                        </div>
                    </div>

                    <div class="kort" style="margin-top:1rem">
                        <div class="kort__tittel">Praktisk oppsett – gjør dette før kampen</div>
                        <div style="display:flex;flex-direction:column;gap:0.75rem;margin-top:0.75rem">
                            <?php foreach ([
                                ['1', 'Åpne kampsekretariatet', 'Den ene operatøren åpner kampen i Kampsekretariat og kopierer lenken fra adressefeltet (inkl. kamp_id=...).'],
                                ['2', 'Del lenken', 'Send lenken til den andre operatøren — f.eks. via Spond-chat eller SMS. Begge logger inn med sin admin-bruker.'],
                                ['3', 'Avtal oppgavedeling', 'Bestem hvem som håndterer hva og hvem som avslutter kampen. Skriv det gjerne i Spond-chatten så det er synlig under kampen.'],
                                ['4', 'Skru på "Behold skjermen på"', 'Bruk vippebryteren i Del kamp-blokken for å hindre at skjermen slukker under kamp.'],
                            ] as $i => $st): ?>
                            <div style="display:flex;gap:0.75rem;padding:0.75rem;background:var(--gra-50);border-radius:6px">
                                <div style="width:28px;height:28px;border-radius:50%;background:var(--farge-aksent);color:#fff;font-size:0.85rem;font-weight:700;display:flex;align-items:center;justify-content:center;flex-shrink:0;margin-top:0.1rem"><?= h($st[0]) ?></div>
                                <div style="flex:1">
                                    <strong style="display:block;margin-bottom:0.2rem"><?= h($st[1]) ?></strong>
                                    <span style="font-size:0.875rem;color:var(--gra-600)"><?= h($st[2]) ?></span>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <div class="kort" style="margin-top:1rem">
                        <div class="kort__tittel">Feilsituasjoner og korreksjoner</div>
                        <div style="display:flex;flex-direction:column;gap:0.5rem;margin-top:0.5rem">
                            <?php foreach ([
                                ['"Mulig duplikat" vises', 'Systemet blokkerte fordi samme hendelse ble sendt to ganger innen 4 sekunder. Sjekk listen — hendelsen er trolig allerede registrert. Prøv igjen om 5 sekunder om det faktisk var en ny hendelse.'],
                                ['Feil mål ble registrert', 'Bruk ✎-knappen i Kamphendelser-lista for å redigere scorer/assist. Bruk ✕ for å slette.'],
                                ['Siden oppdaterer seg midt i utfylling', 'En blå melding øverst varsler om ny aktivitet. Pågående modal venter til du lukker den — data du allerede har fylt inn, sendes som normalt.'],
                                ['Dobbeltregistrering kom gjennom', 'Bruk ✕ på det overflødige målet eller utvisningen i Kamphendelser-lista.'],
                            ] as $r): ?>
                            <div style="display:flex;gap:0.6rem;padding:0.6rem;background:var(--gra-50);border-radius:6px">
                                <div style="flex:1">
                                    <strong style="display:block;margin-bottom:0.2rem"><?= h($r[0]) ?></strong>
                                    <span style="font-size:0.875rem;color:var(--gra-600)"><?= h($r[1]) ?></span>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <a href="<?= url('kampsekretariat') ?>" class="knapp knapp--sekunder" style="margin-top:1rem">Åpne Kampsekretariat</a>

                <?php elseif ($seksjon === 'innstilling'): ?>

                    <div class="kort">
                        <div class="kort__tittel">Innstillinger</div>
                        <?php if (har_rolle(3)): ?>
                        <table class="tabell tabell--kompakt" style="margin-top:0.75rem">
                            <thead><tr><th>Innstilling</th><th>Beskrivelse</th><th></th></tr></thead>
                            <tbody>
                                <tr><td>Sitenavn</td><td>Vises i toppmeny og tittel</td><td><a href="<?= url('admin/innstillinger') ?>">Rediger</a></td></tr>
                                <tr><td>Farger</td><td>Primær-, aksent- og bakgrunnsfarge</td><td><a href="<?= url('admin/innstillinger') ?>">Rediger</a></td></tr>
                                <tr><td>Lagnavn (A/B)</td><td>Hva Lag A og Lag B kalles i rekker</td><td><a href="<?= url('admin/innstillinger') ?>">Rediger</a></td></tr>
                                <tr><td>Standard sted</td><td>Forhåndsvalgt ved ny trening/kamp</td><td><a href="<?= url('admin/steder') ?>">Steder</a></td></tr>
                                <tr><td>Moduler</td><td>Aktiver/deaktiver rekke-modulen</td><td><a href="<?= url('admin/moduler') ?>">Moduler</a></td></tr>
                                <tr><td>Adminbrukere</td><td>Legg til / fjern admin-logins</td><td><a href="<?= url('admin/brukere') ?>">Brukere</a></td></tr>
                                <tr><td>Lag</td><td>Administrer lag (superadmin)</td><td><a href="<?= url('admin/lag') ?>">Lag</a></td></tr>
                            </tbody>
                        </table>
                        <?php else: ?>
                        <p style="color:var(--gra-500);font-size:0.9rem">Innstillinger krever superadmin-tilgang.</p>
                        <?php endif; ?>
                    </div>

                <?php elseif ($seksjon === 'spond'): ?>

                    <div class="kort">
                        <div class="kort__tittel">Hva er Spond-integrasjonen?</div>
                        <p>Hockey-appen kobles til Spond via et uoffisielt API. Passordet lagres kryptert og deles ikke med andre admins.</p>
                    </div>

                    <div class="kort" style="margin-top:1rem">
                        <div class="kort__tittel">Hva kan du gjøre via Spond?</div>
                        <ul style="margin:0.5rem 0 0 1.5rem;line-height:2;font-size:0.9rem;color:var(--gra-700)">
                            <li><strong>Importer aktiviteter</strong> – hent kommende treninger og kamper fra Spond som aktiviteter i appen, med deltakerliste automatisk hentet</li>
                            <li><strong>Synkroniser deltakere</strong> – oppdater hvem som er påmeldt en allerede importert trening</li>
                            <li><strong>Del rekker</strong> – send en lenke til dagens rekker som melding i Spond-hendelsen (fra rekke-editoren)</li>
                            <li><strong>Synkroniser spillere</strong> – sammenlign gruppemedlemmer i Spond med spillerlisten, godkjenn nye/fjernede</li>
                            <li><strong>Importer spillere</strong> – hent inn alle gruppemedlemmer fra Spond som nye spillere</li>
                        </ul>
                    </div>

                    <div class="kort" style="margin-top:1rem">
                        <div class="kort__tittel">Kom i gang med Spond</div>
                        <div style="display:flex;flex-direction:column;gap:0.6rem;margin-top:0.75rem">
                            <?php foreach ([
                                ['Fyll inn Spond-konto (e-post og passord)', 'admin/spond'],
                                ['Test tilkoblingen og finn gruppe-ID', 'admin/spond'],
                                ['Sett opp undergruppe-mapping (gjest, passiv osv.)', 'admin/spond'],
                                ['Importer aktiviteter fra Spond', 'admin/spond-aktiviteter'],
                            ] as $i => $st): ?>
                            <div style="display:flex;align-items:center;gap:0.75rem">
                                <div style="width:24px;height:24px;border-radius:50%;background:var(--farge-primaer);color:#fff;font-size:0.75rem;font-weight:700;display:flex;align-items:center;justify-content:center;flex-shrink:0"><?= $i + 1 ?></div>
                                <a href="<?= url($st[1]) ?>" style="font-size:0.9rem"><?= h($st[0]) ?></a>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <div class="kort" style="margin-top:1rem">
                        <div class="kort__tittel">Automatisk synkronisering</div>
                        <p style="font-size:0.9rem;margin-bottom:0.75rem">Appen synkroniserer automatisk med Spond via planlagte jobber satt opp av superadmin:</p>
                        <table class="tabell tabell--kompakt">
                            <thead><tr><th>Tidspunkt</th><th>Hva skjer</th></tr></thead>
                            <tbody>
                                <tr>
                                    <td style="white-space:nowrap">Daglig kl. 07:00</td>
                                    <td>Nye Spond-aktiviteter (neste 30 dager) importeres automatisk med deltakerliste</td>
                                </tr>
                                <tr>
                                    <td style="white-space:nowrap">Hvert 15. min kl. 18–22</td>
                                    <td>Deltakerlister for kommende treninger (neste 7 dager) synkroniseres — fanger opp av- og påmeldinger</td>
                                </tr>
                                <tr>
                                    <td style="white-space:nowrap">Hvert 15. min</td>
                                    <td>Rekker genereres automatisk for treninger som starter innen 1 time (og ikke allerede har rekker)</td>
                                </tr>
                            </tbody>
                        </table>
                        <p style="font-size:0.9rem;margin-top:0.75rem">Du kan også trigge manuelt: gå til <a href="<?= url('admin/spond-aktiviteter') ?>">Spond-aktiviteter</a> og trykk «Synkroniser» på den aktuelle treningen.</p>
                    </div>

                    <div class="kort" style="margin-top:1rem">
                        <div class="kort__tittel">Viktig å vite</div>
                        <ul style="margin:0.5rem 0 0 1.5rem;line-height:2;font-size:0.9rem;color:var(--gra-700)">
                            <li>Spond har ikke et offisielt API – integrasjonen kan slutte å virke uten varsel ved Spond-oppdateringer</li>
                            <li>Kun kommende aktiviteter (fra i dag) kan importeres og synkroniseres</li>
                            <li>Kun påmeldte (akseptert) importeres som deltakere</li>
                        </ul>
                    </div>

                <?php elseif ($seksjon === 'systeminfo'): ?>

                    <?php
                    $db_versjon = (int)innstilling('db_versjon', '0');
                    $rot = __DIR__ . '/../../';

                    // Sist endret PHP-fil
                    $sist_endret_tid = 0;
                    $sist_endret_fil = '';
                    // PHP-filer og kodelinjer
                    $php_filer   = 0;
                    $kodelinjer  = 0;
                    try {
                        $iter = new RecursiveIteratorIterator(
                            new RecursiveDirectoryIterator($rot, RecursiveDirectoryIterator::SKIP_DOTS)
                        );
                        foreach ($iter as $fil) {
                            if (!$fil->isFile() || $fil->getExtension() !== 'php') continue;
                            $sti = $fil->getPathname();
                            if (str_contains($sti, '/.git/') || str_contains($sti, '/data/')) continue;
                            $php_filer++;
                            $kodelinjer += substr_count(@file_get_contents($sti) ?: '', "\n") + 1;
                            if ($fil->getMTime() > $sist_endret_tid) {
                                $sist_endret_tid = $fil->getMTime();
                                $sist_endret_fil = str_replace(realpath($rot), '', realpath($sti));
                            }
                        }
                    } catch (Exception $_e) {}

                    // Data-katalog størrelse
                    $data_mb = 0;
                    $data_sti = $rot . 'data/';
                    if (is_dir($data_sti)) {
                        try {
                            $di = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($data_sti, RecursiveDirectoryIterator::SKIP_DOTS));
                            $data_bytes = 0;
                            foreach ($di as $f) if ($f->isFile()) $data_bytes += $f->getSize();
                            $data_mb = round($data_bytes / 1048576, 2);
                        } catch (Exception $_e) {}
                    }

                    // Antall rader per tabell
                    $tabeller = ['spillere', 'lag_spillere', 'treninger', 'deltakelse', 'rekker', 'steder',
                                 'innstillinger', 'brukere', 'lag', 'kamp_mal', 'treningsresultat',
                                 'kampsekretariat_kamper', 'kampsekretariat_maal', 'sidevisninger'];
                    $tabell_rader = [];
                    foreach ($tabeller as $t) {
                        try {
                            $tabell_rader[$t] = (int)db()->query("SELECT COUNT(*) FROM $t")->fetchColumn();
                        } catch (Exception $e) {
                            $tabell_rader[$t] = null;
                        }
                    }
                    ?>

                    <div class="kort">
                        <div class="kort__tittel">Systeminformasjon</div>
                        <table class="tabell tabell--kompakt" style="margin-top:0.75rem">
                            <tbody>
                                <tr><td style="color:var(--gra-500)">App-versjon</td><td><strong style="color:var(--farge-primaer)"><?= h(APP_VERSION) ?></strong></td></tr>
                                <tr><td style="color:var(--gra-500)">DB-versjon</td><td><strong><?= $db_versjon ?></strong> <?= $db_versjon >= 120 ? '<span class="merke merke--ok">Oppdatert</span>' : '<span class="merke merke--adv">Trenger migrering</span>' ?></td></tr>
                                <?php if ($sist_endret_tid): ?>
                                <tr><td style="color:var(--gra-500)">Sist endret</td><td><?= date('d.m.Y H:i', $sist_endret_tid) ?> <span style="font-size:0.8rem;color:var(--gra-500)">(<?= h(ltrim($sist_endret_fil, '/')) ?>)</span></td></tr>
                                <?php endif; ?>
                                <?php if ($php_filer): ?>
                                <tr><td style="color:var(--gra-500)">PHP-filer</td><td><?= number_format($php_filer, 0, ',', "\u{202F}") ?></td></tr>
                                <tr><td style="color:var(--gra-500)">Kodelinjer (PHP)</td><td><?= number_format($kodelinjer, 0, ',', "\u{202F}") ?></td></tr>
                                <?php endif; ?>
                                <tr><td style="color:var(--gra-500)">PHP-versjon</td><td><?= h(phpversion()) ?></td></tr>
                                <tr><td style="color:var(--gra-500)">SQLite-versjon</td><td><?= h(SQLite3::version()['versionString']) ?></td></tr>
                                <tr><td style="color:var(--gra-500)">Servertid</td><td><?= date('d.m.Y H:i:s') ?></td></tr>
                                <?php if ($data_mb > 0): ?>
                                <tr><td style="color:var(--gra-500)">Datakatalog</td><td><?= $data_mb ?> MB <span style="font-size:0.8rem;color:var(--gra-500)">(data/)</span></td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>

                    <div class="kort" style="margin-top:1rem">
                        <div class="kort__tittel">Databasetabeller</div>
                        <table class="tabell tabell--kompakt" style="margin-top:0.75rem">
                            <thead><tr><th>Tabell</th><th style="text-align:right">Rader</th></tr></thead>
                            <tbody>
                                <?php foreach ($tabell_rader as $navn => $ant): ?>
                                <?php if ($ant === null) continue; ?>
                                <tr><td><?= h($navn) ?></td><td style="text-align:right"><?= number_format($ant, 0, ',', "\u{202F}") ?></td></tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <?php if (har_rolle(3)): ?>
                    <div class="kort" style="margin-top:1rem">
                        <div class="kort__tittel">Administrasjonshandlinger</div>
                        <div class="knapp-rad" style="margin-top:0.5rem">
                            <a href="<?= url('admin/migrering') ?>" class="knapp knapp--sekunder">Migrering</a>
                            <a href="<?= url('admin/moduler') ?>" class="knapp knapp--sekunder">Moduler</a>
                        </div>
                    </div>
                    <?php endif; ?>

                <?php elseif ($seksjon === 'oversettelse'): ?>

                    <div class="kort">
                        <div class="kort__tittel">Slik fungerer oversettelsessystemet</div>
                        <p>Alle tekster i appen hentes via funksjonen <code>t('nøkkel')</code>. Tekstene er definert i to språkfiler:</p>
                        <table class="tabell tabell--kompakt" style="margin-top:0.75rem">
                            <thead><tr><th>Fil</th><th>Språk</th><th>Rolle</th></tr></thead>
                            <tbody>
                                <tr><td><code>lang/nb.php</code></td><td>Norsk bokmål</td><td>Kilde – alltid komplett</td></tr>
                                <tr><td><code>lang/en.php</code></td><td>Engelsk</td><td>Oversettelse – alle nøkler skal finnes</td></tr>
                            </tbody>
                        </table>
                        <p style="margin-top:0.75rem;font-size:0.9rem">Hvert språk er en PHP-fil som returnerer et nøkkel/verdi-array.
                        Brukere velger språk fra <a href="<?= url('min-profil') ?>">Min profil</a>. Admin kan sette standardspråk for laget i Innstillinger.</p>
                    </div>

                    <div class="kort" style="margin-top:1rem">
                        <div class="kort__tittel">Nøkkelformat og parametere</div>
                        <p style="font-size:0.9rem">Nøkler er <code>snake_case</code>. Parametre skrives som <code>{nøkkelnavn}</code> i strengen:</p>
                        <pre style="background:var(--gra-50);border:1px solid var(--gra-200);border-radius:6px;padding:0.75rem;font-size:0.82rem;margin-top:0.75rem;overflow-x:auto">'lagre'               =&gt; 'Lagre',
'spiller_ikke_funnet' =&gt; 'Spilleren ble ikke funnet',
'kampstat_basert_paa' =&gt; 'Basert på {ant} avsluttede kamper',</pre>
                        <p style="font-size:0.9rem;margin-top:0.75rem">Kallet <code>t('kampstat_basert_paa', ['ant' =&gt; 5])</code> gir: <em>«Basert på 5 avsluttede kamper»</em></p>
                        <p style="font-size:0.9rem;margin-top:0.5rem"><strong>Viktig:</strong> Endre kun verdiene – aldri nøklene. Alle nøkler fra <code>nb.php</code> må finnes i oversettelsen. Mangler en nøkkel, faller appen tilbake til norsk for den strengen.</p>
                    </div>

                    <div class="kort" style="margin-top:1rem">
                        <div class="kort__tittel">Legge til et nytt språk – steg for steg</div>
                        <div style="display:flex;flex-direction:column;gap:1rem;margin-top:0.75rem">
                            <?php foreach ([
                                ['Fork repoet på GitHub', 'Gå til github.com/OiPenguin/hockey og klikk «Fork».', null],
                                ['Kopier en eksisterende språkfil', 'Kopier <code>lang/en.php</code> til <code>lang/XX.php</code> der XX er ISO 639-1-koden (f.eks. <code>sv</code> for svensk).', null],
                                ['Oversett alle strenger', 'Endre kun tekstene (høyresiden av =&gt;). Ikke endre nøklene (venstresiden), ikke fjern PHP-strukturen.', null],
                                ['Legg til språket i koden', 'Legg til XX i <code>aktiv_spraak()</code> i <code>includes/funksjoner.php</code> og i dropdown-listen i <code>views/min-profil.php</code>.', null],
                                ['Test syntaksen', 'Kjør <code>php -l lang/XX.php</code> i terminalen. Kontroller også at alle nøkler fra nb.php er med.', null],
                                ['Send inn pull request', 'Push til din fork og åpne en pull request mot <code>main</code> på GitHub.', null],
                            ] as $i => $st): ?>
                            <div style="display:flex;gap:0.75rem;padding:0.75rem;background:var(--gra-50);border-radius:6px">
                                <div style="width:28px;height:28px;border-radius:50%;background:var(--farge-primaer);color:#fff;font-size:0.85rem;font-weight:700;display:flex;align-items:center;justify-content:center;flex-shrink:0;margin-top:0.1rem"><?= $i + 1 ?></div>
                                <div style="flex:1">
                                    <strong style="display:block;margin-bottom:0.2rem"><?= h($st[0]) ?></strong>
                                    <span style="font-size:0.875rem;color:var(--gra-600)"><?= $st[1] ?></span>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                        <div style="margin-top:1rem">
                            <a href="https://github.com/OiPenguin/hockey" target="_blank" rel="noopener" class="knapp knapp--sekunder">Se repoet på GitHub</a>
                        </div>
                    </div>

                    <div class="kort" style="margin-top:1rem">
                        <div class="kort__tittel">Last ned språkfiler</div>
                        <p style="font-size:0.9rem">Bruk disse som utgangspunkt for en ny oversettelse:</p>
                        <div class="knapp-rad" style="margin-top:0.75rem">
                            <a href="https://raw.githubusercontent.com/OiPenguin/hockey/main/lang/nb.php" target="_blank" rel="noopener" class="knapp knapp--sekunder">nb.php (norsk)</a>
                            <a href="https://raw.githubusercontent.com/OiPenguin/hockey/main/lang/en.php" target="_blank" rel="noopener" class="knapp knapp--sekunder">en.php (engelsk)</a>
                        </div>
                        <p style="font-size:0.85rem;color:var(--gra-500);margin-top:0.75rem">På Ubuntu: åpne filene i <strong>Gedit</strong>, <strong>VS Code</strong> eller en hvilken som helst teksteditor. Lagre med UTF-8-koding.</p>
                    </div>

                <?php elseif ($seksjon === 'endringslogg'): ?>

                    <?php
                    // Hent og vis endringsloggen inline (uten header/footer)
                    // changelog.php er en selvstendig side – vi inkluderer bare innholdet
                    $changelog_data = [
                        ['v1.9.1', '26.12.2026', [
                            'Kampsekretariat: korte delingslenker — hockey/live?t=KODE og hockey/tavle?t=KODE',
                            'Kampsekretariat: alle utvisninger vises hele kampen (ikke skjult etter periode eller utløp)',
                            'Kampsekretariat: mål-logg to-kolonners layout — hjemme til venstre, borte til høyre',
                            'Kampsekretariat: bortekamp-støtte — spillerliste og statistikk teller nå riktig',
                            'Hjelp og om: Kampsekretariat-dokumentasjon lagt til',
                        ]],
                        ['v1.9.0', '25.12.2026', [
                            'Statistikk/Oppmøte: fikset feil der spillere i andre lag ble telt i deltakelsen',
                            'Hjelp og om: rekke-regler (algoritme, posisjoner, spillertall) tilgjengelig for alle innloggede brukere',
                            'Hjelp og om: tilgjengelig for alle innloggede (også rolle 1)',
                            'Rekke-regler: siden er nå begrenset til superadmin',
                            'Vis rekker: «Sjekk inn»-knapp vist direkte i knapp-raden',
                            'Admin-oversikt: Hurtiglenker-blokken er fjernet',
                        ]],
                        ['v1.8.9', '25.12.2026', [
                            'Statistikk/Kamp: bruker nå kampsekretariat-data (ekskl. demo-kamper). Utvisninger per spiller vises.',
                            'Kampsekretariat/Statistikk: siden er slått sammen med Statistikk/Kamp – gammel URL videresendes',
                            'Program: alle brukersynlige strenger oversatt (støtter norsk og engelsk)',
                            'Program: «Sekr.»-knapp vises nå kun for treninger (ikke kamper) siden kamper bruker KS som primær flyt',
                        ]],
                        ['v1.8.8', '25.12.2026', [
                            'Program: klikk på deltakertallet for å se hvem som er påmeldt, uten å starte rekke-oppsett',
                            'Statistikk: fremtidige aktiviteter telles ikke lenger i statistikk-nevneren',
                        ]],
                        ['v1.8.7', '25.12.2026', [
                            'Kampsekretariat: utvisningsgrunn — valgfri tekstbeskrivelse (crosscheck, holding, ...) lagres med utvisningen',
                            'Kampsekretariat: aktive utvisninger vises på resultavtavlen (scoreboard) med spillernavn, tid og grunn',
                            'Admin-meny: rekke-algoritme-test fjernet (tilgjengelig via URL ved behov)',
                        ]],
                        ['v1.8.6', '25.12.2026', [
                            'Kampsekretariat: internkamp bruker nå lagnavn fra Innstillinger (Lag A/Lag B) som fallback',
                            'Kampsekretariat: spørsmål om å fjerne utvisning etter at mål er scoret mot lag med aktiv utvisning',
                            'Kampsekretariat: rediger utvisning (spiller, varighet, tidspunkt) fra utvisningslogg',
                            'Innstillinger, Logo og Moduler: viser hvilket lag som redigeres + lag-velger for superadmin',
                            'Backup: backuplisten øverst, cron-oppsett nederst; oppbevarer 7 daglige + 7 ukentlige (maks 14, dekker 8 uker)',
                            'Aktivitetsliste og kamperliste: «Kommende»/«Tidligere» er nå oversettbare',
                            'Meny: «Sett passive» fjernet fra meny — funksjonen er tilgjengelig fra Spillerliste',
                        ]],
                        ['v1.8.5', '25.12.2026', [
                            'Velkomstbanner med vilkår og personverninformasjon vises ved første innlogging for nye brukere og admins',
                            'Spond-integrasjon kan deaktiveres som modul (Admin → Moduler)',
                            'Oversettelsesguide tilgjengelig i Hjelp og om → Oversettelse',
                            'README på GitHub oppdatert til å reflektere nåværende funksjonalitet (v1.8.4+)',
                        ]],
                        ['v1.8.4', '25.12.2026', [
                            'Internasjonalisering: alle gjenværende views konvertert til å bruke t() — appen er nå fullt oversettbar',
                            'Kampstatistikk vises nå fra kampsekretariat-oversikten',
                            'Treningsarkiv: paginering, åpne-knapp og sortering på dato',
                        ]],
                        ['v1.7.5', '24.12.2026', [
                            'Databasebackup: opprett, last ned og slett backuper fra admin-panelet',
                            'Automatisk backup via cron-URL (gjenbruker eksisterende cron-token)',
                        ]],
                        ['v1.7.4', '24.12.2026', [
                            'TOTP tofaktorautentisering (valgfri) for superadmin: QR-kode, backup-koder, aktiver/deaktiver fra Min profil',
                            'Kampsekretariat: demokamp-merking, nullstill-funksjon, åpne for redigering etter avsluttet kamp, slett-knapp',
                            'Min profil: komprimert layout, TOTP-seksjon for superadmin',
                            'Spond-import: adresse fra Spond lagres på stedet automatisk',
                        ]],
                        ['v1.7.3', '24.12.2026', [
                            'Kampsekretariat: rettet JS-feil som sperre alle knapper (h() rundt json_encode inne i script-blokk)',
                            'Program (tidl. Treningsliste): menylenke og sideoverskrift oppdatert — viser både treninger og kamper',
                            'Menystruktur: seksjonsoverskrift «Program», Spond-aktiviteter fjernet fra meny (tilgjengelig fra Spond-integrasjon)',
                            'Min profil: enkelt-kolonne-layout, ryddigere passordskjema, språk flyttet til bunnen',
                            'Bruksstatistikk: statistikkort i responsivt rutenett, enkeltkolonne-layout for tabeller',
                            'Systeminfo: sist endret fil, PHP-filer, kodelinjer, datakatalogstørrelse',
                            'Bredere sidelayout: maks-bredde økt til 1500px',
                            'Sikkerhet: innebygd forsinkelse og forsøksbegrensning på passordinnlogging og engangskode',
                        ]],
                        ['v1.7.0', '23.12.2026', [
                            'Draktnummer: valgfritt felt per spiller per lag, synlig for alle',
                            'Menyforenkling: Spond i System, Superadmin som egen seksjon',
                            'Språkvalg: norsk / English per bruker (Min side)',
                            'Kampsekretariat: ny modul for live kampregistrering med tidtaker, mål og assistpoeng',
                        ]],
                        ['v1.6.3', '22.12.2026', [
                            'Rekker: «Del lenke»-knapp fungerer igjen (HTML-escaping av URL fikset)',
                            'Spond-aktiviteter: «Skjul avlyste»-knapp og smalere aksjonskolonne',
                            'Spillerliste: sortering på Posisjon og Status',
                            'Auto-passiv: fremmøte-grense velges (0/≤1/≤2), faktisk fremmøte vises per rad',
                        ]],
                        ['v1.6.2', '22.12.2026', [
                            'Rekker-cron synkroniserer nå Spond-deltakerlister for de aktuelle treningene før rekker genereres — rekker baseres alltid på fersk påmeldingsstatus',
                        ]],
                        ['v1.6.1', '22.12.2026', [
                            'Spond-cron: synkroniserer deltakerlister for kommende treninger (neste 7 dager) automatisk — fanger opp av- og påmeldinger mellom 18 og 22',
                            'Hjelp: ny seksjon om automatisk synkroniseringsplan og manuell trigger',
                        ]],
                        ['v1.6.0', '22.12.2026', [
                            'Global cron: én URL dekker alle lag automatisk — superadmin setter opp én gang, nye lag inkluderes uten ny konfigurasjon',
                            'Superadmin-ruting: /hockey/admin/migrering fungerer uten lag-slug i URL',
                            'Spond-aktiviteter: stedkolonne avkortes med ellipsis slik at tabellen ikke sprenger layouten',
                        ]],
                        ['v1.5.1', '21.12.2026', [
                            'Bruksstatistikk vises i adminmenyen',
                            'Lars Arnesen Termonukleære Industrier-kredit lagt til i footer',
                        ]],
                        ['v1.5.0', '20.12.2026', [
                            'Lærende rekke-system: algoritmen roterer automatisk spillere mellom lagene basert på historikk fra tidligere treninger',
                            'Spond auto-import og rekke-cron: endepunkter for automatisk import og generering',
                            'Innstillinger: cron-token med kopierbare URL-er',
                        ]],
                        ['v1.4.4', '20.12.2026', [
                            'Hjelp: seksjonstittel alltid synlig i den faste navigasjonsmenyen når man scroller',
                        ]],
                        ['v1.4.3', '20.12.2026', [
                            'Rekke-algoritme: beste keeper veksler mellom Lag A og Lag B basert på seed — eliminerer systematisk Lag A-bias',
                            'Rekke-algoritme test: viser keepernivå per lag og signed nivådifferanse',
                        ]],
                        ['v1.4.2', '20.12.2026', [
                            'Rekker: viser lagnavn fra da rekken ble generert, ikke alltid gjeldende innstillinger',
                            'Superadmin: testside for rekke-algoritmen (50 iterasjoner, balanse- og medspillermål)',
                        ]],
                        ['v1.4.1', '20.12.2026', [
                            'Adminbrukere: tilgjengelig for alle admins. Lag-admin ser kun eget lag',
                            'Spond-meny: samlet under Spond-integrasjon',
                            'Min profil: passord-manager-ikoner skjules på passordfeltet',
                        ]],
                        ['v1.4.0', '20.12.2026', [
                            'Aktivitetslisten slår nå sammen treninger og kamper i én oversikt med typebadge',
                            'Statistikk: spillere med 0 deltakelse vises ikke i oppmøtelister og grafer',
                            'Statistikk: grafer fyller tilgjengelig bredde uten sideveis scrolling',
                            'Statistikk: fanefelt skjuler pilknapper for scrollbar',
                            'Spond-aktiviteter: viser kun stedsnavn (første linje), med lenke til Google Maps',
                            'Menyen: Kampliste fjernet, Treningsliste omdøpt til Aktiviteter, Treningssteder omdøpt til Steder',
                            'Spond-rekker-deling: rekkelenke kan sendes som melding i Spond-hendelsen',
                        ]],
                        ['v1.3.9', '19.12.2026', ['Bugfix: Spond-del viste CSRF-feil ved GET-forespørsel']],
                        ['v1.3.8', '19.12.2026', [
                            'Spond: rekker kan deles som melding i Spond-hendelsen (migrering 1.5.2)',
                            'Kampstatistikk: videresender til felles statistikkside',
                            'Mobil: vis-rekker bruker full bredde, ikke to kolonner',
                        ]],
                        ['v1.3.7', '19.12.2026', ['Statistikk: samlet fane for oppmøte og kampstats (grafvisning, filtrering per sesong)']],
                        ['v1.3.6', '19.12.2026', ['Kamper: registrer mål og assist per spiller (kamp_mal-tabell, migrering 1.5.1)']],
                        ['v1.3.5', '19.12.2026', ['Spond-aktiviteter: tidligere aktiviteter vises som historikk uten import-mulighet']],
                        ['v1.3.4', '18.12.2026', ['Sikkerhet: fjernet et gammelt installasjonsskript som var åpent uten innlogging']],
                        ['v1.3.3', '18.12.2026', ['Fjernet gammelt skript som tømte OPcache ved hver sidevisning']],
                        ['v1.3.2', '18.12.2026', [
                            'Ingen store bokstaver i grensesnittet. Overskrifter har i stedet farget strek til venstre',
                            'Posisjon på sjekkinn-kortene vises som merkelapp',
                            'Mål og assist: kampinfo som etikett over stor verdi',
                        ]],
                        ['v1.3.1', '18.12.2026', ['Mobil 360px-layout, PC-stilark for alle bredder uten hull, skuffemeny-forbedringer']],
                        ['v1.3.0', '18.12.2026', [
                            'Mobil: hamburgermeny som skuff, tabeller som kort',
                            'Egne stilark for PC og mobil',
                            'Spond-aktiviteter: historiske aktiviteter uten import',
                        ]],
                        ['v1.2.4', '17.12.2026', ['Resultat fra spond-aktiviteter-siden. Spond-synkronisering av deltakere etter import']],
                        ['v1.2.0–v1.2.3', '17.12.2026', ['Resultat for treninger og kamper, offentlig delingslenke, rekke-editor forbedringer']],
                    ];
                    ?>
                    <?php foreach ($changelog_data as [$ver, $dato, $endringer]): ?>
                    <div class="kort" style="margin-bottom:1rem">
                        <div class="kort__tittel"><?= h($ver) ?> <span style="font-weight:400;color:var(--gra-500);font-size:0.85rem"><?= h($dato) ?></span></div>
                        <ul style="margin:0.4rem 0 0 1.5rem;line-height:1.9;font-size:0.9rem;color:var(--gra-700)">
                            <?php foreach ($endringer as $e): ?><li><?= h($e) ?></li><?php endforeach; ?>
                        </ul>
                    </div>
                    <?php endforeach; ?>

                <?php endif; ?>

                </div>
            </div>
        </div>
    </div>
</div>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
