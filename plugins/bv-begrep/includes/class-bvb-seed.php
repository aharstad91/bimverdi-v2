<?php
defined( 'ABSPATH' ) || exit;

/**
 * Startinnhold: kildeoversikten (publisert) og et sett vanlige begrep (som kladd).
 * Kjøres én gang ved aktivering.
 */
class BVB_Seed {

	public static function run() {
		if ( get_option( 'bvb_seeded' ) ) {
			return;
		}
		foreach ( self::kildeliste() as $k ) {
			self::sett_kilde( $k[0] );
		}
		foreach ( self::begrepsliste() as $b ) {
			self::sikre_begrep( $b[0] );
		}
		self::legg_inn_utkast();
		update_option( 'bvb_seeded', BVB_VERSION, false );
		update_option( 'bvb_db', BVB_VERSION, false );
	}

	/** navn, url, område, type, metode, wiki-språk, prioritet, lisens, beskrivelse */
	public static function kildeliste() {
		$lenk = 'Opphavsrett – lenk, ikke kopier';
		return [
			[ 'Wikipedia (bokmål/riksmål)', 'https://no.wikipedia.org', 'Generelt leksikon', 'primær', 'wikipedia', 'no', 10, 'CC BY-SA 4.0', 'Primærkilde. Hentes automatisk via Wikipedias åpne API.' ],
			[ 'Wikipedia (nynorsk)', 'https://nn.wikipedia.org', 'Generelt leksikon', 'primær', 'wikipedia', 'nn', 20, 'CC BY-SA 4.0', 'Primærkilde når artikkelen ikke finnes på bokmål.' ],
			[ 'Wikipedia (engelsk)', 'https://en.wikipedia.org', 'Generelt leksikon', 'primær', 'wikipedia', 'en', 30, 'CC BY-SA 4.0', 'Primærkilde for internasjonale fagbegrep uten norsk artikkel.' ],
			[ 'Store norske leksikon', 'https://snl.no', 'Generelt leksikon', 'sekundær', 'snl', '', 40, 'CC BY-SA 3.0 (de fleste artikler – sjekk hver artikkel)', 'Redigert norsk leksikon med fagansvarlige. Hentes automatisk via snl.no/api.' ],
			[ 'buildingSMART Norge', 'https://buildingsmart.no', 'openBIM', 'sekundær', 'manuell', '', 50, $lenk, 'Norsk avdeling av buildingSMART International. Forklarer openBIM, IFC, IDS, BCF og bSDD.' ],
			[ 'buildingSMART International', 'https://www.buildingsmart.org', 'openBIM', 'sekundær', 'manuell', '', 51, $lenk, 'Eier og forvalter openBIM-standardene. Offisielle definisjoner.' ],
			[ 'buildingSMART Data Dictionary (bSDD)', 'https://search.bsdd.buildingsmart.org', 'openBIM', 'sekundær', 'bsdd', '', 45, 'Tilhører utgiveren av hver ordbok i bSDD', 'Definisjoner av bygningsdeler, produkter og egenskaper fra IFC, ETIM, Uniclass og nasjonale ordbøker. Hentes automatisk via bSDD-API-et.' ],
			[ 'ISO Online Browsing Platform', 'https://www.iso.org/obp', 'Standarder', 'sekundær', 'manuell', '', 60, $lenk, 'Gratis innsyn i termer og definisjoner i ISO-standarder, f.eks. ISO 19650 og ISO 12006.' ],
			[ 'Standard Norge', 'https://www.standard.no', 'Standarder', 'sekundær', 'manuell', '', 61, $lenk, 'Norske standarder, f.eks. NS 3451, NS 3420 og NS 8360.' ],
			[ 'Direktoratet for byggkvalitet (DiBK)', 'https://www.dibk.no', 'Regelverk', 'sekundær', 'manuell', '', 70, $lenk, 'Byggteknisk forskrift (TEK17) med veiledning, byggesak og digitalisering.' ],
			[ 'Lovdata', 'https://lovdata.no', 'Regelverk', 'sekundær', 'manuell', '', 71, 'Lover og forskrifter er fritt tilgjengelige', 'Plan- og bygningsloven, TEK17, SAK10 og annet regelverk.' ],
			[ 'SINTEF Byggforsk – Byggforskserien', 'https://www.byggforsk.no', 'Byggteknikk', 'sekundær', 'manuell', '', 72, $lenk, 'Anvisninger og fagstoff om byggteknikk. Deler krever abonnement.' ],
			[ 'Statsbygg', 'https://www.statsbygg.no', 'Byggherre', 'sekundær', 'manuell', '', 73, $lenk, 'BIM-krav (SIMBA) og veiledere for statlige byggeprosjekter.' ],
			[ 'Statens vegvesen', 'https://www.vegvesen.no', 'Anlegg', 'sekundær', 'manuell', '', 74, $lenk, 'Håndbøker og krav for veg og anlegg, bl.a. modellbasert prosjektering.' ],
			[ 'Digitaliseringsdirektoratet (Digdir)', 'https://www.digdir.no', 'Digitalisering', 'sekundær', 'manuell', '', 80, $lenk, 'Veiledere for KI, datadeling og digitalisering i offentlig sektor.' ],
			[ 'Felles datakatalog – begrepskatalog', 'https://data.norge.no/concepts', 'Offentlig forvaltning', 'sekundær', 'datakatalog', '', 50, 'Definert av utgivende offentlig virksomhet', 'Begrep og definisjoner fra norske offentlige virksomheter, f.eks. DiBK og Kartverket. Hentes automatisk via data.norge.no.' ],
			[ 'Grønn Byggallianse', 'https://byggalliansen.no', 'Bærekraft', 'sekundær', 'manuell', '', 82, $lenk, 'BREEAM-NOR og bærekraftig bygging.' ],
			[ 'EPD-Norge', 'https://www.epd-norge.no', 'Bærekraft', 'sekundær', 'manuell', '', 83, $lenk, 'Miljødeklarasjoner (EPD) for byggevarer.' ],
			[ 'Anskaffelser.no (DFØ)', 'https://anskaffelser.no', 'Anskaffelser', 'sekundær', 'manuell', '', 75, $lenk, 'Veiledning om offentlige anskaffelser, Doffin og CPV-koder. Drives av Direktoratet for forvaltning og økonomistyring.' ],
			[ 'Byggtjeneste – NOBB', 'https://byggtjeneste.no', 'Produktdata', 'sekundær', 'manuell', '', 76, $lenk, 'Norsk byggevaredatabase (NOBB) og produktdata for byggevarer.' ],
			[ 'GS1 Norway', 'https://www.gs1.no', 'Produktdata', 'sekundær', 'manuell', '', 77, $lenk, 'Standarder for produktidentifikasjon, bl.a. GTIN og strekkoder.' ],
			[ 'Miljødirektoratet', 'https://www.miljodirektoratet.no', 'Bærekraft', 'sekundær', 'manuell', '', 84, $lenk, 'Klima, avfall, ombruk og sirkulær økonomi.' ],
			[ 'Datatilsynet', 'https://www.datatilsynet.no', 'Regelverk', 'sekundær', 'manuell', '', 85, $lenk, 'Personvern og personvernforordningen (GDPR).' ],
			[ 'Arbeidstilsynet', 'https://www.arbeidstilsynet.no', 'Regelverk', 'sekundær', 'manuell', '', 86, $lenk, 'Helse, miljø og sikkerhet (HMS) i arbeidslivet og på byggeplassen.' ],
			[ 'Forskningsrådet', 'https://www.forskningsradet.no', 'Forskning', 'sekundær', 'manuell', '', 87, $lenk, 'Forskningsprogrammer og ordninger som SFI og IPN.' ],
			[ 'MMI – Modell Modenhets Indeks (EBA, RIF, Arkitektbedriftene)', 'https://www.eba.no/siteassets/bilder/rapporter-og-publikasjoner/mmi-for-samferdsel.pdf', 'BIM', 'sekundær', 'manuell', '', 53, $lenk, 'Norsk veileder for modellmodenhet i BIM. Versjonen for samferdsel er laget sammen med MEF.' ],
			[ 'BIMForum – LOD Specification', 'https://bimforum.org', 'BIM', 'sekundær', 'manuell', '', 54, $lenk, 'Amerikansk spesifikasjon for Level of Development (LOD) i BIM-modeller.' ],
			[ 'NIBS – COBie', 'https://www.nibs.org', 'BIM', 'sekundær', 'manuell', '', 55, $lenk, 'National Institute of Building Sciences forvalter COBie for overlevering av FDV-data.' ],
			[ 'BIM Verdi', 'https://bimverdi.no', 'Nettverk', 'sekundær', 'manuell', '', 95, 'Egen tekst fra BIM Verdi', 'BIM Verdis egne sider om tjenester og prosjekter, f.eks. ByggChat.' ],
			[ 'Termportalen (UiB)', 'https://www.termportalen.no', 'Terminologi', 'sekundær', 'manuell', '', 90, 'Varierer per termbase', 'Norske fagtermer med definisjoner.' ],
			[ 'Ordbøkene (Språkrådet og UiB)', 'https://ordbokene.no', 'Språk', 'sekundær', 'manuell', '', 91, $lenk, 'Bokmålsordboka og Nynorskordboka – rettskriving og betydning.' ],
			[ 'IATE – EUs terminologibase', 'https://iate.europa.eu', 'Terminologi', 'sekundær', 'manuell', '', 92, 'Fri gjenbruk med kildeangivelse', 'Flerspråklige EU-termer. Nyttig for oversettelse av fagbegrep.' ],
			[ 'Wikidata', 'https://www.wikidata.org', 'Lenket data', 'sekundær', 'manuell', '', 93, 'CC0', 'Strukturerte data som knytter samme begrep på tvers av språk.' ],
		];
	}

	/** begrep, fullt navn, skill store/små (1/0), kategori, varianter */
	public static function begrepsliste() {
		return array_merge( [
			[ 'BIM', 'Bygningsinformasjonsmodellering (Building Information Modelling)', 1, 'openBIM', '' ],
			[ 'openBIM', 'openBIM', 0, 'openBIM', 'Open BIM' ],
			[ 'IFC', 'Industry Foundation Classes', 1, 'openBIM', '' ],
			[ 'IDS', 'Information Delivery Specification', 1, 'openBIM', '' ],
			[ 'BCF', 'BIM Collaboration Format', 1, 'openBIM', '' ],
			[ 'bSDD', 'buildingSMART Data Dictionary', 1, 'openBIM', '' ],
			[ 'CDE', 'Common Data Environment', 1, 'Digitalisering', '' ],
			[ 'ISO 19650', 'ISO 19650 – informasjonshåndtering med BIM', 1, 'Standarder', 'NS-EN ISO 19650' ],
			[ 'LOD', 'Level of Development', 1, 'Standarder', '' ],
			[ 'LOIN', 'Level of Information Need', 1, 'Standarder', '' ],
			[ 'MMI', 'Modellmodenhetsindeks', 1, 'Standarder', '' ],
			[ 'COBie', 'Construction Operations Building information exchange', 1, 'openBIM', '' ],
			[ 'NS 3451', 'Bygningsdelstabell', 1, 'Standarder', '' ],
			[ 'TFM', 'Tverrfaglig merkesystem', 1, 'Standarder', '' ],
			[ 'TEK17', 'Byggteknisk forskrift', 1, 'Regelverk', '' ],
			[ 'DiBK', 'Direktoratet for byggkvalitet', 1, 'Regelverk', '' ],
			[ 'EPD', 'Environmental Product Declaration (miljødeklarasjon)', 1, 'Bærekraft', '' ],
			[ 'BREEAM', 'Building Research Establishment Environmental Assessment Method', 1, 'Bærekraft', 'BREEAM-NOR' ],
			[ 'VDC', 'Virtual Design and Construction', 1, 'Prosess', '' ],
			[ 'FDV', 'Forvaltning, drift og vedlikehold', 1, 'Prosess', 'FDVU' ],
			[ 'BAE', 'Bygg, anlegg og eiendom', 1, 'Prosess', '' ],
			[ 'GIS', 'Geografisk informasjonssystem', 1, 'Digitalisering', '' ],
			[ 'KI', 'Kunstig intelligens (AI)', 1, 'Digitalisering', 'AI' ],
			[ 'LLM', 'Large Language Model (stor språkmodell)', 1, 'Digitalisering', 'språkmodell, språkmodeller, store språkmodeller' ],
			[ 'Digital tvilling', 'Digital tvilling (digital twin)', 0, 'Digitalisering', 'digitale tvillinger, digital twin' ],
			[ 'Branndør', 'Fire door', 0, 'Byggteknikk', 'branndører, branndøra, branndøren, branndørene', 'fire door', 'bsdd' ],
			[ 'Ferdigattest', 'Ferdigattest', 0, 'Regelverk', 'ferdigattesten, ferdigattester', 'ferdigattest', 'datakatalog' ],
		], self::funn_050(), self::funn_052(), self::funn_053(), self::funn_060() );
	}

	/**
	 * 0.6.0: forkortelser med store bokstaver funnet ved gjennomgang 23.10.2026
	 * (2 539 sider + 11 prosjekter). Firmanavn er utelatt.
	 */
	public static function funn_060() {
		return [
			[ 'RAMS', 'Reliability, Availability, Maintainability and Safety', 1, 'Prosess', '' ],
			[ 'SHA', 'Sikkerhet, helse og arbeidsmiljø', 1, 'Regelverk', 'SHA-plan' ],
			[ 'SN', 'Standard Norge (prefiks for norske standarddokumenter)', 1, 'Standarder', '' ],
			[ 'TS', 'Teknisk spesifikasjon', 1, 'Standarder', '' ],
			[ 'CEN', 'Den europeiske standardiseringsorganisasjonen (Comité Européen de Normalisation)', 1, 'Standarder', '' ],
			[ 'EXC', 'Utførelsesklasse (Execution Class)', 1, 'Byggteknikk', '' ],
			[ 'NDT', 'Ikke-destruktiv testing (Non-Destructive Testing)', 1, 'Byggteknikk', '' ],
			[ 'WPS', 'Sveiseprosedyrespesifikasjon (Welding Procedure Specification)', 1, 'Byggteknikk', '' ],
			[ 'WPQR', 'Kvalifiseringsprotokoll for sveiseprosedyre (Welding Procedure Qualification Record)', 1, 'Byggteknikk', '' ],
			[ 'IWT', 'Internasjonal sveiseteknolog (International Welding Technologist)', 1, 'Byggteknikk', '' ],
			[ 'ARK', 'Arkitekt (fagdisiplin i byggeprosjekter)', 1, 'Prosess', '' ],
			[ 'RIB', 'Rådgivende ingeniør bygg (konstruksjon)', 1, 'Prosess', '' ],
			[ 'RIV', 'Rådgivende ingeniør VVS', 1, 'Prosess', '' ],
			[ 'RIE', 'Rådgivende ingeniør elektro', 1, 'Prosess', '' ],
			[ 'ITB', 'Integrerte tekniske bygningsinstallasjoner', 1, 'Byggteknikk', '' ],
			[ 'VA', 'Vann og avløp', 1, 'Byggteknikk', '' ],
			[ 'KU', 'Konsekvensutredning', 1, 'Regelverk', 'KU-forskriften' ],
			[ 'IG', 'Igangsettingstillatelse', 1, 'Regelverk', '' ],
			[ 'IPD', 'Integrated Project Delivery (integrert prosjektgjennomføring)', 1, 'Prosess', '' ],
			[ 'BLT', 'Behov – løsning – test (metodikk)', 1, 'Prosess', 'BLT-metodikk' ],
			[ 'NYTEK23', 'Forslag til ny byggteknisk forskrift (2023)', 1, 'Regelverk', 'nyTEK23, NyTEK23' ],
			[ 'FKB', 'Felles kartdatabase', 1, 'Digitalisering', '' ],
			[ 'GML', 'Geography Markup Language', 1, 'Digitalisering', '' ],
			[ 'FGDB', 'File Geodatabase', 1, 'Digitalisering', '' ],
			[ 'CSV', 'Comma-Separated Values (kommaseparerte verdier)', 1, 'Digitalisering', '' ],
			[ 'GUID', 'Globally Unique Identifier (globalt unik ID)', 1, 'Digitalisering', '' ],
			[ 'SLAM', 'Simultaneous Localization and Mapping', 1, 'Digitalisering', '' ],
			[ 'VR', 'Virtuell virkelighet (Virtual Reality)', 1, 'Digitalisering', '' ],
			[ 'ML', 'Maskinlæring (Machine Learning)', 1, 'Digitalisering', '' ],
			[ 'NLP', 'Språkteknologi (Natural Language Processing)', 1, 'Digitalisering', '' ],
			[ 'GPS', 'Global Positioning System (satellittnavigasjon)', 1, 'Digitalisering', '' ],
			[ 'SEO', 'Søkemotoroptimalisering (Search Engine Optimization)', 1, 'Digitalisering', '' ],
			[ 'STEP', 'Standard for the Exchange of Product model data (ISO 10303)', 1, 'Standarder', '' ],
			[ 'SSCC', 'Serial Shipping Container Code', 1, 'Produktdata', '' ],
			[ 'IPN', 'Innovasjonsprosjekt i næringslivet', 1, 'Organisasjoner', 'IPN-søknad' ],
			[ 'NFR', 'Norges forskningsråd', 1, 'Organisasjoner', '' ],
			[ 'EEN', 'Enterprise Europe Network', 1, 'Organisasjoner', '' ],
			[ 'NCP', 'Nasjonalt kontaktpunkt (National Contact Point)', 1, 'Organisasjoner', '' ],
			[ 'NVE', 'Norges vassdrags- og energidirektorat', 1, 'Organisasjoner', '' ],
			[ 'KDD', 'Kommunal- og distriktsdepartementet', 1, 'Organisasjoner', '' ],
			[ 'PBE', 'Plan- og bygningsetaten i Oslo kommune', 1, 'Organisasjoner', '' ],
			[ 'NKF', 'Norsk kommunalteknisk forening', 1, 'Organisasjoner', '' ],
			[ 'NHO', 'Næringslivets Hovedorganisasjon', 1, 'Organisasjoner', '' ],
			[ 'KOSTRA', 'Kommune-Stat-Rapportering', 1, 'Organisasjoner', '' ],
			[ 'RHF', 'Regionalt helseforetak', 1, 'Organisasjoner', '' ],
			[ 'HF', 'Helseforetak', 1, 'Organisasjoner', '' ],
			[ 'FK', 'Fylkeskommune', 1, 'Organisasjoner', '' ],
			[ 'MNOK', 'Millioner kroner', 1, 'Prosess', '' ],
		];
	}

	/** 0.5.3: begrep fra prosjektet «Systematisk innhenting av FDV» (/prosjekt/…ns-3456/). */
	public static function funn_053() {
		return [
			[ 'UE', 'Underentreprenør', 1, 'Prosess', 'underentreprenør, underentreprenører', 'Underentreprenør' ],
			[ 'TE', 'Totalentreprenør', 1, 'Prosess', 'totalentreprenør, totalentreprenøren, totalentreprenører', 'Totalentreprise' ],
			[ 'KI-agent', 'KI-agent (AI-agent)', 0, 'Digitalisering', 'KI-agenter, KI-agenten, AI-agent, AI-agenter', 'AI agent' ],
		];
	}

	/**
	 * 0.5.2: begrep fra registreringen «Automatisk klassifisering av BIM-modell
	 * med ByggChat» på /prosjekter-og-piloter/ (17.10.2026).
	 */
	public static function funn_052() {
		return [
			[ 'NS 3457-3', 'Klassifikasjon av byggverk – Del 3: Bygningstyper', 1, 'Standarder', 'NS 3457-3:2013, NS3457-3', 'NS 3457-3' ],
			[ 'NS 3457-7', 'Klassifikasjon av byggverk – Del 7: Bygningsfunksjonstabell', 1, 'Standarder', 'NS 3457-7:2018, NS3457-7', 'NS 3457-7' ],
			[ 'MCP', 'Model Context Protocol', 1, 'Digitalisering', 'MCP-server, MCP-servere', 'Model Context Protocol' ],
			[ 'Revit', 'Autodesk Revit (BIM-programvare)', 1, 'Digitalisering', 'Autodesk Revit', 'Autodesk Revit' ],
			[ 'Mengdeuttak', 'Mengdeuttak fra BIM-modell', 0, 'Prosess', 'mengdeuttaket, mengdeuttakene', 'mengdeuttak BIM' ],
			[ 'ByggChat', 'ByggChat – BIM Verdis KI-tjeneste for byggenæringen', 1, 'Digitalisering', 'BusyBIM', 'ByggChat' ],
		];
	}

	/**
	 * 0.5.0: begrep funnet ved gjennomgang av bimverdi.no 16.10.2026
	 * (2 433 sider: artikler, sider, verktøy, arrangementer, kunnskapskilder).
	 * Tallet i kommentaren er antall sider der begrepet står.
	 */
	public static function funn_050() {
		return [
			// Forkortelser
			[ 'NS', 'Norsk Standard', 1, 'Standarder', '', 'Standard Norge' ],                                   // 115
			[ 'ISO', 'Den internasjonale standardiseringsorganisasjonen (International Organization for Standardization)', 1, 'Standarder', '', 'International Organization for Standardization' ], // 62
			[ 'AEC', 'Architecture, Engineering and Construction (arkitektur, prosjektering og bygging)', 1, 'Prosess', '', 'Architecture, engineering and construction' ], // 12
			[ 'API', 'Application Programming Interface (programmeringsgrensesnitt)', 1, 'Digitalisering', '', 'Application programming interface' ], // 11
			[ 'BRREG', 'Brønnøysundregistrene', 1, 'Organisasjoner', 'Brønnøysundregistrene', 'Brønnøysundregistrene' ], // 7
			[ 'GS1', 'GS1 – global standard for produktidentifikasjon', 1, 'Produktdata', '', 'GS1' ],          // 7
			[ 'LCA', 'Livsløpsanalyse (Life Cycle Assessment)', 1, 'Bærekraft', 'livsløpsanalyse, livsløpsanalyser', 'Livsløpsanalyse' ], // 7
			[ 'NOBB', 'Norsk byggevaredatabase', 1, 'Produktdata', '', 'NOBB byggevaredatabase' ],              // 6
			[ 'EDI', 'Electronic Data Interchange (elektronisk datautveksling)', 1, 'Digitalisering', '', 'Electronic data interchange' ], // 6
			[ 'CAD', 'Dataassistert konstruksjon (Computer-Aided Design)', 1, 'Digitalisering', '', 'Dataassistert konstruksjon' ], // 6
			[ 'PDT', 'Product Data Template (produktdatamal)', 1, 'Produktdata', 'produktdatamal, produktdatamaler', 'product data template' ], // 6
			[ 'BNL', 'Byggenæringens Landsforening', 1, 'Organisasjoner', 'BNLs', 'Byggenæringens Landsforening' ], // 6
			[ 'Doffin', 'Nasjonal database for offentlige anskaffelser', 1, 'Anskaffelser', '', 'Doffin' ],     // 6
			[ 'CPV', 'Common Procurement Vocabulary (felles klassifisering av offentlige anskaffelser)', 1, 'Anskaffelser', 'CPV-kode, CPV-koder', 'Common Procurement Vocabulary' ], // 5
			[ 'VVS', 'Varme, ventilasjon og sanitær', 1, 'Byggteknikk', '', 'VVS' ],                             // 5
			[ 'XML', 'Extensible Markup Language', 1, 'Digitalisering', '', 'XML' ],                             // 4
			[ 'ERP', 'Enterprise Resource Planning (virksomhetssystem)', 1, 'Digitalisering', 'ERP-system, ERP-systemer', 'Enterprise resource planning' ], // 4
			[ 'HMS', 'Helse, miljø og sikkerhet', 1, 'Prosess', '', 'Helse, miljø og sikkerhet' ],             // 4
			[ 'GPT', 'Generative Pre-trained Transformer', 1, 'Digitalisering', '', 'Generative pre-trained transformer' ], // 4
			[ 'IEC', 'Den internasjonale elektrotekniske kommisjon (International Electrotechnical Commission)', 1, 'Standarder', '', 'International Electrotechnical Commission' ], // 4
			[ 'SAK10', 'Byggesaksforskriften', 1, 'Regelverk', 'byggesaksforskriften', 'Byggesaksforskriften' ], // 4
			[ 'KF', 'Kommunalt foretak', 1, 'Organisasjoner', '', 'Kommunalt foretak' ],                         // 4
			[ 'SMB', 'Små og mellomstore bedrifter', 1, 'Prosess', '', 'Små og mellomstore bedrifter' ],         // 3
			[ 'LCC', 'Livssykluskostnader (Life Cycle Cost)', 1, 'Bærekraft', 'livssykluskostnad, livssykluskostnader', 'Livssykluskostnad' ], // 3
			[ 'RFID', 'Radiofrekvensidentifikasjon', 1, 'Produktdata', '', 'RFID' ],                             // 3
			[ 'FM', 'Facility management (eiendomsforvaltning)', 1, 'Prosess', '', 'Facility management' ],     // 3
			[ 'GTIN', 'Global Trade Item Number', 1, 'Produktdata', 'GTIN-nummer', 'Global Trade Item Number' ], // 3
			[ 'AR', 'Utvidet virkelighet (Augmented Reality)', 1, 'Digitalisering', '', 'Utvidet virkelighet' ], // 3
			[ 'SFI', 'Senter for forskningsdrevet innovasjon', 1, 'Organisasjoner', '', 'Senter for forskningsdrevet innovasjon' ], // 3
			[ 'IoT', 'Tingenes internett (Internet of Things)', 1, 'Digitalisering', 'tingenes internett', 'Tingenes internett' ], // 2
			[ 'GDPR', 'Personvernforordningen (General Data Protection Regulation)', 1, 'Regelverk', 'personvernforordningen', 'Personvernforordningen' ], // 2
			// Standarder
			[ 'NS 3456', 'Dokumentasjon for forvaltning, drift, vedlikehold og utvikling (FDVU)', 1, 'Standarder', 'NS3456', 'NS 3456' ], // 6
			[ 'NS 8360', 'Standard for BIM-objekter (struktur, navngiving og egenskaper)', 1, 'Standarder', 'NS8360', 'NS 8360' ], // 6
			[ 'NS 3457', 'Klassifikasjon av byggverk', 1, 'Standarder', 'NS3457', 'NS 3457' ],                   // 5
			[ 'NS 3720', 'Metode for klimagassberegninger for bygninger', 1, 'Bærekraft', 'NS3720', 'NS 3720' ], // 4
			[ 'NS 8407', 'Alminnelige kontraktsbestemmelser for totalentrepriser', 1, 'Standarder', 'NS8407', 'NS 8407' ], // 2
			[ 'NS-EN 1090', 'Utførelse av stålkonstruksjoner og aluminiumskonstruksjoner', 1, 'Standarder', 'EN 1090', 'EN 1090' ], // 2
			// Organisasjon
			[ 'buildingSMART', 'buildingSMART International og buildingSMART Norge', 1, 'Organisasjoner', 'buildingSMART Norge, buildingSMART International', 'buildingSMART' ], // 11
			// Fagbegrep
			[ 'Ombruk', 'Ombruk av byggevarer og bygningsdeler', 0, 'Bærekraft', 'ombruke, ombrukt, ombrukte, ombrukes, ombruket', 'ombruk byggevarer' ], // 18
			[ 'Byggherre', 'Byggherre', 0, 'Prosess', 'byggherren, byggherrer, byggherrene', 'byggherre', 'datakatalog' ], // 17
			[ 'Klimagassregnskap', 'Klimagassregnskap', 0, 'Bærekraft', 'klimagassregnskapet, klimagassberegning, klimagassberegninger', 'Klimagassregnskap' ], // 14
			[ 'Klassifikasjon', 'Klassifikasjon av byggverk og bygningsdeler', 0, 'Standarder', 'klassifikasjonssystem, klassifikasjonssystemer', 'klassifikasjonssystem byggverk' ], // 10
			[ 'Byggesak', 'Byggesak', 0, 'Regelverk', 'byggesaken, byggesaker, byggesaksbehandling', 'byggesak', 'datakatalog' ], // 6
			[ 'Chatbot', 'Chatbot (samtalerobot)', 0, 'Digitalisering', 'chatboter, chatboten, chatbotene', 'Chatbot' ], // 6
			[ 'Sirkulær økonomi', 'Sirkulær økonomi', 0, 'Bærekraft', 'sirkulærøkonomi', 'Sirkulær økonomi' ],  // 5
			[ 'Maskinlæring', 'Maskinlæring', 0, 'Digitalisering', '', 'Maskinlæring' ],                         // 3
			[ 'Tidligfase', 'Tidligfase i byggeprosjekter', 0, 'Prosess', 'tidligfasen', 'tidligfase byggeprosjekt' ], // 3
			[ 'Generativ KI', 'Generativ kunstig intelligens', 0, 'Digitalisering', 'generativ AI', 'Generativ kunstig intelligens' ], // 2
			[ 'Punktsky', 'Punktsky', 0, 'Digitalisering', 'punktskyer, punktskyen', 'Punktsky' ],               // 2
			[ 'Digital suverenitet', 'Digital suverenitet', 0, 'Digitalisering', '', 'Digital suverenitet' ],   // 2
		];
	}

	private static function kilder() {
		foreach ( self::kildeliste() as $k ) {
			$id = wp_insert_post( [
				'post_type'    => BVB_CPT::KILDE,
				'post_status'  => 'publish',
				'post_title'   => $k[0],
				'post_content' => $k[8],
			] );
			if ( is_wp_error( $id ) || ! $id ) {
				continue;
			}
			update_post_meta( $id, 'bvb_url', $k[1] );
			update_post_meta( $id, 'bvb_omraade', $k[2] );
			update_post_meta( $id, 'bvb_type', $k[3] );
			update_post_meta( $id, 'bvb_metode', $k[4] );
			update_post_meta( $id, 'bvb_wiki_lang', $k[5] );
			update_post_meta( $id, 'bvb_prioritet', $k[6] );
			update_post_meta( $id, 'bvb_lisens', $k[7] );
		}
	}

	private static function begrep() {
		foreach ( self::begrepsliste() as $b ) {
			self::lag_begrep( $b );
		}
	}

	/** [tittel, fullt navn, skill store/små, kategori, varianter, søkeord?, foretrukket metode?] */
	private static function lag_begrep( $b ) {
		{
			$b  = array_pad( $b, 7, '' );
			$id = wp_insert_post( [
				'post_type'   => BVB_CPT::BEGREP,
				'post_status' => 'draft', // redaktør henter, leser over og publiserer
				'post_title'  => $b[0],
			] );
			if ( is_wp_error( $id ) || ! $id ) {
				return;
			}
			update_post_meta( $id, 'bvb_fullt_navn', $b[1] );
			update_post_meta( $id, 'bvb_skill_store', $b[2] ? '1' : '0' );
			update_post_meta( $id, 'bvb_autolenke', '1' );
			update_post_meta( $id, 'bvb_varianter', $b[4] );
			wp_set_object_terms( $id, $b[3], BVB_CPT::KAT );
			if ( ! empty( $b[5] ) ) {
				update_post_meta( $id, 'bvb_oppslag', $b[5] );
			}
			if ( ! empty( $b[6] ) ) {
				$k = BVB_Sources::all( $b[6] );
				if ( $k ) {
					update_post_meta( $id, 'bvb_kilde_id', (int) $k[0]['id'] );
				}
			}
		}
	}

	/** Oppgraderer eksisterende installasjoner, trinn for trinn. */
	public static function oppgrader( $fra = '0' ) {
		if ( ! get_option( 'bvb_seeded' ) ) {
			return; // ikke aktivert ennå – run() tar alt
		}
		if ( version_compare( $fra, '0.3.0', '<' ) ) {
			self::sett_kilde( 'buildingSMART Data Dictionary (bSDD)' );
			self::sikre_begrep( 'Branndør' );
		}
		if ( version_compare( $fra, '0.4.0', '<' ) ) {
			self::sett_kilde( 'Felles datakatalog – begrepskatalog' );
			self::sikre_begrep( 'Ferdigattest' );
		}
		if ( version_compare( $fra, '0.5.0', '<' ) ) {
			foreach ( [ 'Anskaffelser.no (DFØ)', 'Byggtjeneste – NOBB', 'GS1 Norway', 'Miljødirektoratet', 'Datatilsynet', 'Arbeidstilsynet', 'Forskningsrådet' ] as $k ) {
				self::sett_kilde( $k );
			}
			foreach ( self::funn_050() as $b ) {
				self::sikre_begrep( $b[0] );
			}
			self::legg_til_varianter( 'KI', 'AI' );
			self::legg_til_varianter( 'LLM', 'språkmodell, språkmodeller, store språkmodeller' );
			self::legg_til_varianter( 'ISO 19650', 'ISO19650' );
			self::legg_til_varianter( 'NS 3451', 'NS3451' );
			// Lenk også i artikler, arrangementer, verktøy og kunnskapskilder.
			$o = get_option( 'bvb_settings' );
			if ( is_array( $o ) && isset( $o['post_types'] ) ) {
				$o['post_types'] = array_values( array_unique( array_merge( (array) $o['post_types'], [ 'page', 'artikkel', 'arrangement', 'verktoy', 'kunnskapskilde' ] ) ) );
				update_option( 'bvb_settings', $o );
			}
		}
		if ( version_compare( $fra, '0.5.1', '<' ) ) {
			foreach ( [ 'MMI – Modell Modenhets Indeks (EBA, RIF, Arkitektbedriftene)', 'BIMForum – LOD Specification', 'NIBS – COBie' ] as $k ) {
				self::sett_kilde( $k );
			}
			self::rydd_duplikater();
			self::legg_inn_utkast();
			self::nullstill_feil();
		}
		if ( version_compare( $fra, '0.5.3', '<' ) ) {
			foreach ( self::funn_053() as $b ) {
				self::sikre_begrep( $b[0] );
			}
			self::legg_til_varianter( 'Byggherre', 'BH' );
			$o = get_option( 'bvb_settings' );
			if ( is_array( $o ) ) {
				$o['post_types'] = array_values( array_unique( array_merge( (array) ( $o['post_types'] ?? [] ), [ 'bv_pilot_prosjekt' ] ) ) );
				$u = array_filter( array_map( 'trim', is_array( $o['unntak'] ?? null ) ? $o['unntak'] : explode( "\n", (string) ( $o['unntak'] ?? '' ) ) ), function ( $x ) {
					return '' !== $x && 'Array' !== $x;
				} );
				$o['unntak'] = array_values( array_unique( array_merge( [ 'BIM Verdi' ], $u ) ) );
				update_option( 'bvb_settings', $o );
			}
			BVB_Linker::flush();
		}
		if ( version_compare( $fra, '0.5.2', '<' ) ) {
			self::sett_kilde( 'BIM Verdi' );
			foreach ( self::funn_052() as $b ) {
				self::sikre_begrep( $b[0] );
			}
			self::legg_inn_utkast();
		}
		if ( version_compare( $fra, '0.5.7', '<' ) ) {
			// Lenk alle forekomster, uten tak, på alle sider.
			$o = get_option( 'bvb_settings' );
			if ( is_array( $o ) ) {
				$o['forste'] = 0;
				$o['maks']   = 0;
				update_option( 'bvb_settings', $o );
			}
			BVB_Linker::flush();
		}
		if ( version_compare( $fra, '0.5.8', '<' ) ) {
			update_option( 'bvb_rens_rapport', BVB_Fetcher::rens_usikre(), false );
			self::legg_inn_utkast();
		}
		if ( version_compare( $fra, '0.6.0', '<' ) ) {
			foreach ( self::funn_060() as $b ) {
				self::sikre_begrep( $b[0] );
			}
			self::legg_til_varianter( 'TEK17', 'TEK' );
			self::legg_inn_utkast();
			BVB_Fetcher::publiser_trygge();
			BVB_Skanner::kjor(); // første sjekk med en gang
		}
		if ( version_compare( $fra, '0.5.9', '<' ) ) {
			self::oppdater_utkast_lenker();
			// FDV: ny generell tekst uten henvisning til en standard.
			foreach ( get_posts( [ 'post_type' => BVB_CPT::BEGREP, 'post_status' => 'any', 'numberposts' => -1, 'title' => 'FDV' ] ) as $p ) {
				foreach ( self::utkast() as $u ) {
					if ( 'FDV' === $u[0] && false !== strpos( (string) get_post_meta( $p->ID, 'bvb_lisens', true ), 'Egen tekst fra BIM Verdi' ) ) {
						update_post_meta( $p->ID, 'bvb_kort', $u[1] );
						update_post_meta( $p->ID, 'bvb_lisens', 'Egen tekst fra BIM Verdi' );
						wp_update_post( [ 'ID' => $p->ID, 'post_content' => wpautop( esc_html( $u[1] ) ) ] );
					}
				}
			}
			self::legg_inn_utkast();
		}
		if ( version_compare( $fra, '0.5.8', '<' ) && 'trygg' === bvb_settings()['auto_publiser'] ) {
			BVB_Fetcher::publiser_trygge();
		}
	}

	/** Legger nye skrivemåter til et eksisterende begrep uten å fjerne gamle. */
	private static function legg_til_varianter( $tittel, $nye ) {
		$p = get_posts( [ 'post_type' => BVB_CPT::BEGREP, 'post_status' => 'any', 'numberposts' => 1, 'title' => $tittel ] );
		if ( ! $p ) {
			return;
		}
		$gamle = array_filter( array_map( 'trim', explode( ',', (string) get_post_meta( $p[0]->ID, 'bvb_varianter', true ) ) ) );
		$alle  = array_values( array_unique( array_merge( $gamle, array_map( 'trim', explode( ',', $nye ) ) ) ) );
		update_post_meta( $p[0]->ID, 'bvb_varianter', implode( ', ', $alle ) );
	}

	/** Oppretter eller oppdaterer én kilde etter kildelista. */
	private static function sett_kilde( $tittel ) {
		$rad = null;
		foreach ( self::kildeliste() as $k ) {
			if ( $k[0] === $tittel ) {
				$rad = $k;
			}
		}
		if ( ! $rad ) {
			return;
		}
		$finnes = get_posts( [ 'post_type' => BVB_CPT::KILDE, 'post_status' => 'any', 'numberposts' => 1, 'title' => $tittel ] );
		$id     = $finnes ? $finnes[0]->ID : wp_insert_post( [ 'post_type' => BVB_CPT::KILDE, 'post_status' => 'publish', 'post_title' => $tittel ] );
		if ( ! $id || is_wp_error( $id ) ) {
			return;
		}
		wp_update_post( [ 'ID' => $id, 'post_content' => $rad[8] ] );
		update_post_meta( $id, 'bvb_url', $rad[1] );
		update_post_meta( $id, 'bvb_omraade', $rad[2] );
		update_post_meta( $id, 'bvb_type', $rad[3] );
		update_post_meta( $id, 'bvb_metode', $rad[4] );
		update_post_meta( $id, 'bvb_wiki_lang', $rad[5] );
		update_post_meta( $id, 'bvb_prioritet', $rad[6] );
		update_post_meta( $id, 'bvb_lisens', $rad[7] );
	}

	private static function sikre_begrep( $tittel ) {
		if ( get_posts( [ 'post_type' => BVB_CPT::BEGREP, 'post_status' => 'any', 'numberposts' => 1, 'title' => $tittel ] ) ) {
			return;
		}
		foreach ( self::begrepsliste() as $b ) {
			if ( $b[0] === $tittel ) {
				self::lag_begrep( $b );
			}
		}
	}

	/**
	 * 0.5.1: korte utkast for begrep uten god åpen kilde. Skrevet av BIM Verdi med
	 * lenke til kilden. Fylles bare inn når forklaringen er tom. Les over før publisering.
	 * [tittel, kort forklaring, kildenavn i kildelista, kilde-URL, kildetittel]
	 */
	public static function utkast() {
		return [
			[ 'MMI', 'Modellmodenhetsindeks. Norsk metode for å angi hvor modent hvert objekt i en BIM-modell er, med nivåer fra MMI 100 (skisse) til MMI 500 (som bygget). Utviklet av EBA, RIF og Arkitektbedriftene. En egen versjon for samferdsel er laget sammen med MEF.', 'MMI – Modell Modenhets Indeks (EBA, RIF, Arkitektbedriftene)', 'https://www.eba.no/siteassets/bilder/rapporter-og-publikasjoner/mmi-for-samferdsel.pdf', 'MMI for samferdsel (EBA, MEF, RIF)' ],
			[ 'LOD', 'Level of Development. Amerikansk spesifikasjon fra BIMForum som angir hvor detaljert og pålitelig et objekt i en BIM-modell er, i nivåene LOD 100 til 500. I Norge brukes oftere MMI.', 'BIMForum – LOD Specification', '', 'LOD Specification' ],
			[ 'LOIN', 'Level of Information Need. Metode for å angi hvilken informasjon som trengs i hver leveranse, ut fra formål, fase og aktør. Beskrevet i NS-EN ISO 7817-1 (tidligere NS-EN 17412-1).', 'ISO Online Browsing Platform', '', 'ISO 7817-1' ],
			[ 'TFM', 'Tverrfaglig merkesystem. System fra Statsbygg for entydig merking av bygningsdeler, komponenter og tekniske systemer, brukt fra prosjektering til drift.', 'Statsbygg', '', 'Tverrfaglig merkesystem (TFM)' ],
			[ 'COBie', 'Construction Operations Building information exchange. Internasjonalt format for å overlevere FDV-informasjon fra byggeprosjektet til drift og forvaltning, ofte som regneark eller IFC.', 'NIBS – COBie', '', 'COBie' ],
			[ 'NS 3451', 'Bygningsdelstabell. Norsk standard som klassifiserer bygningsdeler med nummerkoder. Brukes i kalkyle, beskrivelse, BIM og FDV.', 'Standard Norge', '', 'NS 3451 Bygningsdelstabell' ],
			[ 'TEK17', 'Byggteknisk forskrift fra 2017. Fastsetter minstekrav til byggverk, blant annet for sikkerhet, brann, helse, miljø og energi.', 'Lovdata', 'https://lovdata.no/dokument/SF/forskrift/2017-06-19-840', 'Byggteknisk forskrift (TEK17)' ],
			[ 'ISO 19650', 'Internasjonal standardserie for informasjonshåndtering gjennom hele livsløpet til bygg og anlegg ved bruk av BIM. Gjelder i Norge som NS-EN ISO 19650.', 'ISO Online Browsing Platform', 'https://www.iso.org/standard/68078.html', 'ISO 19650-1' ],
			[ 'NOBB', 'Norsk byggevaredatabase. Database drevet av Byggtjeneste med produktinformasjon om byggevarer som selges i Norge.', 'Byggtjeneste – NOBB', '', 'NOBB' ],
			[ 'EPD', 'Miljødeklarasjon (Environmental Product Declaration). Tredjepartsverifisert dokument som viser miljøpåvirkningen til et produkt gjennom livsløpet. For byggevarer lages den etter NS-EN 15804.', 'EPD-Norge', '', 'Hva er en EPD' ],
			[ 'Byggherre', 'Den som får utført et bygge- eller anleggsarbeid, og som har det overordnede ansvaret for prosjektet, blant annet for HMS etter byggherreforskriften.', 'Lovdata', 'https://lovdata.no/dokument/SF/forskrift/2009-08-03-1028', 'Byggherreforskriften' ],
			[ 'NS 3457-3', 'Klassifikasjon av byggverk – Del 3: Bygningstyper. Norsk standard med koder for bygningstyper, for eksempel bolig, kontor og skole. Brukes blant annet i matrikkelen og til klassifisering i BIM-modeller.', 'Standard Norge', '', 'NS 3457-3:2013 Bygningstyper' ],
			[ 'NS 3457-7', 'Klassifikasjon av byggverk – Del 7: Bygningsfunksjonstabell. Norsk standard med koder for funksjonene i en bygning, for eksempel rom og arealer etter bruk.', 'Standard Norge', '', 'NS 3457-7:2018 Bygningsfunksjonstabell' ],
			[ 'Mengdeuttak', 'Uttrekk av mengder, som lengder, arealer, volumer og antall, fra en BIM-modell. Brukes i kalkyle, innkjøp og klimagassberegninger.', '', '', '' ],
			[ 'ByggChat', 'BIM Verdis KI-baserte kunnskapstjeneste for byggenæringen. Svarer med grunnlag i standarder, veiledere og andre kilder, og er tilgjengelig for innloggede brukere på bimverdi.no som «Spør BusyBIM».', 'BIM Verdi', 'https://bimverdi.no/prosjekter/byggchat/', 'ByggChat – hovedprosjekt' ],
			[ 'FDV', 'Forvaltning, drift og vedlikehold. Samlebetegnelse for arbeidet med å ta vare på et bygg etter at det er tatt i bruk. FDV-dokumentasjon er informasjonen som overleveres fra byggeprosjektet til drift. Med U for utvikling skrives det FDVU.', '', '', '' ],
			[ 'NS 3456', 'Norsk standard for dokumentasjon for forvaltning, drift, vedlikehold og utvikling (FDVU) av byggverk. Angir hvilken dokumentasjon som skal overleveres til eier.', 'Standard Norge', 'https://standard.no/fagomrader/fasilitetsstyring/dokumentasjon-av-fdvu', 'Dokumentasjon av FDVU (NS 3456)' ],
			[ 'BAE', 'Bygg, anlegg og eiendom. Samlebetegnelse for næringen som planlegger, bygger, drifter og forvalter bygninger og infrastruktur.', '', '', '' ],
			[ 'PDT', 'Product Data Template (produktdatamal). Mal som angir hvilke egenskaper et produkt skal beskrives med, slik at produktdata kan utveksles maskinlesbart. Bygger på NS-EN ISO 23386 og NS-EN ISO 23387.', 'ISO Online Browsing Platform', '', 'ISO 23387' ],
			[ 'VDC', 'Virtual Design and Construction. Arbeidsmetode som kombinerer BIM, samhandling i tverrfaglige team og måling av prosjektmål. Utviklet ved Stanford University (CIFE).', '', '', '' ],
			[ 'UE', 'Underentreprenør. Virksomhet som utfører en del av arbeidet på oppdrag fra en hovedentreprenør eller totalentreprenør, ikke direkte for byggherren.', '', '', '' ],
			[ 'TE', 'Totalentreprenør. Entreprenør som har ansvar for både prosjektering og utførelse i en totalentreprise, ofte etter NS 8407.', 'Standard Norge', '', 'NS 8407 totalentreprise' ],
			[ 'KI-agent', 'KI-system som utfører oppgaver i flere steg på egen hånd, for eksempel henter informasjon, bruker verktøy og leverer et resultat, ut fra et mål brukeren gir.', '', '', '' ],
			[ 'FM', 'Facility management. Ledelse og drift av bygg, eiendom og tilhørende tjenester for å støtte brukerne og virksomheten. Beskrevet i NS-EN ISO 41001.', 'ISO Online Browsing Platform', '', 'ISO 41001' ],
			[ 'KF', 'Kommunalt foretak. Del av kommunen som er organisert med eget styre, men som juridisk er en del av kommunen. Regulert i kommuneloven.', 'Lovdata', 'https://lovdata.no/dokument/NL/lov/2018-06-22-83', 'Kommuneloven' ],
			[ 'AR', 'Utvidet virkelighet (Augmented Reality). Teknologi som legger digital informasjon, for eksempel en BIM-modell, oppå det man ser i virkeligheten via mobil, nettbrett eller briller.', '', '', '' ],
			[ 'RAMS', 'Reliability, Availability, Maintainability and Safety – pålitelighet, tilgjengelighet, vedlikeholdbarhet og sikkerhet. Metode for å styre disse egenskapene gjennom hele livsløpet til et system, mye brukt i jernbane og infrastruktur (NS-EN 50126).', '', '', '' ],
			[ 'SHA', 'Sikkerhet, helse og arbeidsmiljø. Byggherren skal sørge for en SHA-plan for bygge- og anleggsplassen etter byggherreforskriften.', 'Lovdata', 'https://lovdata.no/dokument/SF/forskrift/2009-08-03-1028', 'Byggherreforskriften' ],
			[ 'SN', 'Prefiks for dokumenter utgitt av Standard Norge som ikke er fullverdige standarder, for eksempel SN/TS (teknisk spesifikasjon).', '', '', '' ],
			[ 'TS', 'Teknisk spesifikasjon. Standarddokument som er utgitt raskere og med mindre konsensus enn en standard, for eksempel CEN/TS og SN/TS.', '', '', '' ],
			[ 'CEN', 'Den europeiske standardiseringsorganisasjonen. Utarbeider europeiske standarder (EN), som Norge gjør gjeldende som NS-EN.', '', '', '' ],
			[ 'EXC', 'Utførelsesklasse (Execution Class). Angir krav til utførelse og kontroll av stål- og aluminiumskonstruksjoner etter NS-EN 1090-2, fra EXC1 (lavest) til EXC4 (strengest).', '', '', '' ],
			[ 'NDT', 'Ikke-destruktiv testing (Non-Destructive Testing). Kontroll av materialer og sveiser uten å skade dem, for eksempel med ultralyd eller røntgen.', '', '', '' ],
			[ 'WPS', 'Sveiseprosedyrespesifikasjon (Welding Procedure Specification). Beskriver hvordan en bestemt sveis skal utføres.', '', '', '' ],
			[ 'WPQR', 'Kvalifiseringsprotokoll for sveiseprosedyre (Welding Procedure Qualification Record). Dokumenterer at en sveiseprosedyre er testet og godkjent.', '', '', '' ],
			[ 'IWT', 'Internasjonal sveiseteknolog (International Welding Technologist). Kvalifikasjon for sveisekoordinatorer.', '', '', '' ],
			[ 'ARK', 'Arkitekt. Brukes som forkortelse for arkitektfaget i byggeprosjekter.', '', '', '' ],
			[ 'RIB', 'Rådgivende ingeniør bygg. Fagdisiplinen som prosjekterer bærende konstruksjoner.', '', '', '' ],
			[ 'RIV', 'Rådgivende ingeniør VVS. Fagdisiplinen som prosjekterer varme, ventilasjon og sanitær.', '', '', '' ],
			[ 'RIE', 'Rådgivende ingeniør elektro. Fagdisiplinen som prosjekterer elektriske anlegg.', '', '', '' ],
			[ 'ITB', 'Integrerte tekniske bygningsinstallasjoner. Samspillet mellom tekniske systemer i et bygg, som ventilasjon, varme, lys og automasjon, slik at de virker sammen.', '', '', '' ],
			[ 'VA', 'Vann og avløp. Fellesbetegnelse for vannforsyning og avløpsanlegg.', '', '', '' ],
			[ 'KU', 'Konsekvensutredning. Utredning av virkninger for miljø og samfunn av planer og tiltak, etter forskrift om konsekvensutredninger.', 'Lovdata', 'https://lovdata.no/dokument/SF/forskrift/2017-06-21-854', 'Forskrift om konsekvensutredninger' ],
			[ 'IG', 'Igangsettingstillatelse. Tillatelse fra kommunen til å starte arbeidet med et søknadspliktig tiltak.', '', '', '' ],
			[ 'IPD', 'Integrated Project Delivery. Samarbeidsmodell der byggherre, prosjekterende og entreprenør deler risiko og gevinst gjennom én felles avtale.', '', '', '' ],
			[ 'BLT', 'Behov – løsning – test. Enkel metode for å beskrive et behov, foreslå en løsning og teste den.', '', '', '' ],
			[ 'NYTEK23', 'Arbeidsnavn på forslaget til ny byggteknisk forskrift som Direktoratet for byggkvalitet sendte på høring i 2023.', '', '', '' ],
			[ 'FKB', 'Felles kartdatabase. Detaljerte kartdata om blant annet bygninger, veier og terreng, forvaltet av Kartverket og partnere i Geovekst.', '', '', '' ],
			[ 'GML', 'Geography Markup Language. Standardformat for utveksling av geografiske data.', '', '', '' ],
			[ 'FGDB', 'File Geodatabase. Filformat for geografiske data fra Esri (ArcGIS).', '', '', '' ],
			[ 'CSV', 'Comma-Separated Values. Enkelt tekstformat for tabeller der verdiene skilles med komma eller semikolon.', '', '', '' ],
			[ 'GUID', 'Globally Unique Identifier. Unik ID som brukes til å skille objekter fra hverandre, for eksempel i IFC-modeller.', '', '', '' ],
			[ 'SLAM', 'Simultaneous Localization and Mapping. Teknikk der en skanner eller robot kartlegger omgivelsene og samtidig finner sin egen posisjon.', '', '', '' ],
			[ 'VR', 'Virtuell virkelighet (Virtual Reality). Teknologi der brukeren opplever en digital modell, for eksempel et bygg, i full skala med VR-briller.', '', '', '' ],
			[ 'ML', 'Maskinlæring (Machine Learning). Del av kunstig intelligens der datamaskiner lærer mønstre fra data i stedet for å følge faste regler.', '', '', '' ],
			[ 'NLP', 'Språkteknologi (Natural Language Processing). KI-metoder som gjør at datamaskiner kan forstå og lage tekst og tale.', '', '', '' ],
			[ 'GPS', 'Global Positioning System. Satellittsystem for å bestemme posisjon.', '', '', '' ],
			[ 'SEO', 'Søkemotoroptimalisering. Tiltak som gjør at nettsider blir lettere å finne i søkemotorer.', '', '', '' ],
			[ 'STEP', 'Standard for the Exchange of Product model data (ISO 10303). Standardformat for utveksling av 3D-modeller og produktdata mellom programmer.', '', '', '' ],
			[ 'SSCC', 'Serial Shipping Container Code. GS1-nummer som identifiserer en forsendelse eller pall i logistikken.', '', '', '' ],
			[ 'IPN', 'Innovasjonsprosjekt i næringslivet. Støtteordning fra Forskningsrådet for bedrifter som vil utvikle nye løsninger med forskning.', '', '', '' ],
			[ 'NFR', 'Norges forskningsråd (Forskningsrådet). Statens organ for å finansiere og gi råd om forskning.', '', '', '' ],
			[ 'EEN', 'Enterprise Europe Network. EU-nettverk som hjelper små og mellomstore bedrifter med internasjonalisering og innovasjon.', '', '', '' ],
			[ 'NCP', 'Nasjonalt kontaktpunkt (National Contact Point). Rådgivere som hjelper søkere til EUs forsknings- og innovasjonsprogrammer.', '', '', '' ],
			[ 'NVE', 'Norges vassdrags- og energidirektorat. Statlig direktorat for vassdrag, energi og flom- og skredfare.', '', '', '' ],
			[ 'KDD', 'Kommunal- og distriktsdepartementet. Departementet med ansvar for blant annet plan- og bygningsloven.', '', '', '' ],
			[ 'PBE', 'Plan- og bygningsetaten i Oslo kommune. Behandler plansaker og byggesaker i Oslo.', '', '', '' ],
			[ 'NKF', 'Norsk kommunalteknisk forening. Medlemsorganisasjon for fagfolk innen kommunalteknikk.', '', '', '' ],
			[ 'NHO', 'Næringslivets Hovedorganisasjon. Norges største organisasjon for arbeidsgivere.', '', '', '' ],
			[ 'KOSTRA', 'Kommune-Stat-Rapportering. Nasjonalt system der kommunene rapporterer data om ressurser og tjenester til staten via SSB.', '', '', '' ],
			[ 'RHF', 'Regionalt helseforetak. Eier sykehusene i en helseregion, for eksempel Helse Sør-Øst RHF.', '', '', '' ],
			[ 'HF', 'Helseforetak. Statlig eid foretak som driver sykehus, eid av et regionalt helseforetak (RHF).', '', '', '' ],
			[ 'FK', 'Fylkeskommune. Brukes som forkortelse, for eksempel «Akershus FK».', '', '', '' ],
			[ 'MNOK', 'Millioner norske kroner.', '', '', '' ],
			[ 'Ferdigattest', 'Dokument fra kommunen som bekrefter at et søknadspliktig tiltak er fullført og oppfyller kravene i plan- og bygningsloven.', 'Lovdata', 'https://lovdata.no/dokument/NL/lov/2008-06-27-71', 'Plan- og bygningsloven § 21-10' ],
		];
	}

	public static function legg_inn_utkast() {
		foreach ( self::utkast() as $u ) {
			$poster = get_posts( [ 'post_type' => BVB_CPT::BEGREP, 'post_status' => 'any', 'numberposts' => -1, 'title' => $u[0] ] );
			$kilde  = $u[2] ? get_posts( [ 'post_type' => BVB_CPT::KILDE, 'post_status' => 'any', 'numberposts' => 1, 'title' => $u[2] ] ) : [];
			foreach ( $poster as $p ) {
				if ( '' !== trim( (string) get_post_meta( $p->ID, 'bvb_kort', true ) ) ) {
					continue;
				}
				update_post_meta( $p->ID, 'bvb_kort', $u[1] );
				update_post_meta( $p->ID, 'bvb_kilde_id', $kilde ? (int) $kilde[0]->ID : 0 );
				update_post_meta( $p->ID, 'bvb_kilde_url', $u[3] );
				update_post_meta( $p->ID, 'bvb_kilde_tittel', $u[4] );
				update_post_meta( $p->ID, 'bvb_lisens', $u[2] ? 'Egen tekst fra BIM Verdi, basert på kilden' : 'Egen tekst fra BIM Verdi' );
				update_post_meta( $p->ID, 'bvb_hentet', current_time( 'Y-m-d' ) );
				delete_post_meta( $p->ID, 'bvb_hent_feil' );
				if ( '' === trim( (string) $p->post_content ) ) {
					wp_update_post( [ 'ID' => $p->ID, 'post_content' => wpautop( esc_html( $u[1] ) ) ] );
				}
			}
		}
		BVB_Linker::flush();
	}

	/** Oppdaterer kilde, lenke og tittel på begrep som har BIM Verdis egen tekst (ikke selve teksten). */
	public static function oppdater_utkast_lenker() {
		foreach ( self::utkast() as $u ) {
			$kilde = $u[2] ? get_posts( [ 'post_type' => BVB_CPT::KILDE, 'post_status' => 'any', 'numberposts' => 1, 'title' => $u[2] ] ) : [];
			foreach ( get_posts( [ 'post_type' => BVB_CPT::BEGREP, 'post_status' => 'any', 'numberposts' => -1, 'title' => $u[0] ] ) as $p ) {
				if ( false === strpos( (string) get_post_meta( $p->ID, 'bvb_lisens', true ), 'Egen tekst fra BIM Verdi' ) ) {
					continue;
				}
				update_post_meta( $p->ID, 'bvb_kilde_id', $kilde ? (int) $kilde[0]->ID : 0 );
				update_post_meta( $p->ID, 'bvb_kilde_url', $u[3] );
				update_post_meta( $p->ID, 'bvb_kilde_tittel', $u[4] );
			}
		}
		BVB_Linker::flush();
	}

	/** Gir begrep som feilet en ny sjanse ved neste massehenting (søkeordfeilen er rettet). */
	public static function nullstill_feil() {
		delete_post_meta_by_key( 'bvb_hent_feil' );
	}

	/**
	 * Fjerner dobbeltoppføringer (samme tittel). Beholder én og flytter resten til
	 * papirkurven, der de kan gjenopprettes.
	 * Kilder: den eldste beholdes, og begrep som pekte på en kopi, flyttes over.
	 * Begrep: publisert foran kladd, med forklaring foran uten, deretter eldst.
	 */
	public static function rydd_duplikater() {
		$kilder = get_posts( [ 'post_type' => BVB_CPT::KILDE, 'post_status' => [ 'publish', 'draft', 'pending', 'private' ], 'numberposts' => -1, 'orderby' => 'ID', 'order' => 'ASC' ] );
		$forste = [];
		foreach ( $kilder as $k ) {
			$n = mb_strtolower( trim( $k->post_title ) );
			if ( ! isset( $forste[ $n ] ) ) {
				$forste[ $n ] = $k->ID;
				continue;
			}
			$brukere = get_posts( [ 'post_type' => BVB_CPT::BEGREP, 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids', 'meta_key' => 'bvb_kilde_id', 'meta_value' => $k->ID ] );
			foreach ( $brukere as $bid ) {
				update_post_meta( $bid, 'bvb_kilde_id', $forste[ $n ] );
			}
			wp_trash_post( $k->ID );
		}

		$begrep = get_posts( [ 'post_type' => BVB_CPT::BEGREP, 'post_status' => [ 'publish', 'draft', 'pending', 'private' ], 'numberposts' => -1, 'orderby' => 'ID', 'order' => 'ASC' ] );
		$grupper = [];
		foreach ( $begrep as $b ) {
			$grupper[ mb_strtolower( trim( $b->post_title ) ) ][] = $b;
		}
		foreach ( $grupper as $liste ) {
			if ( count( $liste ) < 2 ) {
				continue;
			}
			usort( $liste, function ( $a, $b ) {
				$sa = ( 'publish' === $a->post_status ? 4 : 0 ) + ( get_post_meta( $a->ID, 'bvb_kort', true ) ? 2 : 0 );
				$sb = ( 'publish' === $b->post_status ? 4 : 0 ) + ( get_post_meta( $b->ID, 'bvb_kort', true ) ? 2 : 0 );
				return $sb <=> $sa ?: $a->ID <=> $b->ID;
			} );
			foreach ( array_slice( $liste, 1 ) as $kopi ) {
				wp_trash_post( $kopi->ID );
			}
		}
		BVB_Linker::flush();
	}
}
