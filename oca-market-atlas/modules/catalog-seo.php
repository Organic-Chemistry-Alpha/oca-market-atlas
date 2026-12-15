<?php
/** Read-only technical SEO audit and Search Console reporting. */
defined( 'ABSPATH' ) || exit;

function oca_atlas_catalog_types( $node, &$types ) {
    if ( ! is_array( $node ) ) {
        return;
    }
    foreach ( (array) ( $node['@type'] ?? array() ) as $type ) {
        if ( is_string( $type ) ) {
            $types[] = preg_replace( '~^https?://schema\.org/~', '', $type );
        }
    }
    foreach ( $node as $value ) {
        if ( is_array( $value ) ) {
            oca_atlas_catalog_types( $value, $types );
        }
    }
}

function oca_atlas_catalog_audit( $id ) {
    $product = wc_get_product( $id );
    if ( ! oca_atlas_catalog_public( $product ) ) {
        return new WP_Error( 'product', 'Wybierz publiczny produkt z katalogu.' );
    }
    $url = $product->get_permalink();
    if ( wp_parse_url( $url, PHP_URL_HOST ) !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
        return new WP_Error( 'host', 'Adres produktu jest poza domeną sklepu.' );
    }
    if ( ! class_exists( 'DOMDocument' ) ) {
        return new WP_Error( 'dom', 'Włącz rozszerzenie PHP DOM, aby przeanalizować HTML.' );
    }
    $response = wp_safe_remote_get( $url, array( 'redirection' => 0, 'timeout' => 8, 'limit_response_size' => 2 * MB_IN_BYTES ) );
    if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
        return new WP_Error( 'http', 'Pobranie publicznej karty nie powiodło się. Sprawdź dostęp HTTP i przekierowania.' );
    }
    $dom = new DOMDocument();
    $previous = libxml_use_internal_errors( true );
    try {
        $ok = $dom->loadHTML( '<?xml encoding="UTF-8">' . wp_remote_retrieve_body( $response ), LIBXML_NONET );
    } finally {
        libxml_clear_errors();
        libxml_use_internal_errors( $previous );
    }
    if ( ! $ok ) {
        return new WP_Error( 'html', 'Dokument HTML nie został odczytany.' );
    }
    $x = new DOMXPath( $dom );
    $canon = $x->query( '//head/link[contains(concat(" ", normalize-space(@rel), " "), " canonical ")]/@href' );
    $alt = $x->query( '//head/link[@hreflang and @href]' );
    $languages = array();
    foreach ( $alt as $node ) {
        $languages[] = $node->getAttribute( 'hreflang' );
    }
    $types = array();
    foreach ( $x->query( '//script[@type="application/ld+json"]' ) as $node ) {
        oca_atlas_catalog_types( json_decode( $node->textContent, true ), $types );
    }
    $robots = array( wp_remote_retrieve_header( $response, 'x-robots-tag' ) );
    foreach ( $x->query( '//head/meta[@name="robots" or @name="googlebot"]/@content' ) as $node ) {
        $robots[] = $node->nodeValue;
    }
    $excerpt = $x->evaluate( 'string(//head/meta[@name="description"]/@content)' );
    $canon_result = 'Brak znacznika canonical.';
    if ( 1 === $canon->length ) {
        $target = $canon->item( 0 )->nodeValue;
        $canon_result = $target . ( untrailingslashit( $url ) !== untrailingslashit( $target ) ? ' · sprawdź adres docelowy' : ' · zgodny z adresem karty' );
    } elseif ( $canon->length > 1 ) {
        $canon_result = 'Wiele znaczników canonical (' . $canon->length . ').';
    }
    return array(
        'Produkt' => $product->get_name(),
        'Tytuł strony' => trim( $x->evaluate( 'string(//head/title)' ) ) ?: 'Brak',
        'Opis w wynikach wyszukiwania' => $excerpt ?: 'Brak opisu meta',
        'Canonical' => $canon_result,
        'Hreflang w HTML' => $languages ? implode( ', ', array_unique( $languages ) ) : 'Brak odnośników językowych w HTML',
        'Indeksowanie' => preg_match( '/\b(noindex|none)\b/i', implode( ',', $robots ) ) || ! get_option( 'blog_public' )
            ? 'Wykryto ograniczenie indeksowania' : 'Brak dyrektywy blokującej w sprawdzonych metadanych',
        'Dane strukturalne JSON-LD' => $types ? implode( ', ', array_unique( $types ) ) : 'Brak rozpoznanych typów JSON-LD',
        'Obraz główny' => $product->get_image_id() ? 'Przypisany' : 'Brak',
        'Generator SEO' => defined( 'RANK_MATH_VERSION' ) ? 'Rank Math aktywny · Atlas odczytuje wygenerowane znaczniki' : 'Odczyt znaczników opublikowanych przez sklep',
    );
}

function oca_atlas_search_report( $property ) {
    // Keep service account credentials outside the web root and WordPress database.
    if ( ! $property || ! defined( 'OCA_ATLAS_GSC_KEY_FILE' ) || ! is_readable( OCA_ATLAS_GSC_KEY_FILE ) || ! function_exists( 'openssl_sign' ) ) {
        return new WP_Error( 'setup', 'Połącz konto usługi Google lub wczytaj raport CSV.' );
    }
    $json = json_decode( file_get_contents( OCA_ATLAS_GSC_KEY_FILE ), true );
    if ( empty( $json['client_email'] ) || empty( $json['private_key'] ) ) {
        return new WP_Error( 'credentials', 'Sprawdź plik konta usługi na serwerze.' );
    }
    $encode = function ( $raw ) { return rtrim( strtr( base64_encode( $raw ), '+/', '-_' ), '=' ); };
    $now = time();
    $jwt = $encode( wp_json_encode( array( 'alg' => 'RS256', 'typ' => 'JWT' ) ) ) . '.' .
        $encode( wp_json_encode( array( 'iss' => $json['client_email'], 'scope' => 'https://www.googleapis.com/auth/webmasters.readonly',
            'aud' => 'https://oauth2.googleapis.com/token', 'iat' => $now, 'exp' => $now + 1800 ) ) );
    if ( ! openssl_sign( $jwt, $signature, $json['private_key'], OPENSSL_ALGO_SHA256 ) ) {
        return new WP_Error( 'sign', 'Nie udało się podpisać żądania konta usługi.' );
    }
    $token = wp_remote_post( 'https://oauth2.googleapis.com/token', array(
        'timeout' => 8, 'redirection' => 0, 'body' => array(
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion' => $jwt . '.' . $encode( $signature ),
        ),
    ) );
    $token_data = json_decode( wp_remote_retrieve_body( $token ), true );
    if ( 200 !== wp_remote_retrieve_response_code( $token ) || empty( $token_data['access_token'] ) ) {
        return new WP_Error( 'token', 'Google nie zwrócił tokenu dostępu. Sprawdź konfigurację i czas serwera.' );
    }
    $body = array( 'startDate' => gmdate( 'Y-m-d', $now - 30 * DAY_IN_SECONDS ), 'endDate' => gmdate( 'Y-m-d', $now - DAY_IN_SECONDS ),
        'dimensions' => array( 'query', 'page' ), 'rowLimit' => 50 );
    $response = wp_remote_post( 'https://www.googleapis.com/webmasters/v3/sites/' . rawurlencode( $property ) . '/searchAnalytics/query',
        array( 'timeout' => 10, 'redirection' => 0, 'headers' => array( 'Content-Type' => 'application/json',
            'Authorization' => 'Bearer ' . $token_data['access_token'] ), 'body' => wp_json_encode( $body ) ) );
    if ( 200 !== wp_remote_retrieve_response_code( $response ) ) {
        return new WP_Error( 'api', 'Sprawdź dostęp konta usługi do wskazanej właściwości i włączenie Search Console API.' );
    }
    $data = json_decode( wp_remote_retrieve_body( $response ), true );
    if ( ! is_array( $data ) ) {
        return new WP_Error( 'api_response', 'Nieprawidłowa odpowiedź Search Console.' );
    }
    $rows = array();
    foreach ( (array) ( $data['rows'] ?? array() ) as $row ) {
        $rows[] = array( ( $row['keys'][0] ?? '' ) . ' · ' . ( $row['keys'][1] ?? '' ), (int) $row['clicks'], (int) $row['impressions'],
            number_format_i18n( 100 * $row['ctr'], 2 ) . '%', number_format_i18n( $row['position'], 1 ) );
    }
    return array( 'rows' => $rows, 'label' => $body['startDate'] . ' – ' . $body['endDate'] . ' · Search Console API' );
}

function oca_atlas_search_csv( $file ) {
    if ( empty( $file['tmp_name'] ) || UPLOAD_ERR_OK !== $file['error'] || ! is_uploaded_file( $file['tmp_name'] ) || filesize( $file['tmp_name'] ) > 2 * MB_IN_BYTES ) {
        return new WP_Error( 'csv', 'Wybierz plik CSV do 2 MB z eksportu skuteczności Search Console.' );
    }
    $fp = fopen( $file['tmp_name'], 'rb' );
    if ( ! $fp ) {
        return new WP_Error( 'csv', 'Nie można otworzyć pliku CSV.' );
    }
    try {
        $line = (string) fgets( $fp );
        $sep = substr_count( $line, ';' ) > substr_count( $line, ',' ) ? ';' : ',';
        $header = str_getcsv( ltrim( $line, "\xEF\xBB\xBF" ), $sep, '"', '' );
        if ( count( $header ) < 5 || ! preg_match( '/klik|click/i', $header[1] ) || ! preg_match( '/wyświetl|impression/iu', $header[2] ) ) {
            return new WP_Error( 'csv_header', 'Wybierz tabelę zapytań lub stron z nagłówkami w języku polskim lub angielskim.' );
        }
        $rows = array();
        while ( count( $rows ) < 50 && false !== ( $row = fgetcsv( $fp, 0, $sep, '"', '' ) ) ) {
            if ( count( $row ) >= 5 && is_numeric( $row[1] ) && is_numeric( $row[2] ) ) {
                $rows[] = array_map( 'sanitize_text_field', array_slice( $row, 0, 5 ) );
            }
        }
        return array( 'label' => 'Import CSV · ' . current_time( 'Y-m-d H:i' ), 'rows' => $rows );
    } finally {
        fclose( $fp );
    }
}
