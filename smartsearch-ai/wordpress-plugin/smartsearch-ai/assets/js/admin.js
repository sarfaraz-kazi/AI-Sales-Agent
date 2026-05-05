(function($) {
    'use strict';

    $(document).ready(function() {
        // Initialize color picker
        $('.smartsearch-color-picker').wpColorPicker();

        // Test connection
        $('#test-connection').on('click', function() {
            var $btn = $(this);
            var $status = $('#connection-status');
            
            $btn.prop('disabled', true).text('Testing...');
            $status.removeClass('success error').text('');
            
            $.ajax({
                url: smartsearchAdmin.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'smartsearch_test_connection',
                    nonce: smartsearchAdmin.nonce
                },
                success: function(response) {
                    $btn.prop('disabled', false).text('Test Connection');
                    
                    if (response.success) {
                        $status.addClass('success').text('✓ ' + response.data.message);
                    } else {
                        $status.addClass('error').text('✗ ' + response.data.message);
                    }
                },
                error: function() {
                    $btn.prop('disabled', false).text('Test Connection');
                    $status.addClass('error').text('✗ Connection failed');
                }
            });
        });

        // Manual sync
        $('#manual-sync').on('click', function() {
            var $btn = $(this);
            var $status = $('#sync-status');
            
            if (!confirm('This will sync all products. Continue?')) {
                return;
            }
            
            $btn.prop('disabled', true).text('Syncing...');
            $status.text('');
            
            $.ajax({
                url: smartsearchAdmin.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'smartsearch_manual_sync',
                    nonce: smartsearchAdmin.nonce
                },
                success: function(response) {
                    $btn.prop('disabled', false).text('Sync All Products Now');
                    
                    if (response.success) {
                        $status.css('color', '#00a32a').text('✓ ' + response.data.message);
                        $('#product-count').text(response.data.synced);
                        $('#last-sync').text('Just now');
                    } else {
                        $status.css('color', '#d63638').text('✗ ' + response.data.message);
                    }
                },
                error: function() {
                    $btn.prop('disabled', false).text('Sync All Products Now');
                    $status.css('color', '#d63638').text('✗ Sync failed');
                }
            });
        });
    });
})(jQuery);
