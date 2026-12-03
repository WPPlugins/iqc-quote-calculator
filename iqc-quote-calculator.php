<?php
/**
 * Plugin Name:       IQC Quote Calculator
 * Description:       Add your InstantQuoteCalculator.com pricing and quote calculators to any page with a block or shortcode, and see incoming quote requests in your dashboard.
 * Version:           1.0.0
 * Requires at least: 6.3
 * Requires PHP:      7.4
 * Author:            InstantQuoteCalculator.com
 * Author URI:        https://instantquotecalculator.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       iqc-quote-calculator
 *
 * IQC Quote Calculator is free software: you can redistribute it and/or
 * modify it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 2 of the License, or (at your
 * option) any later version.
 *
 * It is distributed in the hope that it will be useful, but WITHOUT ANY
 * WARRANTY; without even the implied warranty of MERCHANTABILITY or FITNESS
 * FOR A PARTICULAR PURPOSE. See the GNU General Public License for more
 * details: https://www.gnu.org/licenses/gpl-2.0.html
 *
 * @package InstantQuoteCalculator
 */

defined( 'ABSPATH' ) || exit;

define( 'IQCQUOTE_VERSION', '1.0.0' );
define( 'IQCQUOTE_FILE', __FILE__ );
define( 'IQCQUOTE_DIR', plugin_dir_path( __FILE__ ) );

// Overridable in wp-config.php so the plugin can be pointed at a staging copy of the service.
if ( ! defined( 'IQCQUOTE_SERVICE_URL' ) ) {
	define( 'IQCQUOTE_SERVICE_URL', 'https://instantquotecalculator.com' );
}

require_once IQCQUOTE_DIR . 'includes/api.php';
require_once IQCQUOTE_DIR . 'includes/embed.php';

if ( is_admin() ) {
	require_once IQCQUOTE_DIR . 'includes/admin.php';
}
