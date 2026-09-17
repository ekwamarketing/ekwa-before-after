/**
 * EKWA Before After Gallery - Import screen
 *
 * Upload -> preview -> import in batches. The heavy lifting is all server
 * side; this just drives the three steps and keeps the progress honest.
 */
(function ($) {
    'use strict';

    if (typeof ekwaBagImport === 'undefined') {
        return;
    }

    var cfg = ekwaBagImport;

    var state = {
        file: null,
        token: null,
        total: 0,
        offset: 0,
        running: false
    };

    var $dropzone   = $('#ekwa-bag-dropzone');
    var $fileInput  = $('#ekwa-bag-import-file');
    var $chosen     = $('#ekwa-bag-chosen-file');
    var $analyse    = $('#ekwa-bag-import-analyse');
    var $spinner    = $('#ekwa-bag-import-spinner');
    var $error      = $('#ekwa-bag-import-error');
    var $stepPreview = $('#ekwa-bag-import-step-preview');
    var $stepRun    = $('#ekwa-bag-import-step-run');
    var $log        = $('#ekwa-bag-import-log');

    if (!$dropzone.length) {
        return;
    }

    /* ------------------------------------------------------------------ */
    /* File selection                                                      */
    /* ------------------------------------------------------------------ */

    function formatSize(bytes) {
        if (!bytes) {
            return '';
        }

        var units = ['B', 'KB', 'MB', 'GB'];
        var i = 0;

        while (bytes >= 1024 && i < units.length - 1) {
            bytes /= 1024;
            i++;
        }

        return (i === 0 ? bytes : bytes.toFixed(1)) + ' ' + units[i];
    }

    function setFile(file) {
        hideError();

        if (!file) {
            return;
        }

        if (!/\.zip$/i.test(file.name)) {
            showError(cfg.strings.notZip);
            return;
        }

        if (cfg.maxUpload && file.size > cfg.maxUpload) {
            showError(cfg.strings.tooBig);
            return;
        }

        state.file = file;

        $chosen.find('.ekwa-bag-chosen-name').text(file.name);
        $chosen.find('.ekwa-bag-chosen-size').text(formatSize(file.size));
        $chosen.prop('hidden', false);
        $dropzone.prop('hidden', true);
        $analyse.prop('disabled', false);
    }

    function clearFile() {
        state.file = null;
        $fileInput.val('');
        $chosen.prop('hidden', true);
        $dropzone.prop('hidden', false);
        $analyse.prop('disabled', true);
        hideError();
    }

    $dropzone.on('click', function () {
        $fileInput.trigger('click');
    });

    $dropzone.on('keydown', function (e) {
        if (e.key === 'Enter' || e.key === ' ') {
            e.preventDefault();
            $fileInput.trigger('click');
        }
    });

    $fileInput.on('change', function () {
        setFile(this.files && this.files[0]);
    });

    $dropzone.on('dragover dragenter', function (e) {
        e.preventDefault();
        e.stopPropagation();
        $dropzone.addClass('is-dragging');
    });

    $dropzone.on('dragleave dragend drop', function (e) {
        e.preventDefault();
        e.stopPropagation();
        $dropzone.removeClass('is-dragging');
    });

    $dropzone.on('drop', function (e) {
        var dt = e.originalEvent.dataTransfer;

        if (dt && dt.files && dt.files.length) {
            setFile(dt.files[0]);
        }
    });

    $(document).on('click', '.ekwa-bag-clear-file', function (e) {
        e.preventDefault();
        clearFile();
    });

    /* ------------------------------------------------------------------ */
    /* Messaging                                                           */
    /* ------------------------------------------------------------------ */

    function showError(message) {
        $error.find('p').text(message);
        $error.prop('hidden', false);
    }

    function hideError() {
        $error.prop('hidden', true);
    }

    /* ------------------------------------------------------------------ */
    /* Step 2 -> 3: analyse                                                */
    /* ------------------------------------------------------------------ */

    function currentOptions() {
        return {
            image_mode: $('#ekwa-bag-import-mode').val(),
            duplicates: $('#ekwa-bag-import-duplicates').val(),
            post_status: $('#ekwa-bag-import-status').val(),
            combined_layout: $('#ekwa-bag-import-layout').val(),
            apply_setting: $('#ekwa-bag-import-apply-setting').is(':checked') ? 1 : 0
        };
    }

    $analyse.on('click', function () {
        if (!state.file) {
            showError(cfg.strings.chooseFile);
            return;
        }

        hideError();
        $analyse.prop('disabled', true);
        $spinner.addClass('is-active');

        var data = new FormData();
        var options = currentOptions();

        data.append('action', 'ekwa_bag_import_prepare');
        data.append('nonce', cfg.nonce);
        data.append('import_file', state.file);

        Object.keys(options).forEach(function (key) {
            data.append(key, options[key]);
        });

        $.ajax({
            url: cfg.ajaxUrl,
            method: 'POST',
            data: data,
            processData: false,
            contentType: false
        }).done(function (response) {
            if (!response || !response.success) {
                showError((response && response.data && response.data.message) || cfg.strings.networkFail);
                return;
            }

            state.token = response.data.token;
            state.total = response.data.stats.cases;
            state.offset = 0;

            renderPreview(response.data);
        }).fail(function () {
            showError(cfg.strings.networkFail);
        }).always(function () {
            $analyse.prop('disabled', false);
            $spinner.removeClass('is-active');
        });
    });

    function renderPreview(data) {
        var stats = data.stats;

        $('#ekwa-bag-import-stats').html(
            statTile(stats.categories, cfg.strings.colCategory) +
            statTile(stats.cases, cfg.strings.colCases) +
            statTile(stats.images, cfg.strings.statImages) +
            statTile(
                data.imageMode === 'combined' ? cfg.strings.styleCombined : cfg.strings.stylePair,
                cfg.strings.statStyle,
                true
            )
        );

        var $warnings = $('#ekwa-bag-import-warnings');

        if (data.warnings && data.warnings.length) {
            $warnings.html(
                '<div class="notice notice-warning inline"><p><strong>' +
                escapeHtml(cfg.strings.headsUp) + '</strong></p><ul>' +
                data.warnings.map(function (w) {
                    return '<li>' + escapeHtml(w) + '</li>';
                }).join('') +
                '</ul></div>'
            ).prop('hidden', false);
        } else {
            $warnings.empty().prop('hidden', true);
        }

        var rows = (data.categories || []).map(function (cat) {
            var titles = cat.cases.map(function (c) {
                var sets = c.sets > 1 ? ' <em>(' + cfg.strings.setsSuffix.replace('%d', c.sets) + ')</em>' : '';
                return '<li>' + escapeHtml(c.title) + sets + '</li>';
            }).join('');

            var remaining = cat.caseCount - cat.cases.length;

            if (remaining > 0) {
                titles += '<li class="ekwa-bag-more">' + escapeHtml(cfg.strings.andMore.replace('%d', remaining)) + '</li>';
            }

            var badge = cat.isNew
                ? '<span class="ekwa-bag-badge is-new">' + escapeHtml(cfg.strings.newLabel) + '</span>'
                : '<span class="ekwa-bag-badge">' + escapeHtml(cfg.strings.existsLabel) + '</span>';

            return '<tr>' +
                '<td class="ekwa-bag-cat-cell"><strong>' + escapeHtml(cat.name) + '</strong> ' + badge +
                '<br><code>' + escapeHtml(cat.slug) + '</code></td>' +
                '<td class="ekwa-bag-count-cell">' + cat.caseCount + '</td>' +
                '<td><ul class="ekwa-bag-case-list">' + titles + '</ul></td>' +
                '</tr>';
        }).join('');

        $('#ekwa-bag-import-preview').html(
            '<table class="widefat striped ekwa-bag-preview-table">' +
            '<thead><tr>' +
            '<th>' + escapeHtml(cfg.strings.colCategory) + '</th>' +
            '<th>' + escapeHtml(cfg.strings.colCases) + '</th>' +
            '<th>' + escapeHtml(cfg.strings.colTitles) + '</th>' +
            '</tr></thead>' +
            '<tbody>' + rows + '</tbody></table>'
        );

        $stepPreview.prop('hidden', false);
        $stepRun.prop('hidden', true);
        $log.empty();
        $('#ekwa-bag-import-done').prop('hidden', true);

        scrollTo($stepPreview);
    }

    function statTile(value, label, isText) {
        return '<div class="ekwa-bag-stat-tile">' +
            '<span class="ekwa-bag-stat-value' + (isText ? ' is-text' : '') + '">' + escapeHtml(String(value)) + '</span>' +
            '<span class="ekwa-bag-stat-label">' + escapeHtml(label) + '</span>' +
            '</div>';
    }

    /* ------------------------------------------------------------------ */
    /* Step 4: run                                                         */
    /* ------------------------------------------------------------------ */

    $('#ekwa-bag-import-start').on('click', function () {
        $(this).prop('disabled', true);
        $('#ekwa-bag-import-cancel').prop('disabled', true);
        $stepRun.prop('hidden', false);
        state.running = true;
        state.offset = 0;

        scrollTo($stepRun);
        runBatch();
    });

    $('#ekwa-bag-import-cancel').on('click', function () {
        if (!state.token) {
            return;
        }

        $.post(cfg.ajaxUrl, {
            action: 'ekwa_bag_import_cancel',
            nonce: cfg.nonce,
            token: state.token
        });

        state.token = null;
        $stepPreview.prop('hidden', true);
        clearFile();
    });

    $('#ekwa-bag-import-again').on('click', function () {
        state.token = null;
        state.offset = 0;
        state.total = 0;
        $stepPreview.prop('hidden', true);
        $stepRun.prop('hidden', true);
        $log.empty();
        clearFile();
        scrollTo($('#ekwa-bag-import-step-upload'));
    });

    function runBatch() {
        $.post(cfg.ajaxUrl, {
            action: 'ekwa_bag_import_run',
            nonce: cfg.nonce,
            token: state.token,
            offset: state.offset,
            limit: cfg.batchSize
        }).done(function (response) {
            if (!response || !response.success) {
                failRun((response && response.data && response.data.message) || cfg.strings.networkFail);
                return;
            }

            var data = response.data;

            state.offset = data.offset;
            appendLog(data.batch_log);
            updateProgress(data);

            if (data.done) {
                finishRun(data);
                return;
            }

            runBatch();
        }).fail(function () {
            failRun(cfg.strings.networkFail);
        });
    }

    function updateProgress(data) {
        var pct = data.total ? Math.round((data.offset / data.total) * 100) : 100;

        $('#ekwa-bag-import-fill').css('width', pct + '%');
        $('#ekwa-bag-import-count').text(data.offset + '/' + data.total);
        $('#ekwa-bag-import-status-text').text(cfg.strings.importing);
    }

    function appendLog(entries) {
        (entries || []).forEach(function (entry) {
            var icon = entry.status === 'created' ? 'yes-alt'
                : (entry.status === 'skipped' ? 'minus' : 'warning');

            var title = entry.edit
                ? '<a href="' + escapeHtml(entry.edit) + '" target="_blank" rel="noopener">' + escapeHtml(entry.title) + '</a>'
                : escapeHtml(entry.title);

            $log.append(
                '<li class="is-' + entry.status + '">' +
                '<span class="dashicons dashicons-' + icon + '"></span>' +
                '<span class="ekwa-bag-log-title">' + title + '</span>' +
                '<span class="ekwa-bag-log-note">' + escapeHtml(entry.note || '') + '</span>' +
                '</li>'
            );
        });

        var el = $log.get(0);

        if (el) {
            el.scrollTop = el.scrollHeight;
        }
    }

    function finishRun(data) {
        state.running = false;
        state.token = null;

        $('#ekwa-bag-import-fill').css('width', '100%');
        $('#ekwa-bag-import-status-text').text(cfg.strings.finished);

        var summary = cfg.strings.summary
            .replace('%1$d', data.created)
            .replace('%2$d', data.images);

        if (data.skipped) {
            summary += cfg.strings.summarySkipped.replace('%d', data.skipped);
        }

        $('#ekwa-bag-import-done')
            .prop('hidden', false)
            .find('.ekwa-bag-import-done-summary')
            .text(summary + '.');

        $('#ekwa-bag-import-start').prop('disabled', false);
        $('#ekwa-bag-import-cancel').prop('disabled', false);
    }

    function failRun(message) {
        state.running = false;

        $('#ekwa-bag-import-status-text').text(message);
        $log.append('<li class="is-error"><span class="dashicons dashicons-warning"></span><span class="ekwa-bag-log-title">' + escapeHtml(message) + '</span></li>');
        $('#ekwa-bag-import-start').prop('disabled', false);
        $('#ekwa-bag-import-cancel').prop('disabled', false);
    }

    /* ------------------------------------------------------------------ */
    /* Utilities                                                           */
    /* ------------------------------------------------------------------ */

    function escapeHtml(value) {
        return $('<div>').text(value == null ? '' : value).html();
    }

    function scrollTo($el) {
        if (!$el.length) {
            return;
        }

        $('html, body').animate({ scrollTop: $el.offset().top - 60 }, 250);
    }

    // The combined-layout choice only matters for combined imports.
    $('#ekwa-bag-import-mode').on('change', function () {
        $('.ekwa-bag-import-layout-row').toggle($(this).val() !== 'pair');
    }).trigger('change');

    window.addEventListener('beforeunload', function (e) {
        if (!state.running) {
            return undefined;
        }

        e.preventDefault();
        e.returnValue = cfg.strings.confirmLeave;

        return cfg.strings.confirmLeave;
    });
})(jQuery);
