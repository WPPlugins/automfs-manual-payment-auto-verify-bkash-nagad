<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap acbn-mfs-admin-page">
	<div class="acbn-apple-header">
		<div>
			<h1>Connected Devices</h1>
			<p class="acbn-apple-subtitle">Register up to <?php echo esc_html( ACBN_MFS_Core::MAX_REGISTERED_DEVICES ); ?> phones or SMS-forwarding devices. Each device uses its own token alongside the Webhook Secret Key.</p>
		</div>
	</div>

	<?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
	<?php if ( isset( $_GET['device_added'] ) ) : ?>
		<div class="acbn-apple-notice acbn-apple-notice-success"><span>Device added. Copy its device token into that device's webhook configuration.</span></div>
	<?php endif; ?>
	<?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
	<?php if ( isset( $_GET['device_removed'] ) ) : ?>
		<div class="acbn-apple-notice acbn-apple-notice-success"><span>Device removed. Its token can no longer send webhook requests.</span></div>
	<?php endif; ?>

	<section class="acbn-device-panel">
		<h2>Add a Device</h2>
		<?php if ( count( $devices ) < ACBN_MFS_Core::MAX_REGISTERED_DEVICES ) : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="acbn-device-add-form">
				<input type="hidden" name="action" value="acbn_mfs_add_device" />
				<?php wp_nonce_field( 'acbn_mfs_add_device_nonce' ); ?>
				<label for="acbn-device-name">Device Name</label>
				<input type="text" name="device_name" id="acbn-device-name" class="acbn-apple-input" maxlength="80" placeholder="e.g. Store iPhone" required />
				<button type="submit" class="acbn-apple-btn acbn-apple-btn-primary">Add Device</button>
			</form>
			<p class="acbn-apple-help" style="margin-top:10px;">Copy the generated token below into your device request as the <code>X-ACBN-Device-Token</code> header or JSON field <code>device_token</code>.</p>
		<?php else : ?>
			<p class="acbn-apple-help">You have used both device slots. Remove a device below before adding another.</p>
		<?php endif; ?>
	</section>

	<section class="acbn-device-panel">
		<h2>Registered Devices (<?php echo esc_html( count( $devices ) ); ?>/<?php echo esc_html( ACBN_MFS_Core::MAX_REGISTERED_DEVICES ); ?>)</h2>
		<div class="acbn-device-table-wrap">
			<table class="acbn-apple-table">
				<thead>
					<tr>
						<th>Device</th>
						<th>Device Token</th>
						<th>Last Activity</th>
						<th>Last Signal</th>
						<th>Action</th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $devices ) ) : ?>
						<tr><td colspan="5" style="color:#6e6e73; text-align:center; padding:24px 12px;">No devices registered yet.</td></tr>
					<?php else : ?>
						<?php foreach ( $devices as $acbn_device_id => $acbn_device ) : ?>
							<tr>
								<td>
									<strong><?php echo esc_html( $acbn_device['name'] ?? 'Unnamed device' ); ?></strong><br />
									<span class="acbn-apple-help" style="margin-top:2px;">Added: <?php echo esc_html( $acbn_device['registered_at'] ?? 'Unknown' ); ?></span>
								</td>
								<td>
									<input type="text" readonly class="acbn-apple-input acbn-apple-input-code acbn-device-token" value="<?php echo esc_attr( $acbn_device['token'] ?? '' ); ?>" data-acbn-select="1" aria-label="<?php echo esc_attr( ( $acbn_device['name'] ?? 'Device' ) . ' token' ); ?>" />
								</td>
								<td>
									<?php if ( ! empty( $acbn_device['timestamp'] ) ) : ?>
										<span class="acbn-apple-pill acbn-apple-pill-success"><?php echo esc_html( human_time_diff( (int) $acbn_device['timestamp'], time() ) . ' ago' ); ?></span><br />
										<span class="acbn-apple-help" style="margin-top:4px;"><?php echo esc_html( $acbn_device['last_seen'] ?? '' ); ?></span>
									<?php else : ?>
										<span class="acbn-apple-pill acbn-apple-pill-neutral">Not connected yet</span>
									<?php endif; ?>
								</td>
								<td><?php echo esc_html( ! empty( $acbn_device['event_type'] ) ? ucwords( str_replace( '_', ' ', $acbn_device['event_type'] ) ) : '—' ); ?></td>
								<td>
									<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-acbn-confirm="Removing this device immediately revokes its token. Continue?">
										<input type="hidden" name="action" value="acbn_mfs_remove_device" />
										<input type="hidden" name="device_id" value="<?php echo esc_attr( $acbn_device_id ); ?>" />
										<?php wp_nonce_field( 'acbn_mfs_remove_device_nonce' ); ?>
										<button type="submit" class="acbn-apple-btn acbn-apple-btn-danger">Remove</button>
									</form>
								</td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>
		</div>
	</section>
</div>
