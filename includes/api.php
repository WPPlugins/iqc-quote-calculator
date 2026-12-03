<?php
/**
 * Talking to the InstantQuoteCalculator.com service.
 *
 * Every request here is made server-side from the WordPress admin (or the
 * block editor's REST route). Nothing in this file runs for site visitors,
 * and the API key is never printed into a page.
 *
 * @package InstantQuoteCalculator
 */

defined( 'ABSPATH' ) || exit;

/**
 * Base URL of the service, without a trailing slash.
 *
 * @return string
 */
function iqcquote_service_url() {
	/**
	 * Filters the base URL of the InstantQuoteCalculator.com service.
	 *
	 * @param string $url Base URL.
	 */
	return untrailingslashit( (string) apply_filters( 'iqcquote_service_url', IQCQUOTE_SERVICE_URL ) );
}

/**
 * The stored API key, or '' when the site is not connected.
 *
 * @return string
 */
function iqcquote_get_api_key() {
	return (string) get_option( 'iqcquote_api_key', '' );
}

/**
 * Whether an API key has been saved.
 *
 * @return bool
 */
function iqcquote_is_connected() {
	return '' !== iqcquote_get_api_key();
}

/**
 * Calculator IDs are short URL-safe tokens. Anything else is stripped so an ID
 * can be dropped into an attribute or a shortcode without further thought.
 *
 * @param mixed $id Raw ID.
 * @return string
 */
function iqcquote_sanitize_calculator_id( $id ) {
	return is_scalar( $id ) ? (string) preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $id ) : '';
}

/**
 * GET a JSON endpoint of the service.
 *
 * Failures are folded into four codes, because those are the four things the
 * admin screens can usefully tell a person: iqcquote_not_connected,
 * iqcquote_key_refused, iqcquote_rate_limited and iqcquote_unreachable.
 *
 * @param string      $path  Path beginning with a slash.
 * @param array       $query Query arguments.
 * @param string|null $key   Key to use instead of the stored one (when testing a new key).
 * @return array|WP_Error Decoded response body.
 */
function iqcquote_api_get( $path, $query = array(), $key = null ) {
	if ( null === $key ) {
		$key = iqcquote_get_api_key();
	}

	if ( '' === $key ) {
		return new WP_Error( 'iqcquote_not_connected', __( 'This site is not connected to InstantQuoteCalculator.com yet.', 'iqc-quote-calculator' ) );
	}

	$url = iqcquote_service_url() . $path;

	if ( $query ) {
		$url = add_query_arg( array_map( 'rawurlencode', $query ), $url );
	}

	$response = wp_remote_get(
		$url,
		array(
			'timeout' => 10,
			'headers' => array(
				'X-Api-Key' => $key,
				'Accept'    => 'application/json',
			),
		)
	);

	if ( is_wp_error( $response ) ) {
		return new WP_Error( 'iqcquote_unreachable', __( 'InstantQuoteCalculator.com could not be reached. Please try again in a moment.', 'iqc-quote-calculator' ) );
	}

	$status = (int) wp_remote_retrieve_response_code( $response );
	$data   = json_decode( wp_remote_retrieve_body( $response ), true );

	// The service writes its error text for the person at the screen, so prefer it to our own.
	$said = ( is_array( $data ) && isset( $data['error'] ) && is_string( $data['error'] ) ) ? sanitize_text_field( $data['error'] ) : '';

	if ( 401 === $status ) {
		return new WP_Error( 'iqcquote_key_refused', '' !== $said ? $said : __( 'InstantQuoteCalculator.com did not accept the API key.', 'iqc-quote-calculator' ) );
	}

	if ( 429 === $status ) {
		return new WP_Error( 'iqcquote_rate_limited', '' !== $said ? $said : __( 'Too many requests were made to InstantQuoteCalculator.com. Please wait a minute and try again.', 'iqc-quote-calculator' ) );
	}

	if ( $status < 200 || $status >= 300 || ! is_array( $data ) || empty( $data['ok'] ) ) {
		return new WP_Error( 'iqcquote_unreachable', '' !== $said ? $said : __( 'InstantQuoteCalculator.com is not responding properly at the moment. Please try again later.', 'iqc-quote-calculator' ) );
	}

	return $data;
}

/**
 * Check a key against the service and return the account it belongs to.
 *
 * @param string|null $key Key to check, or null for the stored one.
 * @return array|WP_Error Array with 'name' and 'plan'.
 */
function iqcquote_fetch_account( $key = null ) {
	$data = iqcquote_api_get( '/api/v1/account', array(), $key );

	if ( is_wp_error( $data ) ) {
		return $data;
	}

	$account = ( isset( $data['account'] ) && is_array( $data['account'] ) ) ? $data['account'] : array();

	return array(
		'name' => isset( $account['name'] ) ? sanitize_text_field( (string) $account['name'] ) : '',
		'plan' => isset( $account['plan'] ) ? sanitize_text_field( (string) $account['plan'] ) : '',
	);
}

/**
 * The account's calculators, drafts included.
 *
 * Cached because the list is needed on every editor load and changes rarely.
 * Failures are cached too, for a shorter time, so that an outage of the
 * service does not make every admin page wait for a timeout.
 *
 * @param bool $refresh Skip the cache.
 * @return array|WP_Error List of calculators.
 */
function iqcquote_get_calculators( $refresh = false ) {
	if ( ! iqcquote_is_connected() ) {
		return new WP_Error( 'iqcquote_not_connected', __( 'This site is not connected to InstantQuoteCalculator.com yet.', 'iqc-quote-calculator' ) );
	}

	$cached = $refresh ? false : get_transient( 'iqcquote_calculators' );

	if ( is_array( $cached ) ) {
		if ( isset( $cached['error_code'] ) ) {
			return new WP_Error( $cached['error_code'], $cached['error_message'] );
		}

		if ( isset( $cached['calculators'] ) ) {
			return $cached['calculators'];
		}
	}

	$data = iqcquote_api_get( '/api/v1/calculators' );

	if ( is_wp_error( $data ) ) {
		set_transient(
			'iqcquote_calculators',
			array(
				'error_code'    => $data->get_error_code(),
				'error_message' => $data->get_error_message(),
			),
			MINUTE_IN_SECONDS
		);

		return $data;
	}

	$calculators = array();

	if ( isset( $data['calculators'] ) && is_array( $data['calculators'] ) ) {
		foreach ( $data['calculators'] as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}

			$id = iqcquote_sanitize_calculator_id( isset( $item['id'] ) ? $item['id'] : '' );

			if ( '' === $id ) {
				continue;
			}

			$calculators[] = array(
				'id'         => $id,
				'name'       => isset( $item['name'] ) ? sanitize_text_field( (string) $item['name'] ) : $id,
				'published'  => ! empty( $item['published'] ),
				'updated_at' => isset( $item['updated_at'] ) ? sanitize_text_field( (string) $item['updated_at'] ) : '',
				'edit_url'   => isset( $item['edit_url'] ) ? esc_url_raw( (string) $item['edit_url'] ) : '',
				'hosted_url' => isset( $item['hosted_url'] ) ? esc_url_raw( (string) $item['hosted_url'] ) : '',
			);
		}
	}

	set_transient( 'iqcquote_calculators', array( 'calculators' => $calculators ), 5 * MINUTE_IN_SECONDS );

	return $calculators;
}

/**
 * One page of quote requests, newest first.
 *
 * @param int $page  Page number, from 1.
 * @param int $limit Requests per page (the service allows up to 100).
 * @return array|WP_Error Array with 'total' and 'leads'.
 */
function iqcquote_get_leads( $page = 1, $limit = 20 ) {
	$data = iqcquote_api_get(
		'/api/v1/leads',
		array(
			'limit' => (string) max( 1, min( 100, (int) $limit ) ),
			'page'  => (string) max( 1, (int) $page ),
		)
	);

	if ( is_wp_error( $data ) ) {
		return $data;
	}

	$leads = array();

	if ( isset( $data['leads'] ) && is_array( $data['leads'] ) ) {
		foreach ( $data['leads'] as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}

			$calculator = ( isset( $item['calculator'] ) && is_array( $item['calculator'] ) ) ? $item['calculator'] : array();

			$leads[] = array(
				'quote_number' => isset( $item['quote_number'] ) ? sanitize_text_field( (string) $item['quote_number'] ) : '',
				'created_at'   => isset( $item['created_at'] ) ? sanitize_text_field( (string) $item['created_at'] ) : '',
				'status'       => isset( $item['status'] ) ? sanitize_key( (string) $item['status'] ) : '',
				'calculator'   => isset( $calculator['name'] ) ? sanitize_text_field( (string) $calculator['name'] ) : '',
				'name'         => isset( $item['name'] ) ? sanitize_text_field( (string) $item['name'] ) : '',
				'email'        => isset( $item['email'] ) ? sanitize_email( (string) $item['email'] ) : '',
				'phone'        => isset( $item['phone'] ) ? sanitize_text_field( (string) $item['phone'] ) : '',
				'total_text'   => isset( $item['total_text'] ) ? sanitize_text_field( (string) $item['total_text'] ) : '',
				'url'          => isset( $item['url'] ) ? esc_url_raw( (string) $item['url'] ) : '',
				'quote_url'    => isset( $item['quote_url'] ) ? esc_url_raw( (string) $item['quote_url'] ) : '',
			);
		}
	}

	return array(
		'total' => isset( $data['total'] ) ? max( 0, (int) $data['total'] ) : count( $leads ),
		'leads' => $leads,
	);
}

/**
 * The five newest quote requests, for the dashboard widget.
 *
 * Cached so that opening the dashboard does not call the service every time.
 *
 * @return array|WP_Error Array with 'total' and 'leads'.
 */
function iqcquote_get_latest_leads() {
	$cached = get_transient( 'iqcquote_latest_leads' );

	if ( is_array( $cached ) && isset( $cached['error_code'] ) ) {
		return new WP_Error( $cached['error_code'], $cached['error_message'] );
	}

	if ( is_array( $cached ) && isset( $cached['leads'] ) ) {
		return $cached;
	}

	$result = iqcquote_get_leads( 1, 5 );

	if ( is_wp_error( $result ) ) {
		// Remembered briefly so an outage does not hold up every dashboard load.
		set_transient(
			'iqcquote_latest_leads',
			array(
				'error_code'    => $result->get_error_code(),
				'error_message' => $result->get_error_message(),
			),
			MINUTE_IN_SECONDS
		);
	} else {
		set_transient( 'iqcquote_latest_leads', $result, 5 * MINUTE_IN_SECONDS );
	}

	return $result;
}

/**
 * Forget everything fetched from the service.
 */
function iqcquote_clear_cache() {
	delete_transient( 'iqcquote_calculators' );
	delete_transient( 'iqcquote_latest_leads' );
}
