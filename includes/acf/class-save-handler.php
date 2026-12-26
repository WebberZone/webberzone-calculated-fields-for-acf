<?php
/**
 * Calculation on save and after programmatic updates.
 *
 * @package WebberZone_Calculated_Fields
 */

declare(strict_types=1);

namespace WebberZone\Calculated_Fields\ACF;

// If this file is called directly, abort.
if ( ! defined( 'ABSPATH' ) ) {
	die;
}

/**
 * Keeps stored formula values current.
 *
 * On a form save results are worked out before ACF writes at priority 10, so later
 * priority 10 hooks see them. Programmatic updates only mark the object; once the
 * writes have finished, formulas whose result they changed are stored, when a value
 * is next read or at the end of the request.
 *
 * @since 1.0.0
 */
class Save_Handler {

	/**
	 * Results of the current form save, by ACF post ID then meta name.
	 *
	 * @since 1.0.0
	 *
	 * @var array
	 */
	private array $pending = array();

	/**
	 * Objects needing recalculation, by "blog|post_id".
	 *
	 * @since 1.0.0
	 *
	 * @var array<string, array{blog: int, post_id: int|string, before: array|null, always: string[], now: string}>
	 */
	private array $dirty = array();

	/**
	 * Values ACF has begun to write and not yet stored, as "post_id|name".
	 *
	 * @since 1.0.0
	 *
	 * @var string[]
	 */
	private array $writing = array();

	/**
	 * Register hooks.
	 *
	 * @since 1.0.0
	 */
	public function register(): void {
		add_action( 'acf/save_post', array( $this, 'before_save' ), 9 );
		add_action( 'acf/save_post', array( $this, 'after_save' ), 11 );
		add_filter( 'acf/update_value', array( $this, 'enter_update' ), -1000, 3 );
		add_filter( 'acf/update_value', array( $this, 'leave_update' ), PHP_INT_MAX, 3 );
		add_action( 'acf/delete_value', array( $this, 'deleting' ), 10, 3 );
		add_filter( 'acf/pre_update_metadata', array( $this, 'written' ), PHP_INT_MAX, 5 );
		add_filter( 'acf/pre_delete_metadata', array( $this, 'removed' ), PHP_INT_MAX, 4 );
		add_action( 'wzcf_before_read', array( $this, 'flush_object' ) );
		add_filter( 'acf/pre_load_value', array( $this, 'before_load' ), 1, 2 );
		add_action( 'shutdown', array( $this, 'flush_all' ), 5 );
	}

	/**
	 * Calculate from the submitted form before ACF stores it.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $post_id ACF post ID.
	 */
	public function before_save( $post_id ): void {
		// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- ACF verifies its nonce and runs kses before this hook; values are only used as operands.
		if ( ( ! $this->handles( $post_id ) && ! $this->preview_parent( $post_id ) ) || empty( $_POST['acf'] ) || ! is_array( $_POST['acf'] ) ) {
			return;
		}
		$submitted = wp_unslash( $_POST['acf'] );
		$paged     = ! isset( $_POST['_acf_form'] );
		// phpcs:enable

		// A classic editor preview saves to an autosave; calculate it over the post's own values.
		$source  = $this->preview_parent( $post_id );
		$results = array();
		foreach ( Calculator::calculate( $source ? $source : $post_id, $submitted, $paged ) as $cell ) {
			if ( $cell->unavailable ) {
				Calculator::log( $post_id, $cell );
				// Read under the row's old name, and never fall back to what the browser sent.
				$stored                 = acf_get_metadata_by_field( $source ? $source : $post_id, array( 'name' => $cell->field['wzcf_from'] ?? $cell->name ) );
				$results[ $cell->name ] = $stored ?? '';
				continue;
			}
			$results[ $cell->name ] = $cell->value;
			if ( ! $cell->kept && empty( $cell->field['wzcf_posted'] ) && empty( $cell->field['wzcf_parents'] ) ) {
				Calculator::write( $post_id, $cell );
			}
		}
		$this->pending[ (string) $post_id ] = $results;
	}

	/**
	 * Correct anything the submitted form could not show, such as hidden fields.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $post_id ACF post ID.
	 */
	public function after_save( $post_id ): void {
		if ( ! is_int( $post_id ) && ! is_string( $post_id ) ) {
			return;
		}
		unset( $this->pending[ (string) $post_id ] );
		if ( ! $this->handles( $post_id ) ) {
			return;
		}
		unset( $this->dirty[ $this->id( $post_id ) ] );
		Calculator::recalculate( $post_id );
	}

	/**
	 * Note a value about to be written, while the old one can still be read.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $value   Value.
	 * @param mixed $post_id ACF post ID.
	 * @param mixed $field   Field.
	 * @return mixed
	 */
	public function enter_update( $value, $post_id, $field ) {
		if ( ! Calculator::is_writing() && is_array( $field ) && $this->handles( $post_id ) ) {
			// Listed first: the snapshot reads other objects, which must not flush before this write.
			$this->writing[] = $post_id . '|' . $field['name'];
			$this->mark( $post_id, $field );
		}

		return $value;
	}

	/**
	 * Keep formula fields at their calculated or stored values.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $value   Value.
	 * @param mixed $post_id ACF post ID.
	 * @param mixed $field   Field.
	 * @return mixed
	 */
	public function leave_update( $value, $post_id, $field ) {
		if ( Calculator::is_writing() || ! is_scalar( $post_id ) || ! is_array( $field ) || '' === Schema::formula( $field ) ) {
			return $value;
		}
		if ( isset( $this->pending[ (string) $post_id ][ $field['name'] ] ) ) {
			return wp_slash( $this->pending[ (string) $post_id ][ $field['name'] ] );
		}

		if ( ! $this->handles( $post_id ) ) {
			return $value;
		}
		// Rows are rewritten by position, so the incoming value is the row's own and the stored one may not be.
		if ( $this->in_row_rewrite( $post_id, (string) $field['name'] ) ) {
			return null === $value ? '' : $value;
		}
		// With every input blank there is nothing to calculate, so a value entered by hand is stored.
		foreach ( Calculator::calculate( $post_id ) as $cell ) {
			if ( null !== $value && $cell->name === $field['name'] && $cell->kept ) {
				return $value;
			}
		}
		// Otherwise a programmatic value never replaces the stored result; recalculation does, when it can.
		$stored = acf_get_metadata_by_field( $post_id, array( 'name' => $field['name'] ) );

		return null === $stored ? '' : wp_slash( $stored );
	}

	/**
	 * Is this write part of a repeater or flexible content field being rewritten?
	 *
	 * @since 1.0.0
	 *
	 * @param int|string $post_id ACF post ID.
	 * @param string     $name    Meta name being written.
	 * @return bool
	 */
	private function in_row_rewrite( $post_id, string $name ): bool {
		foreach ( $this->writing as $write ) {
			list( $owner, $parent ) = explode( '|', $write, 2 );
			if ( (string) $post_id === $owner && preg_match( '/^' . preg_quote( $parent, '/' ) . '_\d+_/', $name ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Note a value about to be deleted.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $post_id ACF post ID.
	 * @param mixed $name    Meta name.
	 * @param mixed $field   Field.
	 */
	public function deleting( $post_id, $name = '', $field = array() ): void {
		if ( ! Calculator::is_writing() && is_array( $field ) && $this->handles( $post_id ) ) {
			// A deletion that follows an update is already listed.
			$write = $post_id . '|' . $field['name'];
			if ( ! in_array( $write, $this->writing, true ) ) {
				$this->writing[] = $write;
			}
			$this->mark( $post_id, $field );
		}
	}

	/**
	 * ACF writes the field reference after the value, so the value is now stored.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed  $pre     Short-circuit value, passed through.
	 * @param mixed  $post_id ACF post ID.
	 * @param string $name    Meta name.
	 * @param mixed  $value   Value.
	 * @param bool   $hidden  Writing the reference.
	 * @return mixed
	 */
	public function written( $pre, $post_id, $name, $value, $hidden ) {
		if ( $hidden ) {
			$this->finished( $post_id . '|' . $name );
		}

		return $pre;
	}

	/**
	 * The same for a deletion.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed  $pre     Short-circuit value, passed through.
	 * @param mixed  $post_id ACF post ID.
	 * @param string $name    Meta name.
	 * @param bool   $hidden  Deleting the reference.
	 * @return mixed
	 */
	public function removed( $pre, $post_id, $name, $hidden ) {
		if ( $hidden ) {
			$this->finished( $post_id . '|' . $name );
		}

		return $pre;
	}

	/**
	 * Recalculate before a changed object is read.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $pre     Short-circuit value, passed through.
	 * @param mixed $post_id ACF post ID.
	 * @return mixed
	 */
	public function before_load( $pre, $post_id ) {
		if ( $this->dirty && ! Calculator::is_writing() ) {
			$this->flush_object( $post_id );
		}

		return $pre;
	}

	/**
	 * Recalculate one object if it has changed and nothing is still being written.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $post_id ACF post ID.
	 */
	public function flush_object( $post_id ): void {
		if ( ! $this->writing && is_scalar( $post_id ) ) {
			$this->flush( $this->id( $post_id ) );
		}
	}

	/**
	 * Recalculate every changed object.
	 *
	 * @since 1.0.0
	 */
	public function flush_all(): void {
		$this->writing = array();
		foreach ( array_keys( $this->dirty ) as $id ) {
			$this->flush( $id );
		}
	}

	/**
	 * Remember a change to an object.
	 *
	 * @since 1.0.0
	 *
	 * @param int|string $post_id ACF post ID.
	 * @param array      $field   Field changing.
	 */
	private function mark( $post_id, array $field ): void {
		$id = $this->id( $post_id );
		if ( ! isset( $this->dirty[ $id ] ) ) {
			$before = null;
			$now    = current_time( 'mysql' );
			// A form save recalculates everything, so needs no comparison.
			if ( ! isset( $this->pending[ (string) $post_id ] ) ) {
				$before = array();
				foreach ( Calculator::calculate( $post_id, null, false, false, $now ) as $cell ) {
					if ( ! $cell->unavailable ) {
						$before[ $cell->name ] = $cell->value;
					}
				}
			}
			$this->dirty[ $id ] = array(
				'blog'    => get_current_blog_id(),
				'post_id' => $post_id,
				'before'  => $before,
				'always'  => array(),
				'now'     => $now,
			);
		}
		if ( '' !== Schema::formula( $field ) ) {
			$this->dirty[ $id ]['always'][] = (string) $field['name'];
		}
	}

	/**
	 * Drop a finished write.
	 *
	 * @since 1.0.0
	 *
	 * @param string $write Entry in the writing list.
	 */
	private function finished( string $write ): void {
		$keys = array_keys( $this->writing, $write, true );
		if ( $keys ) {
			// Anything begun after it and never stored was abandoned.
			$this->writing = array_slice( $this->writing, 0, (int) end( $keys ) );
		}
	}

	/**
	 * Recalculate one changed object.
	 *
	 * @since 1.0.0
	 *
	 * @param string $id Key in the dirty list.
	 */
	private function flush( string $id ): void {
		if ( ! isset( $this->dirty[ $id ] ) ) {
			return;
		}
		$entry = $this->dirty[ $id ];
		// Removed first, so formulas that read each other's objects cannot recurse.
		unset( $this->dirty[ $id ] );

		$switch = is_multisite() && get_current_blog_id() !== $entry['blog'];
		if ( $switch ) {
			switch_to_blog( $entry['blog'] );
		}
		$decoded = acf_decode_post_id( $entry['post_id'] );
		if ( 'post' !== $decoded['type'] || get_post( (int) $decoded['id'] ) ) {
			Calculator::recalculate( $entry['post_id'], false, $entry['before'], $entry['always'], $entry['now'] );
		}
		if ( $switch ) {
			restore_current_blog();
		}
	}

	/**
	 * Key for the dirty list.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $post_id ACF post ID.
	 * @return string
	 */
	private function id( $post_id ): string {
		return get_current_blog_id() . '|' . $post_id;
	}

	/**
	 * The post being previewed, when saving its classic editor preview autosave.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $post_id ACF post ID.
	 * @return int Zero when this is not a preview save.
	 */
	private function preview_parent( $post_id ): int {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Only compared; ACF verifies the nonce before saving.
		if ( ! is_numeric( $post_id ) || ! isset( $_POST['wp-preview'] ) || 'dopreview' !== $_POST['wp-preview'] || ! Schema::has_formulas() ) {
			return 0;
		}

		return (int) wp_is_post_revision( (int) $post_id );
	}

	/**
	 * Is this an object whose formulas are kept here?
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $post_id ACF post ID.
	 * @return bool
	 */
	private function handles( $post_id ): bool {
		if ( ! is_int( $post_id ) && ! is_string( $post_id ) ) {
			return false;
		}
		if ( ! $post_id || 0 === strpos( (string) $post_id, 'block_' ) || ( is_numeric( $post_id ) && wp_is_post_revision( (int) $post_id ) ) ) {
			return false;
		}

		return Schema::has_formulas();
	}
}
