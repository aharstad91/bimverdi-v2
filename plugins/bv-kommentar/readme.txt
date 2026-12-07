=== BV-kommentar ===
Versjon: 0.6.0
Krever: WordPress 6.4+, PHP 7.4+

Lar innloggede brukere som er koblet til et foretak, markere ord og avsnitt på
publiserte sider og innlegg og legge inn kommentarer med svar i tråder, omtrent
som i Word.

== Tilgang ==
- Innlogget og koblet til et foretak (bimverdi_user_has_company(), gratisforetak
  teller): ser og skriver kommentarer.
- Alle andre ser hvilken tekst som er kommentert (stiplet utheving) og hvor mange
  kommentarer det er, men ikke hva som er skrevet eller av hvem. Panelet forklarer
  hva som skal til:
  - utlogget: «Logg inn» (tilbake til siden) og «Registrer deg»
  - innlogget uten foretak: «Koble til foretak» (/min-side/foretak/)
- Innloggede uten foretak kan også markere tekst og skrive kommentaren. Ved «Koble til
  foretak og lagre» tas teksten vare på (i nettleseren), brukeren kobler seg til et
  foretak og sendes tilbake til avsnittet med kommentaren klar til å lagres.
  Utloggede får «Logg inn og lagre» på samme måte.
- Sider uten åpne kommentarer laster ingenting ekstra for utloggede.

== Tilbake til avsnittet ==
Lenken /?bvk_connect=1&bvk_return=<adresse> fører brukeren gjennom innlogging og
foretakskobling. Adressen huskes på brukeren (i 7 dager), og etter koblingen sendes
brukeren tilbake ved neste sidevisning. /min-side/oppgrader avbrytes ikke.
- Merk: for utloggede kan en bufret side vise gammel status til bufferen fornyes.

== Bruk ==
1. Marker tekst på siden. Knappen «Kommenter» dukker opp.
2. Skriv kommentaren og trykk Lagre (eller Ctrl/Cmd + Enter).
3. Den flytende knappen nederst til høyre viser antall åpne tråder og åpner panelet.
4. Klikk på en utheving for å åpne tråden. I panelet kan du svare, redigere,
   slette og merke tråder som løst.

== @-omtale ==
Virker likt på alle innholdstyper. Skriv @ og minst to bokstaver av et navn i en kommentar eller et svar. Velg brukeren
med musa, piltastene + Enter eller Tab. Den som blir nevnt:
- får e-post med sitatet, kommentaren og en lenke rett til tråden
- ser navnet sitt uthevet i tråden
- får e-post om senere svar i tråden
- ser tråden selv om synligheten er satt til «bare egne»
- er hen ikke koblet til et foretak, står det i forslaget, og e-posten forklarer at
  kontoen må kobles til et foretak. Lenken fører gjennom innlogging og foretakskobling
  og tilbake til tråden (kan slås av i innstillingene)
Forslagene viser bare navn og profilbilde, og bare for brukere som selv kan
kommentere siden. Fjernes navnet ved redigering, fjernes også omtalen. Legges en ny
omtale til ved redigering, varsles bare den nye.

== Regler ==
- Alle kan redigere og slette egne kommentarer.
- Den som startet tråden, og redaktører, kan merke den som løst.
- En tråd med svar fra andre kan bare slettes av redaktører.
- Et nytt svar gjenåpner en løst tråd.
- Hvis teksten på siden endres slik at sitatet ikke finnes lenger, vises tråden
  fortsatt i panelet med en merknad.

== Innholdstyper på bimverdi.no ==
Slås på automatisk når de finnes: bv_pilot_prosjekt (/prosjekt/), verktoy (/verktoy/),
arrangement (/arrangement/) og kunnskapskilde (/kunnskapskilder/), i tillegg til
sider og innlegg. Bare hovedkolonnen kan markeres, ikke sidekolonnen:
  verktoy        = .lg\:col-span-2
  kunnskapskilde = .lg\:col-span-2
  arrangement    = .md\:col-span-2
  bv_pilot_prosjekt: automatisk
Kan endres under «Innholdsområde per innholdstype».

== Innstillinger ==
Innstillinger → BV-kommentar: innholdstyper, hvem som kan kommentere (WP-rettighet),
synlighet (alle tråder / bare egne), e-postvarsler, CSS-selektor for
innholdsområdet, og oversikt over alle tråder på nettstedet.

== Teknisk ==
- Egen tabell {prefix}bv_kommentar, så kommentarene blandes ikke med vanlige
  WP-kommentarer, kommentartellere, RSS eller spamfilter.
- REST: /wp-json/bv-kommentar/v1/
- Filtre: bvk_can_comment, bvk_enabled_for_post, bvk_notify_recipients, bvk_rate_limit,
  bvk_user_can_be_mentioned, bvk_mention_candidates, bvk_user_has_company, bvk_teaser_data,
  bvk_root_selector, bvk_return_excluded_paths
- Handlinger: bvk_thread_created, bvk_reply_created, bvk_deleted, bvk_mentioned

== Endringer ==
0.6.0 – E-postvarslene sier hvor kommentaren står, med navnet fra hovedmenyen: «nevnte deg i en kommentar i Prosjekter på «…»».
0.5.0 – Nevn brukere uten foretak, skriv kommentar før foretakskobling, send tilbake til avsnittet etterpå.
0.4.0 – Prosjekter, verktøy, arrangementer og kunnskapskilder slått på, med innholdsområde per innholdstype.
0.3.0 – Krav om foretak. Alle ser at det er kommentert, med beskjed om innlogging/foretak.
0.2.0 – @-omtale med forslag og e-postvarsel. Ny kolonne «mentions» (oppgraderes automatisk).
0.1.0 – Første versjon.
- Elementer med attributtet data-bvk-ignore kan ikke markeres.
