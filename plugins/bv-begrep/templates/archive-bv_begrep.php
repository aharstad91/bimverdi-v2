<?php
/**
 * Begrepsbiblioteket (/begrep/ og /begrep-kategori/…/). Overstyr ved å lage archive-bv_begrep.php i temaet.
 */
defined( 'ABSPATH' ) || exit;
get_header();
$bvb_start = is_tax( BVB_CPT::KAT ) ? get_queried_object()->slug : '';
?>
<div class="bvb-side bvb-arkiv">
	<header class="bvb-arkiv-topp">
		<h1 class="bvb-tittel">Begrep og forkortelser</h1>
		<p class="bvb-ingress">Korte forklaringer på forkortelser og fagbegrep som brukes på bimverdi.no. Når begrepene står i artikler og sider, kan du holde musen over dem – eller trykke – for å se forklaringen.</p>
	</header>
	<?php echo BVB_Frontend::liste( [ 'sok' => 'ja', 'filter' => 'ja', 'start' => $bvb_start ] ); // phpcs:ignore ?>
	<details class="bvb-kildeboks">
		<summary>Hvor kommer forklaringene fra?</summary>
		<p>Primærkilde er Wikipedia. Forklaringene leses over av BIM Verdi før de publiseres, og kilden står alltid på begrepssiden.</p>
		<?php echo BVB_Frontend::kilder(); // phpcs:ignore ?>
	</details>
</div>
<?php
get_footer();
