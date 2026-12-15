<?php
/**
 * Labs Module: Slider Revolution (6 tools)
 *
 * Read and update Slider Revolution v6 & v7 sliders, slide text/shortcode layers,
 * background/layer images, and caches directly via MCP.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Open_MCP_Module_RevSlider {

	/** @var Open_MCP_Core */
	private $core;

	public function __construct( Open_MCP_Core $core ) {
		$this->core = $core;
	}

	public function register() {
		$this->core->register_module(
			'revslider',
			array(
				'name'        => 'Slider Revolution',
				'description' => 'List sliders, inspect v6/v7 slide layers & backgrounds, find-and-replace slide text/buttons, swap slide background images, and clear Slider Revolution cache.',
				'category'    => 'Page Builder',
				'instance'    => $this,
			)
		);

		$tools = array(
			array(
				'name'        => 'revslider_list_sliders',
				'description' => 'List all Slider Revolution sliders (ID, title, alias).',
				'read_only'   => true,
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => new stdClass(),
				),
				'callback'    => array( $this, 'list_sliders' ),
			),
			array(
				'name'        => 'revslider_get_slides',
				'description' => 'Get slides (params and layers) for a slider by slider_id or alias.',
				'read_only'   => true,
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array(
						'slider_id' => array( 'type' => 'integer' ),
						'alias'     => array( 'type' => 'string' ),
					),
				),
				'callback'    => array( $this, 'get_slides' ),
			),
			array(
				'name'        => 'revslider_replace_slide_text',
				'description' => 'Find and replace text/shortcodes across slide layers in both v6 (revslider_slides) and v7 (revslider_slides7) tables.',
				'read_only'   => false,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'slider_id', 'replacements' ),
					'properties' => array(
						'slider_id'    => array( 'type' => 'integer' ),
						'slide_id'     => array(
							'type'        => 'integer',
							'description' => 'Optional specific slide_id; omit to apply to all slides in slider.',
						),
						'replacements' => array(
							'type'        => 'object',
							'description' => 'Map of search_string => replacement_string.',
						),
					),
				),
				'callback'    => array( $this, 'replace_slide_text' ),
			),
			array(
				'name'        => 'revslider_set_slide_bg_image',
				'description' => 'Set the background image URL (and optional attachment ID) on a Slider Revolution slide in both v6 and v7 tables.',
				'read_only'   => false,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'slider_id', 'image_url' ),
					'properties' => array(
						'slider_id'     => array( 'type' => 'integer' ),
						'slide_id'      => array( 'type' => 'integer' ),
						'image_url'     => array( 'type' => 'string' ),
						'attachment_id' => array( 'type' => 'integer' ),
					),
				),
				'callback'    => array( $this, 'set_slide_bg_image' ),
			),
			array(
				'name'        => 'revslider_update_slide_layer',
				'description' => 'Update a specific slide layer key (e.g. "0", "1", "2", "3") text or settings in revslider_slides.',
				'read_only'   => false,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'slide_id', 'layer_key', 'text' ),
					'properties' => array(
						'slide_id'  => array( 'type' => 'integer' ),
						'layer_key' => array( 'type' => 'string' ),
						'text'      => array( 'type' => 'string' ),
					),
				),
				'callback'    => array( $this, 'update_slide_layer' ),
			),
			array(
				'name'        => 'revslider_set_slider_mode',
				'description' => 'Switch a Slider Revolution slider type (standard, hero, carousel) and slideshow auto-rotate setting in both v6 and v7 tables.',
				'read_only'   => false,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'slider_id' ),
					'properties' => array(
						'slider_id'  => array( 'type' => 'integer' ),
						'type'       => array(
							'type'        => 'string',
							'description' => 'hero, standard, or carousel',
						),
						'slide_show' => array(
							'type'        => 'boolean',
							'description' => 'Enable or disable auto-rotate slideshow',
						),
					),
				),
				'callback'    => array( $this, 'set_slider_mode' ),
			),
			array(
				'name'        => 'revslider_clear_cache',
				'description' => 'Clear Slider Revolution transients and compiled caches.',
				'read_only'   => false,
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => new stdClass(),
				),
				'callback'    => array( $this, 'clear_cache' ),
			),
		);

		foreach ( $tools as $tool ) {
			$tool['module'] = 'revslider';
			$this->core->register_tool( $tool );
		}
	}

	private function table_exists( $table ) {
		global $wpdb;
		return $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table;
	}

	public function list_sliders() {
		global $wpdb;
		$t = $wpdb->prefix . 'revslider_sliders';
		if ( ! $this->table_exists( $t ) ) {
			return new WP_Error( 'not_installed', 'Slider Revolution tables not found.' );
		}
		return $wpdb->get_results( $wpdb->prepare( 'SELECT id, title, alias, type FROM %i ORDER BY id ASC', $t ), ARRAY_A );
	}

	public function get_slides( $args ) {
		global $wpdb;
		$t_sliders = $wpdb->prefix . 'revslider_sliders';
		$t_slides  = $wpdb->prefix . 'revslider_slides';
		if ( ! $this->table_exists( $t_slides ) ) {
			return new WP_Error( 'not_installed', 'Slider Revolution tables not found.' );
		}
		$slider_id = ! empty( $args['slider_id'] ) ? absint( $args['slider_id'] ) : 0;
		if ( 0 === $slider_id && ! empty( $args['alias'] ) ) {
			$slider_id = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE alias = %s LIMIT 1', $t_sliders, sanitize_text_field( (string) $args['alias'] ) ) );
		}
		if ( 0 === $slider_id ) {
			return new WP_Error( 'not_found', 'Slider not found.' );
		}
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, slider_id, slide_order, params, layers FROM %i WHERE slider_id = %d ORDER BY slide_order ASC', $t_slides, $slider_id ), ARRAY_A );
		foreach ( $rows as &$r ) {
			$r['params'] = json_decode( (string) $r['params'], true );
			$r['layers'] = json_decode( (string) $r['layers'], true );
		}
		return $rows;
	}

	private function replace_recursive( $val, $map, &$count ) {
		if ( is_string( $val ) ) {
			foreach ( $map as $search => $replace ) {
				$c      = 0;
				$val    = str_replace( (string) $search, (string) $replace, $val, $c );
				$count += $c;
			}
			return $val;
		}
		if ( is_array( $val ) ) {
			foreach ( $val as $k => $v ) {
				$val[ $k ] = $this->replace_recursive( $v, $map, $count );
			}
		}
		return $val;
	}

	public function replace_slide_text( $args ) {
		global $wpdb;
		$slider_id    = absint( $args['slider_id'] );
		$slide_id     = ! empty( $args['slide_id'] ) ? absint( $args['slide_id'] ) : 0;
		$replacements = is_array( $args['replacements'] ) ? $args['replacements'] : array();
		$total_hits   = 0;
		$updated_rows = 0;

		foreach ( array( 'revslider_slides', 'revslider_slides7' ) as $suffix ) {
			$table = $wpdb->prefix . $suffix;
			if ( ! $this->table_exists( $table ) ) {
				continue;
			}
			$rows = $slide_id > 0
				? $wpdb->get_results( $wpdb->prepare( 'SELECT id, layers FROM %i WHERE id = %d', $table, $slide_id ), ARRAY_A )
				: $wpdb->get_results( $wpdb->prepare( 'SELECT id, layers FROM %i WHERE slider_id = %d', $table, $slider_id ), ARRAY_A );

			foreach ( $rows as $row ) {
				$decoded = json_decode( (string) $row['layers'], true );
				if ( ! is_array( $decoded ) ) {
					continue;
				}
				$hits    = 0;
				$updated = $this->replace_recursive( $decoded, $replacements, $hits );
				if ( $hits > 0 ) {
					$wpdb->update( $table, array( 'layers' => wp_json_encode( $updated ) ), array( 'id' => (int) $row['id'] ) );
					$total_hits += $hits;
					++$updated_rows;
				}
			}
		}

		$this->clear_cache();
		return array(
			'updated'      => $updated_rows > 0,
			'rows_updated' => $updated_rows,
			'replacements' => $total_hits,
		);
	}

	public function set_slide_bg_image( $args ) {
		global $wpdb;
		$slider_id = absint( $args['slider_id'] );
		$slide_id  = ! empty( $args['slide_id'] ) ? absint( $args['slide_id'] ) : 0;
		$url       = esc_url_raw( (string) $args['image_url'] );
		$att_id    = ! empty( $args['attachment_id'] ) ? absint( $args['attachment_id'] ) : attachment_url_to_postid( $url );
		$updated   = 0;

		foreach ( array( 'revslider_slides', 'revslider_slides7' ) as $suffix ) {
			$table = $wpdb->prefix . $suffix;
			if ( ! $this->table_exists( $table ) ) {
				continue;
			}
			$rows = $slide_id > 0
				? $wpdb->get_results( $wpdb->prepare( 'SELECT id, params FROM %i WHERE id = %d', $table, $slide_id ), ARRAY_A )
				: $wpdb->get_results( $wpdb->prepare( 'SELECT id, params FROM %i WHERE slider_id = %d', $table, $slider_id ), ARRAY_A );

			foreach ( $rows as $row ) {
				$params = json_decode( (string) $row['params'], true );
				if ( ! is_array( $params ) ) {
					$params = array();
				}
				if ( ! isset( $params['bg'] ) || ! is_array( $params['bg'] ) ) {
					$params['bg'] = array();
				}
				$params['bg']['type']  = 'image';
				$params['bg']['image'] = $url;
				if ( $att_id > 0 ) {
					$params['bg']['imageId'] = $att_id;
				}
				// Also update v7 structure if present.
				if ( isset( $params['slide']['bg'] ) && is_array( $params['slide']['bg'] ) ) {
					$params['slide']['bg']['image']['src'] = $url;
					if ( $att_id > 0 ) {
						$params['slide']['bg']['image']['lib_id'] = $att_id;
					}
				}
				$wpdb->update( $table, array( 'params' => wp_json_encode( $params ) ), array( 'id' => (int) $row['id'] ) );
				++$updated;
			}
		}

		$this->clear_cache();
		return array(
			'updated'       => $updated > 0,
			'rows_updated'  => $updated,
			'image_url'     => $url,
			'attachment_id' => $att_id,
		);
	}

	public function update_slide_layer( $args ) {
		global $wpdb;
		$slide_id  = absint( $args['slide_id'] );
		$layer_key = (string) $args['layer_key'];
		$text      = (string) $args['text'];
		$updated   = 0;

		foreach ( array( 'revslider_slides', 'revslider_slides7' ) as $suffix ) {
			$table = $wpdb->prefix . $suffix;
			if ( ! $this->table_exists( $table ) ) {
				continue;
			}
			$row = $wpdb->get_row( $wpdb->prepare( 'SELECT id, layers FROM %i WHERE id = %d', $table, $slide_id ), ARRAY_A );
			if ( ! $row ) {
				continue;
			}
			$layers = json_decode( (string) $row['layers'], true );
			if ( is_array( $layers ) && isset( $layers[ $layer_key ] ) && is_array( $layers[ $layer_key ] ) ) {
				if ( isset( $layers[ $layer_key ]['text'] ) ) {
					$layers[ $layer_key ]['text'] = $text;
				} elseif ( isset( $layers[ $layer_key ]['content']['text'] ) ) {
					$layers[ $layer_key ]['content']['text'] = $text;
				}
				$wpdb->update( $table, array( 'layers' => wp_json_encode( $layers ) ), array( 'id' => $slide_id ) );
				++$updated;
			}
		}

		$this->clear_cache();
		return array(
			'updated'   => $updated > 0,
			'slide_id'  => $slide_id,
			'layer_key' => $layer_key,
		);
	}

	public function set_slider_mode( $args ) {
		global $wpdb;
		$slider_id = absint( $args['slider_id'] );
		$new_type  = ! empty( $args['type'] ) ? sanitize_key( (string) $args['type'] ) : 'hero';
		if ( ! in_array( $new_type, array( 'hero', 'standard', 'carousel' ), true ) ) {
			return new WP_Error( 'invalid_type', 'Type must be hero, standard, or carousel.' );
		}
		$slide_show = isset( $args['slide_show'] ) ? (bool) $args['slide_show'] : ( 'hero' !== $new_type );
		$updated    = 0;

		// v6 table
		$t6 = $wpdb->prefix . 'revslider_sliders';
		if ( $this->table_exists( $t6 ) ) {
			$row = $wpdb->get_row( $wpdb->prepare( 'SELECT id, params FROM %i WHERE id = %d', $t6, $slider_id ), ARRAY_A );
			if ( $row ) {
				$params         = json_decode( (string) $row['params'], true );
				$params         = is_array( $params ) ? $params : array();
				$params['type'] = $new_type;
				if ( ! isset( $params['general'] ) || ! is_array( $params['general'] ) ) {
					$params['general'] = array();
				}
				if ( ! isset( $params['general']['slideshow'] ) || ! is_array( $params['general']['slideshow'] ) ) {
					$params['general']['slideshow'] = array();
				}
				$params['general']['slideshow']['slideShow']  = $slide_show;
				$params['general']['slideshow']['stopSlider'] = ! $slide_show;
				$wpdb->update( $t6, array( 'params' => wp_json_encode( $params ) ), array( 'id' => $slider_id ) );
				++$updated;
			}
		}

		// v7 table
		$t7 = $wpdb->prefix . 'revslider_sliders7';
		if ( $this->table_exists( $t7 ) ) {
			$row = $wpdb->get_row( $wpdb->prepare( 'SELECT id, params FROM %i WHERE id = %d', $t7, $slider_id ), ARRAY_A );
			if ( $row ) {
				$params         = json_decode( (string) $row['params'], true );
				$params         = is_array( $params ) ? $params : array();
				$params['type'] = $new_type;
				if ( ! isset( $params['slideshow'] ) || ! is_array( $params['slideshow'] ) ) {
					$params['slideshow'] = array();
				}
				$params['slideshow']['autoRotate'] = $slide_show;
				$params['slideshow']['stopSlider'] = ! $slide_show;
				$wpdb->update( $t7, array( 'params' => wp_json_encode( $params ) ), array( 'id' => $slider_id ) );
				++$updated;
			}
		}

		$this->clear_cache();
		return array(
			'updated'      => $updated > 0,
			'rows_updated' => $updated,
			'slider_id'    => $slider_id,
			'type'         => $new_type,
			'slide_show'   => $slide_show,
		);
	}

	public function clear_cache() {
		global $wpdb;
		$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_revslider%' OR option_name LIKE '_transient_timeout_revslider%'" );
		if ( class_exists( 'RevSliderCache' ) && method_exists( 'RevSliderCache', 'clear_all_transients' ) ) {
			try {
				RevSliderCache::clear_all_transients();
			} catch ( Throwable $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
				// Non-fatal.
			}
		}
		return array( 'cleared' => true );
	}
}
