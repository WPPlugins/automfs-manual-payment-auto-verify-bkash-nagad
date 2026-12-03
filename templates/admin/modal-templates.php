<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap acbn-mfs-admin-page">
	<div class="acbn-apple-header">
		<div>
			<h1>Checkout Modal Templates</h1>
			<p class="acbn-apple-subtitle">Select the visual style for the bKash &amp; Nagad payment verification modal on your WooCommerce checkout.</p>
		</div>
	</div>

	<?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
	<?php if ( isset( $_GET['updated'] ) ) : ?>
		<div class="acbn-apple-notice acbn-apple-notice-success"><span>Payment modal template updated successfully.</span></div>
	<?php endif; ?>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="acbn-template-form">
		<input type="hidden" name="action" value="acbn_mfs_save_template" />
		<?php wp_nonce_field( 'acbn_mfs_template_nonce' ); ?>

		<div class="acbn-template-grid">
			<?php foreach ( $templates as $acbn_tpl_id => $acbn_tpl ) : ?>
				<?php $acbn_is_selected = ( $active_tpl === $acbn_tpl_id ); ?>
				<label class="acbn-template-card<?php echo $acbn_is_selected ? ' is-selected' : ''; ?>">
					<div>
						<div class="acbn-template-card-header">
							<span class="acbn-template-card-title">
								<input type="radio" name="selected_template" value="<?php echo esc_attr( $acbn_tpl_id ); ?>" <?php checked( $active_tpl, $acbn_tpl_id ); ?> />
								<?php echo esc_html( $acbn_tpl['name'] ); ?>
							</span>
							<?php if ( $acbn_is_selected ) : ?>
								<span class="acbn-template-active-badge">ACTIVE</span>
							<?php endif; ?>
						</div>
						<div class="acbn-template-preview"><?php echo wp_kses_post( $acbn_tpl['preview'] ); ?></div>
						<p class="acbn-template-description"><?php echo esc_html( $acbn_tpl['desc'] ); ?></p>
					</div>
					<div class="acbn-template-card-action">
						<span class="acbn-apple-btn <?php echo $acbn_is_selected ? 'acbn-apple-btn-primary' : 'acbn-apple-btn-secondary'; ?>">
							<?php echo $acbn_is_selected ? 'Selected Template' : 'Select This Template'; ?>
						</span>
					</div>
				</label>
			<?php endforeach; ?>
		</div>

		<div class="acbn-template-submit">
			<button type="submit" class="acbn-apple-btn acbn-apple-btn-primary" style="min-height:42px; padding:10px 22px; font-size:14px;">Save Selected Template</button>
		</div>
	</form>
</div>
