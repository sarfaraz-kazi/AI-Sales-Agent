(function($) {
    'use strict';

    $(function() {
        // ── Color picker ─────────────────────────────────────────────────────
        $('.smartsearch-color-picker').wpColorPicker();

        // ── Rebuild search index ──────────────────────────────────────────────
        $('#rebuild-index').on('click', function() {
            const btn = $(this);
            const status = $('#index-status');

            if (!confirm('Rebuild the search index? This may take a few minutes for large catalogs.')) {
                return;
            }

            btn.prop('disabled', true).text('Rebuilding...');
            status.css('color', '').text('');

            $.ajax({
                url: smartsearchAdmin.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'smartsearch_rebuild_index',
                    nonce: smartsearchAdmin.nonce
                },
                success: function(response) {
                    btn.prop('disabled', false).text('Rebuild Search Index');
                    if (response.success) {
                        status.css('color', '#00a32a').text('✓ ' + response.data.message);
                    } else {
                        status.css('color', '#d63638').text('✗ Failed');
                    }
                },
                error: function() {
                    btn.prop('disabled', false).text('Rebuild Search Index');
                    status.css('color', '#d63638').text('✗ Error. Please try again.');
                }
            });
        });

        // ── License: Activate ─────────────────────────────────────────────────
        $('#ss-activate-license').on('click', function() {
            const btn      = $(this);
            const keyInput = $('#ss-license-key-input');
            const feedback = $('#ss-license-feedback');
            const key      = keyInput.val().trim();

            if (!key) {
                feedback.removeClass('ss-feedback-ok').addClass('ss-feedback-err')
                    .text('Please enter your license key.');
                return;
            }

            btn.prop('disabled', true).text('Activating…');
            feedback.removeClass('ss-feedback-ok ss-feedback-err').text('');

            $.ajax({
                url: smartsearchAdmin.ajaxUrl,
                type: 'POST',
                data: {
                    action:      'smartsearch_activate_license',
                    nonce:       smartsearchAdmin.nonce,
                    license_key: key
                },
                success: function(response) {
                    btn.prop('disabled', false).text('Activate License');
                    if (response.success) {
                        // Reload to show active state rendered by PHP.
                        window.location.reload();
                    } else {
                        const msg = (response.data && response.data.message)
                            ? response.data.message
                            : 'Activation failed. Please check your key and try again.';
                        feedback.removeClass('ss-feedback-ok').addClass('ss-feedback-err').text(msg);
                    }
                },
                error: function() {
                    btn.prop('disabled', false).text('Activate License');
                    feedback.removeClass('ss-feedback-ok').addClass('ss-feedback-err')
                        .text('Network error. Please try again.');
                }
            });
        });

        // Allow pressing Enter in the license key field to trigger activation.
        $('#ss-license-key-input').on('keydown', function(e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                $('#ss-activate-license').trigger('click');
            }
        });

        // ── License: Deactivate ───────────────────────────────────────────────
        $('#ss-deactivate-license').on('click', function() {
            if (!confirm('Deactivate the license on this site? You can re-activate it any time.')) {
                return;
            }

            const btn = $(this);
            btn.prop('disabled', true).text('Deactivating…');

            $.ajax({
                url: smartsearchAdmin.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'smartsearch_deactivate_license',
                    nonce:  smartsearchAdmin.nonce
                },
                success: function() {
                    window.location.reload();
                },
                error: function() {
                    btn.prop('disabled', false).text('Deactivate License');
                    alert('Network error. Please try again.');
                }
            });
        });

        // ── Pro: Test Connection ──────────────────────────────────────────────
        $('#ss-test-connection').on('click', function() {
            const btn      = $(this);
            const feedback = $('#ss-connection-feedback');

            btn.prop('disabled', true).text('Testing…');
            feedback.removeClass('ss-feedback-ok ss-feedback-err').text('');

            $.ajax({
                url: smartsearchAdmin.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'smartsearch_test_connection',
                    nonce:  smartsearchAdmin.nonce
                },
                success: function(response) {
                    btn.prop('disabled', false).text('Test Connection');
                    if (response.success) {
                        feedback.addClass('ss-feedback-ok').text('✓ ' + response.data.message);
                    } else {
                        const msg = (response.data && response.data.message) ? response.data.message : 'Connection failed.';
                        feedback.addClass('ss-feedback-err').text('✗ ' + msg);
                    }
                },
                error: function() {
                    btn.prop('disabled', false).text('Test Connection');
                    feedback.addClass('ss-feedback-err').text('✗ Network error. Please try again.');
                }
            });
        });

        // ── Pro: Sync Products ────────────────────────────────────────────────
        $('#ss-sync-products').on('click', function() {
            if (!confirm('Sync all published products to the backend? This may take a moment for large catalogs.')) {
                return;
            }

            const btn      = $(this);
            const feedback = $('#ss-sync-feedback');

            btn.prop('disabled', true).text('Syncing…');
            feedback.removeClass('ss-feedback-ok ss-feedback-err').text('');

            $.ajax({
                url:     smartsearchAdmin.ajaxUrl,
                type:    'POST',
                timeout: 120000,
                data: {
                    action: 'smartsearch_sync_products',
                    nonce:  smartsearchAdmin.nonce
                },
                success: function(response) {
                    btn.prop('disabled', false).text('Sync Products Now');
                    if (response.success) {
                        feedback.addClass('ss-feedback-ok').text('✓ ' + response.data.message);
                    } else {
                        const msg = (response.data && response.data.message) ? response.data.message : 'Sync failed.';
                        feedback.addClass('ss-feedback-err').text('✗ ' + msg);
                    }
                },
                error: function() {
                    btn.prop('disabled', false).text('Sync Products Now');
                    feedback.addClass('ss-feedback-err').text('✗ Network error or timeout. Try again.');
                }
            });
        });
    });
})(jQuery);
