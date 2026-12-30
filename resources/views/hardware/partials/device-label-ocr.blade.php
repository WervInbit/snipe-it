<div
    class="form-group"
    id="device-label-ocr"
    data-endpoint="{{ route('hardware.device-label-ocr') }}"
    data-timeout="{{ (int) config('device_label_ocr.timeout') + 20 }}"
>
    <label class="col-md-3 control-label">{{ trans('device_label_ocr.action') }}</label>
    <div class="col-md-7 col-sm-12">
        <button type="button" class="btn btn-default" id="device-label-ocr-button">
            <i class="fas fa-camera" aria-hidden="true"></i>
            {{ trans('device_label_ocr.action') }}
        </button>
        <button type="button" class="btn btn-default" id="device-label-ocr-reopen" hidden>
            <i class="fas fa-image" aria-hidden="true"></i>
            {{ trans('device_label_ocr.show_again') }}
        </button>
        <input
            type="file"
            id="device-label-ocr-file"
            accept="image/jpeg,image/png,image/gif"
            capture="environment"
            class="sr-only"
            aria-label="{{ trans('device_label_ocr.action') }}"
        >
        <p class="help-block">{{ trans('device_label_ocr.help') }}</p>
        <div id="device-label-ocr-status" class="alert" role="status" aria-live="polite" hidden></div>
    </div>
</div>

<div class="modal fade" id="device-label-ocr-modal" tabindex="-1" role="dialog" aria-labelledby="device-label-ocr-title" aria-hidden="true">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="{{ trans('general.close') }}">
                    <span aria-hidden="true">&times;</span>
                </button>
                <h4 class="modal-title" id="device-label-ocr-title">{{ trans('device_label_ocr.title') }}</h4>
            </div>
            <div class="modal-body">
                <div id="device-label-ocr-loading" class="text-center device-label-ocr-loading">
                    <i class="fas fa-spinner fa-spin fa-2x" aria-hidden="true"></i>
                    <p>{{ trans('device_label_ocr.loading') }}</p>
                    <p id="device-label-ocr-elapsed" class="text-muted"></p>
                </div>
                @if(\App\Services\Ocr\DeviceLabelOcrPhotos::enabled())
                    <div class="text-center">
                        <button type="button" class="btn btn-default btn-sm" id="device-label-ocr-share"
                            data-endpoint="{{ route('hardware.device-label-ocr.share') }}"
                            data-pending="{{ trans('device_label_ocr.sharing') }}"
                            data-saved="{{ trans('device_label_ocr.shared') }}"
                            data-failed="{{ trans('device_label_ocr.share_failed') }}">
                            <i class="fas fa-share-alt" aria-hidden="true"></i>
                            {{ trans('device_label_ocr.share') }}
                        </button>
                        <p id="device-label-ocr-share-status" role="status" aria-live="polite"></p>
                    </div>
                @endif
                <div id="device-label-ocr-error" class="alert alert-danger" hidden></div>
                <div id="device-label-ocr-results" hidden>
                    <div class="alert alert-warning">{{ trans('device_label_ocr.review_notice') }}</div>
                    <div class="row">
                        <div class="col-sm-6 col-sm-push-6" id="device-label-ocr-candidates"></div>
                        <div class="col-sm-6 col-sm-pull-6">
                            <div class="device-label-ocr-photo-wrap">
                                <div class="device-label-ocr-photo">
                                    <img id="device-label-ocr-preview" alt="{{ trans('device_label_ocr.photo_alt') }}">
                                    <svg id="device-label-ocr-boxes" preserveAspectRatio="none" aria-hidden="true" focusable="false"></svg>
                                </div>
                                <a id="device-label-ocr-download" class="btn btn-link" hidden>
                                    <i class="fas fa-download" aria-hidden="true"></i>
                                    {{ trans('device_label_ocr.download') }}
                                </a>
                            </div>
                            <details class="device-label-ocr-section" id="device-label-ocr-text">
                                <summary>{{ trans('device_label_ocr.lines_title') }}</summary>
                                <p class="help-block">{{ trans('device_label_ocr.lines_help') }}</p>
                                <div id="device-label-ocr-lines" class="device-label-ocr-lines"></div>
                                <div id="device-label-ocr-line-panel" class="device-label-ocr-line-panel" hidden>
                                    <label for="device-label-ocr-line-text">{{ trans('device_label_ocr.selected_text') }}</label>
                                    <input type="text" class="form-control" id="device-label-ocr-line-text" autocomplete="off" autocapitalize="off" spellcheck="false">
                                    <div class="device-label-ocr-actions">
                                        <button type="button" class="btn btn-default btn-sm" data-ocr-action="copy">
                                            <i class="fas fa-copy" aria-hidden="true"></i> {{ trans('device_label_ocr.copy') }}
                                        </button>
                                        <button type="button" class="btn btn-default btn-sm" data-ocr-action="serial">{{ trans('device_label_ocr.use_serial') }}</button>
                                        <button type="button" class="btn btn-default btn-sm" data-ocr-action="name">{{ trans('device_label_ocr.use_name') }}</button>
                                        <button type="button" class="btn btn-default btn-sm" data-ocr-action="notes">{{ trans('device_label_ocr.add_notes') }}</button>
                                    </div>
                                    <div class="input-group input-group-sm">
                                        <select id="device-label-ocr-field" class="form-control" aria-label="{{ trans('device_label_ocr.put_in_field') }}"></select>
                                        <span class="input-group-btn">
                                            <button type="button" class="btn btn-default" data-ocr-action="field">{{ trans('device_label_ocr.put') }}</button>
                                        </span>
                                    </div>
                                    <p id="device-label-ocr-line-status" class="help-block" role="status" aria-live="polite"></p>
                                </div>
                            </details>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-default pull-left device-label-ocr-retake">
                    <i class="fas fa-camera" aria-hidden="true"></i>
                    {{ trans('device_label_ocr.retake') }}
                </button>
                <button type="button" class="btn btn-default" data-dismiss="modal">{{ trans('general.cancel') }}</button>
                <button type="button" class="btn btn-primary" id="device-label-ocr-apply" disabled>
                    {{ trans('device_label_ocr.apply') }}
                </button>
            </div>
        </div>
    </div>
</div>

@php
    $deviceLabelOcrLabels = [
    'product' => trans('device_label_ocr.product'),
    'serial' => trans('device_label_ocr.serial'),
    'imei' => trans('device_label_ocr.imei'),
    'eid' => trans('device_label_ocr.eid'),
    'noneFound' => trans('device_label_ocr.none_found'),
    'skip' => trans('device_label_ocr.skip'),
    'existing' => trans('device_label_ocr.existing'),
    'notInCatalogue' => trans('device_label_ocr.not_in_catalogue'),
    'ambiguous' => trans('device_label_ocr.ambiguous'),
    'invalidImei' => trans('device_label_ocr.invalid_imei'),
    'applied' => trans('device_label_ocr.applied'),
    'partialApply' => trans('device_label_ocr.partial_apply'),
    'replaceConfirm' => trans('device_label_ocr.replace_confirm'),
    'uploadFailed' => trans('device_label_ocr.upload_failed'),
    'elapsed' => trans('device_label_ocr.elapsed'),
    'timeout' => trans('device_label_ocr.timeout'),
    'separateLine' => trans('device_label_ocr.separate_line'),
    'possibleSerial' => trans('device_label_ocr.possible_serial'),
    'nothingRecognised' => trans('device_label_ocr.nothing_recognised'),
    'productUnknown' => trans('device_label_ocr.product_unknown'),
    'lowConfidence' => trans('device_label_ocr.low_confidence'),
    'similarReading' => trans('device_label_ocr.similar_reading'),
    'whichCharacter' => trans('device_label_ocr.which_character'),
    'or' => trans('device_label_ocr.or'),
    'and' => trans('device_label_ocr.and'),
    'letter' => trans('device_label_ocr.letter'),
    'digit' => trans('device_label_ocr.digit'),
    'serialLength' => trans('device_label_ocr.serial_length'),
    'retake' => trans('device_label_ocr.retake'),
    'source' => trans('device_label_ocr.source'),
    'fromCode' => trans('device_label_ocr.from_code'),
    'secondReading' => trans('device_label_ocr.second_reading'),
    'confidence' => trans('device_label_ocr.confidence'),
    'noLines' => trans('device_label_ocr.no_lines'),
    'copied' => trans('device_label_ocr.copied'),
    'copyFailed' => trans('device_label_ocr.copy_failed'),
    'chooseField' => trans('device_label_ocr.choose_field'),
    'noCustomFields' => trans('device_label_ocr.no_custom_fields'),
    'putDone' => trans('device_label_ocr.put_done'),
    'replaceField' => trans('device_label_ocr.replace_field_confirm'),
    'fieldMissing' => trans('device_label_ocr.field_missing'),
    'serialField' => trans('device_label_ocr.serial'),
    'nameField' => trans('admin/hardware/form.name'),
    'notesField' => trans('general.notes'),
    ];
@endphp
<script type="application/json" id="device-label-ocr-labels" nonce="{{ csrf_token() }}">@json($deviceLabelOcrLabels)</script>

@push('css')
    <style nonce="{{ csrf_token() }}">
        .device-label-ocr-loading { padding: 32px 0; }
        #device-label-ocr-text summary { display: list-item; font-weight: bold; cursor: pointer; padding: 10px 0; }
        #device-label-ocr-share-status { margin-top: 6px; }
        .device-label-ocr-candidate { display: block; position: relative; padding: 8px 8px 8px 40px; border: 1px solid #ddd; border-radius: 4px; font-weight: normal; }
        .device-label-ocr-candidate + .device-label-ocr-candidate { margin-top: 6px; }
        .device-label-ocr-candidate + .btn { margin: 6px 0; }
        .device-label-ocr-candidate input { position: absolute; top: 7px; left: 8px; margin: 0; }
        .device-label-ocr-candidate .label { display: inline-block; white-space: normal; text-align: left; line-height: 1.4; }
        .device-label-ocr-source { display: block; margin-top: 4px; overflow-wrap: anywhere; }
        .device-label-ocr-doubt { margin: 6px 0; padding: 6px 10px; }
        .device-label-ocr-cut-out { width: 100%; max-height: 110px; object-fit: contain; border: 1px solid #ddd; border-radius: 4px; background: #fff; }
        .device-label-ocr-differs { padding: 0 1px; background: #f39c12; color: #000; font-weight: bold; }
        .device-label-ocr-section { margin-bottom: 20px; }
        .device-label-ocr-section h5 { font-weight: 700; }
        #device-label-ocr-reopen { margin-left: 6px; }
        .device-label-ocr-photo-wrap { text-align: center; margin-bottom: 16px; }
        .device-label-ocr-photo { position: relative; display: inline-block; max-width: 100%; line-height: 0; }
        .device-label-ocr-photo img { display: block; max-width: 100%; max-height: 60vh; width: auto; height: auto; border: 1px solid #ddd; border-radius: 4px; }
        .device-label-ocr-photo svg { position: absolute; top: 0; left: 0; width: 100%; height: 100%; pointer-events: none; }
        .device-label-ocr-photo polygon { fill: rgba(60, 141, 188, 0.15); stroke: #3c8dbc; stroke-width: 2px; vector-effect: non-scaling-stroke; pointer-events: auto; cursor: pointer; }
        .device-label-ocr-photo polygon.is-selected { fill: rgba(243, 156, 18, 0.3); stroke: #f39c12; stroke-width: 3px; }
        .device-label-ocr-lines { display: flex; flex-wrap: wrap; gap: 6px; }
        .device-label-ocr-line { padding: 6px 10px; border: 1px solid #ccc; border-radius: 4px; background: #fff; font-family: monospace; text-align: left; overflow-wrap: anywhere; max-width: 100%; }
        .device-label-ocr-line.is-selected { border-color: #f39c12; background: #fdf3e1; }
        .device-label-ocr-line-panel { margin-top: 12px; padding: 10px; border: 1px solid #f39c12; border-radius: 4px; }
        .device-label-ocr-line-panel input { font-family: monospace; }
        .device-label-ocr-actions { display: flex; flex-wrap: wrap; gap: 6px; margin: 8px 0; }
        @media (max-width: 767px) {
            #device-label-ocr-modal .modal-dialog { margin: 8px; }
            #device-label-ocr-modal .modal-footer { display: flex; flex-wrap: wrap; gap: 8px; }
            #device-label-ocr-modal .modal-footer .btn { flex: 1 1 auto; margin: 0; }
            #device-label-ocr-reopen { margin: 6px 0 0; }
            .device-label-ocr-line, .device-label-ocr-actions .btn { padding: 8px 12px; }
        }
    </style>
@endpush

@push('js')
    <script src="{{ mix('js/dist/device-label-ocr.js') }}" nonce="{{ csrf_token() }}"></script>
@endpush
