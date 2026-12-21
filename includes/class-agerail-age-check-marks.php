<?php

defined( 'ABSPATH' ) || exit;

final class AgeRail_Age_Check_Marks {

	// Product: '' (same as its categories), 'always' or 'never'; and its own age or ''.
	const PRODUCT     = '_agerail_age_check';
	const PRODUCT_AGE = '_agerail_age_check_age';

	// Category: '1' when its products are age-restricted; and its age or ''.
	const CATEGORY     = 'agerail_age_check';
	const CATEGORY_AGE = 'agerail_age_check_age';

	public static function register(): void {
		add_action( 'woocommerce_product_options_general_product_data', array( __CLASS__, 'product_fields' ) );
		add_action( 'woocommerce_admin_process_product_object', array( __CLASS__, 'save_product' ) );
		add_action( 'product_cat_add_form_fields', array( __CLASS__, 'new_category_fields' ) );
		add_action( 'product_cat_edit_form_fields', array( __CLASS__, 'category_fields' ) );
		add_action( 'created_product_cat', array( __CLASS__, 'save_category' ) );
		add_action( 'edited_product_cat', array( __CLASS__, 'save_category' ) );
	}

	/**
	 * The age a cart or an order needs: the highest among its lines, 0 when none is restricted.
	 * A line names its product by `product_id`, which for a variation is its parent, so a
	 * variation is marked through its parent and never slips past a mark.
	 *
	 * @param iterable $lines Cart items, or order items, which read the same through array access.
	 */
	public static function lines_age( iterable $lines ): int {
		$age = 0;
		foreach ( $lines as $line ) {
			$age = max( $age, self::product_age( (int) $line['product_id'] ) );
		}
		return $age;
	}

	/**
	 * A product is restricted by its own mark, a marked category or parent category, or "All
	 * products", unless it says "Never check". Its age is its own, else the highest among its
	 * marked categories, so a spirit in a beer category is not let through at the beer's age,
	 * else the shop's.
	 */
	public static function product_age( int $product ): int {
		$mark = get_post_meta( $product, self::PRODUCT, true );
		if ( 'never' === $mark ) {
			return 0;
		}
		$settings   = AgeRail_Age_Check_Settings::get();
		$categories = self::category_ages( $product );
		if ( 'always' !== $mark && ! $categories && 'all' !== $settings['scope'] ) {
			return 0;
		}
		$own      = (int) get_post_meta( $product, self::PRODUCT_AGE, true );
		$category = $categories ? max( $categories ) : 0;
		if ( $own ) {
			return $own;
		}
		return $category ? $category : (int) $settings['age'];
	}

	public static function anything_marked(): bool {
		// WooCommerce sorts categories by a meta key of its own, which WooCommerce 9.9 writes over a
		// `meta_key` argument; a clause of `meta_query` stays beside it.
		$categories = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => false,
				'fields'     => 'ids',
				'number'     => 1,
				'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					array(
						'key'   => self::CATEGORY,
						'value' => '1',
					),
				),
			)
		);
		$products   = get_posts(
			array(
				'post_type'   => 'product',
				'post_status' => 'any',
				'fields'      => 'ids',
				'numberposts' => 1,
				'meta_key'    => self::PRODUCT, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'  => 'always', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			)
		);
		return (bool) $categories || (bool) $products;
	}

	public static function product_fields(): void {
		woocommerce_wp_select(
			array(
				'id'      => self::PRODUCT,
				'label'   => __( 'Age check', 'agerail-age-check' ),
				'options' => array(
					''       => __( 'Same as its categories', 'agerail-age-check' ),
					'always' => __( 'Always check', 'agerail-age-check' ),
					'never'  => __( 'Never check', 'agerail-age-check' ),
				),
			)
		);
		woocommerce_wp_text_input(
			array(
				'id'                => self::PRODUCT_AGE,
				'label'             => __( 'Minimum age', 'agerail-age-check' ),
				'type'              => 'number',
				'custom_attributes' => array(
					'min' => 13,
					'max' => 99,
				),
			)
		);
	}

	// WooCommerce checks the product form's nonce and the user's right to edit before this runs.
	public static function save_product( WC_Product $product ): void {
		$mark = sanitize_key( wp_unslash( $_POST[ self::PRODUCT ] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$product->update_meta_data( self::PRODUCT, in_array( $mark, array( 'always', 'never' ), true ) ? $mark : '' );
		$product->update_meta_data( self::PRODUCT_AGE, self::posted_age( self::PRODUCT_AGE ) );
	}

	public static function new_category_fields(): void {
		?>
		<div class="form-field">
			<label><input type="checkbox" name="<?php echo esc_attr( self::CATEGORY ); ?>" value="1"> <?php esc_html_e( 'Products in this category are age-restricted', 'agerail-age-check' ); ?></label>
		</div>
		<div class="form-field">
			<label for="agerail-age-check-category-age"><?php esc_html_e( 'Minimum age', 'agerail-age-check' ); ?></label>
			<input type="number" id="agerail-age-check-category-age" name="<?php echo esc_attr( self::CATEGORY_AGE ); ?>" min="13" max="99">
		</div>
		<?php
	}

	public static function category_fields( WP_Term $term ): void {
		?>
		<tr class="form-field">
			<th scope="row"><?php esc_html_e( 'Age check', 'agerail-age-check' ); ?></th>
			<td><label><input type="checkbox" name="<?php echo esc_attr( self::CATEGORY ); ?>" value="1" <?php checked( '1', get_term_meta( $term->term_id, self::CATEGORY, true ) ); ?>> <?php esc_html_e( 'Products in this category are age-restricted', 'agerail-age-check' ); ?></label></td>
		</tr>
		<tr class="form-field">
			<th scope="row"><label for="agerail-age-check-category-age"><?php esc_html_e( 'Minimum age', 'agerail-age-check' ); ?></label></th>
			<td><input type="number" id="agerail-age-check-category-age" name="<?php echo esc_attr( self::CATEGORY_AGE ); ?>" min="13" max="99" value="<?php echo esc_attr( get_term_meta( $term->term_id, self::CATEGORY_AGE, true ) ); ?>"></td>
		</tr>
		<?php
	}

	// WordPress checks the category form's nonce before this runs. Quick edit posts neither
	// field, and must not clear a mark.
	public static function save_category( int $term_id ): void {
		// phpcs:disable WordPress.Security.NonceVerification.Missing
		if ( ! isset( $_POST[ self::CATEGORY_AGE ] ) ) {
			return;
		}
		update_term_meta( $term_id, self::CATEGORY, empty( $_POST[ self::CATEGORY ] ) ? '' : '1' );
		update_term_meta( $term_id, self::CATEGORY_AGE, self::posted_age( self::CATEGORY_AGE ) );
		// phpcs:enable
	}

	/**
	 * @return int[] The age of each marked category of the product, its own or a parent, by id;
	 *               the shop's minimum age where the category sets none, so a lower age on
	 *               another category never wins over it.
	 */
	private static function category_ages( int $product ): array {
		$ages = array();
		foreach ( wc_get_product_cat_ids( $product ) as $term ) {
			foreach ( array_merge( array( $term ), get_ancestors( $term, 'product_cat', 'taxonomy' ) ) as $category ) {
				if ( get_term_meta( $category, self::CATEGORY, true ) ) {
					$age               = (int) get_term_meta( $category, self::CATEGORY_AGE, true );
					$ages[ $category ] = $age ? $age : (int) AgeRail_Age_Check_Settings::get()['age'];
				}
			}
		}
		return $ages;
	}

	/**
	 * An age the API accepts, or '' for none.
	 *
	 * @return int|string
	 */
	private static function posted_age( string $name ) {
		$age = absint( wp_unslash( $_POST[ $name ] ?? 0 ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		return $age >= 13 && $age <= 99 ? $age : '';
	}
}
