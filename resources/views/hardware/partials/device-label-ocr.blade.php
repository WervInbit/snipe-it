<div
    class="form-group"
    id="device-label-ocr"
    data-endpoint="{{ route('hardware.device-label-ocr') }}"
>
    <label class="col-md-3 control-label">{{ trans('device_label_ocr.action') }}</label>
    <div class="col-md-7 col-sm-12">
        <button type="button" class="btn btn-default" id="device-label-ocr-button">
            <i class="fas fa-camera" aria-hidden="true"></i>
            {{ trans('device_label_ocr.action') }}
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
                </div>
                <div id="device-label-ocr-error" class="alert alert-danger" hidden></div>
                <div id="device-label-ocr-results" hidden>
                    <div class="alert alert-warning">{{ trans('device_label_ocr.review_notice') }}</div>
                    <div class="row">
                        <div class="col-sm-4">
                            <img id="device-label-ocr-preview" class="img-responsive img-thumbnail" alt="">
                        </div>
                        <div class="col-sm-8" id="device-label-ocr-candidates"></div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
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
    'notInCatalogue' => trans('device_label_ocr.not_in_catalogue'),
    'ambiguous' => trans('device_label_ocr.ambiguous'),
    'invalidImei' => trans('device_label_ocr.invalid_imei'),
    'applied' => trans('device_label_ocr.applied'),
    'partialApply' => trans('device_label_ocr.partial_apply'),
    'replaceConfirm' => trans('device_label_ocr.replace_confirm'),
    'uploadFailed' => trans('device_label_ocr.upload_failed'),
    'source' => trans('device_label_ocr.source'),
    'confidence' => trans('device_label_ocr.confidence'),
    ];
@endphp
<script type="application/json" id="device-label-ocr-labels" nonce="{{ csrf_token() }}">@json($deviceLabelOcrLabels)</script>

@push('css')
    <style nonce="{{ csrf_token() }}">
        .device-label-ocr-loading { padding: 32px 0; }
        .device-label-ocr-candidate { display: block; padding: 8px; border: 1px solid #ddd; border-radius: 4px; font-weight: normal; }
        .device-label-ocr-candidate + .device-label-ocr-candidate { margin-top: 6px; }
        .device-label-ocr-candidate input { margin-right: 8px; }
        .device-label-ocr-source { display: block; margin: 4px 0 0 24px; overflow-wrap: anywhere; }
        .device-label-ocr-section { margin-bottom: 20px; }
        .device-label-ocr-section h5 { font-weight: 700; }
        @media (max-width: 767px) {
            #device-label-ocr-modal .modal-dialog { margin: 8px; }
            #device-label-ocr-preview { max-height: 220px; margin: 0 auto 16px; }
        }
    </style>
@endpush

@push('js')
    <script src="{{ mix('js/dist/device-label-ocr.js') }}" nonce="{{ csrf_token() }}"></script>
@endpush
