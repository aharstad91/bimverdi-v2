# BV-begrep — begrepsbibliotek for bimverdi.no

Til: Andreas Harstad
Fra: BIM Verdi (Bård)
Gjelder: pluginen **BV-begrep** v0.6.0

## Kort

Pluginen gir et begrepsbibliotek med forkortelser og tekniske begrep. Når et publisert begrep står i en artikkel eller side, lenkes det automatisk til begrepssiden, med kort forklaring i en hjelpeboble. Forklaringene hentes fra en kildeoversikt (**BV-begrepskilder**), der Wikipedia er primærkilde.

## Nytt i 0.6.0

- **48 nye forkortelser** fra en gjennomgang av alle sider, artikler og prosjekter 23.10.2026 (2 539 sider + 11 prosjekter). Eksempler: RAMS, SHA, EXC, NDT, WPS, WPQR, ARK/RIB/RIV/RIE, KU, IG, FKB, GUID, IPN, NVE og KOSTRA. Alle har en kort tekst skrevet av BIM Verdi og publiseres automatisk. TEK er lagt til som variant av TEK17. Firmanavn er utelatt.
- **Ukentlig automatisk sjekk** (WP-Cron, `bvb_ukentlig_skann`). Den finner nye forkortelser med STORE BOKSTAVER i publisert innhold, også i feltene i BV-pilot/prosjekt. Funnene vises under BV-begrep → **Nye forkortelser**, med antall sider og eksempel. «Legg til» lager en kladd og søker etter forklaring. «Ignorer» skjuler forkortelsen for godt. Knappen «Sjekk nå» kjører sjekken manuelt.
- **Til Andreas**: WP-Cron kjører når nettstedet får besøk. Hvis Servebolt bruker systemcron (`DISABLE_WP_CRON`), må `wp-cron.php` kalles jevnlig.

## Nytt i 0.5.9

- **Ingen knapper til forsider.** «Les mer»-knappen vises bare når lenken går til en bestemt side som forklarer begrepet. Lenker til forsider (standard.no, iso.org/obp, lovdata.no …) fjernes, og kilden nevnes som tekst.
- **Direktelenker** for TEK17 (Lovdata FOR-2017-06-19-840), Byggherre (byggherreforskriften), Ferdigattest (plan- og bygningsloven), KF (kommuneloven), ISO 19650 (ISO 19650-1), NS 3456 (standard.no, FDVU) og ByggChat.
- **FDV** har fått en generell tekst skrevet av BIM Verdi, uten kobling til en standard. NS 3456 har eget begrep.
- Kildelinjen skiller mellom «Kilde:» (hentet tekst) og «Skrevet av BIM Verdi, basert på:». Datoen vises på norsk.

## Nytt i 0.5.8

- **Feil forklaringer fjernes**: Ved oppgradering sjekkes alle begrep. En hentet forklaring der kildens tittel ikke stemmer med begrepet, det fulle navnet, søkeordet eller en variant, blir fjernet og lagret som «forkastet treff». Eksempel: FDV → «Bane NOR». Lista vises under Innstillinger.
- **Massehenting lagrer aldri slike treff.** Kolonnen viser «Usikkert treff», og redaktøren ser det forkastede treffet i redigeringsbildet.
- **Generiske BIM Verdi-tekster** for FDV, BAE, PDT, VDC, UE, TE, KI-agent, FM, KF og AR. De fylles inn der forklaringen er tom.

## Nytt i 0.5.7

- **Alle forekomster lenkes**, på alle sider og uten tak (`forste` = 0, `maks` = 0). Eksisterende innstillinger oppdateres ved oppgradering.
- **Begrep med bare fullt navn** (f.eks. UE = «Underentreprenør») regnes som trygge og publiseres automatisk. Det gjelder når ingen hentet kilde er lagret. Hjelpeboblen viser da det fulle navnet. Begrep med tvilsomme Wikipedia-treff (f.eks. PDT) blir fortsatt liggende som kladd.

## Nytt i 0.5.6

- **Standardbetegnelser lenkes som én enhet**, overalt: «NS 3456», «NS&nbsp;3456:2010», «NS3451-2», «NS-EN ISO 19650-1:2018», «EN 1090-2», «ISO/IEC 27001». Gjelder familiene NS, ISO, IEC, EN, CEN, DIN, BS, SS, DS og SN.
- Lenken går til det mest presise publiserte begrepet. Pluginen prøver uten årstall, uten delnummer, og med eller uten NS-/EN-prefiks: NS-EN ISO 19650-1 → ISO 19650. Finnes det ikke, går hele betegnelsen til familiebegrepet (NS, ISO …). Tallet blir aldri stående alene.

## Nytt i 0.5.5

- **Publiser automatisk – bare trygge treff** (standard). Massehenting publiserer en kladd når den har forklaring og enten (a) er et utkast skrevet av BIM Verdi, eller (b) kildens tittel, uten parentes, er lik begrepet, det fulle navnet, teksten i parentesen eller søkeordet. Treff som «PDT» → en annen Wikipedia-artikkel blir liggende som kladd.
- Knappen **«Publiser trygge treff nå»** går gjennom kladdene som allerede har forklaring. Ved oppgradering kjøres dette automatisk én gang.
- Henter du for ett og ett begrep, publiseres det ikke automatisk. Redaktøren bestemmer når det lagres.

## Nytt i 0.5.4

- **Lenking uavhengig av temaet**: Ingen begrep ble lenket på bimverdi.no, verken i artikler eller prosjekter. Temaets maler skriver ut tekst og felt utenom `the_content` eller utenom WordPress-løkken. Pluginen lenker nå hele hovedinnholdet (`<main>`, eller `<article>` hvis `<main>` mangler) på enkeltsider av valgte typer, via output-buffer på `template_redirect`. Innstillingen «Lenk i hele hovedinnholdet» er på som standard.
- **Ny lenkemotor**: Bare tekst mellom tagger endres. HTML-en bygges ikke om, så Alpine/Vue-attributter, skript og skjema blir urørt. Den hopper over lenker, overskrifter, kode, knapper, skjema, `nav`, `header`, `footer`, `aside` og `.bvb-ingen`. Begrep skrevet med `&nbsp;` (som «NS&nbsp;3456») treffes også.
- `the_content`-filteret krever ikke lenger `in_the_loop()`. Det lenker bare innholdet til siden som vises.
- **Til Andreas**: Elementer som ikke skal lenkes, f.eks. kort, menyer i hovedinnholdet eller forfatterboks, kan få klassen `bvb-ingen`.

## Nytt i 0.5.3

- **Prosjekter lenkes**: Innholdstypen `bv_pilot_prosjekt` (/prosjekt/…) er lagt til. Innstillingene viser nå også typer som har egne sider uten å være «offentlige».
- **Lenking kjører sent** (`the_content` prioritet 99), så felt som BV-pilot/prosjekt legger inn i innholdet også får lenker. Eksisterende begrepslenker telles med, så det blir ikke dobbeltlenker ved flere gjennomkjøringer.
- **Feil rettet**: «Aldri lenk» kunne bli lagret som teksten «Array». Feilen er rettet, og «BIM Verdi» legges tilbake som unntak.
- **Nye begrep** fra prosjektet om FDV-innhenting: UE (underentreprenør), TE (totalentreprenør) og KI-agent. BH er lagt til som variant av Byggherre.
- **Til Andreas**: /prosjekt/…-sidene bruker temaets standardmal, med sidefelt og «Les mer». Temaet trenger en `single-bv_pilot_prosjekt.php`.

## Nytt i 0.5.2

- 6 begrep fra registreringen «Automatisk klassifisering av BIM-modell med ByggChat» på /prosjekter-og-piloter/: NS 3457-3, NS 3457-7, MCP, Revit, Mengdeuttak og ByggChat (med BusyBIM som variant).
- Ny kilde: BIM Verdi (egne sider), som brukes for ByggChat.
- Registreringene vises på sider med kortkode, så de får begrepslenker gjennom lenkingen for `page`. Feltene i redigeringsskjemaet lenkes ikke.

## Nytt i 0.5.1

- **Feil rettet**: Hentingen søkte med hele det fulle navnet, parentes inkludert, og fant ingenting. Nå prøves eget søkeord, fullt navn uten parentes, teksten i parentesen og tittelen, i den rekkefølgen. Begrep som feilet, prøves på nytt ved neste massehenting.
- **Utkast med kilde** for 12 begrep uten åpen kilde: MMI, LOD, LOIN, TFM, COBie, NS 3451, TEK17, ISO 19650, NOBB, EPD, Byggherre og Ferdigattest. Utkastene er skrevet av BIM Verdi og lenker til kilden. De fylles bare inn der forklaringen er tom.
- **Opprydding**: Like titler i kilder og begrep ryddes automatisk. Én beholdes, og resten flyttes til papirkurven. Oppstarten er dessuten gjort trygg mot å kjøres flere ganger, så det ikke blir nye dobbeltoppføringer.
- **3 nye kilder**: MMI-publikasjonen (EBA, RIF, Arkitektbedriftene), BIMForum (LOD) og NIBS (COBie).

## Nytt i 0.5.0

- **Gjennomgang av bimverdi.no** (16.10.2026): Alt innhold i REST-API-et er lest, 2 433 sider totalt (pages 43, artikkel 44, verktoy 1 949, arrangement 140, kunnskapskilde 239, theme_group 6, demo 12). Det ga 50 nye begrep, som legges inn som kladd. Se BV-begrep-funn.md.
- **Lenking i alle innholdstyper**: Standardlista og eksisterende innstillinger utvides med `artikkel`, `arrangement`, `verktoy`, `kunnskapskilde` og `page`. NB: Artiklene ligger i typen `artikkel`, ikke `post`.
- **7 nye kilder**: Anskaffelser.no (DFØ), Byggtjeneste – NOBB, GS1 Norway, Miljødirektoratet, Datatilsynet, Arbeidstilsynet og Forskningsrådet.
- **Nye varianter**: KI ← «AI» (står på 266 sider), LLM ← «språkmodell», ISO 19650 ← «ISO19650», NS 3451 ← «NS3451».
- **Til Andreas**: Sjekk at temaets maler for `artikkel`, `arrangement` og `verktoy` skriver ut innholdet med `the_content()`. Hvis ikke, bruk `bvb_lenk( $html )`, ellers blir det ingen begrepslenker.

## Nytt i 0.4.0

- **Felles datakatalog (data.norge.no) som kilde med automatisk henting.** Søk: `POST https://search.api.fellesdatakatalog.digdir.no/search/concepts` med `{"query": "...", "pagination": {...}}`. Definisjon som mangler hentes fra `resource.api.fellesdatakatalog.digdir.no/v1/concepts/{id}`. Ingen nøkkel trengs.
- **Begrensning**: API-et tillater 10 kall i minuttet. Svar caches i ett døgn, og kildens prioritet (50) gjør at den sjelden brukes ved massehenting. Digdir sier API-et er laget for intern bruk og kan endres. Feltnavnene håndteres derfor defensivt.
- **Velger i wp-admin** som for bSDD. Trefflista viser hvilken virksomhet som har definert begrepet, for eksempel DiBK eller Kartverket.
- **Begrepssiden** viser «Se definisjonen på data.norge.no ↗».
- **Eksempelbegrep «Ferdigattest»** (kladd, med Felles datakatalog som foretrukket kilde).
- **Oppgradering** skjer trinnvis per versjon, så slettede eksempelbegrep blir ikke lagt inn på nytt.

## Nytt i 0.3.0

- **bSDD som kilde med automatisk henting** (`api.bsdd.buildingsmart.org`: `TextSearch/v2`, med `Class/Search/v1`, `Class/v1` og `Property/v5` som reserve). Søket går på tvers av alle ordbøker (IFC, Uniclass, ETIM, nasjonale ordbøker).
- **Velger i wp-admin**: Når redaktøren henter fra bSDD, vises en treffliste med navn, type, ordbok og definisjon, og knappene «Bruk denne» og «Åpne i bSDD».
- **Foretrukket kilde**: Er kilden på et begrep satt til bSDD, brukes bSDD også ved massehenting.
- **Eksempelbegrep «Branndør»** (kladd). Søkeord: «fire door». Varianter: branndører, branndøra, branndøren, branndørene.
- **Begrepssiden** viser «Se definisjonen i bSDD ↗» og navnet på ordboken.
- **Oppgradering** kjøres automatisk én gang: bSDD-kilden får metode `bsdd` og prioritet 45.
- Treff fra bSDD caches i ett døgn. Feltnavnene i API-svaret håndteres defensivt og bør sjekkes mot ekte svar.

## Nytt i 0.2.0

- **Egne sidemaler** for /begrep/, /begrep/{slug}/ og /begrep-kategori/{slug}/. Temaet viste før begrepet som et listekort der «Les mer» pekte til samme side.
- **Begrepsside**: brødsmule, kategori, fullt navn, forklaring og knappene «Les hele artikkelen hos Wikipedia ↗», «Alle begrep», «Kopier lenke» og «Foreslå forbedring». Seksjonene «Brukt i» og «Relaterte begrep», og søkefelt nederst.
- **Begrepsliste**: søk, kategorifilter, A–Å-hopp, teller («Viser 3 av 25»), «Les mer →» på hver rad og en melding når søket gir null treff, med «Foreslå et nytt begrep».
- **Hjelpeboble i artikler**: vises ved hover eller tastaturfokus, med lenken «Les mer om BCF →». På mobil viser første trykk boblen, og «Les mer» åpner siden. Esc lukker.
- **Innstilling** «Forslag sendes til» (e-post eller skjema-URL). Står den tom, skjules forslagsknappene.

## Hva pluginen lager

- Innholdstype `bv_begrep` med arkiv på **/begrep/** og enkeltsider på **/begrep/{slug}/**.
- Kategori `bv_begrep_kategori` (openBIM, Standarder, Regelverk, Bærekraft, Digitalisering, Prosess).
- Innholdstype `bv_begrepskilde` (ikke offentlig) = kildeoversikten. 22 kilder legges inn ved aktivering.
- 25 vanlige begrep (BIM, IFC, IDS, BCF, bSDD, ISO 19650, MMI, TFM, TEK17 …) legges inn som **kladd**.

## Arbeidsflyt for redaktør

1. **BV-begrep → Innstillinger → Hent forklaringer nå** (15 per klikk), eller `wp bv-begrep hent`.
2. Åpne hvert begrep, sjekk at treffet gjelder riktig begrep, rett teksten, publiser.
3. Bare publiserte begrep lenkes.

Henting prøver kildene i prioritert rekkefølge: Wikipedia bokmål → nynorsk → engelsk → Store norske leksikon. De øvrige kildene er manuelle (lenke + egen tekst), fordi innholdet er opphavsrettslig beskyttet.

## Lenkeregler

- Lenker bare i ren tekst. Aldri i lenker, overskrifter, `code`/`pre`, knapper, `nav`, eller elementer med klassen `.bvb-ingen`.
- Bare første forekomst per side (kan endres). Maks 15 lenker per side (kan endres).
- Forkortelser skiller store/små bokstaver («KI» lenkes, «ki» ikke).
- Lengste treff vinner: «ISO 19650» før «ISO». Unntaksliste hindrer at «BIM» i «BIM Verdi» lenkes.
- Per innlegg kan lenking slås av i sideboksen «BV-begrep».
- Innholdstyper velges under Innstillinger (standard: innlegg, sider, begrep). Legg til verktøy/kunnskapskilder der.

## Integrasjon i bimverdi-theme

**Innhold utenfor `the_content`** (ACF-felt, egne maler) — kjør gjennom lenkeren:

```php
if ( function_exists( 'bvb_lenk' ) ) {
    echo bvb_lenk( $html );
}
```

**Maler**: Pluginen har egne maler som bruker `get_header()`/`get_footer()`. Vil du style dem i Tailwind, kopier `templates/*.php` til temaet. Temaets `single-bv_begrep.php`, `archive-bv_begrep.php` eller `taxonomy-bv_begrep_kategori.php` vinner alltid. Enkeltsiden kan bygges med `BVB_Frontend::render_enkelt( $post )`.

**Hvis temaet har egen ruter** (som for min-side) som går utenom `template_include`, må /begrep/ slippes gjennom til WordPress.

**Meny**: Legg «Begrep» under «Kunnskap» med lenke til /begrep/.

**Kortkoder**

- `[bv_begrepsliste]` — A–Å med søk og kategorifilter. Valgfritt `kategori="openbim"`, `sok="nei"`, `filter="nei"`.
- `[bv_begrepskilder]` — tabell over kildene.

**Styling**: stilarket har handle `bvb` (klasser med `bvb-`-prefiks). Slå av under Innstillinger eller:

```php
add_action( 'wp_enqueue_scripts', fn() => wp_dequeue_style( 'bvb' ), 20 );
```

Farger: overstyr `--bvb-aksent` og `--bvb-aksent-mork`. Markup: `a.bvb-term[data-bvb-tip]` (hjelpeboble `.bvb-pop` via JS), `.bvb-knapp`, `.bvb-chip`, `.bvb-liste`, `.bvb-rad`, `table.bvb-table`, `.bvb-kilde`.

**Filter**: `bvb_post_types` for å styre innholdstyper fra temaet.

## Lisens og kildeangivelse

Wikipedia-tekst er CC BY-SA 4.0. Pluginen viser alltid kilde, lenke, lisens og hentedato nederst på begrepssiden. Ikke fjern denne linjen i egne maler.

## Bør testes

- SNL-API-et (`snl.no/api/v1/search`): feltnavnene håndteres defensivt, men bør sjekkes mot et ekte svar.
- Ytelse med mange begrep (flere hundre er greit; mønsteret caches i en transient).
- Utseende på hjelpeboble på mobil (vises ved fokus/hover).

## API-referanse

| Funksjon | Returnerer |
|---|---|
| `bvb_lenk( $html, $self_id = 0 )` | HTML med begrepslenker |
| `bvb_begrep_url()` | adressen til /begrep/ |
| `bvb_settings()` | innstillinger med standardverdier |
| `BVB_Sources::all( $metode = null )` | kildeoversikten, sortert etter prioritet |
| `BVB_Fetcher::fetch( $sokeord )` | forslag til forklaring eller WP_Error |

Alle funksjoner er trygge bak `function_exists()`.
