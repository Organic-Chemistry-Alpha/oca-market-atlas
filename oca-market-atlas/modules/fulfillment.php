<?php
/** Paczka u Ciebie — calendar estimates and customer return requests. */
defined( 'ABSPATH' ) || exit;
require_once __DIR__ . '/fulfillment/returns.php';

function oca_atlas_ship_settings() {
    return wp_parse_args( (array) get_option( 'oca_atlas_ship_settings', array() ), array(
        'enabled' => false, 'method' => 'inherit', 'handling' => 1, 'transit' => 2,
        'cutoff' => 14, 'closed' => '', 'manual_date' => '',
    ) );
}

function oca_atlas_ship_iso_date( $value ) {
    if ( ! is_string( $value ) || ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/D', $value, $m ) ) {
        return false;
    }
    return checkdate( (int) $m[2], (int) $m[3], (int) $m[1] );
}

function oca_atlas_ship_admin_save() {
    if ( ! current_user_can( 'manage_woocommerce' ) ) { wp_die( 'Brak dostępu.', '', array( 'response' => 403 ) ); }
    check_admin_referer( 'oca_atlas_ship_save' );
    $input = wp_unslash( $_POST );
    $closed = preg_split( '/[\s,;]+/', sanitize_textarea_field( $input['closed'] ?? '' ), -1, PREG_SPLIT_NO_EMPTY );
    $date = sanitize_text_field( $input['manual_date'] ?? '' );
    if ( array_filter( $closed, function( $d ) { return ! oca_atlas_ship_iso_date( $d ); } ) || ( $date && ! oca_atlas_ship_iso_date( $date ) ) ) {
        wp_die( 'Podaj datę w formacie RRRR-MM-DD.' );
    }
    update_option( 'oca_atlas_ship_settings', array(
        'enabled' => isset( $input['enabled'] ),
        'method' => in_array( $input['method'] ?? '', array( 'auto', 'manual' ), true ) ? $input['method'] : 'inherit',
        'handling' => min( 30, absint( $input['handling'] ?? 1 ) ),
        'transit' => max( 1, min( 60, absint( $input['transit'] ?? 2 ) ) ),
        'cutoff' => min( 23, absint( $input['cutoff'] ?? 14 ) ),
        'closed' => implode( "\n", array_unique( $closed ) ), 'manual_date' => $date,
    ), false );
    wp_safe_redirect( wp_get_referer() ?: admin_url() ); exit;
}
add_action( 'admin_post_oca_atlas_ship_save', 'oca_atlas_ship_admin_save' );

/** Fetch in the background. A missing calendar is never treated as an empty one. */
function oca_atlas_ship_sync( $country, $year ) {
    if ( ! preg_match( '/^[A-Z]{2}$/D', $country ) || ! preg_match( '/^20\d\d$/D', (string) $year ) ) { return; }
    $key = 'oca_atlas_cal_' . $country . '_' . $year;
    $res = wp_safe_remote_get( "https://nagerholidays.com/api/v4/Holidays/{$country}/{$year}", array(
        'timeout' => 8, 'limit_response_size' => 350000,
    ) );
    $list = is_wp_error( $res ) ? null : json_decode( wp_remote_retrieve_body( $res ), true );
    if ( is_wp_error( $res ) || wp_remote_retrieve_response_code( $res ) !== 200 || ! is_array( $list ) || ! $list || ! isset( $list[0]['date'] ) ) {
        set_transient( $key . '_retry', 1, HOUR_IN_SECONDS );
        return;
    }
    $days = array();
    foreach ( $list as $h ) {
        if ( ! is_array( $h ) || ! oca_atlas_ship_iso_date( $h['date'] ?? '' ) || ( $h['countryCode'] ?? '' ) !== $country
            || ! array_key_exists( 'nationalHoliday', $h ) || ! is_array( $h['holidayTypes'] ?? null ) ) {
            set_transient( $key . '_retry', 1, HOUR_IN_SECONDS ); return;
        }
        if ( ! in_array( 'Public', $h['holidayTypes'], true ) ) { continue; }
        $parts = ! empty( $h['nationalHoliday'] ) ? array( '*' ) : (array) ( $h['subdivisionCodes'] ?? array() );
        $days[ $h['date'] ] = array_unique( array_merge( $days[ $h['date'] ] ?? array(), $parts ) );
    }
    set_transient( $key, array( 'days' => $days, 'at' => time() ), 90 * DAY_IN_SECONDS );
    delete_transient( $key . '_retry' );
}
add_action( 'oca_atlas_ship_sync', 'oca_atlas_ship_sync', 10, 2 );

function oca_atlas_ship_calendar( $country, $year ) {
    $key = 'oca_atlas_cal_' . $country . '_' . $year;
    $cal = get_transient( $key );
    if ( ! $cal || $cal['at'] < time() - 7 * DAY_IN_SECONDS ) {
        $args = array( $country, $year );
        if ( ! get_transient( $key . '_retry' ) && ! wp_next_scheduled( 'oca_atlas_ship_sync', $args ) ) {
            wp_schedule_single_event( time(), 'oca_atlas_ship_sync', $args );
        }
    }
    return is_array( $cal ) ? $cal['days'] : null;
}

/** Start the working-day count on the next eligible day after the start. */
function oca_atlas_ship_advance( $start, $count, $include_start, $business_day ) {
    $day = $start;
    for ( $i = 0; $i < 370; $i++ ) {
        if ( $i > 0 || $include_start ) {
            $work = $business_day( $day );
            if ( $work === null ) { return null; }
            if ( $work && --$count <= 0 ) { return $day; }
        }
        $day = $day->modify( '+1 day' );
    }
    return null;
}

function oca_atlas_ship_estimate( $country, $state, $settings, $now ) {
    $mode = $settings['method'] === 'inherit' ? oca_atlas_mode() : $settings['method'];
    if ( 'manual' === $mode ) {
        return oca_atlas_ship_iso_date( $settings['manual_date'] ) && $settings['manual_date'] >= $now->format( 'Y-m-d' )
            ? new DateTimeImmutable( $settings['manual_date'], $now->getTimezone() ) : null;
    }
    $origin = wc_get_base_location();
    $manual = array_flip( preg_split( '/\s+/', trim( $settings['closed'] ) ) );
    $calendar = array();
    $business_day = function( $cc, $region ) use ( &$calendar, $manual ) {
        return function( $day ) use ( $cc, $region, &$calendar, $manual ) {
            $date = $day->format( 'Y-m-d' );
            if ( $day->format( 'N' ) > 5 || isset( $manual[ $date ] ) ) { return false; }
            $year = $day->format( 'Y' );
            $key = $cc . $year;
            if ( ! array_key_exists( $key, $calendar ) ) { $calendar[ $key ] = oca_atlas_ship_calendar( $cc, $year ); }
            if ( null === $calendar[ $key ] ) { return null; }
            $parts = $calendar[ $key ][ $date ] ?? array();
            $code = strpos( (string) $region, $cc . '-' ) === 0 ? $region : $cc . '-' . $region;
            return ! in_array( '*', $parts, true ) && ! in_array( $code, $parts, true );
        };
    };
    $origin_open = $business_day( $origin['country'], $origin['state'] ?? '' );
    $accepted = oca_atlas_ship_advance( $now, 1, (int) $now->format( 'G' ) < $settings['cutoff'], $origin_open );
    if ( ! $accepted ) { return null; }
    $dispatch = $settings['handling'] > 0 ? oca_atlas_ship_advance( $accepted, $settings['handling'], false, $origin_open ) : $accepted;
    return $dispatch ? oca_atlas_ship_advance( $dispatch, $settings['transit'], false, $business_day( $country, $state ) ) : null;
}

function oca_atlas_ship_label( $product = null ) {
    $s = oca_atlas_ship_settings();
    if ( ! $s['enabled'] || ( $product && ( ! $product->needs_shipping() || ! $product->is_in_stock() || $product->is_on_backorder( 1 ) ) ) ) { return ''; }
    $customer = WC()->customer;
    $cc = $customer ? $customer->get_shipping_country() : '';
    $state = $customer ? $customer->get_shipping_state() : '';
    if ( ! $cc && $customer ) { $cc = $customer->get_billing_country(); $state = $customer->get_billing_state(); }
    $countries = WC()->countries->get_shipping_countries();
    if ( ! $cc || ! isset( $countries[ $cc ] ) ) { return ''; }
    $date = oca_atlas_ship_estimate( $cc, $state, $s, current_datetime() );
    if ( ! $date ) {
        return '<p class="oca-atlas-eta">Paczka u Ciebie · termin do potwierdzenia (' . esc_html( $countries[ $cc ] ) . ').</p>';
    }
    return '<p class="oca-atlas-eta"><strong>Paczka u Ciebie</strong> · ' . esc_html( wp_date( get_option( 'date_format' ), $date->getTimestamp(), wp_timezone() ) )
        . ' (' . esc_html( $countries[ $cc ] ) . '). Przewidywana data dostawy.</p>';
}
add_action( 'woocommerce_single_product_summary', function() {
    global $product;
    if ( $product instanceof WC_Product && $product->is_type( 'simple' ) ) { echo oca_atlas_ship_label( $product ); }
}, 32 );
function oca_atlas_ship_cart_label() {
    if ( ! function_exists( 'WC' ) || ! WC()->cart || ! WC()->cart->needs_shipping() ) { return ''; }
    foreach ( WC()->cart->get_cart() as $row ) {
        if ( $row['data']->is_on_backorder( $row['quantity'] ) ) { return ''; }
    }
    return oca_atlas_ship_label();
}
add_shortcode( 'oca_atlas_delivery', 'oca_atlas_ship_cart_label' );
add_action( 'woocommerce_before_cart_totals', function() { echo do_shortcode( '[oca_atlas_delivery]' ); } );
add_action( 'woocommerce_review_order_before_payment', function() { echo do_shortcode( '[oca_atlas_delivery]' ); } );

add_action( 'woocommerce_blocks_loaded', function() {
    if ( ! function_exists( 'woocommerce_store_api_register_endpoint_data' ) ) { return; }
    woocommerce_store_api_register_endpoint_data( array(
        'endpoint' => \Automattic\WooCommerce\StoreApi\Schemas\V1\CartSchema::IDENTIFIER,
        'namespace' => 'oca-atlas-delivery',
        'schema_callback' => static function() {
            return array( 'estimate' => array( 'description' => 'Przewidywana data dostawy', 'type' => 'string', 'readonly' => true ) );
        },
        'data_callback' => static function() {
            return array( 'estimate' => html_entity_decode( wp_strip_all_tags( oca_atlas_ship_cart_label() ), ENT_QUOTES, 'UTF-8' ) );
        },
        'schema_type' => ARRAY_A,
    ) );
} );
add_action( 'wp_enqueue_scripts', static function() {
    if ( ! function_exists( 'is_cart' ) || ! ( is_cart() || is_checkout() ) || ! oca_atlas_ship_settings()['enabled'] ) { return; }
    if ( has_block( 'woocommerce/cart' ) || has_block( 'woocommerce/checkout' ) ) {
        wp_enqueue_script( 'oca-atlas-delivery-block', plugins_url( 'fulfillment/delivery.js', __FILE__ ), array( 'wc-blocks-checkout', 'wp-element', 'wp-plugins' ), '1.0.0', true );
    }
}, 30 );

add_action( 'oca_atlas_tab_fulfillment', function() {
    if ( ! current_user_can( 'manage_woocommerce' ) ) { return; }
    $s = oca_atlas_ship_settings();
    ?>
    <h2>Paczka u Ciebie</h2>
    <p>Automat oblicza dzień nadania według kalendarza magazynu i dzień odbioru według kalendarza kraju dostawy. Źródłem dni świątecznych jest Nager.Date. Dodatkowe dni zamknięcia obejmują obie strony. Godziny dotyczą strefy czasowej sklepu.</p>
    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
    <?php wp_nonce_field( 'oca_atlas_ship_save' ); ?><input type="hidden" name="action" value="oca_atlas_ship_save">
    <p><label><input type="checkbox" name="enabled" <?php checked( $s['enabled'] ); ?>> Pokazuj prognozę klientom</label></p>
    <p><label>Tryb prognozy <select name="method"><?php foreach ( array( 'inherit' => 'Zgodny z trybem Atlasu', 'auto' => 'Automatyczny', 'manual' => 'Data ręczna' ) as $k => $v ) {
        echo '<option value="' . esc_attr( $k ) . '" ' . selected( $k, $s['method'], false ) . '>' . esc_html( $v ) . '</option>';
    } ?></select></label></p>
    <?php foreach ( array( 'handling' => array( 'Przygotowanie od przyjęcia zamówienia (dni robocze)', 0, 30 ), 'transit' => array( 'Transport po nadaniu (dni robocze)', 1, 60 ), 'cutoff' => array( 'Godzina graniczna przyjęcia zamówienia', 0, 23 ) ) as $k => $v ) { ?>
        <p><label><?php echo esc_html( $v[0] ); ?> <input type="number" required name="<?php echo esc_attr( $k ); ?>" min="<?php echo (int) $v[1]; ?>" max="<?php echo (int) $v[2]; ?>" value="<?php echo (int) $s[ $k ]; ?>"></label></p>
    <?php } ?>
    <p><label>Dodatkowe dni zamknięcia, po jednej dacie RRRR-MM-DD w wierszu<br><textarea name="closed" rows="3"><?php echo esc_textarea( $s['closed'] ); ?></textarea></label></p>
    <p><label>Przewidywana dostawa w trybie ręcznym <input type="date" name="manual_date" value="<?php echo esc_attr( $s['manual_date'] ); ?>"></label></p>
    <?php submit_button( 'Zapisz dostawę' ); ?></form>
    <p>Termin jest pokazywany w koszyku i przy kasie. Dodatkowo możesz osadzić <code>[oca_atlas_delivery]</code> w wybranym miejscu. Dla zamówień oczekujących na dostawę towaru prognoza jest pomijana.</p>
    <?php oca_atlas_rma_admin(); 
} );
