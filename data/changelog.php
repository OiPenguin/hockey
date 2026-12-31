<?php
declare(strict_types=1);
krev_rolle(2);

$sidetittel = 'Endringslogg';
require __DIR__ . '/../includes/header.php';
?>
<div class="side-innhold">
    <h1 class="sidetopp__tittel">Endringslogg</h1>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.9.60 (31.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Varsler: admin og superadmin kan nå slå av/på e-postvarsler ved ny brukerregistrering fra «Min profil» (superadmin: separat per lag)</li>
            <li>Dashboard-kort: «Treninger» og «Kamper» viser nå kun gjennomførte aktiviteter (ikke fremtidige)</li>
            <li>Forside: «Siste aktivitet» viser nå kun gjennomførte aktiviteter</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.9.59 (31.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Registreringsvarsler: superadmin (lag_id=NULL) ble ikke inkludert i e-postvarsler ved ny brukerregistrering — nå fikset</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.9.58 (31.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Navigasjon: «Treninger» og «Statistikk» vises nå i toppmeny på PC for rolle-1-brukere (var tidligere kun tilgjengelig via hamburgermeny på mobil)</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.9.57 (31.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Statistikk og auto-passiv: fremtidige kamper og treninger teller ikke lenger med i oppmøtestatistikk</li>
            <li>Duplikatsjekk: antall treninger viser nå kun gjennomførte aktiviteter</li>
            <li>DB: navn og draktnummer rettet for Hans Magnus Lindgren (#24) og Hans-Kristian Kjos Sørensen (#9); duplikate spilleroppføringer slettet</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.9.56 (31.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Dra og slipp: rettet feil som hindret dra/slipp på kamprekker-siden</li>
            <li>Duplikatsjekk: slett duplikat permanent (i stedet for å deaktivere) — kaskadesletter deltakelseshistorikk og bildefil</li>
            <li>Duplikatsjekk: viser nå visningsnavn, nivå, antall treninger og tilknyttet brukerkonto for å gjøre valget enklere</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.9.55 (31.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Profilbilde: beskjær-dialog etter bildevelger — dra og zoom for å posisjonere</li>
            <li>Profilbilde: vises og kan lastes opp fra Min profil (for spillere med koblet brukerkonto)</li>
            <li>Rekkeoppsett: draktnummer (#N) vises i spillerbrikker der det er registrert</li>
            <li>Duplikatsjekk: ny side under Admin → Spillere for å finne mulig dobbelregistrerte spillere</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.9.54 (31.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Profilbilde for spillere: last opp, bytt og slett bilde fra spillerprofilen</li>
            <li>Avatarer vises i spillerlisten, på rekkeoppsett og vis-rekker (med lightbox ved klikk)</li>
            <li>Kampsekretariat: slett kamp krever nå å skrive SLETT i bekreftelsesboks (demo-kamper beholder enkel bekreftelse)</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.9.53 (31.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Kampsekretariat: optimalisert for to samtidige operatører — automatisk synkronisering hvert 5. sekund</li>
            <li>Kampsekretariat: duplikatbeskyttelse hindrer dobbeltregistrering av mål og utvisninger innen 4 sekunder</li>
            <li>Kampsekretariat: synkroniseringsindikator og varselsbanner ved endringer fra annen operatør</li>
            <li>Hjelpeseksjon: ny seksjon «To operatører i kamp» med veiledning for oppdelt arbeidsfordeling</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.9.52 (30.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Statistikk: rettet variabelkollisjonstfeil i fanemenyen som potensielt påvirket 🔒-visning</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.9.51 (29.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Personvern: admin kan skjule en spiller fra all statistikk med ett klikk på spillerprofilen</li>
            <li>Statistikk: skjulte spillere er usynlige for vanlige brukere i alle statistikkfaner</li>
            <li>Statistikk: admin ser skjulte spillere markert med 🔒 i alle tabeller og oppmøtestriper</li>
            <li>Kampsekretariat (public): scorer- og assistnavn anonymiseres for skjulte spillere i live-visning og resultavtavle</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.9.50 (29.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Arkiv: ny Type-kolonne viser Kamp/Trening-merke for hver aktivitet</li>
            <li>Kamper-liste: fjernet gammel Mål-kolonne og Mål-knapp (kamp_mal-systemet er ikke lenger synlig i UI)</li>
            <li>Kampsekretariat: ny rask resultatregistrering — fyll inn sluttresultat direkte uten å starte perioder</li>
            <li>Kampsekretariat: korriger sluttresultat etter avsluttet kamp (tilgjengelig når ingen navngitte scorere er registrert)</li>
            <li>Kampsekretariat: mål og utvisninger kan nå redigeres/slettes etter at kampen er avsluttet</li>
            <li>Statistikk / Oppmøte: ny Kampoppmøte-seksjon med oppmøtestatistikk per spiller for kamper</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.9.49 (29.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Min profil / Statistikk: fremtidige aktiviteter ekskluderes fra all statistikk og oppmøtetelling</li>
            <li>Min profil / Statistikk: type-deteksjon for kamper er fikset (treninger.type=kamp vises nå riktig)</li>
            <li>Min profil / Statistikk: «Siste aktiviteter» er splittet i separate tabeller for kamper og treninger</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.9.48 (29.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Min profil: ny Statistikk-fane for spillere med oppmøte, karrierestatistikk og siste aktiviteter</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.9.47 (29.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Kampsekretariat: «Mållogg» er slått sammen med utvisningsloggen til «Kamphendelser» i admin-visningen</li>
            <li>Kampsekretariat: opphevede utvisninger (via «Fjern»-knapp) vises nå med «Opphevet»-merke i hendelseslisten i alle tre visningene</li>
            <li>Resultavtavle: assist-tekst kuttes ikke lenger av</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.9.46 (29.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Internkamp-statistikk: /GP viser nå «–» i stedet for «0.00» når absoluttverdien er 0</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.9.45 (29.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Internkamp-statistikk: Mål/GP, Ass/GP og Poeng/GP er egne sorterbare kolonner, ikke staplede verdier</li>
            <li>Posisjonslogg: ny tabell <code>spiller_posisjon_logg</code> som logger hvilken posisjon hver spiller har hatt per trenings-/kampoppsett</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.9.44 (29.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Internkamp-statistikk: ratio per kamp (Mål/GP, Ass/GP, Poeng/GP) vises under absolutt verdi i tabellen</li>
            <li>Statistikk: «Ast» omdøpt til «Ass» i internkamp-tabellen</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.9.43 (29.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Statistikk: fikset SQL-feil som førte til feil telling av mål og assists (mål fra demo-/utekluderingskamper ble talt med)</li>
            <li>Statistikk: posisjon fjernet fra spillertabeller i Trening- og Kamp-fanen</li>
            <li>Statistikk: «Internkamp – spillerstatistikk» flyttet opp over Treningsoversikt og Internkamp – resultater</li>
            <li>Kamphendelser: «Skåring»-etikett vises nå foran scorer i scoreboard og live-pub</li>
            <li>Posisjoner: «ving» brukes konsekvent i stedet for «wing» (Venstre ving, Høyre ving)</li>
            <li>Spillerliste: flash-melding vises etter deaktivering/aktivering av spiller</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.9.42 (29.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Scoreboard: scorer og assists vises per mål, perioderesultat som skillelinje mellom perioder</li>
            <li>Scoreboard: «P1»-prefiks fjernet fra tidvis (kun mm:ss vises nå)</li>
            <li>Scoreboard: utvisningsrad viser ikke lenger «Inn» for utgåtte straffer</li>
            <li>Live-pub: Omdøpt «Mållogg» til «Kamphendelser»</li>
            <li>Live-pub: Utvisninger integrert i kronologisk hendelsesliste, separat utvisningskort fjernet</li>
            <li>Live-pub: «P1»-prefiks fjernet fra tidvis i hendelseslisten</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.9.41 (29.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Spillerliste: aktivitetsfilter – vis kun spillere som deltok på en bestemt trening/kamp</li>
            <li>Rediger spiller: søkefelt for foretrukket medspiller (som Min profil)</li>
            <li>Rediger spiller: duplikatsjekk fanger nå også navn med ord i annen rekkefølge</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.9.40 (29.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Statistikk: Trening-fanen viser nå internkamp kampresultater og spillerstatistikk (sortérbare kolonner)</li>
            <li>Statistikk: Kamp-fanen viser kun kamper mot eksterne motstandere</li>
            <li>Statistikk: «Toppscoreliste» omdøpt til «Spillerstatistikk», full bredde med sortérbare kolonner</li>
            <li>Statistikk: Fjernet diagrammer «Treninger per måned» og «Spillere per posisjon» fra Trening-fanen</li>
            <li>Statistikk: Internkamp kolonneoverskrifter bruker lagnavn fra Innstillinger (p.t. Rød/Svart)</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.9.39 (29.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Kampsekretariat: Spond-melding bruker innstilt lagnavn (fra Innstillinger) for interne kamper, med rekkenavn som overstyring</li>
            <li>Statistikk: personlig +/- inkluderer nå internkamper basert på hvilket lag spilleren var på (fra rekker)</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.9.38 (29.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Kampsekretariat: alle spillere på rekke tilgjengelig som scorer/assist uavhengig av spillerstatus</li>
            <li>Kampsekretariat: utvisning viser riktig navn selv når visningsnavn mangler</li>
            <li>Kampsekretariat: Spond-melding bruker rekkenavn (f.eks. Rødt/Svart) for interne kamper</li>
            <li>Kampsekretariat: resultat lagres automatisk til treningsresultat når kamp avsluttes</li>
            <li>Dashboard: «Ferdig»-merke vises for avsluttede kamper (fra kampsekretariat)</li>
            <li>Statistikk: toppscoreliste utvidet med GP, PIM, V-T, +/-, G/GP og P/GP per spiller</li>
            <li>Statistikk: viser alle spillere med deltakelse i kamp, ikke bare de som har scoret</li>
            <li>Sjekkinn: standard aktivitet er nå nærmeste (ikke lengst frem)</li>
            <li>Sjekkinn: listeformat i stedet for boks/grid-visning</li>
            <li>Sjekkinn: teller viser Lagspillere, Gjester og Totalt separat</li>
            <li>Sjekkinn: «Lim inn fra Spond» fjernet (erstattet av Spond API-import)</li>
            <li>Sjekkinn: synkroniser og generer rekker skjules for tidligere aktiviteter</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.9.37 (29.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Spond-sync: eksterne gjester (invitert via SMS, ikke gruppe-medlem) vises nå med navn og telefonnummer</li>
            <li>Telefon fra Spond forhåndsutfylles i «Legg til spiller»-dialogen og lagres i spillerlisten</li>
            <li>Ekstern gjest merkes tydelig i varselpanelet</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.9.36 (29.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Spillerrangering (nivå-tall) fjernet fra rekker-visningen — eksisterer i systemet, men vises ikke i UI</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.9.35 (29.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Spond-sync: ukjente deltakere kan nå legges til i spillerlisten direkte fra rekker-siden uten å navigere bort</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.9.34 (29.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>«Synkroniser deltakere fra Spond» fjerner nå spillere som har trukket seg, ikke bare legger til nye</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.9.33 (27.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Draktnummer kan ikke lenger endres av spilleren selv — kun admin setter draktnummer (via Spillere → rediger)</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.9.32 (27.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Sidemeny: «Mer» og «Superadmin» er nå alltid ekspandert — ingen sammenleggbar gruppering</li>
            <li>Oversikt og Aktiviteter slått sammen — innlogging og Admin-lenke lander nå direkte på Aktiviteter med statistikk-kort øverst</li>
            <li>Brukerliste: omdøpt til «Brukere», søkefelt og sortering på kolonneoverskrifter</li>
            <li>Min profil: søkefelt for medspillere fikset (fjerner valgt spiller når den skjules av filter, auto-velger ved ett treff)</li>
            <li>Min profil: «Slett min konto»-knapp for rolle=1-brukere — sender e-post til admin, beholder spillerprofil</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.9.31 (27.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Typografi: grunnfontstørrelse redusert fra 16px til 15px for tettere layout på desktop</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.9.30 (27.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Forsiden: kampfunksjoner vises ikke lenger for rolle=1-brukere (rollesjekk mangler)</li>
            <li>Adminbrukere: «Bruker» (rolle=1) er nå valgbar i rediger-skjemaet; riktig rolle vises</li>
            <li>Adminbrukere: slett-funksjon — permanent sletting av bruker, spillerprofil beholdes</li>
            <li>Min profil: søkefelt over medspillerlister — filtrer på navn i stedet for å rulle</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.9.29 (27.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Spond kamp-melding: kampsekretariat-lenker (live-pub og scoreboard) hadde feil URL-format — fikset</li>
            <li>Vis rekker: sidetittel viser nå «Kamp» i stedet for «Rekker» for kamp-aktiviteter</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.9.28 (27.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>E-post via Brevo SMTP: brukervarsler og admin-meldinger sendes nå via Brevo i stedet for PHP mail()</li>
            <li>Kamp-rekker: «Foreslå rekker»-knapp — automatisk fordeling av deltakere etter nivå og posisjonsønske</li>
            <li>Spond-import: smartere auto-deteksjon av kamp — sjekker overskrift (kamp/match/cup/serie/vs) og sted mot konfigurert hjemmebane</li>
            <li>Innstillinger: nytt «Hjemmebane»-felt for å konfigurere hjemmearenaen (brukes til bortekamp-deteksjon)</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.9.27 (27.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Kamp-rekker: eget oppsett for kamp — enkeltlag, valgfritt antall rekker (legg til/fjern), ingen Juster/Reshuffle</li>
            <li>To-stegs publisering: «Lagre rekker» lagrer internt, «Publiser til Spond» sender lenke til Spond-kommentarfelt</li>
            <li>Rekker publiseres ikke lenger automatisk til Spond ved lagring — kun på eksplisitt godkjenning</li>
            <li>Rekker-editor trening: fjernet «Skriv ut»- og «Kopier rekker»-knapper (bruk Ctrl+P for utskrift)</li>
            <li>Juster: spillere uten posisjonsønske plasseres nå i ledige slots (fallback-logikk)</li>
            <li>Vis rekker: kamp vises med rekker stablet vertikalt (mobilvenlig), fjernet «Kopi til Spond»-seksjon</li>
            <li>Flash-meldinger: begrenset til innholdsbredden (ikke lenger full sidefarge)</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.9.26 (27.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Aktivitetsliste: rekker-editor synkroniserer deltakere fra Spond ved hvert åpning (ikke bare første gang) — varsler om nye</li>
            <li>Aktivitetsliste: «Skjul avlyste»-knapp skjuler avlyste Spond-aktiviteter (avlyst-kolonne i DB)</li>
            <li>Aktivitetsliste: avlyste aktiviteter vises med gjennomstreking og «Avlyst»-merke</li>
            <li>Aktivitetsliste: «✕»-knapp merker en aktivitet som avlyst (↩ for å angre)</li>
            <li>Aktivitetsliste: kamprad viser nå «Rekker»/«Sett opp rekker» (ikke «Mål») og «Sekr.»-knapp</li>
            <li>Aktivitetsliste: forenklet topplinje — fjernet knapper for Ny trening, Ny kamp, Statistikk, Kampsekretariat</li>
            <li>Aktivitetsliste: «Spond-aktiviteter»-lenke lagt til i topplinje</li>
            <li>Spond-aktiviteter: lenke lagt til i adminmenyen</li>
            <li>Spond-aktiviteter: auto-markerer avlyste Spond-hendelser i DB ved besøk</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.9.25 (27.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Rekker-editor: auto-synkroniserer deltakere fra Spond før første rekke-generering</li>
            <li>Spond-kommentar: oppdaterer nå ved re-lagring (sletter gammel + poster ny — ingen duplikater)</li>
            <li>Rekker-editor: fjerner dobbelt grønt banner — kun flash-melding vises etter lagring</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.9.24 (27.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Spond-kommentarer: fiks endepunkt fra /messages til /comments (API-endring)</li>
            <li>Scoreboard: mål vises nå i to kolonner (hjemme venstre, borte høyre) i kronologisk rekkefølge</li>
            <li>Demo-kamp-advarsel: lenke til aktivitetslisten lagt til</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.9.23 (27.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Rekker-editor: keeper velges nå fra nedtrekksliste (kun keepere i systemet) — dra-og-slipp var ikke fungerende</li>
            <li>Rekker-editor: «Kopi til Spond»-blokken er fjernet — Spond-lenke postes automatisk ved lagring</li>
            <li>Rekker: lagring gir nå tilbakemelding om Spond-kommentar ble postet eller feilet</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.9.22 (27.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Kampsekretariat «+ Ny kamp» er nå «+ Demo-kamp» — tydelig at kamp uten treningsøkt alltid er demo</li>
            <li>Ny kamp uten treningskobling: viser advarsel og tvinger er_demo=1 på serversiden</li>
            <li>Ny kamp: trening-selector for kobling selv når man starter fra KS-menyen</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.9.21 (27.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Rekker-editor: spillernes nivå-tall er skjult (vises ikke lenger for noen)</li>
            <li>Spond-cron: synkroniserer nå deltakere for treninger de neste 30 dagene (var 7 dager)</li>
            <li>Spond-cron per lag: synkroniserer nå også deltakere (manglet tidligere)</li>
            <li>Scoreboard / Live / API: intern kamp viser lagnavnene fra innstillinger (f.eks. «Rød»/«Svart»)</li>
            <li>Live-visning: bruker nå lagets navn fra lagregisteret, ikke sitenavn</li>
            <li>Ny kamp: kan kobles til treningsøkt direkte fra kampsekretariat-menyen</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.9.20 (27.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Spond-aktiviteter: «Gjør til kamp» / «Gjør til trening» — endre type på allerede importerte aktiviteter</li>
            <li>Spond-aktiviteter: importerte rader viser type (Kamp/Trening) i badges</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.9.19 (27.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Offentlig rekker-side: spillernes nivå-tall (1–10) vises ikke lenger til vanlige spillere (kun admin)</li>
            <li>Registrering: rate limiting (maks 5 forsøk per 15 min per IP)</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.9.18 (27.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Innloggingssiden: «Registrer deg» er nå fremhevet øverst, med forklaring til nye spillere</li>
            <li>Eksisterende brukere logger inn via skjemaet under skillelinjen «Allerede registrert?»</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.9.17 (27.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Spond-kommentarer: rekker-lenke postes automatisk til Spond-aktiviteten første gang rekker lagres</li>
            <li>Spond-kommentarer: «Kampen er i gang!» postes med live- og resultattavle-lenke ved start av periode 1</li>
            <li>Spond-kommentarer: kampoppsummering med mål, assist og utvisninger postes når kampen avsluttes</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.9.14 (27.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Statistikk-siden har fått nytt navn: «Statistikk a.k.a. Veteran prospects» med VP-logo (inspirert av Elite Prospects)</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.9.10 (26.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Keeperstatistikk på treninger: Statistikk → Trening-fanen viser keeperstatistikk basert på rekker (K, S, T, BM)</li>
            <li>S, T og BM telles kun for treninger der resultat er registrert</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.9.9 (26.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Keeperstatistikk: registrer keeper per side i kampsekretariat (ny DB-tabell ks_keeper_kamper)</li>
            <li>Opt-out per kamp: keeper kan ekskludere seier/tap og/eller baklengsmål fra statistikk (nyttig når keeper bytter lag underveis i trening)</li>
            <li>Statistikk-fane Kamp: viser keeperstatistikk (kamper, seire, tap, baklengsmål) for sesongen</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.9.8 (26.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Bugfiks: spillerliste for motstanderlaget i ekstern kamp viste feilaktig egne spillere</li>
            <li>Kampstropp: ekstern kamp bruker nå deltakelse fra tilknyttet Spond-aktivitet som tropp</li>
            <li>Ekstern kamp med rekker: rekker brukes korrekt for hjemme- og bortekamp</li>
            <li>Kampstropp-administrasjon: admin kan legge til og fjerne spillere fra kampstropp direkte i kampledelsesvisningen (for keepere som melder seg på i kommentarfeltet)</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.9.7 (26.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>admin/logo videresender nå til Innstillinger (funksjonalitet er flettet inn der)</li>
            <li>Rate limit-filer ryddes automatisk etter 24 timer</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.9.6 (26.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Toppmeny bruker nå «Sitenavn» fra Innstillinger per lag</li>
            <li>Footer bruker nytt globalt «App-navn» (settes av superadmin i Innstillinger)</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.9.5 (26.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Toppmeny viser nå lagnavn i stedet for sitenavn (sitenavn beholdes i footer)</li>
            <li>Innstillinger og Logo er nå tilgjengelig for ordinær admin, ikke bare superadmin</li>
            <li>Logo er flettet inn i Innstillinger-siden</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.9.4 (26.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Sikkerhet: Spond-passord krypteres nå med full 256-bit HKDF-nøkkel i stedet for trunkert hex-SHA256</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.9.3 (26.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Sikkerhet: HTTP-sikkerhetsheadere lagt til (X-Frame-Options, X-Content-Type-Options, Referrer-Policy, Permissions-Policy)</li>
            <li>Sikkerhet: offentlig API rate-begrenset til 60 forespørsler per minutt per IP</li>
            <li>Sikkerhet: TOTP backup-koder lagres nå med bcrypt i stedet for usaltert SHA-256</li>
            <li>Kampsekretariat: slettet utvisning blokkeres nå om kamp er avsluttet</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.9.2 (26.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Kampsekretariat: live-pub-side bruker nå JS-polling (10 sek) i stedet for meta-refresh — siden laster ikke på nytt</li>
            <li>Kampsekretariat: global API-rute for resultavtavle og live-pub (uten lag-slug i URL)</li>
            <li>Kampsekretariat: kampleiste viser kode og delingslenker per kamp</li>
            <li>Kampsekretariat: slettet mål blokkeres nå om kamp er avsluttet</li>
            <li>Admin-meny: sjeldent brukte lenker skjult bak «Mer»-toggle</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.9.1 (26.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Kampsekretariat: korte delingslenker — hockey/live?t=KODE og hockey/tavle?t=KODE</li>
            <li>Kampsekretariat: alle utvisninger vises hele kampen (ikke skjult etter periode eller utløp)</li>
            <li>Kampsekretariat: mål-logg to-kolonners layout — hjemme til venstre, borte til høyre</li>
            <li>Kampsekretariat: bortekamp-støtte — spillerliste og statistikk teller nå riktig</li>
            <li>Hjelp og om: Kampsekretariat-dokumentasjon lagt til</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.9.0 (25.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Statistikk/Oppmøte: fikset feil der spillere i andre lag ble telt i deltakelsen</li>
            <li>Hjelp og om: rekke-regler tilgjengelig for alle innloggede brukere</li>
            <li>Rekke-regler: siden er nå begrenset til superadmin</li>
            <li>Vis rekker: Sjekk inn-knapp vist direkte i knapp-raden</li>
            <li>Admin-oversikt: Hurtiglenker-blokken fjernet</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.8.3 (25.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>i18n: fikset statisk cache-bug i t() (PHP-FPM-prosesser delte feil språk på tvers av requests)</li>
            <li>Admin-panel (oversikt) oversatt til begge språk</li>
            <li>Innstillinger: endring av standardspråk oppdaterer nå sesjonsspråket umiddelbart</li>
            <li>CLAUDE.md: i18n-konvensjoner dokumentert, t()-regel lagt til</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.8.2 (25.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Internasjonalisering (i18n): alle brukervendte strenger flyttes til lang/nb.php og lang/en.php</li>
            <li>Administrasjonsmenyen, navigasjon, innloggingssider, Min profil og forsiden oversatt</li>
            <li>Brukere kan velge visningsspråk (norsk bokmål / English) fra Min profil</li>
            <li>HTML lang-attributt settes dynamisk basert på brukerens valgte språk</li>
            <li>Hjelpefunksjon aktiv_spraak() lagt til</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.8.1 (25.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Kampsekretariat: utvisningsregistrering med nedtellingsklokke synkronisert med kampklokke</li>
            <li>Kampsekretariat: lagnavn vises i live-visning (inkl. rekke-lagnavn for treningskamper)</li>
            <li>Kampsekretariat: fullskjerm-knapp i live-admin og live-pub</li>
            <li>Kampsekretariat: Del kamp-lenker flyttes til under mållogg</li>
            <li>Kampsekretariat: scorer-tekst i mållogg gjort større</li>
            <li>Kampsekretariat: resultavtavle bruker lag-navn (ikke sitenavn), sitenavn som diskret vannmerke</li>
            <li>Kampsekretariat: utvisninger vises i live-pub med nedtellingsklokke</li>
            <li>Spillerliste: «aktiver»-knapp for inaktive spillere er nå tydeligere visuelt</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.8.0 (25.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Kampsekretariat: «Behold skjermen på»-toggle i admin live-visning (Wake Lock)</li>
            <li>Kampsekretariat: «Mål — hjemme» og «Mål — borte» har nå samme farge (primærfarge)</li>
            <li>Kampsekretariat: kortbeskrivelse av live-oppdatering vs. resultavtavle i Del kamp-kortet</li>
            <li>Opprett/rediger bruker: «Vis passord»-knapp på passord-feltet</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.7.9 (25.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Offentlig live-visning: «Behold skjermen på under kampen»-bryter (Wake Lock API)</li>
            <li>Fullskjerm resultavtavle: skjermen holdes alltid på automatisk (Wake Lock)</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.7.8 (24.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Offentlig live-lenke: del kampen med hvem som helst — ingen innlogging nødvendig</li>
            <li>Fullskjerm resultavtavle (scoreboard): stor skjerm til rink-bruk, oppdateres hvert 5. sekund</li>
            <li>Statistikk: internkamp-mål telles nå for begge lag (hjemme og borte)</li>
            <li>Delingslenker vises direkte i live-visningen for admin</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.7.7 (24.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Kampsekretariat: internkamp borte-scorer åpner nå spillermodal (rot: motstander lagret som «Intern»)</li>
            <li>Kampsekretariat: rediger-knapp (✎) og slett-knapp bruker nå synlige knapper med stil</li>
            <li>Kampsekretariat: tidspunkt kan redigeres ved målredigering</li>
            <li>Kampsekretariat: «↩ Angre mål»-knapp fjerner siste registrerte mål uten bekreftelsesdialog</li>
            <li>Kampsekretariat: haptisk vibrasjon på mobil ved målregistrering</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.7.6 (24.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Kampsekretariat: rediger scorer og assist på registrerte mål (✎-knapp i mållogg)</li>
            <li>Kampsekretariat: «Hjemme»/«Borte» i mållogg i stedet for lagnavn</li>
            <li>Kampsekretariat: timer-knapp (Tell opp/Tell ned) større og tydeligere plassert</li>
            <li>Kampsekretariat: ← Liste-knapp alltid synlig etter avsluttet kamp</li>
            <li>Kampsekretariat: internkamp borte-lag scorer-modal fungerer korrekt</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.7.5 (24.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Databasebackup: opprett, last ned og slett backuper fra admin-panelet</li>
            <li>Automatisk backup via cron-URL (gjenbruker eksisterende cron-token)</li>
            <li>SQLite VACUUM INTO for atomisk backup uten risiko for korrupt fil</li>
            <li>Bevarer de 10 siste backupene; eldre slettes automatisk</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.7.4 (24.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>TOTP tofaktorautentisering (valgfri) for superadmin: QR-kode, backup-koder, aktiver/deaktiver fra Min profil</li>
            <li>Kampsekretariat: demokamp-merking, nullstill-funksjon, åpne for redigering etter avsluttet kamp, slett-knapp</li>
            <li>Min profil: komprimert layout (kortere padding), TOTP-seksjon for superadmin</li>
            <li>Spond-import: adresse fra Spond lagres på stedet automatisk</li>
            <li>Statistikk nullstilt: data fra testperioden (før 22.12) slettet fra databasen</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.7.3 (24.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Kampsekretariat: rettet kritisk JS-feil (dobbeltescaping av JSON i script-blokk)</li>
            <li>Min profil: enkelt-kolonne layout, ryddigere passordskjema, språkvalg alltid nederst</li>
            <li>Bruksstatistikk: responsivt statistikkrutenett, enkelt-kolonne tabeller</li>
            <li>Systeminfo: sist endret fil, antall PHP-filer, kodelinjer og datakatalogstørrelse</li>
            <li>Sikkerhet: rate-limiting på innlogging (5 forsøk/15 min) og engangskode (3 koder/10 min)</li>
            <li>CSS: maks bredde økt til 1500px, sideveis scroll blokkert på html-element</li>
            <li>Menystruktur: «Program» som seksjon, «Aktiviteter» som lenkenavn</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.7.2 (23.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Standardspråk per lag: setter brukerens språk fra lagets standardinnstilling ved første innlogging</li>
            <li>Kampsekretariat: nedtelling (count-down) eller opptelling — velges i live-visningen</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.7.1 (23.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Kampsekretariat støtter treningskamper: opprett kamp direkte fra en treningsøkt i programlisten</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.7.0 (23.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Draktnummer: valgfritt felt per spiller per lag, synlig for alle — redigeres i spillerlisten, spillerredigering og Min side</li>
            <li>Menyforenkling: Spond-aktiviteter flyttet til System, ny Superadmin-seksjon skilt ut, Treningsliste som nytt navn</li>
            <li>Språkvalg: brukere kan velge norsk bokmål eller English på Min side</li>
            <li>Kampsekretariat (ny modul, aktiveres av superadmin): live kampregistrering med tidtaker, mål og assistpoeng — touch-optimalisert, wake lock</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.6.3 (22.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Rekker: «Del lenke»-knapp fungerer igjen (HTML-escaping av URL fikset)</li>
            <li>Spond-aktiviteter: «Skjul avlyste»-knapp skjuler/viser avlyste aktiviteter</li>
            <li>Spond-aktiviteter: importer-knappene stables vertikalt — tabellen er smalere</li>
            <li>Spillerliste: sortering på Posisjon og Status, piler viser aktiv sortering</li>
            <li>Auto-passiv: fremmøte-grense velges (0 = aldri møtt, ≤1, ≤2) — faktisk fremmøte vises per spiller</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.6.2 (22.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Rekker-cron synkroniserer nå Spond-deltakerlister for de aktuelle treningene før rekker genereres — rekker baseres alltid på fersk påmeldingsstatus</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.6.1 (22.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Spond-cron synkroniserer nå deltakerlister for kommende treninger (neste 7 dager) automatisk — fanger opp av- og påmeldinger</li>
            <li>Hjelp: ny seksjon om automatisk synkroniseringsplan med tidstabell og manuell trigger</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.6.0 (22.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Global cron: én URL dekker alle lag automatisk — superadmin setter opp én gang, nye lag inkluderes uten ny konfigurasjon</li>
            <li>Superadmin-ruting: <code>/hockey/admin/migrering</code> fungerer uten lag-slug i URL</li>
            <li>Spond-aktiviteter: stedkolonne avkortes med ellipsis slik at tabellen ikke sprenger layouten</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.5.1 (21.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Bruksstatistikk vises i adminmenyen (forutsetter migrasjon v1.5.1)</li>
            <li>Lars Arnesen Termonukleære Industrier-kredit lagt til i footer</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.5.0 (20.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Lærende rekke-system: algoritmen roterer automatisk spillere mellom lagene basert på historikk fra tidligere treninger</li>
            <li>Spond auto-import: cron-endepunkt for automatisk import av Spond-hendelser som treninger (uten manuell handling)</li>
            <li>Automatisk rekke-generering: cron-endepunkt genererer rekker for treninger som starter innen et konfigurerbart tidsrom</li>
            <li>Innstillinger: cron-token med kopierbare URL-er for oppsett i cron-job.org</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.4.4 (20.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Hjelp: seksjonstittel alltid synlig i den faste navigasjonsmenyen når man scroller</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.4.3 (20.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Rekke-algoritme: beste keeper veksler nå mellom Lag A og Lag B basert på seed — eliminerer systematisk Lag A-bias i nivåbalansen</li>
            <li>Rekke-algoritme test: viser keepernivå per lag og signed nivådifferanse med fargemerking</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.4.2 (20.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Rekker: lagnavn som var satt da rekken ble generert vises i stedet for gjeldende innstillinger (ikke-retroaktivt)</li>
            <li>Superadmin: ny testside for rekke-algoritmen kjører 50 iterasjoner og rapporterer nivåbalanse, medspiller- og posisjonsdekning</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.4.1 (20.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Adminbrukere: tilgjengelig for alle admins (ikke bare superadmin). Lag-admin ser kun brukere i eget lag</li>
            <li>Hjelp / om: tilgjengelig for alle admins (ikke bare superadmin)</li>
            <li>Spond-meny: Spond-synkronisering fjernet som eget menyvalg. Spond-integrasjon samler konfigurasjonen</li>
            <li>Min profil: passord-manager-ikoner (native og tredjepart) skjules på passordfeltet</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.4.0 (20.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Aktivitetslisten slår nå sammen treninger og kamper i én oversikt med typebadge</li>
            <li>Statistikk: spillere med 0 deltakelse vises ikke i oppmøtelister og grafer</li>
            <li>Statistikk: grafer fyller tilgjengelig bredde uten sideveis scrolling</li>
            <li>Statistikk: fanefelt skjuler pilknapper for scrollbar</li>
            <li>Spond-aktiviteter: viser kun stedsnavn (første linje), med lenke til Google Maps</li>
            <li>Menyen: Kampliste fjernet (inngår i Aktiviteter), Treningsliste omdøpt til Aktiviteter, Treningssteder omdøpt til Steder</li>
            <li>Spond-rekker-deling: rekkelenke kan sendes som melding i Spond-hendelsen</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.3.9 (19.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Bugfix: Spond-del viste CSRF-feil ved GET-forespørsel</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.3.8 (19.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Spond: rekker kan deles som melding i Spond-hendelsen (migrering 1.5.2)</li>
            <li>Kampstatistikk: videresender til felles statistikkside</li>
            <li>Mobil: vis-rekker bruker full bredde, ikke to kolonner</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.3.4 (18.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Sikkerhet: fjernet et gammelt installasjonsskript som var åpent uten innlogging</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.3.3 (18.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Fjernet gammelt skript som skulle tømme OPcache ved hver sidevisning. Serveren oppdager nye filer selv</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.3.2 (18.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Ingen store bokstaver i grensesnittet lenger. Overskrifter for rekke, keeper, ventesone og sjekkinn-grupper har i stedet en farget strek til venstre</li>
            <li>Posisjon på sjekkinn-kortene vises som merkelapp; posisjonsnavn i rekkene som dempet halvfet tekst</li>
            <li>Mål og assist: kampinfo vises som etikett over stor verdi med skillestreker (to felt per rad på mobil)</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.3.1 (18.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Mobil (360px): Mål og assist i én kolonne, Kom i gang-knappene brytes under teksten, lange knappetekster og koder brytes</li>
            <li>PC-stilarket gjelder nå all bredde som ikke er mobil, uten hull ved brøkdelsbredder (zoom)</li>
            <li>Skuffemenyen for vanlige brukere viser treningslenker bare når rekker-modulen er aktiv, og markerer gjeldende side</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.3.0 (18.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Mobil: menyen åpnes fra hamburgeren øverst til venstre som en skuff. Adminmenyen ligger der i stedet for øverst på hver side</li>
            <li>Mobil: ingen sideveis scrolling. Tabeller vises som kort, statistikktabeller scroller inne i egen ramme</li>
            <li>Egne stilark for PC (pc.css) og mobil (mobil.css); main.css har det felles</li>
            <li>Spond-aktiviteter: tidligere aktiviteter vises bare som oversikt, uten import og synkronisering (også stengt på serveren)</li>
            <li>Treninger og kamper: delt i «Kommende» (nærmeste først) og «Tidligere» (nyeste først)</li>
            <li>«Registrer» resultat vises først når aktiviteten har startet, ikke fra morgenen samme dag</li>
            <li>Arkivlenken vises bare for dem som har tilgang til arkivet</li>
            <li>Seksjonsoverskrifter i menyen er ikke lenger i store bokstaver</li>
            <li>Manglende fargevariabler (gra-300/500/700) er lagt til</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.2.4 (17.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>deploy/pull.php: exec unzip brukes som fallback når ZipArchive mangler — full deploy fungerer igjen</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.2.3 (17.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>mbstring-polyfill i funksjoner.php — mb_strtolower/upper/substr/strlen virker uten mbstring-utvidelsen</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.2.2 (17.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>PWA-manifest: krasjet med fatal error på servere uten mbstring — bruker nå strlen-fallback</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.2.1 (17.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Sjekkinn: lagrede rekker nullstilles bare når deltakerlisten faktisk er endret</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.2.0 (17.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Sjekkinn: viser bare påmeldte, andre spillere legges til via søk</li>
            <li>Resultat: kan registreres og ses på rekkesiden, og vises i treningsoversikten og under Aktiviteter</li>
            <li>Aktiviteter: egen boks med siste to uker</li>
            <li>Rekke-editor: «Slett rekker» nullstiller oppsettet, deltakere og resultat beholdes</li>
            <li>Rekke-editor: dobbelt varsel etter import og dobbel bekreftelse ved Regenerer fjernet</li>
            <li>Toppmeny: «Rekker» fjernet</li>
            <li>Forside: «Logg inn»-knappen lenker til innloggingen igjen</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.1.9 (16.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Rekke-editor: dobbel «Rekker lagret»-melding fjernet</li>
            <li>Rekke-editor: «← Tilbake» omdøpt til «← Treninger» for klarhet</li>
            <li>Spond-aktiviteter: Synkroniser-knapp for allerede importerte aktiviteter</li>
            <li>Spond-aktiviteter: «Importert»-merket er nå klikkbar lenke til rekke-editor</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.1.8 (16.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Sidemeny: Aktiviteter øverst som primær inngangspunkt</li>
            <li>Spond-import: sender deg direkte til rekke-editor etter import</li>
            <li>Rekke-editor: viser tydelig om rekker er lagret eller bare auto-generert</li>
            <li>Rekke-editor: Synkroniser deltakere fra Spond (oppdaterer påmeldte uten å reimportere)</li>
            <li>Rekke-editor: bekreftelsesdialog på Regenerer når rekker allerede er lagret</li>
            <li>Treningsoversikt: «Vis rekker»-knapp + status-badge er klikkbar lenke</li>
            <li>Ny kamp: grønn knapp i stedet for rød</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.1.7 (16.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Rekke-algoritme: fjernede rekke-slots (back-posisjoner ved færre spillere) ble feilaktig fylt av spillere med back-preferanse, slik at vinge-posisjoner sto tomme — nå fikset</li>
            <li>Sidemeny: scroll fjernet, menyen er nå flat og ikke begrenset i høyde</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.1.6 (16.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Spond: aktivitetslistene viser i dag og to uker fram, ikke gamle aktiviteter</li>
            <li>Spond: påmeldte kobles riktig til spillere (medlems-ID oversettes til profil-ID)</li>
            <li>Spond: klokkeslett vises i norsk tid</li>
            <li>Sjekkinn: deltakere og rekker beholdes hvis Spond feiler eller ingen kan kobles</li>
            <li>Ny trening: koblingen til Spond-aktiviteten lagres, og stedet fylles inn i stedsfeltet</li>
            <li>Ny trening: navn med etternavn matches ikke lenger på bare fornavn</li>
            <li>Påmeldte som mangler i spillerlisten vises med navn, og feil fra Spond vises som feil</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.1.3 (15.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Bugfix: Spond-aktivitetspicker i Ny trening ga «Nettverksfeil» — AJAX-URL mistet ?rute=-parameteren (location.pathname → new URL(location.href))</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.1.2 (14.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Spond-sync: gjest/passiv slår lag ved undergruppekonflikter — eliminerer falske «Gjest → Lag»-forslag</li>
            <li>Spond-aktiviteter: historisk fane viser siste 3 uker for retroaktiv import</li>
            <li>Spond-aktiviteter-import: matcher/oppretter sted i steder-tabellen (ikke lenger i kommentar)</li>
            <li>Ny trening: Spond-aktivitetslisten lastes on-demand (ingen forsinkelse ved sidelasting)</li>
            <li>Sjekkinn: direkte «Hent påmeldte»-knapp for Spond-importerte treninger</li>
            <li>Treningsoversikt: én SQL-spørring, Spond-merke, Spond-teaser ved tom liste</li>
            <li>Sidemeny: Spond-seksjon skilt ut (Aktiviteter / Synkroniser / Innstillinger)</li>
            <li>Rekke-algoritme: foretrukne medspillere holdes på samme lag og rekke uten Lag A-bias</li>
            <li>SpondKlient: hentTidligereHendelser() for historiske hendelser</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.1.1 (14.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Bugfix: Spond-synkronisering foreslo feilaktig «Gjest → Lag» for spillere uten kartlagte undergrupper</li>
            <li>Rekke-algoritme: foretrukne medspillere holdes på samme lag uten Lag A-bias</li>
            <li>Rekke-algoritme: foretrukne medspillere foretrekker også samme rekke ved posisjonsfylling</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.1.0 (13.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Spond-synkronisering: sammenlign Spond-gruppe med spillerlisten og godkjenn avvik</li>
            <li>Synkronisering viser nye, fjernede og statusendrede spillere basert på undergruppetilhørighet</li>
            <li>Sjekkinn: hent påmeldte direkte fra Spond-arrangement og importer som deltakere</li>
            <li>Migrering 1.3.0: spond_id-kolonne og indeks på spillere-tabellen</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.0.8 (13.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Spond-integrasjon: oppdatert til nytt API (auth2/login, Bearer-token)</li>
            <li>Spond-passord krypteres med AES-256 i databasen, kan ikke leses tilbake</li>
            <li>Vis/skjul-knapp på passord-feltet under inntasting</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.0.7 (13.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Spond-integrasjon: hent gruppemedlemmer fra Spond og importer som spillere</li>
            <li>Spond-innstillinger lagres per lag (e-post og passord)</li>
            <li>Test tilkobling og se tilgjengelige Spond-grupper direkte i adminpanelet</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.0.6 (10.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Spillerprofil: «Forrige» og «Neste»-knapper som lagrer og navigerer mellom spillere</li>
            <li>Spillerprofil: viser aktivt filter og posisjon (f.eks. «3 av 15») øverst</li>
            <li>Filter fra spillerlisten bevares gjennom hele navigasjonssekvensen</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.0.5 (10.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Forsiden videresender redir-kontekst til logg-inn, slik at man havner riktig sted etter innlogging</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.0.4 (10.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Kampstatistikk: SQLite HAVING-bug fikset (subquery erstatter HAVING uten GROUP BY)</li>
            <li>Ikke-innloggede brukere sendes til forsiden ved forsøk på å nå innloggingskrevende sider</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.0.3 (10.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Sidemeny: aktiv menylinje markeres nå korrekt (slug-stripping fra rute)</li>
            <li>Forside: «Siste aktivitet» vises kun for innloggede brukere</li>
            <li>Bugfiks: manglende null-coalescering for type-felt ved ny trening</li>
            <li>Bugfiks: feil unicode-escape i systeminfo-tabellen i hjelpesenter</li>
            <li>Bugfiks: død kode i onboarding fjernet</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.0.2 (10.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Offentlig forside: viser funksjoner, siste aktivitet og innloggingslenke</li>
            <li>Oppsettsveileder (Kom i gang): steg-for-steg onboarding for nye lag og adminer</li>
            <li>Adminpanel: viser onboarding-prompt for nye lag, kampstatistikk og migreringsadvarsel</li>
            <li>Hjelpesenter: tabinndelt med seksjoner for spillere, treninger, kamper og systeminfo</li>
            <li>Sidemeny: «Kom i gang»-lenke under Konto</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.0.1 (10.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Kamper: opprett kamp med motstander, generer rekker (samme algoritme som trening)</li>
            <li>Registrer mål og assist per kamp (scorer, assist 1, assist 2, periode)</li>
            <li>Kampstatistikk: antall kamper, mål, assist og totalpoeng per spiller</li>
            <li>Standard treningssted: sett ett sted som standard, forhåndsvalgt ved ny trening/kamp</li>
            <li>Sidemeny: ny seksjon «Kamper» med Kampoversikt og Kampstatistikk</li>
            <li>Migrering 1.2.0: type- og motstander-kolonne på treninger, kamp_mal-tabell</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v1.0.0 (10.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Spillerliste: Medspiller 1 tilbake i listen (begrenset til 135px)</li>
            <li>Spillerliste: Navn-kolonne på to linjer (etternavn over fornavn) for smalere visning</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v0.9.9 (10.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Spillerliste: Medspiller-kolonner fjernet fra lista (redigeres via spillerprofil)</li>
            <li>Spillerliste: Deaktiver-knapp inline på samme linje som navn</li>
            <li>Spillerliste: smalere visningsnavn-felt</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v0.9.8 (10.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Spillerliste: filter bevares etter inline-endringer og ved navigering til/fra spillerprofil</li>
            <li>Spillerliste: Medspiller-kolonner begrenset til 150px bredde</li>
            <li>Spillerliste: sorterings-lenker bevarer nå filtertilstand</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v0.9.7 (09.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Rekker: kritisk bug fikset – spillere havnet alltid i ventesone (isset() vs array_key_exists() for null-slots)</li>
            <li>Sidemeny: Treningssteder lagt til under Spillere</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v0.9.5 (09.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Sjekkinn: lagrede rekker slettes automatisk når deltakerlisten endres (fikser ventesone-bug)</li>
            <li>Sjekkinn: forbedret navnematching (3-delte navn, fornavn+etternavn-varianter, Levenshtein-fallback)</li>
            <li>Sjekkinn: umatchede navn blir klikbare knapper som aktiverer søk i spillerlisten</li>
            <li>Sjekkinn: søkefelt for å raskt finne spiller i listen</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v0.9.4 (09.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Spond xlsx-import: gruppemedlemskap avgjør spillerstatus (gjest/lag), adresse importeres</li>
            <li>Spillere: nytt adresse-felt (vises og redigeres på spillerprofil og min profil)</li>
            <li>Migrering 1.1.1: legger til adresse-kolonne i spillere-tabellen</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v0.9.3 (09.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Spond-import: dra og slipp xlsx-fil direkte (SheetJS, klientsidekonvertering)</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v0.9.2 (09.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Steder: Nominatim (OpenStreetMap) autocomplete ved opprettelse av nytt sted</li>
            <li>Google Maps-lenke ved steder som har lagret adresse</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v0.9.1 (09.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Rekke-regler: eget menyvalg med detaljert forklaring av algoritmen</li>
            <li>Sidemeny: ny Rekker-seksjon (Treningsoversikt, Statistikk, Rekke-regler)</li>
            <li>Min profil: kompaktere layout – spillerprofil i samme kortblokk</li>
            <li>Spillerliste: filter på status og posisjon</li>
            <li>Utskrift: landscape-modus med skjulte navigasjonselementer</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v0.9.0 (09.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Resultatregistrering: registrer målresultat per treningsøkt fra redigeringssiden</li>
            <li>Spillerstatistikk: seire, tap og uavgjort per spiller på statistikksiden</li>
            <li>Dashboard viser registrert resultat per trening</li>
            <li>Statistikksiden vises nå med admin-sidemeny for adminbrukere</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v0.8.1 (09.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Spond-import: lim inn påmeldingsliste fra Spond og merk spillere automatisk</li>
            <li>Navnematching mot spillerliste med Levenshtein-algoritme</li>
            <li>Rekker støtter nå mer enn 20 spillere (ekstra rekker opprettes dynamisk)</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v0.8.0 (08.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Regenerer-knapp fungerer nå: sletter lagret oppsett og genererer nytt med annen fordeling</li>
            <li>Stokk-om: seed-basert randomisering gir ulikt forslag hver gang</li>
            <li>Ventesone-bug: spillere lagt til etter lagring vises nå i ventesone (ikke usynlige)</li>
            <li>Kopier rekker: fungerer nå fra begge knappene</li>
            <li>QR-kode fungerer nå</li>
            <li>Admin-brukere ledes direkte til adminpanelet ved innlogging</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v0.7.5 (08.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Rekker-module: admin-sidemeny vises på alle admin-sider (dashboard, ny trening, sjekkinn, arkiv)</li>
            <li>Rediger bruker: lenke til koblet spillerprofil (og tilbake)</li>
            <li>Rediger spiller: lenke til koblet brukerkonto</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v0.7.4 (08.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Invitasjonslenke sender automatisk e-post til adminbrukeren</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v0.7.2 (08.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Flatpickr datovelger: viser dd.mm.yyyy på desktop, native picker på mobil</li>
            <li>Aktiv/inaktiv-knappen i spillerlista er nå tydelig merket</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v0.7.1 (08.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Fikset 500-feil på ny trening (sted_id FK-constraint)</li>
            <li>Sluttid settes automatisk til 60 min etter starttid</li>
            <li>Dato/klokkeslett-felt bruker norsk format (lang="nb")</li>
            <li>Spillerlisten: visningsnavn, medspillere og aktiv/inaktiv redigeres direkte</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v0.7.0 (07.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Globale spillere: spillere er nå individer på tvers av lag</li>
            <li>lag_spillere-tabell: per-lag data (nivå, posisjon, status, foretrukne medspillere)</li>
            <li>Spillere kan være med på flere lag med ulike roller og ratings</li>
            <li>Import oppdatert: gjenbruker globale spillere ved duplikater</li>
            <li>SVG-logo: sikkerhetsvalidering av skriptinnhold</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v0.6.0 (07.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Multilag-arkitektur: én instans, flere hockey-team via slug-routing</li>
            <li>asset_url() for statiske filer (CSS/JS/bilder) uten lag-slug</li>
            <li>deploy/pull.php: GitHub-arkiv-deploy uten shell_exec/git</li>
            <li>setup/migrate_emergency.php: nødmigrering uten innlogging</li>
            <li>lang/nb.php + t(): infrastruktur for flerspråksstøtte</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v0.5.0 (07.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Stabilisering og bugfikser før multilag-arkitektur</li>
            <li>PWA-støtte: app kan installeres på mobil som progressiv nettapp</li>
            <li>«Del med spillere»-side for offentlig rekkelenke</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v0.4.0 (06.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Spillerstatus utvidet: passiv og lagledelse som egne statustyper</li>
            <li>bruker_id-kobling mellom spiller og brukerkonto (koble profil til pålogging)</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v0.3.2 (06.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>SQLite3-klassen erstatter PDO (pdo_sqlite ikke tilgjengelig på serveren)</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v0.3.0 (05.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Database byttet fra MySQL til SQLite — MySQL blokkert av CageFS-isolasjonen på serveren</li>
        </ul>
    </div>

    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel">v0.2.0 (05.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>«Husk meg»: innlogget i 90 dager via sikker cookie</li>
            <li>Passord-reset via e-post (token med 30 minutters gyldighet)</li>
            <li>Engangskode (OTP): logg inn med 6-sifret kode sendt på e-post</li>
            <li>Bruker-rollen (rolle=1): kan se treningsliste og rekker, men ikke redigere</li>
            <li>Treningsstatistikk: oppmøteoversikt per spiller</li>
        </ul>
    </div>

    <div class="kort">
        <div class="kort__tittel">v0.1.0 (04.12.2026)</div>
        <ul style="margin:0.5rem 0 0 1.5rem">
            <li>Første versjon: spillere med nivå og posisjoner, treningsoversikt, rekke-generering, rollesystem</li>
            <li>Rekke-algoritme: snake-draft med nivåbalansering mellom to lag</li>
            <li>Superadmin og admin-roller, innstillinger per lag</li>
        </ul>
    </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
