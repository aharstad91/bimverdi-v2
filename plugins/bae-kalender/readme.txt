=== BAE Kalender – Bygg, Anlegg & Eiendom ===
Contributors: bob
Tags: kalender, arrangementer, ical, bygg, anlegg, eiendom, webinar, konferanse
Requires at least: 6.0
Tested up to: 6.6
Requires PHP: 7.4
Stable tag: 1.9.6
License: GPLv2 or later

Månedskalender som viser oppdaterte arrangementer, webinarer og konferanser innen bygg, anlegg og eiendom – med redigerbar kildeliste.

== Description ==

BAE Kalender samler arrangementer fra et redigerbart sett med kilder og viser dem i en pen månedsoversikt. Pluginen kommer med en kuratert standardliste av norske aktører innen bygg, anlegg, eiendom, BIM, bærekraft, forskning og smarte byer. Hver kilde kan valgfritt ha en iCal-URL som pluginen henter events fra automatisk.

Funksjoner:
* Klassisk månedsgrid med fargekoding pr. kilde.
* Liste under kalenderen med månedens arrangementer.
* Filter på bransje, type, sted og fritekstsøk.
* Egen kildeliste-shortcode `[bae_kilder]` som viser kilder gruppert etter kategori.
* Standardliste med ~47 norske kilder (BNL, DiBK, Skanska, SINTEF, Statsbygg m.fl.).
* Automatisk oppdatering av iCal-feeds (hver time via WP-Cron) med konfigurerbar cache.
* Egen Gutenberg-blokk "BAE Kalender".

== Installation ==

1. Last opp zip-filen under Plugins → Legg til ny → Last opp plugin.
2. Aktiver pluginen – standardlista med kilder lastes inn automatisk.
3. Gå til "BAE Kalender" i venstre meny for å redigere kilder, legge til iCal-URL pr. kilde, og justere innstillinger.
4. Sett inn blokken "BAE Kalender" eller shortcoden `[bae_kalender]` på en side.

== Shortcodes ==

`[bae_kalender]` – Månedskalender. Støtter attributtene `bransje`, `type`, `sted`.
`[bae_kilder]`   – Kildeliste gruppert etter kategori. Støtter `kategori`, `kun_aktive`, `kolonner`.

== Changelog ==

= 1.9.6 =
* Fiks: Smartere dato-parser fra event-URL-slug. Støtter nå 4 mønstre: YYYYMMDD, YYYY-MM-DD, DD-MMM-YY[YY] (f.eks. "30-mai24" → 30. mai 2024), og bare 4-sifret år. Når URL har eksplisitt år som avviker fra text-året, foretrekkes URL-året.
* Fiks: BIMtech-samling fra 30. mai 2024 vises nå korrekt som 2024 (var tidligere feilaktig 2026 fordi året manglet i kort-teksten).
* Fiks: Regex-delimiter-konflikt i URL-slug-parser (warnings om "Unknown modifier ']'").

= 1.9.5 =
* Fiks: Same-domain-sjekk i parseren. Teams/Eventbrite-signup-lenker (events.teams.microsoft.com/event/...) blir nå hoppet over – de matchet tidligere /event/-regex og ble plukket som egne falske events.
* Fiks: "Action"-ankere som "Rett til påmelding", "Se arrangement", "Les mer", "Opptak" m.fl. ignoreres som event-titler.
* Fiks: Tittel-dedup detekterer og fjerner gjentatte mønstre (f.eks. "Foo FooFoo" → "Foo").
* Ny knapp "Slett alle auto-genererte arrangementer" – tømmer alt skanner-innhold (beholder manuelle), klar for ren re-skanning med oppdatert parser.

= 1.9.4 =
* Fiks: Re-applisert utvidet månedsmap (jan/feb/mar/apr/may/jun/jul/aug/sep/sept/okt/oct/nov/des/dec) — patchen ble revertet av linteren i en tidligere versjon, så short-form datoer som "29 Apr" og "24 Dec" ble silentent ignorert.
* Fiks: Tittel-ekstraksjon henter nå overskrift INNI selve <a>-elementet (ikke fra ancestor), så seksjonsoverskrifter som "Kommende arrangementer" ikke lenger plukkes som event-tittel.
* Fiks: BIM Verdi-events som "Oppdatering om Bygg.Chat" (4. juni 2026), "ByggChat ALFA" (29. april 2026) m.fl. fanges nå opp korrekt. Verifisert mot syntetisk BIM Verdi HTML i Node-test.

= 1.9.3 =
* Strengere kilde-attribusjon: matcher kun mot kildens 'lenke' (offisielle nettside), ikke events_url/ical (som ofte peker til Eventbrite, Teams o.l. og kan gi feil match).
* Ny "Event-URL"-kolonne i Arrangementer-admin-lista som viser domenet eventen lenker til – så du kan se direkte hvor hver auto-generert event faktisk peker, og endre kilde-tilknytningen om nødvendig.

= 1.9.2 =
* Fiks: Events tilskrives nå riktig kilde basert på event-URL-domenet, ikke siden de ble skannet fra. F.eks. en NHO-event som lenkes fra BIM Verdi-siden blir nå korrekt tagget med NHO som arrangør.
* Hvis den faktiske kilden er deaktivert, opprettes/vises ikke eventen.
* Ny knapp "Re-attribuer events fra URL-domene" som korrigerer eksisterende auto-genererte events retroaktivt.
* Liste-visningen overstyrer kilde basert på URL-domene ved rendring, så feilattribuerte events vises riktig uten re-attribuer.

= 1.9.1 =
* Skanneren forstår nå forkortede månednavn (Jan, Feb, Mar, Apr, May/Mai, Jun, Jul, Aug, Sep/Sept, Okt/Oct, Nov, Des/Dec) i tillegg til fulle norske navn.
* Hvis året mangler i dato-teksten, hentes det fra YYYYMMDD-mønster i event-URL-en (typisk for bimverdi.no/arrangement/20260604-…), eller fra inneværende/neste år.
* Fanger nå opp events fra bimverdi.no/arrangement der dato vises som "04 Jun" eller "29 Apr 2026".

= 1.9.0 =
* Liste-visningen viser nå Arrangør (kilde-navn) og Sted, med 💻 Digital-markør for nettbaserte events (Teams, Zoom, webinarer, streaming osv.) og 📍 for fysiske steder.
* Bransje- og Type-tags fjernet fra liste-visningen for renere oppsett.

= 1.8.5 =
* Fiks: Sortering på Navn (og øvrige kolonner) skrevet om til selvstendig logikk. Knappene og overskriftene sorterer nå direkte mot tbody, uten å proxye gjennom hverandre. Testet i node.js mot simulert tabell.

= 1.8.4 =
* Fiks: Events fra kilder som er deaktivert (Aktiv-haken fjernet) vises ikke lenger i kalenderen eller i Arrangementer-admin-lista. Manuelle events uten tilknyttet kilde vises alltid.

= 1.8.3 =
* De to knappene "Tøm cache og hent iCal-feeds nå" og "Skann events fra nettsidene" er slått sammen til én knapp "Hent alle events nå" som gjør begge operasjoner.

= 1.8.2 =
* Fiks: HTML-fallback-parseren håndterer nå ./-relative hrefs (som buildingsmart.no/arrangementer bruker) og finner event-kort mer pålitelig ved å lete etter første forelder med en norsk dato.
* Fiks: Regex-delimiter byttet fra | til # for å unngå konflikt med alternation-tegn.

= 1.8.1 =
* Tydelige sorteringsknapper for Aktiv, Kategori og Navn over kilder-tabellen. Klikk én gang for stigende, igjen for synkende.

= 1.8.0 =
* Skanneren har fått en HTML-mønster-fallback. Brukes når en kilde verken har JSON-LD Event-schema eller iCal-lenke. Plukker opp event-kort med norsk dato (f.eks. Framer-sider som buildingsmart.no/arrangementer).

= 1.7.1 =
* Fiks: Lenke (nettsted) for BIM Verdi-deltakere går nå til selskapets faktiske nettside (hentet fra hver BIM Verdi-profil).
* Ny knapp "Fiks Lenke (nettsted) for BIM Verdi-kilder" – oppdaterer eksisterende kilder hvor lenken peker til bimverdi.no/deltakere/.

= 1.7.0 =
* Ny knapp "Legg til BIM Verdi-deltakere som kilder" – legger til ~38 deltakere fra bimverdi.no/deltakere/ med kategori "BIM Verdi – [bransje]" (matcher på navn, hopper over de som allerede finnes).

= 1.6.1 =
* Klikkbar sortering i kilder-tabellens kolonneoverskrifter (Aktiv, Kategori, Navn, Lenke, Events-URL, iCal-URL, Bransje, Type, Sted). Pil viser sorteringsretning.

= 1.6.0 =
* Standardlisten med 47 kilder har nå forhåndsutfylt Events-URL der den er kjent (over 30 av kildene).
* Ny knapp "Fyll inn Events-URL fra standardlisten" – setter inn URL-er på eksisterende kilder uten å overskrive verdier du har fylt inn selv.

= 1.5.1 =
* Fiks: Skann-knappen, events_url-kolonnen og lagring av events_url manglet i v1.5.0 admin-siden. Alle på plass nå.

= 1.5.0 =
* Nytt felt "Events-URL" pr. kilde – peker til organisasjonens arrangement-/eventside.
* Ny knapp "Skann events fra nettsidene" som henter automatisk fra hver kilde med Events-URL.
* Skanneren leser JSON-LD Event-schema og oppdager iCal-lenker i HTML. Funnet event opprettes som CPT-arrangement med stabil UID for å hindre duplikater ved gjentatte skann.

= 1.4.1 =
* Fiks: Søkefeltet i admin-tabellen leser nå inn input-verdier og valgte select-tekster (tidligere leste det bare textContent som var tomt for input-elementer).

= 1.4.0 =
* Ny seksjon "Arrangementer" under BAE Kalender-menyen: legg til arrangementer manuelt med dato, sted, lenke, kilde, bransje, type og farge.
* Arrangementer kobles til en kilde (arver farge/bransje/type som standard) og vises i kalenderen sammen med iCal-events.
* Egen kolonne-visning i admin-listen med start, sted, kilde og bransje.

= 1.3.1 =
* Alfabetisk sortering også i frontend-kildelisten – innenfor hver kategori sorteres navn naturlig.

= 1.3.0 =
* Visningsvalg i toolbar: Kalender, Liste eller Begge. Husker brukerens valg via localStorage.
* Shortcode-attributt `visning="kalender|liste|begge"` og tilsvarende valg i Gutenberg-blokken.

= 1.2.1 =
* Auto-laster standardlista med kilder første gang admin-sida åpnes med tom liste.
* Viser plugin-versjon i admin-overskriften.

= 1.2.0 =
* Redigerbar kildeliste i admin med kategori, navn, lenke (nettsted), iCal-URL og bransje/type/sted.
* Standardliste med ~47 norske aktører innen bygg, anlegg, eiendom, BIM, bærekraft, forskning og smarte byer.
* Ny shortcode `[bae_kilder]` for å vise kildelista gruppert etter kategori.
* Søk og scroll-bar tabell i admin for enklere håndtering av mange kilder.
* "Last inn standardkilder"-knapp.
* Migrasjon fra v1.0/v1.1 feed-format til ny kildemodell.

= 1.1.0 =
* Eget menypunkt i venstre admin-meny.
* Egen Gutenberg-blokk "BAE Kalender".

= 1.0.0 =
* Første versjon.
