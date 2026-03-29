<?php
/**
 * Plugin Name: Slot Data API
 * Plugin URI: https://slot.report/api/
 * Description: Display online slot game data (RTP, volatility, max win, features) from the free slot.report API. Use shortcodes or the Gutenberg block.
 * Version: 1.0.0
 * Author: slot.report
 * Author URI: https://slot.report/
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: slot-data-api
 * Requires at least: 5.8
 * Requires PHP: 7.4
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'SLOT_DATA_API_VERSION', '1.0.0' );
define( 'SLOT_DATA_API_BASE', 'https://slot.report/api/v1' );
define( 'SLOT_DATA_API_CACHE_TTL', 6 * HOUR_IN_SECONDS );

/**
 * Fetch data from the slot.report API with caching.
 */
function slot_data_api_fetch( $endpoint ) {
	$cache_key = 'slot_data_' . md5( $endpoint );
	$cached    = get_transient( $cache_key );

	if ( false !== $cached ) {
		return $cached;
	}

	$url      = SLOT_DATA_API_BASE . $endpoint;
	$response = wp_remote_get( $url, array( 'timeout' => 15 ) );

	if ( is_wp_error( $response ) ) {
		return null;
	}

	$code = wp_remote_retrieve_response_code( $response );
	if ( 200 !== $code ) {
		return null;
	}

	$body = wp_remote_retrieve_body( $response );
	$data = json_decode( $body, true );

	if ( json_last_error() !== JSON_ERROR_NONE ) {
		return null;
	}

	set_transient( $cache_key, $data, SLOT_DATA_API_CACHE_TTL );

	return $data;
}

/**
 * Shortcode: [slot_card slug="gates-of-olympus"]
 * Displays a single slot card with key data.
 */
function slot_data_api_card_shortcode( $atts ) {
	$atts = shortcode_atts( array(
		'slug' => '',
	), $atts, 'slot_card' );

	if ( empty( $atts['slug'] ) ) {
		return '<p class="slot-data-error">Please provide a slot slug. Example: [slot_card slug="gates-of-olympus"]</p>';
	}

	$slug = sanitize_title( $atts['slug'] );
	$data = slot_data_api_fetch( '/slots/' . $slug . '.json' );

	if ( ! $data || ! isset( $data['name'] ) ) {
		return '<p class="slot-data-error">Slot not found: ' . esc_html( $slug ) . '</p>';
	}

	slot_data_api_enqueue_styles();

	$rtp        = isset( $data['rtp'] ) ? esc_html( $data['rtp'] ) . '%' : '—';
	$volatility = isset( $data['volatility'] ) ? esc_html( ucfirst( str_replace( '-', ' ', $data['volatility'] ) ) ) : '—';
	$max_win    = isset( $data['max_win'] ) ? esc_html( number_format_i18n( $data['max_win'] ) ) . 'x' : '—';
	$provider   = isset( $data['provider'] ) ? esc_html( $data['provider'] ) : '—';
	$features   = isset( $data['features'] ) && is_array( $data['features'] ) ? $data['features'] : array();
	$mechanic   = isset( $data['mechanic'] ) ? esc_html( ucfirst( str_replace( '-', ' ', $data['mechanic'] ) ) ) : '';
	$theme      = isset( $data['theme'] ) ? esc_html( ucfirst( str_replace( '-', ' ', $data['theme'] ) ) ) : '';

	$html  = '<div class="slot-data-card">';
	$html .= '<div class="slot-data-card__header">';
	$html .= '<h3 class="slot-data-card__name">' . esc_html( $data['name'] ) . '</h3>';
	$html .= '<span class="slot-data-card__provider">' . $provider . '</span>';
	$html .= '</div>';
	$html .= '<div class="slot-data-card__stats">';
	$html .= '<div class="slot-data-card__stat"><span class="slot-data-card__label">RTP</span><span class="slot-data-card__value">' . $rtp . '</span></div>';
	$html .= '<div class="slot-data-card__stat"><span class="slot-data-card__label">Volatility</span><span class="slot-data-card__value">' . $volatility . '</span></div>';
	$html .= '<div class="slot-data-card__stat"><span class="slot-data-card__label">Max Win</span><span class="slot-data-card__value">' . $max_win . '</span></div>';
	$html .= '</div>';

	if ( ! empty( $features ) ) {
		$html .= '<div class="slot-data-card__features">';
		foreach ( array_slice( $features, 0, 6 ) as $feature ) {
			$html .= '<span class="slot-data-card__tag">' . esc_html( ucfirst( str_replace( '-', ' ', $feature ) ) ) . '</span>';
		}
		$html .= '</div>';
	}

	if ( $mechanic || $theme ) {
		$html .= '<div class="slot-data-card__meta">';
		if ( $mechanic ) {
			$html .= '<span>' . $mechanic . '</span>';
		}
		if ( $theme ) {
			$html .= '<span>' . $theme . '</span>';
		}
		$html .= '</div>';
	}

	$html .= '<div class="slot-data-card__footer">Data by <a href="https://slot.report/" target="_blank" rel="noopener">slot.report</a></div>';
	$html .= '</div>';

	return $html;
}
add_shortcode( 'slot_card', 'slot_data_api_card_shortcode' );

/**
 * Shortcode: [slot_table provider="hacksaw-gaming" limit="10" sort="max_win"]
 * Displays a table of slots.
 */
function slot_data_api_table_shortcode( $atts ) {
	$atts = shortcode_atts( array(
		'provider'   => '',
		'limit'      => 10,
		'sort'       => 'name',
		'order'      => 'desc',
		'volatility' => '',
		'min_rtp'    => '',
	), $atts, 'slot_table' );

	$limit = absint( $atts['limit'] );
	if ( $limit < 1 || $limit > 50 ) {
		$limit = 10;
	}

	if ( ! empty( $atts['provider'] ) ) {
		$provider_slug = sanitize_title( $atts['provider'] );
		$data = slot_data_api_fetch( '/providers/' . $provider_slug . '.json' );
	} else {
		$data = slot_data_api_fetch( '/slots.json' );
	}

	if ( ! $data || ! isset( $data['results'] ) ) {
		return '<p class="slot-data-error">Could not load slot data.</p>';
	}

	$slots = $data['results'];

	// Filter by volatility.
	if ( ! empty( $atts['volatility'] ) ) {
		$vol = sanitize_text_field( $atts['volatility'] );
		$slots = array_filter( $slots, function( $s ) use ( $vol ) {
			return isset( $s['volatility'] ) && $s['volatility'] === $vol;
		} );
	}

	// Filter by min RTP.
	if ( ! empty( $atts['min_rtp'] ) ) {
		$min_rtp = floatval( $atts['min_rtp'] );
		$slots = array_filter( $slots, function( $s ) use ( $min_rtp ) {
			return isset( $s['rtp'] ) && $s['rtp'] >= $min_rtp;
		} );
	}

	// Sort.
	$sort_field = sanitize_key( $atts['sort'] );
	$order_desc = ( 'desc' === strtolower( $atts['order'] ) );
	usort( $slots, function( $a, $b ) use ( $sort_field, $order_desc ) {
		$va = isset( $a[ $sort_field ] ) ? $a[ $sort_field ] : 0;
		$vb = isset( $b[ $sort_field ] ) ? $b[ $sort_field ] : 0;
		if ( $va == $vb ) return 0;
		$cmp = ( $va < $vb ) ? -1 : 1;
		return $order_desc ? -$cmp : $cmp;
	} );

	$slots = array_slice( $slots, 0, $limit );

	if ( empty( $slots ) ) {
		return '<p class="slot-data-error">No slots found matching your criteria.</p>';
	}

	slot_data_api_enqueue_styles();

	$html  = '<div class="slot-data-table-wrap">';
	$html .= '<table class="slot-data-table">';
	$html .= '<thead><tr>';
	$html .= '<th>Slot</th><th>Provider</th><th>RTP</th><th>Volatility</th><th>Max Win</th>';
	$html .= '</tr></thead><tbody>';

	foreach ( $slots as $s ) {
		$name       = esc_html( $s['name'] ?? '—' );
		$provider   = esc_html( $s['provider'] ?? '—' );
		$rtp        = isset( $s['rtp'] ) ? esc_html( $s['rtp'] ) . '%' : '—';
		$volatility = isset( $s['volatility'] ) ? esc_html( ucfirst( str_replace( '-', ' ', $s['volatility'] ) ) ) : '—';
		$max_win    = isset( $s['max_win'] ) ? esc_html( number_format_i18n( $s['max_win'] ) ) . 'x' : '—';

		$html .= '<tr>';
		$html .= '<td>' . $name . '</td>';
		$html .= '<td>' . $provider . '</td>';
		$html .= '<td>' . $rtp . '</td>';
		$html .= '<td>' . $volatility . '</td>';
		$html .= '<td>' . $max_win . '</td>';
		$html .= '</tr>';
	}

	$html .= '</tbody></table>';
	$html .= '<p class="slot-data-table__footer">Data by <a href="https://slot.report/" target="_blank" rel="noopener">slot.report</a> — ' . esc_html( count( $slots ) ) . ' slots shown</p>';
	$html .= '</div>';

	return $html;
}
add_shortcode( 'slot_table', 'slot_data_api_table_shortcode' );

/**
 * Shortcode: [slot_rtp slug="gates-of-olympus"]
 * Inline RTP value.
 */
function slot_data_api_rtp_shortcode( $atts ) {
	$atts = shortcode_atts( array( 'slug' => '' ), $atts, 'slot_rtp' );

	if ( empty( $atts['slug'] ) ) {
		return '—';
	}

	$slug = sanitize_title( $atts['slug'] );
	$data = slot_data_api_fetch( '/slots/' . $slug . '.json' );

	if ( ! $data || ! isset( $data['rtp'] ) ) {
		return '—';
	}

	return esc_html( $data['rtp'] ) . '%';
}
add_shortcode( 'slot_rtp', 'slot_data_api_rtp_shortcode' );

/**
 * Shortcode: [slot_count] or [slot_count provider="hacksaw-gaming"]
 * Returns total slot count.
 */
function slot_data_api_count_shortcode( $atts ) {
	$atts = shortcode_atts( array( 'provider' => '' ), $atts, 'slot_count' );

	if ( ! empty( $atts['provider'] ) ) {
		$data = slot_data_api_fetch( '/providers/' . sanitize_title( $atts['provider'] ) . '.json' );
	} else {
		$data = slot_data_api_fetch( '/status.json' );
	}

	if ( ! $data ) {
		return '—';
	}

	if ( isset( $data['total_slots'] ) ) {
		return esc_html( number_format_i18n( $data['total_slots'] ) );
	}
	if ( isset( $data['count'] ) ) {
		return esc_html( number_format_i18n( $data['count'] ) );
	}

	return '—';
}
add_shortcode( 'slot_count', 'slot_data_api_count_shortcode' );

/**
 * Enqueue plugin styles.
 */
function slot_data_api_enqueue_styles() {
	if ( wp_style_is( 'slot-data-api', 'enqueued' ) ) {
		return;
	}
	wp_enqueue_style(
		'slot-data-api',
		plugin_dir_url( __FILE__ ) . 'assets/style.css',
		array(),
		SLOT_DATA_API_VERSION
	);
}

/**
 * Register Gutenberg block.
 */
function slot_data_api_register_block() {
	if ( ! function_exists( 'register_block_type' ) ) {
		return;
	}

	wp_register_script(
		'slot-data-api-block',
		plugin_dir_url( __FILE__ ) . 'assets/block.js',
		array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-server-side-render' ),
		SLOT_DATA_API_VERSION,
		true
	);

	register_block_type( 'slot-data-api/slot-card', array(
		'editor_script'   => 'slot-data-api-block',
		'render_callback' => 'slot_data_api_card_shortcode',
		'attributes'      => array(
			'slug' => array(
				'type'    => 'string',
				'default' => '',
			),
		),
	) );
}
add_action( 'init', 'slot_data_api_register_block' );
