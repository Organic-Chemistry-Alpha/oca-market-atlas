<?php
/**
 * Plugin Name: OCA Market Atlas
 * Description: Rynki, analityka sprzedaży, logistyka i narzędzia handlowe dla WooCommerce.
 * Version: 1.0.0
 * Author: Organic Chemistry Alpha
 * Plugin URI: https://github.com/Organic-Chemistry-Alpha/oca-market-atlas
 * Requires at least: 6.7
 * Requires PHP: 8.0
 * Requires Plugins: woocommerce
 * License: GPL-2.0-or-later
 * Text Domain: oca-market-atlas
 */
defined( 'ABSPATH' ) || exit;

define( 'OCA_ATLAS_VERSION', '1.0.0' );
function oca_atlas_mode() {
    return 'manual' === get_option( 'oca_atlas_mode', 'auto' ) ? 'manual' : 'auto';
}
function oca_atlas_tabs() {
    return array( 'home' => 'Start', 'analytics' => 'Rynki i analityka', 'trade' => 'VAT, VIES i B2B', 'fulfillment' => 'Dostawy i zwroty', 'catalog' => 'Katalog i promocja', 'backups' => 'Kopie i przywracanie' );
}
function oca_atlas_url( $tab = 'home' ) {
    return add_query_arg( array( 'page' => 'oca-market-atlas', 'tab' => $tab ), admin_url( 'admin.php' ) );
}
foreach ( array( 'map', 'analytics', 'trade', 'fulfillment', 'catalog', 'backups' ) as $module ) {
    require_once __DIR__ . '/modules/' . $module . '.php';
}
register_activation_hook( __FILE__, static function () { do_action( 'oca_atlas_activate' ); } );
register_deactivation_hook( __FILE__, static function () { do_action( 'oca_atlas_deactivate' ); } );
add_action( 'before_woocommerce_init', static function () {
    if ( class_exists( '\\Automattic\\WooCommerce\\Utilities\\FeaturesUtil' ) ) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
    }
} );
add_action( 'admin_menu', static function () {
    add_submenu_page( 'woocommerce', 'OCA Market Atlas', 'Market Atlas', 'manage_woocommerce', 'oca-market-atlas', 'oca_atlas_admin' );
} );
add_action( 'admin_enqueue_scripts', static function () {
    if ( 'oca-market-atlas' === ( $_GET['page'] ?? '' ) ) {
        wp_enqueue_style( 'oca-market-atlas', plugins_url( 'assets/admin.css', __FILE__ ), array(), OCA_ATLAS_VERSION );
    }
} );
add_action( 'admin_post_oca_atlas_set_mode', static function () {
    if ( ! current_user_can( 'manage_woocommerce' ) ) { wp_die( 'Brak uprawnień.', '', array( 'response' => 403 ) ); }
    check_admin_referer( 'oca_atlas_set_mode' );
    $mode = sanitize_key( wp_unslash( $_POST['mode'] ?? '' ) );
    if ( in_array( $mode, array( 'manual', 'auto' ), true ) ) { update_option( 'oca_atlas_mode', $mode, false ); }
    wp_safe_redirect( oca_atlas_url() ); exit;
} );
function oca_atlas_admin() {
    if ( ! current_user_can( 'manage_woocommerce' ) ) { return; }
    $tabs = oca_atlas_tabs();
    $tab = sanitize_key( wp_unslash( $_GET['tab'] ?? 'home' ) );
    if ( ! isset( $tabs[$tab] ) ) { $tab = 'home'; }
    ?>
    <div class="wrap oca-atlas"><header class="oca-head"><span>ORGANIC CHEMISTRY ALPHA</span><h1>Market Atlas</h1><p>Sprzedaż i obsługa sklepu WooCommerce</p></header>
    <nav class="oca-nav" aria-label="Sekcje Market Atlas"><?php foreach ( $tabs as $slug => $name ) : ?><a href="<?php echo esc_url( oca_atlas_url( $slug ) ); ?>" <?php if ( $slug === $tab ) { echo 'aria-current="page"'; } ?>><?php echo esc_html( $name ); ?></a><?php endforeach; ?></nav>
    <main class="oca-body"><?php
    if ( ! function_exists( 'WC' ) ) { echo '<div class="notice notice-error"><p>Włącz WooCommerce, aby korzystać z panelu.</p></div>'; }
    elseif ( 'home' === $tab ) { oca_atlas_home(); }
    else { do_action( 'oca_atlas_tab_' . $tab ); }
    ?></main></div><?php
}
function oca_atlas_home() {
    if ( function_exists( 'OCA\\Universal\\profiles' ) ) {
        $profile = (string) get_option( 'oca_universal_active', '' );
        if ( isset( \OCA\Universal\profiles()[$profile] ) ) {
            echo '<p><strong>Aktywny profil OCA Universal Store Engine</strong> · ' . esc_html( $profile ) . '</p>';
        }
    }
    $cards = array( 'analytics' => 'Porównaj ruch i sprzedaż. Sprawdź dostępność sprzedaży na wybranym rynku.', 'trade' => 'Przejrzyj VAT z zamówień, weryfikację VAT UE oraz warunki płatności firmowych.', 'fulfillment' => 'Ustaw kalendarz dostaw i obsłuż zgłoszenia zwrotów.', 'catalog' => 'Skonfiguruj źródło Merchant Center, wpisy blogowe, polecenia produktów i SEO.', 'backups' => 'Wybierz zapis ustawień Atlasu lub otwórz kopie całej witryny u dostawcy.' );
    ?><h2>Tryb pracy</h2><form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"><?php wp_nonce_field( 'oca_atlas_set_mode' ); ?><input type="hidden" name="action" value="oca_atlas_set_mode"><div class="oca-mode"><label><input type="radio" name="mode" value="auto" <?php checked( oca_atlas_mode(), 'auto' ); ?>> Automatyczny</label><label><input type="radio" name="mode" value="manual" <?php checked( oca_atlas_mode(), 'manual' ); ?>> Ręczny</label><?php submit_button( 'Zapisz tryb', 'secondary', 'submit', false ); ?></div><p class="description">Automatyka korzysta z konfiguracji WooCommerce i ustawień poszczególnych modułów. Uprawnienie do płatności odroczonych nadaje sprzedawca.</p></form>
    <div class="oca-cards"><?php foreach ( $cards as $key => $description ) : ?><a href="<?php echo esc_url( oca_atlas_url( $key ) ); ?>"><strong><?php echo esc_html( oca_atlas_tabs()[$key] ); ?></strong><p><?php echo esc_html( $description ); ?></p></a><?php endforeach; ?></div><?php
}
