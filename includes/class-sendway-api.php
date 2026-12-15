<?php
/**
 * Thin client for the SendWay v1 API.
 *
 * @package SendWay
 */

defined( 'ABSPATH' ) || exit;

class SendWay_API {

	const BASE = 'https://api.shopinn.co.ke/api/sendway/v1';

	/** Towns change rarely and are needed on every checkout render. */
	const TOWNS_TRANSIENT = 'sendway_towns';
	const POINTS_TRANSIENT = 'sendway_dropoff_points';
	const TOWNS_TTL       = HOUR_IN_SECONDS * 6;

	/** A quote depends only on the destination and the cart weight. */
	const QUOTE_TTL = MINUTE_IN_SECONDS * 15;
	const QUOTE_GENERATION = 'sendway_quote_generation';

	public static function base() {
		return defined( 'SENDWAY_API_BASE' ) ? rtrim( SENDWAY_API_BASE, '/' ) : self::BASE;
	}

	public static function origin() {
		$lat = get_option( 'sendway_origin_lat', '' );
		$lng = get_option( 'sendway_origin_lng', '' );
		if ( '' === $lat || '' === $lng || 'yes' !== get_option( 'sendway_origin_verified', 'no' ) ) {
			return null;
		}
		return array(
			'lat' => (float) $lat,
			'lng' => (float) $lng,
		);
	}

	public static function drops_off() {
		return 'dropoff' === get_option( 'sendway_first_mile', 'collect' );
	}

	public static function first_mile() {
		if ( self::drops_off() ) {
			$station = trim( (string) get_option( 'sendway_dropoff_station', '' ) );
			return '' === $station ? null : array(
				'pickup_mode'       => 'DROP_AT_STATION',
				'origin_station_id' => $station,
			);
		}
		$origin = self::origin();
		return $origin ? array(
			'origin_lat' => $origin['lat'],
			'origin_lng' => $origin['lng'],
		) : null;
	}

	/**
	 * Drop-off points, nearest to the shop first once the shop address is set.
	 * Cached per shop location so moving the shop re-sorts the list.
	 */
	public static function dropoff_points() {
		$at     = self::origin();
		$where  = $at ? $at['lat'] . ',' . $at['lng'] : '';
		$cached = get_transient( self::POINTS_TRANSIENT );
		if ( is_array( $cached ) && isset( $cached['at'], $cached['points'] ) && $cached['at'] === $where ) {
			return $cached['points'];
		}
		$path = '/stations?purpose=dropoff';
		if ( $at ) {
			$path .= '&lat=' . rawurlencode( (string) $at['lat'] ) . '&lng=' . rawurlencode( (string) $at['lng'] );
		}
		$res = self::request( 'GET', $path );
		if ( is_wp_error( $res ) || ! isset( $res['data'] ) || ! is_array( $res['data'] ) ) {
			return array();
		}
		set_transient(
			self::POINTS_TRANSIENT,
			array(
				'at'     => $where,
				'points' => $res['data'],
			),
			self::TOWNS_TTL
		);
		return $res['data'];
	}

	public static function dropoff_point( $id ) {
		if ( '' === (string) $id ) {
			return null;
		}
		foreach ( self::dropoff_points() as $point ) {
			if ( isset( $point['id'] ) && (string) $point['id'] === (string) $id ) {
				return $point;
			}
		}
		return null;
	}

	public static function point_where( $point ) {
		$parts = array();
		foreach ( array( 'building', 'address' ) as $field ) {
			if ( ! empty( $point[ $field ] ) ) {
				$parts[] = $point[ $field ];
			}
		}
		if ( ! $parts && ! empty( $point['town'] ) ) {
			$parts[] = $point['town'];
		}
		return implode( ' · ', $parts );
	}

	public static function point_distance( $point ) {
		if ( ! isset( $point['distance_km'] ) || null === $point['distance_km'] ) {
			return '';
		}
		$km = (float) $point['distance_km'];
		return $km < 1
			/* translators: %d: metres */
			? sprintf( __( '%d m away', 'sendway' ), (int) round( $km * 1000 ) )
			/* translators: %s: kilometres */
			: sprintf( __( '%s km away', 'sendway' ), number_format_i18n( $km, 1 ) );
	}

	public static function tel_link( $phone ) {
		$digits = preg_replace( '/[^\d+]/', '', (string) $phone );
		if ( 0 === strpos( $digits, '0' ) ) {
			$digits = '+254' . substr( $digits, 1 );
		}
		return 'tel:' . $digits;
	}

	public static function key() {
		return trim( (string) get_option( 'sendway_api_key', '' ) );
	}

	public static function has_key() {
		return '' !== self::key();
	}

	public static function is_test_mode() {
		return 0 === strpos( self::key(), 'sw_test_' );
	}

	/**
	 * @param string $method  GET or POST.
	 * @param string $path    Path under /v1, with a leading slash.
	 * @param array  $body    Request body for POST.
	 * @param string $key     Override the stored key (used when validating a new one).
	 * @return array|WP_Error Decoded body, or WP_Error describing what a shop owner should do.
	 */
	public static function request( $method, $path, $body = array(), $key = null ) {
		$key = null === $key ? self::key() : trim( $key );
		if ( '' === $key ) {
			return new WP_Error( 'sendway_no_key', __( 'Add your SendWay API key in the settings first.', 'sendway' ) );
		}

		$args = array(
			'method'  => $method,
			'timeout' => 15,
			'headers' => array(
				'Authorization' => 'Bearer ' . $key,
				'Content-Type'  => 'application/json',
				'Accept'        => 'application/json',
				'User-Agent'    => 'SendWay-WooCommerce/' . SENDWAY_VERSION,
			),
		);

		if ( 'POST' === $method || 'DELETE' === $method ) {
			$args['body'] = wp_json_encode( $body );
			// Booking is the one call worth making replay-safe: a network drop
			// after the parcel was created must not create a second one.
			if ( isset( $body['_idempotency_key'] ) ) {
				$args['headers']['X-Idempotency-Key'] = $body['_idempotency_key'];
				unset( $body['_idempotency_key'] );
				$args['body'] = wp_json_encode( $body );
			}
		}

		$response = wp_remote_request( self::base() . $path, $args );

		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'sendway_unreachable', __( 'Could not reach SendWay. Please try again.', 'sendway' ) );
		}

		$code = wp_remote_retrieve_response_code( $response );
		$data = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( $code >= 200 && $code < 300 ) {
			return is_array( $data ) ? $data : array();
		}

		// The API returns { error: { type, code, message } } — surface the
		// message, because it is written for the person reading it.
		$message = isset( $data['error']['message'] )
			? $data['error']['message']
			: __( 'SendWay could not complete that request.', 'sendway' );
		$slug    = isset( $data['error']['code'] ) ? $data['error']['code'] : 'sendway_error';

		return new WP_Error( $slug, $message, array( 'status' => $code ) );
	}

	/** Pickup towns, cached — the checkout dropdown reads this on every render. */
	public static function towns() {
		$cached = get_transient( self::TOWNS_TRANSIENT );
		if ( false !== $cached ) {
			return $cached;
		}

		$res = self::request( 'GET', '/towns' );
		if ( is_wp_error( $res ) || empty( $res['data'] ) ) {
			return array();
		}

		set_transient( self::TOWNS_TRANSIENT, $res['data'], self::TOWNS_TTL );
		return $res['data'];
	}

	public static function clear_towns_cache() {
		delete_transient( self::TOWNS_TRANSIENT );
		delete_transient( self::POINTS_TRANSIENT );
	}

	/**
	 * Price a parcel. Cached per destination and weight so a customer editing
	 * their address does not fire a request per keystroke.
	 */
	public static function quote( $args ) {
		$cache_key = 'sendway_q_' . md5( wp_json_encode( $args ) . '|' . (int) get_option( self::QUOTE_GENERATION, 0 ) . '|' . gmdate( 'Y-m-d', time() + 3 * HOUR_IN_SECONDS ) );
		$cached    = get_transient( $cache_key );
		if ( false !== $cached ) {
			return $cached;
		}

		$res = self::request( 'POST', '/quotes', $args );
		if ( is_wp_error( $res ) ) {
			return $res;
		}

		set_transient( $cache_key, $res, self::QUOTE_TTL );
		return $res;
	}

	public static function forget_quotes() {
		update_option( self::QUOTE_GENERATION, (int) get_option( self::QUOTE_GENERATION, 0 ) + 1, false );
		if ( class_exists( 'WC_Cache_Helper' ) ) {
			WC_Cache_Helper::get_transient_version( 'shipping', true );
		}
	}

	public static function create_parcel( $args ) {
		return self::request( 'POST', '/parcels', $args );
	}

	/**
	 * Address lookup runs on SendWay's Google key, so a shop needs no Maps
	 * account of its own. `session_token` groups one search with the resolve
	 * that follows so the pair bills as a single session.
	 */
	public static function search_addresses( $query, $session_token = '' ) {
		return self::request(
			'POST',
			'/addresses/search',
			array_filter(
				array(
					'query'         => $query,
					'session_token' => $session_token,
				)
			)
		);
	}

	public static function resolve_address( $place_id, $session_token = '' ) {
		return self::request(
			'POST',
			'/addresses/resolve',
			array_filter(
				array(
					'place_id'      => $place_id,
					'session_token' => $session_token,
				)
			)
		);
	}

	public static function create_quote_request( $args ) {
		return self::request( 'POST', '/quote-requests', $args );
	}

	public static function quote_request( $id ) {
		return self::request( 'GET', '/quote-requests/' . rawurlencode( $id ) );
	}

	public static function accept_quote_request( $id ) {
		return self::request( 'POST', '/quote-requests/' . rawurlencode( $id ) . '/accept', array( '_idempotency_key' => 'wc-quote-' . $id ) );
	}

	public static function catalog() {
		$cached = get_transient( 'sendway_catalog_raw' );
		if ( is_array( $cached ) && $cached ) {
			return $cached;
		}
		$res = self::request( 'GET', '/catalog' );
		if ( is_wp_error( $res ) ) {
			return array();
		}
		set_transient( 'sendway_catalog_raw', $res, DAY_IN_SECONDS );
		return $res;
	}

	public static function webhooks() {
		return self::request( 'GET', '/webhooks' );
	}

	public static function create_webhook( $url ) {
		return self::request(
			'POST',
			'/webhooks',
			array(
				'url'         => $url,
				'description' => __( 'WooCommerce store', 'sendway' ),
			)
		);
	}

	public static function delete_webhook( $id ) {
		return self::request( 'DELETE', '/webhooks/' . rawurlencode( $id ) );
	}

	public static function current_run() {
		return self::request( 'GET', '/pickup-runs/current' );
	}
}
