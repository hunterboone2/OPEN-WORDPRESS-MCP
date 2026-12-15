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
							'description' => 'Map of search_string => replacement_string. Every string in the slide layers is searched, so use specific phrases.',
						),
						'dry_run'      => array(
							'type'        => 'boolean',
							'description' => 'Count the matches without saving anything.',
						),
					),
				),
				'callback'    => array( $this, 'replace_slide_text' ),
			),
			array(
				'name'        => 'revslider_set_slide_bg_image',
				'description' => 'Set the background image URL (and optional attachment ID) on one Slider Revolution slide (slide_id), or on every slide of the slider when all_slides is true, in both v6 and v7 tables.',
				'read_only'   => false,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'slider_id', 'image_url' ),
					'properties' => array(
						'slider_id'     => array( 'type' => 'integer' ),
						'slide_id'      => array( 'type' => 'integer' ),
						'image_url'     => array( 'type' => 'string' ),
						'attachment_id' => array( 'type' => 'integer' ),
						'all_slides'    => array(
							'type'        => 'boolean',
							'description' => 'Required to change every slide when no slide_id is given.',
						),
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
				'description' => 'Switch a Slider Revolution slider type (standard, hero, carousel) and/or its auto-rotate setting in both v6 and v7 tables. Only the values you pass are changed.',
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
		return $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) === $table; // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Decode Slider Revolution JSON keeping objects as objects.
	 *
	 * Decoding to PHP arrays and re-encoding turns {} into [] and {"0":..,"1":..} into a list, which changes the
	 * shape of the stored slide data. Working on stdClass objects writes back exactly what was read.
	 *
	 * @param string $json Stored JSON.
	 * @return object|array|null Null when the value is not a JSON object/array.
	 */
	private function decode( $json ) {
		$data = json_decode( (string) $json );
		return ( is_object( $data ) || is_array( $data ) ) ? $data : null;
	}

	/**
	 * Treat a decoded value as an object: objects pass through, an empty list ([]) becomes an empty object.
	 *
	 * @param mixed $value Decoded value.
	 * @return object|null Null when it is something an object key cannot be set on.
	 */
	private function as_object( $value ) {
		if ( is_object( $value ) ) {
			return $value;
		}
		if ( is_array( $value ) && empty( $value ) ) {
			return new stdClass();
		}
		return null;
	}

	/**
	 * Write a JSON column back, refusing to store anything that failed to encode.
	 *
	 * @param string $table  Table name.
	 * @param string $column Column name.
	 * @param mixed  $data   Data to encode.
	 * @param int    $id     Row ID.
	 * @return bool
	 */
	private function write_json( $table, $column, $data, $id ) {
		global $wpdb;
		$json = wp_json_encode( $data );
		if ( false === $json || '' === $json ) {
			return false;
		}
		return false !== $wpdb->update( $table, array( $column => $json ), array( 'id' => (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Slide rows to work on: one slide (which must belong to the slider) or every slide of the slider.
	 *
	 * @param string $table     Slides table.
	 * @param string $column    JSON column to fetch (params or layers).
	 * @param int    $slider_id Slider ID.
	 * @param int    $slide_id  Slide ID, or 0 for all slides.
	 * @return array
	 */
	private function slide_rows( $table, $column, $slider_id, $slide_id ) {
		global $wpdb;
		if ( $slide_id > 0 ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, %i AS data FROM %i WHERE id = %d AND slider_id = %d', $column, $table, $slide_id, $slider_id ), ARRAY_A );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, %i AS data FROM %i WHERE slider_id = %d', $column, $table, $slider_id ), ARRAY_A );
	}

	public function list_sliders() {
		global $wpdb;
		$t = $wpdb->prefix . 'revslider_sliders';
		if ( ! $this->table_exists( $t ) ) {
			return new WP_Error( 'not_installed', 'Slider Revolution tables not found.' );
		}
		return $wpdb->get_results( $wpdb->prepare( 'SELECT id, title, alias, type FROM %i ORDER BY id ASC', $t ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	public function get_slides( $args ) {
		global $wpdb;
		$t_sliders = $wpdb->prefix . 'revslider_sliders';
		$t_slides  = $wpdb->prefix . 'revslider_slides';
		if ( ! $this->table_exists( $t_slides ) ) {
			// Installs created on Slider Revolution 7 may only have the v7 tables.
			$t_slides  = $wpdb->prefix . 'revslider_slides7';
			$t_sliders = $wpdb->prefix . 'revslider_sliders7';
			if ( ! $this->table_exists( $t_slides ) ) {
				return new WP_Error( 'not_installed', 'Slider Revolution tables not found.' );
			}
		}
		$slider_id = ! empty( $args['slider_id'] ) ? absint( $args['slider_id'] ) : 0;
		if ( 0 === $slider_id && ! empty( $args['alias'] ) && $this->table_exists( $t_sliders ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$slider_id = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE alias = %s LIMIT 1', $t_sliders, sanitize_text_field( (string) $args['alias'] ) ) );
		}
		if ( 0 === $slider_id ) {
			return new WP_Error( 'not_found', 'Slider not found.' );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, slider_id, slide_order, params, layers FROM %i WHERE slider_id = %d ORDER BY slide_order ASC', $t_slides, $slider_id ), ARRAY_A );
		foreach ( $rows as &$r ) {
			$r['params'] = json_decode( (string) $r['params'], true );
			$r['layers'] = json_decode( (string) $r['layers'], true );
		}
		return $rows;
	}

	/**
	 * Replace strings in every string value of a decoded JSON tree (objects stay objects).
	 *
	 * @param mixed $val   Value.
	 * @param array $map   Search => replacement.
	 * @param int   $count Hit counter.
	 * @return mixed
	 */
	private function replace_recursive( $val, $map, &$count ) {
		if ( is_string( $val ) ) {
			foreach ( $map as $search => $replace ) {
				$c      = 0;
				$val    = str_replace( (string) $search, (string) Open_MCP_Core::filter_untrusted_html( (string) $replace ), $val, $c );
				$count += $c;
			}
			return $val;
		}
		if ( is_array( $val ) ) {
			foreach ( $val as $k => $v ) {
				$val[ $k ] = $this->replace_recursive( $v, $map, $count );
			}
		} elseif ( is_object( $val ) ) {
			foreach ( get_object_vars( $val ) as $k => $v ) {
				$val->{$k} = $this->replace_recursive( $v, $map, $count );
			}
		}
		return $val;
	}

	public function replace_slide_text( $args ) {
		$slider_id    = absint( $args['slider_id'] );
		$slide_id     = ! empty( $args['slide_id'] ) ? absint( $args['slide_id'] ) : 0;
		$dry_run      = ! empty( $args['dry_run'] );
		$replacements = array();
		$raw          = is_array( $args['replacements'] ) ? $args['replacements'] : array();

		// A JSON list (["a","b"]) would arrive with keys 0,1,... and replace the digits "0" and "1" everywhere.
		if ( empty( $raw ) || array_keys( $raw ) === range( 0, count( $raw ) - 1 ) ) {
			return new WP_Error( 'open_mcp_invalid_params', __( 'replacements must be an object mapping each search string to its replacement, for example {"Old headline": "New headline"}.', 'open-mcp' ) );
		}
		foreach ( $raw as $search => $replace ) {
			if ( '' === (string) $search || ! is_scalar( $replace ) ) {
				return new WP_Error( 'open_mcp_invalid_params', __( 'Every search string must be non-empty and every replacement must be text.', 'open-mcp' ) );
			}
			$replacements[ (string) $search ] = (string) $replace;
		}

		$total_hits   = 0;
		$updated_rows = 0;
		$failed_rows  = 0;

		foreach ( array( 'revslider_slides', 'revslider_slides7' ) as $suffix ) {
			global $wpdb;
			$table = $wpdb->prefix . $suffix;
			if ( ! $this->table_exists( $table ) ) {
				continue;
			}
			foreach ( $this->slide_rows( $table, 'layers', $slider_id, $slide_id ) as $row ) {
				$decoded = $this->decode( $row['data'] );
				if ( null === $decoded ) {
					continue;
				}
				$hits    = 0;
				$updated = $this->replace_recursive( $decoded, $replacements, $hits );
				if ( $hits > 0 ) {
					$total_hits += $hits;
					if ( $dry_run ) {
						++$updated_rows;
					} elseif ( $this->write_json( $table, 'layers', $updated, $row['id'] ) ) {
						++$updated_rows;
					} else {
						++$failed_rows;
					}
				}
			}
		}

		if ( ! $dry_run && $updated_rows > 0 ) {
			$this->clear_cache();
		}
		return array(
			'updated'      => ! $dry_run && $updated_rows > 0,
			'dry_run'      => $dry_run,
			'rows_updated' => $updated_rows,
			'rows_failed'  => $failed_rows,
			'replacements' => $total_hits,
		);
	}

	public function set_slide_bg_image( $args ) {
		global $wpdb;
		$slider_id = absint( $args['slider_id'] );
		$slide_id  = ! empty( $args['slide_id'] ) ? absint( $args['slide_id'] ) : 0;
		$url       = esc_url_raw( (string) $args['image_url'], array( 'http', 'https' ) );
		if ( '' === $url ) {
			return new WP_Error( 'open_mcp_invalid_params', __( 'image_url must be an http(s) URL.', 'open-mcp' ) );
		}
		if ( 0 === $slide_id && empty( $args['all_slides'] ) ) {
			return new WP_Error( 'open_mcp_invalid_params', __( 'Give a slide_id, or set all_slides to true to change the background of every slide in the slider.', 'open-mcp' ) );
		}
		$att_id  = ! empty( $args['attachment_id'] ) ? absint( $args['attachment_id'] ) : attachment_url_to_postid( $url );
		$updated = 0;
		$skipped = 0;

		foreach ( array( 'revslider_slides', 'revslider_slides7' ) as $suffix ) {
			$table = $wpdb->prefix . $suffix;
			if ( ! $this->table_exists( $table ) ) {
				continue;
			}
			foreach ( $this->slide_rows( $table, 'params', $slider_id, $slide_id ) as $row ) {
				// Never replace settings that could not be read with a nearly empty object.
				$params = $this->as_object( $this->decode( $row['data'] ) );
				if ( null === $params ) {
					++$skipped;
					continue;
				}
				$bg = $this->as_object( isset( $params->bg ) ? $params->bg : array() );
				if ( null === $bg ) {
					++$skipped;
					continue;
				}
				$bg->type  = 'image';
				$bg->image = $url;
				if ( $att_id > 0 ) {
					$bg->imageId = $att_id; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Slider Revolution's key.
				}
				$params->bg = $bg;

				// Also update the v7 structure if present.
				if ( isset( $params->slide ) && is_object( $params->slide ) && isset( $params->slide->bg ) && is_object( $params->slide->bg ) ) {
					$image = $this->as_object( isset( $params->slide->bg->image ) ? $params->slide->bg->image : array() );
					if ( null !== $image ) {
						$image->src = $url;
						if ( $att_id > 0 ) {
							$image->lib_id = $att_id;
						}
						$params->slide->bg->image = $image;
					}
				}
				if ( $this->write_json( $table, 'params', $params, $row['id'] ) ) {
					++$updated;
				} else {
					++$skipped;
				}
			}
		}

		if ( $updated > 0 ) {
			$this->clear_cache();
		}
		return array(
			'updated'       => $updated > 0,
			'rows_updated'  => $updated,
			'rows_skipped'  => $skipped,
			'image_url'     => $url,
			'attachment_id' => $att_id,
		);
	}

	public function update_slide_layer( $args ) {
		global $wpdb;
		$slide_id  = absint( $args['slide_id'] );
		$layer_key = (string) $args['layer_key'];
		$text      = (string) Open_MCP_Core::filter_untrusted_html( (string) $args['text'] );
		$updated   = 0;
		$found     = 0;

		foreach ( array( 'revslider_slides', 'revslider_slides7' ) as $suffix ) {
			$table = $wpdb->prefix . $suffix;
			if ( ! $this->table_exists( $table ) ) {
				continue;
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$row = $wpdb->get_row( $wpdb->prepare( 'SELECT id, layers FROM %i WHERE id = %d', $table, $slide_id ), ARRAY_A );
			if ( ! $row ) {
				continue;
			}
			$layers = $this->decode( $row['layers'] );
			$layer  = null;
			if ( is_object( $layers ) && isset( $layers->{$layer_key} ) ) {
				$layer = $layers->{$layer_key};
			} elseif ( is_array( $layers ) && ctype_digit( $layer_key ) && isset( $layers[ (int) $layer_key ] ) ) {
				$layer = $layers[ (int) $layer_key ];
			}
			if ( ! is_object( $layer ) ) {
				continue;
			}
			++$found;
			if ( isset( $layer->text ) && is_string( $layer->text ) ) {
				$layer->text = $text;
			} elseif ( isset( $layer->content ) && is_object( $layer->content ) && isset( $layer->content->text ) ) {
				$layer->content->text = $text;
			} else {
				continue; // Not a text layer; leave the row untouched.
			}
			// $layer is an object handle, so $layers already carries the change.
			if ( $this->write_json( $table, 'layers', $layers, $slide_id ) ) {
				++$updated;
			}
		}

		if ( 0 === $found ) {
			return new WP_Error( 'not_found', __( 'That slide or layer_key was not found. Use revslider_get_slides to see the layer keys.', 'open-mcp' ) );
		}
		if ( 0 === $updated ) {
			return new WP_Error( 'not_text_layer', __( 'That layer has no text field, so nothing was changed.', 'open-mcp' ) );
		}
		$this->clear_cache();
		return array(
			'updated'   => true,
			'slide_id'  => $slide_id,
			'layer_key' => $layer_key,
		);
	}

	public function set_slider_mode( $args ) {
		global $wpdb;
		$slider_id = absint( $args['slider_id'] );
		$new_type  = ! empty( $args['type'] ) ? sanitize_key( (string) $args['type'] ) : '';
		if ( '' !== $new_type && ! in_array( $new_type, array( 'hero', 'standard', 'carousel' ), true ) ) {
			return new WP_Error( 'invalid_type', 'Type must be hero, standard, or carousel.' );
		}
		if ( '' === $new_type && ! isset( $args['slide_show'] ) ) {
			return new WP_Error( 'open_mcp_invalid_params', __( 'Provide type, slide_show, or both.', 'open-mcp' ) );
		}
		// Only touch auto-rotate when asked, or when switching type (a hero never rotates).
		$slide_show = isset( $args['slide_show'] ) ? (bool) $args['slide_show'] : ( 'hero' !== $new_type );
		$updated    = 0;

		// v6 table.
		$t6 = $wpdb->prefix . 'revslider_sliders';
		if ( $this->table_exists( $t6 ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$row    = $wpdb->get_row( $wpdb->prepare( 'SELECT id, params FROM %i WHERE id = %d', $t6, $slider_id ), ARRAY_A );
			$params = $row ? $this->as_object( $this->decode( $row['params'] ) ) : null;
			if ( null !== $params ) {
				if ( '' !== $new_type ) {
					$params->type = $new_type;
				}
				$general = $this->as_object( isset( $params->general ) ? $params->general : array() );
				$show    = $general ? $this->as_object( isset( $general->slideshow ) ? $general->slideshow : array() ) : null;
				if ( $general && $show ) {
					$show->slideShow    = $slide_show; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Slider Revolution's key.
					$show->stopSlider   = ! $slide_show; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Slider Revolution's key.
					$general->slideshow = $show;
					$params->general    = $general;
				}
				if ( $this->write_json( $t6, 'params', $params, $slider_id ) ) {
					++$updated;
				}
			}
		}

		// v7 table.
		$t7 = $wpdb->prefix . 'revslider_sliders7';
		if ( $this->table_exists( $t7 ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$row    = $wpdb->get_row( $wpdb->prepare( 'SELECT id, params FROM %i WHERE id = %d', $t7, $slider_id ), ARRAY_A );
			$params = $row ? $this->as_object( $this->decode( $row['params'] ) ) : null;
			if ( null !== $params ) {
				if ( '' !== $new_type ) {
					$params->type = $new_type;
				}
				$show = $this->as_object( isset( $params->slideshow ) ? $params->slideshow : array() );
				if ( $show ) {
					$show->autoRotate  = $slide_show; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Slider Revolution's key.
					$show->stopSlider  = ! $slide_show; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Slider Revolution's key.
					$params->slideshow = $show;
				}
				if ( $this->write_json( $t7, 'params', $params, $slider_id ) ) {
					++$updated;
				}
			}
		}

		if ( 0 === $updated ) {
			return new WP_Error( 'not_found', __( 'Slider not found, or its settings could not be read.', 'open-mcp' ) );
		}
		$this->clear_cache();
		return array(
			'updated'      => true,
			'rows_updated' => $updated,
			'slider_id'    => $slider_id,
			'type'         => '' !== $new_type ? $new_type : 'unchanged',
			'slide_show'   => $slide_show,
		);
	}

	public function clear_cache() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
				$wpdb->esc_like( '_transient_revslider' ) . '%',
				$wpdb->esc_like( '_transient_timeout_revslider' ) . '%'
			)
		);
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
