<?php
/** Country boundaries: Natural Earth, 1:110m public-domain vector data. */
defined( 'ABSPATH' ) || exit;
function oca_atlas_render_map( $countries, $counts, $selected ) {
    $paths = json_decode( file_get_contents( __DIR__ . '/../assets/countries.json' ), true );
    if ( ! is_array( $paths ) ) { return; }
    $max = max( array_merge( array( 1 ), array_map( 'intval', $counts ) ) );
    echo '<figure class="oca-world"><figcaption><strong>Mapa odsłon</strong> · Wybierz kraj, aby otworzyć jego kartę.</figcaption><svg viewBox="0 0 720 300" role="group" aria-label="Mapa odsłon według kraju">';
    foreach ( $paths as $code => $path ) {
        $count = (int) ( $counts[$code] ?? 0 );
        $linked = isset( $countries[$code] );
        $label = $linked ? $countries[$code] . ' · ' . $count : '';
        $color = $count > 0 ? sprintf( 'hsl(160,42%%,%d%%)', 75 - round( 48 * sqrt( $count / $max ) ) ) : '#d6deda';
        if ( $linked ) {
            echo '<a tabindex="0" aria-label="' . esc_attr( $label ) . '" href="' . esc_url( oca_atlas_market_url( array( 'atlas_cc' => $code, 'atlas_state' => '', 'atlas_zip' => '', 'atlas_city' => '', 'atlas_region' => '' ) ) ) . '"><title>' . esc_html( $label ) . '</title>';
        }
        echo '<path d="' . esc_attr( $path ) . '" fill="' . esc_attr( $color ) . '" stroke="' . ( $code === $selected ? '#b67500' : '#fff' ) . '" stroke-width="' . ( $code === $selected ? '1.8' : '.55' ) . '"/>';
        if ( $linked ) { echo '</a>'; }
    }
    echo '</svg><p class="description">Ciemniejsza zieleń oznacza więcej odsłon w okresie raportu. Szary oznacza brak zarejestrowanych odsłon. Kraje i małe terytoria można również wybrać z listy.</p></figure>';
}
