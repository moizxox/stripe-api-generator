<?php
/**
 * Cleanup on uninstall.
 *
 * @package Stripe_API_Generator
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'sag_settings' );
