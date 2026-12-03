<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap acbn-mfs-admin-page">
	<div class="acbn-apple-header">
		<div>
			<h1>Documentation</h1>
			<p class="acbn-apple-subtitle">Connect up to two phones receiving bKash and Nagad SMS notifications. Register each device first under <a href="<?php echo esc_url( admin_url( 'admin.php?page=acbn-mfs-devices' ) ); ?>">AutoMFS &rarr; Devices</a>.</p>
		</div>
	</div>

	<section class="acbn-doc-section">
		<h2>Set Up iPhone (iOS) Shortcuts Automation</h2>
		<p class="acbn-apple-card-desc">Follow these steps on the iPhone that receives your bKash and Nagad SMS notifications:</p>
		<ol class="acbn-doc-steps">
			<li>Open the built-in <strong>Shortcuts</strong> app on your iPhone and tap the <strong>Automation</strong> tab at the bottom.</li>
			<li>Tap <strong>+</strong> (top right) and choose <strong>Message</strong> as the trigger.</li>
			<li>Under <strong>Message Contains</strong>, type <code>TrxID</code> (for bKash).
				<p class="acbn-apple-help"><strong>Tip for Nagad:</strong> Create a second identical automation with <strong>Message Contains</strong> set to <code>TxnID</code> so both bKash and Nagad SMS forward automatically.</p>
			</li>
			<li>Select <strong>Run Immediately</strong> (so it runs automatically without asking for confirmation) and tap <strong>Next</strong>.</li>
			<li>Tap <strong>New Blank Automation</strong>, then tap <strong>Add Action</strong> (or the bottom search bar).</li>
			<li>Search for <strong>Get Contents of URL</strong> and select it.</li>
			<li>Tap the blue <strong>URL</strong> field and paste your <strong>Exact SMS Webhook URL</strong> copied from <a href="<?php echo esc_url( $webhook_page_url ); ?>">AutoMFS &rarr; Webhook Settings</a>.</li>
			<li>Tap the <strong>&gt;</strong> arrow on the <strong>Get Contents of URL</strong> card to expand options:
				<ul>
					<li><strong>Method:</strong> Change <code>GET</code> to <code>POST</code>.</li>
					<li><strong>Headers:</strong> Add these two fields:
						<ul>
							<li>Key: <code>X-Webhook-Secret</code>, Text: paste your <strong>Webhook Secret Key</strong>.</li>
							<li>Key: <code>X-ACBN-Device-Token</code>, Text: paste the device token from <strong>AutoMFS &rarr; Devices</strong>.</li>
						</ul>
					</li>
					<li><strong>Request Body:</strong> Change to <code>JSON</code>, tap <strong>Add new field</strong>, and choose <strong>Text</strong>:
						<ul>
							<li><strong>Key:</strong> <code>message</code></li>
							<li><strong>Text:</strong> Tap <strong>Shortcut Input</strong> in the bar above your keyboard (if prompted for a type, select <strong>Content</strong>).</li>
						</ul>
					</li>
					<li><strong>Optional fallback:</strong> Add another <strong>Text</strong> field with Key <code>secret</code> and Text set to your <strong>Webhook Secret Key</strong>. If you send the secrets in the JSON body instead of headers, also add <code>device_token</code> with the device token.</li>
				</ul>
			</li>
			<li>Tap <strong>Done</strong> to save your automation.</li>
		</ol>
	</section>

	<section class="acbn-doc-section">
		<h2>Verify Device Connection</h2>
		<ol class="acbn-doc-steps">
			<li>Open your automation in the iPhone <strong>Shortcuts</strong> app and tap the <strong>Play (&#9654;)</strong> button at the bottom right.</li>
			<li>Go to <strong>WordPress Admin &rarr; AutoMFS &rarr; Webhook Settings</strong> and click <strong>Refresh Status</strong>.</li>
			<li>The status badge will turn green (<strong>&#9679; Device Connected</strong>), confirming your iPhone is linked and ready to verify payments automatically.</li>
		</ol>
	</section>

	<section class="acbn-doc-section acbn-doc-coming-soon">
		<div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap; margin-bottom:8px;">
			<h2 style="margin:0;">Android Phone Setup</h2>
			<span class="acbn-apple-pill acbn-apple-pill-neutral">Coming Soon</span>
		</div>
		<p class="acbn-apple-card-desc" style="margin-bottom:0;">The dedicated AutoMFS Android SMS-forwarding app is currently under development and will be available soon. For now, please use an iPhone with the <strong>iOS Shortcuts</strong> automation above.</p>
	</section>
</div>
