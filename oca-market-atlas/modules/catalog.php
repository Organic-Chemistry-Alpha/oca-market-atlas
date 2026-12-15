<?php
/** Merchant catalog, native WooCommerce checkout, editorial tools and technical SEO. */
defined( 'ABSPATH' ) || exit;

function oca_atlas_catalog_settings() {
    return wp_parse_args( (array) get_option( 'oca_atlas_catalog', array() ), array(
        'feed' => 0, 'auto_drafts' => 0, 'recommend' => 1, 'button' => 0, 'audit_auto' => 1,
        'ids' => array(), 'blog_ids' => array(), 'property' => '',
    ) );
}

function oca_atlas_catalog_ids( $input ) {
    return array_values( array_unique( array_filter( array_map( 'absint', preg_split( '/[\s,;]+/', (string) $input ) ) ) ) );
}

function oca_atlas_catalog_public( $product ) {
    if ( ! $product || 'publish' !== $product->get_status() ) {
        return false;
    }
    $id = $product->get_parent_id() ?: $product->get_id();
    $post = get_post( $id );
    return $post && 'publish' === $post->post_status && '' === $post->post_password
        && 'hidden' !== get_post_meta( $id, '_visibility', true )
        && ! has_term( 'exclude-from-catalog', 'product_visibility', $id );
}

function oca_atlas_catalog_feed_fields( $product, $parent = false ) {
    if ( ! oca_atlas_catalog_public( $product ) || ! $product->is_type( array( 'simple', 'variation' ) ) ) {
        return array();
    }
    $price = wc_get_price_to_display( $product );
    $image = wp_get_attachment_image_url( $product->get_image_id(), 'full' );
    $description = $product->get_description() ?: $product->get_short_description();
    if ( $parent ) {
        $description = $description ?: ( $parent->get_description() ?: $parent->get_short_description() );
        $image = $image ?: wp_get_attachment_image_url( $parent->get_image_id(), 'full' );
        if ( in_array( '', $product->get_variation_attributes(), true ) ) {
            return array(); // A wildcard variation lacks a single landing-page selection.
        }
    }
    $description = trim( wp_strip_all_tags( strip_shortcodes( $description ) ) );
    if ( ! $image || '' === $description || (float) $price <= 0 ) {
        return array();
    }
    $status = $product->get_stock_status();
    if ( 'onbackorder' === $status || $product->is_on_backorder( 1 ) ) {
        return array(); // No confirmed availability_date available from WooCommerce.
    }
    $fields = array(
        'id' => (string) $product->get_id(),
        'title' => wp_html_excerpt( wp_strip_all_tags( $product->get_name() ), 150, '' ),
        'description' => wp_html_excerpt( $description, 5000, '' ),
        'link' => $product->get_permalink(), 'image_link' => $image,
        'price' => number_format( (float) $price, wc_get_price_decimals(), '.', '' ) . ' ' . get_woocommerce_currency(),
        'availability' => $product->is_in_stock() ? 'in_stock' : 'out_of_stock',
    );
    if ( $parent ) {
        $fields['item_group_id'] = (string) $parent->get_id();
        foreach ( array( 'color' => array( 'color','colour','kolor' ), 'size' => array( 'size','rozmiar' ),
            'material' => array( 'material','materiał' ), 'pattern' => array( 'pattern','wzor' ) ) as $key => $names ) {
            foreach ( $names as $name ) {
                $value = $product->get_attribute( 'pa_' . $name ) ?: $product->get_attribute( $name );
                if ( $value ) {
                    $fields[ $key ] = $value;
                    break;
                }
            }
        }
    }
    $brand_id = $parent ? $parent->get_id() : $product->get_id();
    if ( taxonomy_exists( 'product_brand' ) ) {
        $brands = wc_get_product_terms( $brand_id, 'product_brand', array( 'fields' => 'names' ) );
        if ( ! empty( $brands ) && ! is_wp_error( $brands ) ) {
            $fields['brand'] = reset( $brands );
        }
    }
    if ( is_callable( array( $product, 'get_global_unique_id' ) ) ) {
        $gtin = $product->get_global_unique_id();
        if ( preg_match( '/^(?:\d{8}|\d{12,14})$/D', $gtin ) ) {
            $fields['gtin'] = $gtin;
        }
    }
    return apply_filters( 'oca_atlas_merchant_fields', $fields, $product, $parent );
}

function oca_atlas_catalog_xml( $value ) {
    $value = preg_replace( '/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', (string) $value );
    return htmlspecialchars( $value ?? '', ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' );
}

function oca_atlas_catalog_feed_item( $product, $parent = false ) {
    $fields = oca_atlas_catalog_feed_fields( $product, $parent );
    if ( empty( $fields ) ) {
        return;
    }
    echo "<item>\n";
    foreach ( $fields as $tag => $value ) {
        if ( preg_match( '/^[a-z][a-z0-9_]*$/D', $tag ) && is_scalar( $value ) ) {
            echo '<g:' . $tag . '>' . oca_atlas_catalog_xml( $value ) . '</g:' . $tag . ">\n";
        }
    }
    echo "</item>\n";
}

function oca_atlas_catalog_feed() {
    if ( ! isset( $_GET['oca_atlas_feed'] ) || 'products' !== $_GET['oca_atlas_feed'] ) {
        return;
    }
    $options = oca_atlas_catalog_settings();
    if ( ! $options['feed'] || ! function_exists( 'wc_get_products' ) ) {
        status_header( 404 );
        exit;
    }
    nocache_headers();
    header( 'Content-Type: application/rss+xml; charset=UTF-8' );
    header( 'X-Robots-Tag: noindex' );
    echo '<?xml version="1.0" encoding="UTF-8"?><rss version="2.0" xmlns:g="http://base.google.com/ns/1.0"><channel>';
    echo '<title>' . oca_atlas_catalog_xml( get_bloginfo( 'name' ) ) . '</title><link>' . oca_atlas_catalog_xml( home_url( '/' ) ) . '</link><description>Katalog produktowy WooCommerce</description>';
    $manual = 'manual' === oca_atlas_mode();
    if ( ! $manual || $options['ids'] ) {
        $page = 1;
        do {
            $args = array( 'status' => 'publish', 'type' => array( 'simple', 'variable' ), 'limit' => 50, 'page' => $page++, 'orderby' => 'ID', 'order' => 'ASC' );
            if ( $manual ) {
                $args['include'] = $options['ids'];
            }
            $products = wc_get_products( $args );
            foreach ( $products as $product ) {
                if ( ! oca_atlas_catalog_public( $product ) ) {
                    continue;
                }
                if ( $product->is_type( 'variable' ) ) {
                    foreach ( $product->get_visible_children() as $id ) {
                        oca_atlas_catalog_feed_item( wc_get_product( $id ), $product );
                    }
                } else {
                    oca_atlas_catalog_feed_item( $product );
                }
            }
        } while ( count( $products ) === 50 );
    }
    echo '</channel></rss>';
    exit;
}
add_action( 'template_redirect', 'oca_atlas_catalog_feed', 0 );

function oca_atlas_catalog_cross_sells( $ids, $product ) {
    $opts = oca_atlas_catalog_settings();
    if ( ! $opts['recommend'] || $ids || 'manual' === oca_atlas_mode() || ! $product || ! $product->get_id() ) {
        return $ids;
    }
    // A cached WooCommerce taxonomy match fills products without a curated list.
    return wc_get_related_products( $product->get_id(), 4, array( $product->get_id() ) );
}
add_filter( 'woocommerce_product_get_cross_sell_ids', 'oca_atlas_catalog_cross_sells', 20, 2 );

function oca_atlas_catalog_button( $atts ) {
    if ( ! function_exists( 'wc_get_product' ) ) {
        return '';
    }
    $atts = shortcode_atts( array( 'id' => get_the_ID() ), $atts );
    $product = wc_get_product( absint( $atts['id'] ) );
    if ( ! oca_atlas_catalog_public( $product ) || ! $product->is_purchasable() || ! $product->is_in_stock() ) {
        return '';
    }
    if ( ! $product->is_type( 'simple' ) ) {
        return '<a class="button" href="' . esc_url( $product->get_permalink() ) . '">Wybierz opcje produktu</a>';
    }
    // POST protects cart contents from preloaders following checkout links.
    return '<form method="post" class="oca-atlas-buy" action="' . esc_url( $product->get_permalink() ) . '">'
        . '<input type="hidden" name="add-to-cart" value="' . esc_attr( $product->get_id() ) . '">'
        . '<input type="hidden" name="oca_atlas_buy" value="1"><button class="button" type="submit">Kup teraz</button></form>';
}
add_shortcode( 'oca_atlas_buy', 'oca_atlas_catalog_button' );
add_action( 'woocommerce_after_add_to_cart_form', function () {
    if ( oca_atlas_catalog_settings()['button'] && 'auto' === oca_atlas_mode() ) {
        global $product;
        if ( $product && $product->is_type( 'simple' ) ) {
            echo oca_atlas_catalog_button( array( 'id' => $product->get_id() ) );
        }
    }
} );
add_filter( 'woocommerce_add_to_cart_redirect', function ( $url ) {
    return isset( $_POST['oca_atlas_buy'] ) && '1' === $_POST['oca_atlas_buy'] ? wc_get_checkout_url() : $url;
} );

function oca_atlas_catalog_draft( $id ) {
    $product = wc_get_product( absint( $id ) );
    if ( ! oca_atlas_catalog_public( $product ) ) {
        return new WP_Error( 'product', 'Wybierz opublikowany, publiczny produkt.' );
    }
    $lock = 'oca_atlas_blog_lock_' . $product->get_id();
    if ( ! add_option( $lock, time(), '', false ) ) {
        return new WP_Error( 'busy', 'Przygotowanie tego szkicu już trwa.' );
    }
    try {
        $old = absint( get_post_meta( $id, '_oca_atlas_blog_post', true ) );
        if ( $old && get_post( $old ) ) {
            return $old;
        }
        $title = $product->get_name();
        $draft = wp_insert_post( wp_slash( array(
            'post_type' => 'post', 'post_status' => 'draft', 'post_title' => 'Poradnik zakupowy – ' . $title,
            'post_content' => '<!-- wp:paragraph --><p>' . esc_html( wp_trim_words( wp_strip_all_tags( $product->get_short_description() ), 70 ) )
                . '</p><!-- /wp:paragraph --><!-- wp:heading --><h2 class="wp-block-heading">Na co zwrócić uwagę przy wyborze?</h2><!-- /wp:heading -->'
                . '<!-- wp:paragraph --><p>[Uzupełnij o zastosowanie, parametry i wskazówki dla klienta.]</p><!-- /wp:paragraph -->'
                . '<!-- wp:paragraph --><p><a href="' . esc_url( $product->get_permalink() ) . '">Zobacz produkt ' . esc_html( $title ) . '</a></p><!-- /wp:paragraph -->',
            'meta_input' => array( '_oca_atlas_source_product' => $id ),
        ) ), true );
        if ( ! is_wp_error( $draft ) ) {
            update_post_meta( $id, '_oca_atlas_blog_post', $draft );
        }
        return $draft;
    } finally {
        delete_option( $lock );
    }
}
add_action( 'transition_post_status', function ( $new, $old, $post ) {
    if ( 'product' === $post->post_type && 'publish' === $new && 'publish' !== $old
        && 'auto' === oca_atlas_mode() && oca_atlas_catalog_settings()['auto_drafts'] ) {
        if ( ! wp_next_scheduled( 'oca_atlas_blog_draft', array( $post->ID ) ) ) {
            wp_schedule_single_event( time() + 60, 'oca_atlas_blog_draft', array( $post->ID ) );
        }
    }
}, 10, 3 );
add_action( 'oca_atlas_blog_draft', function ( $id ) {
    if ( function_exists( 'wc_get_product' ) && 'auto' === oca_atlas_mode() && oca_atlas_catalog_settings()['auto_drafts'] ) {
        oca_atlas_catalog_draft( $id );
    }
} );

add_shortcode( 'oca_atlas_blog', function () {
    $args = array( 'numberposts' => 6, 'post_status' => 'publish', 'has_password' => false );
    if ( 'manual' === oca_atlas_mode() ) {
        $ids = oca_atlas_catalog_settings()['blog_ids'];
        if ( ! $ids ) {
            return '';
        }
        $args['post__in'] = $ids;
        $args['orderby'] = 'post__in';
    }
    $items = '';
    foreach ( get_posts( $args ) as $post ) {
        $items .= '<li><a href="' . esc_url( get_permalink( $post ) ) . '">' . esc_html( get_the_title( $post ) ) . '</a></li>';
    }
    return $items ? '<nav aria-label="Blog sklepu"><ul>' . $items . '</ul></nav>' : '';
} );

require_once __DIR__ . '/catalog-seo.php';

function oca_atlas_catalog_schedule_audit( $id ) {
    if ( 'auto' !== oca_atlas_mode() || ! oca_atlas_catalog_settings()['audit_auto'] || 'publish' !== get_post_status( $id ) ) {
        return;
    }
    $args = array( absint( $id ) );
    if ( ! wp_next_scheduled( 'oca_atlas_audit_product', $args ) ) {
        wp_schedule_single_event( time() + 90 + absint( $id ) % 180, 'oca_atlas_audit_product', $args );
    }
}
add_action( 'woocommerce_new_product', 'oca_atlas_catalog_schedule_audit' );
add_action( 'woocommerce_update_product', 'oca_atlas_catalog_schedule_audit' );
add_action( 'oca_atlas_audit_product', function ( $id ) {
    if ( 'auto' !== oca_atlas_mode() || ! oca_atlas_catalog_settings()['audit_auto'] || ! function_exists( 'wc_get_product' )
        || ! oca_atlas_catalog_public( wc_get_product( $id ) ) ) {
        return;
    }
    $report = oca_atlas_catalog_audit( $id );
    if ( is_wp_error( $report ) ) {
        $report = array( 'Produkt' => get_the_title( $id ), 'Wynik' => $report->get_error_message() );
    }
    $report['Czas audytu automatycznego'] = current_time( 'Y-m-d H:i' );
    update_option( 'oca_atlas_latest_audit', $report, false );
} );


function oca_atlas_catalog_action() {
    if ( ! current_user_can( 'manage_woocommerce' ) ) {
        wp_die( 'Brak uprawnień.', '', array( 'response' => 403 ) );
    }
    check_admin_referer( 'oca_atlas_catalog' );
    $op = sanitize_key( wp_unslash( $_POST['operation'] ?? '' ) );
    $id = absint( $_POST['product_id'] ?? 0 );
    $result = true;
    $notice = '';
    switch ( $op ) {
        case 'settings':
            $opts = array();
            foreach ( array( 'feed', 'auto_drafts', 'button', 'recommend', 'audit_auto' ) as $key ) {
                $opts[ $key ] = isset( $_POST[ $key ] ) ? 1 : 0;
            }
            foreach ( array( 'ids', 'blog_ids' ) as $key ) {
                $opts[ $key ] = oca_atlas_catalog_ids( wp_unslash( $_POST[ $key ] ?? '' ) );
            }
            $opts['property'] = trim( sanitize_text_field( wp_unslash( $_POST['property'] ?? '' ) ) );
            update_option( 'oca_atlas_catalog', $opts, false );
            $notice = 'Zapisano ustawienia katalogu.';
            break;
        case 'audit':
            $result = oca_atlas_catalog_audit( $id );
            if ( ! is_wp_error( $result ) ) {
                set_transient( 'oca_atlas_audit_' . get_current_user_id(), $result, HOUR_IN_SECONDS );
                $notice = 'Zakończono audyt publicznej karty produktu.';
            }
            break;
        case 'draft':
            if ( ! current_user_can( 'edit_posts' ) ) {
                wp_die( 'Brak uprawnień do tworzenia wpisów.', '', array( 'response' => 403 ) );
            }
            $result = oca_atlas_catalog_draft( $id );
            if ( ! is_wp_error( $result ) && current_user_can( 'edit_post', $result ) ) {
                wp_safe_redirect( get_edit_post_link( $result, 'raw' ) );
                exit;
            }
            $notice = 'Szkic jest dostępny w panelu wpisów.';
            break;
        case 'search':
        case 'csv':
            $opts = oca_atlas_catalog_settings();
            $result = 'csv' === $op ? oca_atlas_search_csv( $_FILES['report'] ?? array() ) : oca_atlas_search_report( $opts['property'] );
            if ( ! is_wp_error( $result ) ) {
                $result['property'] = $opts['property'];
                update_option( 'oca_atlas_search_data', $result, false );
                set_transient( 'oca_atlas_search_next', 1, 6 * HOUR_IN_SECONDS );
                $notice = 'Wczytano raport wyszukiwania.';
            }
            break;
        default:
            wp_die( 'Nieznana operacja.', '', array( 'response' => 400 ) );
    }
    set_transient( 'oca_atlas_catalog_notice_' . get_current_user_id(), is_wp_error( $result ) ? $result->get_error_message() : $notice, 120 );
    wp_safe_redirect( wp_get_referer() ?: admin_url() );
    exit;
}
add_action( 'admin_post_oca_atlas_catalog', 'oca_atlas_catalog_action' );

function oca_atlas_catalog_form( $operation, $multipart = false ) {
    echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"' . ( $multipart ? ' enctype="multipart/form-data"' : '' ) . '>';
    wp_nonce_field( 'oca_atlas_catalog' );
    echo '<input type="hidden" name="action" value="oca_atlas_catalog"><input type="hidden" name="operation" value="' . esc_attr( $operation ) . '">';
}

function oca_atlas_catalog_panel() {
    if ( ! current_user_can( 'manage_woocommerce' ) ) {
        return;
    }
    $opts = oca_atlas_catalog_settings();
    $uid = get_current_user_id();
    $notice = get_transient( 'oca_atlas_catalog_notice_' . $uid );
    if ( $notice ) {
        echo '<div class="notice notice-info inline"><p>' . esc_html( $notice ) . '</p></div>';
        delete_transient( 'oca_atlas_catalog_notice_' . $uid );
    }
    echo '<h2>Katalog i sprzedaż</h2><p>Automat korzysta z publicznego katalogu sklepu. W trybie ręcznym podajesz ID produktów i wpisów, a produkty uzupełniające wybierasz w zakładce „Powiązane produkty” WooCommerce.</p>';
    oca_atlas_catalog_form( 'settings' );
    echo '<fieldset><legend><strong>Publikacja i rekomendacje</strong></legend>';
    $labels = array(
        'feed' => 'Udostępnij źródło XML dla Google Merchant Center',
        'recommend' => 'Uzupełniaj puste listy produktów powiązanych w koszyku na podstawie kategorii i tagów (automat)',
        'button' => 'Dodawaj „Kup teraz” na kartach prostych produktów (automat)',
        'audit_auto' => 'Sprawdzaj publiczny HTML po zapisie produktu (automat, WP-Cron)',
        'auto_drafts' => 'Przygotuj szkic poradnika po pierwszej publikacji produktu (automat)',
    );
    foreach ( $labels as $key => $label ) {
        echo '<p><label><input type="checkbox" name="' . esc_attr( $key ) . '" value="1" ' . checked( ! empty( $opts[ $key ] ), true, false ) . '> ' . esc_html( $label ) . '</label></p>';
    }
    foreach ( array( 'ids' => 'ID produktów do źródła Google w trybie ręcznym', 'blog_ids' => 'ID wpisów bloga w trybie ręcznym' ) as $key => $label ) {
        echo '<p><label>' . esc_html( $label ) . '<br><input class="regular-text" name="' . esc_attr( $key ) . '" value="' . esc_attr( implode( ', ', $opts[ $key ] ) ) . '" placeholder="12, 45, 80"></label></p>';
    }
    echo '<p><label>Właściwość Search Console<br><input class="regular-text" name="property" value="' . esc_attr( $opts['property'] ) . '" placeholder="sc-domain:example.com"></label></p>';
    submit_button( 'Zapisz ustawienia katalogu' );
    echo '</fieldset></form>';
    $feed = add_query_arg( 'oca_atlas_feed', 'products', home_url( '/' ) );
    echo '<h3>Google Merchant Center</h3><p>Po włączeniu źródła skopiuj ten URL do źródła danych „Plik” w Merchant Center i ustaw cykliczne pobieranie.</p><code>' . esc_html( $feed ) . '</code>';
    echo '<p>Źródło używa języka, cen i waluty domyślnej sklepu. Wybierz pasujące ustawienia rynku i dostawy w Google. Oferta wymaga dodatniej ceny, zdjęcia i opisu. Warianty bez jednoznacznego wyboru opcji i produkty na zamówienie bez terminu dostępności są pomijane. Wynik weryfikacji ofert znajdziesz na koncie Merchant Center.</p>';
    echo '<h3>Blog i przyciski zakupu</h3><p>Dodaj <code>[oca_atlas_blog]</code> w miejscu listy poradników, a <code>[oca_atlas_buy id="123"]</code> na stronie kampanii. Klient kończy zakup w standardowej kasie WooCommerce. Wstaw faktyczne ID produktu.</p>';
    oca_atlas_catalog_form( 'draft' );
    echo '<label>ID produktu do poradnika <input name="product_id" type="number" min="1" required></label> ';
    submit_button( 'Przygotuj lub otwórz szkic', 'secondary', 'submit', false );
    echo '</form><h3>Audyt SEO opublikowanej strony</h3><p>Sprawdź HTML dostępny pod adresem karty produktu. Audyt współpracuje ze znacznikami generowanymi przez Rank Math i motyw.</p>';
    oca_atlas_catalog_form( 'audit' );
    echo '<label>ID produktu do analizy <input name="product_id" type="number" min="1" required></label> ';
    submit_button( 'Zbadaj kartę produktu', 'secondary', 'submit', false );
    echo '</form>';
    $audit = get_transient( 'oca_atlas_audit_' . $uid ) ?: get_option( 'oca_atlas_latest_audit', array() );
    if ( $audit ) {
        echo '<table class="widefat striped"><tbody>';
        foreach ( $audit as $label => $value ) {
            echo '<tr><th>' . esc_html( $label ) . '</th><td>' . esc_html( $value ) . '</td></tr>';
        }
        echo '</tbody></table>';
    }
    echo '<h3>Zapytania i strony w Google</h3><p>Wczytaj tabelę CSV skuteczności (PL/EN) albo podłącz Search Console API. Do połączenia przyznaj kontu usługi dostęp do właściwości, włącz API i ustaw w wp-config.php stałą <code>OCA_ATLAS_GSC_KEY_FILE</code> ze ścieżką do prywatnego pliku JSON poza katalogiem publicznym. Panel odczytuje maksymalnie 50 pozycji.</p>';
    oca_atlas_catalog_form( 'csv', true );
    echo '<input type="file" name="report" accept=".csv,text/csv" required> ';
    submit_button( 'Wczytaj CSV', 'secondary', 'submit', false );
    echo '</form>';
    oca_atlas_catalog_form( 'search' );
    submit_button( 'Odśwież z Search Console API', 'secondary' );
    echo '</form>';
    if ( 'auto' === oca_atlas_mode() && $opts['property'] && defined( 'OCA_ATLAS_GSC_KEY_FILE' ) && ! get_transient( 'oca_atlas_search_next' ) ) {
        set_transient( 'oca_atlas_search_next', 1, 10 * MINUTE_IN_SECONDS );
        $result = oca_atlas_search_report( $opts['property'] );
        if ( ! is_wp_error( $result ) ) {
            $result['property'] = $opts['property'];
            update_option( 'oca_atlas_search_data', $result, false );
            set_transient( 'oca_atlas_search_next', 1, 6 * HOUR_IN_SECONDS );
        } else {
            echo '<p>' . esc_html( $result->get_error_message() ) . '</p>';
        }
    }
    $report = get_option( 'oca_atlas_search_data', array() );
    if ( isset( $report['label'] ) && ( $report['property'] ?? '' ) === $opts['property'] ) {
        echo '<h4>' . esc_html( $report['label'] ) . '</h4><table class="widefat striped"><thead><tr><th>Zapytanie lub strona</th><th>Kliknięcia</th><th>Wyświetlenia</th><th>CTR</th><th>Pozycja</th></tr></thead><tbody>';
        if ( ! $report['rows'] ) {
            echo '<tr><td colspan="5">Brak wierszy w raporcie źródłowym.</td></tr>';
        }
        foreach ( $report['rows'] as $row ) {
            echo '<tr>';
            foreach ( $row as $value ) {
                echo '<td>' . esc_html( $value ) . '</td>';
            }
            echo '</tr>';
        }
        echo '</tbody></table>';
    }
}
add_action( 'oca_atlas_tab_catalog', 'oca_atlas_catalog_panel' );
