<?php
defined( 'ABSPATH' ) || exit;

final class OCA_Atlas_Deferred_Gateway extends WC_Payment_Gateway {
    public function __construct() {
        $this->id = 'oca_atlas_deferred';
        $this->method_title = 'OCA Atlas · B2B płatność odroczona';
        $this->method_description = 'Dla kont zatwierdzonych w Market Atlas. Limit dotyczy jednego zamówienia w walucie bazowej sklepu.';
        $this->supports = array( 'products' );
        $this->has_fields = false;
        $this->form_fields = array(
            'enabled' => array( 'title' => 'Aktywacja', 'type' => 'checkbox', 'label' => 'Włącz płatność odroczoną', 'default' => 'no' ),
            'title' => array( 'title' => 'Nazwa w kasie', 'type' => 'text', 'default' => 'B2B – płatność odroczona' ),
            'days' => array( 'title' => 'Termin w dniach kalendarzowych', 'type' => 'number', 'default' => 14, 'custom_attributes' => array( 'min' => 1, 'max' => 90 ) ),
            'limit' => array( 'title' => 'Limit brutto jednego zamówienia (' . get_option( 'woocommerce_currency' ) . ')', 'type' => 'price', 'default' => '0',
                'description' => 'Wpisz dodatnią kwotę, aby udostępnić metodę zatwierdzonym klientom.' ),
        );
        $this->init_settings();
        $this->enabled = $this->get_option( 'enabled', 'no' );
        $this->title = $this->get_option( 'title', 'B2B – płatność odroczona' );
        $this->description = sprintf( 'Termin płatności wynosi %d dni od przyjęcia zamówienia.', $this->term_days() );
        add_action( 'woocommerce_update_options_payment_gateways_' . $this->id, array( $this, 'process_admin_options' ) );
    }

    private function term_days() {
        return max( 1, min( 90, (int) $this->get_option( 'days', 14 ) ) );
    }

    private function accepts_amount( $amount, $currency ) {
        $limit = (float) wc_format_decimal( $this->get_option( 'limit', 0 ) );
        return $currency === get_option( 'woocommerce_currency' ) && $amount > 0 && $amount <= $limit;
    }

    public function is_available() {
        if ( ! parent::is_available() || ! oca_atlas_trade_can_defer( get_current_user_id() ) ) {
            return false;
        }
        $pay_id = absint( get_query_var( 'order-pay' ) );
        if ( $pay_id ) {
            $order = wc_get_order( $pay_id );
            return $order && $order->has_status( array( 'pending', 'failed' ) )
                && (int) $order->get_customer_id() === get_current_user_id()
                && $this->accepts_amount( (float) $order->get_total(), $order->get_currency() );
        }
        return WC()->cart && $this->accepts_amount( (float) WC()->cart->get_total( 'edit' ), get_woocommerce_currency() );
    }

    public function process_payment( $order_id ) {
        $order = wc_get_order( $order_id );
        $user_id = get_current_user_id();
        if ( 'yes' !== $this->enabled || ! $order || ! oca_atlas_trade_can_defer( $user_id )
            || (int) $order->get_customer_id() !== $user_id || $order->get_date_paid()
            || ! $this->accepts_amount( (float) $order->get_total(), $order->get_currency() )
            || ! $order->has_status( array( 'pending', 'failed', 'checkout-draft', 'oca-deferred' ) ) ) {
            wc_add_notice( 'Płatność odroczona jest niedostępna dla tego zamówienia. Wybierz inną metodę.', 'error' );
            return array( 'result' => 'failure' );
        }
        if ( ! $order->has_status( 'oca-deferred' ) ) {
            $due = current_datetime()->modify( '+' . $this->term_days() . ' days' )->format( 'Y-m-d' );
            $order->update_meta_data( '_oca_atlas_due_date', $due );
            $order->update_status( 'oca-deferred', 'Termin płatności B2B: ' . $due );
        }
        if ( WC()->cart ) {
            WC()->cart->empty_cart();
        }
        return array( 'result' => 'success', 'redirect' => $this->get_return_url( $order ) );
    }
}
