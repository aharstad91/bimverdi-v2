=== Støtteordninger BAE ===
Contributors: bimverdi
Tags: finansiering, utlysninger, BAE, forskning, innovasjon
Requires at least: 5.8
Tested up to: 6.8
Requires PHP: 7.2
Stable tag: 2.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Sorterbar oversikt over finansieringsmuligheter og utlysninger av forsknings- og innovasjonsmidler for BAE-næringen (bygg, anlegg, eiendom).

== Beskrivelse ==

Plugin-en gir en filtrerbar og sorterbar oversikt over relevante finansieringsordninger for bygg-, anleggs- og eiendomsnæringen – med vekt på miljø, bærekraft, digitalisering, modellering, BIM og KI.

For hver ordning vises: utlyser, virkemiddel/utlysning, ramme i MNOK, søknadsfrist og status, hvem som kan søke, og direktelenke til den offisielle utlysningen.

Brukeren kan filtrere på område, tema og status med avkrysningsbokser (flervalg – velg gjerne flere samtidig), søke i fritekst, og sortere ved å klikke på kolonneoverskriftene. Knappen "Nullstill filtre" tømmer alle valg.

== Installasjon ==

1. Gå til Programtillegg -> Legg til ny -> Last opp programtillegg i WordPress-admin.
2. Last opp stotteordninger-bae.zip og klikk "Installer nå".
3. Aktiver plugin-en.
4. Legg til en Kortkode-blokk (Shortcode) på en side og skriv inn [stotteordninger_bae].

== Bruk / shortcode ==

Standard:
[stotteordninger_bae]

Forhåndskryss av et område:
[stotteordninger_bae omrade="Norsk"]

Forhåndskryss av et tema:
[stotteordninger_bae tema="BIM"]

Egendefinert "sist oppdatert"-dato:
[stotteordninger_bae oppdatert="31.05.2026"]

== Redigere listen over ordninger ==

All data ligger i filen includes/data.php. Hver ordning er en oppføring med felter for
navn, utlyser, område, tema, beløp, frist, status, hvem som kan søke, lenke og beskrivelse.
Detaljerte forklaringer på hvert felt står øverst i filen.

== Endringslogg ==

= 2.0.0 =
* Trygg, minimal versjon: Gutenberg-blokken er fjernet helt. Pluginen registrerer ingen
  kode på "init" og kjører ingenting i wp-admin, så den kan ikke ta ned nettstedet.
  Oversikten settes inn med shortcoden [stotteordninger_bae]. Visningen er pakket i
  feilhåndtering. Innloggingssperre på kildelenker og versjonsvisning beholdt.

= 1.5.0 =
* Robusthet/sikkerhet: blokk-registreringen kjører nå bare når WordPress (>= 5.8) faktisk
  støtter den, med fil- og feilsjekk, og hele visningen er pakket i feilhåndtering. En feil
  i plugin-en kan dermed ikke lenger gi "kritisk feil" eller ta ned nettstedet – i verste
  fall vises ingenting, mens resten av siden fungerer. Shortcoden virker uavhengig av blokken.

= 1.4.0 =
* Versjonsnummeret vises nå nederst i oversikten, slik at man enkelt ser hvilken
  versjon av plugin-en som kjører. Hentes automatisk fra plugin-versjonen.

= 1.3.0 =
* Lagt til en søkbar Gutenberg-blokk ("Støtteordninger BAE") i tillegg til shortcoden.
  Blokken er server-rendret og no-build (krever ingen kompilering), og viser samme
  oversikt og data. I editoren vises en enkel plassholder; tabellen vises på publisert side.

= 1.2.0 =
* Kildelenken til hver utlysning krever nå innlogging. Ikke-innloggede ser "Logg inn for
  å se utlysning" (peker til WordPress-innlogging med retur til siden), og selve URL-en
  eksponeres ikke i sidekoden for utloggede. Innloggede ser lenken som vanlig.

= 1.1.0 =
* Filtrene for område, tema og status er endret fra nedtrekksmeny til avkrysningsbokser,
  slik at flere verdier kan velges samtidig (flervalg). Lagt til "Nullstill filtre"-knapp.

= 1.0.0 =
* Første versjon. 15 ordninger fra Forskningsrådet, Innovasjon Norge, Enova, Regionale
  forskningsfond, EU (Horizon Europe / Built4People, Digital Europe), Nordic Innovation
  og Interreg. Filtrering på område/tema/status, fritekstsøk og kolonnesortering.
