<?php
/**
 * Avhengigheter for editor.js — leses av register_block_type() når block.json
 * peker på "file:./editor.js". Verdien tilsvarer hva @wordpress/scripts ville
 * generert ved en build, men her listet vi de relevante kjernepakkene manuelt
 * fordi blokken bruker globale wp.* namespaces (ingen webpack-build kreves).
 *
 * @package BIMverdi_Doffin
 */

return array(
	'dependencies' => array(
		'wp-blocks',
		'wp-block-editor',
		'wp-components',
		'wp-element',
		'wp-i18n',
		'wp-server-side-render',
	),
	'version'      => '1.0.0',
);
