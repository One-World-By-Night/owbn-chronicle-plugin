<?php
/**
 * Payment History on a chronicle's public detail page. Reads the chronicle's dues status and payments through the same
 * cached, key-protected call the dues box on the edit screen uses, and draws it as the last section of the page: the
 * status block the box shows (paid through, the billing year and the two after it, last payment) and a table of past
 * payments. Payer, PayPal numbers and notes never reach this site. A site that shows chronicles from this one gets the
 * same section, drawn here, from the gateway route POST /owbn/v1/chronicles/{slug}/payment-history.
 */

defined( 'ABSPATH' ) || exit;

add_filter( 'owc_chronicle_detail_bottom', 'owbn_dues_history_section', 10, 2 );
add_action( 'rest_api_init', 'owbn_dues_history_register_route' );
add_filter( 'owbn_gateway_read_routes', 'owbn_dues_history_read_route' );
add_filter( 'style_loader_tag', 'owbn_dues_history_dark_tag', 10, 2 );

/**
 * Loads the stylesheet that keeps the status colours in dark mode, printed at once when the page head is already out.
 */
function owbn_dues_history_dark_style(): void {
	if ( ! wp_style_is( 'owc-payment-history-dark', 'registered' ) ) {
		wp_register_style(
			'owc-payment-history-dark',
			plugin_dir_url( dirname( __DIR__ ) ) . 'css/owc-payment-history-dark.css',
			array(),
			defined( 'OWBN_CM_VERSION' ) ? OWBN_CM_VERSION : false
		);
	}
	wp_enqueue_style( 'owc-payment-history-dark' );
	if ( did_action( 'wp_head' ) ) {
		wp_print_styles( 'owc-payment-history-dark' );
	}
}

/**
 * Marks the dark-mode stylesheet's link with the class wp-dark-mode-ignore, so WP Dark Mode does not rewrite it.
 *
 * @param string $tag    The link tag.
 * @param string $handle The stylesheet handle.
 * @return string
 */
function owbn_dues_history_dark_tag( $tag, $handle ) {
	if ( 'owc-payment-history-dark' !== $handle || false !== strpos( (string) $tag, 'wp-dark-mode-ignore' ) ) {
		return $tag;
	}
	return preg_replace( '/<link /', '<link class="wp-dark-mode-ignore" ', (string) $tag, 1 );
}

/**
 * Registers POST /owbn/v1/chronicles/{slug}/payment-history behind the gateway's own key check.
 */
function owbn_dues_history_register_route(): void {
	if ( ! function_exists( 'owbn_gateway_authenticate' ) ) {
		return;
	}
	register_rest_route(
		'owbn/v1',
		'/chronicles/(?P<slug>[a-z0-9\-]+)/payment-history',
		array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => 'owbn_dues_history_rest',
			'permission_callback' => 'owbn_gateway_authenticate',
			'args'                => array(
				'slug' => array(
					'required'          => true,
					'sanitize_callback' => 'sanitize_title',
				),
			),
		)
	);
}

/**
 * Opens the payment history route to read-only gateway keys: it carries only what the public chronicle page shows.
 *
 * @param array $patterns Route patterns a read-only key may call.
 * @return array
 */
function owbn_dues_history_read_route( $patterns ): array {
	$patterns   = (array) $patterns;
	$patterns[] = '#^/owbn/v1/chronicles/[a-z0-9\-]+/payment-history$#';
	return $patterns;
}

/**
 * Answers the payment history route: {"slug", "html"}, where html is the Payment History section exactly as this site
 * draws it on the chronicle's page, or '' when the dues status can't be read. 404 for a slug that is no chronicle here.
 *
 * @param WP_REST_Request $request The request.
 * @return WP_REST_Response
 */
function owbn_dues_history_rest( WP_REST_Request $request ): WP_REST_Response {
	$slug  = (string) $request->get_param( 'slug' );
	$found = '' !== $slug ? get_posts(
		array(
			'post_type'      => 'owbn_chronicle',
			'post_status'    => array( 'publish', 'decommissioned' ),
			'posts_per_page' => 1,
			'fields'         => 'ids',
			'meta_key'       => 'chronicle_slug',
			'meta_value'     => $slug,
		)
	) : array();
	if ( ! $found ) {
		return new WP_REST_Response( array( 'code' => 'not_found', 'message' => 'Chronicle not found.' ), 404 );
	}

	$response = new WP_REST_Response(
		array(
			'slug' => $slug,
			'html' => owbn_dues_history_section( '', array( 'slug' => $slug ) ),
		),
		200
	);
	$response->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0' );
	return $response;
}

/**
 * Draws the Payment History section after the vote history on a chronicle's detail page.
 *
 * @param string $html      Whatever was added before this section.
 * @param array  $chronicle The chronicle being shown.
 * @return string
 */
function owbn_dues_history_section( $html, $chronicle ): string {
	$html = (string) $html;
	$slug = is_array( $chronicle ) ? (string) ( $chronicle['slug'] ?? '' ) : '';
	if ( '' === $slug ) {
		return $html;
	}
	$status = owbn_dues_status_fetch( $slug );
	if ( null === $status ) {
		return $html;
	}
	if ( function_exists( 'owc_enqueue_vote_history_style' ) ) {
		owc_enqueue_vote_history_style();
	}
	owbn_dues_history_dark_style();
	$history = owbn_dues_status_history( $status );

	ob_start();
	?>
	<div id="owc-payment-history" class="owc-vote-history owc-payment-history">
		<h2><?php esc_html_e( 'Payment History', 'owbn-chronicle-manager' ); ?></h2>
		<?php owbn_dues_status_render_body( $status, true ); ?>
		<?php if ( null !== $history ) : ?>
			<h3><?php esc_html_e( 'Past payments', 'owbn-chronicle-manager' ); ?></h3>
			<?php if ( empty( $history ) ) : ?>
				<p><?php esc_html_e( 'No dues payments are on record for this chronicle yet.', 'owbn-chronicle-manager' ); ?></p>
			<?php else : ?>
				<table class="owc-vote-table">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Year', 'owbn-chronicle-manager' ); ?></th>
							<th><?php esc_html_e( 'Status', 'owbn-chronicle-manager' ); ?></th>
							<th><?php esc_html_e( 'Amount', 'owbn-chronicle-manager' ); ?></th>
							<th><?php esc_html_e( 'Date paid', 'owbn-chronicle-manager' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $history as $row ) : ?>
							<?php
							list( $label, $color ) = owbn_dues_status_year_label( $row['status'], false );
							$amount = $row['amount_paid'] > 0 ? number_format_i18n( $row['amount_paid'], 2 ) . ' ' . $row['currency'] : '—';
							$date   = '' !== $row['paid_on'] ? mysql2date( get_option( 'date_format' ), $row['paid_on'] . ' 12:00:00' ) : '—';
							?>
							<tr>
								<td class="owc-vote-table__title" data-label="<?php esc_attr_e( 'Year', 'owbn-chronicle-manager' ); ?>"><?php echo esc_html( (string) $row['year'] ); ?></td>
								<td data-label="<?php esc_attr_e( 'Status', 'owbn-chronicle-manager' ); ?>"><span style="color:<?php echo esc_attr( owbn_dues_status_public_color( $color ) ); ?>;font-weight:600;"><?php echo esc_html( $label ); ?></span></td>
								<td data-label="<?php esc_attr_e( 'Amount', 'owbn-chronicle-manager' ); ?>"><?php echo esc_html( $amount ); ?></td>
								<td class="owc-vote-table__date" data-label="<?php esc_attr_e( 'Date paid', 'owbn-chronicle-manager' ); ?>"><?php echo esc_html( $date ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		<?php endif; ?>
	</div>
	<?php
	return $html . ob_get_clean();
}
