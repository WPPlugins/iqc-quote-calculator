<?php
/**
 * The plugin's admin screens: calculators, quote requests, settings and the
 * dashboard widget.
 *
 * @package InstantQuoteCalculator
 */

defined( 'ABSPATH' ) || exit;

add_action( 'admin_menu', 'iqcquote_admin_menu' );
add_action( 'admin_enqueue_scripts', 'iqcquote_admin_assets' );
add_action( 'admin_post_iqc_connect', 'iqcquote_handle_connect' );
add_action( 'admin_post_iqc_disconnect', 'iqcquote_handle_disconnect' );
add_action( 'admin_post_iqc_refresh', 'iqcquote_handle_refresh' );
add_action( 'wp_dashboard_setup', 'iqcquote_dashboard_setup' );
add_filter( 'plugin_action_links_' . plugin_basename( IQCQUOTE_FILE ), 'iqcquote_plugin_action_links' );

/**
 * Screen IDs of the plugin's pages, filled in as the menu is built.
 *
 * Kept because the IDs of submenu pages are derived from the translated menu
 * title and so cannot be written down in advance.
 *
 * @param string|null $add Screen ID to remember.
 * @return string[]
 */
function iqcquote_admin_screens( $add = null ) {
	static $screens = array();

	if ( $add ) {
		$screens[] = $add;
	}

	return $screens;
}

/**
 * Menu: calculators for everyone who writes content, the rest for administrators.
 */
function iqcquote_admin_menu() {
	iqcquote_admin_screens(
		add_menu_page(
			__( 'Quote Calculator', 'iqc-quote-calculator' ),
			__( 'Quote Calculator', 'iqc-quote-calculator' ),
			'edit_posts',
			'iqcquote',
			'iqcquote_page_calculators',
			'dashicons-calculator'
		)
	);

	add_submenu_page(
		'iqcquote',
		__( 'Calculators', 'iqc-quote-calculator' ),
		__( 'Calculators', 'iqc-quote-calculator' ),
		'edit_posts',
		'iqcquote',
		'iqcquote_page_calculators'
	);

	iqcquote_admin_screens(
		add_submenu_page(
			'iqcquote',
			__( 'Quote requests', 'iqc-quote-calculator' ),
			__( 'Quote requests', 'iqc-quote-calculator' ),
			'manage_options',
			'iqcquote-leads',
			'iqcquote_page_leads'
		)
	);

	iqcquote_admin_screens(
		add_submenu_page(
			'iqcquote',
			__( 'Quote Calculator settings', 'iqc-quote-calculator' ),
			__( 'Settings', 'iqc-quote-calculator' ),
			'manage_options',
			'iqcquote-settings',
			'iqcquote_page_settings'
		)
	);
}

/**
 * Styles and the copy button, on the plugin's own screens and the dashboard only.
 *
 * @param string $hook Current admin page.
 */
function iqcquote_admin_assets( $hook ) {
	if ( 'index.php' !== $hook && ! in_array( $hook, iqcquote_admin_screens(), true ) ) {
		return;
	}

	wp_enqueue_style( 'iqcquote-admin', plugins_url( 'assets/admin.css', IQCQUOTE_FILE ), array(), IQCQUOTE_VERSION );

	if ( 'index.php' === $hook ) {
		return;
	}

	wp_enqueue_script( 'iqcquote-admin', plugins_url( 'assets/admin.js', IQCQUOTE_FILE ), array(), IQCQUOTE_VERSION, true );
	wp_localize_script(
		'iqcquote-admin',
		'iqcquoteAdmin',
		array(
			'copy'   => __( 'Copy', 'iqc-quote-calculator' ),
			'copied' => __( 'Copied', 'iqc-quote-calculator' ),
		)
	);
}

/**
 * "Settings" link on the Plugins screen.
 *
 * @param string[] $links Existing links.
 * @return string[]
 */
function iqcquote_plugin_action_links( $links ) {
	array_unshift(
		$links,
		'<a href="' . esc_url( iqcquote_admin_url( 'iqcquote-settings' ) ) . '">' . esc_html__( 'Settings', 'iqc-quote-calculator' ) . '</a>'
	);

	return $links;
}

/**
 * Address of one of the plugin's admin pages.
 *
 * @param string $page Page slug.
 * @return string
 */
function iqcquote_admin_url( $page ) {
	return admin_url( 'admin.php?page=' . $page );
}

/**
 * An external link that opens in a new tab.
 *
 * @param string $url   Address.
 * @param string $text  Link text (plain text; escaped here).
 * @param string $class Optional CSS class.
 * @return string HTML.
 */
function iqcquote_external_link( $url, $text, $class = '' ) {
	return sprintf(
		'<a href="%1$s" target="_blank" rel="noopener noreferrer"%2$s>%3$s<span class="screen-reader-text"> %4$s</span></a>',
		esc_url( $url ),
		'' !== $class ? ' class="' . esc_attr( $class ) . '"' : '',
		esc_html( $text ),
		/* translators: Hidden accessibility text. */
		esc_html__( '(opens in a new tab)', 'iqc-quote-calculator' )
	);
}

/**
 * Show a date sent by the service in the site's own format and time zone.
 *
 * @param string $iso ISO 8601 date.
 * @return string
 */
function iqcquote_format_date( $iso ) {
	$timestamp = '' !== $iso ? strtotime( $iso ) : false;

	if ( ! $timestamp ) {
		return '';
	}

	return (string) wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $timestamp );
}

/**
 * Translated name of a quote request status.
 *
 * @param string $status Status key from the service.
 * @return string
 */
function iqcquote_lead_status_label( $status ) {
	$labels = array(
		'new'       => __( 'New', 'iqc-quote-calculator' ),
		'contacted' => __( 'Contacted', 'iqc-quote-calculator' ),
		'won'       => __( 'Won', 'iqc-quote-calculator' ),
		'lost'      => __( 'Lost', 'iqc-quote-calculator' ),
	);

	return isset( $labels[ $status ] ) ? $labels[ $status ] : $status;
}

/*
 * Messages that survive the redirect after a form is handled.
 */

/**
 * Remember a message for the current user's next page.
 *
 * @param string $type    'success' or 'error'.
 * @param string $message Plain text.
 */
function iqcquote_set_notice( $type, $message ) {
	set_transient(
		'iqcquote_notice_' . get_current_user_id(),
		array(
			'type'    => $type,
			'message' => $message,
		),
		MINUTE_IN_SECONDS
	);
}

/**
 * Print the remembered message, once.
 */
function iqcquote_show_notice() {
	$name   = 'iqcquote_notice_' . get_current_user_id();
	$notice = get_transient( $name );

	if ( ! is_array( $notice ) || empty( $notice['message'] ) ) {
		return;
	}

	delete_transient( $name );

	printf(
		'<div class="notice notice-%1$s"><p>%2$s</p></div>',
		esc_attr( 'error' === $notice['type'] ? 'error' : 'success' ),
		esc_html( $notice['message'] )
	);
}

/**
 * Explain a failed request and offer the way out of it.
 *
 * @param WP_Error $error  Error from the API functions.
 * @param string   $return Page slug to come back to after "Try again".
 */
function iqcquote_render_problem( $error, $return = 'iqcquote' ) {
	$code      = $error->get_error_code();
	$can_setup = current_user_can( 'manage_options' );

	echo '<div class="notice notice-' . esc_attr( 'iqcquote_not_connected' === $code ? 'info' : 'error' ) . ' inline iqcquote-problem">';
	echo '<p><strong>' . esc_html( $error->get_error_message() ) . '</strong></p>';

	if ( 'iqcquote_not_connected' === $code || 'iqcquote_key_refused' === $code ) {
		if ( 'iqcquote_key_refused' === $code ) {
			echo '<p>' . esc_html__( 'The key may have been deleted or replaced. Create a new key in your InstantQuoteCalculator.com console, then connect again.', 'iqc-quote-calculator' ) . '</p>';
		} else {
			echo '<p>' . esc_html__( 'Connect it with an API key from your InstantQuoteCalculator.com account to choose calculators and see quote requests here.', 'iqc-quote-calculator' ) . '</p>';
		}

		if ( $can_setup ) {
			echo '<p><a class="button button-primary" href="' . esc_url( iqcquote_admin_url( 'iqcquote-settings' ) ) . '">' . esc_html__( 'Open the settings', 'iqc-quote-calculator' ) . '</a></p>';
		} else {
			echo '<p>' . esc_html__( 'Please ask a site administrator to do this.', 'iqc-quote-calculator' ) . '</p>';
		}
	} else {
		iqcquote_refresh_form( __( 'Try again', 'iqc-quote-calculator' ), $return );
	}

	echo '</div>';
}

/**
 * A button that clears the cache and reloads the list from the service.
 *
 * @param string $label  Button text.
 * @param string $return Page slug to come back to.
 */
function iqcquote_refresh_form( $label, $return = 'iqcquote' ) {
	?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="iqcquote-inline-form">
		<input type="hidden" name="action" value="iqcquote_refresh">
		<input type="hidden" name="iqcquote_return" value="<?php echo esc_attr( $return ); ?>">
		<?php wp_nonce_field( 'iqcquote_refresh' ); ?>
		<button type="submit" class="button"><?php echo esc_html( $label ); ?></button>
	</form>
	<?php
}

/*
 * Form handlers (admin-post.php).
 */

/**
 * Stop unless the current user has the capability and sent a valid nonce.
 *
 * @param string $capability Required capability.
 * @param string $action     Nonce action.
 */
function iqcquote_guard( $capability, $action ) {
	if ( ! current_user_can( $capability ) ) {
		wp_die( esc_html__( 'You are not allowed to do that.', 'iqc-quote-calculator' ), '', array( 'response' => 403 ) );
	}

	check_admin_referer( $action );
}

/**
 * Connect, or check the connection again when no new key is posted.
 */
function iqcquote_handle_connect() {
	iqcquote_guard( 'manage_options', 'iqcquote_connect' );

	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified in iqcquote_guard().
	$posted = isset( $_POST['iqcquote_api_key'] ) ? sanitize_text_field( wp_unslash( $_POST['iqcquote_api_key'] ) ) : '';
	$key    = '' !== $posted ? $posted : iqcquote_get_api_key();

	if ( '' === $key ) {
		iqcquote_set_notice( 'error', __( 'Paste your API key first.', 'iqc-quote-calculator' ) );
	} else {
		$account = iqcquote_fetch_account( $key );

		if ( is_wp_error( $account ) ) {
			// A key that fails is not saved; a saved key that fails a re-check is kept, as the fault may be temporary.
			iqcquote_set_notice( 'error', $account->get_error_message() );
		} else {
			// Not autoloaded: the key is only needed on admin screens, never to serve a page.
			update_option( 'iqcquote_api_key', $key, false );
			update_option( 'iqcquote_account', $account, false );
			iqcquote_clear_cache();

			iqcquote_set_notice(
				'success',
				'' !== $account['name']
					/* translators: %s: business name of the connected account. */
					? sprintf( __( 'Connected to %s.', 'iqc-quote-calculator' ), $account['name'] )
					: __( 'Connected.', 'iqc-quote-calculator' )
			);
		}
	}

	wp_safe_redirect( iqcquote_admin_url( 'iqcquote-settings' ) );
	exit;
}

/**
 * Forget the key and everything fetched with it.
 */
function iqcquote_handle_disconnect() {
	iqcquote_guard( 'manage_options', 'iqcquote_disconnect' );

	delete_option( 'iqcquote_api_key' );
	delete_option( 'iqcquote_account' );
	iqcquote_clear_cache();

	iqcquote_set_notice( 'success', __( 'Disconnected. Calculators already placed on your pages are still shown.', 'iqc-quote-calculator' ) );

	wp_safe_redirect( iqcquote_admin_url( 'iqcquote-settings' ) );
	exit;
}

/**
 * Fetch the list of calculators afresh.
 */
function iqcquote_handle_refresh() {
	iqcquote_guard( 'edit_posts', 'iqcquote_refresh' );

	iqcquote_clear_cache();

	$calculators = iqcquote_get_calculators( true );

	// A failure is shown by the page itself, so only success needs a message.
	if ( ! is_wp_error( $calculators ) ) {
		iqcquote_set_notice( 'success', __( 'The list is up to date.', 'iqc-quote-calculator' ) );
	}

	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified in iqcquote_guard().
	$return = isset( $_POST['iqcquote_return'] ) ? sanitize_key( wp_unslash( $_POST['iqcquote_return'] ) ) : '';

	if ( ! in_array( $return, array( 'iqcquote', 'iqcquote-leads', 'iqcquote-settings' ), true ) || ( 'iqcquote' !== $return && ! current_user_can( 'manage_options' ) ) ) {
		$return = 'iqcquote';
	}

	wp_safe_redirect( iqcquote_admin_url( $return ) );
	exit;
}

/*
 * Pages.
 */

/**
 * Calculators: what is in the account, and the shortcode for each.
 */
function iqcquote_page_calculators() {
	if ( ! current_user_can( 'edit_posts' ) ) {
		return;
	}

	$build_url   = iqcquote_service_url() . '/app/new';
	$calculators = iqcquote_get_calculators();
	?>
	<div class="wrap iqcquote-wrap">
		<h1 class="wp-heading-inline"><?php esc_html_e( 'Quote Calculator', 'iqc-quote-calculator' ); ?></h1>
		<?php
		if ( iqcquote_is_connected() ) {
			echo wp_kses_post( iqcquote_external_link( $build_url, __( 'Build a calculator', 'iqc-quote-calculator' ), 'page-title-action' ) );
		}
		?>
		<hr class="wp-header-end">
		<?php
		iqcquote_show_notice();

		if ( is_wp_error( $calculators ) ) {
			iqcquote_render_problem( $calculators, 'iqcquote' );
		} elseif ( ! $calculators ) {
			?>
			<div class="iqcquote-empty">
				<h2><?php esc_html_e( 'No calculators yet', 'iqc-quote-calculator' ); ?></h2>
				<p><?php esc_html_e( 'Build your first calculator on InstantQuoteCalculator.com and publish it. It will then appear here, ready to add to a page.', 'iqc-quote-calculator' ); ?></p>
				<p><?php echo wp_kses_post( iqcquote_external_link( $build_url, __( 'Build a calculator', 'iqc-quote-calculator' ), 'button button-primary' ) ); ?></p>
				<?php iqcquote_refresh_form( __( 'Refresh', 'iqc-quote-calculator' ) ); ?>
			</div>
			<?php
		} else {
			$has_live = false;

			foreach ( $calculators as $calculator ) {
				$has_live = $has_live || $calculator['published'];
			}
			?>
			<p>
				<?php esc_html_e( 'To show a calculator on a page, add the “Quote Calculator” block in the editor and choose it from the list. In the classic editor or a page builder, paste its shortcode instead.', 'iqc-quote-calculator' ); ?>
			</p>

			<?php if ( ! $has_live ) : ?>
				<div class="notice notice-info inline">
					<p><?php esc_html_e( 'None of your calculators is published yet. Publish one on InstantQuoteCalculator.com so that it can be shown on your site.', 'iqc-quote-calculator' ); ?></p>
				</div>
			<?php endif; ?>

			<table class="wp-list-table widefat fixed striped iqcquote-table">
				<thead>
					<tr>
						<th scope="col" class="column-primary"><?php esc_html_e( 'Calculator', 'iqc-quote-calculator' ); ?></th>
						<th scope="col" class="iqcquote-col-status"><?php esc_html_e( 'Status', 'iqc-quote-calculator' ); ?></th>
						<th scope="col" class="iqcquote-col-shortcode"><?php esc_html_e( 'Shortcode', 'iqc-quote-calculator' ); ?></th>
						<th scope="col" class="iqcquote-col-date"><?php esc_html_e( 'Last changed', 'iqc-quote-calculator' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $calculators as $calculator ) : ?>
						<?php
						$shortcode = '[instant_quote_calculator id="' . $calculator['id'] . '"]';
						$field_id  = 'iqcquote-shortcode-' . $calculator['id'];
						?>
						<tr>
							<td class="column-primary">
								<strong><?php echo esc_html( $calculator['name'] ); ?></strong>
								<div class="row-actions visible">
									<?php
									$actions = array();

									if ( '' !== $calculator['edit_url'] ) {
										$actions[] = iqcquote_external_link( $calculator['edit_url'], __( 'Edit', 'iqc-quote-calculator' ) );
									}

									if ( $calculator['published'] && '' !== $calculator['hosted_url'] ) {
										$actions[] = iqcquote_external_link( $calculator['hosted_url'], __( 'View', 'iqc-quote-calculator' ) );
									}

									echo wp_kses_post( implode( ' | ', $actions ) );
									?>
								</div>
							</td>
							<td>
								<?php if ( $calculator['published'] ) : ?>
									<span class="iqcquote-status iqcquote-status-live"><?php esc_html_e( 'Live', 'iqc-quote-calculator' ); ?></span>
								<?php else : ?>
									<span class="iqcquote-status iqcquote-status-draft"><?php esc_html_e( 'Draft', 'iqc-quote-calculator' ); ?></span>
								<?php endif; ?>
							</td>
							<td>
								<input
									type="text"
									readonly
									class="iqcquote-shortcode code"
									id="<?php echo esc_attr( $field_id ); ?>"
									value="<?php echo esc_attr( $shortcode ); ?>"
									aria-label="<?php echo esc_attr( /* translators: %s: calculator name. */ sprintf( __( 'Shortcode for %s', 'iqc-quote-calculator' ), $calculator['name'] ) ); ?>"
								>
								<button type="button" class="button button-small iqcquote-copy" data-iqcquote-copy="<?php echo esc_attr( $field_id ); ?>"><?php esc_html_e( 'Copy', 'iqc-quote-calculator' ); ?></button>
								<?php if ( ! $calculator['published'] ) : ?>
									<p class="description"><?php esc_html_e( 'Shows nothing until the calculator is published.', 'iqc-quote-calculator' ); ?></p>
								<?php endif; ?>
							</td>
							<td><?php echo esc_html( iqcquote_format_date( $calculator['updated_at'] ) ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>

			<p class="iqcquote-after-table">
				<?php esc_html_e( 'The list is kept for a few minutes. If you have just published or renamed a calculator, refresh it.', 'iqc-quote-calculator' ); ?>
			</p>
			<?php
			iqcquote_refresh_form( __( 'Refresh', 'iqc-quote-calculator' ) );
		}
		?>
	</div>
	<?php
}

/**
 * Quote requests, 20 to a page.
 */
function iqcquote_page_leads() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$per_page = 20;
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only chooses which page of a read-only list to show.
	$page   = isset( $_GET['paged'] ) ? max( 1, absint( wp_unslash( $_GET['paged'] ) ) ) : 1;
	$result = iqcquote_get_leads( $page, $per_page );
	?>
	<div class="wrap iqcquote-wrap">
		<h1 class="wp-heading-inline"><?php esc_html_e( 'Quote requests', 'iqc-quote-calculator' ); ?></h1>
		<hr class="wp-header-end">
		<?php
		iqcquote_show_notice();

		if ( is_wp_error( $result ) ) {
			iqcquote_render_problem( $result, 'iqcquote-leads' );
		} elseif ( ! $result['leads'] && 1 === $page ) {
			?>
			<div class="iqcquote-empty">
				<h2><?php esc_html_e( 'No quote requests yet', 'iqc-quote-calculator' ); ?></h2>
				<p><?php esc_html_e( 'When a visitor asks for a quote through one of your calculators, it is listed here.', 'iqc-quote-calculator' ); ?></p>
				<p><a class="button" href="<?php echo esc_url( iqcquote_admin_url( 'iqcquote' ) ); ?>"><?php esc_html_e( 'See your calculators', 'iqc-quote-calculator' ); ?></a></p>
			</div>
			<?php
		} else {
			$total_pages = (int) ceil( $result['total'] / $per_page );
			?>
			<table class="wp-list-table widefat fixed striped iqcquote-table">
				<thead>
					<tr>
						<th scope="col" class="iqcquote-col-date"><?php esc_html_e( 'Date', 'iqc-quote-calculator' ); ?></th>
						<th scope="col" class="column-primary"><?php esc_html_e( 'Name', 'iqc-quote-calculator' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Email', 'iqc-quote-calculator' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Phone', 'iqc-quote-calculator' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Calculator', 'iqc-quote-calculator' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Total', 'iqc-quote-calculator' ); ?></th>
						<th scope="col" class="iqcquote-col-status"><?php esc_html_e( 'Status', 'iqc-quote-calculator' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php if ( ! $result['leads'] ) : ?>
						<tr>
							<td colspan="7"><?php esc_html_e( 'There are no quote requests on this page.', 'iqc-quote-calculator' ); ?></td>
						</tr>
					<?php endif; ?>

					<?php foreach ( $result['leads'] as $lead ) : ?>
						<tr>
							<td><?php echo esc_html( iqcquote_format_date( $lead['created_at'] ) ); ?></td>
							<td class="column-primary">
								<strong><?php echo esc_html( '' !== $lead['name'] ? $lead['name'] : __( '(no name)', 'iqc-quote-calculator' ) ); ?></strong>
								<?php if ( '' !== $lead['quote_number'] ) : ?>
									<span class="iqcquote-quote-number">
										<?php
										/* translators: %s: quote number. */
										echo esc_html( sprintf( __( 'Quote %s', 'iqc-quote-calculator' ), $lead['quote_number'] ) );
										?>
									</span>
								<?php endif; ?>
								<div class="row-actions visible">
									<?php
									$actions = array();

									if ( '' !== $lead['url'] ) {
										$actions[] = iqcquote_external_link( $lead['url'], __( 'Open', 'iqc-quote-calculator' ) );
									}

									if ( '' !== $lead['quote_url'] ) {
										$actions[] = iqcquote_external_link( $lead['quote_url'], __( 'View quote', 'iqc-quote-calculator' ) );
									}

									echo wp_kses_post( implode( ' | ', $actions ) );
									?>
								</div>
							</td>
							<td>
								<?php if ( '' !== $lead['email'] ) : ?>
									<a href="<?php echo esc_url( 'mailto:' . $lead['email'] ); ?>"><?php echo esc_html( $lead['email'] ); ?></a>
								<?php endif; ?>
							</td>
							<td><?php echo esc_html( $lead['phone'] ); ?></td>
							<td><?php echo esc_html( $lead['calculator'] ); ?></td>
							<td><?php echo esc_html( $lead['total_text'] ); ?></td>
							<td>
								<span class="iqcquote-status iqcquote-status-<?php echo esc_attr( $lead['status'] ); ?>"><?php echo esc_html( iqcquote_lead_status_label( $lead['status'] ) ); ?></span>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>

			<div class="tablenav bottom">
				<div class="tablenav-pages">
					<span class="displaying-num">
						<?php
						echo esc_html(
							sprintf(
								/* translators: %s: number of quote requests. */
								_n( '%s quote request', '%s quote requests', $result['total'], 'iqc-quote-calculator' ),
								number_format_i18n( $result['total'] )
							)
						);
						?>
					</span>
					<?php
					if ( $total_pages > 1 ) {
						echo wp_kses_post(
							(string) paginate_links(
								array(
									'base'      => add_query_arg( 'paged', '%#%', iqcquote_admin_url( 'iqcquote-leads' ) ),
									'format'    => '',
									'current'   => $page,
									'total'     => $total_pages,
									'prev_text' => '&laquo;',
									'next_text' => '&raquo;',
								)
							)
						);
					}
					?>
				</div>
			</div>
			<?php
		}
		?>
	</div>
	<?php
}

/**
 * Settings: connect, see what is connected, disconnect.
 */
function iqcquote_page_settings() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$key_url = iqcquote_service_url() . '/app/wordpress';
	?>
	<div class="wrap iqcquote-wrap">
		<h1><?php esc_html_e( 'Quote Calculator settings', 'iqc-quote-calculator' ); ?></h1>
		<?php
		iqcquote_show_notice();

		if ( iqcquote_is_connected() ) {
			$account = get_option( 'iqcquote_account', array() );
			$name    = ( is_array( $account ) && ! empty( $account['name'] ) ) ? (string) $account['name'] : '';
			$plan    = ( is_array( $account ) && ! empty( $account['plan'] ) ) ? (string) $account['plan'] : '';
			$key     = iqcquote_get_api_key();

			// Uses the cached list, so this notices a refused key without a request on every visit.
			$calculators = iqcquote_get_calculators();

			if ( is_wp_error( $calculators ) ) {
				echo '<div class="notice notice-error inline"><p><strong>' . esc_html( $calculators->get_error_message() ) . '</strong></p>';

				if ( 'iqcquote_key_refused' === $calculators->get_error_code() ) {
					echo '<p>' . esc_html__( 'The key may have been deleted or replaced. Disconnect, then connect again with a new key.', 'iqc-quote-calculator' ) . '</p>';
				}

				echo '</div>';
			}
			?>
			<h2><?php esc_html_e( 'Connected account', 'iqc-quote-calculator' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Business', 'iqc-quote-calculator' ); ?></th>
					<td><strong><?php echo esc_html( '' !== $name ? $name : __( '(not named)', 'iqc-quote-calculator' ) ); ?></strong></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Plan', 'iqc-quote-calculator' ); ?></th>
					<td><?php echo esc_html( $plan ); ?></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'API key', 'iqc-quote-calculator' ); ?></th>
					<td>
						<?php // Only the tail is shown, enough to tell keys apart. ?>
						<code><?php echo esc_html( '••••••••' . ( strlen( $key ) > 8 ? substr( $key, -4 ) : '' ) ); ?></code>
						<p class="description">
							<?php echo wp_kses_post( iqcquote_external_link( $key_url, __( 'Manage your keys on InstantQuoteCalculator.com', 'iqc-quote-calculator' ) ) ); ?>
						</p>
					</td>
				</tr>
			</table>

			<div class="iqcquote-buttons">
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="iqcquote-inline-form">
					<input type="hidden" name="action" value="iqcquote_connect">
					<?php wp_nonce_field( 'iqcquote_connect' ); ?>
					<button type="submit" class="button"><?php esc_html_e( 'Check the connection', 'iqc-quote-calculator' ); ?></button>
				</form>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="iqcquote-inline-form">
					<input type="hidden" name="action" value="iqcquote_disconnect">
					<?php wp_nonce_field( 'iqcquote_disconnect' ); ?>
					<button type="submit" class="button button-link-delete"><?php esc_html_e( 'Disconnect', 'iqc-quote-calculator' ); ?></button>
				</form>
			</div>
			<p class="description">
				<?php esc_html_e( 'Disconnecting removes the key from this site. Calculators already placed on your pages are still shown.', 'iqc-quote-calculator' ); ?>
			</p>
			<?php
		} else {
			?>
			<p>
				<?php esc_html_e( 'InstantQuoteCalculator.com is an online service where you build pricing and quote calculators. Connect this site to your account to add your calculators to pages and to see the quote requests they bring in.', 'iqc-quote-calculator' ); ?>
			</p>

			<ol class="iqcquote-steps">
				<li>
					<?php echo wp_kses_post( iqcquote_external_link( iqcquote_service_url() . '/signup', __( 'Create a free account', 'iqc-quote-calculator' ) ) ); ?>
					<?php esc_html_e( 'if you do not have one yet.', 'iqc-quote-calculator' ); ?>
				</li>
				<li>
					<?php echo wp_kses_post( iqcquote_external_link( $key_url, __( 'Open the WordPress page of your console', 'iqc-quote-calculator' ) ) ); ?>
					<?php esc_html_e( 'and create an API key.', 'iqc-quote-calculator' ); ?>
				</li>
				<li><?php esc_html_e( 'Paste the key below and connect.', 'iqc-quote-calculator' ); ?></li>
			</ol>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="iqcquote_connect">
				<?php wp_nonce_field( 'iqcquote_connect' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="iqcquote_api_key"><?php esc_html_e( 'API key', 'iqc-quote-calculator' ); ?></label></th>
						<td>
							<input type="password" name="iqcquote_api_key" id="iqcquote_api_key" class="regular-text code" value="" autocomplete="off" spellcheck="false" required>
							<p class="description"><?php esc_html_e( 'The key is checked with InstantQuoteCalculator.com before it is saved. It is stored on this site and never shown to visitors.', 'iqc-quote-calculator' ); ?></p>
						</td>
					</tr>
				</table>
				<p class="submit">
					<button type="submit" class="button button-primary"><?php esc_html_e( 'Connect', 'iqc-quote-calculator' ); ?></button>
				</p>
			</form>
			<?php
		}
		?>
	</div>
	<?php
}

/*
 * Dashboard widget.
 */

/**
 * Add the widget for administrators of a connected site.
 *
 * An unconnected site gets no widget, so the dashboard never carries a
 * prompt to sign up.
 */
function iqcquote_dashboard_setup() {
	if ( ! current_user_can( 'manage_options' ) || ! iqcquote_is_connected() ) {
		return;
	}

	wp_add_dashboard_widget( 'iqcquote_dashboard_leads', __( 'Latest quote requests', 'iqc-quote-calculator' ), 'iqcquote_dashboard_widget' );
}

/**
 * The five newest quote requests.
 */
function iqcquote_dashboard_widget() {
	$result = iqcquote_get_latest_leads();

	if ( is_wp_error( $result ) ) {
		echo '<p>' . esc_html( $result->get_error_message() ) . '</p>';

		if ( 'iqcquote_key_refused' === $result->get_error_code() ) {
			echo '<p><a href="' . esc_url( iqcquote_admin_url( 'iqcquote-settings' ) ) . '">' . esc_html__( 'Open the settings', 'iqc-quote-calculator' ) . '</a></p>';
		}

		return;
	}

	if ( ! $result['leads'] ) {
		echo '<p>' . esc_html__( 'No quote requests yet. They appear here when visitors ask for a quote through one of your calculators.', 'iqc-quote-calculator' ) . '</p>';

		return;
	}

	echo '<ul class="iqcquote-latest">';

	foreach ( $result['leads'] as $lead ) {
		$name = '' !== $lead['name'] ? $lead['name'] : __( '(no name)', 'iqc-quote-calculator' );

		echo '<li>';
		echo '<span class="iqcquote-latest-main">';
		echo '' !== $lead['url'] ? wp_kses_post( iqcquote_external_link( $lead['url'], $name ) ) : esc_html( $name );
		echo '<span class="iqcquote-latest-total">' . esc_html( $lead['total_text'] ) . '</span>';
		echo '</span>';
		echo '<span class="iqcquote-latest-meta">' . esc_html( implode( ' · ', array_filter( array( $lead['calculator'], iqcquote_format_date( $lead['created_at'] ), iqcquote_lead_status_label( $lead['status'] ) ) ) ) ) . '</span>';
		echo '</li>';
	}

	echo '</ul>';
	echo '<p class="iqcquote-latest-all"><a href="' . esc_url( iqcquote_admin_url( 'iqcquote-leads' ) ) . '">' . esc_html__( 'View all quote requests', 'iqc-quote-calculator' ) . '</a></p>';
}
