BIMverdi Doffin - komplett CPV-katalog
============================================

For å få EKSAKT beskrivelse for alle ~10 000 CPV-koder fra Doffin,
plasser en fil med navn `cpv-full.json` i denne mappa.

Filformat:
{
  "45000000": "Bygge- og anleggsarbeid",
  "45100000": "Forberedende anleggsarbeid",
  ...
}

Hvordan hente:
1. Last opp denne pluginen først (uten cpv-full.json virker den helt fint
   med den innebygde kuraterte katalogen + walk-up-fallback).
2. Hent en norsk CPV 2008-fil fra et av disse stedene:
   - https://data.ssb.no/api/klass/v1/classifications (sok etter CPV)
   - https://op.europa.eu/en/web/eu-vocabularies/dataset/-/resource?uri=http://publications.europa.eu/resource/dataset/cpv
   - https://github.com/anskaffelser (offisielle norske anskaffelser)
   - https://www.tendsign.com/help-pages/cpv-codes/
3. Konverter til JSON i formatet over (PHP-funksjonen tolker stringkode -> string-label).
4. Last opp filen som `cpv-full.json` til /wp-content/plugins/bimverdi-doffin/data/
   (Du trenger FTP/Filbehandler-tilgang for WordPress.com Business er det Plugins -> Editor).
5. Tom cache (Doffin anbud -> Innstillinger -> Tom cache na).

Pluginen vil da bruke cpv-full.json som primaer kilde og falle tilbake til den 
kuraterte katalogen for konsistens.
