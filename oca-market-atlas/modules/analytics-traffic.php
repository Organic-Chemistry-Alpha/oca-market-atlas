<?php
/** Consented first-party statistics. No external analytics provider. */
defined('ABSPATH') || exit;

function oca_atlas_metrics_table() {
    global $wpdb;
    return $wpdb->prefix . 'oca_atlas_events';
}

function oca_atlas_traffic_install() {
    global $wpdb;
    if (get_option('oca_atlas_metrics_schema') === '1') {
        return;
    }
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $table = oca_atlas_metrics_table();
    $collation = $wpdb->get_charset_collate();
    dbDelta("CREATE TABLE $table (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        moment datetime NOT NULL,
        event_key char(32) NOT NULL,
        event varchar(20) NOT NULL,
        object_id bigint(20) unsigned NOT NULL DEFAULT 0,
        visitor char(40) NOT NULL,
        session_id char(40) NOT NULL,
        country char(2) NOT NULL DEFAULT '',
        region varchar(70) NOT NULL DEFAULT '',
        city varchar(70) NOT NULL DEFAULT '',
        device varchar(12) NOT NULL,
        browser varchar(25) NOT NULL,
        platform varchar(20) NOT NULL,
        source varchar(120) NOT NULL DEFAULT '',
        PRIMARY KEY  (id),
        UNIQUE KEY event_key (event_key),
        KEY moment_event (moment,event),
        KEY country_moment (country,moment)
    ) $collation;");
    if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))) === $table) {
        update_option('oca_atlas_metrics_schema', '1', false);
        if (!wp_next_scheduled('oca_atlas_metrics_purge')) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', 'oca_atlas_metrics_purge');
        }
    }
}
add_action('oca_atlas_activate', 'oca_atlas_traffic_install');
add_action('oca_atlas_deactivate', static function () { wp_clear_scheduled_hook('oca_atlas_metrics_purge'); });
add_action('oca_atlas_metrics_purge', static function () {
    global $wpdb;
    $table = oca_atlas_metrics_table();
    $wpdb->query($wpdb->prepare("DELETE FROM $table WHERE moment < %s", gmdate('Y-m-d H:i:s', time() - 365 * DAY_IN_SECONDS)));
});

function oca_atlas_detector($ua) {
    $device = preg_match('/ipad|tablet|android(?!.*mobile)/i', $ua) ? 'tablet' : (preg_match('/mobile|iphone|ipod/i', $ua) ? 'mobile' : 'desktop');
    $browsers = array('Edge'=>'Edg[eiA]*/', 'Opera'=>'OPR/|Opera/', 'Firefox'=>'Firefox/|FxiOS/', 'Chrome'=>'Chrome/|CriOS/', 'Safari'=>'Safari/');
    $systems = array('Android'=>'Android', 'iOS'=>'iPhone|iPad|iPod', 'Windows'=>'Windows', 'macOS'=>'Macintosh|Mac OS X', 'Linux'=>'Linux');
    $match = static function ($map) use ($ua) {
        foreach ($map as $name => $pattern) {
            if (preg_match('~' . $pattern . '~i', $ua)) {
                return $name;
            }
        }
        return 'Inne';
    };
    return array($device, $match($browsers), $match($systems));
}

function oca_atlas_traffic_signature($type, $id, $expiry) {
    return hash_hmac('sha256', $type . '|' . $id . '|' . $expiry . '|' . get_current_blog_id(), wp_salt('nonce'));
}

function oca_atlas_enqueue_traffic() {
    if (is_admin() || is_feed() || current_user_can('manage_woocommerce') || !function_exists('is_woocommerce') || is_404() || (function_exists('is_account_page') && is_account_page()) || (function_exists('is_order_received_page') && is_order_received_page())) {
        return;
    }
    $id = is_singular() ? (int) get_queried_object_id() : 0;
    $type = is_product() ? 'product' : (is_cart() ? 'cart' : (is_checkout() ? 'checkout' : 'view'));
    $expiry = (int) floor(time() / DAY_IN_SECONDS) + 7;
    wp_enqueue_script('oca-atlas-traffic', plugins_url('analytics-traffic.js', __FILE__), array(), '1.0.0', true);
    wp_localize_script('oca-atlas-traffic', 'ocaAtlasTraffic', array('endpoint' => rest_url('oca-atlas/v1/event'), 'id' => $id,
        'type' => $type, 'expiry' => $expiry, 'token' => oca_atlas_traffic_signature($type, $id, $expiry)));
}
add_action('wp_enqueue_scripts', 'oca_atlas_enqueue_traffic');

add_shortcode('oca_atlas_consent', static function () {
    return '<div class="oca-atlas-consent"><p>Dobrowolne statystyki odwiedzin sklepu zapisują losowy identyfikator przeglądarki na tym urządzeniu na maksymalnie 30 dni. Możesz wycofać zgodę w każdej chwili.</p><button type="button" class="button" data-oca-stat-consent="allow">Zezwól na statystyki</button> <button type="button" class="button" data-oca-stat-consent="deny">Wyłącz statystyki</button> <span aria-live="polite" data-oca-stat-message></span></div>';
});

add_action('rest_api_init', static function () {
    register_rest_route('oca-atlas/v1', '/event', array('methods' => 'POST', 'permission_callback' => '__return_true', 'callback' => 'oca_atlas_accept_event'));
});

function oca_atlas_accept_event($request) {
    global $wpdb;
    $ignore = new WP_REST_Response(null, 204);
    $origin = $request->get_header('origin');
    if (!$origin || strtolower((string) wp_parse_url($origin, PHP_URL_HOST)) !== strtolower((string) wp_parse_url(home_url(), PHP_URL_HOST))
        || '1' === $request->get_header('dnt') || '1' === $request->get_header('sec_gpc') || get_option('oca_atlas_metrics_schema') !== '1') {
        return $ignore;
    }
    $p = $request->get_json_params();
    if (!is_array($p)) {
        return $ignore;
    }
    foreach (array('type','event','id','expiry','token','key','visitor','session') as $field) {
        if (!isset($p[$field]) || !is_scalar($p[$field])) {
            return $ignore;
        }
    }
    $day = (int) floor(time()/DAY_IN_SECONDS);
    $expiry = (int) $p['expiry'];
    $id = absint($p['id']);
    $type = (string) $p['type'];
    if ($expiry < $day || $expiry > $day + 7 || !in_array($type, array('view','product','cart','checkout'), true)
        || !hash_equals(oca_atlas_traffic_signature($type, $id, $expiry), (string) $p['token'])
        || !in_array($p['event'], array($type,'github','buy_click','download_click'), true)) {
        return $ignore;
    }
    foreach (array('key','visitor','session') as $field) {
        if (!preg_match('/^[0-9a-f]{32}$/D', (string) $p[$field])) {
            return $ignore;
        }
    }
    $ua = (string) $request->get_header('user_agent');
    if (!$ua || preg_match('/bot|crawler|spider|preview|headless/i', $ua)) {
        return $ignore;
    }
    list($device, $browser, $platform) = oca_atlas_detector($ua);
    $geo = class_exists('WC_Geolocation') ? WC_Geolocation::geolocate_ip('', false, false) : array();
    // Only integrations verified by the store operator should add subnational precision.
    $geo = (array) apply_filters('oca_atlas_traffic_geography', $geo);
    $country = strtoupper(substr(sanitize_text_field($geo['country'] ?? ''),0,2));
    if (!preg_match('/^[A-Z]{2}$/D',$country)) { $country = ''; }
    $src = isset($p['source']) && is_string($p['source']) ? strtolower(substr($p['source'],0,120)) : '';
    if (!preg_match('/^[a-z0-9.-]+$/D', $src)) { $src = ''; }
    $src = $src === strtolower((string) wp_parse_url(home_url(), PHP_URL_HOST)) ? '' : $src;
    $hash_id = static function ($raw) { return substr(hash_hmac('sha256', $raw, wp_salt('auth')), 0, 40); };
    $wpdb->insert(oca_atlas_metrics_table(), array(
        'moment'=>current_time('mysql', true), 'event_key'=>$p['key'], 'event'=>$p['event'], 'object_id'=>$id,
        'visitor'=>$hash_id($p['visitor']), 'session_id'=>$hash_id($p['session']), 'country'=>$country,
        'region'=>substr(sanitize_text_field($geo['state'] ?? $geo['region'] ?? ''),0,70), 'city'=>substr(sanitize_text_field($geo['city'] ?? ''),0,70),
        'device'=>$device, 'browser'=>$browser, 'platform'=>$platform, 'source'=>$src
    ));
    return $ignore;
}

function oca_atlas_top_markets($since) {
    global $wpdb;
    $table = oca_atlas_metrics_table();
    return (array) $wpdb->get_col($wpdb->prepare("SELECT country FROM $table WHERE moment >= %s AND country <> '' AND event IN ('view','product','cart','checkout') GROUP BY country ORDER BY COUNT(*) DESC LIMIT 8", gmdate('Y-m-d H:i:s', $since->getTimestamp())));
}

function oca_atlas_traffic_report($cc, $prev, $start, $end) {
    global $wpdb;
    if (get_option('oca_atlas_metrics_schema') !== '1') {
        echo '<p>Tabela statystyk jest niedostępna. Sprawdź uprawnienia bazy danych.</p>';
        return;
    }
    $table = oca_atlas_metrics_table();
    $base = 'moment >= %s AND moment < %s';
    $extras = array();
    foreach (array('country'=> $cc, 'device'=>oca_atlas_report_query('atlas_device'), 'browser'=>oca_atlas_report_query('atlas_browser'),
        'platform'=>oca_atlas_report_query('atlas_platform'), 'region'=>oca_atlas_report_query('atlas_region'), 'city'=>oca_atlas_report_query('atlas_city'),
        'source'=>oca_atlas_report_query('atlas_source'), 'object_id'=>oca_atlas_report_query('atlas_pid')) as $col => $val) {
        if ($val !== '') {
            $base .= " AND $col = %s";
            $extras[] = $val;
        }
    }
    $fields = "COUNT(CASE WHEN event IN ('view','product','cart','checkout') THEN 1 END) AS views,
        COUNT(DISTINCT visitor) AS visitors, COUNT(DISTINCT session_id) AS sessions,
        COUNT(CASE WHEN event='product' THEN 1 END) AS products, COUNT(CASE WHEN event='cart' THEN 1 END) AS carts,
        COUNT(CASE WHEN event='checkout' THEN 1 END) AS checkouts, COUNT(CASE WHEN event='buy_click' THEN 1 END) AS clicks,
        COUNT(CASE WHEN event='github' THEN 1 END) AS github, COUNT(CASE WHEN event='download_click' THEN 1 END) AS downloads";
    $params = static function ($a, $b) use ($extras) {
        return array_merge(array(gmdate('Y-m-d H:i:s',$a->getTimestamp()), gmdate('Y-m-d H:i:s',$b->getTimestamp())), $extras);
    };
    $rows = array();
    foreach (array(array($start,$end),array($prev,$start)) as $bounds) {
        $summary = $wpdb->get_row($wpdb->prepare("SELECT $fields FROM $table WHERE $base", $params($bounds[0],$bounds[1])), ARRAY_N);
        $rows[] = array_merge(array($bounds[0]->format('Y-m-d') . ' – ' . $bounds[1]->modify('-1 day')->format('Y-m-d')), (array) $summary);
    }
    echo '<div style="overflow:auto">';
    oca_atlas_market_table(array('Okres','Odsłony','Przeglądarki','Sesje','Produkt','Koszyk','Kasa','Klik. zakupu','Klik. GitHub','Klik. pliku'), $rows);
    echo '</div><p>Pomiar obejmuje dobrowolnie mierzone przeglądarki. Jeden odwiedzający może używać kilku urządzeń. Kraj ruchu jest przybliżony. Kliknięcie pliku liczy użycie łącza, a kliknięcie GitHub przejście na zewnętrzną stronę.</p>';
    oca_atlas_render_trend($base, $params($prev,$end), $prev,$start,$end);
    oca_atlas_native_download_summary($cc,$prev,$start,$end);
    $breakdowns = array('country'=>'Kraje','region'=>'Regiony','city'=>'Miasta','device'=>'Urządzenia','browser'=>'Przeglądarki','platform'=>'Systemy','source'=>'Domeny odsyłające','object_id'=>'Strony i produkty');
    foreach ($breakdowns as $col => $heading) {
        echo '<details><summary>' . esc_html($heading) . '</summary>';
        $items = $wpdb->get_results($wpdb->prepare("SELECT $col AS label, COUNT(*) AS hits FROM $table WHERE $base AND event IN ('view','product','cart','checkout') GROUP BY $col ORDER BY hits DESC LIMIT 25", $params($start,$end)), ARRAY_A);
        $data = array();
        foreach ((array) $items as $item) {
            $label = $item['label'];
            if ($col === 'object_id' && $label) { $label = '#' . $label . ' ' . get_the_title((int)$label); }
            if ($col === 'country' && $label) { $label = WC()->countries->get_countries()[$label] ?? $label; }
            $data[] = array($label ?: ($col === 'source' ? 'Bez zewnętrznego odsyłacza' : 'Brak danych'), $item['hits']);
        }
        oca_atlas_market_table(array($heading,'Odsłony'), $data);
        echo '</details>';
    }
    echo '<p>Historia danych lokalnych obejmuje do 365 dni od uruchomienia. Formularz dobrowolnej zgody: <code>[oca_atlas_consent]</code>. Atlas odczytuje również zgodę statystyczną z aktywnego WP Consent API. Szczegółowość geograficzna zależy od podłączonego źródła.</p>';
}

/** Daily comparisons in the store's timezone, aggregated into weeks for long reports. */
function oca_atlas_render_trend($where, $values, $previous, $current, $end) {
    global $wpdb;
    $table = oca_atlas_metrics_table();
    $hours = $wpdb->get_results($wpdb->prepare("SELECT SUBSTR(moment,1,13) AS utc_hour, COUNT(*) AS hits FROM $table WHERE $where AND event IN ('view','product','cart','checkout') GROUP BY SUBSTR(moment,1,13)", $values));
    if (!$hours) { return; }
    $days = $current->diff($end)->days;
    $step = max(1, (int)ceil($days/45));
    $bins = array_fill(0, (int)ceil($days/$step), array(0,0));
    $time_of_day = array_fill(0,24,0);
    $tz = wp_timezone();
    foreach ($hours as $hour) {
        $when = (new DateTimeImmutable($hour->utc_hour . ':00:00', new DateTimeZone('UTC')))->setTimezone($tz);
        $period = $when < $current ? 0 : 1;
        $reference = $period ? $current : $previous;
        $bin = (int) floor($reference->diff($when->setTime(0,0))->days / $step);
        if (!isset($bins[$bin])) { continue; }
        $bins[$bin][$period] += (int)$hour->hits;
        if ($period) { $time_of_day[(int)$when->format('G')] += (int)$hour->hits; }
    }
    $peak = 1;
    foreach ($bins as $b) { $peak = max($peak,$b[0],$b[1]); }
    echo '<figure style="margin:15px 0"><figcaption><strong>Odsłony w czasie</strong> · poprzedni okres (szary) i wybrany okres (zielony). Słupek obejmuje ';
    echo esc_html($step) . ' dni.</figcaption><div style="display:flex;align-items:end;gap:2px;height:76px;border-bottom:1px solid #718477">';
    $rows = array();
    foreach ($bins as $index => $b) {
        $delta = $index * $step;
        $date = $current->modify("+$delta days")->format('Y-m-d');
        $prior = $previous->modify("+$delta days")->format('Y-m-d');
        $rows[] = array($date, $b[1], $prior, $b[0]);
        echo '<span style="display:flex;align-items:end;flex:1;height:100%" title="' . esc_attr($date . ' · ' . $b[1] . ' / ' . $prior . ' · ' . $b[0]) . '">';
        foreach ($b as $period => $count) {
            echo '<span style="display:block;flex:1;background:' . ($period ? '#28745f' : '#bcc8c3') . ';height:' . (int) round(100*$count/$peak) . '%"></span>';
        }
        echo '</span>';
    }
    echo '</div><details><summary>Dane wykresu</summary>';
    oca_atlas_market_table(array('Od','Odsłony','Poprzednio od','Odsłony'), $rows);
    echo '</details></figure>';
    $max_hour = max($time_of_day);
    if ($max_hour) {
        $hours = array_keys($time_of_day, $max_hour, true);
        $labels = array_map(static function ($hour) { return sprintf('%02d:00', $hour); }, $hours);
        echo '<p>Najwięcej odsłon w wybranym okresie przypada na ' . esc_html(implode(', ', $labels)) . ' (' . esc_html($tz->getName()) . '). Liczba odsłon w godzinie szczytu: ' . esc_html($max_hour) . '.</p>';
    }
}

function oca_atlas_native_download_summary($cc, $prev, $start, $end) {
    global $wpdb;
    $log = $wpdb->prefix . 'wc_download_log';
    $permissions = $wpdb->prefix . 'woocommerce_downloadable_product_permissions';
    $join = '';
    $where = 'd.timestamp >= %s AND d.timestamp < %s';
    $conditions = array();
    $pid = absint(oca_atlas_report_query('atlas_pid'));
    if ($pid || $cc) {
        $join = " JOIN $permissions p ON p.permission_id=d.permission_id";
    }
    if ($pid) {
        $where .= ' AND p.product_id=%d';
        $conditions[] = $pid;
    }
    if ($cc) {
        if (class_exists('Automattic\WooCommerce\Utilities\OrderUtil') && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled()) {
            $where .= " AND EXISTS (SELECT 1 FROM {$wpdb->prefix}wc_order_addresses a WHERE a.order_id=p.order_id AND a.address_type='billing' AND a.country=%s)";
        } else {
            $where .= " AND EXISTS (SELECT 1 FROM {$wpdb->postmeta} a WHERE a.post_id=p.order_id AND a.meta_key='_billing_country' AND a.meta_value=%s)";
        }
        $conditions[] = $cc;
    }
    $rows = array();
    foreach (array(array($start,$end),array($prev,$start)) as $bounds) {
        $sql_dates = array_map(static function ($dt) {return gmdate('Y-m-d H:i:s', $dt->getTimestamp());}, $bounds);
        $count = $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $log d $join WHERE $where", array_merge($sql_dates,$conditions)));
        $rows[] = array($bounds[0]->format('Y-m-d') . ' – ' . $bounds[1]->modify('-1 day')->format('Y-m-d'), is_numeric($count) ? $count : 'Dane niedostępne');
    }
    echo '<details><summary>Dziennik pobrań WooCommerce</summary><p>Zdarzenia obsłużone przez mechanizm pobierania WooCommerce. Kraj pochodzi z adresu rozliczeniowego zamówienia. Lista nie obejmuje danych GitHuba.</p>';
    oca_atlas_market_table(array('Okres','Wydania pliku'), $rows);
    echo '</details>';
}
