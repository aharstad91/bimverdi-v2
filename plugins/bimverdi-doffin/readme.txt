=== BAE anbudskunngjøringer - Doffin ===
Contributors: bimverdi
Tags: doffin, anbud, cpv, bygg, anlegg, bim, gutenberg
Requires at least: 6.0
Tested up to: 6.6
Requires PHP: 7.4
Stable tag: 1.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Administrer CPV-koder, fylker, og vis anbudsutlysninger fra Doffin.no. Inkluderer Gutenberg-blokk og per-bruker filter paa fagomraade og fylke.

== Description ==

BIMverdi Doffin Anbudsovervaaking er en WordPress-plugin laget for medlemmer i www.bimverdi.no og andre aktoerer innen bygg, anlegg, eiendom og BIM.

Hovedfunksjoner:

* Kuratert liste over CPV-koder gruppert etter relevante hovedkategorier (45 Bygg/anlegg, 71 Arkitekt/ingenioer, 70 Eiendom, 72 IT/BIM).
* Admin-grensesnitt for aa velge hvilke CPV-koder som skal overvaakes.
* Mulighet til aa legge til egne (8-sifrede) CPV-koder.
* Integrasjon mot Doffin Public API v2 med transient-caching.
* Gutenberg-blokk "Doffin anbudsliste" med live forhaandsvisning og innstillinger for antall, status, overskrift, og visningsdetaljer.
* Per-blokk overstyring av CPV-koder.
* (1.1.0) Per-bruker fylkesvalg (NUTS-koder) paa brukerprofil - innlogget bruker ser kun anbud i sine fylker.
* (1.1.0) Frontend filter-UI med CPV- og fylkesfilter for innloggede medlemmer.
* (1.1.0) REST-endepunkt /wp-json/bimverdi-doffin/v1/notices.

== Installation ==

1. Last opp bimverdi-doffin.zip via Verktoey -> Plugins -> Last opp ny.
2. Aktiver pluginen.
3. Gaa til Doffin anbud -> Innstillinger og lim inn API-noekkelen fra https://dof-notices-prod-api.developer.azure-api.net/
4. Gaa til Doffin anbud -> CPV-koder og juster utvalget.
5. Legg inn blokken "Doffin anbudsliste" paa oensket side eller innlegg.
6. (Valgfritt) Slaa paa "Aktiver brukerfilter (CPV + fylker)" i blokkens sidebar.
7. (Valgfritt) Brukere gaar til sin egen profil (Brukere -> Profil) og velger sine fylker.

== Changelog ==

= 1.1.0 =
* Per-bruker fylkesvalg (NUTS-koder) paa brukerprofilen.
* REST-endepunkt /wp-json/bimverdi-doffin/v1/notices for filtrerte spoerringer.
* Frontend filter-UI med CPV- og fylkesfilter paa Gutenberg-blokken (opt-in per blokk).
* Server-side prefiltrering paa brukerens fylker naar brukerfilter er aktivert.

= 1.0.0 =
* Foerste versjon: CPV-administrasjon, Doffin API-klient, Gutenberg-blokk og innstillingsside.
