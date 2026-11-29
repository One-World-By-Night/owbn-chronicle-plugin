<?php
/**
 * Payment history on a chronicle's public detail page. Reads the chronicle's payments from council.owbn.net's
 * owbn-dues plugin over the key-protected REST call the dues status box uses, cached briefly, and draws them as the
 * last section of the page. Shows the year, status, amount and date paid; payer, PayPal numbers and notes never reach
 * this site.
 */

defined( 'ABSPATH' ) || exit;

add_filter( 'owc_chronicle_detail_bottom', 'owbn_dues_history_section', 10, 2 );

/**
 * Keeps only well-formed public rows from council's reply.
 *
 * @param array $rows Rows as council sent them.
 * @return array<int,array{year:int,status:string,amount_paid:float,currency:string,paid_on:string}>
 */
function owbn_dues_history_clean( array $rows ): array {
	$allowed = array( 'paid', 'waived', 'pending', 'partial' );
	$out     = array();
	foreach ( $rows as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$year   = (int) ( $row['year'] ?? 0 );
		$status = (string) ( $row['status'] ?? '' );
		if ( $year < 1990 || $year > 2200 || ! in_array( $status, $allowed, true ) ) {
			continue;
		}
		$currency = strtoupper( (string) ( $row['currency'] ?? '' ) );
		$paid_on  = (string) ( $row['paid_on'] ?? '' );
		$out[]    = array(
			'year'        => $year,
			'status'      => $status,
			'amount_paid' => max( 0.0, (float) ( $row['amount_paid'] ?? 0 ) ),
			'currency'    => 1 === preg_match( '/^[A-Z]{3}$/', $currency ) ? $currency : 'USD',
			'paid_on'     => 1 === preg_match( '/^\d{4}-\d{2}-\d{2}$/', $paid_on ) ? $paid_on : '',
		);
	}
	return $out;
}

/**
 * Fetches and caches a chronicle's payment history from council.owbn.net.
 *
 * @param string $slug Chronicle slug.
 * @return array|null Rows (possibly none), or null when this site holds no key or council can't be reached.
 */
function owbn_dues_history_fetch( string $slug ) {
	$key = trim( (string) get_option( 'owbn_dues_remote_api_key', '' ) );
	if ( '' === $key || '' === $slug ) {
		return null;
	}
	$cache_key = 'owbn_dues_history_' . $slug;
	$cached    = get_transient( $cache_key );
	if ( is_array( $cached ) ) {
		return $cached;
	}
	if ( false !== get_transient( $cache_key . '_down' ) ) {
		return null;
	}

	$response = wp_remote_get( 'https://council.owbn.net/wp-json/owbn-dues/v1/history?slug=' . rawurlencode( $slug ), array(
		'timeout' => 4,
		'headers' => array( 'x-api-key' => $key ),
	) );
	$data = ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) )
		? null
		: json_decode( wp_remote_retrieve_body( $response ), true );
	if ( ! is_array( $data ) || ! isset( $data['history'] ) || ! is_array( $data['history'] ) ) {
		set_transient( $cache_key . '_down', 1, MINUTE_IN_SECONDS );
		return null;
	}

	$rows = owbn_dues_history_clean( $data['history'] );
	set_transient( $cache_key, $rows, 5 * MINUTE_IN_SECONDS );
	return $rows;
}

/**
 * Label and colour for one row's status.
 *
 * @return array{0:string,1:string} Label and colour.
 */
function owbn_dues_history_status_label( string $status ): array {
	switch ( $status ) {
		case 'waived':
			return array( __( 'Waived', 'owbn-chronicle-manager' ), '#1e6b2f' );
		case 'pending':
			return array( __( 'Payment pending', 'owbn-chronicle-manager' ), '#8a5a00' );
		case 'partial':
			return array( __( 'Partly paid', 'owbn-chronicle-manager' ), '#8a5a00' );
		default:
			return array( __( 'Paid', 'owbn-chronicle-manager' ), '#1e6b2f' );
	}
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
	$rows = owbn_dues_history_fetch( $slug );
	if ( null === $rows ) {
		return $html;
	}
	if ( function_exists( 'owc_enqueue_vote_history_style' ) ) {
		owc_enqueue_vote_history_style();
	}

	ob_start();
	?>
	<div id="owc-payment-history" class="owc-vote-history owc-payment-history">
		<h2><?php esc_html_e( 'Payment History', 'owbn-chronicle-manager' ); ?></h2>
		<?php if ( empty( $rows ) ) : ?>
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
					<?php foreach ( $rows as $row ) : ?>
						<?php
						list( $label, $color ) = owbn_dues_history_status_label( $row['status'] );
						$amount = $row['amount_paid'] > 0 ? number_format_i18n( $row['amount_paid'], 2 ) . ' ' . $row['currency'] : '—';
						$date   = '' !== $row['paid_on'] ? mysql2date( get_option( 'date_format' ), $row['paid_on'] . ' 12:00:00' ) : '—';
						?>
						<tr>
							<td class="owc-vote-table__title" data-label="<?php esc_attr_e( 'Year', 'owbn-chronicle-manager' ); ?>"><?php echo esc_html( (string) $row['year'] ); ?></td>
							<td data-label="<?php esc_attr_e( 'Status', 'owbn-chronicle-manager' ); ?>"><span style="color:<?php echo esc_attr( $color ); ?>;font-weight:600;"><?php echo esc_html( $label ); ?></span></td>
							<td data-label="<?php esc_attr_e( 'Amount', 'owbn-chronicle-manager' ); ?>"><?php echo esc_html( $amount ); ?></td>
							<td class="owc-vote-table__date" data-label="<?php esc_attr_e( 'Date paid', 'owbn-chronicle-manager' ); ?>"><?php echo esc_html( $date ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>
	</div>
	<?php
	return $html . ob_get_clean();
}
