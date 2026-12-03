(function($) {
			var config = window.ACBN_MFS_CONFIG || {};
			var mfsConfigs = config.gateways;
			var ajaxUrl = config.ajaxUrl;
			var verifyNonce = config.verifyNonce;
			var wcCheckoutUrl = config.checkoutUrl;
			var activeProvider = 'bkash';
			var timerInterval = null;
			var verifyPollInterval = null;
			var secondsLeft = 600;
			var pendingRedirectUrl = '';

			$(document.body).on('change', 'input[name="payment_method"]', function() {
				$(document.body).trigger('update_checkout');
			});

			function formatTime(sec) {
				var m = Math.floor(sec / 60);
				var s = sec % 60;
				return (m < 10 ? '0' : '') + m + ':' + (s < 10 ? '0' : '') + s;
			}

			function startCountdown() {
				clearInterval(timerInterval);
				secondsLeft = 600;
				$('#acbn-mfs-countdown').text(formatTime(secondsLeft));
				$('#acbn-mfs-confirm-btn').prop('disabled', false).text('Confirm Payment');

				timerInterval = setInterval(function() {
					secondsLeft--;
					if (secondsLeft <= 0) {
						clearInterval(timerInterval);
						$('#acbn-mfs-countdown').text('00:00');
						showModalError('Session expired (10 minutes limit). Please close and try again.');
						$('#acbn-mfs-confirm-btn').prop('disabled', true).text('Expired');
						return;
					}
					$('#acbn-mfs-countdown').text(formatTime(secondsLeft));
				}, 1000);
			}

			function showModalError(msg) { $('#acbn-mfs-modal-error').text(msg).fadeIn(150); }
			function hideModalError() { $('#acbn-mfs-modal-error').hide().text(''); }

			function escapeHtml(str) {
				return $('<div>').text(str == null ? '' : String(str)).html();
			}

			function renderModalInstructions(template, cfg, amountDisplay) {
				var formatted = (template || '')
					.replace(/\{number\}/gi, '<strong>' + escapeHtml(cfg.number) + '</strong>')
					.replace(/\{amount\}/gi, '<strong>' + escapeHtml(amountDisplay) + '</strong>')
					.replace(/\{action\}/gi, '<strong>' + escapeHtml(cfg.action_type) + '</strong>')
					.replace(/\{ussd\}/gi, '<strong>' + escapeHtml(cfg.ussd) + '</strong>')
					.replace(/\r?\n/g, '<br>');
				$('#acbn-mfs-steps').html(formatted);
			}

			function validateCheckoutRequiredFields() {
				var $form = $('form.checkout');
				var isValid = true;
				var missingLabels = [];

				var shipToDifferent = $('#ship-to-different-address-checkbox').is(':checked');
				var createAccount = $('#createaccount').is(':checked');

				$form.find('.validate-required').each(function() {
					var $row = $(this);
					if (!$row.is(':visible')) return;
					if ($row.closest('.shipping_address').length && !shipToDifferent) return;
					if ($row.closest('.create-account').length && !createAccount) return;

					var $input = $row.find('input, select, textarea').filter(':enabled').first();
					if (!$input.length) return;

					$input.trigger('validate');

					var val = '';
					if ($input.is(':checkbox')) {
						val = $input.is(':checked') ? '1' : '';
					} else if ($input.is(':radio')) {
						val = $row.find('input[type="radio"]:checked').val() || '';
					} else {
						val = ($input.val() || '').toString().trim();
					}

					if (!val || $row.hasClass('woocommerce-invalid')) {
						isValid = false;
						$row.removeClass('woocommerce-validated').addClass('woocommerce-invalid woocommerce-invalid-required-field');
						var labelText = $row.find('label').first().clone().children().remove().end().text().replace(/\*/g, '').trim();
						if (labelText && missingLabels.indexOf(labelText) === -1) missingLabels.push(labelText);
					}
				});

				var $terms = $form.find('input[name="terms"]');
				if ($terms.length && $terms.is(':visible') && !$terms.is(':checked')) {
					isValid = false;
					$terms.closest('.form-row').addClass('woocommerce-invalid woocommerce-invalid-required-field');
					missingLabels.push('Terms and Conditions');
				}

				if (!isValid) {
					$('.woocommerce-NoticeGroup-checkout, .woocommerce-error, .woocommerce-message').remove();
					var errorListHtml = missingLabels.length > 0
						? $.map(missingLabels, function(lbl) { return '<li><strong>' + $('<div>').text(lbl).html() + '</strong> is a required field.</li>'; }).join('')
						: '<li>Please fill in all required checkout fields before proceeding to payment.</li>';

					$form.prepend('<div class="woocommerce-NoticeGroup woocommerce-NoticeGroup-checkout"><ul class="woocommerce-error" role="alert">' + errorListHtml + '</ul></div>');
					$(document.body).trigger('checkout_error');

					var $scrollTarget = $('.woocommerce-NoticeGroup-checkout');
					if ($scrollTarget.length) $('html, body').animate({ scrollTop: ($scrollTarget.offset().top - 100) }, 400);
				}

				return isValid;
			}

			function openMfsModal(provider) {
				activeProvider = provider;
				var cfg = mfsConfigs[provider];

				var wcTotalText = $('.order-total .woocommerce-Price-amount').last().text().replace(/[^\d.]/g, '');
				var amountDisplay = $('#acbn-mfs-modal-amount').text();
				if (wcTotalText && !isNaN(parseFloat(wcTotalText))) {
					var num = parseFloat(wcTotalText);
					amountDisplay = num.toFixed(2);
					$('#acbn-mfs-modal-amount').text(amountDisplay);
					$('#acbn-mfs-copy-amt').text(amountDisplay);
				}

				document.getElementById('acbn-mfs-card').style.setProperty('--acbn-brand', cfg.primary);
				$('#acbn-mfs-logo-wrap').html(cfg.logo_html);
				$('#acbn-mfs-provider-title').text(cfg.name);

				$('#acbn-mfs-acct-label').text(cfg.name + ' ' + cfg.acct_type + ' Number');
				$('#acbn-mfs-target-num').text(cfg.number);
				$('#acbn-mfs-amt-label').text('Exact Amount to ' + cfg.action_type);
				$('#acbn-mfs-trx-label').text(cfg.trx_label);
				$('#acbn_modal_trxid').attr({
					placeholder: cfg.trx_ph,
					maxlength: cfg.trx_len
				});

				renderModalInstructions(cfg.modal_instructions, cfg, amountDisplay);

				$('#acbn-mfs-verifying-screen').hide();
				$('#acbn-mfs-pending-contact-screen').hide();
				$('#acbn-mfs-form-wrapper').show();
				$('#acbn-mfs-header-controls').show();

				hideModalError();
				$('#acbn-mfs-overlay').addClass('active').attr('aria-hidden', 'false');
				startCountdown();
			}

			function closeMfsModal() {
				clearInterval(timerInterval);
				clearInterval(verifyPollInterval);
				$('#acbn-mfs-overlay').removeClass('active').attr('aria-hidden', 'true');
			}

			$('form.checkout').on('checkout_place_order_acbn_bkash_auto', function() {
				if (!validateCheckoutRequiredFields()) return false;
				openMfsModal('bkash');
				return false;
			});

			$('form.checkout').on('checkout_place_order_acbn_nagad_auto', function() {
				if (!validateCheckoutRequiredFields()) return false;
				openMfsModal('nagad');
				return false;
			});

			$('#acbn-mfs-close-btn').on('click', closeMfsModal);
			$('#acbn-mfs-continue-btn').on('click', function() { if (pendingRedirectUrl) window.location.href = pendingRedirectUrl; });

			$(document).on('click', '.acbn-mfs-copy-btn', function() {
				var btn = $(this);
				var textToCopy = $('#' + btn.data('copy-target')).text().trim();
				var origHtml = btn.html();
				if (navigator.clipboard && navigator.clipboard.writeText) {
					navigator.clipboard.writeText(textToCopy).then(function() {
						btn.html('&#10003; Copied!');
						setTimeout(function() { btn.html(origHtml); }, 1500);
					});
				} else {
					var temp = $('<input>');
					$('body').append(temp);
					temp.val(textToCopy).select();
					document.execCommand('copy');
					temp.remove();
					btn.html('&#10003; Copied!');
					setTimeout(function() { btn.html(origHtml); }, 1500);
				}
			});

			function normalizeTrxId(raw) {
				return (raw || '').toString().trim().replace(/[^A-Za-z0-9]/g, '').toUpperCase();
			}

			$('#acbn-mfs-paste-btn').on('click', function() {
				var btn = $(this);
				var input = $('#acbn_modal_trxid');
				var expectedLen = mfsConfigs[activeProvider].trx_len;
				if (navigator.clipboard && navigator.clipboard.readText) {
					navigator.clipboard.readText().then(function(clipText) {
						if (clipText) {
							var match = clipText.match(new RegExp('(?:TrxID|TxnID)\\s*:?\\s*([A-Z0-9]{' + expectedLen + '})\\b', 'i'));
							input.val(normalizeTrxId(match ? match[1] : clipText));
							btn.html('&#10003; Pasted');
							setTimeout(function() { btn.html('&#128203; Paste'); }, 1500);
						}
					}).catch(function() {
						input.focus();
						showModalError('Browser blocked clipboard access — tap inside the ID box and press Paste.');
					});
				} else {
					input.focus();
				}
			});

			function start30SecondLiveVerification(orderId, orderKey, submittedTrxId, redirectUrl) {
				clearInterval(timerInterval);
				clearInterval(verifyPollInterval);
				pendingRedirectUrl = redirectUrl;

				$('#acbn-mfs-form-wrapper').hide();
				$('#acbn-mfs-pending-contact-screen').hide();
				$('#acbn-mfs-header-controls').hide();
				$('#acbn-verify-check').hide();
				$('#acbn-verify-spinner').show();
				$('#acbn-verify-title').css('color', '#0F172A').text('Waiting for Payment Verification...');
				$('#acbn-verify-desc').text('Typically it verifies within 5\u201310 seconds once you make the payment.');
				$('#acbn-verify-seconds-pill').show();
				$('#acbn-mfs-verifying-screen').fadeIn(150);

				var waitSeconds = 30;
				$('#acbn-verify-seconds').text(waitSeconds);

				function showPendingContactScreen(orderNum, trx, customNote) {
					$('#acbn-mfs-verifying-screen').hide();
					$('#acbn-pending-order-id').text(orderNum || orderId);
					$('#acbn-pending-trx-id').text(trx || submittedTrxId);
					if (customNote) {
						$('#acbn-pending-wait-note').text(customNote);
					} else {
						$('#acbn-pending-wait-note').text('Typically it verifies within 5\u201310 seconds once you make the payment.');
					}
					$('#acbn-mfs-pending-contact-screen').fadeIn(180);
				}

				function checkNow() {
					$.post(ajaxUrl, { action: 'acbn_check_order_verify', nonce: verifyNonce, order_id: orderId, order_key: orderKey }, function(res) {
						if (res && res.success && res.data) {
							if (res.data.verify_status === 'verified') {
								clearInterval(verifyPollInterval);
								$('#acbn-verify-spinner').hide();
								$('#acbn-verify-seconds-pill').hide();
								$('#acbn-verify-check').css('display', 'flex');
								$('#acbn-verify-title').css('color', '#00a32a').text('Order Confirmed!');
								$('#acbn-verify-desc').text('Payment verified. Redirecting to your order confirmation page...');
								setTimeout(function() { window.location.href = res.data.redirect_url || redirectUrl; }, 1200);
							} else if (res.data.verify_status === 'failed') {
								clearInterval(verifyPollInterval);
								showPendingContactScreen(res.data.order_number || orderId, res.data.trx_id || submittedTrxId, res.data.note || '');
							}
						}
					});
				}

				checkNow();

				verifyPollInterval = setInterval(function() {
					waitSeconds--;
					$('#acbn-verify-seconds').text(Math.max(0, waitSeconds));
					if (waitSeconds > 0 && waitSeconds % 3 === 0) checkNow();
					if (waitSeconds <= 0) {
						clearInterval(verifyPollInterval);
						showPendingContactScreen(orderId, submittedTrxId);
					}
				}, 1000);
			}

			$('#acbn-mfs-confirm-btn').on('click', function() {
				hideModalError();

				var cfg = mfsConfigs[activeProvider];
				var trxId = normalizeTrxId($('#acbn_modal_trxid').val());
				var trxRegex = new RegExp('^[A-Z0-9]{' + cfg.trx_len + '}$');

				if (!trxRegex.test(trxId)) {
					showModalError('Please enter a valid ' + cfg.trx_len + '-character ' + cfg.name + ' Transaction ID (letters & numbers only).');
					$('#acbn_modal_trxid').focus();
					return;
				}

				$('#acbn_modal_trxid').val(trxId);

				if (activeProvider === 'nagad') {
					$('#nagad_trx_id').val(trxId);
				} else {
					$('#bkash_trx_id').val(trxId);
				}

				var $btn = $(this);
				$btn.prop('disabled', true).text('Processing...');

				$.ajax({
					type: 'POST',
					url: wcCheckoutUrl,
					data: $('form.checkout').serialize(),
					dataType: 'json',
					success: function(result) {
						if (result && result.result === 'success' && result.redirect) {
							var orderIdMatch = result.redirect.match(/(?:order-received\/|[?&]order-received=)(\d+)/);
							var keyMatch = result.redirect.match(/[?&]key=([^&]+)/);
							var resolvedOrderId = result.order_id || (orderIdMatch ? orderIdMatch[1] : null);
							var resolvedOrderKey = result.order_key || (keyMatch ? decodeURIComponent(keyMatch[1]) : null);
							if (resolvedOrderId && resolvedOrderKey) {
								start30SecondLiveVerification(resolvedOrderId, resolvedOrderKey, trxId, result.redirect);
							} else {
								window.location.href = result.redirect;
							}
						} else {
							$btn.prop('disabled', false).text('Confirm Payment');
							var errMsg = 'Checkout validation failed. Please review your details.';
							if (result && result.messages) {
								var plain = $('<div>').html(result.messages).text().trim();
								if (plain) errMsg = plain;
							}
							showModalError(errMsg);
						}
					},
					error: function() {
						$btn.prop('disabled', false).text('Confirm Payment');
						showModalError('Network error while submitting order. Please try again.');
					}
				});
			});
		})(jQuery);
