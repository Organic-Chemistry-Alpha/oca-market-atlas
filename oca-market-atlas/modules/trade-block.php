<?php
defined( 'ABSPATH' ) || exit;

final class OCA_Atlas_Deferred_Block extends \Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType {
    protected $name = 'oca_atlas_deferred';

    public function initialize() {
        $this->settings = get_option( 'woocommerce_oca_atlas_deferred_settings', array() );
    }

    public function is_active() {
        return 'yes' === $this->get_setting( 'enabled', 'no' ) && oca_atlas_trade_can_defer( get_current_user_id() );
    }

    public function get_payment_method_script_handles() {
        wp_register_script( 'oca-atlas-deferred-block', plugins_url( 'trade-block.js', __FILE__ ),
            array( 'wc-blocks-registry', 'wc-settings', 'wp-element', 'wp-html-entities' ), '1.0.0', true );
        return array( 'oca-atlas-deferred-block' );
    }

    public function get_payment_method_data() {
        return array(
            'title' => $this->get_setting( 'title', 'B2B – płatność odroczona' ),
            'days' => max( 1, min( 90, (int) $this->get_setting( 'days', 14 ) ) ),
            'limit' => (float) wc_format_decimal( $this->get_setting( 'limit', 0 ) ),
            'currency' => get_option( 'woocommerce_currency' ),
        );
    }
}
