<?php
/**
 * Type column on the Chronicles list in wp-admin: Full, Probationary or Satellite (with its parent chronicle).
 */

defined( 'ABSPATH' ) || exit;

add_filter( 'manage_owbn_chronicle_posts_columns', 'owbn_chronicle_type_add_column', 20 );
add_action( 'manage_owbn_chronicle_posts_custom_column', 'owbn_chronicle_type_render_column', 10, 2 );

/**
 * Adds the Type column right after the title.
 *
 * @param array $columns List table columns.
 * @return array
 */
function owbn_chronicle_type_add_column( array $columns ): array {
	$new = array();
	foreach ( $columns as $key => $label ) {
		$new[ $key ] = $label;
		if ( 'title' === $key ) {
			$new['owbn_chronicle_type'] = __( 'Type', 'owbn-chronicle-manager' );
		}
	}
	if ( ! isset( $new['owbn_chronicle_type'] ) ) {
		$new['owbn_chronicle_type'] = __( 'Type', 'owbn-chronicle-manager' );
	}
	return $new;
}

/**
 * Whether a stored yes/no chronicle flag is on.
 *
 * @param mixed $value Stored meta value.
 * @return bool
 */
function owbn_chronicle_flag_is_on( $value ): bool {
	return in_array( strtolower( trim( (string) $value ) ), array( '1', 'true', 'on', 'yes' ), true );
}

/**
 * A chronicle's type: satellite when the satellite flag is on, otherwise probationary when that flag is on, otherwise full.
 *
 * @param int $post_id Chronicle post id.
 * @return array{type:string,label:string,parent:string} Type key (full, probationary, satellite, satellite-probationary), its label and the parent chronicle's title for a satellite.
 */
function owbn_chronicle_type_for( int $post_id ): array {
	$satellite   = owbn_chronicle_flag_is_on( get_post_meta( $post_id, 'chronicle_satellite', true ) );
	$probation   = owbn_chronicle_flag_is_on( get_post_meta( $post_id, 'chronicle_probationary', true ) );
	$parent_id   = $satellite ? (int) get_post_meta( $post_id, 'chronicle_parent', true ) : 0;
	$parent_name = $parent_id > 0 ? trim( (string) get_the_title( $parent_id ) ) : '';
	if ( $satellite && $probation ) {
		return array( 'type' => 'satellite-probationary', 'label' => __( 'Satellite (probationary)', 'owbn-chronicle-manager' ), 'parent' => $parent_name );
	}
	if ( $satellite ) {
		return array( 'type' => 'satellite', 'label' => __( 'Satellite', 'owbn-chronicle-manager' ), 'parent' => $parent_name );
	}
	if ( $probation ) {
		return array( 'type' => 'probationary', 'label' => __( 'Probationary', 'owbn-chronicle-manager' ), 'parent' => '' );
	}
	return array( 'type' => 'full', 'label' => __( 'Full', 'owbn-chronicle-manager' ), 'parent' => '' );
}

/**
 * Prints one chronicle's type in the Type column.
 *
 * @param string $column  Column key.
 * @param int    $post_id Chronicle post id.
 */
function owbn_chronicle_type_render_column( string $column, int $post_id ): void {
	if ( 'owbn_chronicle_type' !== $column ) {
		return;
	}
	$type = owbn_chronicle_type_for( $post_id );
	echo '<span class="owbn-chronicle-type owbn-chronicle-type--' . esc_attr( $type['type'] ) . '">' . esc_html( $type['label'] ) . '</span>';
	if ( '' !== $type['parent'] ) {
		echo '<br><span style="color:#646970;font-size:12px;">' . esc_html( sprintf( /* translators: %s: parent chronicle name */ __( 'of %s', 'owbn-chronicle-manager' ), $type['parent'] ) ) . '</span>';
	}
}
