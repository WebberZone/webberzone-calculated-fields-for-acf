<?php
/**
 * Cross-post, option and label values.
 *
 * @package WebberZone_Calculated_Fields
 */

declare(strict_types=1);

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception text is data, escaped where it is shown.

namespace WebberZone\Calculated_Fields\ACF;

// If this file is called directly, abort.
if ( ! defined( 'ABSPATH' ) ) {
	die;
}

use WebberZone\Calculated_Fields\Engine\Resolver;
use WebberZone\Calculated_Fields\Engine\Unavailable;
use WebberZone\Calculated_Fields\Engine\Value;

/**
 * Supplies ACF and post data from outside the current record. Never arbitrary meta or user data.
 *
 * @since 1.0.0
 */
class WP_Resolver extends Resolver {

	/**
	 * Current ACF post ID.
	 *
	 * @since 1.0.0
	 *
	 * @var int|string
	 */
	private $post_id;

	/**
	 * Choice labels by field name.
	 *
	 * @since 1.0.0
	 *
	 * @var array
	 */
	public array $labels = array();

	/**
	 * Values already read.
	 *
	 * @since 1.0.0
	 *
	 * @var array
	 */
	private array $cache = array();

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 *
	 * @param int|string $post_id ACF post ID.
	 */
	public function __construct( $post_id ) {
		$this->post_id = $post_id;
	}

	/**
	 * Follow related posts.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed  $ids    ID or IDs.
	 * @param string $member Field or property.
	 * @return mixed
	 * @throws Unavailable When there is no result.
	 */
	public function follow( $ids, string $member ) {
		$many = is_array( $ids );
		$out  = array();
		foreach ( Value::flatten( $ids ) as $id ) {
			$post = is_numeric( $id ) && (int) $id > 0 ? get_post( (int) $id ) : null;
			if ( ! $post ) {
				continue;
			}
			if ( ! $this->can_read( $post ) ) {
				throw new Unavailable( '%s', 0, "Post {$post->ID} may not be read." );
			}
			$value = $this->member_of( $post, $member );
			if ( is_array( $value ) && Value::is_list( $value ) ) {
				$out = array_merge( $out, $value );
			} else {
				$out[] = $value;
			}
		}

		if ( $many ) {
			return $out;
		}

		return $out ? ( 1 === count( $out ) ? $out[0] : $out ) : null;
	}

	/**
	 * A property of the current post.
	 *
	 * @since 1.0.0
	 *
	 * @param string $name id, title, date or author (the author's user ID).
	 * @return mixed
	 */
	public function post( string $name ) {
		$decoded = acf_decode_post_id( $this->post_id );
		$post    = 'post' === $decoded['type'] ? get_post( (int) $decoded['id'] ) : null;
		$map     = array(
			'id'     => 'ID',
			'title'  => 'post_title',
			'date'   => 'post_date',
			'author' => 'post_author',
		);
		if ( ! $post || ! isset( $map[ $name ] ) ) {
			return parent::post( $name );
		}
		$value = $post->{$map[ $name ]};

		return is_int( $value ) ? (float) $value : $value;
	}

	/**
	 * An ACF options page value.
	 *
	 * @since 1.0.0
	 *
	 * @param string $name Field name.
	 * @return mixed
	 */
	public function option( string $name ) {
		return $this->field_value( 'options', $name );
	}

	/**
	 * Label of a choice value.
	 *
	 * @since 1.0.0
	 *
	 * @param string $field Field name.
	 * @param mixed  $value Value.
	 * @return string
	 */
	public function label( string $field, $value ): string {
		$value = Value::to_string( $value );
		$label = $this->labels[ $field ][ $value ] ?? $value;

		return is_scalar( $label ) ? (string) $label : $value;
	}

	/**
	 * May formulas read this post?
	 *
	 * @since 1.0.0
	 *
	 * @param \WP_Post $post Post.
	 * @return bool
	 */
	private function can_read( \WP_Post $post ): bool {
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			return true;
		}
		if ( is_post_publicly_viewable( $post ) && '' === $post->post_password ) {
			return true;
		}

		return current_user_can( '' === $post->post_password ? 'read_post' : 'edit_post', $post->ID );
	}

	/**
	 * A listed property or an ACF field of a post.
	 *
	 * @since 1.0.0
	 *
	 * @param \WP_Post $post   Post.
	 * @param string   $member Name.
	 * @return mixed
	 */
	private function member_of( \WP_Post $post, string $member ) {
		switch ( $member ) {
			case 'ID':
				return (float) $post->ID;
			case 'post_title':
				return $post->post_title;
			case 'post_date':
				return $post->post_date;
			case 'permalink':
				return (string) get_permalink( $post );
		}

		return $this->field_value( $post->ID, $member );
	}

	/**
	 * Stored value of a named ACF field.
	 *
	 * @since 1.0.0
	 *
	 * @param int|string $post_id ACF post ID.
	 * @param string     $name    Field name.
	 * @return mixed
	 * @throws Unavailable When there is no result.
	 */
	private function field_value( $post_id, string $name ) {
		$key = get_current_blog_id() . ':' . $post_id . ':' . $name;
		if ( ! array_key_exists( $key, $this->cache ) ) {
			/**
			 * Fires before a formula reads another object, so its own pending formulas can be calculated.
			 *
			 * @since 1.0.0
			 *
			 * @param int|string $post_id ACF post ID.
			 */
			do_action( 'wzcf_before_read', $post_id );

			$reference = acf_get_metadata_by_field( $post_id, array( 'name' => $name ), true );
			$field     = $reference ? acf_get_field( $reference ) : null;
			if ( $field ) {
				$field['name']  = $name;
				$field['_name'] = $name;
			} else {
				foreach ( Schema::fields_for( $post_id ) as $candidate ) {
					if ( $candidate['_name'] === $name ) {
						$field = $candidate;
						break;
					}
				}
			}
			if ( ! $field ) {
				throw new Unavailable( '%s', 0, "No field '{$name}' on {$post_id}." );
			}
			$tree                = Tree::for_post( $post_id, false );
			$record              = $tree->record( array( $field ) );
			$this->labels        = $this->labels + $tree->labels;
			$this->cache[ $key ] = $record[ $name ] ?? null;
		}

		return $this->cache[ $key ];
	}
}
