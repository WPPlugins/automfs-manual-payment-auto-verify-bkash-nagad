<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap acbn-mfs-admin-page">
	<div class="acbn-apple-header">
		<div>
			<h1>Transaction Logs</h1>
			<p class="acbn-apple-subtitle">Browse all incoming bKash and Nagad SMS transactions received through the AutoMFS webhook.</p>
		</div>
	</div>

	<?php if ( $date_filter_error ) : ?>
		<div class="acbn-apple-notice acbn-apple-notice-warning"><span>The invalid date input or date range was ignored. Enter valid dates with the start date on or before the end date.</span></div>
	<?php endif; ?>

	<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="acbn-log-filters">
		<input type="hidden" name="page" value="acbn-mfs-transactions" />
		<label>
			<span>Gateway</span>
			<select name="provider" class="acbn-apple-select">
				<option value="" <?php selected( $selected_provider, '' ); ?>>All gateways</option>
				<option value="bkash" <?php selected( $selected_provider, 'bkash' ); ?>>bKash</option>
				<option value="nagad" <?php selected( $selected_provider, 'nagad' ); ?>>Nagad</option>
				<option value="unknown" <?php selected( $selected_provider, 'unknown' ); ?>>Unknown / Unparsed</option>
			</select>
		</label>
		<label>
			<span>Match status</span>
			<select name="status" class="acbn-apple-select">
				<option value="" <?php selected( $selected_status, '' ); ?>>All statuses</option>
				<option value="matched" <?php selected( $selected_status, 'matched' ); ?>>Matched &amp; Used</option>
				<option value="unused" <?php selected( $selected_status, 'unused' ); ?>>Unused / Waiting</option>
			</select>
		</label>
		<label>
			<span>Search</span>
			<input type="search" name="search" class="acbn-apple-input" value="<?php echo esc_attr( $search ); ?>" placeholder="TrxID, sender, or order ID" />
		</label>
		<label>
			<span>From date</span>
			<input type="date" name="date_from" class="acbn-apple-input" value="<?php echo esc_attr( $date_from ); ?>" />
		</label>
		<label>
			<span>To date</span>
			<input type="date" name="date_to" class="acbn-apple-input" value="<?php echo esc_attr( $date_to ); ?>" />
		</label>
		<div class="acbn-log-filter-actions">
			<button type="submit" class="acbn-apple-btn acbn-apple-btn-primary">Filter Logs</button>
			<a class="acbn-apple-btn acbn-apple-btn-secondary" href="<?php echo esc_url( admin_url( 'admin.php?page=acbn-mfs-transactions' ) ); ?>">Clear Filters</a>
		</div>
	</form>

	<div class="acbn-apple-card">
		<p class="acbn-log-summary">
			<?php if ( $total_records ) : ?>
				Showing <?php echo esc_html( number_format_i18n( $first_record ) ); ?>&ndash;<?php echo esc_html( number_format_i18n( $last_record ) ); ?> of <?php echo esc_html( number_format_i18n( $total_records ) ); ?> transactions
			<?php else : ?>
				No transactions found.
			<?php endif; ?>
		</p>

		<div class="acbn-device-table-wrap">
			<table class="acbn-apple-table">
				<thead>
					<tr>
						<th>ID</th>
						<th>Gateway</th>
						<th>Sender Number</th>
						<th>Transaction ID</th>
						<th>Amount (Tk)</th>
						<th>Match Status</th>
						<th>Order</th>
						<th>Received At</th>
						<th>SMS Message</th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $logs ) ) : ?>
						<tr><td colspan="9" style="color:#6e6e73; text-align:center; padding:28px 12px;">No transactions match the selected filters.</td></tr>
					<?php else : ?>
						<?php foreach ( $logs as $acbn_log ) : ?>
							<?php $acbn_provider = ! empty( $acbn_log->provider ) ? $acbn_log->provider : 'bkash'; ?>
							<tr>
								<td><?php echo esc_html( $acbn_log->id ); ?></td>
								<td>
									<span class="acbn-log-provider acbn-log-provider-<?php echo esc_attr( $acbn_provider ); ?>">
										<?php echo esc_html( strtoupper( $acbn_provider ) ); ?>
									</span>
								</td>
								<td>
									<?php if ( ! empty( $acbn_log->sender_number ) ) : ?>
										<code><?php echo esc_html( $acbn_log->sender_number ); ?></code>
									<?php else : ?>
										&mdash;
									<?php endif; ?>
								</td>
								<td>
									<?php if ( ! empty( $acbn_log->trx_id ) ) : ?>
										<strong><code><?php echo esc_html( $acbn_log->trx_id ); ?></code></strong>
									<?php else : ?>
										&mdash;
									<?php endif; ?>
								</td>
								<td><strong><?php echo esc_html( number_format_i18n( (float) $acbn_log->amount, 2 ) ); ?></strong></td>
								<td>
									<?php if ( $acbn_log->is_used ) : ?>
										<span class="acbn-log-status acbn-log-status-matched">Matched &amp; Used</span>
									<?php else : ?>
										<span class="acbn-log-status acbn-log-status-unused">Unused / Waiting</span>
									<?php endif; ?>
								</td>
								<td>
									<?php if ( ! empty( $acbn_log->order_id ) ) : ?>
										<a href="<?php echo esc_url( admin_url( 'post.php?post=' . absint( $acbn_log->order_id ) . '&action=edit' ) ); ?>" class="acbn-apple-btn acbn-apple-btn-secondary" style="min-height:28px; padding:4px 10px; font-size:12px;">#<?php echo esc_html( $acbn_log->order_id ); ?></a>
									<?php else : ?>
										&mdash;
									<?php endif; ?>
								</td>
								<td style="color:#6e6e73; white-space:nowrap;"><?php echo esc_html( $acbn_log->created_at ); ?></td>
								<td>
									<details>
										<summary style="cursor:pointer; color:#0071e3; font-weight:600; font-size:12.5px;">View SMS</summary>
										<pre class="acbn-log-message"><?php echo esc_html( $acbn_log->raw_message ); ?></pre>
									</details>
								</td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>
		</div>

		<?php if ( $pagination ) : ?>
			<div class="acbn-apple-pagination" style="margin-top:18px;">
				<?php echo wp_kses_post( $pagination ); ?>
			</div>
		<?php endif; ?>
	</div>
</div>
