<?php
/** Country cards, local opt-in telemetry and paged WooCommerce sales reports. */
defined('ABSPATH') || exit;
require_once __DIR__ . '/analytics-traffic.php';

function oca_atlas_report_window($days, $custom_from = '', $custom_to = '') {
    $today = new DateTimeImmutable('today', wp_timezone());
    $end = $today->modify('+1 day');
    $days = in_array($days, array(7, 30, 90, 365), true) ? $days : 30;
    $start = $end->modify("-$days days");
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/D', $custom_from) && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $custom_to)) {
        $from = DateTimeImmutable::createFromFormat('!Y-m-d', $custom_from, wp_timezone());
        $to = DateTimeImmutable::createFromFormat('!Y-m-d', $custom_to, wp_timezone());
        if ($from && $to && $from->format('Y-m-d') === $custom_from && $to->format('Y-m-d') === $custom_to && $from <= $to && $to <= $today && $from->diff($to)->days < 366) {
            $start = $from;
            $end = $to->modify('+1 day');
        }
    }
    $span = $start->diff($end)->days;
    return array($start->modify("-$span days"), $start, $end);
}

function oca_atlas_report_query($key) {
    return isset($_GET[$key]) && is_string($_GET[$key]) ? sanitize_text_field(wp_unslash($_GET[$key])) : '';
}

function oca_atlas_market_url($changes = array()) {
    $params = array('page' => oca_atlas_report_query('page'), 'tab' => 'analytics');
    foreach (array('atlas_cc','atlas_days','atlas_from','atlas_to','atlas_device','atlas_browser','atlas_platform','atlas_region','atlas_city','atlas_source','atlas_pid','atlas_state','atlas_zip') as $key) {
        $val = oca_atlas_report_query($key);
        if ($val !== '') {
            $params[$key] = $val;
        }
    }
    return add_query_arg(array_merge($params, $changes), admin_url('admin.php'));
}

function oca_atlas_market_table($headings, $rows) {
    echo '<table class="widefat striped"><thead><tr>';
    foreach ($headings as $heading) {
        echo '<th scope="col">' . esc_html($heading) . '</th>';
    }
    echo '</tr></thead><tbody>';
    foreach ($rows as $row) {
        echo '<tr>';
        foreach ($row as $value) {
            echo '<td>' . esc_html((string) $value) . '</td>';
        }
        echo '</tr>';
    }
    if (!$rows) {
        echo '<tr><td colspan="' . (int) count($headings) . '">Brak zarejestrowanych danych dla tego wyboru.</td></tr>';
    }
    echo '</tbody></table>';
}

function oca_atlas_market_post() {
    if (!current_user_can('manage_woocommerce')) {
        wp_die('Brak uprawnień.', '', array('response' => 403));
    }
    check_admin_referer('oca_atlas_markets');
    $allowed = WC()->countries->get_countries();
    $codes = array();
    foreach ((array) ($_POST['pins'] ?? array()) as $raw) {
        $code = sanitize_key($raw);
        if (isset($allowed[strtoupper($code)])) {
            $codes[] = strtoupper($code);
        }
    }
    update_user_meta(get_current_user_id(), 'oca_atlas_markets', array_values(array_unique($codes)));
    $location = wp_get_referer();
    wp_safe_redirect($location ?: admin_url());
    exit;
}
add_action('admin_post_oca_atlas_markets', 'oca_atlas_market_post');

function oca_atlas_market_card($cc, $countries) {
    $allowed = WC()->countries->get_allowed_countries();
    $ship = WC()->countries->get_shipping_countries();
    $state = strtoupper(substr(oca_atlas_report_query('atlas_state'), 0, 60));
    $zip = substr(oca_atlas_report_query('atlas_zip'), 0, 30);
    $eligible = isset($ship[$cc]) && wc_shipping_enabled();
    $methods = array();
    if ($eligible) {
        $zone = WC_Shipping_Zones::get_zone_matching_package(array('destination' => array(
            'country' => $cc, 'state' => $state, 'postcode' => $zip, 'city' => '', 'address' => '', 'address_1' => '', 'address_2' => ''
        )));
        foreach ($zone->get_shipping_methods(true) as $method) {
            $methods[] = $method->get_title();
        }
    }
    $gateways = array();
    foreach (WC()->payment_gateways()->payment_gateways() as $gateway) {
        if ('yes' === $gateway->enabled) {
            $gateways[] = wp_strip_all_tags($gateway->get_title() ?: $gateway->id);
        }
    }
    echo '<h3>' . esc_html($countries[$cc]) . ' · ' . esc_html($cc) . '</h3>';
    oca_atlas_market_table(array('Ustawienie', 'Odczyt konfiguracji'), array(
        array('Sprzedaż do kraju', isset($allowed[$cc]) ? 'Dozwolona w WooCommerce' : 'Poza listą sprzedaży WooCommerce'),
        array('Dostawa fizyczna', $eligible ? ($zone->get_zone_name() . ' · ' . (implode(', ', $methods) ?: 'brak aktywnych metod')) : 'Wyłączona dla kraju'),
        array('Bramki włączone w sklepie', implode(', ', $gateways) ?: 'Brak'),
        array('Waluta bazowa', get_woocommerce_currency())
    ));
    $product_id = absint(oca_atlas_report_query('atlas_pid'));
    if ($product_id) {
        $product = wc_get_product($product_id);
        if ($product) {
            echo '<h4>' . esc_html($product->get_name()) . '</h4>';
            oca_atlas_market_table(array('Produkt na rynku', 'Stan'), array(
                array('Publikacja', $product->get_status()),
                array('Magazyn', $product->is_in_stock() ? 'Na stanie' : 'Brak produktu'),
                array('Sposób dostawy', $product->needs_shipping() ? 'Wysyłka fizyczna' : 'Bez wysyłki fizycznej'),
                array('Pliki udostępniane przez WooCommerce', $product->is_downloadable() ? count($product->get_downloads()) : 'Nie dotyczy'),
                array('Cena katalogowa', $product->get_price() === '' ? 'Brak' : $product->get_price() . ' ' . get_woocommerce_currency())
            ));
        }
    }
    echo '<p>Strefa zależy od kraju, regionu i kodu pocztowego. Dostępność bramek i koszt dostawy są ostatecznie wyliczane dla rzeczywistego koszyka i adresu.</p>';
}

function oca_atlas_report_text_input($name, $caption, $type = 'text') {
    echo '<label>' . esc_html($caption) . ' <input type="' . esc_attr($type) . '" name="' . esc_attr($name) . '" value="' . esc_attr(oca_atlas_report_query($name)) . '"></label> ';
}

function oca_atlas_market_dashboard() {
    if (!current_user_can('manage_woocommerce') || !function_exists('WC') || !WC()->countries) {
        echo '<p>Uruchom WooCommerce z uprawnieniami menedżera sklepu.</p>';
        return;
    }
    oca_atlas_traffic_install();
    $countries = WC()->countries->get_countries();
    $cc = strtoupper(oca_atlas_report_query('atlas_cc'));
    $cc = isset($countries[$cc]) ? $cc : '';
    $days = absint(oca_atlas_report_query('atlas_days')) ?: 30;
    list($previous, $start, $end) = oca_atlas_report_window($days, oca_atlas_report_query('atlas_from'), oca_atlas_report_query('atlas_to'));
    $pins = (array) get_user_meta(get_current_user_id(), 'oca_atlas_markets', true);
    echo '<h2>Rynki i analityka sprzedaży</h2><p>Katalog obejmuje ' . esc_html(count($countries)) . ' krajów i terytoriów WooCommerce. Wybierz kraj, by otworzyć kartę rynku.</p>';
    echo '<form method="get" action="' . esc_url(admin_url('admin.php')) . '"><input type="hidden" name="page" value="' . esc_attr(oca_atlas_report_query('page')) . '"><input type="hidden" name="tab" value="analytics">';
    echo '<label>Rynek <select name="atlas_cc"><option value="">Wszystkie kraje</option>';
    foreach ($countries as $code => $name) {
        echo '<option value="' . esc_attr($code) . '" ' . selected($code, $cc, false) . '>' . esc_html($name) . '</option>';
    }
    echo '</select></label> <label>Okres <select name="atlas_days">';
    foreach (array(7, 30, 90, 365) as $n) {
        echo '<option value="' . $n . '" ' . selected($n, $days, false) . '>' . $n . ' dni</option>';
    }
    echo '</select></label> <button class="button button-primary">Pokaż wyniki</button>';
    echo '<details><summary>Zakres dat, filtry ruchu i adres testowy</summary><p>';
    oca_atlas_report_text_input('atlas_from','Od','date');
    oca_atlas_report_text_input('atlas_to','Do','date');
    echo '</p><p>';
    foreach (array('atlas_device'=>'Urządzenie','atlas_browser'=>'Przeglądarka','atlas_platform'=>'System','atlas_region'=>'Region ruchu','atlas_city'=>'Miasto ruchu','atlas_source'=>'Domena źródłowa','atlas_pid'=>'ID strony lub produktu') as $k => $v) {
        oca_atlas_report_text_input($k, $v);
    }
    echo '</p><p>';
    oca_atlas_report_text_input('atlas_state','Kod regionu dostawy');
    oca_atlas_report_text_input('atlas_zip','Kod pocztowy dostawy');
    echo '</p></details></form>';
    if (oca_atlas_mode() === 'manual') {
        echo '<details><summary>Ręczny wybór skrótów do rynków</summary><form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        wp_nonce_field('oca_atlas_markets');
        echo '<input type="hidden" name="action" value="oca_atlas_markets"><label>Przypięte rynki <select multiple size="7" name="pins[]">';
        foreach ($countries as $code => $name) {
            echo '<option value="' . esc_attr($code) . '" ' . selected(in_array($code, $pins, true), true, false) . '>' . esc_html($name) . '</option>';
        }
        echo '</select></label> <button class="button">Zapisz skróty</button></form></details>';
    } else {
        $pins = oca_atlas_top_markets($start);
    }
    echo '<p>';
    foreach ($pins as $code) {
        if (isset($countries[$code])) {
            echo '<a class="button" href="' . esc_url(oca_atlas_market_url(array('atlas_cc' => $code, 'atlas_state'=>'', 'atlas_zip'=>''))) . '">' . esc_html($countries[$code]) . '</a> ';
        }
    }
    echo '</p>';
    if (function_exists('oca_atlas_render_map')) {
        global $wpdb;
        $event_table = oca_atlas_metrics_table();
        $map_counts = array();
        if (get_option('oca_atlas_metrics_schema') === '1') {
            $pairs = $wpdb->get_results($wpdb->prepare(
                "SELECT country, COUNT(*) AS hits FROM $event_table WHERE moment >= %s AND moment < %s AND country <> '' AND event IN ('view','product','cart','checkout') GROUP BY country",
                gmdate('Y-m-d H:i:s', $start->getTimestamp()), gmdate('Y-m-d H:i:s', $end->getTimestamp())
            ));
            foreach ((array) $pairs as $pair) {
                $map_counts[$pair->country] = (int) $pair->hits;
            }
        }
        oca_atlas_render_map($countries, $map_counts, $cc);
    }
    if ($cc) {
        oca_atlas_market_card($cc, $countries);
    }
    echo '<p><a href="' . esc_url(admin_url('admin.php?page=wc-settings')) . '">Ustawienia krajów i waluty</a> · <a href="' . esc_url(admin_url('admin.php?page=wc-settings&tab=shipping')) . '">Strefy dostawy</a> · <a href="' . esc_url(admin_url('admin.php?page=wc-settings&tab=checkout')) . '">Bramki płatnicze</a></p>';
    echo '<h3>Zamówienia i obrót</h3><p>Według daty opłacenia, kraju rozliczenia i waluty zamówienia. Kwoty obejmują dostawę i podatek. Zwroty przypisujemy do pierwotnego zakupu według bieżącego stanu. Filtry urządzeń i źródeł dotyczą wyłącznie ruchu.</p>';
    echo '<div id="oca-atlas-sales" aria-live="polite">Ładowanie raportu sprzedaży…</div>';
    wp_enqueue_script('oca-atlas-sales', plugins_url('analytics-sales.js', __FILE__), array(), '1.0.0', true);
    wp_localize_script('oca-atlas-sales', 'ocaAtlasSales', array(
        'endpoint' => admin_url('admin-ajax.php'), 'nonce' => wp_create_nonce('oca_atlas_sales'),
        'country' => $cc, 'days' => $days, 'from' => $start->format('Y-m-d'), 'to' => $end->modify('-1 day')->format('Y-m-d'),
        'prior' => $previous->format('Y-m-d') . ' – ' . $start->modify('-1 day')->format('Y-m-d'),
        'locale' => str_replace('_', '-', get_locale())
    ));
    echo '<h3>Ruch i zachowanie w sklepie</h3>';
    oca_atlas_traffic_report($cc, $previous, $start, $end);
}
add_action('oca_atlas_tab_analytics', 'oca_atlas_market_dashboard');

function oca_atlas_sales_chunk() {
    check_ajax_referer('oca_atlas_sales');
    if (!current_user_can('manage_woocommerce') || !function_exists('wc_get_orders')) {
        wp_send_json_error('Brak dostępu.', 403);
    }
    $input = static function ($key) {
        return isset($_POST[$key]) && is_string($_POST[$key]) ? sanitize_text_field(wp_unslash($_POST[$key])) : '';
    };
    list($previous, $current, $end) = oca_atlas_report_window(absint($input('days')), $input('from'), $input('to'));
    $country = strtoupper($input('country'));
    $page = max(1, absint($input('page_num')));
    $args = array('type' => 'shop_order', 'status' => array_keys(wc_get_order_statuses()), 'limit' => 100, 'page' => $page, 'paginate' => true,
        'date_paid' => $previous->getTimestamp() . '...' . ($end->getTimestamp()-1), 'orderby' => 'ID', 'order' => 'ASC');
    if ($country !== '') {
        if (!isset(WC()->countries->get_countries()[$country])) {
            wp_send_json_error('Nieprawidłowy kraj.', 400);
        }
        $args['billing_country'] = $country;
    }
    $result = wc_get_orders($args);
    $totals = array();
    foreach ($result->orders as $order) {
        $paid = $order->get_date_paid();
        if (!$paid) {
            continue;
        }
        $period = $paid->getTimestamp() >= $current->getTimestamp() ? 'current' : 'prior';
        $currency = $order->get_currency();
        if (!isset($totals[$currency][$period])) {
            $totals[$currency][$period] = array('count'=>0,'gross'=>0.0,'refund'=>0.0);
        }
        $totals[$currency][$period]['count']++;
        $totals[$currency][$period]['gross'] += (float) $order->get_total();
        $totals[$currency][$period]['refund'] += (float) $order->get_total_refunded();
    }
    wp_send_json_success(array('totals' => $totals, 'pages' => (int) $result->max_num_pages));
}
add_action('wp_ajax_oca_atlas_sales', 'oca_atlas_sales_chunk');
