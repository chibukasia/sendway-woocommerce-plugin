<?php
/**
 * Multi-vendor stores: each vendor is booked as their own SendWay merchant, so a
 * rider collects from the vendor's door and the vendor's parcels, statements and
 * cash on delivery stay separate on a SendWay marketplace account.
 *
 * @package SendWay
 */

defined( 'ABSPATH' ) || exit;

class SendWay_Marketplace {

	const ORIGIN_KEYS = array( 'pickup_mode', 'origin_station_id', 'origin_lat', 'origin_lng', 'origin_address', 'origin_directions' );

	public static function init() {
		add_filter( 'sendway_settings_fields', array( __CLASS__, 'fields' ) );
		add_filter( 'sendway_parcel_payload', array( __CLASS__, 'apply' ), 10, 2 );
		add_filter( 'sendway_should_book_order', array( __CLASS__, 'should_book' ), 10, 2 );
	}

	public static function enabled() {
		return 'yes' === get_option( 'sendway_marketplace', 'no' );
	}

	public static function detect() {
		if ( function_exists( 'dokan_get_seller_id_by_order' ) ) {
			return 'dokan';
		}
		if ( function_exists( 'wcfm_get_vendor_id_by_post' ) ) {
			return 'wcfm';
		}
		if ( function_exists( 'get_mvx_product_vendors' ) ) {
			return 'mvx';
		}
		if ( class_exists( 'WCV_Vendors' ) ) {
			return 'wcvendors';
		}
		return null;
	}

	public static function fields( $fields ) {
		$found = self::detect();
		$names = array(
			'dokan'     => 'Dokan',
			'wcfm'      => 'WCFM Marketplace',
			'mvx'       => 'MultiVendorX',
			'wcvendors' => 'WC Vendors',
		);
		$fields[] = array(
			'title' => __( 'Marketplace', 'sendway' ),
			'type'  => 'title',
			'desc'  => $found
				/* translators: %s: multi-vendor plugin name */
				? sprintf( __( '%s is active. On a SendWay marketplace account, each vendor can be booked as their own merchant.', 'sendway' ), $names[ $found ] )
				: __( 'For stores that sell for many vendors. Needs a SendWay marketplace account.', 'sendway' ),
			'id'    => 'sendway_marketplace_section',
		);
		$fields[] = array(
			'title'   => __( 'Book per vendor', 'sendway' ),
			'id'      => 'sendway_marketplace',
			'type'    => 'checkbox',
			'default' => 'no',
			'desc'    => __( 'Book each vendor\'s orders as their own SendWay merchant, collected from the vendor\'s store location. Orders with items from more than one vendor are left for you to split.', 'sendway' ),
		);
		$fields[] = array(
			'type' => 'sectionend',
			'id'   => 'sendway_marketplace_section',
		);
		return $fields;
	}

	public static function should_book( $book, $order ) {
		if ( ! $book || ! self::enabled() ) {
			return $book;
		}
		if ( 'dokan' === self::detect() && $order->get_meta( 'has_sub_order' ) ) {
			return false;
		}
		return $book;
	}

	public static function vendor_ids( $order ) {
		$kind = self::detect();
		if ( 'dokan' === $kind ) {
			$id = (int) dokan_get_seller_id_by_order( $order->get_id() );
			return $id ? array( $id ) : array();
		}
		$ids = array();
		foreach ( $order->get_items() as $item ) {
			$product_id = $item->get_product_id();
			if ( ! $product_id ) {
				continue;
			}
			$vendor = self::vendor_for_product( $kind, $product_id );
			if ( $vendor ) {
				$ids[ $vendor ] = true;
			}
		}
		return array_keys( $ids );
	}

	private static function vendor_for_product( $kind, $product_id ) {
		if ( 'wcfm' === $kind ) {
			return (int) wcfm_get_vendor_id_by_post( $product_id );
		}
		if ( 'mvx' === $kind ) {
			$vendor = get_mvx_product_vendors( $product_id );
			return $vendor && isset( $vendor->id ) ? (int) $vendor->id : 0;
		}
		if ( 'wcvendors' === $kind ) {
			$id = (int) WCV_Vendors::get_vendor_from_product( $product_id );
			return WCV_Vendors::is_vendor( $id ) ? $id : 0;
		}
		return (int) apply_filters( 'sendway_vendor_for_product', 0, $product_id );
	}

	public static function vendor( $vendor_id ) {
		$kind    = self::detect();
		$user    = get_userdata( $vendor_id );
		$name    = $user ? $user->display_name : '';
		$phone   = get_user_meta( $vendor_id, 'billing_phone', true );
		$address = '';
		$lat     = null;
		$lng     = null;

		if ( 'dokan' === $kind && function_exists( 'dokan_get_store_info' ) ) {
			$info    = (array) dokan_get_store_info( $vendor_id );
			$name    = ! empty( $info['store_name'] ) ? $info['store_name'] : $name;
			$phone   = ! empty( $info['phone'] ) ? $info['phone'] : $phone;
			$address = isset( $info['address'] ) && is_array( $info['address'] ) ? implode( ', ', array_filter( array_map( 'strval', $info['address'] ) ) ) : '';
			if ( ! empty( $info['location'] ) && false !== strpos( $info['location'], ',' ) ) {
				list( $lat, $lng ) = array_map( 'floatval', explode( ',', $info['location'] ) );
			}
		} elseif ( 'wcfm' === $kind ) {
			$profile = (array) get_user_meta( $vendor_id, 'wcfmmp_profile_settings', true );
			$store   = function_exists( 'wcfm_get_vendor_store_name' ) ? wcfm_get_vendor_store_name( $vendor_id ) : '';
			$name    = $store ? wp_strip_all_tags( $store ) : $name;
			$phone   = ! empty( $profile['phone'] ) ? $profile['phone'] : $phone;
			$address = isset( $profile['address'] ) && is_array( $profile['address'] ) ? implode( ', ', array_filter( array_map( 'strval', $profile['address'] ) ) ) : '';
			$lat     = isset( $profile['store_lat'] ) && '' !== $profile['store_lat'] ? (float) $profile['store_lat'] : null;
			$lng     = isset( $profile['store_lng'] ) && '' !== $profile['store_lng'] ? (float) $profile['store_lng'] : null;
		} elseif ( 'mvx' === $kind ) {
			$shop  = get_user_meta( $vendor_id, '_vendor_page_title', true );
			$name  = $shop ? $shop : $name;
			$phone = get_user_meta( $vendor_id, '_vendor_phone', true ) ?: $phone;
			$lat   = get_user_meta( $vendor_id, '_store_lat', true );
			$lng   = get_user_meta( $vendor_id, '_store_lng', true );
			$lat   = '' === $lat ? null : (float) $lat;
			$lng   = '' === $lng ? null : (float) $lng;
		} elseif ( 'wcvendors' === $kind ) {
			$shop  = get_user_meta( $vendor_id, 'pv_shop_name', true );
			$name  = $shop ? $shop : $name;
			$phone = get_user_meta( $vendor_id, '_wcv_store_phone', true ) ?: $phone;
		}

		$vendor = array(
			'id'      => (int) $vendor_id,
			'name'    => trim( wp_specialchars_decode( (string) $name, ENT_QUOTES ) ),
			'phone'   => SendWay_Settings::normalize_phone( $phone ),
			'address' => trim( (string) $address ),
			'lat'     => self::in_kenya( $lat, $lng ) ? $lat : null,
			'lng'     => self::in_kenya( $lat, $lng ) ? $lng : null,
		);
		return apply_filters( 'sendway_vendor_details', $vendor, $vendor_id, $kind );
	}

	private static function in_kenya( $lat, $lng ) {
		return null !== $lat && null !== $lng && $lat >= -5 && $lat <= 6 && $lng >= 33 && $lng <= 43 && ( 0.0 !== (float) $lat || 0.0 !== (float) $lng );
	}

	public static function merchant_for_order( $order ) {
		$custom = apply_filters( 'sendway_merchant_for_order', null, $order );
		if ( null !== $custom ) {
			return $custom;
		}
		$ids = self::vendor_ids( $order );
		if ( count( $ids ) > 1 ) {
			return new WP_Error(
				'sendway_multi_vendor',
				sprintf(
					/* translators: %d: number of vendors */
					__( 'SendWay did not book this order because it has items from %d vendors, who are collected separately. Split it into one order per vendor, then use "Send with SendWay" on each.', 'sendway' ),
					count( $ids )
				)
			);
		}
		if ( ! $ids ) {
			$shop = trim( wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) );
			return array(
				'reference'   => 'store',
				'name'        => mb_substr( mb_strlen( $shop ) >= 2 ? $shop : 'Store', 0, 120 ),
				'pickup_mode' => 'PLATFORM_HUB',
			);
		}
		$vendor = self::vendor( $ids[0] );
		$merchant = array(
			'reference'   => 'vendor-' . $vendor['id'],
			'name'        => mb_substr( mb_strlen( $vendor['name'] ) >= 2 ? $vendor['name'] : 'Vendor ' . $vendor['id'], 0, 120 ),
			'pickup_mode' => null !== $vendor['lat'] ? 'SELLER_DOOR' : 'PLATFORM_HUB',
		);
		if ( $vendor['phone'] ) {
			$merchant['phone'] = $vendor['phone'];
		}
		if ( null !== $vendor['lat'] ) {
			$merchant['pickup_lat'] = $vendor['lat'];
			$merchant['pickup_lng'] = $vendor['lng'];
		}
		if ( '' !== $vendor['address'] ) {
			$merchant['pickup_address'] = mb_substr( $vendor['address'], 0, 300 );
		}
		return $merchant;
	}

	public static function apply( $payload, $order ) {
		if ( ! self::enabled() || is_wp_error( $payload ) ) {
			return $payload;
		}
		$merchant = self::merchant_for_order( $order );
		if ( is_wp_error( $merchant ) ) {
			return $merchant;
		}
		if ( ! is_array( $merchant ) || empty( $merchant['reference'] ) ) {
			return $payload;
		}
		$payload['merchant'] = $merchant;
		if ( 'store' !== $merchant['reference'] ) {
			unset( $payload['sender_name'] );
		}
		if ( isset( $merchant['pickup_lat'] ) ) {
			foreach ( self::ORIGIN_KEYS as $key ) {
				unset( $payload[ $key ] );
			}
			unset( $payload['sender_phone'] );
		}
		return $payload;
	}
}
