(function () {
    'use strict';

    document.addEventListener('click', function (event) {
        var target = event.target;
        if (!target || !target.closest) {
            return;
        }

        var copyButton = target.closest('[data-acbn-copy]');
        if (copyButton) {
            var input = document.getElementById(copyButton.getAttribute('data-acbn-copy'));
            if (input) {
                if (navigator.clipboard && navigator.clipboard.writeText) {
                    navigator.clipboard.writeText(input.value).then(function () {
                        var oldText = copyButton.textContent;
                        copyButton.textContent = 'Copied';
                        window.setTimeout(function () {
                            copyButton.textContent = oldText;
                        }, 1500);
                    });
                } else {
                    var wasPassword = input.type === 'password';
                    if (wasPassword) {
                        input.type = 'text';
                    }
                    input.focus();
                    input.select();
                    input.setSelectionRange(0, 99999);
                    document.execCommand('copy');
                    if (wasPassword) {
                        input.type = 'password';
                    }
                    var previousText = copyButton.textContent;
                    copyButton.textContent = 'Copied';
                    window.setTimeout(function () {
                        copyButton.textContent = previousText;
                    }, 1500);
                }
            }
        }

        if (target.closest('[data-acbn-toggle-secret]')) {
            var secretInput = document.getElementById('acbn_secret_display');
            var toggleButton = document.getElementById('acbn_secret_toggle');
            var showIcon = document.getElementById('acbn_eye_show');
            var hideIcon = document.getElementById('acbn_eye_hide');

            if (secretInput && toggleButton) {
                var isHidden = secretInput.type === 'password';
                secretInput.type = isHidden ? 'text' : 'password';
                if (showIcon) {
                    showIcon.style.display = isHidden ? 'none' : 'block';
                }
                if (hideIcon) {
                    hideIcon.style.display = isHidden ? 'block' : 'none';
                }
                toggleButton.title = isHidden ? 'Hide Secret Key' : 'Show Secret Key';
                toggleButton.setAttribute('aria-label', toggleButton.title);
            }
        }

        var selectable = target.closest('[data-acbn-select]');
        if (selectable) {
            selectable.focus();
            selectable.select();
        }
    });

    document.addEventListener('submit', function (event) {
        var form = event.target;
        if (form && form.matches && form.matches('[data-acbn-confirm]')) {
            if (!window.confirm(form.getAttribute('data-acbn-confirm'))) {
                event.preventDefault();
            }
        }
    });
}());
