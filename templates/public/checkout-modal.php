<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
		<div id="acbn-mfs-overlay" aria-hidden="true">
			<div class="acbn-mfs-card acbn-tpl-<?php echo esc_attr( $active_tpl ); ?>" id="acbn-mfs-card" role="dialog" aria-modal="true">
				<div class="acbn-mfs-header" id="acbn-mfs-header">
					<div class="acbn-mfs-brand">
						<div id="acbn-mfs-logo-wrap"><?php echo wp_kses( ACBN_MFS_Core::get_provider_logo_html( 'bkash', 30 ), ACBN_MFS_Core::get_allowed_logo_html() ); ?></div>
						<span class="acbn-mfs-provider-title" id="acbn-mfs-provider-title">bKash</span>
					</div>
					<div class="acbn-mfs-header-right" id="acbn-mfs-header-controls">
						<div class="acbn-mfs-timer-badge" id="acbn-mfs-timer-badge"><span>&#9201;</span><span id="acbn-mfs-countdown">10:00</span></div>
						<button type="button" id="acbn-mfs-close-btn" title="Cancel Payment" aria-label="Cancel Payment">&#10005;</button>
					</div>
				</div>

				<div class="acbn-mfs-merchant-bar">
					<div class="acbn-mfs-merchant-name"><?php echo esc_html( $site_name ); ?></div>
					<div class="acbn-mfs-amount-box">
						<span class="acbn-mfs-amount-label">Payable Amount</span>
						<span class="acbn-mfs-amount-val">&#2547; <span id="acbn-mfs-modal-amount"><?php echo esc_html( $total_fmt ); ?></span></span>
					</div>
				</div>

				<!-- STEP 1: PAYMENT ENTRY FORM -->
				<div id="acbn-mfs-form-wrapper" style="display:flex; flex-direction:column; overflow:hidden;">
					<div class="acbn-mfs-body" id="acbn-mfs-body">
						<div class="acbn-mfs-info-box">
							<div class="acbn-mfs-row">
								<div>
									<div style="font-size:11px; opacity:0.88;" id="acbn-mfs-acct-label">bKash Personal Number</div>
									<div style="font-size:16px; font-weight:800;" id="acbn-mfs-target-num"><?php echo esc_html( $bkash_cfg['number'] ); ?></div>
								</div>
								<button type="button" class="acbn-mfs-copy-btn" data-copy-target="acbn-mfs-target-num">&#128203; Copy Number</button>
							</div>
							<div class="acbn-mfs-row">
								<div>
									<div style="font-size:11px; opacity:0.88;" id="acbn-mfs-amt-label">Exact Amount to Send Money</div>
									<div style="font-size:16px; font-weight:800;">Tk <span id="acbn-mfs-copy-amt"><?php echo esc_html( number_format( $total_raw, 2, '.', '' ) ); ?></span></div>
								</div>
								<button type="button" class="acbn-mfs-copy-btn" data-copy-target="acbn-mfs-copy-amt">&#128203; Copy Amount</button>
							</div>
						</div>

						<div class="acbn-mfs-steps" id="acbn-mfs-steps"></div>
						<div id="acbn-mfs-modal-error"></div>

						<div class="acbn-mfs-field" style="margin-bottom:4px;">
							<label for="acbn_modal_trxid" id="acbn-mfs-trx-label">bKash Transaction ID (TrxID) *</label>
							<div class="acbn-mfs-input-wrap">
								<input type="text" id="acbn_modal_trxid" placeholder="e.g. DKG1J5FVY7" maxlength="10" style="text-transform:uppercase; padding-right:82px;" autocomplete="off" />
								<button type="button" class="acbn-mfs-paste-btn" id="acbn-mfs-paste-btn"><span aria-hidden="true">&#128203;</span><span>Paste</span></button>
							</div>
						</div>
					</div>
					<div class="acbn-mfs-footer"><button type="button" id="acbn-mfs-confirm-btn">Confirm Payment</button></div>
				</div>

				<!-- STEP 2: 30-SECOND LIVE VERIFICATION LOADER -->
				<div id="acbn-mfs-verifying-screen">
					<div class="acbn-spinner" id="acbn-verify-spinner"></div>
					<div id="acbn-verify-check" style="display:none; width:56px; height:56px; margin:0 auto 14px auto; border-radius:50%; background:#eaf8ee; color:#00a32a; align-items:center; justify-content:center;">
						<svg width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>
					</div>
					<h3 id="acbn-verify-title" style="margin:0 0 8px 0; font-size:18px; font-weight:800; color:#0F172A;">Waiting for Payment Verification...</h3>
					<p id="acbn-verify-desc" style="margin:0; font-size:13.5px; color:#475569; line-height:1.5;">Typically it verifies within 5&ndash;10 seconds once you make the payment.</p>
					<div class="acbn-verify-countdown-pill" id="acbn-verify-seconds-pill">Please wait: <span id="acbn-verify-seconds">30</span>s</div>
				</div>

				<!-- STEP 3: STILL VERIFYING + SUPPORT CONTACT INFO -->
				<div id="acbn-mfs-pending-contact-screen">
					<div class="acbn-pending-inner">
						<div class="acbn-pending-badge">&#9203; Waiting for Payment Verification</div>
						<p id="acbn-pending-wait-note" style="margin:0 0 10px 0; font-size:12.5px; color:#64748B; line-height:1.45;">Typically it verifies within 5&ndash;10 seconds once you make the payment.</p>
						<h3 style="margin:0 0 6px 0; font-size:17px; font-weight:800; color:#0F172A;"><?php echo esc_html( $c['heading'] ); ?></h3>
						<p style="margin:0; font-size:13px; color:#475569; line-height:1.5;"><?php echo esc_html( $c['subtext'] ); ?></p>

						<div class="acbn-pending-refs">
							<strong>Order ID:</strong> #<span id="acbn-pending-order-id"></span> &nbsp;|&nbsp;
							<strong>Transaction ID:</strong> <code id="acbn-pending-trx-id"></code>
						</div>

						<?php if ( $has_any_contact ) : ?>
							<div class="acbn-modal-support-box">
								<?php if ( $has_phone ) : ?>
									<?php $acbn_tel_clean = preg_replace( '/[^+\d]/', '', $c['phone_value'] ); ?>
									<div>
										<div class="acbn-modal-phone-pill">
											<span>&#128222; Phone Number:</span>
											<a href="tel:<?php echo esc_attr( $acbn_tel_clean ); ?>"><?php echo esc_html( $c['phone_value'] ); ?></a>
										</div>
									</div>
								<?php endif; ?>

								<?php if ( $has_whatsapp || $has_facebook || $has_messenger || $has_telegram ) : ?>
									<div class="acbn-modal-social-grid">
										<?php if ( $has_whatsapp ) : ?>
											<a href="<?php echo esc_url( $this->build_social_url( 'whatsapp', $c['whatsapp_value'] ) ); ?>" target="_blank" rel="noopener noreferrer" class="acbn-modal-social-btn acbn-btn-whatsapp"><span>&#128172;</span> WhatsApp</a>
										<?php endif; ?>
										<?php if ( $has_facebook ) : ?>
											<a href="<?php echo esc_url( $this->build_social_url( 'facebook', $c['facebook_value'] ) ); ?>" target="_blank" rel="noopener noreferrer" class="acbn-modal-social-btn acbn-btn-facebook"><span>&#127760;</span> Facebook</a>
										<?php endif; ?>
										<?php if ( $has_messenger ) : ?>
											<a href="<?php echo esc_url( $this->build_social_url( 'messenger', $c['messenger_value'] ) ); ?>" target="_blank" rel="noopener noreferrer" class="acbn-modal-social-btn acbn-btn-messenger"><span>&#9889;</span> Messenger</a>
										<?php endif; ?>
										<?php if ( $has_telegram ) : ?>
											<a href="<?php echo esc_url( $this->build_social_url( 'telegram', $c['telegram_value'] ) ); ?>" target="_blank" rel="noopener noreferrer" class="acbn-modal-social-btn acbn-btn-telegram"><span>&#9992;</span> Telegram</a>
										<?php endif; ?>
									</div>
								<?php endif; ?>
							</div>
						<?php endif; ?>
					</div>
					<div class="acbn-mfs-footer"><button type="button" id="acbn-mfs-continue-btn">Continue to Order Confirmation &rarr;</button></div>
				</div>
			</div>
		</div>
