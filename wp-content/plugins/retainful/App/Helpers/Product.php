<?php

namespace RTFL\App\Helpers;

defined( 'ABSPATH' ) || exit;

class Product {

	/**
	 * Resolve a product ID or object to a WC_Product instance.
	 * Short-circuits when the input is already a WC_Product to
	 * avoid redundant wc_get_product() lookups.
	 *
	 * @param int|WC_Product $product_or_id Product ID or object.
	 * @return WC_Product|null
	 */
	public static function resolveProduct( $product_or_id ) {
		if ( $product_or_id instanceof \WC_Product ) {
			return $product_or_id;
		}
		return Platform::getProduct( $product_or_id );
	}

	/**
	 * Get product category ids.
	 *
	 * @param int $product_id Product id.
	 *
	 * @return array
	 */
	public static function getProductCategoryIds( $product_id ) {
		if ( empty( $product_id ) ) {
			return [];
		}

		if ( function_exists( 'wc_get_product_term_ids' ) ) {
			return wc_get_product_term_ids( $product_id, 'product_cat' );
		}

		return [];
	}

	public static function getCreatedDate( $product_id_or_object ) {
		if ( ! $product_id_or_object ) {
			return null;
		}
		$product = Platform::getProduct( $product_id_or_object );
		if ( Util::isMethodExists( $product, 'get_date_created' ) ) {
			$date_created = $product->get_date_created();
			if ( $date_created ) {
				return apply_filters( 'rtfl_get_product_created_date', Platform::formatToIso8601( $date_created ), $product );
			}
		}

		return null;
	}

	public static function getProductType( $product_id_or_object ) {
		if ( ! $product_id_or_object ) {
			return null;
		}
		$product = Platform::getProduct( $product_id_or_object );
		if ( Util::isMethodExists( $product, 'get_type' ) ) {
			return apply_filters( 'rtfl_get_product_type', $product->get_type(), $product );
		}

		return null;
	}

	public static function getStatus( $product_id_or_object ) {
		if ( ! $product_id_or_object ) {
			return null;
		}
		$product = Platform::getProduct( $product_id_or_object );
		if ( Util::isMethodExists( $product, 'get_status' ) ) {
			return apply_filters( 'rtfl_get_product_status', $product->get_status(), $product );
		}

		return null;
	}

	public static function getProductTags( $product_id, $type = 'name' ) {
		if ( empty( $product_id ) || empty( $type ) || ! in_array( $type, [ 'name', 'slug', 'id' ] ) ) {
			return [];
		}
		$terms = get_the_terms( $product_id, 'product_tag' );

		return ( empty( $terms ) || is_wp_error( $terms ) ) ? [] : wp_list_pluck( $terms, $type );

	}

	public static function getDescription( $product_id_or_object ) {
		if ( ! $product_id_or_object ) {
			return null;
		}
		$product = Platform::getProduct( $product_id_or_object );
		if ( Util::isMethodExists( $product, 'get_description' ) ) {
			return apply_filters( 'rtfl_get_product_description', $product->get_description(), $product );
		}

		return null;
	}

	public static function getSlug( $product_id_or_object ) {
		if ( ! $product_id_or_object ) {
			return null;
		}
		$product = Platform::getProduct( $product_id_or_object );
		if ( Util::isMethodExists( $product, 'get_slug' ) ) {
			return apply_filters( 'rtfl_get_product_slug', $product->get_slug(), $product );
		}

		return null;
	}

	/**
	 * Get product name.
	 *
	 * @param mixed $product_id_or_object Product object or id.
	 *
	 * @return string|null
	 */
	public static function getName( $product_id_or_object ) {
		if ( ! $product_id_or_object ) {
			return null;
		}
		$product = Platform::getProduct( $product_id_or_object );
		if ( Util::isMethodExists( $product, 'get_name' ) ) {
			return apply_filters( 'rtfl_get_item_name', $product->get_name(), $product );
		}

		return null;
	}

	/**
	 * Get product image id.
	 *
	 * @param mixed $product_id_or_object Product object or id.
	 *
	 * @return int
	 */
	public static function getProductImageId( $product_id_or_object ) {
		if ( ! $product_id_or_object ) {
			return 0;
		}
		$product = Platform::getProduct( $product_id_or_object );
		if ( Util::isMethodExists( $product, 'get_image_id' ) ) {
			return $product->get_image_id();
		}

		return 0;
	}

	/**
	 * Get product image source.
	 *
	 * @param \WC_Product $product Product object.
	 *
	 * @return string
	 */
	public static function getProductImageSrc( $product ) {
		$image_id = self::getProductImageId( $product );
		if ( $image_id < 0 ) {
			return '';
		}
		$src = wp_get_attachment_image_src( $image_id, 'woocommerce_thumbnail' );

		$src = ! empty( $src ) ? $src : wc_placeholder_img_src();
		return apply_filters( 'rtfl_get_product_image_src', $src[0], $product );
	}

	/**
	 * Get product sku.
	 *
	 * @param mixed $product_id_or_object Product object or id.
	 *
	 * @return string|null
	 */
	public static function getSku( $product_id_or_object ) {
		if ( ! $product_id_or_object ) {
			return null;
		}
		$product = Platform::getProduct( $product_id_or_object );
		if ( Util::isMethodExists( $product, 'get_sku' ) ) {
			return $product->get_sku();
		}

		return null;
	}

	/**
	 * Get product category name.
	 *
	 * @param int $product_id Product id.
	 *
	 * @return array
	 */
	public static function getProductCategoryName( $product_id ) {
		if ( empty( $product_id ) ) {
			return [];
		}
		$terms = get_the_terms( $product_id, 'product_cat' );

		return ( empty( $terms ) || is_wp_error( $terms ) ) ? [] : wp_list_pluck( $terms, 'name' );
	}

	/**
	 * Get product.
	 *
	 * @param int|\WC_Product $product Product id or object.
	 *
	 * @return false|\WC_Product
	 */
	public static function getProduct( $product ) {
		if ( $product instanceof \WC_Product ) {
			return $product;
		}
		return function_exists( 'wc_get_product' ) ? wc_get_product( $product ) : false;
	}

	/**
	 * Get product url.
	 *
	 * @param mixed $product_id_or_object Product object or id.
	 *
	 * @return string
	 */
	public static function getProductUrl( $product_id_or_object ) {
		if ( empty( $product_id_or_object ) ) {
			return '';
		}
		$product = Platform::getProduct( $product_id_or_object );
		if ( Util::isMethodExists( $product, 'get_permalink' ) ) {
			return $product->get_permalink();
		}

		return '';
	}

	/**
	 * Get price including tax.
	 *
	 * @param \WC_Product $product Product object.
	 *
	 * @return float
	 */
	public static function getPriceIncludingTax( $product ) {
		$price = 0.0;
		if ( is_object( $product ) && function_exists( 'wc_get_price_including_tax' ) ) {
			$price = wc_get_price_including_tax( $product );
		}

		return $price;
	}

	/**
	 * Get price excluding tax.
	 *
	 * @param \WC_Product $product Product object.
	 *
	 * @return float
	 */
	public static function getPriceExcludingTax( $product ) {
		$price = 0.0;
		if ( is_object( $product ) && function_exists( 'wc_get_price_excluding_tax' ) ) {
			$price = wc_get_price_excluding_tax( $product );
		}

		return $price;
	}

	/**
	 * Get cart item price.
	 *
	 * @param mixed $product_id_or_object Product object or id.
	 *
	 * @return float
	 */
	public static function getPrice( $product_id_or_object ) {
		if ( ! $product_id_or_object ) {
			return 0.0;
		}
		$product = Platform::getProduct( $product_id_or_object );
		if ( Platform::isPriceExcludingTax() ) {
			$price = Product::getPriceExcludingTax( $product );
		} else {
			$price = Product::getPriceIncludingTax( $product );
		}

		return $price;
	}

	/**
	 * Get product title from a product object.
	 *
	 * @param mixed $product_id_or_object id of product or product object.
	 *
	 * @return null
	 */
	public static function getTitle( $product_id_or_object ) {
		if ( ! $product_id_or_object ) {
			return null;
		}
		$product = Platform::getProduct( $product_id_or_object );
		if ( Util::isMethodExists( $product, 'get_title' ) ) {
			return $product->get_title();
		}

		return null;
	}

	/**
	 * Get id from a Product object.
	 *
	 * @param \WC_Product $product product.
	 *
	 * @return null
	 */
	public static function getId( $product ) {
		if ( Util::isMethodExists( $product, 'get_id' ) ) {
			return $product->get_id();
		}

		return null;
	}

	/**
	 * Get variant id
	 *
	 * @param \WC_Product $product Product object
	 *
	 * @return int|null
	 */
	public static function getVariantId( $product ) {
		$parent_id = self::getParentId( $product );
		if ( $parent_id > 0 ) {
			return self::getId( $product );
		}

		// If it's not a variant product , return default variant id based on filter.
		if ( apply_filters( 'rtfl_send_default_variant_id', false ) ) {
			$children = self::getChildren( $product );
			if ( ! empty( $children ) ) {
				return $children[0];
			}
		}

		return 0;
	}

	public static function getParentId( $product_id_or_object ) {
		if ( ! $product_id_or_object ) {
			return null;
		}
		$product = Platform::getProduct( $product_id_or_object );
		if ( Util::isMethodExists( $product, 'get_parent_id' ) ) {
			return $product->get_parent_id();
		}

		return null;
	}

	public static function getChildren( $product_id_or_object ) {
		if ( ! $product_id_or_object ) {
			return [];
		}
		$product = Platform::getProduct( $product_id_or_object );
		if ( Util::isMethodExists( $product, 'get_children' ) ) {
			return $product->get_children();
		}

		return [];

	}

	/**
	 * get Product imageUril
	 *
	 * @param $product
	 *
	 * @return string|null
	 */
	public static function getProductImageUrl( $product ) {
		if ( ! $product ) {
			return null;
		}

		if ( Util::isMethodExists( $product, 'get_image_id' ) ) {
			$image_id = $product->get_image_id();
			if ( $image_id ) {
				$image_url = wp_get_attachment_image_url( $image_id, 'full' );
				if ( $image_url ) {
					return $image_url;
				}
			}
		}

		$parent_id = self::getParentId( $product );
		if ( $parent_id ) {
			$parent_product = Platform::getProduct( $parent_id );
			if ( $parent_product ) {
				return self::getProductImageUrl( $parent_product );
			}
		}

		return null;
	}

}