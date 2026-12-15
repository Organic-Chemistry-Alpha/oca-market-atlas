<?php
/** VAT, VIES and deferred business payments. WooCommerce owns all tax calculations. */
defined( 'ABSPATH' ) || exit;

function oca_atlas_trade_enabled() {
    return 'yes' === get_option( 'oca_atlas_vies_enabled', 'no' );
}

function oca_atlas_trade_field() {
    return '_wc_other/oca-atlas/vat-number';
}

function oca_atlas_trade_parse_vat( $input ) {
    $id = strtoupper( preg_replace( '/[\s.-]+/', '', trim( (string) $input ) ) );
    if ( ! preg_match( '/^(AT|BE|BG|CY|CZ|DE|DK|EE|EL|GR|ES|FI|FR|HR|HU|IE|IT|LT|LU|LV|MT|NL|PL|PT|RO|SE|SI|SK|XI)([A-Z0-9+*]{2,14})$/D', $id, $parts ) ) {
        return false;
    }
    return array( 'countryCode' => 'GR' === $parts[1] ? 'EL' : $parts[1], 'vatNumber' => $parts[2] );
}

function oca_atlas_trade_vies_result( $data ) {
    if ( ! is_array( $data ) || ! empty( $data['errorWrappers'] ) ) {
        return 'unavailable';
    }
    // EC's POST endpoint returns valid. Its alternate representation uses isValid.
    $valid = $data['valid'] ?? ( $data['isValid'] ?? null );
    if ( ! is_bool( $valid ) ) {
        return 'unavailable';
    }
    $code = strtoupper( (string) ( $data['userError'] ?? '' ) );
    if ( $valid && in_array( $code, array( '', 'VALID' ), true ) ) {
        return 'valid';
    }
    if ( ! $valid && in_array( $code, array( '', 'VALID', 'INVALID' ), true ) ) {
        return 'invalid';
    }
    return 'unavailable';
}

add_action( 'woocommerce_init', function () {
    if ( ! oca_atlas_trade_enabled() || ! function_exists( 'woocommerce_register_additional_checkout_field' ) ) {
        return;
    }
    woocommerce_register_additional_checkout_field( array(
        'id' => 'oca-atlas/vat-number', 'label' => 'Numer VAT UE z prefiksem kraju (weryfikacja VIES)',
        'location' => 'order', 'type' => 'text', 'required' => false,
        'sanitize_callback' => 'sanitize_text_field',
    ) );
} );

add_filter( 'woocommerce_checkout_fields', function ( $fields ) {
    if ( oca_atlas_trade_enabled() ) {
        $fields['billing']['billing_oca_atlas_vat'] = array(
            'label' => 'Numer VAT UE z prefiksem kraju (weryfikacja VIES)', 'required' => false,
            'type' => 'text', 'priority' => 130, 'class' => array( 'form-row-wide' ),
            'custom_attributes' => array( 'maxlength' => '30' ),
        );
    }
    return $fields;
} );

add_action( 'woocommerce_checkout_create_order', function ( $order, $checkout ) {
    if ( oca_atlas_trade_enabled() && ! empty( $checkout['billing_oca_atlas_vat'] ) ) {
        $order->update_meta_data( oca_atlas_trade_field(), sanitize_text_field( $checkout['billing_oca_atlas_vat'] ) );
    }
}, 10, 2 );

function oca_atlas_trade_queue( $order ) {
    if ( ! oca_atlas_trade_enabled() || 'auto' !== oca_atlas_mode() || ! $order->get_meta( oca_atlas_trade_field() ) ) {
        return;
    }
    $args = array( (int) $order->get_id(), 0 );
    if ( ! wp_next_scheduled( 'oca_atlas_check_order_vat', $args ) ) {
        wp_schedule_single_event( time() + 10, 'oca_atlas_check_order_vat', $args );
    }
}
add_action( 'woocommerce_checkout_order_created', 'oca_atlas_trade_queue' );
add_action( 'woocommerce_store_api_checkout_order_processed', 'oca_atlas_trade_queue' );

function oca_atlas_trade_check( $order_id, $attempt = 0, $manual = false ) {
    if ( ! oca_atlas_trade_enabled() || ( ! $manual && 'auto' !== oca_atlas_mode() ) || ! function_exists( 'wc_get_order' ) ) {
        return 'disabled';
    }
    $order = wc_get_order( $order_id );
    if ( ! $order || 'shop_order' !== $order->get_type() ) {
        return 'missing';
    }
    $raw = $order->get_meta( oca_atlas_trade_field() );
    if ( ! $raw ) {
        return 'missing';
    }
    $request = oca_atlas_trade_parse_vat( $raw );
    $result = 'format';
    if ( $request ) {
        $response = wp_remote_post( 'https://ec.europa.eu/taxation_customs/vies/rest-api/check-vat-number', array(
            'timeout' => 8, 'redirection' => 0, 'limit_response_size' => 16384,
            'headers' => array( 'Content-Type' => 'application/json', 'Accept' => 'application/json' ),
            'body' => wp_json_encode( $request ),
        ) );
        $body = ! is_wp_error( $response ) && 200 === wp_remote_retrieve_response_code( $response )
            ? json_decode( wp_remote_retrieve_body( $response ), true ) : null;
        $result = oca_atlas_trade_vies_result( $body );
        if ( 'unavailable' === $result && $attempt < 2 && ! $manual ) {
            $args = array( (int) $order_id, $attempt + 1 );
            if ( ! wp_next_scheduled( 'oca_atlas_check_order_vat', $args ) ) {
                wp_schedule_single_event( time() + ( $attempt + 1 ) * HOUR_IN_SECONDS, 'oca_atlas_check_order_vat', $args );
            }
        }
    }
    // Record evidence only. A VAT number does not grant credit or alter the tax on an order.
    $evidence = array( 'result' => $result, 'checked' => gmdate( 'c' ), 'number' => $raw );
    if ( isset( $body['requestIdentifier'] ) && is_string( $body['requestIdentifier'] ) ) {
        $evidence['request_id'] = sanitize_text_field( $body['requestIdentifier'] );
    }
    $order->update_meta_data( '_oca_atlas_vies', $evidence );
    $order->save_meta_data();
    return $result;
}
add_action( 'oca_atlas_check_order_vat', 'oca_atlas_trade_check', 10, 2 );

function oca_atlas_trade_labels() {
    return array( 'valid' => 'VIES potwierdził numer', 'invalid' => 'VIES nie potwierdził numeru',
        'unavailable' => 'Brak rozstrzygnięcia VIES', 'format' => 'Sprawdź format numeru i prefiks kraju',
        'disabled' => 'Włącz integrację VIES w module', 'missing' => 'Brak zamówienia lub numeru VAT UE' );
}

add_action( 'woocommerce_admin_order_data_after_billing_address', function ( $order ) {
    $info = $order->get_meta( '_oca_atlas_vies' );
    if ( is_array( $info ) ) {
        $labels = oca_atlas_trade_labels();
        echo '<p><strong>VIES</strong><br>' . esc_html( $labels[ $info['result'] ] ?? '' ) . ' · ' . esc_html( $info['number'] ?? '' ) . '<br>' . esc_html( $info['checked'] ?? '' ) . '</p>';
    }
    $date = $order->get_meta( '_oca_atlas_due_date' );
    if ( $date ) {
        echo '<p><strong>Termin płatności B2B</strong> ' . esc_html( $date ) . '</p>';
    }
} );

add_action( 'init', function () {
    register_post_status( 'wc-oca-deferred', array(
        'label' => 'B2B – płatność odroczona', 'public' => false, 'exclude_from_search' => false,
        'show_in_admin_all_list' => true, 'show_in_admin_status_list' => true,
        'label_count' => _n_noop( 'B2B – płatność odroczona (%s)', 'B2B – płatność odroczona (%s)', 'oca-market-atlas' ),
    ) );
} );
add_filter( 'wc_order_statuses', function ( $statuses ) {
    $statuses['wc-oca-deferred'] = 'B2B – płatność odroczona';
    return $statuses;
} );

function oca_atlas_trade_can_defer( $user_id ) {
    return $user_id > 0 && 'yes' === get_user_meta( $user_id, '_oca_atlas_trade_approved', true );
}
add_filter( 'woocommerce_payment_gateways', function ( $gateways ) {
    require_once __DIR__ . '/trade-gateway.php';
    $gateways[] = 'OCA_Atlas_Deferred_Gateway';
    return $gateways;
} );
add_action( 'woocommerce_blocks_payment_method_type_registration', function ( $registry ) {
    if ( class_exists( '\Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType' ) ) {
        require_once __DIR__ . '/trade-block.php';
        $registry->register( new OCA_Atlas_Deferred_Block() );
    }
} );
add_action( 'woocommerce_order_status_oca-deferred', 'wc_maybe_reduce_stock_levels' );
function oca_atlas_trade_unpaid_status( $statuses, $order ) {
    if ( 'oca_atlas_deferred' === $order->get_payment_method() || $order->get_meta( '_oca_atlas_due_date' ) ) {
        $statuses[] = 'oca-deferred';
    }
    return array_unique( $statuses );
}
add_filter( 'woocommerce_valid_order_statuses_for_payment_complete', 'oca_atlas_trade_unpaid_status', 10, 2 );
add_filter( 'woocommerce_valid_order_statuses_for_payment', 'oca_atlas_trade_unpaid_status', 10, 2 );

add_action( 'woocommerce_order_details_after_order_table', function ( $order ) {
    if ( $order->has_status( 'oca-deferred' ) ) {
        echo '<p><strong>Termin płatności</strong> ' . esc_html( $order->get_meta( '_oca_atlas_due_date' ) ) . '</p>';
    }
} );

function oca_atlas_trade_start_form( $task ) {
    echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="oca_atlas_trade"><input type="hidden" name="trade_task" value="' . esc_attr( $task ) . '">';
    wp_nonce_field( 'oca_atlas_trade_' . $task );
}

add_action( 'admin_post_oca_atlas_trade', function () {
    if ( ! current_user_can( 'manage_woocommerce' ) || ! function_exists( 'WC' ) ) {
        wp_die( 'Brak dostępu.', '', array( 'response' => 403 ) );
    }
    $task = sanitize_key( wp_unslash( $_POST['trade_task'] ?? '' ) );
    check_admin_referer( 'oca_atlas_trade_' . $task );
    $notice = 'saved';
    switch ( $task ) {
        case 'settings':
            update_option( 'oca_atlas_vies_enabled', isset( $_POST['vies'] ) ? 'yes' : 'no', false );
            break;
        case 'buyer':
            $user_id = absint( $_POST['buyer'] ?? 0 );
            if ( ! $user_id || ! get_user_by( 'id', $user_id ) ) {
                $notice = 'user';
                break;
            }
            update_user_meta( $user_id, '_oca_atlas_trade_approved', isset( $_POST['approve'] ) ? 'yes' : 'no' );
            break;
        case 'check':
            $notice = oca_atlas_trade_check( absint( $_POST['order'] ?? 0 ), 0, true );
            break;
        default:
            wp_die( 'Nieznana operacja.', '', array( 'response' => 400 ) );
    }
    $return = wp_get_referer() ?: admin_url();
    wp_safe_redirect( add_query_arg( 'oca_trade_notice', $notice, $return ) );
    exit;
} );

require_once __DIR__ . '/trade-ledger.php';

function oca_atlas_trade_render() {
    if ( ! function_exists( 'WC' ) || ! current_user_can( 'manage_woocommerce' ) ) {
        echo '<p>Wymagany WooCommerce i uprawnienia do zarządzania sklepem.</p>';
        return;
    }
    $notice = sanitize_key( wp_unslash( $_GET['oca_trade_notice'] ?? '' ) );
    $messages = oca_atlas_trade_labels() + array( 'saved' => 'Zapisano ustawienia.', 'user' => 'Nie znaleziono konta.' );
    if ( isset( $messages[ $notice ] ) ) {
        echo '<p role="status"><strong>' . esc_html( $messages[ $notice ] ) . '</strong></p>';
    }
    echo '<h2>VAT e-commerce</h2><p>Raport podatków WooCommerce prezentuje kwoty z zamówień według podatku i okresu. Stawki, klasy i kraj naliczenia ustalasz w ustawieniach sklepu.</p>';
    echo '<p><a class="button" href="' . esc_url( admin_url( 'admin.php?page=wc-admin&path=/analytics/taxes' ) ) . '">Statystyki VAT</a> <a class="button" href="' . esc_url( admin_url( 'admin.php?page=wc-settings&tab=tax' ) ) . '">Klasy i stawki VAT</a></p>';
    oca_atlas_trade_ledger();
    echo '<h2>Weryfikacja VIES</h2><p>Po włączeniu formularz zamówienia przyjmie numer VAT UE z prefiksem. W trybie automatycznym WordPress prześle ten numer do usługi Komisji Europejskiej po złożeniu zamówienia. W trybie ręcznym wybierasz zamówienie poniżej. Wynik i czas sprawdzenia znajdziesz na karcie zamówienia.</p>';
    oca_atlas_trade_start_form( 'settings' );
    echo '<label><input type="checkbox" name="vies" value="yes" ' . checked( oca_atlas_trade_enabled(), true, false ) . '> Włącz pole VAT UE i połączenie z VIES</label> ';
    submit_button( 'Zapisz', 'secondary', 'submit', false );
    echo '</form><br>';
    oca_atlas_trade_start_form( 'check' );
    echo '<label>ID zamówienia <input type="number" min="1" required name="order"></label> ';
    submit_button( 'Sprawdź w VIES', 'secondary', 'submit', false );
    echo '</form><h2>B2B · płatność odroczona</h2><p>Włącz metodę płatności, określ termin i limit pojedynczego zamówienia w walucie bazowej sklepu. Przyznaj dostęp zweryfikowanemu kupującemu. Zamówienie pozostaje nieopłacone do rozliczenia.</p>';
    echo '<p><a class="button" href="' . esc_url( admin_url( 'admin.php?page=wc-settings&tab=checkout&section=oca_atlas_deferred' ) ) . '">Ustaw bramkę i termin</a></p>';
    oca_atlas_trade_start_form( 'buyer' );
    echo '<label>ID konta kupującego <input type="number" required min="1" name="buyer"></label> <label><input type="checkbox" name="approve" value="yes"> Przyznaj uprawnienie (odznaczenie je cofa)</label> ';
    submit_button( 'Zapisz uprawnienie', 'secondary', 'submit', false );
    echo '</form>';
}
add_action( 'oca_atlas_tab_trade', 'oca_atlas_trade_render' );
