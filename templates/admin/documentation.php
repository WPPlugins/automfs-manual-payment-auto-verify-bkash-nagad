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

	<section class="acbn-doc-section">
		<div style="display:flex; align-items:center; justify-content:space-between; gap:12px; flex-wrap:wrap; margin-bottom:10px;">
			<div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
				<h2 style="margin:0;">Android Phone Setup</h2>
				<span class="acbn-apple-pill acbn-apple-pill-success">Android App</span>
			</div>
			<a href="<?php echo esc_url( 'https://drive.google.com/file/d/1dwuhWd1OzMN6G7GFn--OkFntSJCScH9L/view?usp=sharing' ); ?>" target="_blank" rel="noopener noreferrer" class="acbn-apple-btn acbn-apple-btn-primary">Download Android App (APK)</a>
		</div>
		<p class="acbn-apple-card-desc">Download and install the AutoMFS Android app on the phone that receives your bKash and Nagad SMS notifications, then link it to your WordPress site.</p>

		<div class="acbn-apple-notice acbn-apple-notice-warning" style="margin-bottom:16px;">
			<span><strong>Important before installing:</strong> Because this APK is installed directly (outside Google Play), you need to temporarily turn off <strong>Google Play Protect</strong> while installing the app, otherwise Android may block the installation.</span>
		</div>

		<h3>Step 1: Disable Google Play Protect &amp; Install the App</h3>
		<ol class="acbn-doc-steps">
			<li>Download the APK using the <strong>Download Android App (APK)</strong> button above.</li>
			<li>Open the <strong>Google Play Store</strong> app on your Android phone.</li>
			<li>Tap your <strong>Profile icon</strong> in the top-right corner and select <strong>Play Protect</strong>.</li>
			<li>Tap the <strong>Settings (gear) icon</strong> in the top-right corner of the Play Protect screen.</li>
			<li>Turn <strong>off</strong> <strong>Scan apps with Play Protect</strong> (and confirm if prompted).</li>
			<li>Open the downloaded <code>.apk</code> file to install the AutoMFS app. If Android asks for permission to install from unknown sources, tap <strong>Settings</strong> and enable <strong>Allow from this source</strong>.</li>
			<li>Once installation finishes, open the app and grant SMS permissions when prompted. <em>(You may re-enable Google Play Protect after the app is installed.)</em></li>
		</ol>

		<h3>Step 2: Create a Device &amp; Connect the App</h3>
		<ol class="acbn-doc-steps">
			<li><strong>Create a device in WordPress:</strong> Go to <a href="<?php echo esc_url( admin_url( 'admin.php?page=acbn-mfs-devices' ) ); ?>">AutoMFS &rarr; Devices</a>, enter a device name (for example, <em>Primary Android Phone</em>), and click <strong>Add Device</strong>. Copy the generated <strong>Device Token</strong>.</li>
			<li><strong>Copy your webhook details:</strong> Go to <a href="<?php echo esc_url( $webhook_page_url ); ?>">AutoMFS &rarr; Webhook Settings</a> and keep these three values ready:
				<ul>
					<li><strong>SMS Webhook URL</strong></li>
					<li><strong>Webhook Secret Key</strong> (click the eye icon to reveal it or click <strong>Copy Key</strong>)</li>
					<li><strong>Connection Test (Ping) URL</strong></li>
				</ul>
			</li>
			<li><strong>Enter details in the Android app:</strong> Open the <strong>AutoMFS</strong> app on your phone and fill in each field:
				<ul>
					<li><strong>Webhook URL:</strong> Paste your <strong>SMS Webhook URL</strong> from <a href="<?php echo esc_url( $webhook_page_url ); ?>">AutoMFS &rarr; Webhook Settings</a>.</li>
					<li><strong>Secret:</strong> Paste your <strong>Webhook Secret Key</strong> from the Webhook Settings page.</li>
					<li><strong>Ping URL:</strong> Paste your <strong>Connection Test (Ping) URL</strong> from the Webhook Settings page.</li>
					<li><strong>Device Token:</strong> Paste the <strong>Device Token</strong> copied from <a href="<?php echo esc_url( admin_url( 'admin.php?page=acbn-mfs-devices' ) ); ?>">AutoMFS &rarr; Devices</a>.</li>
				</ul>
			</li>
			<li>Save the configuration in the app and tap the test/ping option to verify connectivity.</li>
			<li>Return to <strong>WordPress Admin &rarr; AutoMFS &rarr; Webhook Settings</strong> and click <strong>Refresh Status</strong>. The status badge should turn green (<strong>&#9679; Device Connected</strong>).</li>
		</ol>
	</section>

	<section class="acbn-doc-section">
		<h2>Need Help?</h2>
		<p class="acbn-apple-card-desc" style="margin-bottom:0;">If you run into any issues while installing the app or connecting your device, please contact us at <a href="mailto:automfs@connectivo.net">automfs@connectivo.net</a>.</p>
	</section>
</div>
