<?php
/** Transactional payment email service. */
if ( ! defined( 'ABSPATH' ) ) exit;

class MUK_Email_Service {
	public static function send_for_payment( array $payment ) {
		$status = $payment['payment_status'];
		if ( ! in_array( $status, array( 'paid', 'failed', 'cancelled' ), true ) || empty( $payment['customer_email'] ) ) return false;

		$settings = MUK_Settings::get_all();
		$amount   = number_format_i18n( ( (int) $payment['amount'] ) / 100, 2 );

		$subject_key = 'email_subject_' . $status;
		$body_key    = 'email_body_' . $status;
		$subject     = ! empty( $settings[ $subject_key ] ) ? $settings[ $subject_key ] : self::default_subject( $status );
		$body        = ! empty( $settings[ $body_key ] ) ? $settings[ $body_key ] : self::default_body( $status );

		$replacements = array(
			'{name}'      => $payment['customer_name'] ? $payment['customer_name'] : __( 'there', 'massuk-configuration' ),
			'{amount}'    => strtoupper( $payment['currency'] ) . ' ' . $amount,
			'{reference}' => $payment['order_reference'],
		);
		$subject = strtr( $subject, $replacements );
		$body    = strtr( $body, $replacements );

		$headers = array( 'Content-Type: text/plain; charset=UTF-8' );
		if ( ! empty( $settings['email_from'] ) && is_email( $settings['email_from'] ) ) $headers[] = 'From: ' . sanitize_email( $settings['email_from'] );

		$sent = wp_mail( $payment['customer_email'], $subject, $body, $headers );
		MUK_Payment_Records::mark_delivery( $payment['id'], 'email_status', $sent ? 'sent' : 'failed' );
		return $sent;
	}

	private static function default_subject( $status ) {
		$labels = array(
			'paid'      => __( 'Payment successful', 'massuk-configuration' ),
			'failed'    => __( 'Payment failed', 'massuk-configuration' ),
			'cancelled' => __( 'Payment cancelled', 'massuk-configuration' ),
		);
		return sprintf( '%s: %s', $labels[ $status ], get_bloginfo( 'name' ) );
	}

	private static function default_body( $status ) {
		$labels = array(
			'paid'      => __( 'Payment successful', 'massuk-configuration' ),
			'failed'    => __( 'Payment failed', 'massuk-configuration' ),
			'cancelled' => __( 'Payment cancelled', 'massuk-configuration' ),
		);
		return sprintf(
			"Hello {name},\n\n%s.\n\nAmount: {amount}\nReference: {reference}\n\n%s",
			$labels[ $status ],
			( 'paid' === $status ? __( 'Thank you for your registration.', 'massuk-configuration' ) : __( 'Please try again or contact us if you need help.', 'massuk-configuration' ) )
		);
	}
}
