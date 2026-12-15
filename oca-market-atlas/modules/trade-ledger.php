<?php
/** Operational register of tax amounts recorded on orders and refunds. */
defined( 'ABSPATH' ) || exit;

function oca_atlas_trade_ledger() {
    $month = sanitize_text_field( wp_unslash( $_GET['oca_vat_month'] ?? wp_date( 'Y-m' ) ) );
    $start = DateTimeImmutable::createFromFormat( '!Y-m', $month, wp_timezone() );
    if ( ! $start || $start->format( 'Y-m' ) !== $month ) {
        $start = current_datetime()->modify( 'first day of this month' )->setTime( 0, 0 );
    }
    $end = $start->modify( 'first day of next month' )->modify( '-1 second' );
    $page = max( 1, absint( $_GET['oca_vat_page'] ?? 1 ) );
    $args = array(
        'type' => array( 'shop_order', 'shop_order_refund' ),
        'date_created' => $start->getTimestamp() . '...' . $end->getTimestamp(),
        'status' => array_keys( wc_get_order_statuses() ), 'orderby' => 'ID', 'order' => 'DESC',
        'limit' => 25, 'paged' => $page, 'paginate' => true,
    );
    $result = wc_get_orders( $args );
    echo '<details><summary><strong>Rejestr zamówień i zwrotów z kwotami VAT</strong></summary><p>Według daty utworzenia dokumentu w strefie sklepu. Kwoty pochodzą z zapisanych pozycji podatkowych WooCommerce. Każda korekta ma własny wiersz. Status zamówienia pozwala rozpoznać dokumenty nieopłacone.</p>';
    echo '<form method="get" action="' . esc_url( admin_url( 'admin.php' ) ) . '">';
    foreach ( array( 'page', 'tab' ) as $key ) {
        if ( isset( $_GET[ $key ] ) ) {
            echo '<input type="hidden" name="' . esc_attr( $key ) . '" value="' . esc_attr( sanitize_key( wp_unslash( $_GET[ $key ] ) ) ) . '">';
        }
    }
    echo '<label>Miesiąc <input type="month" name="oca_vat_month" value="' . esc_attr( $start->format( 'Y-m' ) ) . '"></label> <button class="button">Pokaż</button></form>';
    echo '<table class="widefat striped"><thead><tr><th>Dokument</th><th>Data</th><th>Status</th><th>Kraj rozliczenia / wysyłki</th><th>Waluta</th><th>Stawki · VAT z dostawą</th><th>Łączny VAT</th></tr></thead><tbody>';
    foreach ( $result->orders as $order ) {
        $refund = 'shop_order_refund' === $order->get_type();
        $sale = $refund ? wc_get_order( $order->get_parent_id() ) : $order;
        if ( ! $sale ) {
            continue;
        }
        $rates = array();
        foreach ( $order->get_items( 'tax' ) as $item ) {
            $rates[] = $item->get_label() . ' · ' . wc_format_localized_decimal( (float) $item->get_tax_total() + (float) $item->get_shipping_tax_total() );
        }
        $row = array(
            ( $refund ? 'Zwrot #' : '#' ) . $order->get_id(), $order->get_date_created() ? $order->get_date_created()->date_i18n( 'Y-m-d' ) : '',
            $refund ? 'Zwrot' : wc_get_order_status_name( $order->get_status() ),
            implode( ' / ', array( $sale->get_billing_country() ?: '—', $sale->get_shipping_country() ?: '—' ) ),
            $sale->get_currency(), implode( ', ', $rates ) ?: '—', wc_format_localized_decimal( $order->get_total_tax() ),
        );
        echo '<tr>';
        foreach ( $row as $cell ) {
            echo '<td>' . esc_html( $cell ) . '</td>';
        }
        echo '</tr>';
    }
    if ( ! $result->orders ) {
        echo '<tr><td colspan="7">Brak dokumentów w tym okresie.</td></tr>';
    }
    echo '</tbody></table><p>';
    if ( $page > 1 ) {
        echo '<a class="button" href="' . esc_url( add_query_arg( 'oca_vat_page', $page - 1 ) ) . '">Nowsze</a> ';
    }
    echo esc_html( sprintf( 'Strona %d z %d', $page, max( 1, (int) $result->max_num_pages ) ) );
    if ( $page < $result->max_num_pages ) {
        echo ' <a class="button" href="' . esc_url( add_query_arg( 'oca_vat_page', $page + 1 ) ) . '">Starsze</a>';
    }
    echo '</p></details>';
}
