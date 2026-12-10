(function ($) {
    'use strict';

    var $root = $('#device-label-ocr');
    if (!$root.length) {
        return;
    }

    var labels = JSON.parse(document.getElementById('device-label-ocr-labels').textContent);
    var $file = $('#device-label-ocr-file');
    var $modal = $('#device-label-ocr-modal');
    var $loading = $('#device-label-ocr-loading');
    var $results = $('#device-label-ocr-results');
    var $error = $('#device-label-ocr-error');
    var $apply = $('#device-label-ocr-apply');
    var $candidates = $('#device-label-ocr-candidates');
    var $status = $('#device-label-ocr-status');
    var latest = null;
    var previewUrl = null;

    function escapeHtml(value) {
        return $('<div>').text(value == null ? '' : String(value)).html();
    }

    function confidence(candidate) {
        return Math.round((candidate.confidence || 0) * 100) + '% ' + labels.confidence;
    }

    function source(candidate) {
        return '<small class="text-muted device-label-ocr-source">' +
            escapeHtml(labels.source + ': ' + candidate.source + ' · ' + confidence(candidate)) +
            '</small>';
    }

    function section(title, content) {
        return '<section class="device-label-ocr-section"><h5>' + escapeHtml(title) + '</h5>' +
            (content || '<p class="text-muted">' + escapeHtml(labels.noneFound) + '</p>') + '</section>';
    }

    function radio(name, value, main, candidate, disabled, note) {
        return '<label class="device-label-ocr-candidate' + (disabled ? ' text-muted' : '') + '">' +
            '<input type="radio" name="' + escapeHtml(name) + '" value="' + escapeHtml(value) + '"' +
            (disabled ? ' disabled' : '') + '>' + main +
            (note ? '<span class="label label-warning">' + escapeHtml(note) + '</span>' : '') +
            source(candidate) + '</label>';
    }

    function renderProducts(candidates) {
        var html = '';
        candidates.forEach(function (candidate, candidateIndex) {
            if (!candidate.matches.length) {
                html += radio('device-label-ocr-product', candidateIndex + ':-1',
                    '<code>' + escapeHtml(candidate.value) + '</code> ', candidate, true, labels.notInCatalogue);
                return;
            }

            candidate.matches.forEach(function (match, matchIndex) {
                var note = candidate.matches.length > 1 ? labels.ambiguous : '';
                html += radio('device-label-ocr-product', candidateIndex + ':' + matchIndex,
                    '<strong>' + escapeHtml(match.display) + '</strong> <code>' + escapeHtml(candidate.value) + '</code> ',
                    candidate, false, note);
            });
        });
        return section(labels.product, html);
    }

    function renderSimple(title, name, candidates, validateImei) {
        var html = '';
        candidates.forEach(function (candidate, index) {
            var invalid = validateImei && candidate.valid === false;
            html += radio(name, index, '<code>' + escapeHtml(candidate.value) + '</code> ', candidate, invalid,
                invalid ? labels.invalidImei : '');
        });
        return section(title, html);
    }

    function preselect(name) {
        $candidates.find('input[name="' + name + '"]:not(:disabled)').first().prop('checked', true);
    }

    function render(data) {
        latest = data;
        $candidates.html(
            renderProducts(data.product_candidates || []) +
            renderSimple(labels.serial, 'device-label-ocr-serial', data.serial_candidates || [], false) +
            renderSimple(labels.imei, 'device-label-ocr-imei', data.imei_candidates || [], true) +
            renderSimple(labels.eid, 'device-label-ocr-eid', data.eid_candidates || [], false)
        );
        preselect('device-label-ocr-product');
        preselect('device-label-ocr-serial');
        preselect('device-label-ocr-imei');
        preselect('device-label-ocr-eid');
        $loading.prop('hidden', true);
        $results.prop('hidden', false);
        $apply.prop('disabled', !$candidates.find('input:checked').length);
    }

    function showError(message) {
        $loading.prop('hidden', true);
        $results.prop('hidden', true);
        $error.text(message || labels.uploadFailed).prop('hidden', false);
        $apply.prop('disabled', true);
    }

    function selection(name) {
        var value = $candidates.find('input[name="' + name + '"]:checked').val();
        return typeof value === 'undefined' ? null : value;
    }

    function selectedCandidate(name, key) {
        var index = selection(name);
        return index === null ? null : (latest[key] || [])[parseInt(index, 10)] || null;
    }

    function selectedProduct() {
        var value = selection('device-label-ocr-product');
        if (value === null) {
            return null;
        }
        var indexes = value.split(':');
        var candidate = (latest.product_candidates || [])[parseInt(indexes[0], 10)];
        return candidate && candidate.matches[parseInt(indexes[1], 10)] || null;
    }

    function selectProduct(match) {
        var $select = $('#model_select_id');
        var data = {
            id: match.selectlist_id,
            text: match.display,
            model_id: match.model_id,
            model_number_id: match.model_number_id
        };
        $select.find('option').filter(function () { return this.value === match.selectlist_id; }).remove();
        $select.append(new Option(match.display, match.selectlist_id, true, true));
        $select.trigger({ type: 'select2:select', params: { data: data } });
        $select.trigger('change');
    }

    function findCustomField(role, configuredName) {
        var $fields = $('#custom_fields_content').find('input,select,textarea');
        if (configuredName) {
            var $configured = $fields.filter(function () { return this.name === configuredName; });
            if ($configured.length) {
                return $configured.first();
            }
        }

        var wanted = role.toUpperCase();
        var fieldId = null;
        $('#custom_fields_content label').each(function () {
            if ($(this).text().trim().toUpperCase() === wanted) {
                fieldId = $(this).attr('for');
                return false;
            }
        });
        return fieldId ? $('#' + $.escapeSelector(fieldId)) : $();
    }

    function setCustomIdentifiers(match, imei, eid) {
        var missed = false;
        [['imei', imei], ['eid', eid]].forEach(function (entry) {
            if (!entry[1]) {
                return;
            }
            var configuredName = match && match.custom_field_targets ? match.custom_field_targets[entry[0]] : null;
            var $field = findCustomField(entry[0], configuredName);
            if (!$field.length) {
                missed = true;
                return;
            }
            $field.val(entry[1].value).trigger('input').trigger('change');
        });
        return missed;
    }

    function hasOverwrite(product, serial, imei, eid) {
        var currentSerial = $('.js-serial-input').first().val();
        if (serial && currentSerial && currentSerial !== serial.value) {
            return true;
        }
        if (product && $('#model_select_id').val() && $('#model_select_id').val() !== product.selectlist_id) {
            return true;
        }
        var values = [['imei', imei], ['eid', eid]];
        return values.some(function (entry) {
            if (!entry[1]) {
                return false;
            }
            var configuredName = product && product.custom_field_targets ? product.custom_field_targets[entry[0]] : null;
            var $field = findCustomField(entry[0], configuredName);
            return $field.length && $field.val() && $field.val() !== entry[1].value;
        });
    }

    $('#device-label-ocr-button').on('click', function () {
        $file.trigger('click');
    });

    $file.on('change', function () {
        var file = this.files && this.files[0];
        if (!file) {
            return;
        }

        latest = null;
        $loading.prop('hidden', false);
        $results.prop('hidden', true);
        $error.prop('hidden', true).empty();
        $apply.prop('disabled', true);
        if (previewUrl) {
            URL.revokeObjectURL(previewUrl);
        }
        previewUrl = URL.createObjectURL(file);
        $('#device-label-ocr-preview').attr('src', previewUrl);
        $modal.modal('show');

        var formData = new FormData();
        formData.append('image', file);
        $.ajax({
            url: $root.data('endpoint'),
            method: 'POST',
            data: formData,
            processData: false,
            contentType: false,
            headers: {
                'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content'),
                'Accept': 'application/json'
            }
        }).done(render).fail(function (xhr) {
            showError(xhr.responseJSON && xhr.responseJSON.message);
        }).always(function () {
            $file.val('');
        });
    });

    $candidates.on('change', 'input[type="radio"]', function () {
        $apply.prop('disabled', !$candidates.find('input:checked').length);
    });

    $apply.on('click', function () {
        if (!latest) {
            return;
        }

        var product = selectedProduct();
        var serial = selectedCandidate('device-label-ocr-serial', 'serial_candidates');
        var imei = selectedCandidate('device-label-ocr-imei', 'imei_candidates');
        var eid = selectedCandidate('device-label-ocr-eid', 'eid_candidates');

        if (hasOverwrite(product, serial, imei, eid) && !window.confirm(labels.replaceConfirm)) {
            return;
        }

        if (serial) {
            $('.js-serial-input').first().val(serial.value).trigger('input').trigger('change').trigger('blur');
        }

        var finish = function () {
            var missed = setCustomIdentifiers(product, imei, eid);
            $status.removeClass('alert-danger alert-warning alert-success')
                .addClass(missed ? 'alert-warning' : 'alert-success')
                .text(missed ? labels.partialApply : labels.applied)
                .prop('hidden', false);
            $modal.modal('hide');
        };

        if (product) {
            var finished = false;
            $(document).off('custom-fields-loaded.device-label-ocr')
                .one('custom-fields-loaded.device-label-ocr', function () {
                    if (!finished) {
                        finished = true;
                        finish();
                    }
                });
            selectProduct(product);
            window.setTimeout(function () {
                if (!finished) {
                    finished = true;
                    finish();
                }
            }, 3000);
        } else {
            finish();
        }
    });

    $modal.on('hidden.bs.modal', function () {
        if (previewUrl) {
            URL.revokeObjectURL(previewUrl);
            previewUrl = null;
        }
    });
})(window.jQuery);
