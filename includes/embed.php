<?php
/**
 * Showing a calculator on the site: the block, the shortcode and the REST
 * route that gives the block editor its list of calculators.
 *
 * @package InstantQuoteCalculator
 */

defined( 'ABSPATH' ) || exit;

add_action( 'init', 'iqcquote_register_embed' );
add_action( 'rest_api_init', 'iqcquote_register_rest_routes' );
add_filter( 'script_loader_tag', 'iqcquote_async_embed_script', 10, 2 );

/**
 * Register the embed script, the block and the shortcode.
 */
function iqcquote_register_embed() {
	// No version: the service's script must be requested at exactly this address, and the service controls its caching.
	wp_register_script( 'iqcquote-embed', iqcquote_service_url() . '/embed.js', array(), null, true ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion

	wp_register_script(
		'iqcquote-block-editor',
		plugins_url( 'block/editor.js', IQCQUOTE_FILE ),
		array( 'wp-blocks', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-api-fetch', 'wp-i18n' ),
		IQCQUOTE_VERSION,
		true
	);

	wp_set_script_translations( 'iqcquote-block-editor', 'iqc-quote-calculator' );

	// Addresses only. The API key and anything fetched with it stay on the server.
	wp_add_inline_script(
		'iqcquote-block-editor',
		'window.iqcquoteBlock = ' . wp_json_encode(
			array(
				'settingsUrl' => current_user_can( 'manage_options' ) ? admin_url( 'admin.php?page=iqcquote-settings' ) : '',
				'buildUrl'    => iqcquote_service_url() . '/app/new',
			)
		) . ';',
		'before'
	);

	register_block_type(
		IQCQUOTE_DIR . 'block',
		array(
			'render_callback' => 'iqcquote_render_block',
		)
	);

	add_shortcode( 'instant_quote_calculator', 'iqcquote_shortcode' );
}

/**
 * The markup the service's script looks for, and the script itself.
 *
 * The script is enqueued here rather than on every page, so it is only
 * loaded where a calculator is actually shown, and WordPress prints it once
 * however many calculators the page has.
 *
 * @param mixed $id Calculator ID.
 * @return string HTML, or '' when there is no usable ID.
 */
function iqcquote_embed_html( $id ) {
	$id = iqcquote_sanitize_calculator_id( $id );

	if ( '' === $id ) {
		return '';
	}

	wp_enqueue_script( 'iqcquote-embed' );

	return '<div data-calculator-id="' . esc_attr( $id ) . '"></div>';
}

/**
 * Load the embed script without blocking the page.
 *
 * Done with this filter rather than the `strategy` argument of
 * wp_register_script() because that argument only exists from WordPress 6.3.
 *
 * @param string $tag    Script tag.
 * @param string $handle Script handle.
 * @return string
 */
function iqcquote_async_embed_script( $tag, $handle ) {
	if ( 'iqcquote-embed' !== $handle || false !== strpos( $tag, ' async' ) ) {
		return $tag;
	}

	return str_replace( ' src=', ' async src=', $tag );
}

/**
 * Render callback of the Quote Calculator block.
 *
 * @param array $attributes Block attributes.
 * @return string
 */
function iqcquote_render_block( $attributes ) {
	$html = iqcquote_embed_html( isset( $attributes['calculatorId'] ) ? $attributes['calculatorId'] : '' );

	if ( '' === $html ) {
		return '';
	}

	return '<div ' . get_block_wrapper_attributes() . '>' . $html . '</div>';
}

/**
 * [instant_quote_calculator id="…"]
 *
 * @param array|string $atts Shortcode attributes.
 * @return string
 */
function iqcquote_shortcode( $atts ) {
	$atts = shortcode_atts( array( 'id' => '' ), $atts, 'instant_quote_calculator' );

	return iqcquote_embed_html( $atts['id'] );
}

/**
 * The block editor's source for the calculator dropdown.
 */
function iqcquote_register_rest_routes() {
	register_rest_route(
		'iqc-quote-calculator/v1',
		'/calculators',
		array(
			'methods'             => WP_REST_Server::READABLE,
			'callback'            => 'iqcquote_rest_calculators',
			'permission_callback' => 'iqcquote_rest_can_edit',
			'args'                => array(
				'refresh' => array(
					'type'    => 'boolean',
					'default' => false,
				),
			),
		)
	);
}

/**
 * Anyone who can write posts may choose a calculator.
 *
 * @return bool
 */
function iqcquote_rest_can_edit() {
	return current_user_can( 'edit_posts' );
}

/**
 * List the calculators for the editor.
 *
 * Problems are reported as a status inside a normal response rather than as
 * an HTTP error, so the block can show a helpful state for each of them.
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response
 */
function iqcquote_rest_calculators( $request ) {
	$calculators = iqcquote_get_calculators( (bool) $request->get_param( 'refresh' ) );

	if ( is_wp_error( $calculators ) ) {
		return rest_ensure_response(
			array(
				// 'iqcquote_key_refused' becomes 'key_refused', and so on.
				'status'      => substr( $calculators->get_error_code(), 4 ),
				'message'     => $calculators->get_error_message(),
				'calculators' => array(),
			)
		);
	}

	$list = array();

	foreach ( $calculators as $calculator ) {
		$list[] = array(
			'id'        => $calculator['id'],
			'name'      => $calculator['name'],
			'published' => $calculator['published'],
			'editUrl'   => $calculator['edit_url'],
		);
	}

	return rest_ensure_response(
		array(
			'status'      => 'ok',
			'message'     => '',
			'calculators' => $list,
		)
	);
}
