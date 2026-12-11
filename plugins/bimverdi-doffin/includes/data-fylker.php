<?php
/**
 * Norske fylker etter 2024-reformen med NUTS-3-koder.
 *
 * Doffin-API-et bruker NUTS-koder i `location`-parameteren. Hvis Doffin senere
 * endrer skjema kan man tilpasse mapping-arrayet under uten å endre andre filer.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * @return array<string,string> nuts_code => fylkesnavn
 */
function bimverdi_doffin_fylker() {
	return array(
		'NO081' => 'Oslo',
		'NO082' => 'Akershus',
		'NO083' => 'Østfold',
		'NO084' => 'Buskerud',
		'NO085' => 'Innlandet',
		'NO091' => 'Vestfold',
		'NO092' => 'Telemark',
		'NO0A1' => 'Agder',
		'NO0A2' => 'Rogaland',
		'NO0A3' => 'Vestland',
		'NO0B1' => 'Møre og Romsdal',
		'NO0B2' => 'Trøndelag',
		'NO0C1' => 'Nordland',
		'NO0C2' => 'Troms',
		'NO0C3' => 'Finnmark',
	);
}
