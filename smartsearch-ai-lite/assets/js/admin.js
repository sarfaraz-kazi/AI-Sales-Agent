(function($) {
    'use strict';

    $(function() {
        $('.smartsearch-color-picker').wpColorPicker();

        $('#rebuild-index').on('click', function() {
            const btn = $(this);
            const status = $('#index-status');
            
            if (!confirm('Rebuild the search index? This may take a few minutes for large catalogs.')) {
                return;
            }
            
            btn.prop('disabled', true).text('Rebuilding...');
            status.text('');
            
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
                        status.text('✓ ' + response.data.message);
                    } else {
                        status.css('color', '#d63638').text('✗ Failed');
                    }
                },
                error: function() {
                    btn.prop('disabled', false).text('Rebuild Search Index');
                    status.css('color', '#d63638').text('✗ Error');
                }
            });
        });
    });
})(jQuery);
