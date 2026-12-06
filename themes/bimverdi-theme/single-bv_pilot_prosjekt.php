<?php
/**
 * Enkeltside for BV-pilot/prosjekt (innholdstypen bv_pilot_prosjekt).
 *
 * Innholdstypen kommer fra Bårds plugin bv-pilot-prosjekt. Uten egen mal
 * falt den tilbake til index.php: innleggskort med «Les mer» til seg selv,
 * og den generelle sidekolonnen (Søk, Siste innlegg, Siste kommentarer).
 * Her får registreringen full bredde og ingen sidekolonne.
 *
 * Selve registreringen skriver pluginen via the_content (BVP_Enkeltside),
 * og tilgangen sjekkes der. Knappen «Send lukket melding» og tekstene
 * «Åpne meldinger» legges på i mu-plugins/bimverdi-meldinger.php, også via
 * the_content. Derfor må malen kalle the_content() i hovedløkka.
 *
 * @package BIMVerdi
 */

get_header(); ?>

<div class="container mx-auto px-4 py-8">
    <main id="primary">
        <?php while (have_posts()) : the_post(); ?>
            <article id="post-<?php the_ID(); ?>" <?php post_class(); ?>>
                <?php
                // Tittelen bare for dem som får se registreringen. Ellers kan
                // navnet på et privat prosjekt lekke til innloggede uten
                // tilgang (pluginen viser da «ikke delt med deg»).
                if (!class_exists('BVP_Access') || BVP_Access::can_view(get_post())) : ?>
                    <h1 class="text-3xl font-bold mb-6"><?php the_title(); ?></h1>
                <?php endif; ?>
                <?php the_content(); ?>
            </article>
        <?php endwhile; ?>
    </main>
</div>

<?php get_footer(); ?>
