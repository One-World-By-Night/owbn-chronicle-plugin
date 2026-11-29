<?php
/**
 * Payment History on a chronicle's public detail page. Reads the chronicle's dues status and payments through the same
 * cached, key-protected call the dues box on the edit screen uses, and draws it as the last section of the page: the
 * status block the box shows (paid through, the billing year and the two after it, last payment) and a table of past
 * payments. Payer, PayPal numbers and notes never reach this site.
 */

defined( 'ABSPATH' ) || exit;

add_filter( 'owc_chronicle_detail_bottom', 'owbn_dues_history_section', 10, 2 );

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
