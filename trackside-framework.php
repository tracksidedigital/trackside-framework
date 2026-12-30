<?php
/**
 * Plugin Name: Trackside Framework
 * Description: Trackside's CSS framework. Replaces Automatic.css and Frames. Set each site's colours, type and spacing under Settings > Trackside Framework.
 * Version: 0.3.0
 * Update URI: https://github.com/tracksidedigital/trackside-framework
 * Requires at least: 6.4
 * Requires PHP: 7.4
 * Author: Trackside Digital
 * License: GPL-2.0-or-later
 */

defined( 'ABSPATH' ) || exit;

// Updates: WordPress offers a new version when update.json on GitHub lists one. No token needed.
require_once __DIR__ . '/vendor/plugin-update-checker/load-v6p0.php';
\YahnisElsts\PluginUpdateChecker\v6p0\PucFactory::buildUpdateChecker(
	'https://raw.githubusercontent.com/tracksidedigital/trackside-framework/main/update.json',
	__FILE__,
	'trackside-framework'
);

// The 0.1 must-use version is still on this site: leave it in charge and say so.
if ( function_exists( 'tf_enqueue_framework' ) ) {
	add_action( 'admin_notices', function () {
		if ( current_user_can( 'manage_options' ) ) {
			echo '<div class="notice notice-warning"><p><strong>Trackside Framework is paused.</strong> The older version in <code>wp-content/mu-plugins</code> is still loading. Remove <code>trackside-framework.php</code> from that folder to switch over.</p></div>';
		}
	} );
	return;
}

final class Trackside_Framework {

	const VERSION = '0.3.0';
	const OPTION  = 'trackside_framework';
	const PAGE    = 'trackside-framework';

	const ROLES  = array( 'base', 'primary', 'secondary', 'tertiary', 'accent', 'neutral' );
	const STATUS = array( 'success', 'warning', 'danger', 'info' );

	/** Number settings: key => [ label, default, min, max, step ]. Sizes are typed in px and written in rem. */
	const NUMBERS = array(
		'content_width'     => array( 'Content width (px)', 1366, 600, 2400, 1 ),
		'gutter_min'        => array( 'Side padding, mobile (px)', 20, 0, 100, 1 ),
		'gutter_max'        => array( 'Side padding, desktop (px)', 60, 0, 200, 1 ),
		'space_min'         => array( 'Base spacing, mobile (px)', 24, 4, 80, 1 ),
		'space_max'         => array( 'Base spacing, desktop (px)', 30, 4, 100, 1 ),
		'section_min'       => array( 'Section spacing multiplier, mobile', 2, 0.5, 8, 0.05 ),
		'section_max'       => array( 'Section spacing multiplier, desktop', 3, 0.5, 8, 0.05 ),
		'text_min'          => array( 'Body text, mobile (px)', 16, 12, 30, 0.5 ),
		'text_max'          => array( 'Body text, desktop (px)', 18, 12, 36, 0.5 ),
		'heading_min'       => array( 'H4 size, mobile (px)', 18, 12, 48, 0.5 ),
		'heading_max'       => array( 'H4 size, desktop (px)', 20, 12, 60, 0.5 ),
		'heading_ratio_min' => array( 'Heading scale, mobile', 1.2, 1, 2, 0.001 ),
		'heading_ratio_max' => array( 'Heading scale, desktop', 1.333, 1, 2, 0.001 ),
		'heading_weight'    => array( 'Heading weight', 700, 100, 1000, 10 ),
		'heading_width'     => array( 'Heading width (%, variable fonts only)', 100, 50, 200, 1 ),
		'radius'            => array( 'Corner radius (px)', 5, 0, 100, 1 ),
		'border_width'      => array( 'Border width (px)', 1, 0, 20, 0.5 ),
		'btn_radius'        => array( 'Button radius (px)', 5, 0, 100, 1 ),
		'btn_border'        => array( 'Button border (px)', 1.5, 0, 20, 0.5 ),
		'btn_weight'        => array( 'Button weight', 600, 100, 1000, 10 ),
	);

	private static $cache = null;

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_tf_save', array( __CLASS__, 'save' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notices' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), function ( $links ) {
			array_unshift( $links, '<a href="' . esc_url( self::url() ) . '">Settings</a>' );
			return $links;
		} );

		// Never run alongside ACSS: two frameworks would fight over the same names.
		if ( self::acss_active() ) {
			return;
		}
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ), 5 );
		foreach ( array( 'option_', 'default_option_' ) as $hook ) {
			add_filter( $hook . 'bricks_global_classes', array( __CLASS__, 'bricks_classes' ) );
			add_filter( $hook . 'bricks_color_palette', array( __CLASS__, 'bricks_palette' ) );
		}
	}

	public static function acss_active() {
		$plugins = (array) get_option( 'active_plugins', array() );
		if ( is_multisite() ) {
			$plugins = array_merge( $plugins, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		}
		foreach ( $plugins as $plugin ) {
			if ( preg_match( '/automatic-?css/i', (string) $plugin ) ) {
				return true;
			}
		}
		return false;
	}

	/* ---------------------------------------------------------------- Settings */

	public static function defaults() {
		$d = array(
			'colours'      => array(
				'base' => '#222222', 'primary' => '', 'secondary' => '#555555', 'tertiary' => '', 'accent' => '', 'neutral' => '#000000',
				'success' => '#1b7a43', 'warning' => '#9a5b00', 'danger' => '#c62a3b', 'info' => '#1f5fbf',
			),
			'extra'        => array(),
			'page_bg'      => '#ffffff',
			'text_colour'  => '#000000',
			'head_colour'  => '',
			'text_font'    => 'system-ui, sans-serif',
			'head_font'    => '',
			'text_file'    => '',
			'head_file'    => '',
			'compat'       => 0,
			'pins'         => '',
		);
		foreach ( self::NUMBERS as $key => $n ) {
			$d[ $key ] = $n[1];
		}
		return $d;
	}

	public static function get() {
		if ( null === self::$cache ) {
			self::$cache = self::clean( get_option( self::OPTION, array() ) );
		}
		return self::$cache;
	}

	private static function hex( $value ) {
		$value = strtolower( trim( (string) $value ) );
		if ( '' !== $value && '#' !== $value[0] ) {
			$value = '#' . $value;
		}
		$value = (string) sanitize_hex_color( $value );
		return 4 === strlen( $value ) ? '#' . $value[1] . $value[1] . $value[2] . $value[2] . $value[3] . $value[3] : $value;
	}

	/** Everything that reaches the page goes through here: saved, imported and stored values alike. */
	public static function clean( $in ) {
		$in  = is_array( $in ) ? $in : array();
		$d   = self::defaults();
		$out = $d;

		foreach ( $d['colours'] as $name => $default ) {
			if ( isset( $in['colours'][ $name ] ) && is_scalar( $in['colours'][ $name ] ) ) {
				$hex = self::hex( $in['colours'][ $name ] );
				// Primary, tertiary and accent may be blank: they borrow another colour.
				$out['colours'][ $name ] = ( '' === $hex && '' !== $default ) ? $default : $hex;
			}
		}

		$taken = array_merge( self::ROLES, self::STATUS, array( 'white', 'black', 'dark', 'light', 'outline', 's', 'l', 'xs', 'm', 'xl', 'xxl', 'ultra-dark', 'ultra-light' ) );
		foreach ( isset( $in['extra'] ) && is_array( $in['extra'] ) ? $in['extra'] : array() as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$name = sanitize_title( is_scalar( $row['name'] ?? '' ) ? (string) $row['name'] : '' );
			$hex  = self::hex( is_scalar( $row['hex'] ?? '' ) ? $row['hex'] : '' );
			if ( ! preg_match( '/^[a-z][a-z0-9-]{0,30}$/', $name ) || '' === $hex || in_array( $name, $taken, true )
				|| preg_match( '/^(tf|text|space|section|grid|width|btn|card|bg|body|border|heading|content|container|radius|link|focus|h[1-6])(-|$)/', $name ) ) {
				continue;
			}
			$taken[]        = $name;
			$out['extra'][] = array( 'name' => $name, 'hex' => $hex );
		}

		$known = array_merge( array( 'white', 'black' ), self::ROLES, self::STATUS, array_column( $out['extra'], 'name' ) );
		foreach ( array( 'page_bg', 'text_colour', 'head_colour' ) as $key ) {
			if ( isset( $in[ $key ] ) && is_scalar( $in[ $key ] ) ) {
				$value       = strtolower( trim( (string) $in[ $key ] ) );
				$out[ $key ] = in_array( $value, $known, true ) ? $value : self::hex( $value );
				if ( '' === $out[ $key ] ) {
					$out[ $key ] = $d[ $key ];
				}
			}
		}

		foreach ( array( 'text_font', 'head_font' ) as $key ) {
			if ( isset( $in[ $key ] ) && is_scalar( $in[ $key ] ) ) {
				$out[ $key ] = trim( preg_replace( '/[^a-zA-Z0-9 ,\'"_-]/', '', (string) $in[ $key ] ) );
				if ( substr_count( $out[ $key ], '"' ) % 2 || substr_count( $out[ $key ], "'" ) % 2 ) {
					$out[ $key ] = str_replace( array( '"', "'" ), '', $out[ $key ] );
				}
			}
		}
		$out['text_font'] = $out['text_font'] ? $out['text_font'] : $d['text_font'];

		foreach ( array( 'text_file', 'head_file' ) as $key ) {
			$file        = isset( $in[ $key ] ) && is_scalar( $in[ $key ] ) ? (string) $in[ $key ] : '';
			$out[ $key ] = preg_match( '/^[a-zA-Z0-9_-]+\.woff2$/', $file ) ? $file : '';
		}

		foreach ( self::NUMBERS as $key => $n ) {
			if ( isset( $in[ $key ] ) && is_numeric( $in[ $key ] ) ) {
				$out[ $key ] = max( $n[2], min( $n[3], (float) $in[ $key ] ) );
			}
		}
		$out['compat'] = empty( $in['compat'] ) ? 0 : 1;

		// Exact shades: only "--name: #hex" gets through, one per line.
		if ( isset( $in['pins'] ) && is_scalar( $in['pins'] ) && preg_match_all( '/(--[a-z][a-z0-9-]*)\s*:\s*(#(?:[0-9a-f]{8}|[0-9a-f]{6}|[0-9a-f]{3,4}))\b/i', (string) $in['pins'], $m, PREG_SET_ORDER ) ) {
			$pins = array();
			foreach ( $m as $pin ) {
				$pins[ strtolower( $pin[1] ) ] = strtolower( $pin[1] . ': ' . $pin[2] );
			}
			$out['pins'] = implode( "\n", $pins );
		}
		return $out;
	}

	/* ------------------------------------------------------------------ Colour */

	/** Every colour on the site, name => hex, with blanks resolved. */
	public static function palette() {
		$s = self::get();
		$c = $s['colours'];
		$c['primary']  = $c['primary'] ? $c['primary'] : $c['base'];
		$c['tertiary'] = $c['tertiary'] ? $c['tertiary'] : $c['secondary'];
		$c['accent']   = $c['accent'] ? $c['accent'] : $c['primary'];
		foreach ( $s['extra'] as $row ) {
			$c[ $row['name'] ] = $row['hex'];
		}
		return $c;
	}

	private static function resolve( $value ) {
		$all = self::palette() + array( 'white' => '#ffffff', 'black' => '#000000' );
		return isset( $all[ $value ] ) ? $all[ $value ] : $value;
	}

	private static function luminance( $hex ) {
		$l = 0;
		foreach ( array( 0.2126, 0.7152, 0.0722 ) as $i => $weight ) {
			$v  = hexdec( substr( $hex, 1 + 2 * $i, 2 ) ) / 255;
			$l += $weight * ( $v <= 0.04045 ? $v / 12.92 : pow( ( $v + 0.055 ) / 1.055, 2.4 ) );
		}
		return $l;
	}

	public static function contrast( $a, $b ) {
		$a = self::luminance( $a );
		$b = self::luminance( $b );
		return ( max( $a, $b ) + 0.05 ) / ( min( $a, $b ) + 0.05 );
	}

	/** Readable text for a background: white if it passes, then the brand base, then whichever of black or white is stronger. */
	private static function text_on( $hex ) {
		if ( self::contrast( $hex, '#ffffff' ) >= 4.5 ) {
			return 'var(--white)';
		}
		if ( self::contrast( $hex, self::get()['colours']['base'] ) >= 4.5 ) {
			return 'var(--base)';
		}
		return 'var(--black)';
	}

	/* --------------------------------------------------------------------- CSS */

	private static function rem( $px ) {
		return self::num( $px / 16 ) . 'rem';
	}

	/** Locale-proof number. */
	private static function num( $n ) {
		$out = rtrim( rtrim( number_format( (float) $n, 5, '.', '' ), '0' ), '.' );
		return '' === $out ? '0' : $out;
	}

	private static function colour_value( $value ) {
		return '' !== $value && '#' === $value[0] ? $value : 'var(--' . $value . ')';
	}

	/** The uploaded fonts. */
	private static function faces() {
		$s     = self::get();
		$faces = '';
		foreach ( array( 'text', 'head' ) as $which ) {
			$family = trim( $s[ $which . '_font' ] );
			if ( $s[ $which . '_file' ] && $family ) {
				$first  = trim( explode( ',', $family )[0], " \"'" );
				$url    = self::font_dir( 'url' ) . $s[ $which . '_file' ];
				$faces .= '@font-face{font-family:"' . $first . '";src:url("' . esc_url_raw( $url ) . '") format("woff2");font-weight:100 1000;font-stretch:50% 200%;font-display:swap}';
			}
		}
		return $faces;
	}

	public static function css() {
		$s       = self::get();
		$page    = self::resolve( $s['page_bg'] );
		$vars    = array();
		$classes = '';

		foreach ( self::palette() as $name => $hex ) {
			$custom = ! in_array( $name, self::ROLES, true ) && ! in_array( $name, self::STATUS, true );
			$v      = "var(--$name)";
			$vars[ "--$name" ] = $hex;
			if ( $custom ) {
				$vars += array(
					"--$name-ultra-light" => "oklch(from $v calc(l + (1 - l) * 0.92) calc(c * 0.2) h)",
					"--$name-light"       => "oklch(from $v calc(l + (1 - l) * 0.75) calc(c * 0.4) h)",
					"--$name-semi-light"  => "oklch(from $v calc(l + (1 - l) * 0.45) calc(c * 0.7) h)",
					"--$name-medium"      => $v,
					"--$name-semi-dark"   => "oklch(from $v calc(l * 0.85) c h)",
					"--$name-dark"        => "oklch(from $v calc(l * 0.7) c h)",
					"--$name-ultra-dark"  => "oklch(from $v calc(l * 0.45) calc(c * 0.8) h)",
					"--$name-hover"       => "oklch(from $v min(calc(l + 0.06), 1) c h)",
				);
				foreach ( array( 10, 20, 40, 60, 80 ) as $t ) {
					$vars[ "--$name-trans-$t" ] = "color-mix(in oklch, $v $t%, transparent)";
				}
				$classes .= ".btn--$name{--btn-background:$v;--btn-background-hover:var(--$name-hover);--btn-text-color:var(--$name-text);--btn-text-color-hover:var(--$name-text);--btn-border-color:$v;--btn-border-color-hover:var(--$name-hover);--btn-outline-color:var(--$name-outline-text,$v)}"
					. ".bg--$name{background-color:$v;color:var(--$name-text);--heading-color:var(--$name-text)}"
					. ".text--$name{color:$v;--heading-color:$v}";
			}
			$text = self::text_on( $hex );
			$vars[ "--$name-text" ] = $text;
			// White text on a mid-tone gets harder to read if the hover goes lighter, so go darker.
			if ( ! $s['compat'] && 'neutral' !== $name && 'var(--white)' === $text && self::contrast( $hex, '#ffffff' ) < 6 ) {
				$vars[ "--$name-hover" ] = "oklch(from $v calc(l - 0.06) c h)";
			}
			// A pale colour can't be outline-button text on this page: use the text colour instead.
			if ( self::contrast( $hex, $page ) < 4.5 ) {
				$vars[ "--$name-outline-text" ] = 'currentColor';
			}
		}

		$vars['--body-bg-color'] = self::colour_value( $s['page_bg'] );
		$vars['--text-dark']     = self::colour_value( $s['text_colour'] );
		if ( $s['head_colour'] ) {
			$vars['--heading-color'] = self::colour_value( $s['head_colour'] );
		}
		$palette = self::palette();
		$vars['--focus-color'] = self::contrast( $palette['accent'], $page ) >= 3 ? 'var(--accent)' : 'currentColor';

		$vars['--text-font-family']    = $s['text_font'];
		$vars['--heading-font-family'] = $s['head_font'] ? $s['head_font'] : 'var(--text-font-family)';
		$vars['--heading-font-weight'] = self::num( $s['heading_weight'] );
		$vars['--heading-font-width']  = self::num( $s['heading_width'] ) . '%';

		$vars['--content-width'] = self::rem( $s['content_width'] );
		foreach ( array( 'gutter', 'space', 'text', 'heading' ) as $k ) {
			$vars[ "--tf-$k-min" ] = self::num( $s[ $k . '_min' ] / 16 );
			$vars[ "--tf-$k-max" ] = self::num( $s[ $k . '_max' ] / 16 );
		}
		$vars['--tf-section-mult-min']  = self::num( $s['section_min'] );
		$vars['--tf-section-mult-max']  = self::num( $s['section_max'] );
		$vars['--tf-heading-ratio-min'] = self::num( $s['heading_ratio_min'] );
		$vars['--tf-heading-ratio-max'] = self::num( $s['heading_ratio_max'] );
		$vars['--radius']           = self::rem( $s['radius'] );
		$vars['--border-width']     = self::rem( $s['border_width'] );
		$vars['--btn-radius']       = self::rem( $s['btn_radius'] );
		$vars['--btn-border-width'] = self::rem( $s['btn_border'] );
		$vars['--btn-font-weight']  = self::num( $s['btn_weight'] );

		foreach ( array_filter( explode( "\n", $s['pins'] ) ) as $pin ) {
			list( $name, $value ) = explode( ': ', $pin );
			$vars[ $name ]        = $value;
		}

		$css = self::faces() . '@layer tf.site{:root{';
		foreach ( $vars as $name => $value ) {
			$css .= $name . ':' . $value . ';';
		}
		$css .= '}:where(h1,h2,h3,h4,h5,h6){font-stretch:var(--heading-font-width)}}';
		return $css . ( $classes ? '@layer tf.patterns{' . $classes . '}' : '' );
	}

	public static function enqueue() {
		$s     = self::get();
		$files = array(
			'adapter-bricks' => defined( 'BRICKS_VERSION' ), // Must be first: it sets the layer order.
			'core'           => true,
			'compat-acss'    => (bool) $s['compat'],
			'adapter-wsform' => defined( 'WS_FORM_VERSION' ),
		);
		$prev = array();
		foreach ( $files as $file => $load ) {
			if ( $load ) {
				wp_enqueue_style( 'tf-' . $file, plugins_url( 'css/' . $file . '.css', __FILE__ ), $prev, self::VERSION );
				$prev = array( 'tf-' . $file );
			}
		}
		wp_add_inline_style( 'tf-core', self::css() );

		// Optional hand-written CSS for one site. Lives outside the plugin, so updates never touch it.
		$own = WP_CONTENT_DIR . '/trackside-framework/site.css';
		if ( is_readable( $own ) ) {
			wp_enqueue_style( 'tf-site', content_url( 'trackside-framework/site.css' ), $prev, (string) filemtime( $own ) );
		}
	}

	/* ------------------------------------------------------------------ Bricks */

	/**
	 * Offer the framework's classes and colours in the Bricks builder. IDs keep
	 * ACSS's "acss_import_" prefix, because elements built under ACSS store the
	 * ID, not the name. Added as Bricks reads its options, not written by us.
	 */
	public static function bricks_classes( $classes ) {
		$classes  = is_array( $classes ) ? $classes : array();
		$existing = array_flip( array_filter( array_column( $classes, 'id' ), 'is_string' ) );
		$names    = array( 'btn--outline', 'btn--s', 'btn--l', 'bg--dark', 'bg--ultra-dark', 'bg--light', 'bg--ultra-light', 'list--none', 'breakout--full', 'form--light', 'form--dark', 'visually-hidden', 'clickable-parent', 'grid-auto', 'flow', 'card' );
		foreach ( array_keys( self::palette() ) as $colour ) {
			array_push( $names, "btn--$colour", "bg--$colour", "text--$colour" );
		}
		foreach ( $names as $name ) {
			if ( ! isset( $existing[ 'acss_import_' . $name ] ) ) {
				$classes[] = array( 'id' => 'acss_import_' . $name, 'name' => $name, 'settings' => array(), 'category' => 'trackside-framework' );
			}
		}
		return $classes;
	}

	public static function bricks_palette( $palettes ) {
		$palettes = array_values( array_filter( is_array( $palettes ) ? $palettes : array(), function ( $p ) {
			return ! is_array( $p ) || 'tf_palette' !== ( $p['id'] ?? '' );
		} ) );
		$colours = array();
		foreach ( array_merge( array( 'white', 'black' ), array_keys( self::palette() ) ) as $name ) {
			$colours[] = array( 'id' => 'tf_' . $name, 'raw' => "var(--$name)" );
			if ( 'white' !== $name && 'black' !== $name ) {
				foreach ( array( 'ultra-light', 'light', 'semi-light', 'semi-dark', 'dark', 'ultra-dark' ) as $shade ) {
					$colours[] = array( 'id' => "tf_$name-$shade", 'raw' => "var(--$name-$shade)" );
				}
			}
		}
		array_unshift( $palettes, array( 'id' => 'tf_palette', 'name' => 'Trackside Framework', 'colors' => $colours ) );
		return $palettes;
	}

	/* ------------------------------------------------------------------- Admin */

	private static function url() {
		return admin_url( 'options-general.php?page=' . self::PAGE );
	}

	private static function font_dir( $which ) {
		$up = wp_get_upload_dir();
		return ( 'url' === $which ? set_url_scheme( $up['baseurl'] ) : $up['basedir'] ) . '/trackside-framework/';
	}

	public static function menu() {
		add_options_page( 'Trackside Framework', 'Trackside Framework', 'manage_options', self::PAGE, array( __CLASS__, 'page' ) );
	}

	public static function notices() {
		if ( current_user_can( 'manage_options' ) && self::acss_active() ) {
			echo '<div class="notice notice-warning"><p><strong>Trackside Framework is waiting.</strong> It stays off until Automatic.css is deactivated, so the two never clash. You can set it up now.</p></div>';
		}
	}

	/** Store an uploaded woff2. Returns the file name, or '' if it isn't one. */
	private static function store_font( $field ) {
		// phpcs:ignore WordPress.Security.NonceVerification -- checked in save().
		$f = isset( $_FILES[ $field ] ) ? $_FILES[ $field ] : null;
		if ( ! $f || ! is_string( $f['tmp_name'] ) || UPLOAD_ERR_OK !== $f['error'] || ! is_uploaded_file( $f['tmp_name'] ) || $f['size'] > 2 * MB_IN_BYTES ) {
			return '';
		}
		if ( 'wOF2' !== file_get_contents( $f['tmp_name'], false, null, 0, 4 ) ) {
			return '';
		}
		$dir  = self::font_dir( 'path' );
		$stem = sanitize_title( pathinfo( $f['name'], PATHINFO_FILENAME ) );
		$name = ( $stem ? substr( preg_replace( '/[^a-z0-9_-]/', '', $stem ), 0, 60 ) : 'font' ) . '-' . substr( md5_file( $f['tmp_name'] ), 0, 8 ) . '.woff2';
		if ( ! wp_mkdir_p( $dir ) || ! move_uploaded_file( $f['tmp_name'], $dir . $name ) ) {
			return '';
		}
		chmod( $dir . $name, 0644 );
		return $name;
	}

	public static function save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'You can\'t change these settings.' );
		}
		check_admin_referer( 'tf_save' );
		$old    = self::get();
		$result = 'saved';

		if ( isset( $_POST['tf_import'] ) ) {
			$in = json_decode( trim( wp_unslash( (string) ( $_POST['tf_code'] ?? '' ) ) ), true );
			if ( ! is_array( $in ) || ! isset( $in['colours'] ) ) {
				wp_safe_redirect( add_query_arg( 'tf', 'badcode', self::url() ) );
				exit;
			}
			// Font files belong to this site, so keep the ones already here.
			$in['text_file'] = $old['text_file'];
			$in['head_file'] = $old['head_file'];
		} else {
			$in = isset( $_POST['tf'] ) && is_array( $_POST['tf'] ) ? wp_unslash( $_POST['tf'] ) : array();
			foreach ( array( 'text_file', 'head_file' ) as $key ) {
				$in[ $key ] = empty( $_POST[ $key . '_remove' ] ) ? $old[ $key ] : '';
				if ( ! empty( $_FILES[ $key ]['name'] ) ) {
					$stored = self::store_font( $key );
					if ( $stored ) {
						$in[ $key ] = $stored;
					} else {
						$result = 'badfont';
					}
				}
			}
		}
		update_option( self::OPTION, self::clean( $in ) );
		wp_safe_redirect( add_query_arg( 'tf', $result, self::url() ) );
		exit;
	}

	/** One colour tile: big swatch, its shades and the hex code. */
	private static function tile( $name, $value, $note = '' ) {
		$id = 'tf-c-' . $name;
		printf(
			'<div class="tf-colour" data-colour="%1$s"><div class="tf-swatch"><span aria-hidden="true">%2$s</span><input type="color" class="tf-pick" aria-label="Pick the %1$s colour"></div><div class="tf-shades" aria-hidden="true"><i></i><i></i><i></i><i></i><i></i><i></i></div><div class="tf-colour__in"><label for="%3$s">Hex code</label><input type="text" class="tf-hex" id="%3$s" name="tf[colours][%1$s]" value="%4$s" placeholder="%5$s" spellcheck="false" autocomplete="off"></div></div>',
			esc_attr( $name ), esc_html( ucfirst( $name ) ), esc_attr( $id ), esc_attr( $value ), esc_attr( $note )
		);
	}

	private static function extra_tile( $i, $name = '', $hex = '' ) {
		printf(
			'<div class="tf-colour tf-extra" data-colour=""><div class="tf-swatch"><input type="color" class="tf-pick" aria-label="Pick this colour"></div><div class="tf-shades" aria-hidden="true"><i></i><i></i><i></i><i></i><i></i><i></i></div><div class="tf-colour__in"><input type="text" class="tf-extra-name" name="tf[extra][%1$s][name]" value="%2$s" placeholder="Name, e.g. sky" aria-label="Colour name" autocomplete="off"><input type="text" class="tf-hex" name="tf[extra][%1$s][hex]" value="%3$s" placeholder="#000000" aria-label="Hex code" spellcheck="false" autocomplete="off"><button type="button" class="tf-remove">Remove</button></div></div>',
			esc_attr( $i ), esc_attr( $name ), esc_attr( $hex )
		);
	}

	private static function surface_row( $key, $label, $hint, $value ) {
		printf(
			'<div class="tf-row" data-surface="%1$s"><div><label class="tf-row__label" for="tf-%1$s">%2$s</label><p class="tf-hint">%3$s</p></div><div class="tf-pick-row"><span class="tf-dot"><input type="color" class="tf-pick" aria-label="Pick a colour for %2$s"></span><input type="text" class="tf-hex" id="tf-%1$s" name="tf[%1$s]" value="%4$s" spellcheck="false" autocomplete="off"></div></div>',
			esc_attr( $key ), esc_html( $label ), esc_html( $hint ), esc_attr( $value )
		);
	}

	/** A row of one or two number boxes. $fields: setting key => small label ('' when there is only one). */
	private static function number_row( $label, $hint, $fields, $unit = '' ) {
		$s = self::get();
		echo '<div class="tf-row"><div><span class="tf-row__label">' . esc_html( $label ) . '</span><p class="tf-hint">' . esc_html( $hint ) . '</p></div><div class="tf-pair">';
		foreach ( $fields as $key => $small ) {
			$n = self::NUMBERS[ $key ];
			printf(
				'<label class="tf-num"><span%1$s>%2$s</span><span class="tf-unit"><input type="number" name="tf[%3$s]" value="%4$s" min="%5$s" max="%6$s" step="any"><i aria-hidden="true">%7$s</i></span></label>',
				$small ? '' : ' class="screen-reader-text"', esc_html( $small ? $small : $label ), esc_attr( $key ), esc_attr( self::num( $s[ $key ] ) ), esc_attr( $n[2] ), esc_attr( $n[3] ), esc_html( $unit )
			);
		}
		echo '</div></div>';
	}

	/** The sample page in the preview: the real framework files, with made-up words. */
	private static function preview() {
		$link = '';
		foreach ( array( 'core', 'compat-acss' ) as $file ) {
			$link .= sprintf( '<link rel="stylesheet" href="%s"%s>', esc_url( plugins_url( 'css/' . $file . '.css', __FILE__ ) . '?ver=' . self::VERSION ), 'core' === $file ? '' : ' id="tf-compat"' );
		}
		return '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8">' . $link . '<style>' . self::faces() . ':where(h1,h2,h3,h4,h5,h6){font-stretch:var(--heading-font-width)}body{background:var(--body-bg-color);overflow:hidden}'
			. '.in{max-width:var(--content-width);margin-inline:auto;display:grid;gap:var(--content-gap)}.row{display:flex;flex-wrap:wrap;gap:var(--space-s)}section{padding:var(--section-space-m) var(--gutter)}.line{border:var(--border-width) solid var(--base)}</style><style id="tf-live"></style></head>'
			. '<body id="tf-sample"><section class="bg--base"><div class="in"><h1>Your main heading</h1><p>This is how a page looks with these settings.</p><div class="row"><span class="btn--accent">Main button</span><span class="btn--secondary">Second button</span></div></div></section>'
			. '<section><div class="in"><h2>Section heading</h2><p>Body text at its normal size. It should be easy to read on a phone and on a big screen.</p><div class="row"><span class="btn--primary">Primary</span><span class="btn--primary btn--outline">Outline</span></div>'
			. '<div class="grid-auto"><div class="card line"><h3>Card heading</h3><p>Text inside a card.</p></div><div class="card bg--secondary"><h3>Secondary</h3><p>Text on this colour.</p></div><div class="card bg--accent"><h3>Accent</h3><p>Text on this colour.</p></div></div></div></section>'
			. '<section class="bg--secondary"><div class="in"><h2>Another section</h2><p>Section spacing sits above and below this.</p></div></section></body></html>';
	}

	public static function assets( $hook ) {
		if ( 'settings_page_' . self::PAGE === $hook ) {
			wp_enqueue_style( 'tf-admin', plugins_url( 'admin/settings.css', __FILE__ ), array(), self::VERSION );
			wp_enqueue_script( 'tf-admin', plugins_url( 'admin/settings.js', __FILE__ ), array(), self::VERSION, true );
		}
	}

	public static function page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$s       = self::get();
		$message = array(
			'saved'   => array( 'success', 'Saved.' ),
			'badcode' => array( 'error', 'That settings code couldn\'t be read, so nothing was changed. Copy the whole code, including the first and last brackets.' ),
			'badfont' => array( 'error', 'Your other settings were saved, but the font wasn\'t. Upload a .woff2 file smaller than 2 MB.' ),
		);
		$code  = isset( $_GET['tf'] ) ? sanitize_key( $_GET['tf'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$notes = array( 'primary' => 'Same as base', 'tertiary' => 'Same as secondary', 'accent' => 'Same as primary' );
		$tabs  = array( 'colours' => 'Colours', 'text' => 'Fonts and text', 'layout' => 'Layout', 'buttons' => 'Buttons and corners', 'advanced' => 'Advanced', 'copy' => 'Copy settings' );
		$post  = admin_url( 'admin-post.php' );
		$off   = self::acss_active();
		$save  = wp_create_nonce( 'tf_save' );
		?>
		<div class="wrap tf">
			<div class="tf-bar">
				<h1>Trackside Framework</h1>
				<span class="tf-pill"><?php echo esc_html( self::VERSION ); ?></span>
				<span class="tf-pill <?php echo $off ? 'tf-pill--wait' : 'tf-pill--on'; ?>"><?php echo $off ? 'Waiting for ACSS to be switched off' : 'On'; ?></span>
				<div class="tf-bar__end">
					<span class="tf-dirty" role="status" hidden>Changes not saved</span>
					<button type="submit" form="tf-form" class="tf-save">Save settings</button>
				</div>
			</div>
			<hr class="wp-header-end">
			<?php if ( isset( $message[ $code ] ) ) : ?>
				<div class="notice notice-<?php echo esc_attr( $message[ $code ][0] ); ?> is-dismissible"><p><?php echo esc_html( $message[ $code ][1] ); ?></p></div>
			<?php endif; ?>

			<form id="tf-import" method="post" action="<?php echo esc_url( $post ); ?>">
				<input type="hidden" name="action" value="tf_save"><input type="hidden" name="_wpnonce" value="<?php echo esc_attr( $save ); ?>">
			</form>

			<div class="tf-body">
				<div class="tf-nav" role="tablist" aria-label="Settings" aria-orientation="vertical"><?php
				foreach ( $tabs as $id => $label ) {
					printf( '<button type="button" role="tab" id="tf-tab-%1$s" data-tab="%1$s" aria-controls="tf-panel-%1$s">%2$s</button>', esc_attr( $id ), esc_html( $label ) );
				}
				?></div>

				<form id="tf-form" method="post" enctype="multipart/form-data" action="<?php echo esc_url( $post ); ?>">
					<input type="hidden" name="action" value="tf_save"><input type="hidden" name="_wpnonce" value="<?php echo esc_attr( $save ); ?>">

					<div class="tf-panel" role="tabpanel" id="tf-panel-colours" aria-labelledby="tf-tab-colours">
						<h2>Colours</h2>
						<p class="tf-lede">Pick each colour once. Its lighter and darker shades, buttons, backgrounds and readable text are made for you.</p>
						<div class="tf-card"><h3>Brand colours</h3><p class="tf-hint">Leave primary, tertiary or accent empty to borrow another colour.</p>
							<div class="tf-colours"><?php
							foreach ( self::ROLES as $name ) {
								self::tile( $name, $s['colours'][ $name ], $notes[ $name ] ?? '' );
							}
							foreach ( $s['extra'] as $i => $row ) {
								self::extra_tile( $i, $row['name'], $row['hex'] );
							}
							?><button type="button" class="tf-add" id="tf-add">Add a colour</button></div></div>
						<div class="tf-card"><h3>Page colours</h3><p class="tf-hint">Use a hex code, or a colour name such as white, base or secondary.</p><?php
							self::surface_row( 'page_bg', 'Page background', 'Behind everything', $s['page_bg'] );
							self::surface_row( 'text_colour', 'Text', 'Normal body text', $s['text_colour'] );
							self::surface_row( 'head_colour', 'Headings', 'Empty uses the text colour', $s['head_colour'] );
						?></div>
						<div class="tf-card tf-messages"><h3>Message colours</h3><p class="tf-hint">For form messages and alerts. Most sites can leave these alone.</p>
							<div class="tf-colours"><?php
							foreach ( self::STATUS as $name ) {
								self::tile( $name, $s['colours'][ $name ] );
							}
							?></div></div>
					</div>

					<div class="tf-panel" role="tabpanel" id="tf-panel-text" aria-labelledby="tf-tab-text" hidden>
						<h2>Fonts and text</h2>
						<p class="tf-lede">Sizes grow smoothly from the phone size to the desktop size.</p>
						<?php foreach ( array( 'text' => array( 'Body font', 'For example: Archivo, sans-serif' ), 'head' => array( 'Heading font', 'Empty uses the body font' ) ) as $which => $label ) : ?>
						<div class="tf-card"><h3><label for="tf-<?php echo esc_attr( $which ); ?>-font"><?php echo esc_html( $label[0] ); ?></label></h3><p class="tf-hint"><?php echo esc_html( $label[1] ); ?></p>
							<div class="tf-font"><input type="text" id="tf-<?php echo esc_attr( $which ); ?>-font" name="tf[<?php echo esc_attr( $which ); ?>_font]" value="<?php echo esc_attr( $s[ $which . '_font' ] ); ?>" autocomplete="off">
							<div class="tf-file"><label>Font file (.woff2) <input type="file" name="<?php echo esc_attr( $which ); ?>_file" accept=".woff2"></label>
							<?php if ( $s[ $which . '_file' ] ) : ?><span>Using <code><?php echo esc_html( $s[ $which . '_file' ] ); ?></code></span> <label><input type="checkbox" name="<?php echo esc_attr( $which ); ?>_file_remove" value="1"> Remove it</label><?php endif; ?></div></div></div>
						<?php endforeach; ?>
						<div class="tf-card"><h3>Sizes</h3><?php
							self::number_row( 'Body text', 'Normal paragraphs', array( 'text_min' => 'Phone', 'text_max' => 'Desktop' ), 'px' );
							self::number_row( 'Heading 4', 'The other heading sizes are worked out from this one', array( 'heading_min' => 'Phone', 'heading_max' => 'Desktop' ), 'px' );
							self::number_row( 'Heading scale', 'How much bigger each heading is than the one below it', array( 'heading_ratio_min' => 'Phone', 'heading_ratio_max' => 'Desktop' ), '×' );
							self::number_row( 'Heading weight', '400 is normal, 700 is bold', array( 'heading_weight' => '' ) );
							self::number_row( 'Heading width', 'Only for variable fonts that support it', array( 'heading_width' => '' ), '%' );
						?></div>
					</div>

					<div class="tf-panel" role="tabpanel" id="tf-panel-layout" aria-labelledby="tf-tab-layout" hidden>
						<h2>Layout</h2>
						<p class="tf-lede">The width of the page and the space around everything on it.</p>
						<div class="tf-card"><h3>Page</h3><?php
							self::number_row( 'Content width', 'The widest the content gets', array( 'content_width' => '' ), 'px' );
							self::number_row( 'Side padding', 'The gap at the left and right edges', array( 'gutter_min' => 'Phone', 'gutter_max' => 'Desktop' ), 'px' );
						?></div>
						<div class="tf-card"><h3>Spacing</h3><?php
							self::number_row( 'Base spacing', 'Every other gap is worked out from this one', array( 'space_min' => 'Phone', 'space_max' => 'Desktop' ), 'px' );
							self::number_row( 'Section spacing', 'Space above and below each section, as a multiple of the base spacing', array( 'section_min' => 'Phone', 'section_max' => 'Desktop' ), '×' );
						?></div>
					</div>

					<div class="tf-panel" role="tabpanel" id="tf-panel-buttons" aria-labelledby="tf-tab-buttons" hidden>
						<h2>Buttons and corners</h2>
						<p class="tf-lede">How round, how thick and how bold.</p>
						<div class="tf-card"><h3>Buttons</h3><?php
							self::number_row( 'Button corners', '0 is square, 100 is a pill', array( 'btn_radius' => '' ), 'px' );
							self::number_row( 'Button border', 'Thickness of the outline', array( 'btn_border' => '' ), 'px' );
							self::number_row( 'Button text weight', '400 is normal, 700 is bold', array( 'btn_weight' => '' ) );
						?></div>
						<div class="tf-card"><h3>Cards and boxes</h3><?php
							self::number_row( 'Corners', 'Cards, images and boxes', array( 'radius' => '' ), 'px' );
							self::number_row( 'Borders', 'Thickness of lines and borders', array( 'border_width' => '' ), 'px' );
						?></div>
					</div>

					<div class="tf-panel" role="tabpanel" id="tf-panel-advanced" aria-labelledby="tf-tab-advanced" hidden>
						<h2>Advanced</h2>
						<p class="tf-lede">Only for sites that used to run on ACSS and Frames. Leave this alone on new sites.</p>
						<div class="tf-card"><label class="tf-check"><input type="checkbox" name="tf[compat]" value="1" <?php checked( $s['compat'] ); ?>><span>This site is moving off ACSS<span class="tf-hint" style="display:block">Keeps the ACSS and Frames styling for cards and buttons</span></span></label></div>
						<div class="tf-card"><h3><label for="tf-pins">Exact shades</label></h3><p class="tf-hint">One per line, to keep an old shade instead of the one made for you. For example: --base-dark: #008048</p>
							<textarea id="tf-pins" name="tf[pins]" rows="8" spellcheck="false"><?php echo esc_textarea( $s['pins'] ); ?></textarea></div>
					</div>

					<div class="tf-panel" role="tabpanel" id="tf-panel-copy" aria-labelledby="tf-tab-copy" hidden>
						<h2>Copy settings</h2>
						<p class="tf-lede">Move this site's saved settings to another site. Font files aren't included, so upload those again there.</p>
						<div class="tf-card"><h3><label for="tf-code">Settings code</label></h3><p class="tf-hint">Copy this code to the same box on the other site, or paste one here and press "Use this code".</p>
							<textarea id="tf-code" name="tf_code" form="tf-import" rows="9" spellcheck="false"><?php echo esc_textarea( wp_json_encode( array_diff_key( $s, array( 'text_file' => 1, 'head_file' => 1 ) ) ) ); ?></textarea>
							<button type="button" class="tf-second" id="tf-copy">Copy code</button> <button type="submit" class="tf-second" form="tf-import" name="tf_import" value="1">Use this code</button></div>
					</div>
				</form>

				<div class="tf-preview">
					<div class="tf-preview__top"><span>Preview</span><div class="tf-toggle"><button type="button" data-width="1366" aria-pressed="true">Desktop</button><button type="button" data-width="390" aria-pressed="false">Phone</button></div></div>
					<div class="tf-stage"><iframe title="Preview of these settings" tabindex="-1" srcdoc="<?php echo esc_attr( self::preview() ); ?>"></iframe></div>
				</div>
			</div>
			<template id="tf-extra-tile"><?php self::extra_tile( '__i__' ); ?></template>
			<script type="application/json" id="tf-data"><?php echo wp_json_encode( array( 'colours' => array_merge( self::ROLES, self::STATUS ) ), JSON_HEX_TAG ); ?></script>
		</div>
		<?php
	}
}

Trackside_Framework::init();
