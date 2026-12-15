<?php
/** Return case management. WooCommerce remains the source of order ownership and items. */
defined( 'ABSPATH' ) || exit;

add_action( 'init', function() {
    register_post_type( 'oca_atlas_return', array( 'label' => 'Zwroty Atlas', 'public' => false, 'show_ui' => false, 'supports' => array( 'title' ), 'can_export' => false ) );
} );

function oca_atlas_rma_url( $order_id = 0 ) {
    $url = add_query_arg( 'oca_atlas_returns', '1', home_url( '/' ) );
    return $order_id ? add_query_arg( 'order', $order_id, $url ) : $url;
}

function oca_atlas_rma_signature( $order, $expiry ) {
    $data = implode( '|', array( 'rma-v1', get_current_blog_id(), $order->get_id(), $order->get_order_key(), $order->get_billing_email(), $expiry ) );
    return hash_hmac( 'sha256', $data, wp_salt( 'auth' ) );
}

function oca_atlas_rma_authorized( $order, $expiry, $signature ) {
    if ( ! $order || ! $order->get_id() || $order->get_type() !== 'shop_order' ) { return false; }
    if ( is_user_logged_in() && (int) $order->get_customer_id() === get_current_user_id() ) { return true; }
    return $expiry >= time() && $expiry <= time() + DAY_IN_SECONDS && is_string( $signature )
        && hash_equals( oca_atlas_rma_signature( $order, $expiry ), $signature );
}

function oca_atlas_rma_post_value( $key ) {
    return isset( $_POST[ $key ] ) && is_scalar( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( (string) $_POST[ $key ] ) ) : '';
}

function oca_atlas_rma_send_link() {
    check_admin_referer( 'oca_atlas_return_link' );
    $id = absint( oca_atlas_rma_post_value( 'order' ) );
    $email = sanitize_email( oca_atlas_rma_post_value( 'email' ) );
    $order = $id ? wc_get_order( $id ) : false;
    if ( $order && $order->get_type() === 'shop_order' && $email && strcasecmp( $order->get_billing_email(), $email ) === 0 ) {
        $key = 'oca_rma_mail_' . $id;
        if ( ! get_transient( $key ) ) {
            set_transient( $key, 1, 15 * MINUTE_IN_SECONDS );
            $expiry = time() + DAY_IN_SECONDS;
            $link = add_query_arg( array( 'expires' => $expiry, 'token' => oca_atlas_rma_signature( $order, $expiry ) ), oca_atlas_rma_url( $id ) );
            wp_mail( $order->get_billing_email(), 'Formularz zwrotu – dostęp do zamówienia', "Otrzymaliśmy prośbę o dostęp do formularza zwrotu. Link jest ważny 24 godziny.\n\n" . esc_url_raw( $link ) );
        }
    }
    wp_safe_redirect( add_query_arg( 'sent', '1', oca_atlas_rma_url() ) ); exit;
}
add_action( 'admin_post_oca_atlas_return_link', 'oca_atlas_rma_send_link' );
add_action( 'admin_post_nopriv_oca_atlas_return_link', 'oca_atlas_rma_send_link' );

function oca_atlas_rma_states() {
    return array( 'new' => 'Zgłoszony', 'review' => 'W rozpatrzeniu', 'accepted' => 'Zaakceptowany', 'closed' => 'Zakończony', 'declined' => 'Odrzucony' );
}

function oca_atlas_rma_notify_customer( $order, $case_id, $state ) {
    $labels = oca_atlas_rma_states();
    if ( ! $order || ! isset( $labels[ $state ] ) || ! is_email( $order->get_billing_email() ) ) { return; }
    $message = 'Zamówienie #' . $order->get_order_number() . '. Status zgłoszenia #' . $case_id . ': ' . $labels[ $state ] . ".\n\n";
    wp_mail( $order->get_billing_email(), 'Zwrot #' . $case_id . ' · ' . $labels[ $state ], $message . oca_atlas_rma_url( $order->get_id() ) );
}

function oca_atlas_rma_cases( $order ) {
    return get_posts( array(
        'post_type' => 'oca_atlas_return', 'post_status' => 'private', 'numberposts' => -1,
        'meta_key' => '_oca_order', 'meta_value' => $order->get_id(), 'fields' => 'ids',
        'suppress_filters' => true,
    ) );
}

function oca_atlas_rma_available( $order, $cases ) {
    $reserved = array();
    foreach ( $cases as $case ) {
        if ( get_post_meta( $case, '_oca_state', true ) === 'declined' ) { continue; }
        foreach ( (array) get_post_meta( $case, '_oca_lines', true ) as $id => $qty ) {
            $reserved[ $id ] = ( $reserved[ $id ] ?? 0 ) + (int) $qty;
        }
    }
    $available = array();
    foreach ( $order->get_items() as $id => $item ) {
        $available[ $id ] = max( 0, (int) $item->get_quantity() - ( $reserved[ $id ] ?? 0 ) );
    }
    return $available;
}

function oca_atlas_rma_submit() {
    $id = absint( oca_atlas_rma_post_value( 'order' ) );
    check_admin_referer( 'oca_atlas_return_' . $id );
    $order = wc_get_order( $id );
    $expiry = absint( oca_atlas_rma_post_value( 'expires' ) );
    $token = oca_atlas_rma_post_value( 'token' );
    if ( ! oca_atlas_rma_authorized( $order, $expiry, $token ) ) { wp_die( 'Pobierz nowy link do formularza.', '', array( 'response' => 403 ) ); }
    $uuid = oca_atlas_rma_post_value( 'request' );
    if ( ! wp_is_uuid( $uuid, 4 ) ) { wp_die( 'Odśwież formularz.' ); }
    $raw = isset( $_POST['qty'] ) && is_array( $_POST['qty'] ) ? wp_unslash( $_POST['qty'] ) : array();
    $qty = array();
    foreach ( $raw as $item_id => $n ) {
        if ( ! is_scalar( $n ) || ! ctype_digit( (string) $item_id ) || ! preg_match( '/^\d{1,8}$/D', (string) $n ) ) { wp_die( 'Błędna liczba sztuk.' ); }
        if ( (int) $n > 0 ) { $qty[ (int) $item_id ] = (int) $n; }
    }
    if ( ! $qty ) { wp_die( 'Wybierz przynajmniej jedną sztukę.' ); }
    $reason = wp_html_excerpt( sanitize_textarea_field( oca_atlas_rma_post_value( 'reason' ) ), 800 );
    // Serialize the short quantity check/insert against other returns for the same order.
    global $wpdb;
    $lock = 'oca_rma_lock_' . $id;
    $owner = ( time() + 120 ) . '|' . wp_generate_uuid4();
    // A unique option name works on normal WordPress databases and SQLite.
    // Replace an abandoned lease only if its exact value still matches.
    $existing = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $lock ) );
    if ( null === $existing ) {
        $suppressed = $wpdb->suppress_errors();
        $acquired = $wpdb->insert( $wpdb->options, array( 'option_name' => $lock, 'option_value' => $owner, 'autoload' => 'no' ) );
        $wpdb->suppress_errors( $suppressed );
    } elseif ( (int) $existing < time() ) {
        $acquired = $wpdb->update( $wpdb->options, array( 'option_value' => $owner ), array( 'option_name' => $lock, 'option_value' => $existing ) );
    } else {
        $acquired = false;
    }
    if ( ! $acquired ) { wp_die( 'Trwa zapis innego zgłoszenia. Spróbuj ponownie.', '', array( 'response' => 503 ) ); }
    $error = '';
    $case_id = 0;
    $created = false;
    try {
        $cases = oca_atlas_rma_cases( $order );
        foreach ( $cases as $case ) {
            if ( get_post_meta( $case, '_oca_request', true ) === $uuid ) { $case_id = $case; break; }
        }
        if ( ! $case_id ) {
            $allowed = oca_atlas_rma_available( $order, $cases );
            foreach ( $qty as $item_id => $n ) {
                if ( ! isset( $allowed[ $item_id ] ) || $n > $allowed[ $item_id ] ) { $error = 'Sprawdź pozycje i ilości dostępne do zgłoszenia.'; break; }
            }
            if ( ! $error ) {
                $case_id = wp_insert_post( array(
                    'post_type' => 'oca_atlas_return', 'post_status' => 'private', 'post_title' => 'Zwrot #' . $id,
                    'meta_input' => array( '_oca_order' => $id, '_oca_request' => $uuid, '_oca_lines' => $qty, '_oca_reason' => $reason, '_oca_state' => 'new' ),
                ), true );
                if ( ! $case_id || is_wp_error( $case_id ) ) { $error = 'Nie zapisano zgłoszenia. Spróbuj ponownie.'; }
                else { $created = true; }
            }
        }
    } finally { $wpdb->delete( $wpdb->options, array( 'option_name' => $lock, 'option_value' => $owner ) ); }
    if ( $error ) { wp_die( esc_html( $error ) ); }
    if ( $created ) {
        $order->add_order_note( 'OCA Market Atlas: zgłoszenie zwrotu #' . $case_id );
        if ( 'auto' === oca_atlas_mode() ) {
            oca_atlas_rma_notify_customer( $order, $case_id, 'new' );
            wp_mail( get_option( 'admin_email' ), 'Nowe zgłoszenie zwrotu #' . $case_id, 'Zamówienie #' . $order->get_order_number() . '. Sprawdź zgłoszenie w panelu OCA Market Atlas.' );
        }
    }
    $args = array( 'saved' => '1' );
    if ( $token ) { $args['token'] = $token; $args['expires'] = $expiry; }
    wp_safe_redirect( add_query_arg( $args, oca_atlas_rma_url( $id ) ) ); exit;
}
add_action( 'admin_post_oca_atlas_return_submit', 'oca_atlas_rma_submit' );
add_action( 'admin_post_nopriv_oca_atlas_return_submit', 'oca_atlas_rma_submit' );

function oca_atlas_rma_form( $order = false, $expiry = 0, $token = '' ) {
    if ( ! function_exists( 'wc_get_order' ) ) { return ''; }
    ob_start();
    if ( ! oca_atlas_rma_authorized( $order, $expiry, $token ) ) {
        ?>
        <p>Podaj numer zamówienia i adres e-mail użyty przy zakupie. Wyślemy na ten adres prywatny link do zgłoszenia.</p>
        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
        <input type="hidden" name="action" value="oca_atlas_return_link"><?php wp_nonce_field( 'oca_atlas_return_link' ); ?>
        <p><label>Numer zamówienia (ID) <input type="number" name="order" min="1" required></label></p>
        <p><label>Adres e-mail <input type="email" name="email" autocomplete="email" required></label></p>
        <button type="submit">Wyślij link do formularza</button></form>
        <?php return ob_get_clean();
    }
    $cases = oca_atlas_rma_cases( $order );
    $available = oca_atlas_rma_available( $order, $cases );
    $states = oca_atlas_rma_states();
    echo '<h2>Zamówienie ' . esc_html( $order->get_order_number() ) . '</h2>';
    foreach ( $cases as $case ) {
        echo '<p>Zgłoszenie <strong>#' . (int) $case . '</strong> · ' . esc_html( $states[ get_post_meta( $case, '_oca_state', true ) ] ?? 'W toku' ) . '</p>';
    }
    if ( ! array_sum( $available ) ) { echo '<p>Wszystkie pozycje zostały już zgłoszone.</p>'; return ob_get_clean(); }
    ?>
    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
    <?php wp_nonce_field( 'oca_atlas_return_' . $order->get_id(), '_wpnonce', false ); ?>
    <?php foreach ( array( 'action' => 'oca_atlas_return_submit', 'request' => wp_generate_uuid4(), 'order' => $order->get_id(), 'expires' => $expiry, 'token' => $token ) as $k => $v ) {
        echo '<input type="hidden" name="' . esc_attr( $k ) . '" value="' . esc_attr( $v ) . '">';
    } ?>
    <p>Wpisz liczbę sztuk do zwrotu przy wybranych pozycjach.</p>
    <?php foreach ( $order->get_items() as $id => $item ) { if ( empty( $available[ $id ] ) ) { continue; } ?>
    <p><label><?php echo esc_html( $item->get_name() ); ?> <input type="number" name="qty[<?php echo (int) $id; ?>]" min="0" max="<?php echo (int) $available[ $id ]; ?>" value="0" required></label></p>
    <?php } ?>
    <p><label>Wiadomość do sklepu (opcjonalna)<br><textarea name="reason" maxlength="800" rows="3"></textarea></label></p>
    <button type="submit">Zgłoś zwrot</button></form>
    <?php return ob_get_clean();
}

add_shortcode( 'oca_atlas_returns', function() { return oca_atlas_rma_form(); } );
add_filter( 'woocommerce_my_account_my_orders_actions', function( $actions, $order ) {
    $actions['oca_return'] = array( 'name' => 'Zgłoś zwrot', 'url' => oca_atlas_rma_url( $order->get_id() ) );
    return $actions;
}, 10, 2 );
add_action( 'woocommerce_email_after_order_table', function( $order, $sent_to_admin, $plain ) {
    if ( $sent_to_admin || ! $order ) { return; }
    $url = oca_atlas_rma_url( $order->get_id() );
    if ( $plain ) { echo "\nFormularz zwrotu (ID " . (int) $order->get_id() . '): ' . esc_url_raw( $url ) . "\n"; }
    else { echo '<p><a href="' . esc_url( $url ) . '">Formularz zwrotu</a> · ID zamówienia ' . (int) $order->get_id() . '</p>'; }
}, 20, 3 );

add_action( 'template_redirect', function() {
    if ( ! isset( $_GET['oca_atlas_returns'] ) || ! function_exists( 'wc_get_order' ) ) { return; }
    if ( ! defined( 'DONOTCACHEPAGE' ) ) { define( 'DONOTCACHEPAGE', true ); }
    nocache_headers();
    header( 'Referrer-Policy: no-referrer' );
    header( 'X-Robots-Tag: noindex, nofollow' );
    header( 'Content-Type: text/html; charset=UTF-8' );
    $id = isset( $_GET['order'] ) && is_scalar( $_GET['order'] ) ? absint( $_GET['order'] ) : 0;
    $expires = isset( $_GET['expires'] ) && is_scalar( $_GET['expires'] ) ? absint( $_GET['expires'] ) : 0;
    $token = isset( $_GET['token'] ) && is_string( $_GET['token'] ) ? sanitize_text_field( wp_unslash( $_GET['token'] ) ) : '';
    ?><!doctype html><html lang="pl"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Zgłoś zwrot</title>
    <style>body{margin:3rem auto;padding:0 1.25rem;max-width:38rem;font:1rem/1.6 system-ui;color:#17262e}input,button,textarea{font:inherit;padding:.45rem;border:1px solid #87939b;border-radius:.3rem;max-width:100%;box-sizing:border-box}button{background:#183c3f;color:white;cursor:pointer}h1{line-height:1.2}label{display:block}</style>
    <main><a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php echo esc_html( get_bloginfo( 'name' ) ); ?></a><h1>Zgłoś zwrot produktu</h1>
    <?php if ( isset( $_GET['sent'] ) ) { echo '<p>Jeżeli podane dane pasują do zamówienia, wiadomość trafi na adres kupującego.</p>'; }
    $order = $id ? wc_get_order( $id ) : false;
    if ( isset( $_GET['saved'] ) && oca_atlas_rma_authorized( $order, $expires, $token ) ) { echo '<p>Zgłoszenie jest zapisane.</p>'; }
    echo oca_atlas_rma_form( $order, $expires, $token ); ?></main></html><?php exit;
} );

add_action( 'admin_post_oca_atlas_return_status', function() {
    if ( ! current_user_can( 'manage_woocommerce' ) ) { wp_die( 'Brak dostępu.', '', array( 'response' => 403 ) ); }
    $case = absint( oca_atlas_rma_post_value( 'case_id' ) );
    check_admin_referer( 'oca_atlas_return_status_' . $case );
    $state = oca_atlas_rma_post_value( 'state' );
    if ( 'oca_atlas_return' !== get_post_type( $case ) || ! isset( oca_atlas_rma_states()[ $state ] ) ) { wp_die( 'Błędne zgłoszenie.' ); }
    $previous = get_post_meta( $case, '_oca_state', true );
    if ( $state !== $previous ) {
        // Reopening rejected lines could reserve more units than were purchased.
        if ( 'declined' === $previous && 'declined' !== $state ) {
            wp_die( 'Utwórz nowe zgłoszenie dla ponownego rozpatrzenia odrzuconych pozycji.' );
        }
        update_post_meta( $case, '_oca_state', $state );
        if ( 'auto' === oca_atlas_mode() || isset( $_POST['notify'] ) ) {
            oca_atlas_rma_notify_customer( wc_get_order( get_post_meta( $case, '_oca_order', true ) ), $case, $state );
        }
    }
    wp_safe_redirect( wp_get_referer() ?: admin_url() ); exit;
} );

function oca_atlas_rma_admin() {
    echo '<h2>Zwroty online</h2><p><a href="' . esc_url( oca_atlas_rma_url() ) . '">Otwórz formularz klienta</a>. Zgłoszenie zapisuje pozycje i ilości. Rozliczenie finansowe wykonuje sprzedawca w zamówieniu WooCommerce.</p>';
    $page = max( 1, isset( $_GET['rma_page'] ) && is_scalar( $_GET['rma_page'] ) ? absint( $_GET['rma_page'] ) : 1 );
    $list = new WP_Query( array( 'post_type' => 'oca_atlas_return', 'post_status' => 'private', 'posts_per_page' => 20, 'paged' => $page ) );
    $states = oca_atlas_rma_states();
    if ( ! $list->post_count ) { echo '<p>Brak zgłoszeń na tej stronie.</p>'; }
    foreach ( $list->posts as $post ) {
        $case = $post->ID;
        $order = wc_get_order( get_post_meta( $case, '_oca_order', true ) );
        if ( ! $order ) { continue; }
        echo '<hr><h3>Zgłoszenie #' . (int) $case . '</h3><a href="' . esc_url( $order->get_edit_order_url() ) . '">Zamówienie ' . esc_html( $order->get_order_number() ) . '</a><ul>';
        foreach ( (array) get_post_meta( $case, '_oca_lines', true ) as $id => $n ) {
            $item = $order->get_item( $id );
            echo '<li>' . esc_html( $item ? $item->get_name() : '#' . $id ) . ' × ' . (int) $n . '</li>';
        }
        echo '</ul><p>' . esc_html( get_post_meta( $case, '_oca_reason', true ) ) . '</p>';
        echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
        wp_nonce_field( 'oca_atlas_return_status_' . $case );
        echo '<input type="hidden" name="action" value="oca_atlas_return_status"><input type="hidden" name="case_id" value="' . (int) $case . '"><label>Status <select name="state">';
        foreach ( $states as $key => $label ) {
            echo '<option value="' . esc_attr( $key ) . '" ' . selected( $key, get_post_meta( $case, '_oca_state', true ), false ) . '>' . esc_html( $label ) . '</option>';
        }
        echo '</select></label> ';
        if ( 'manual' === oca_atlas_mode() ) { echo '<label><input type="checkbox" name="notify"> Powiadom klienta</label> '; }
        echo '<button class="button">Zapisz status</button></form>';
    }
    if ( $page > 1 ) { echo '<a href="' . esc_url( add_query_arg( 'rma_page', $page - 1 ) ) . '">Poprzednia strona</a> '; }
    if ( $page < $list->max_num_pages ) { echo '<a href="' . esc_url( add_query_arg( 'rma_page', $page + 1 ) ) . '">Następna strona</a>'; }
}
