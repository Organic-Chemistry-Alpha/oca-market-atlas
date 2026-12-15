<?php
/** Previous Atlas settings, stored at the time of each change. */
defined( 'ABSPATH' ) || exit;
function oca_atlas_backup_fields() {
    return array(
        'oca_atlas_mode' => 'Tryb pracy',
        'oca_atlas_ship_settings' => 'Zasady dostaw',
        'oca_atlas_catalog' => 'Katalog i promocja',
        'oca_atlas_vies_enabled' => 'Sprawdzanie VIES',
        'woocommerce_oca_atlas_deferred_settings' => 'Warunki płatności B2B',
    );
}
function oca_atlas_register_history() {
    register_post_type( 'oca_atlas_revision', array( 'public' => false, 'show_ui' => false, 'show_in_rest' => false, 'can_export' => false, 'supports' => array( 'title' ) ) );
}
add_action( 'init', 'oca_atlas_register_history' );
function oca_atlas_backup_revision( $key, $before, $existed ) {
    if ( ! array_key_exists( $key, oca_atlas_backup_fields() ) ) { return; }
    $id = wp_insert_post( array(
        'post_type' => 'oca_atlas_revision', 'post_status' => 'private', 'post_title' => $key,
        'post_author' => get_current_user_id(),
        'meta_input' => array( '_oca_before' => array( 'exists' => $existed, 'value' => $before ) ),
    ) );
    if ( $id ) {
        // Keep each field's last 30 revisions so a frequent change cannot evict other fields.
        $ids = get_posts( array( 'post_type' => 'oca_atlas_revision', 'post_status' => 'private',
            'title' => $key, 'fields' => 'ids', 'offset' => 30, 'posts_per_page' => 10,
            'orderby' => 'ID', 'order' => 'DESC', 'suppress_filters' => true ) );
        foreach ( $ids as $old_id ) { wp_delete_post( $old_id, true ); }
    }
}
add_action( 'added_option', static function ( $key ) { oca_atlas_backup_revision( $key, null, false ); } );
add_action( 'updated_option', static function ( $key, $old ) { oca_atlas_backup_revision( $key, $old, true ); }, 10, 2 );
add_action( 'delete_option', static function ( $key ) {
    if ( array_key_exists( $key, oca_atlas_backup_fields() ) ) { oca_atlas_backup_revision( $key, get_option( $key ), true ); }
} );
function oca_atlas_restore_revision( $id ) {
    $record = get_post( $id );
    if ( ! $record || 'oca_atlas_revision' !== $record->post_type || ! isset( oca_atlas_backup_fields()[ $record->post_title ] ) ) { return false; }
    $previous = get_post_meta( $id, '_oca_before', true );
    if ( ! is_array( $previous ) || ! array_key_exists( 'value', $previous ) || ! isset( $previous['exists'] ) ) { return false; }
    $key = $record->post_title;
    if ( $previous['exists'] ) {
        update_option( $key, $previous['value'], false );
        return get_option( $key ) === $previous['value'];
    }
    delete_option( $key );
    return null === get_option( $key, null );
}
add_action( 'admin_post_oca_atlas_restore', static function () {
    if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'Wymagany administrator.', '', array( 'response' => 403 ) ); }
    $id = absint( $_POST['revision'] ?? 0 );
    check_admin_referer( 'oca_atlas_restore_' . $id );
    $success = oca_atlas_restore_revision( $id );
    wp_safe_redirect( add_query_arg( 'restored', $success ? '1' : '0', oca_atlas_url( 'backups' ) ) ); exit;
} );
add_action( 'oca_atlas_tab_backups', static function () {
    echo '<h2>Kopie i przywracanie</h2>';
    if ( isset( $_GET['restored'] ) ) {
        echo '1' === $_GET['restored'] ? '<p role="status">Przywrócono ustawienie.</p>' : '<p role="alert">Nie udało się potwierdzić przywrócenia.</p>';
    }
    echo '<h3>Historia ustawień Atlasu</h3><p>Atlas zapisuje poprzednią wartość przy każdej zmianie obsługiwanego ustawienia, również w trybie ręcznym. Każde ustawienie ma własne 30 wersji. Przycisk odtwarza stan sprzed wskazanej zmiany. Zamówienia pozostają w WooCommerce.</p>';
    $records = get_posts( array( 'post_type' => 'oca_atlas_revision', 'post_status' => 'private', 'numberposts' => 150, 'orderby' => 'ID', 'order' => 'DESC' ) );
    if ( ! $records ) { echo '<p>Pierwszy zapis pojawi się po zmianie ustawień.</p>'; }
    else {
        echo '<table class="widefat striped"><thead><tr><th>Zmiana</th><th>Ustawienie</th><th>Poprzednia wersja</th></tr></thead><tbody>';
        foreach ( $records as $record ) {
            $fields = oca_atlas_backup_fields();
            if ( ! isset( $fields[ $record->post_title ] ) ) { continue; }
            echo '<tr><td>' . esc_html( get_the_date( 'Y-m-d H:i:s', $record ) ) . '</td><td>' . esc_html( $fields[ $record->post_title ] ) . '</td><td>';
            if ( current_user_can( 'manage_options' ) ) {
                echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="oca_atlas_restore"><input type="hidden" name="revision" value="' . (int) $record->ID . '">';
                wp_nonce_field( 'oca_atlas_restore_' . $record->ID );
                echo '<button class="button">Przywróć ustawienie</button></form>';
            } else { echo 'Przywraca administrator'; }
            echo '</td></tr>';
        }
        echo '</tbody></table>';
    }
    if ( function_exists( 'OCA\\Bridge\\settings' ) ) {
        echo '<h3>OCA Backup Bridge</h3>';
        foreach ( array( 'backup' => 'Ostatnia kopia', 'mirror' => 'Ostatnia wysyłka poza serwer', 'drill' => 'Ostatnia próba odtworzenia' ) as $key => $label ) {
            $job = get_option( 'oca_bridge_last_' . $key );
            if ( is_array( $job ) && isset( $job['time'], $job['ok'] ) ) {
                echo '<p>' . esc_html( $label . ' · ' . wp_date( 'Y-m-d H:i:s', (int) $job['time'] ) . ' · ' . ( $job['ok'] ? 'Powodzenie' : 'Błąd' ) ) . '</p>';
            }
        }
        echo '<a class="button" href="' . esc_url( admin_url( 'tools.php?page=oca-backup-bridge' ) ) . '">Kopie, wysyłka i odzyskiwanie w Bridge</a>';
    }
    $host = wp_parse_url( home_url(), PHP_URL_HOST );
    echo '<h3>Kopia całej witryny poza serwerem</h3><p>Na WordPress.com i w Jetpack VaultPress Backup historia kopii, ostatni potwierdzony zapis oraz pełne odtworzenie są obsługiwane przez usługę dostawcy. Wymaga działającego połączenia i aktywnej usługi z kopiami w czasie rzeczywistym. Lokalna historia powyżej obejmuje wyłącznie ustawienia Atlasu.</p>';
    echo '<a class="button" href="' . esc_url( 'https://cloud.jetpack.com/backup/' . $host ) . '">Otwórz kopie całej witryny</a> <a class="button" href="https://jetpack.com/support/backup/">Dokumentacja dostawcy</a>';
} );
