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
    var $elapsed = $('#device-label-ocr-elapsed');
    var $download = $('#device-label-ocr-download');
    var $share = $('#device-label-ocr-share');
    var $shareStatus = $('#device-label-ocr-share-status');
    var reviewFile = null;
    var $results = $('#device-label-ocr-results');
    var $error = $('#device-label-ocr-error');
    var $apply = $('#device-label-ocr-apply');
    var $candidates = $('#device-label-ocr-candidates');
    var $status = $('#device-label-ocr-status');
    var $reopen = $('#device-label-ocr-reopen');
    var $preview = $('#device-label-ocr-preview');
    var boxes = document.getElementById('device-label-ocr-boxes');
    var $lines = $('#device-label-ocr-lines');
    var $linePanel = $('#device-label-ocr-line-panel');
    var $lineText = $('#device-label-ocr-line-text');
    var $lineStatus = $('#device-label-ocr-line-status');
    var $fieldSelect = $('#device-label-ocr-field');
    var SVG_NS = 'http://www.w3.org/2000/svg';
    var latest = null;
    var scanId = 0;
    var upload = null;
    var applyTimer = null;
    var cutOutLines = [];

    function escapeHtml(value) {
        return $('<div>').text(value == null ? '' : String(value)).html();
    }

    function confidence(candidate) {
        return Math.round((candidate.confidence || 0) * 100) + '% ' + labels.confidence;
    }

    function source(candidate) {
        var text = labels.fromCode;
        if (!candidate.from_code) {
            text = (candidate.second_reading ? labels.secondReading : labels.source + ': ' + candidate.source) +
                ' · ' + confidence(candidate);
        }
        return '<small class="text-muted device-label-ocr-source">' + escapeHtml(text) + '</small>';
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

    function doubtNotice(message, choices) {
        return '<div class="alert alert-warning device-label-ocr-doubt">' +
            '<i class="fas fa-exclamation-triangle" aria-hidden="true"></i> ' +
            escapeHtml(message).replace(':choices', function () { return choices; }) + '</div>';
    }

    // The line of the photo that values in doubt were read from, to compare
    // them with. Each line is shown once; drawCutOuts() fills it in.
    function cutOut(candidates) {
        return candidates.map(function (candidate) {
            if (candidate.line_index == null || cutOutLines.indexOf(candidate.line_index) !== -1) return '';
            cutOutLines.push(candidate.line_index);
            return '<canvas class="device-label-ocr-cut-out" role="img" aria-label="' + escapeHtml($preview.attr('alt')) +
                '" data-index="' + escapeHtml(candidate.line_index) + '" hidden></canvas>';
        }).join('');
    }

    // A serial of an unusual length for the model, or a value read with low
    // confidence, gets a notice under it. The length says more, so it wins.
    function doubt(candidate) {
        if (candidate.expected_length) {
            return doubtNotice(labels.serialLength
                .replace(':expected', candidate.expected_length)
                .replace(':count', String(candidate.value).trim().length)) + cutOut([candidate]);
        }
        return candidate.uncertain === 'low_confidence' ? doubtNotice(labels.lowConfidence) + cutOut([candidate]) : '';
    }

    // The places where the readings of one value differ, each with the
    // characters read there. Empty when the readings differ in length or in
    // more than a few places, as readings of two values do.
    function differences(candidates) {
        var values = candidates.filter(function (candidate) {
            return candidate.uncertain === 'similar_reading';
        }).map(function (candidate) { return String(candidate.value); });
        var places = [];
        if (!values.length || values.some(function (value) { return value.length !== values[0].length; })) {
            return places;
        }
        values[0].split('').forEach(function (unused, position) {
            var characters = values.map(function (value) { return value.charAt(position); });
            characters = characters.filter(function (character, index) { return characters.indexOf(character) === index; });
            if (characters.length > 1) places.push({ position: position, characters: characters });
        });
        return places.length <= 3 ? places : [];
    }

    // "6 or 5", and "letter O or digit 0" for a letter that looks like a digit.
    function choice(characters) {
        var digits = characters.filter(function (character) { return /\d/.test(character); }).length;
        var mixed = digits && digits < characters.length;
        return characters.map(function (character) {
            return (mixed ? escapeHtml(/\d/.test(character) ? labels.digit : labels.letter) + ' ' : '') +
                '<code>' + escapeHtml(character) + '</code>';
        }).join(' ' + escapeHtml(labels.or) + ' ');
    }

    // One value read two ways is said once, above both readings.
    function readTwoWays(candidates, places) {
        var alike = candidates.filter(function (candidate) { return candidate.uncertain === 'similar_reading'; });
        if (!alike.length) {
            return '';
        }
        // "6 or 5", and "letter O or digit 0, and 6 or 5" for two places.
        var choices = places.map(function (place) { return choice(place.characters); }).join(', ' + escapeHtml(labels.and) + ' ');
        return (choices ? doubtNotice(labels.whichCharacter, choices) : doubtNotice(labels.similarReading)) + cutOut(alike);
    }

    // The value, with the characters to compare marked.
    function valueHtml(candidate, places) {
        var marked = candidate.uncertain === 'similar_reading' ? places.map(function (place) { return place.position; }) : [];
        return '<code>' + String(candidate.value).split('').map(function (character, position) {
            return marked.indexOf(position) === -1 ? escapeHtml(character) :
                '<mark class="device-label-ocr-differs">' + escapeHtml(character) + '</mark>';
        }).join('') + '</code> ';
    }

    function renderProducts(candidates) {
        var places = differences(candidates);
        var html = readTwoWays(candidates, places);
        candidates.forEach(function (candidate, candidateIndex) {
            if (!candidate.matches.length) {
                html += radio('device-label-ocr-product', candidateIndex + ':-1',
                    valueHtml(candidate, places), candidate, true, labels.notInCatalogue) +
                    doubt(candidate);
                return;
            }

            candidate.matches.forEach(function (match, matchIndex) {
                var note = candidate.matches.length > 1 ? labels.ambiguous : '';
                html += radio('device-label-ocr-product', candidateIndex + ':' + matchIndex,
                    '<strong>' + escapeHtml(match.display) + '</strong> ' + valueHtml(candidate, places),
                    candidate, false, note);
            });
            html += doubt(candidate);
        });
        return section(labels.product, html);
    }

    function renderSimple(title, name, candidates, validateImei) {
        var places = differences(candidates);
        var html = readTwoWays(candidates, places);
        candidates.forEach(function (candidate, index) {
            var invalid = validateImei && candidate.valid === false;
            var note = candidate.unlabelled ? labels.possibleSerial : (candidate.separate_line ? labels.separateLine : '');
            html += radio(name, index, valueHtml(candidate, places), candidate, invalid,
                invalid ? labels.invalidImei : note);
            if (candidate.existing_url) {
                html += $('<a>', {
                    href: candidate.existing_url, target: '_blank', rel: 'noopener noreferrer',
                    class: 'btn btn-warning btn-sm', text: labels.existing
                })[0].outerHTML;
            }
            html += doubt(candidate);
        });
        return section(title, html);
    }

    function preselect(name) {
        var $choices = $candidates.find('input[name="' + name + '"]:not(:disabled)');
        if (!$choices.length) return;
        var $skip = $('<input>', { type: 'radio', name: name, value: '' });
        $choices.first().closest('section').append(
            $('<label>', { class: 'device-label-ocr-candidate text-muted' }).append($skip, ' ' + labels.skip)
        );
        var serial = name === 'device-label-ocr-serial' && latest.serial_candidates[0];
        var needsReview = serial && (serial.existing_url || serial.separate_line || serial.unlabelled ||
            serial.uncertain || serial.expected_length);
        // The catalogue may only have the other reading of a doubtful product code.
        if (name === 'device-label-ocr-product') {
            needsReview = latest.product_candidates[parseInt($choices.first().val(), 10)].second_reading;
        }
        ($choices.length === 1 && !needsReview ? $choices : $skip).prop('checked', true);
    }

    function updateApply() {
        $apply.prop('disabled', !$candidates.find('input:checked').filter(function () {
            return this.value !== '';
        }).length);
    }

    // Every text line found, as a tappable box on the photo and as a list.
    function renderLines(data) {
        var lines = data.lines || [];
        $lines.empty();
        $linePanel.prop('hidden', true);
        $lineStatus.text('');
        while (boxes.firstChild) {
            boxes.removeChild(boxes.firstChild);
        }

        if (!lines.length) {
            $lines.append($('<p class="text-muted">').text(labels.noLines));
            return;
        }

        lines.forEach(function (line, index) {
            $('<button type="button" class="device-label-ocr-line">')
                .attr('data-index', index)
                .text(line.text)
                .appendTo($lines);
        });

        var image = data.image;
        if (!image || !image.width || !image.height) {
            return;
        }
        boxes.setAttribute('viewBox', '0 0 ' + image.width + ' ' + image.height);
        lines.forEach(function (line, index) {
            if (!line.box || line.box.length < 3) {
                return;
            }
            var polygon = document.createElementNS(SVG_NS, 'polygon');
            polygon.setAttribute('points', line.box.map(function (point) {
                return point[0] + ',' + point[1];
            }).join(' '));
            polygon.setAttribute('data-index', index);
            var title = document.createElementNS(SVG_NS, 'title');
            title.textContent = line.text;
            polygon.appendChild(title);
            boxes.appendChild(polygon);
        });
    }

    // Hide the boxes if the photo shown is not the one the service measured
    // (for example a browser that ignores the photo's rotation tag).
    function checkOverlayFits() {
        var image = latest && latest.image;
        var element = $preview.get(0);
        if (!image || !element.naturalWidth) {
            return;
        }
        var shown = element.naturalWidth / element.naturalHeight;
        var measured = image.width / image.height;
        var fits = Math.abs(shown - measured) / measured <= 0.02;
        boxes.style.display = fits ? '' : 'none';
        if (fits) drawCutOuts(element, element.naturalWidth / image.width);
    }

    // Each line in doubt, cut out of the photo and turned upright.
    function drawCutOuts(photo, scale) {
        $candidates.find('.device-label-ocr-cut-out').each(function () {
            var box = ((latest.lines || [])[this.getAttribute('data-index')] || {}).box || [];
            if (box.length !== 4) return;
            var across = [box[1][0] - box[0][0], box[1][1] - box[0][1]];
            var width = Math.hypot(across[0], across[1]) * scale;
            var height = Math.hypot(box[3][0] - box[0][0], box[3][1] - box[0][1]) * scale;
            var margin = height * 0.4;
            var size = Math.min(1, 1200 / (width + 2 * margin));
            this.width = Math.round((width + 2 * margin) * size);
            this.height = Math.round((height + 2 * margin) * size);
            var context = this.getContext('2d');
            context.scale(size, size);
            context.translate(margin, margin);
            context.rotate(-Math.atan2(across[1], across[0]));
            context.drawImage(photo, -box[0][0] * scale, -box[0][1] * scale);
            this.hidden = false;
        });
    }

    function customFieldOptions() {
        var options = [];
        $('#custom_fields_content').find('input, textarea').each(function () {
            var type = (this.type || '').toLowerCase();
            if (!this.name || this.disabled || ['hidden', 'checkbox', 'radio', 'file', 'button', 'submit'].indexOf(type) !== -1) {
                return;
            }
            var label = this.id ? $('label[for="' + $.escapeSelector(this.id) + '"]').first().text().trim() : '';
            options.push({ name: this.name, label: label || this.name });
        });
        return options;
    }

    function refreshFieldSelect() {
        var options = customFieldOptions();
        $fieldSelect.empty().prop('disabled', !options.length);
        $fieldSelect.append($('<option value="">').text(options.length ? labels.chooseField : labels.noCustomFields));
        options.forEach(function (option) {
            $fieldSelect.append($('<option>').val(option.name).text(option.label));
        });
        $linePanel.find('[data-ocr-action="field"]').prop('disabled', !options.length);
    }

    function selectLine(index) {
        var line = (latest && latest.lines || [])[index];
        if (!line) {
            return;
        }
        $lines.find('.device-label-ocr-line').removeClass('is-selected')
            .filter('[data-index="' + index + '"]').addClass('is-selected');
        $(boxes).find('polygon').each(function () {
            this.classList.toggle('is-selected', this.getAttribute('data-index') === String(index));
        });
        $('#device-label-ocr-text').prop('open', true);
        $lineText.val(line.text);
        $lineStatus.text('');
        // Offer only the fields this form has (the create form has no name).
        $linePanel.find('[data-ocr-action="serial"]').prop('hidden', !$('.js-serial-input').length);
        $linePanel.find('[data-ocr-action="name"]').prop('hidden', !$('#name').length);
        $linePanel.find('[data-ocr-action="notes"]').prop('hidden', !$('#notes').length);
        refreshFieldSelect();
        $linePanel.prop('hidden', false);
    }

    function lineStatus(message) {
        $lineStatus.text(message);
    }

    function putValue($field, label, value, append) {
        if (!$field.length) {
            lineStatus(labels.fieldMissing);
            return;
        }
        var current = $field.val() || '';
        var next = value;
        if (append) {
            next = current ? current.replace(/\s+$/, '') + '\n' + value : value;
        } else if (current && current !== value && !window.confirm(labels.replaceField.replace(':field', label))) {
            return;
        }
        $field.val(next).trigger('input').trigger('change').trigger('blur');
        if ($field.is('.js-serial-input')) {
            $candidates.find('input[name="device-label-ocr-serial"][value=""]').prop('checked', true);
            updateApply();
        }
        lineStatus(labels.putDone.replace(':field', label));
    }

    function copyText(text) {
        var fallback = function () {
            var element = $lineText.get(0);
            element.focus();
            element.select();
            var copied = false;
            try {
                copied = document.execCommand('copy');
            } catch (exception) {
                copied = false;
            }
            lineStatus(copied ? labels.copied : labels.copyFailed);
        };

        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(text).then(function () {
                lineStatus(labels.copied);
            }, fallback);
        } else {
            fallback();
        }
    }

    // Say plainly when the photo can't be used as it is, and what to do next.
    function summary(data) {
        var products = data.product_candidates || [];
        var nothing = !(data.serial_candidates || []).length && !products.length &&
            !(data.imei_candidates || []).length && !(data.eid_candidates || []).length;
        if (nothing) {
            return '<div class="alert alert-warning device-label-ocr-summary" role="status"><p>' +
                escapeHtml(labels.nothingRecognised) + '</p>' +
                '<button type="button" class="btn btn-default device-label-ocr-retake">' +
                '<i class="fas fa-camera" aria-hidden="true"></i> ' + escapeHtml(labels.retake) + '</button></div>';
        }
        if (products.length && products.every(function (candidate) { return !candidate.matches.length; })) {
            var code = products[0].value;
            return '<div class="alert alert-warning device-label-ocr-summary" role="status"><p>' +
                escapeHtml(labels.productUnknown.replace(':code', code)) + '</p></div>';
        }
        return '';
    }

    function render(data) {
        latest = data;
        cutOutLines = [];
        $('#device-label-ocr-text').prop('open', false);
        renderLines(data);
        $candidates.html(
            summary(data) +
            renderSimple(labels.serial, 'device-label-ocr-serial', data.serial_candidates || [], false) +
            renderProducts(data.product_candidates || []) +
            (data.imei_candidates && data.imei_candidates.length ? renderSimple(labels.imei, 'device-label-ocr-imei', data.imei_candidates, true) : '') +
            (data.eid_candidates && data.eid_candidates.length ? renderSimple(labels.eid, 'device-label-ocr-eid', data.eid_candidates, false) : '')
        );
        preselect('device-label-ocr-product');
        preselect('device-label-ocr-serial');
        preselect('device-label-ocr-imei');
        preselect('device-label-ocr-eid');
        checkOverlayFits();
        $loading.prop('hidden', true);
        $results.prop('hidden', false);
        updateApply();
        $reopen.prop('hidden', false);
    }

    function showError(message) {
        $loading.prop('hidden', true);
        $results.prop('hidden', true);
        $error.text(message || labels.uploadFailed).prop('hidden', false);
        $apply.prop('disabled', true);
    }

    function selection(name) {
        var value = $candidates.find('input[name="' + name + '"]:checked').val();
        return value || null;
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

    function takePhoto() {
        $file.trigger('click');
    }

    $('#device-label-ocr-button').on('click', takePhoto);
    $modal.on('click', '.device-label-ocr-retake', takePhoto);

    $file.on('change', function () {
        var file = this.files && this.files[0];
        if (!file) {
            return;
        }

        var id = ++scanId;
        reviewFile = $share.length ? file : null;
        $shareStatus.empty();
        $share.prop('disabled', false);
        if (upload) upload.abort();
        window.clearTimeout(applyTimer);
        applyTimer = null;
        $(document).off('.device-label-ocr-apply');
        $status.prop('hidden', true);
        $file.val('');
        latest = null;
        $reopen.prop('hidden', true);
        $loading.prop('hidden', false);
        $elapsed.empty();
        $results.prop('hidden', true);
        $error.prop('hidden', true).empty();
        $apply.prop('disabled', true);
        // A data: URL, because the content security policy allows data:
        // images but not blob: ones. The photo stays in the browser only.
        $preview.removeAttr('src');
        $download.removeAttr('href download').prop('hidden', true);
        var reader = new FileReader();
        reader.onload = function () {
            if (id !== scanId) return;
            $preview.attr('src', reader.result);
            var extension = { 'image/jpeg': 'jpg', 'image/png': 'png', 'image/gif': 'gif' }[file.type];
            if (extension) {
                $download.attr({href: reader.result, download: 'label.' + extension}).prop('hidden', false);
            }
        };
        reader.readAsDataURL(file);
        $modal.modal('show').scrollTop(0);

        var formData = new FormData();
        formData.append('image', file);
        var started = Date.now();
        var clock = window.setInterval(function () {
            if (id === scanId) {
                $elapsed.text(labels.elapsed.replace(':seconds', Math.floor((Date.now() - started) / 1000)));
            }
        }, 1000);
        upload = $.ajax({
            url: $root.data('endpoint'),
            timeout: (Number($root.data('timeout')) || 120) * 1000,
            dataType: 'json',
            method: 'POST',
            data: formData,
            processData: false,
            contentType: false,
            headers: {
                'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content'),
                'Accept': 'application/json'
            }
        }).always(function () {
            window.clearInterval(clock);
        }).done(function (data) {
            if (id === scanId) render(data);
        }).fail(function (xhr, reason) {
            if (id === scanId) showError(reason === 'timeout' ? labels.timeout : xhr.responseJSON && xhr.responseJSON.message);
        });
    });

    $share.on('click', function () {
        if (!reviewFile || $share.prop('disabled')) return;
        var id = scanId;
        var data = new FormData();
        data.append('image', reviewFile);
        $share.prop('disabled', true);
        $shareStatus.text($share.data('pending'));
        $.ajax({
            url: $share.data('endpoint'),
            method: 'POST',
            timeout: 30000,
            data: data,
            dataType: 'json',
            processData: false,
            contentType: false,
            headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content'), 'Accept': 'application/json' }
        }).done(function () {
            if (id === scanId) $shareStatus.text($share.data('saved'));
        }).fail(function () {
            if (id !== scanId) return;
            $shareStatus.text($share.data('failed'));
            $share.prop('disabled', false);
        });
    });

    $candidates.on('change', 'input[type="radio"]', function () {
        if (!applyTimer) updateApply();
    });

    $apply.on('click', function () {
        if (!latest || applyTimer) {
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

        var finish = function (ready) {
            window.clearTimeout(applyTimer);
            applyTimer = null;
            $(document).off('.device-label-ocr-apply');
            var missed = !ready || setCustomIdentifiers(product, imei, eid);
            $status.removeClass('alert-danger alert-warning alert-success')
                .addClass(missed ? 'alert-warning' : 'alert-success')
                .text(missed ? labels.partialApply : labels.applied)
                .prop('hidden', false);
            $modal.modal('hide');
            updateApply();
        };

        var changeProduct = product && $('#model_select_id').val() !== product.selectlist_id;
        var $fields = $('#custom_fields_content');
        if ((imei || eid) && (changeProduct || $fields.attr('aria-busy') === 'true')) {
            var target = product ? product.selectlist_id : $('#model_select_id').val();
            $apply.prop('disabled', true);
            $(document).on('custom-fields-loaded.device-label-ocr-apply', function (event, modelId) {
                var same = $('#model_select_id').val() === target;
                finish(same && (!product || String(modelId) === String(product.model_id)));
            }).on('custom-fields-failed.device-label-ocr-apply', function () { finish(false); });
            applyTimer = window.setTimeout(function () { finish(false); }, 10000);
            if (changeProduct) selectProduct(product);
        } else {
            if (changeProduct) selectProduct(product);
            finish(true);
        }
    });

    $preview.on('load', checkOverlayFits);

    $reopen.on('click', function () {
        if (latest) {
            $modal.modal('show');
        }
    });

    $lines.on('click', '.device-label-ocr-line', function () {
        selectLine(parseInt($(this).attr('data-index'), 10));
    });

    $(boxes).on('click', 'polygon', function () {
        selectLine(parseInt(this.getAttribute('data-index'), 10));
    });

    $linePanel.on('click', '[data-ocr-action]', function () {
        var value = $.trim($lineText.val());
        if (!value) {
            return;
        }
        switch ($(this).attr('data-ocr-action')) {
        case 'copy':
            copyText(value);
            break;
        case 'serial':
            putValue($('.js-serial-input').first(), labels.serialField, value, false);
            break;
        case 'name':
            putValue($('#name'), labels.nameField, value, false);
            break;
        case 'notes':
            putValue($('#notes'), labels.notesField, value, true);
            break;
        case 'field':
            var name = $fieldSelect.val();
            if (!name) {
                return;
            }
            var $field = $('#custom_fields_content').find('input, textarea').filter(function () {
                return this.name === name;
            }).first();
            putValue($field, $fieldSelect.find('option:selected').text(), value, false);
            break;
        }
    });
})(window.jQuery);
