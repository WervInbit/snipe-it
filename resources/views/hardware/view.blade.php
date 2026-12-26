@extends('layouts/default')

{{-- Page title --}}
@section('title')
    {{ trans('admin/hardware/general.view') }} {{ $asset->asset_tag }}
    @parent
@stop

{{-- Page content --}}
@section('content')
@include('identifiers.existing', ['identifierRecord' => $asset])
@php
    $statusEvents = $asset->statusEvents()->with(['fromStatus', 'toStatus', 'user'])->get();
    $assetProductImageUrl = $asset->getImageUrl();
@endphp

@push('css')
<style>
.spec-detail-row {
    border-top: 1px solid #e5e7eb;
    margin-top: 8px;
    padding-top: 8px;
}
.spec-detail-row .col-md-3,
.spec-detail-row .col-md-9 {
    border-top: 0 !important;
    overflow-wrap: break-word;
    word-break: normal;
}
.spec-detail-row--override {
    background-color: #eef5ff;
    border-left: 4px solid #337ab7;
}
.spec-detail-label {
    font-weight: 600;
}
.spec-detail-meta {
    display: block !important;
    border-top: 0 !important;
    margin-top: 6px;
    padding: 0 !important;
    overflow-wrap: anywhere;
    word-break: normal;
}
.spec-source-indicator {
    display: inline-flex !important;
    align-items: center;
    margin-left: 6px;
    color: #6b7280;
    cursor: help;
    vertical-align: middle;
}
.spec-source-indicator .fas {
    font-size: 0.9em;
}
.test-photo-strip {
    display: flex;
    flex-wrap: nowrap;
    gap: 0.5rem;
    overflow-x: auto;
    padding-top: 0.25rem;
}
.test-photo-strip img {
    width: 48px;
    height: 48px;
    object-fit: cover;
    border-radius: 8px;
    border: 1px solid #e2e8f0;
    cursor: pointer;
}
#photoViewerModal img {
    max-width: 100%;
    max-height: 100%;
    width: auto;
    height: auto;
    object-fit: contain;
}
.row-new-striped > .row.asset-detail-edit-row > div {
    vertical-align: top;
}
.row-new-striped > .row.asset-detail-edit-row .asset-detail-content,
.row-new-striped > .row.asset-detail-edit-row .asset-detail-content div {
    display: block;
    border-top: 0;
    padding: 0;
}
.row-new-striped > .row.asset-detail-edit-row .asset-detail-control {
    margin-top: 10px;
    margin-bottom: 10px;
}
.row-new-striped > .row.asset-detail-edit-row .asset-detail-control:last-child {
    margin-bottom: 0;
}
.status-history-drawer-backdrop {
    position: fixed;
    inset: 0;
    z-index: 1040;
    display: none;
    background: rgba(15, 23, 42, 0.42);
}
.status-history-drawer {
    position: fixed;
    top: 0;
    right: 0;
    z-index: 1041;
    width: min(520px, 92vw);
    height: 100vh;
    padding: 20px;
    overflow-y: auto;
    background: #fff;
    box-shadow: -8px 0 24px rgba(15, 23, 42, 0.24);
    transform: translateX(105%);
    transition: transform 180ms ease;
}
.status-history-drawer.is-open {
    transform: translateX(0);
}
.status-history-drawer-backdrop.is-open {
    display: block;
}
.status-history-drawer__header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    margin-bottom: 16px;
}
.status-history-drawer__header h2 {
    margin: 0;
    font-size: 20px;
}
.status-history-drawer__event {
    padding: 12px 0;
    border-top: 1px solid #e5e7eb;
}
.status-history-drawer__event:first-child {
    border-top: 0;
}
.status-history-drawer__transition {
    margin: 4px 0;
    font-weight: 600;
}
body.status-history-drawer-open {
    overflow: hidden;
}
@media screen and (max-width: 991px) {
    #details .row-new-striped,
    #details .row-new-striped > .row,
    #details .row-new-striped > .row > div {
        display: block;
        width: 100%;
    }
    #details .row-new-striped > .row {
        padding: 6px 0;
    }
    #details .row-new-striped > .row > div {
        border-top: 0;
        padding: 4px 8px;
    }
    #details .row-new-striped > .row > div:first-child {
        padding-bottom: 0;
    }
    #details .spec-detail-row .col-md-9,
    #details .spec-detail-meta {
        overflow-wrap: anywhere;
    }
}
.hardware-tests-tab-actions {
    margin-bottom: 15px;
    text-align: left;
}
.hardware-tests-tab-actions__form {
    margin: 0;
}
.hardware-tests-tab-actions__controls {
    display: flex;
    align-items: end;
    gap: 10px;
    flex-wrap: wrap;
}
.hardware-tests-tab-actions__profile {
    flex: 1 1 260px;
    max-width: 420px;
}
.hardware-tests-tab-actions__button {
    display: inline-flex;
    align-items: center;
    gap: 0.5rem;
}
.hardware-tests-tab-actions__link {
    display: inline-block;
    margin-top: 8px;
}
.hardware-tests-run-list {
    display: flex;
    flex-direction: column;
    gap: 0.75rem;
}
.hardware-test-run-row {
    border: 1px solid #d7dee8;
    border-radius: 8px;
    background: #fff;
    overflow: hidden;
}
.hardware-test-run-row__header {
    display: flex;
    align-items: center;
    gap: 0.75rem;
    padding: 0.85rem 1rem;
    border-bottom: 1px solid #edf1f6;
}
.hardware-test-run-row__summary {
    flex: 1 1 auto;
    min-width: 0;
    border: 0;
    padding: 0;
    background: transparent;
    text-align: left;
    display: grid;
    grid-template-columns: minmax(0, 1fr) auto auto;
    gap: 0.75rem;
    align-items: center;
}
.hardware-test-run-row__summary-main {
    min-width: 0;
}
.hardware-test-run-row__primary {
    display: block;
    font-weight: 600;
    color: #1f2937;
    font-size: 0.85rem;
    line-height: 1.3;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}
.hardware-test-run-row__stats {
    font-size: 0.85rem;
    color: #374151;
    white-space: nowrap;
}
.hardware-test-run-row__chevron {
    color: #4b5563;
    transition: transform 0.2s ease;
    font-size: 0.9rem;
}
.hardware-test-run-row__summary[aria-expanded="true"] .hardware-test-run-row__chevron {
    transform: rotate(180deg);
}
.hardware-test-run-row__actions {
    display: inline-flex;
    align-items: center;
    gap: 0.5rem;
    flex: 0 0 auto;
}
.hardware-test-run-row__actions form {
    margin: 0;
}
.hardware-test-run-row__details {
    background: #f8fafc;
}
.hardware-test-run-row__details .panel-body {
    padding: 0.85rem 1rem;
}
.hardware-test-result-item {
    padding: 0.45rem 0;
}
.hardware-test-result-item + .hardware-test-result-item {
    border-top: 1px solid #e5e7eb;
}
.hardware-test-result-meta {
    display: grid;
    grid-template-columns: minmax(0, 1fr) auto;
    gap: 0.25rem 0.75rem;
    align-items: start;
}
.hardware-test-result-label {
    display: inline-flex;
    flex-wrap: wrap;
    gap: 0.35rem;
    align-items: center;
    min-width: 0;
    font-weight: 600;
}
.hardware-test-result-status {
    white-space: nowrap;
}
.hardware-test-result-note {
    grid-column: 1 / -1;
    color: #6b7280;
    line-height: 1.4;
}
.hardware-run-test-button {
    display: block;
    min-height: 84px;
    padding: 0 18px 0 38px;
    font-size: 1.35rem;
    font-weight: 700;
    line-height: 84px;
    text-align: left;
    background-color: #58a9fb;
    border-color: #489df4;
    color: #fff;
}
.hardware-run-test-button:hover,
.hardware-run-test-button:focus {
    background-color: #4a9cf0;
    border-color: #3d91e7;
    color: #fff;
}
.hardware-run-test-button > :first-child {
    width: 28px;
    line-height: 84px;
}
.hardware-run-test-button > i,
.hardware-run-test-button svg {
    font-size: 1.5rem;
}
.hardware-tests-tab-fab {
    position: fixed;
    right: 16px;
    bottom: calc(16px + env(safe-area-inset-bottom, 0px));
    z-index: 1060;
    display: none;
}
.hardware-tests-tab-fab.is-visible {
    display: block;
}
@media (max-width: 991px) {
    /* Room to scroll the last buttons above the floating one. */
    #tests {
        padding-bottom: calc(88px + env(safe-area-inset-bottom, 0px));
    }
}
.hardware-tests-tab-fab__button {
    display: inline-flex;
    align-items: center;
    gap: 10px;
    min-height: 56px;
    padding: 0 20px;
    border: 0;
    border-radius: 999px;
    box-shadow: 0 8px 20px rgba(0, 0, 0, 0.25);
    font-size: 1.6rem;
    font-weight: 600;
    line-height: 1;
}
.hardware-tests-tab-fab__button i {
    font-size: 1.5rem;
}
.hardware-tests-tab-fab__label {
    font-size: 1.6rem;
    font-weight: 600;
}
#components .asset-components-mobile,
#components .asset-component-history-mobile {
    display: flex;
    flex-direction: column;
    gap: 10px;
}
#components .asset-components-mobile__section-label {
    color: #6b7280;
    font-size: 12px;
    font-weight: 700;
    margin: 6px 0 0;
    text-transform: uppercase;
}
#components .asset-component-card,
#components .asset-component-history-card {
    background: #fff;
    border: 1px solid #d9e2ec;
    border-radius: 6px;
    box-shadow: 0 6px 18px rgba(15, 35, 55, 0.08);
    overflow: visible;
}
#components .asset-component-card--child {
    border-left: 4px solid #b8c7d6;
    box-shadow: none;
    margin-left: 16px;
}
#components .asset-component-card--removed {
    opacity: 0.95;
}
#components .asset-component-card__body,
#components .asset-component-history-card {
    padding: 12px;
}
#components .asset-component-card__badges {
    display: flex;
    flex-wrap: wrap;
    gap: 5px;
    margin-bottom: 8px;
}
#components .asset-component-card__badges .label {
    display: inline-block;
    line-height: 1.1;
}
#components .asset-component-card__name {
    color: #1f2937;
    font-size: 15px;
    font-weight: 700;
    overflow-wrap: anywhere;
}
#components .asset-component-card__name a {
    color: #236184;
}
#components .asset-component-card__subtitle,
#components .asset-component-card__note,
#components .asset-component-card__baseline-note,
#components .asset-component-history-card__date,
#components .asset-component-history-card__meta,
#components .asset-component-history-card__note {
    color: #66788a;
    font-size: 12px;
}
#components .asset-component-card__subtitle,
#components .asset-component-card__note,
#components .asset-component-card__baseline-note {
    margin-top: 6px;
}
#components .asset-component-card__baseline-note {
    background: #f4f7fb;
    border: 1px solid #dde7f0;
    border-radius: 4px;
    padding: 8px;
}
#components .asset-component-card__meta {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 7px 10px;
    margin: 10px 0 0;
}
#components .asset-component-card__meta div,
#components .asset-component-card__meta dd {
    min-width: 0;
}
#components .asset-component-card__meta dt {
    color: #1f2937;
    display: block;
    font-size: 11px;
    font-weight: 700;
    text-transform: uppercase;
}
#components .asset-component-card__meta dd {
    color: #66788a;
    font-size: 12px;
    margin: 0;
    overflow-wrap: anywhere;
}
#components .asset-component-condition-control--mobile {
    border-top: 1px solid #d9e2ec;
    display: grid;
    grid-template-columns: minmax(0, 1fr) auto;
    gap: 6px;
    margin-top: 12px;
    padding-top: 12px;
}
#components .asset-component-condition-control--mobile .asset-component-condition-control__label {
    grid-column: 1 / -1;
    margin: 0;
}
#components .asset-component-condition-control--mobile .form-control {
    max-width: 100%;
    min-width: 0;
}
#components .asset-component-card__actions {
    align-items: stretch;
    background: #f8fafc;
    border-top: 1px solid #d9e2ec;
    display: grid;
    gap: 8px;
    grid-template-columns: minmax(0, 1fr) auto;
    padding: 10px;
}
#components .asset-component-card__actions--single {
    grid-template-columns: minmax(0, 1fr);
}
#components .asset-component-card__default-action {
    margin: 0;
}
#components .asset-component-card__more > .btn {
    min-height: 34px;
    min-width: 76px;
}
#components .asset-component-card__more .dropdown-menu {
    left: auto;
    min-width: 210px;
    right: 0;
}
#components .asset-component-history-card__date {
    display: block;
    margin-bottom: 4px;
}
#components .asset-component-history-card__title {
    font-weight: 700;
    overflow-wrap: anywhere;
}
#components .asset-component-history-card__meta,
#components .asset-component-history-card__note {
    margin-top: 4px;
}
@media (max-width: 991px) {
    .info-stack-container {
        clear: both;
        display: flex;
        flex-direction: column;
        gap: 15px;
        max-width: 100%;
        min-width: 0;
        width: 100%;
    }
    .info-stack-container > .info-stack {
        flex: 0 0 auto;
        width: 100%;
        max-width: 100%;
        float: none;
        left: auto;
        min-width: 0;
        right: auto;
        margin-top: 0;
    }
    .hardware-tests-tab-actions {
        margin-bottom: 10px;
    }
    .hardware-tests-tab-actions__controls {
        align-items: stretch;
        flex-direction: column;
    }
    .hardware-tests-tab-actions__profile {
        max-width: none;
    }
    .hardware-tests-tab-actions__button {
        justify-content: center;
    }
    .hardware-test-run-row__summary {
        grid-template-columns: minmax(0, 1fr) auto auto;
    }
    .hardware-test-run-row__stats {
        grid-column: auto;
        white-space: nowrap;
        font-size: 0.78rem;
    }
    .hardware-test-run-row__header {
        align-items: center;
        flex-wrap: nowrap;
        gap: 0.5rem;
    }
    .hardware-test-run-row__actions {
        width: auto;
        justify-content: flex-end;
        flex-wrap: nowrap;
        gap: 0.35rem;
    }
    .hardware-test-run-row__actions .btn {
        padding: 3px 8px;
        font-size: 12px;
        line-height: 1.2;
    }
    .hardware-test-result-meta {
        grid-template-columns: 1fr;
        gap: 0.2rem;
    }
    .hardware-test-result-status {
        white-space: normal;
    }
    #components .clearfix .btn {
        float: none !important;
        width: 100%;
    }
    #components .panel-body {
        padding: 10px;
    }
}
.asset-tests-attention {
    cursor: pointer;
}
.asset-tests-attention__header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
}
.asset-tests-attention__title {
    margin: 0;
}
.asset-tests-attention__hint {
    display: block;
    margin-top: 0.25rem;
    color: #6b7280;
    font-size: 0.85em;
}
.asset-tests-attention__content {
    display: none;
    margin-top: 0.75rem;
}
.asset-tests-attention.is-expanded .asset-tests-attention__content {
    display: block;
}
.asset-tests-attention__chevron {
    flex: 0 0 auto;
    transition: transform 0.2s ease;
}
.asset-tests-attention.is-expanded .asset-tests-attention__chevron {
    transform: rotate(180deg);
}
</style>
@endpush

@inject('qrLabels', 'App\\Services\\QrLabelService')

@php
    $qrFormats = collect(explode(',', $snipeSettings->qr_formats ?? 'png,pdf,qr'))
        ->map(fn ($format) => strtolower(trim($format)))
        ->filter()
        ->values()
        ->all();
    $selectedTemplate = request('template', $snipeSettings->qr_label_template ?? config('qr_templates.default'));
    $qrTemplates = config('qr_templates.templates');
    $qrPng = in_array('png', $qrFormats) ? $qrLabels->url($asset, 'png', $selectedTemplate) : null;
    $qrPdf = in_array('pdf', $qrFormats) ? $qrLabels->url($asset, 'pdf', $selectedTemplate) : null;
    $qrPreview = null;
    if (config('qr_templates.enable_ui', true) && ($qrPdf || $qrPng)) {
        $qrPreview = $qrLabels->previewData($asset, $selectedTemplate);
    }
@endphp

    <div class="row">

        @if (!$asset->model)
            <div class="col-md-12">
                <div class="callout callout-danger">
                    <p><strong>{{ trans('admin/models/message.no_association') }}</strong> {{ trans('admin/models/message.no_association_fix') }}</p>
                </div>
            </div>
        @endif

        @if ($asset->checkInvalidNextAuditDate())
            <div class="col-md-12">
                <div class="callout callout-warning">
                    <p><strong>{{ trans('general.warning',
                        [
                            'warning' => trans('admin/hardware/message.warning_audit_date_mismatch',
                                    [
                                        'last_audit_date' => Helper::getFormattedDateObject($asset->last_audit_date, 'datetime', false),
                                        'next_audit_date' => Helper::getFormattedDateObject($asset->next_audit_date, 'date', false)
                                    ]
                                    )
                        ]
                        ) }}</strong></p>
                </div>
            </div>
        @endif

        @if ($asset->deleted_at!='')
            <div class="col-md-12">
                <div class="callout callout-warning">
                    <x-icon type="warning" />
                    {{ trans('general.asset_deleted_warning') }}
                </div>
            </div>
        @endif

        @if (optional($asset->assetTests()->first())->needs_cleaning)
            <div class="col-md-12">
                <span class="badge badge-warning">{{ trans('tests.needs_cleaning') }}</span>
            </div>
        @endif

        @if (!empty($testSummary) && ($testSummary['missing_run'] || $testSummary['failed']->isNotEmpty() || $testSummary['incomplete']->isNotEmpty()))
            <div class="col-md-12">
                <div class="callout callout-warning asset-tests-attention"
                     data-testid="asset-tests-attention"
                     role="button"
                     tabindex="0"
                     aria-expanded="false">
                    <div class="asset-tests-attention__header">
                        <div>
                            <p class="asset-tests-attention__title"><strong>{{ trans('tests.latest_run_attention') }}</strong></p>
                            <small class="asset-tests-attention__hint">{{ trans('tests.click_to_unfold') }}</small>
                        </div>
                        <span class="asset-tests-attention__chevron" aria-hidden="true">
                            <x-icon type="caret-down" />
                        </span>
                    </div>
                    <div class="asset-tests-attention__content">
                        <ul class="mb-0">
                            @include('hardware.partials.test-issue-lines', ['testSummary' => $testSummary])
                        </ul>
                        @if ($testSummary['run'])
                            <small class="text-muted">
                                {{ trans('tests.last_run_with_user', [
                                    'date' => optional($testSummary['run']->finished_at ?? $testSummary['run']->created_at)->format('Y-m-d H:i'),
                                    'user' => optional($testSummary['run']->user)->name ?? trans('general.unknown'),
                                ]) }}
                            </small>
                        @endif
                    </div>
                </div>
            </div>
        @endif

        <div class="col-md-12">
            <div class="nav-tabs-custom">
                <ul class="nav nav-tabs hidden-print">

                    <li class="active">
                        <a href="#details" data-toggle="tab">
                          <span class="hidden-lg hidden-md">
                            <x-icon type="info-circle" class="fa-2x" />
                          </span>
                            <span class="hidden-xs hidden-sm">{{ trans('admin/users/general.info') }}</span>
                        </a>
                    </li>

                    @can('view', \App\Models\License::class)
                    <li>
                        <a href="#software" data-toggle="tab">
                          <span class="hidden-lg hidden-md">
                           <x-icon type="licenses" class="fa-2x" />
                          </span>
                            <span class="hidden-xs hidden-sm">{{ trans('general.licenses') }}
                                {!! ($asset->licenses->count() > 0 ) ? '<span class="badge badge-secondary">'.number_format($asset->licenses->count()).'</span>' : '' !!}
                          </span>
                        </a>
                    </li>
                    @endcan

                    @can('view', \App\Models\ComponentInstance::class)
                    <li>
                        <a href="#components" data-toggle="tab">
                            <span class="hidden-lg hidden-md">
                            <x-icon type="components" class="fa-2x" />
                          </span>
                            <span class="hidden-xs hidden-sm">{{ trans('general.components') }}
                                @php
                                    $componentTabCount = isset($componentRoster)
                                        ? $componentRoster->rows->count()
                                        : ($asset->trackedComponents->count() + ($asset->modelNumber?->componentTemplates->count() ?? 0));
                                @endphp
                                {!! ($componentTabCount > 0) ? '<span class="badge badge-secondary">'.number_format($componentTabCount).'</span>' : '' !!}
                          </span>
                        </a>
                    </li>
                    @endcan

                    @if ($asset->assignedAccessories->count() > 0)
                        @can('view', \App\Models\Accessory::class)
                        <li>
                            <a href="#accessories_assigned" data-toggle="tab" data-tooltip="true">

                                <span class="hidden-lg hidden-md">
                                    <i class="fas fa-keyboard fa-2x"></i>
                                </span>
                                <span class="hidden-xs hidden-sm">
                                    {{ trans('general.accessories_assigned') }}
                                    {!! ($asset->assignedAccessories()->count() > 0 ) ? '<span class="badge badge-secondary">'.number_format($asset->assignedAccessories()->count()).'</span>' : '' !!}

                                </span>
                            </a>
                        </li>
                        @endcan
                    @endif

                    <li>
                        <a href="#history" data-toggle="tab">
                          <span class="hidden-lg hidden-md">
                              <x-icon type="history" class="fa-2x "/>
                          </span>
                            <span class="hidden-xs hidden-sm">{{ trans('general.history') }}
                          </span>
                        </a>
                    </li>

                    @can('view', \App\Models\Asset::class)
                    <li>
                        <a href="#tests" data-toggle="tab">
                          <span class="hidden-lg hidden-md">
                              <x-icon type="audit" class="fa-2x" />
                          </span>
                            <span class="hidden-xs hidden-sm">{{ trans('tests.tests_workflows') }}
                                {!! ($asset->tests()->count() > 0 ) ? '<span class="badge badge-secondary">'.number_format($asset->tests()->count()).'</span>' : '' !!}
                          </span>
                        </a>
                    </li>

                    <li>
                        <a href="#images" data-toggle="tab">
                          <span class="hidden-lg hidden-md">
                              <i class="fas fa-camera fa-2x"></i>
                          </span>
                            <span class="hidden-xs hidden-sm">{{ trans('general.images') }}
                                {!! ($asset->images->count() > 0 ) ? '<span class="badge badge-secondary">'.number_format($asset->images->count()).'</span>' : '' !!}
                          </span>
                        </a>
                    </li>

                    @endcan

                    @can('viewFiles', $asset)
                    <li>
                        <a href="#files" data-toggle="tab">
                          <span class="hidden-lg hidden-md">
                            <x-icon type="files" class="fa-2x" />
                          </span>
                            <span class="hidden-xs hidden-sm">{{ trans('general.files') }}
                                {!! ($asset->uploads->count() > 0 ) ? '<span class="badge badge-secondary">'.number_format($asset->uploads->count()).'</span>' : '' !!}
                          </span>
                        </a>
                    </li>
                    @endcan

                    @if ($asset->model)
                        @can('viewFiles', $asset->model)
                        <li>
                            <a href="#modelfiles" data-toggle="tab">
                              <span class="hidden-lg hidden-md">
                                  <x-icon type="more-files" class="fa-2x" />
                              </span>
                                <span class="hidden-xs hidden-sm">
                                {{ trans('general.model_resources') }}
                                    {!! ($asset->model->uploads->count() > 0 ) ? '<span class="badge badge-secondary">'.number_format($asset->model->uploads->count()).'</span>' : '' !!}
                              </span>
                            </a>
                        </li>
                        @endcan
                    @endif


                </ul>

                <div class="tab-content">
                    <div class="tab-pane fade in active" id="details">
                    <div class="row">

                        <div class="info-stack-container">
                            <!-- Start button column -->
                            <div class="col-md-3 col-xs-12 col-sm-push-9 info-stack">

                                <div class="col-md-12 text-center">
                                    @if ($assetProductImageUrl)
                                        <div class="text-center col-md-12" style="padding-bottom: 15px;">
                                            <a href="{{ $assetProductImageUrl }}" data-toggle="lightbox" data-type="image">
                                                <img src="{{ $assetProductImageUrl }}" class="assetimg img-responsive" alt="{{ $asset->getDisplayNameAttribute() }}">
                                            </a>
                                        </div>
                                    @else
                                        <!-- generic image goes here -->
                                    @endif
                                </div>


                                @if ($asset->deleted_at=='')
                            @can('view', \App\Models\Asset::class)
                                <div class="col-md-12 hidden-print" style="padding-top: 5px;">
                                    <a href="#tests" data-toggle="tab" class="btn btn-primary btn-social btn-block hidden-print hardware-run-test-button" aria-controls="tests" data-testid="hardware-run-test-button">
                                        <x-icon type="audit" />
                                        {{ trans('tests.run_test_button') }}
                                    </a>
                                </div>
                            @endcan

                            @can('update', $asset)
                                <div class="col-md-12 hidden-print" style="padding-top: 5px;">
                                    <a href="{{ route('hardware.edit', $asset) }}" class="btn btn-sm btn-warning btn-social btn-block hidden-print">
                                        <x-icon type="edit" />
                                        {{ trans('admin/hardware/general.edit') }}
                                    </a>
                                </div>
                            @endcan

                            @can('update', \App\Models\Asset::class)
                                <div class="col-md-12 hidden-print" style="padding-top: 5px;">
                                    <button type="button" style="width: 100%" class="btn btn-sm btn-primary btn-block btn-social hidden-print" onclick="var f=document.getElementById('note-form');f.style.display=f.style.display==='none'?'block':'none';">
                                        <x-icon type="note" />
                                        {{ trans('general.add_note') }}
                                    </button>
                                    <form id="note-form" method="POST" action="{{ route('notes.store') }}" style="display:none; margin-top:10px;">
                                        @csrf
                                        <input type="hidden" name="type" value="asset">
                                        <input type="hidden" name="id" value="{{ $asset->id }}">
                                        <textarea class="form-control" name="note" required></textarea>
                                        <button type="submit" class="btn btn-primary" style="margin-top:10px;">{{ trans('general.save') }}</button>
                                    </form>
                                </div>
                            @endcan

                                @can('create', $asset)
                                    <div class="col-md-12 hidden-print" style="padding-top: 5px;">
                                        <a href="{{ route('clone/hardware', $asset->id) }}" class="btn btn-sm btn-info btn-block btn-social hidden-print">
                                            <x-icon type="clone" />
                                            {{ trans('admin/hardware/general.clone') }}
                                        </a>
                                    </div>
                                @endcan

                                {{-- Legacy TCPDF label generator hidden while QR module is active --}}

                                @can('delete', $asset)
                                    <div class="col-md-12 hidden-print" style="padding-top: 30px; padding-bottom: 30px;">

                                        @if ($asset->deleted_at=='')
                                            <button class="btn btn-sm btn-block btn-danger btn-social delete-asset" onclick="return confirm('{{ trans('general.sure_to_delete_var', ['item' => $asset->asset_tag]) }}');">
                                                <x-icon type="delete" />
                                                {{ trans('general.delete') }}
                                            </button>
                                            <span class="sr-only">{{ trans('general.delete') }}</span>
                                        @else
                                            <form method="POST" action="{{ route('restore/hardware', [$asset]) }}">
                                                @csrf
                                                <button class="btn btn-sm btn-block btn-warning btn-social delete-asset">
                                                    <x-icon type="restore" />
                                                    {{ trans('general.restore') }}
                                                </button>
                                            </form>
                                        @endif
                                    </div>
                                @endcan

                                @if (config('qr_templates.enable_ui', true) && ($qrPdf || $qrPng))
                                    <div class="col-md-12 hidden-print" style="padding-top: 5px;" data-testid="asset-qr-action-panel">
                                        @include('hardware.partials.qr-label-widget', [
                                            'asset' => $asset,
                                            'qrPdf' => $qrPdf,
                                            'qrPng' => $qrPng,
                                            'qrPreview' => $qrPreview,
                                            'qrTemplates' => $qrTemplates,
                                            'selectedTemplate' => $selectedTemplate,
                                        ])
                                    </div>
                                @endif

                            @endif
                                <br><br>
                            </div>




                            <!-- End button column -->

                            <div class="col-md-9 col-xs-12 col-sm-pull-3 info-stack">

                                <div class="row-new-striped">

                                    @if ($asset->asset_tag)
                                        <div class="row">
                                            <div class="col-md-3">
                                                <strong>{{ trans('admin/hardware/form.tag') }}</strong>
                                            </div>
                                            <div class="col-md-9">
                                                <span class="js-copy-assettag">{{ $asset->asset_tag  }}</span>

                                                <i class="fa-regular fa-clipboard js-copy-link hidden-print" data-clipboard-target=".js-copy-assettag" aria-hidden="true" data-tooltip="true" data-placement="top" title="{{ trans('general.copy_to_clipboard') }}">
                                                    <span class="sr-only">{{ trans('general.copy_to_clipboard') }}</span>
                                                </i>
                                            </div>
                                        </div>
                                    @endif

                                    @if ($asset->serial)
                                        <div class="row">
                                            <div class="col-md-3">
                                                <strong>{{ trans('admin/hardware/form.serial') }}</strong>
                                            </div>
                                            <div class="col-md-9">
                                                <span class="js-copy-serial">{{ $asset->serial  }}</span>

                                                <i class="fa-regular fa-clipboard js-copy-link hidden-print" data-clipboard-target=".js-copy-serial" aria-hidden="true" data-tooltip="true" data-placement="top" title="{{ trans('general.copy_to_clipboard') }}">
                                                    <span class="sr-only">{{ trans('general.copy_to_clipboard') }}</span>
                                                </i>
                                            </div>
                                        </div>
                                    @endif

                                    @if ($asset->model)
                                        <div class="row" data-testid="asset-detail-model">
                                            <div class="col-md-3">
                                                <strong>
                                                    {{ trans('admin/hardware/form.model') }}
                                                </strong>
                                            </div>
                                            <div class="col-md-9">
                                                @can('view', \App\Models\AssetModel::class)
                                                    <a href="{{ route('models.show', $asset->model->id) }}">
                                                        {{ $asset->model->name }}
                                                    </a>
                                                @else
                                                    {{ $asset->model->name }}
                                                @endcan
                                            </div>
                                        </div>
                                    @endif

                                    <div class="row" data-testid="asset-detail-model-number">
                                        <div class="col-md-3">
                                            <strong>
                                                {{ trans('admin/models/table.modelnumber') }}
                                            </strong>
                                        </div>
                                        <div class="col-md-9">
                                            {{ $asset->displayModelNumber() ?? '' }}
                                        </div>
                                    </div>


                                    @if ($asset->deleted_at!='')
                                        <div class="row">
                                            <div class="col-md-3">
                                                <span class="text-danger"><strong>{{ trans('general.deleted') }}</strong></span>
                                            </div>
                                            <div class="col-md-9">
                                                {{ \App\Helpers\Helper::getFormattedDateObject($asset->deleted_at, 'date', false) }}

                                            </div>
                                        </div>
                                    @endif



                                    @if ($asset->assetstatus)
                                        @php
                                            $__status_options = $statuslabel_list;
                                            $selectedStatus = old('status_id', $asset->status_id);
                                            $canUpdateStatus = Gate::allows('update', $asset);
                                            $canMoveSaleLifecycle = Gate::allows('assets.sale_transition');
                                            $canUseDetailStatusForm = $canUpdateStatus || $canMoveSaleLifecycle;
                                            $currentStatusIsLocked = app(\App\Services\Assets\AssetStatusTransitionGuardService::class)
                                                ->isLockedStatus($asset->assetstatus);
                                            $canExitLockedStatus = auth()->user()->isAdmin() || auth()->user()->isSuperUser();
                                            $statusLabelsById = \App\Models\Statuslabel::query()
                                                ->whereIn('id', array_keys($__status_options))
                                                ->get()
                                                ->keyBy('id');
                                            $__status_options = collect($__status_options)
                                                ->filter(function ($label, $id) use ($selectedStatus, $statusLabelsById, $canUpdateStatus, $canMoveSaleLifecycle, $currentStatusIsLocked, $canExitLockedStatus) {
                                                    if ((string) $selectedStatus === (string) $id) {
                                                        return true;
                                                    }

                                                    if ($currentStatusIsLocked && !$canExitLockedStatus) {
                                                        return false;
                                                    }

                                                    $statusLabel = $statusLabelsById->get((int) $id);
                                                    $isPreSale = \App\Models\Asset::isPreSaleStatus($statusLabel);
                                                    $isSold = \App\Models\Asset::isSoldStatus($statusLabel);

                                                    if (!$canUpdateStatus) {
                                                        return ($isPreSale || $isSold) && $canMoveSaleLifecycle;
                                                    }

                                                    if (($isPreSale || $isSold) && !$canMoveSaleLifecycle) {
                                                        return false;
                                                    }

                                                    return true;
                                                })
                                                ->all();
                                            $selectedQualityGrade = old('quality_grade', $asset->quality_grade);
                                            $qualityOptions = \App\Models\Asset::qualityGradeOptions();
                                            $canUpdateQualityGrade = Gate::allows('updateQualityGrade', $asset);
                                            $statusType = $asset->assetstatus->getStatuslabelType();
                                        @endphp

                                        @php
                                            $detailStatusFormId = 'asset-detail-status-form-'.$asset->id;
                                        @endphp
                                        @if ($canUseDetailStatusForm || $canUpdateQualityGrade)
                                            <form id="{{ $detailStatusFormId }}" method="POST" action="{{ route('hardware.status.update', $asset) }}" style="display:none;">
                                                @csrf
                                                @method('PATCH')
                                                <input type="hidden" name="status_confirmation_hash" value="">
                                                <input type="hidden" name="status_override_reason" value="">
                                                <input type="hidden" name="locked_status_identifier" value="">
                                            </form>

                                            <div class="modal fade"
                                                 id="asset-status-confirmation-{{ $asset->id }}"
                                                 tabindex="-1"
                                                 role="dialog"
                                                 aria-hidden="true"
                                                 aria-labelledby="asset-status-confirmation-title-{{ $asset->id }}">
                                                <div class="modal-dialog" role="document">
                                                    <div class="modal-content">
                                                        <div class="modal-header">
                                                            <button type="button" class="close" data-dismiss="modal" aria-label="{{ trans('general.close') }}"><span aria-hidden="true">&times;</span></button>
                                                            <h4 class="modal-title" id="asset-status-confirmation-title-{{ $asset->id }}">{{ __('Confirm protected status change') }}</h4>
                                                        </div>
                                                        <div class="modal-body">
                                                            <p>
                                                                {{ __('Change status from') }}
                                                                <strong data-status-guard-from></strong>
                                                                {{ __('to') }}
                                                                <strong data-status-guard-to></strong>?
                                                            </p>
                                                            <div class="alert alert-danger hidden" data-status-guard-error></div>
                                                            <div class="alert alert-success hidden" data-status-guard-clean>
                                                                {{ __('All required workflows and attached-component checks currently pass. Confirm to continue.') }}
                                                            </div>
                                                            <div class="alert alert-warning hidden" data-status-guard-issues>
                                                                <strong>{{ __('The following issues will be overridden:') }}</strong>
                                                                <div class="hidden" data-status-guard-workflow-section>
                                                                    <h5>{{ __('Workflow issues') }}</h5>
                                                                    <ul data-status-guard-workflow-issues></ul>
                                                                </div>
                                                                <div class="hidden" data-status-guard-component-section>
                                                                    <h5>{{ __('Attached component issues') }}</h5>
                                                                    <ul data-status-guard-component-issues></ul>
                                                                </div>
                                                            </div>
                                                            <div class="form-group hidden" data-status-guard-reason-group>
                                                                <label for="asset-status-override-reason-{{ $asset->id }}">{{ __('Override reason') }}</label>
                                                                <textarea id="asset-status-override-reason-{{ $asset->id }}"
                                                                          class="form-control"
                                                                          rows="3"
                                                                          maxlength="2000"></textarea>
                                                                <span class="help-block">{{ __('Required when continuing despite workflow or component issues. This is saved in the status audit event.') }}</span>
                                                            </div>
                                                            <div class="form-group hidden" data-status-guard-identifier-group>
                                                                <label for="asset-status-identifier-{{ $asset->id }}">{{ __('Scan QR or enter asset tag') }}</label>
                                                                <input id="asset-status-identifier-{{ $asset->id }}"
                                                                       class="form-control"
                                                                       type="text"
                                                                       autocomplete="off"
                                                                       placeholder="{{ $asset->asset_tag }}">
                                                                <span class="help-block">{{ __('This locked state can only be left after the exact asset tag has been verified.') }}</span>
                                                            </div>
                                                        </div>
                                                        <div class="modal-footer">
                                                            <button type="button" class="btn btn-default" data-dismiss="modal">{{ trans('button.cancel') }}</button>
                                                            <button type="button" class="btn btn-warning" data-status-guard-confirm>{{ __('Confirm status change') }}</button>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        @endif

                                        <div class="row asset-detail-edit-row" id="asset-status-row">
                                            <div class="col-md-3">
                                                <strong>{{ trans('general.status') }}</strong>
                                            </div>
                                            <div class="col-md-9">
                                                <div class="asset-detail-content">
                                                    <div class="asset-detail-current-value">
                                                    @if (($asset->assetstatus) && ($asset->assetstatus->deployable=='1'))
                                                        <x-icon type="circle-solid" class="text-green" />
                                                    @elseif (($asset->assetstatus) && ($asset->assetstatus->pending=='1'))
                                                        <x-icon type="circle-solid" class="text-orange" />
                                                    @else
                                                        <x-icon type="x" class="text-red" />
                                                    @endif
                                                    <a href="{{ route('statuslabels.show', $asset->assetstatus->id) }}">
                                                        {{ $asset->assetstatus->name }}</a>
                                                    <label class="label label-default">{{ $statusType }}</label>
                                                    <button type="button"
                                                            class="btn btn-default btn-xs hidden-print"
                                                            data-status-history-open
                                                            aria-controls="asset-status-history-drawer"
                                                            aria-expanded="false">
                                                        <i class="fas fa-history" aria-hidden="true"></i>
                                                        {{ trans('general.status_history') }}
                                                    </button>
                                                    </div>

                                                    @if ($canUseDetailStatusForm)
                                                        <div class="asset-detail-control">
                                                            <select
                                                                name="status_id"
                                                                id="status_select_detail_{{ $asset->id }}"
                                                                class="form-control"
                                                                aria-label="status_id"
                                                                form="{{ $detailStatusFormId }}"
                                                                data-current-status-id="{{ $asset->status_id }}"
                                                                data-status-preview-url="{{ route('hardware.status.preview', $asset) }}"
                                                            >
                                                                @foreach($__status_options as $key => $value)
                                                                    @php
                                                                        $optionStatus = $statusLabelsById->get((int) $key);
                                                                    @endphp
                                                                    <option value="{{ $key }}"
                                                                            data-protected-transition="{{ (\App\Models\Asset::statusRequiresTestAck($optionStatus) || ($currentStatusIsLocked && (string) $asset->status_id !== (string) $key)) ? '1' : '0' }}"
                                                                            data-requires-note="{{ (bool) $optionStatus?->requires_note ? '1' : '0' }}"
                                                                            {{ (string) $selectedStatus === (string) $key ? 'selected' : '' }}>
                                                                        {{ $value }}
                                                                    </option>
                                                                @endforeach
                                                            </select>
                                                            {!! $errors->first('status_id', '<span class="alert-msg" aria-hidden="true"><i class="fas fa-times" aria-hidden="true"></i> :message</span>') !!}
                                                            <div id="status_change_note_detail_group_{{ $asset->id }}" style="display:none;">
                                                                <label for="status_change_note_detail_{{ $asset->id }}" style="margin-top:10px;">{{ trans('admin/statuslabels/table.status_change_note') }}</label>
                                                                <textarea
                                                                    class="form-control"
                                                                    name="status_change_note"
                                                                    id="status_change_note_detail_{{ $asset->id }}"
                                                                    rows="2"
                                                                    maxlength="65535"
                                                                    form="{{ $detailStatusFormId }}"
                                                                    disabled
                                                                >{{ old('status_change_note') }}</textarea>
                                                                <p class="help-block">{{ trans('admin/statuslabels/table.status_change_note_help') }}</p>
                                                                {!! $errors->first('status_change_note', '<span class="alert-msg" aria-hidden="true"><i class="fas fa-times" aria-hidden="true"></i> :message</span>') !!}
                                                                <button type="button" class="btn btn-primary btn-sm" data-status-note-submit>
                                                                    {{ trans('general.save') }}
                                                                </button>
                                                            </div>
                                                        </div>
                                                    @endif
                                                </div>
                                            </div>
                                        </div>

                                        <div class="row asset-detail-edit-row" id="asset-quality-row">
                                            <div class="col-md-3">
                                                <strong>{{ trans('general.quality_grade') }}</strong>
                                            </div>
                                            <div class="col-md-9">
                                                <div class="asset-detail-content">
                                                    <div class="asset-detail-current-value">
                                                    @if ($asset->quality_grade)
                                                        {{ $asset->qualityGradeLabel() }}
                                                    @else
                                                        <span class="text-muted">{{ trans('general.quality_grade_unset') }}</span>
                                                    @endif
                                                    </div>

                                                    @can('updateQualityGrade', $asset)
                                                        <div class="asset-detail-control">
                                                            <select
                                                                name="quality_grade"
                                                                id="quality_grade_detail_{{ $asset->id }}"
                                                                class="form-control"
                                                                aria-label="quality_grade"
                                                                form="{{ $detailStatusFormId }}"
                                                                onchange="document.getElementById('{{ $detailStatusFormId }}').submit()"
                                                            >
                                                                <option value="">{{ trans('general.quality_grade_unset') }}</option>
                                                                @foreach($qualityOptions as $value => $label)
                                                                    <option value="{{ $value }}" {{ (string) $selectedQualityGrade === (string) $value ? 'selected' : '' }}>
                                                                        {{ $label }}
                                                                    </option>
                                                                @endforeach
                                                            </select>
                                                            {!! $errors->first('quality_grade', '<span class="alert-msg" aria-hidden="true"><i class="fas fa-times" aria-hidden="true"></i> :message</span>') !!}
                                                        </div>
                                                    @endcan
                                                </div>
                                            </div>
                                        </div>
                                    @endif


                                    @if (!empty($testSummary))
                                        @php
                                            $testBadgeClass = 'label-default';
                                            $testBadgeText = trans('tests.latest_run_missing_short');

                                            if (!$testSummary['missing_run'] && $testSummary['failed']->isEmpty() && $testSummary['incomplete']->isEmpty()) {
                                                $testBadgeClass = 'label-success';
                                                $testBadgeText = trans('tests.latest_run_ok_short');
                                            } elseif (!$testSummary['missing_run']) {
                                                $testBadgeClass = 'label-warning';
                                                $testBadgeText = trans('tests.latest_run_attention_short');
                                            }
                                        @endphp
                                        <div class="row">
                                            <div class="col-md-3">
                                                <strong>{{ trans('tests.latest_run_status') }}</strong>
                                            </div>
                                            <div class="col-md-9">
                                                <span class="label {{ $testBadgeClass }}">{{ $testBadgeText }}</span>
                                                @if ($testSummary['run'])
                                                    <small class="text-muted">
                                                        {{ trans('tests.last_run_with_user', [
                                                            'date' => optional($testSummary['run']->finished_at ?? $testSummary['run']->created_at)->format('Y-m-d H:i'),
                                                            'user' => optional($testSummary['run']->user)->name ?? trans('general.unknown'),
                                                        ]) }}
                                                    </small>
                                                @endif
                                            </div>
                                        </div>
                                    @endif

                                    @include('hardware.partials.workflow-sale-readiness', [
                                        'workflowSaleProgression' => $workflowSaleProgression ?? collect(),
                                    ])

                                    @if ($asset->company)
                                        <div class="row">
                                            <div class="col-md-3">
                                                <strong>{{ trans('general.company') }}</strong>
                                            </div>
                                            <div class="col-md-9">
                                                <a href="{{ url('/companies/' . $asset->company->id) }}">{{ $asset->company->name }}</a>
                                            </div>
                                        </div>
                                    @endif

                                    @if ($asset->name)
                                        <div class="row">
                                            <div class="col-md-3">
                                                <strong>{{ trans('admin/hardware/form.name') }}</strong>
                                            </div>
                                            <div class="col-md-9">
                                                {{ $asset->name }}
                                            </div>
                                        </div>
                                    @endif

                                    @if(isset($resolvedAttributes) && $resolvedAttributes->isNotEmpty())
                                        <div class="row">
                                            <div class="col-md-3">
                                                <strong>{{ __('Specification') }}</strong>
                                            </div>
                                            <div class="col-md-9"></div>
                                        </div>
                                        @foreach($resolvedAttributes as $attribute)
                                            @php
                                                $displayValue = $attribute->formattedValue();
                                                $modelDisplay = $attribute->formattedModelValue();
                                                $manualModelDisplay = $attribute->formattedManualModelValue();
                                                $modelSourceLabel = $attribute->modelSourceLabel();
                                                if ($modelSourceLabel === __('Calculated from components')) {
                                                    $modelSourceLabel = __('Component defaults');
                                                }
                                                $isOverride = $attribute->isOverride;
                                                $sourceLabel = $attribute->sourceLabel();
                                                $sourceSummary = $attribute->contributorSummary($attribute->source);
                                                $showSourceLabel = $attribute->source !== 'model';
                                                $showContributorSummary = in_array($attribute->source, ['installed_components', 'expected_components', 'calculated_components'], true);
                                                $calculatedBaselineTargetDisplay = $attribute->formattedCalculatedBaselineValue();
                                                $calculatedExpectedSubtotal = $attribute->formattedCalculatedExpectedSubtotal();
                                                $calculatedExtraSubtotal = $attribute->formattedCalculatedExtraSubtotal();
                                                $calculatedExpectedSummary = $attribute->calculatedExpectedContributorSummary();
                                                $calculatedExtraSummary = $attribute->calculatedExtraContributorSummary();
                                                $hierarchyOverlapSummary = $attribute->hierarchyOverlapSummary();
                                                $isCalculatedFromComponents = $attribute->isCalculatedFromComponents();
                                                $manualComponentConflictMessage = method_exists($attribute, 'manualModelComponentConflictMessage')
                                                    ? $attribute->manualModelComponentConflictMessage()
                                                    : null;
                                                $aggregationConflictMessage = method_exists($attribute, 'componentAggregationConflictMessage')
                                                    ? $attribute->componentAggregationConflictMessage()
                                                    : null;
                                                $calculatedExpectedSubtotalText = ($calculatedExpectedSubtotal !== null && $calculatedExpectedSubtotal !== '')
                                                    ? __('Default subtotal: :value', ['value' => $calculatedExpectedSubtotal])
                                                    : null;
                                                $calculatedExpectedSummaryText = ($calculatedExpectedSummary !== null && $calculatedExpectedSummary !== '')
                                                    ? __('Default parts: :value', ['value' => $calculatedExpectedSummary])
                                                    : null;
                                                $calculatedExtraSubtotalText = ($calculatedExtraSubtotal !== null && $calculatedExtraSubtotal !== '')
                                                    ? __('Extras/custom subtotal: :value', ['value' => $calculatedExtraSubtotal])
                                                    : null;
                                                $calculatedExtraSummaryText = ($calculatedExtraSummary !== null && $calculatedExtraSummary !== '')
                                                    ? __('Extras/custom on top: :value', ['value' => $calculatedExtraSummary])
                                                    : null;
                                                $hasCalculatedException = $isCalculatedFromComponents && (
                                                    $isOverride
                                                    || $calculatedExtraSubtotalText
                                                    || $calculatedExtraSummaryText
                                                    || $attribute->hasReducedExpectedBaseline()
                                                    || $aggregationConflictMessage
                                                    || $hierarchyOverlapSummary
                                                );
                                                $compactCalculatedSource = $isCalculatedFromComponents && ! $hasCalculatedException;
                                                $calculatedSourceTooltip = ($calculatedExpectedSummary !== null && $calculatedExpectedSummary !== '')
                                                    ? __('Parts: :value', ['value' => $calculatedExpectedSummary])
                                                    : __('Parts used for this value');
                                                $compactCalculatedAriaLabel = __('Parts used for this value');
                                            @endphp
                                            <div class="row spec-detail-row {{ $isOverride ? 'spec-detail-row--override' : '' }}">
                                                <div class="col-md-3">
                                                    <span class="spec-detail-label">{{ $attribute->definition->label }}</span>
                                                </div>
                                                <div class="col-md-9">
                                                    @if($displayValue !== null && $displayValue !== '')
                                                        {{ $displayValue }}
                                                    @else
                                                        {{ __('Not specified') }}
                                                    @endif
                                                    @if($compactCalculatedSource)
                                                        <span class="spec-source-indicator" data-tooltip="true" data-placement="top" title="{{ $calculatedSourceTooltip }}" aria-label="{{ $compactCalculatedAriaLabel }}">
                                                            <i class="fas fa-cubes" aria-hidden="true"></i>
                                                        </span>
                                                    @endif

                                                    @if((!$compactCalculatedSource && !$isCalculatedFromComponents && $showSourceLabel && $sourceLabel) || $isOverride)
                                                        <div class="spec-detail-meta">
                                                            @if(!$compactCalculatedSource && !$isCalculatedFromComponents && $showSourceLabel && $sourceLabel)
                                                                <span class="label label-default">{{ $sourceLabel }}</span>
                                                            @endif
                                                            @if($isOverride)
                                                                <span class="label label-info">{{ __('Override') }}</span>
                                                            @endif
                                                        </div>
                                                    @endif

                                                    @if($isCalculatedFromComponents && ! $compactCalculatedSource)
                                                        @if($calculatedExpectedSubtotalText)
                                                            <div class="spec-detail-meta text-muted">
                                                                {{ $calculatedExpectedSubtotalText }}
                                                            </div>
                                                        @endif

                                                        @if($calculatedExpectedSummaryText)
                                                            <div class="spec-detail-meta text-muted">
                                                                {{ $calculatedExpectedSummaryText }}
                                                            </div>
                                                        @endif

                                                        @if($calculatedExtraSubtotalText)
                                                            <div class="spec-detail-meta text-muted">
                                                                {{ $calculatedExtraSubtotalText }}
                                                            </div>
                                                        @endif

                                                        @if($calculatedExtraSummaryText)
                                                            <div class="spec-detail-meta text-muted">
                                                                {{ $calculatedExtraSummaryText }}
                                                            </div>
                                                        @endif
                                                    @elseif(!$isCalculatedFromComponents && $showContributorSummary && $sourceSummary)
                                                        <div class="spec-detail-meta text-muted">{{ __('Contributors: :value', ['value' => $sourceSummary]) }}</div>
                                                    @endif

                                                    @if($isOverride && $modelDisplay)
                                                        <div class="spec-detail-meta text-muted">
                                                            {{ __('Inherited (:source): :value', ['source' => $modelSourceLabel, 'value' => $modelDisplay]) }}
                                                        </div>
                                                    @elseif(
                                                        !$isOverride
                                                        && $attribute->source === 'calculated_components'
                                                        && $attribute->hasReducedExpectedBaseline()
                                                        && $calculatedBaselineTargetDisplay
                                                    )
                                                        <div class="spec-detail-meta text-muted">
                                                            {{ __('Default baseline target: :value', ['value' => $calculatedBaselineTargetDisplay]) }}
                                                        </div>
                                                    @elseif(!$isOverride && $attribute->source === 'installed_components' && $modelDisplay)
                                                        <div class="spec-detail-meta text-muted">
                                                            {{ __('Model baseline (:source): :value', ['source' => $modelSourceLabel, 'value' => $modelDisplay]) }}
                                                        </div>
                                                    @endif

                                                    @if($manualComponentConflictMessage)
                                                        <div class="spec-detail-meta text-warning" data-testid="asset-spec-manual-component-conflict">
                                                            {{ $manualComponentConflictMessage }}
                                                        </div>
                                                    @endif

                                                    @if($attribute->hasReducedExpectedBaseline())
                                                        <div class="spec-detail-meta text-warning">
                                                            {{ __('Current value is below the default baseline because default parts were removed.') }}
                                                        </div>
                                                    @endif

                                                    @if($aggregationConflictMessage)
                                                        <div class="spec-detail-meta text-warning" data-testid="asset-spec-aggregation-conflict">
                                                            {{ $aggregationConflictMessage }}
                                                        </div>
                                                    @endif

                                                    @if($hierarchyOverlapSummary)
                                                        <div class="spec-detail-meta text-warning">
                                                            {{ __('Parent/child overlap: :value', ['value' => $hierarchyOverlapSummary]) }}
                                                        </div>
                                                    @endif
                                                </div>
                                            </div>
                                        @endforeach
                                    @endif

                                    @if ((isset($audit_log)) && ($audit_log->created_at))
                                        <div class="row">
                                            <div class="col-md-3">
                                                <strong>
                                                    {{ trans('general.last_audit') }}
                                                </strong>
                                            </div>
                                            <div class="col-md-9">
                                                {!! $asset->checkInvalidNextAuditDate() ? '<i class="fas fa-exclamation-triangle text-orange" aria-hidden="true"></i>' : '' !!}
                                                {{ Helper::getFormattedDateObject($audit_log->created_at, 'datetime', false) }}
                                                @if ($audit_log->user)
                                                    (by <a href="{{ route('users.show', $audit_log->user->id) }}">{{ $audit_log->user->present()->fullname() }}</a>)
                                                @endif

                                            </div>
                                        </div>
                                    @endif

                                    @if ($asset->next_audit_date)
                                        <div class="row">
                                            <div class="col-md-3">
                                                <strong>
                                                    {{ trans('general.next_audit_date') }}
                                                </strong>
                                            </div>
                                            <div class="col-md-9">
                                                {!! $asset->checkInvalidNextAuditDate() ? '<i class="fas fa-exclamation-triangle text-orange" aria-hidden="true"></i>' : '' !!}
                                                {{ Helper::getFormattedDateObject($asset->next_audit_date, 'date', false) }}
                                            </div>
                                        </div>
                                    @endif


                                    <div class="row">
                                        <div class="col-md-3">
                                            <strong>
                                                {{ trans('general.category') }}
                                            </strong>
                                        </div>
                                        <div class="col-md-9">
                                            @if (($asset->model) && ($asset->model->category))

                                                @can('view', \App\Models\Category::class)

                                                    <a href="{{ route('categories.show', $asset->model->category->id) }}">
                                                        {{ $asset->model->category->name }}
                                                    </a>
                                                @else
                                                    {{ $asset->model->category->name }}
                                                @endcan
                                            @else
                                                Invalid category
                                            @endif
                                        </div>
                                    </div>

                                    <!-- byod -->
                                    <div class="row byod">
                                        <div class="col-md-3">
                                            <strong>{{ trans('general.byod') }}</strong>
                                        </div>
                                        <div class="col-md-9">
                                            {!! ($asset->byod=='1') ? '<i class="fas fa-check text-success" aria-hidden="true"></i> '.trans('general.yes') : '<i class="fas fa-times text-danger" aria-hidden="true"></i> '.trans('general.no')  !!}
                                        </div>
                                    </div>

                                    @can('update', $asset)
                                        @if (!optional($asset->assetstatus)->name || strtolower($asset->assetstatus->name) !== 'sold')
                                        <div class="row">
                                            <div class="col-md-3">
                                                <strong>{{ trans('admin/hardware/general.available_for_sale') }}</strong>
                                            </div>
                                            <div class="col-md-9">
                                                <form method="POST" action="{{ route('hardware.toggle-sale', $asset) }}" class="form-inline" style="display:flex; align-items:center; gap:8px;">
                                                    @csrf
                                                    @method('PATCH')
                                                    @if (session('requires_ack_component_issues'))
                                                        <input type="hidden" name="ack_component_issues" value="1">
                                                    @endif
                                                    <input type="hidden" name="is_sellable" value="0">
                                                    <label class="checkbox-inline" style="margin:0;">
                                                        <input type="checkbox" name="is_sellable" value="1" aria-label="{{ trans('admin/hardware/general.available_for_sale') }}" onchange="this.form.submit();" {{ $asset->is_sellable ? 'checked' : '' }}>
                                                    </label>
                                                    <span class="help-block" style="margin:0;">{{ trans('admin/hardware/general.available_for_sale_help') }}</span>
                                                </form>
                                            </div>
                                        </div>
                                        @endif

                                        <div class="row">
                                            <div class="col-md-3">
                                                <strong>{{ trans('admin/hardware/general.internal_use_only') }}</strong>
                                            </div>
                                            <div class="col-md-9">
                                                <form method="POST" action="{{ route('hardware.toggle-internal', $asset) }}" class="form-inline" style="display:flex; align-items:center; gap:8px;">
                                                    @csrf
                                                    @method('PATCH')
                                                    <input type="hidden" name="byod" value="0">
                                                    <label class="checkbox-inline" style="margin:0;">
                                                        <input type="checkbox" name="byod" value="1" aria-label="{{ trans('admin/hardware/general.internal_use_only') }}" onchange="this.form.submit();" {{ $asset->byod ? 'checked' : '' }}>
                                                    </label>
                                                    <span class="help-block" style="margin:0;">{{ trans('admin/hardware/general.internal_use_only_help') }}</span>
                                                </form>
                                            </div>
                                        </div>
                                    @endcan

                                    @if (($asset->model) && ($asset->model->fieldset))
                                        @foreach($asset->model->fieldset->fields as $field)
                                            <div class="row">
                                                <div class="col-md-3">
                                                    <strong>
                                                        {{ $field->name }}
                                                    </strong>
                                                </div>
                                                <div class="col-md-9{{ (($field->format=='URL') && ($asset->{$field->db_column_name()}!='')) ? ' ellipsis': '' }}">
                                                    @if (!empty($asset->{$field->db_column_name()}))
                                                        {{-- Hidden span used as copy target --}}
                                                        {{-- It's tempting to break out the HTML into separate lines for this, but it results in extra spaces being added onto the end of the coipied value --}}
                                                        <span class="js-copy-{{ $field->id }} hidden-print" style="font-size: 0px;">{{ ($field->isFieldDecryptable($asset->{$field->db_column_name()}) ? Helper::gracefulDecrypt($field, $asset->{$field->db_column_name()}) : $asset->{$field->db_column_name()}) }}</span>

                                                        {{-- Clipboard icon --}}
                                                        <i class="fa-regular fa-clipboard js-copy-link hidden-print"
                                                           data-clipboard-target=".js-copy-{{ $field->id }}"
                                                           aria-hidden="true"
                                                           data-tooltip="true"
                                                           data-placement="top"
                                                           title="{{ trans('general.copy_to_clipboard') }}">
                                                            <span class="sr-only">{{ trans('general.copy_to_clipboard') }}</span>
                                                        </i>
                                                    @endif
                                                    @if (($field->field_encrypted=='1') && ($asset->{$field->db_column_name()}!=''))

                                                        <i class="fas fa-lock" data-tooltip="true" data-placement="top" title="{{ trans('admin/custom_fields/general.value_encrypted') }}" onclick="showHideEncValue(this)" id="text-{{ $field->id }}"></i>
                                                    @endif

                                                    @if ($field->isFieldDecryptable($asset->{$field->db_column_name()} ))
                                                        @can('assets.view.encrypted_custom_fields')
                                                            @php
                                                                $fieldSize = strlen(Helper::gracefulDecrypt($field, $asset->{$field->db_column_name()}))
                                                            @endphp
                                                            @if ($fieldSize > 0)
                                                                <span id="text-{{ $field->id }}-to-hide">{{ str_repeat('*', $fieldSize) }}</span>
                                                                    @if (($field->format=='URL') && ($asset->{$field->db_column_name()}!=''))
                                                                        <span class="js-copy-{{ $field->id }} hidden-print"
                                                                              id="text-{{ $field->id }}-to-show"
                                                                              style="font-size: 0px;">
                                                                            <a href="{{ Helper::gracefulDecrypt($field, $asset->{$field->db_column_name()}) }}"
                                                                                    target="_new">{{ Helper::gracefulDecrypt($field, $asset->{$field->db_column_name()}) }}</a>
                                                                        </span>
                                                                    @elseif (($field->format=='DATE') && ($asset->{$field->db_column_name()}!=''))
                                                                        <span class="js-copy-{{ $field->id }} hidden-print"
                                                                              id="text-{{ $field->id }}-to-show"
                                                                              style="font-size: 0px;">{{ \App\Helpers\Helper::gracefulDecrypt($field, \App\Helpers\Helper::getFormattedDateObject($asset->{$field->db_column_name()}, 'date', false)) }}</span>
                                                                    @else
                                                                        <span class="js-copy-{{ $field->id }} hidden-print"
                                                                              id="text-{{ $field->id }}-to-show"
                                                                              style="font-size: 0px;">{{ Helper::gracefulDecrypt($field, $asset->{$field->db_column_name()}) }}</span>
                                                                    @endif
                                                            @endif
                                                        @else
                                                            {{ strtoupper(trans('admin/custom_fields/general.encrypted')) }}
                                                        @endcan

                                                    @else
                                                        @if (($field->format=='BOOLEAN') && ($asset->{$field->db_column_name()}!=''))
                                                            {!! ($asset->{$field->db_column_name()} == 1) ? "<span class='fas fa-check-circle' style='color:green' />" : "<span class='fas fa-times-circle' style='color:red' />" !!}
                                                        @elseif (($field->format=='URL') && ($asset->{$field->db_column_name()}!=''))
                                                            <a href="{{ $asset->{$field->db_column_name()} }}" target="_new">{{ $asset->{$field->db_column_name()} }}</a>
                                                        @elseif (($field->format=='DATE') && ($asset->{$field->db_column_name()}!=''))
                                                            {{ \App\Helpers\Helper::getFormattedDateObject($asset->{$field->db_column_name()}, 'date', false) }}
                                                        @else
                                                            {!! nl2br(e($asset->{$field->db_column_name()})) !!}
                                                        @endif

                                                    @endif

                                                    @if ($asset->{$field->db_column_name()}=='')
                                                        &nbsp;
                                                    @endif
                                                </div>
                                            </div>
                                        @endforeach
                                    @endif


                                    @if ($asset->purchase_date)
                                        <div class="row">
                                            <div class="col-md-3">
                                                <strong>
                                                    {{ trans('admin/hardware/form.date') }}
                                                </strong>
                                            </div>
                                            <div class="col-md-9">
                                                {{ Helper::getFormattedDateObject($asset->purchase_date, 'date', false) }}
                                                -
                                                {{ Carbon::parse($asset->purchase_date)->diff(Carbon::now())->format('%y years, %m months and %d days')}}

                                            </div>
                                        </div>
                                    @endif

                                    @if ($asset->purchase_cost)
                                        <div class="row">
                                            <div class="col-md-3">
                                                <strong>
                                                    {{ trans('admin/hardware/form.cost') }}
                                                </strong>
                                            </div>
                                            <div class="col-md-9">
                                                @if (($asset->id) && ($asset->location))
                                                    {{ $asset->location->currency }}
                                                @elseif (($asset->id) && ($asset->location))
                                                    {{ $asset->location->currency }}
                                                @else
                                                    {{ $snipeSettings->default_currency }}
                                                @endif
                                                {{ Helper::formatCurrencyOutput($asset->purchase_cost)}}

                                            </div>
                                        </div>
                                    @endif
                                    @if(($asset->trackedComponents->count() > 0) && ($asset->purchase_cost))
                                        <div class="row">
                                            <div class="col-md-3">
                                                <strong>
                                                    {{ trans('admin/hardware/table.components_cost') }}
                                                </strong>
                                            </div>
                                            <div class="col-md-9">
                                                @if (($asset->id) && ($asset->location))
                                                    {{ $asset->location->currency }}
                                                @elseif (($asset->id) && ($asset->location))
                                                    {{ $asset->location->currency }}
                                                @else
                                                    {{ $snipeSettings->default_currency }}
                                                @endif
                                                {{ Helper::formatCurrencyOutput($asset->trackedComponents->sum('purchase_cost')) }}
                                            </div>
                                        </div>
                                    @endif
                                    @if (($asset->model) && ($asset->depreciation) && ($asset->purchase_date))
                                        <div class="row">
                                            <div class="col-md-3">
                                                <strong>
                                                    {{ trans('admin/hardware/table.current_value') }}
                                                </strong>
                                            </div>
                                            <div class="col-md-9">
                                                @if (($asset->id) && ($asset->location))
                                                    {{ $asset->location->currency }}
                                                @elseif (($asset->id) && ($asset->location))
                                                    {{ $asset->location->currency }}
                                                @else
                                                    {{ $snipeSettings->default_currency }}
                                                @endif
                                                {{ Helper::formatCurrencyOutput($asset->getDepreciatedValue() )}}


                                            </div>
                                        </div>
                                    @endif
                                    @if ($asset->order_number)
                                        <div class="row">
                                            <div class="col-md-3">
                                                <strong>
                                                    {{ trans('general.order_number') }}
                                                </strong>
                                            </div>
                                            <div class="col-md-9">
                                                <a href="{{ route('hardware.index', ['order_number' => $asset->order_number]) }}">{{ $asset->order_number }}</a>
                                            </div>
                                        </div>
                                    @endif

                                    @if ($asset->supplier)
                                        <div class="row">
                                            <div class="col-md-3">
                                                <strong>
                                                    {{ trans('general.supplier') }}
                                                </strong>
                                            </div>
                                            <div class="col-md-9">
                                                @can ('superuser')
                                                    <a href="{{ route('suppliers.show', $asset->supplier_id) }}">
                                                        {{ $asset->supplier->name }}
                                                    </a>
                                                @else
                                                    {{ $asset->supplier->name }}
                                                @endcan
                                            </div>
                                        </div>
                                    @endif


                                    @if ($asset->warranty_months)
                                        <div class="row">
                                            <div class="col-md-3">
                                                <strong>
                                                    {{ trans('admin/hardware/form.warranty') }}
                                                </strong>
                                            </div>
                                            <div class="col-md-9">
                                                {{ trans_choice('general.months_plural', $asset->warranty_months) }}
                                                @if (($asset->model) && ($asset->model->manufacturer) && ($asset->model->manufacturer->warranty_lookup_url!=''))
                                                    <a href="{{ $asset->present()->dynamicUrl($asset->model->manufacturer->warranty_lookup_url) }}" target="_blank">
                                                        <x-icon type="external-link" />
                                                        <span class="sr-only">{{ trans('admin/hardware/general.mfg_warranty_lookup', ['manufacturer' => $asset->model->manufacturer->name]) }}</span></i>
                                                    </a>
                                                @endif
                                            </div>
                                        </div>

                                        <div class="row">
                                            <div class="col-md-3">
                                                <strong>
                                                    {{ trans('admin/hardware/form.warranty_expires') }}
                                                    @if ($asset->purchase_date)
                                                        {!! $asset->present()->warranty_expires() < date("Y-m-d") ? '<i class="fas fa-exclamation-triangle text-orange" aria-hidden="true"></i>' : '' !!}
                                                    @endif

                                                </strong>
                                            </div>
                                            <div class="col-md-9">
                                                @if ($asset->purchase_date)
                                                    {{ Helper::getFormattedDateObject($asset->present()->warranty_expires(), 'date', false) }}
                                                    -
                                                    {{ Carbon::parse($asset->present()->warranty_expires())->diffForHumans(['parts' => 2]) }}
                                                @else
                                                    {{ trans('general.na_no_purchase_date') }}
                                                @endif
                                            </div>
                                        </div>

                                    @endif

                                    @if (($asset->model) && ($asset->depreciation))
                                        <div class="row">
                                            <div class="col-md-3">
                                                <strong>
                                                    {{ trans('general.depreciation') }}
                                                </strong>
                                            </div>
                                            <div class="col-md-9">
                                                {{ $asset->depreciation->name }}
                                                ({{ trans_choice('general.months_plural', $asset->depreciation->months) }})
                                            </div>
                                        </div>
                                        <div class="row">
                                            <div class="col-md-3">
                                                <strong>
                                                    {{ trans('admin/hardware/form.fully_depreciated') }}
                                                </strong>
                                            </div>
                                            <div class="col-md-9">
                                                @if ($asset->purchase_date)
                                                    {{ Helper::getFormattedDateObject($asset->depreciated_date()->format('Y-m-d'), 'date', false) }}
                                                    -
                                                    {{ Carbon::parse($asset->depreciated_date())->diffForHumans(['parts' => 2]) }}
                                                @else
                                                    {{ trans('general.na_no_purchase_date') }}
                                                @endif

                                            </div>
                                        </div>
                                    @endif

                                    @if (($asset->asset_eol_date) && ($asset->purchase_date))
                                        <div class="row">
                                            <div class="col-md-3">
                                                <strong>
                                                    {{ trans('admin/hardware/form.eol_rate') }}
                                                </strong>
                                            </div>
                                            <div class="col-md-9">
                                                {{ (int) Carbon::parse($asset->asset_eol_date)->diffInMonths($asset->purchase_date, true) }}
                                                {{ trans('admin/hardware/form.months') }}

                                            </div>
                                        </div>
                                    @endif
                                    @if ($asset->asset_eol_date)
                                        <div class="row">
                                            <div class="col-md-3">
                                                <strong>
                                                    {{ trans('admin/hardware/form.eol_date') }}
                                                    @if ($asset->purchase_date)
                                                        {!! $asset->asset_eol_date < date("Y-m-d") ? '<i class="fas fa-exclamation-triangle text-orange" aria-hidden="true"></i>' : '' !!}
                                                    @endif
                                                </strong>
                                            </div>
                                            <div class="col-md-9">
                                                @if ($asset->asset_eol_date)
                                                    {{ Helper::getFormattedDateObject($asset->asset_eol_date, 'date', false) }}
                                                    -
                                                    {{ Carbon::parse($asset->asset_eol_date)->diffForHumans(['parts' => 2]) }}
                                                @else
                                                    {{ trans('general.na_no_purchase_date') }}
                                                @endif
                                                @if ($asset->eol_explicit =='1')
                                                        <span data-tooltip="true"
                                                                data-placement="top"
                                                                data-title="Explicit EOL"
                                                                title="Explicit EOL">
                                                                <x-icon type="warning" class="text-orange" />
                                                        </span>
                                                @endif
                                            </div>
                                        </div>
                                    @endif


                                    <div class="row">
                                        <div class="col-md-3">
                                            <strong>
                                                {{ trans('admin/hardware/form.notes') }}
                                            </strong>
                                        </div>
                                        <div class="col-md-9">
                                            {!! nl2br(Helper::parseEscapedMarkedownInline($asset->notes)) !!}
                                        </div>
                                    </div>

                                    @if ($asset->location)
                                        <div class="row">
                                            <div class="col-md-3">
                                                <strong>
                                                    {{ trans('general.location') }}
                                                </strong>
                                            </div>
                                            <div class="col-md-9">
                                                @can('superuser')
                                                    <a href="{{ route('locations.show', ['location' => $asset->location->id]) }}">
                                                        {{ $asset->location->present()->fullName() }}
                                                    </a>
                                                @else
                                                    {{ $asset->location->present()->fullName() }}
                                                @endcan
                                                @if ($asset->location_note)
                                                    ({{ trans('general.see_note') }})
                                                @endif
                                            </div>
                                        </div>
                                    @endif

                                    @if ($asset->location_note)
                                        <div class="row">
                                            <div class="col-md-3">
                                                <strong>
                                                    {{ trans('admin/hardware/form.location_note') }}
                                                </strong>
                                            </div>
                                            <div class="col-md-9">
                                                <em>{{ $asset->location_note }}</em>
                                            </div>
                                        </div>
                                    @endif

                                    @if ($asset->defaultLoc)
                                        <div class="row">
                                            <div class="col-md-3">
                                                <strong>
                                                    {{ trans('admin/hardware/form.default_location') }}
                                                </strong>
                                            </div>
                                            <div class="col-md-9">
                                                @can('superuser')
                                                    <a href="{{ route('locations.show', ['location' => $asset->defaultLoc->id]) }}">
                                                        {{ $asset->defaultLoc->present()->fullName() }}
                                                    </a>
                                                @else
                                                    {{ $asset->defaultLoc->present()->fullName() }}
                                                @endcan
                                            </div>
                                        </div>
                                    @endif

                                    @if ($asset->created_at!='')
                                        <div class="row">
                                            <div class="col-md-3">
                                                <strong>
                                                    {{ trans('general.created_at') }}
                                                </strong>
                                            </div>
                                            <div class="col-md-9">
                                                {{ Helper::getFormattedDateObject($asset->created_at, 'datetime', false) }}
                                            </div>
                                        </div>
                                    @endif

                                    @if ($asset->updated_at!='')
                                        <div class="row">
                                            <div class="col-md-3">
                                                <strong>
                                                    {{ trans('general.updated_at') }}
                                                </strong>
                                            </div>
                                            <div class="col-md-9">
                                                {{ Helper::getFormattedDateObject($asset->updated_at, 'datetime', false) }}
                                            </div>
                                        </div>
                                    @endif

                                    @if ($asset->expected_checkin!='')
                                        <div class="row">
                                            <div class="col-md-3">
                                                <strong>
                                                    {{ trans('general.expected_checkin') }}
                                                </strong>
                                            </div>
                                            <div class="col-md-9">
                                                {{ Helper::getFormattedDateObject($asset->expected_checkin, 'date', false) }}
                                            </div>
                                        </div>
                                    @endif

                                    @if ($asset->last_checkin!='')
                                        <div class="row">
                                            <div class="col-md-3">
                                                <strong>
                                                    {{ trans('admin/hardware/table.last_checkin_date') }}
                                                </strong>
                                            </div>
                                            <div class="col-md-9">
                                                {{ Helper::getFormattedDateObject($asset->last_checkin, 'datetime', false) }}
                                            </div>
                                        </div>
                                    @endif



                                    <div class="row">
                                        <div class="col-md-3">
                                            <strong>
                                                {{ trans('general.checkouts_count') }}
                                            </strong>
                                        </div>
                                        <div class="col-md-9">
                                            {{ ($asset->checkouts) ? (int) $asset->checkouts->count() : '0' }}
                                        </div>
                                    </div>


                                    <div class="row">
                                        <div class="col-md-3">
                                            <strong>
                                                {{ trans('general.checkins_count') }}
                                            </strong>
                                        </div>
                                        <div class="col-md-9">
                                            {{ ($asset->checkins) ? (int) $asset->checkins->count() : '0' }}
                                        </div>
                                    </div>


                                    <div class="row">
                                        <div class="col-md-3">
                                            <strong>
                                                {{ trans('general.user_requests_count') }}
                                            </strong>
                                        </div>
                                        <div class="col-md-9">
                                            {{ ($asset->userRequests) ? (int) $asset->userRequests->count() : '0' }}
                                        </div>
                                    </div>

                                </div> <!--/end striped container-->
                            </div> <!-- end col-md-9 -->
                        </div><!-- end info-stack-container -->
                        </div> <!--/.row-->
                    </div><!-- /.tab-pane -->

                    @can('view', \App\Models\License::class)
                    <div class="tab-pane fade" id="software">
                        <div class="row{{($asset->licenses->count() > 0 ) ? '' : ' hidden-print'}}">
                            <div class="col-md-12">
                                <!-- Licenses assets table -->
                                    <table class="table">
                                        <thead>
                                        <tr>
                                            <th>{{ trans('general.name') }}</th>
                                            <th><span class="line"></span>{{ trans('admin/licenses/form.license_key') }}</th>
                                            <th><span class="line"></span>{{ trans('admin/licenses/form.expiration') }}</th>
                                            <th><span class="line"></span>{{ trans('table.actions') }}</th>
                                        </tr>
                                        </thead>
                                        <tbody>
                                        @foreach ($asset->licenseseats as $seat)
                                            @if ($seat->license)
                                                <tr>
                                                    <td><a href="{{ route('licenses.show', $seat->license->id) }}">{{ $seat->license->name }}</a></td>
                                                    <td>
                                                        @can('viewKeys', $seat->license)
                                                            <code class="single-line"><span class="js-copy-link" data-clipboard-target=".js-copy-key-{{ $seat->id }}" aria-hidden="true" data-tooltip="true" data-placement="top" title="{{ trans('general.copy_to_clipboard') }}"><span class="js-copy-key-{{ $seat->id }}">{{ $seat->license->serial }}</span></span></code>
                                                        @else
                                                            ------------
                                                        @endcan
                                                    </td>
                                                    <td>
                                                        {{ Helper::getFormattedDateObject($seat->license->expiration_date, 'date', false) }}
                                                    </td>
                                                    <td>
                                                        @can('checkin', $seat->license)
                                                            <a href="{{ route('licenses.checkin', $seat->id) }}" class="btn btn-sm bg-purple hidden-print" data-tooltip="true">{{ trans('general.checkin') }}</a>
                                                        @endcan
                                                    </td>
                                                </tr>
                                            @endif
                                        @endforeach
                                        </tbody>
                                    </table>
                            </div><!-- /col -->
                        </div> <!-- row -->
                    </div> <!-- /.tab-pane software -->
                    @endcan

                    @can('view', \App\Models\ComponentInstance::class)
                        @include('components.partials.asset-tab')
                    @endcan

                @can('view', \App\Models\Accessory::class)
                <div class="tab-pane" id="accessories_assigned">


                    <div class="table table-responsive">

                        <h2 class="box-title" style="float:left">
                            {{ trans('general.accessories_assigned') }}
                        </h2>

                        <table
                                data-columns="{{ \App\Presenters\AssetPresenter::assignedAccessoriesDataTableLayout() }}"
                                data-cookie-id-table="accessoriesAssignedListingTable"
                                data-id-table="accessoriesAssignedListingTable"
                                data-side-pagination="server"
                                data-sort-order="asc"
                                id="accessoriesAssignedListingTable"
                                class="table table-striped snipe-table"
                                data-url="{{ route('api.assets.assigned_accessories', ['asset' => $asset]) }}"
                                data-export-options='{
                              "fileName": "export-locations-{{ str_slug($asset->name) }}-accessories-{{ date('Y-m-d') }}",
                              "ignoreColumn": ["actions","image","change","checkbox","checkincheckout","icon"]
                              }'>
                        </table>

                    </div><!-- /.table-responsive -->
                </div><!-- /.tab-pane -->
                @endcan

                    <div class="tab-pane fade" id="tests">
                        @include('tests.partials.legacy-evidence', [
                            'legacyAttestations' => $asset->legacyWorkflowAttestations,
                            'testSummary' => $testSummary,
                        ])
                        <div class="hardware-tests-tab-actions" data-testid="hardware-tests-tab-actions">
                            @include('tests.partials.workflow-progression', ['workflowContext' => 'hardware-tests'])
                            <a href="{{ route('test-runs.index', $asset->id) }}" class="hardware-tests-tab-actions__link">
                                {{ trans('tests.view_all_workflows') }}
                            </a>
                        </div>
                        <div class="row">
                            <div class="col-md-12">
                                @php
                                    $reopenedResultIds = $workflowProgression->flatMap(fn (array $row) => $row['reopened_result_ids']);
                                @endphp
                                <div class="hardware-tests-run-list" data-testid="hardware-tests-run-list">
                                    @forelse ($asset->tests as $run)
                                        @php
                                            $timestamp = $run->finished_at ?: $run->created_at;
                                            $countedResults = $run->results->whereNotIn('id', $reopenedResultIds);
                                            $passes = $countedResults->where('status', 'pass')->count();
                                            $fails = $countedResults->where('status', 'fail')->count();
                                            $nvts = $countedResults->where('status', 'nvt')->count();
                                            $reopened = $run->results->count() - $countedResults->count();
                                            $detailId = 'hardware-test-run-' . $run->id;
                                        @endphp
                                        <div class="hardware-test-run-row" data-testid="hardware-test-run-row">
                                            <div class="hardware-test-run-row__header" data-hardware-test-run-header>
                                                <button type="button"
                                                        class="hardware-test-run-row__summary"
                                                        data-toggle="collapse"
                                                        data-target="#{{ $detailId }}"
                                                        data-hardware-test-run-toggle
                                                        data-testid="hardware-test-run-toggle"
                                                        aria-expanded="false"
                                                        aria-controls="{{ $detailId }}">
                                                    <span class="hardware-test-run-row__summary-main">
                                                        <span class="hardware-test-run-row__primary">{{ $run->display_name }} #{{ $run->id }} &middot; {{ optional($timestamp)->format('Y-m-d H:i') }} &middot; {{ optional($run->user)->name }}</span>
                                                        @if($run->guard_override_by)
                                                            <span class="label label-warning" title="{{ __('By :user at :time: :reason', [
                                                                'user' => optional($run->guardOverrideUser)->name ?? __('Unknown user'),
                                                                'time' => optional($run->guard_override_at)->format('Y-m-d H:i'),
                                                                'reason' => $run->guard_override_reason,
                                                            ]) }}">{{ __('Guard overridden') }}</span>
                                                        @endif
                                                    </span>
                                                    <span class="hardware-test-run-row__stats">
                                                        {{ $passes }} {{ trans('tests.pass') }} &middot;
                                                        {{ $fails }} {{ trans('tests.fail') }}
                                                        @if ($nvts)
                                                            &middot; {{ $nvts }} {{ trans('tests.nvt') }}
                                                        @endif
                                                        @if ($reopened)
                                                            &middot; {{ $reopened }} {{ mb_strtolower(trans('tests.check_again')) }}
                                                        @endif
                                                    </span>
                                                    <span class="hardware-test-run-row__chevron" aria-hidden="true">
                                                        <i class="fas fa-chevron-down"></i>
                                                    </span>
                                                </button>
                                                <div class="hardware-test-run-row__actions">
                                                    @can('update', $run)
                                                        <a href="{{ route('test-results.active', ['asset' => $asset->id, 'run' => $run->id]) }}" class="btn btn-default btn-sm">{{ trans('button.edit') }}</a>
                                                    @endcan
                                                    @can('delete', $run)
                                                        <form method="POST" action="{{ route('test-runs.destroy', [$asset->id, $run->id]) }}" style="display:inline">
                                                            @csrf
                                                            @method('DELETE')
                                                            <button class="btn btn-danger btn-sm" type="submit">{{ trans('button.delete') }}</button>
                                                        </form>
                                                    @endcan
                                                </div>
                                            </div>
                                            <div id="{{ $detailId }}" class="collapse hardware-test-run-row__details" data-testid="hardware-test-run-details">
                                                <div class="panel-body">
                                                    <ul class="list-unstyled mb-0">
                                                        @forelse ($run->results as $result)
                                                            @php
                                                                $definition = $result->attributeDefinition;
                                                                $label = $definition?->label ?? optional($result->type)->name;
                                                                $instructions = trim((string) (optional($result->type)->instructions ?: ($definition?->instructions ?? $definition?->help_text)));
                                                                $resultPhotos = $result->photos->map(function ($photo) {
                                                                    return ['url' => url($photo->path)];
                                                                });

                                                                if ($resultPhotos->isEmpty() && $result->photo_path) {
                                                                    $resultPhotos = collect([['url' => url($result->photo_path)]]);
                                                                }
                                                            @endphp
                                                            <li class="hardware-test-result-item">
                                                                <div class="hardware-test-result-meta">
                                                                    <div class="hardware-test-result-label">
                                                                        <span>{{ $label }}</span>
                                                                        @if ($instructions !== '')
                                                                            <x-icon type="info-circle" class="text-muted" data-tooltip="true" data-placement="top" title="{{ $instructions }}" />
                                                                        @endif
                                                                    </div>
                                                                    <div class="hardware-test-result-status">{{ $reopenedResultIds->contains($result->id) ? trans('tests.check_again') : trans('tests.' . $result->status) }}</div>
                                                                    @if ($result->note)
                                                                        <div class="hardware-test-result-note">{{ $result->note }}</div>
                                                                    @endif
                                                                </div>
                                                                @if ($resultPhotos->isNotEmpty())
                                                                    <div class="test-photo-strip mt-1">
                                                                        @foreach ($resultPhotos as $photo)
                                                                            <img src="{{ $photo['url'] }}"
                                                                                 alt="{{ trans('tests.photo_thumbnail_alt') }}"
                                                                                 data-action="open-photo"
                                                                                 data-photo-url="{{ $photo['url'] }}">
                                                                        @endforeach
                                                                    </div>
                                                                @endif
                                                            </li>
                                                        @empty
                                                            <li class="text-muted">{{ trans('tests.no_results_in_group') }}</li>
                                                        @endforelse
                                                    </ul>
                                                </div>
                                            </div>
                                        </div>
                                    @empty
                                        <div class="alert alert-info mb-0">{{ trans('tests.no_test_run_recorded') }}</div>
                                    @endforelse
                                </div>
                            </div>
                        </div>
                        @can('audits.view')
                            @php
                                $runAudits = $asset->tests->flatMap(function ($run) {
                                    return $run->audits->each(
                                        fn ($audit) => $audit->setRelation('auditable', $run)
                                    );
                                });
                                $resultAudits = $asset->tests->flatMap->results->flatMap(function ($result) {
                                    return $result->audits->each(
                                        fn ($audit) => $audit->setRelation('auditable', $result)
                                    );
                                });
                                $legacyAudits = $asset->legacyWorkflowAttestations->flatMap(function ($attestation) {
                                    return $attestation->audits->each(
                                        fn ($audit) => $audit->setRelation('auditable', $attestation)
                                    );
                                });
                                $audits = $runAudits
                                    ->merge($resultAudits)
                                    ->merge($legacyAudits)
                                    ->sortByDesc('created_at');
                            @endphp
                            @if($audits->isNotEmpty())
                                <button class="btn btn-default mb-2" type="button" data-toggle="collapse" data-target="#test-audit-trail">
                                    {{ trans('tests.view_audit_trail') }}
                                </button>
                                <div id="test-audit-trail" class="collapse">
                                    @include('tests.partials.audit-history', ['audits' => $audits])
                                </div>
                            @endif
                        @endcan
                    </div> <!-- /.tab-pane tests -->

                    <div class="tab-pane fade" id="images">
                        @php
                            $user = auth()->user();
                            $canManageImages = $user
                                && $user->can('update', $asset)
                                && $user->can('uploadImages', $asset);
                            $canDeleteImages = $user
                                && $user->can('update', $asset)
                                && $user->can('manageImages', $asset);
                        @endphp
                        <div class="row">
                            <div class="col-12">
                                <div class="alert alert-warning" role="note">
                                    <i class="fas fa-globe" aria-hidden="true"></i>
                                    {{ trans('general.public_gallery_notice') }}
                                </div>
                            </div>

                            @forelse ($asset->images as $image)
                                @php
                                    $imageUrl = Storage::disk('public')->url($image->file_path);
                                @endphp
                                <div class="col-6 col-md-3 mb-3 text-center">
                                    <a href="{{ $imageUrl }}" target="_blank">
                                        <img src="{{ $imageUrl }}" class="img-fluid img-thumbnail" alt="{{ $image->caption }}">
                                    </a>
                                    <div class="mt-1">

                                        @if ($canManageImages)
                                            <form method="POST" action="{{ route('asset-images.update', [$asset, $image]) }}" class="form-inline justify-content-center">
                                                @csrf
                                                @method('PUT')
                                                <input type="text" name="caption" value="{{ $image->caption }}" class="form-control form-control-sm">
                                                <button type="submit" class="btn btn-xs btn-primary ml-1">{{ trans('general.save') }}</button>
                                            </form>
                                        @else
                                            {{ $image->caption }}
                                        @endif

                                        @if ($canDeleteImages)
                                            <form method="POST" action="{{ route('asset-images.destroy', [$asset, $image]) }}" class="mt-1 asset-image-delete-form" onsubmit="return confirm('{{ trans('general.delete_confirm', ['item' => trans('general.image')]) }}');">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="btn btn-xs btn-danger">{{ trans('button.delete') }}</button>
                                            </form>
                                        @endif

                                    </div>
                                </div>
                            @empty
                                <div class="col-12 text-center text-muted">{{ trans('general.no_asset_images') }}</div>
                            @endforelse
                        </div>

                        @if ($canManageImages)
                            @if ($asset->images->count() < 30)
                                <form id="image-upload-form" method="POST" action="{{ route('asset-images.store', $asset) }}" enctype="multipart/form-data">
                                    @csrf
                                    <div id="image-dropzone" class="well text-center" style="cursor:pointer">
                                        {{ trans('general.drag_n_drop_help') }}
                                    </div>
                                    <input type="file" id="image-input" name="image[]" class="d-none" multiple accept="image/jpeg,image/png,image/gif">
                                    <div id="image-preview" class="row mt-3"></div>
                                    <button type="submit" id="image-upload-btn" class="btn btn-primary mt-2" disabled>{{ trans('general.image_upload') }}</button>
                                </form>
                            @else
                                <div class="alert alert-info mt-3">{{ trans('general.too_many_asset_images') }}</div>
                            @endif
                        @endif

                    </div>

                <div class="tab-pane fade" id="history">
                        <div class="row">
                            <div class="col-md-12">
                                @if ($statusEvents->isNotEmpty())
                                    <div class="panel panel-default">
                                        <div class="panel-heading">
                                            {{ trans('general.status_history') }}
                                        </div>
                                        <div class="panel-body">
                                            <table class="table table-striped">
                                                <thead>
                                                    <tr>
                                                        <th>{{ trans('general.date') }}</th>
                                                        <th>{{ trans('general.from') }}</th>
                                                        <th>{{ trans('general.to') }}</th>
                                                        <th>{{ trans('general.performed_by') }}</th>
                                                        <th>{{ trans('general.notes') }}</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    @foreach ($statusEvents as $event)
                                                        <tr>
                                                            <td>{{ Helper::getFormattedDateObject($event->created_at, 'datetime', false) }}</td>
                                                            <td>{{ optional($event->fromStatus)->name ?? trans('general.none') }}</td>
                                                            <td>{{ optional($event->toStatus)->name ?? trans('general.none') }}</td>
                                                            <td>
                                                                @if ($event->user)
                                                                    <a href="{{ route('users.show', $event->user->id) }}">{{ $event->user->present()->fullName() }}</a>
                                                                @else
                                                                    {{ trans('general.system') }}
                                                                @endif
                                                            </td>
                                                            <td>
                                                                @if($event->guard_override_reason)
                                                                    <span class="label label-warning">{{ __('Readiness overridden') }}</span>
                                                                    {{ $event->guard_override_reason }}
                                                                    @if($event->note)
                                                                        <br>{{ $event->note }}
                                                                    @endif
                                                                @else
                                                                    {{ $event->note }}
                                                                @endif
                                                            </td>
                                                        </tr>
                                                    @endforeach
                                                </tbody>
                                            </table>
                                        </div>
                                    </div>
                                @endif
                            </div>

                            <div class="col-md-12">
                                <div
                                        class="alert alert-info hidden"
                                        id="assetHistoryStatus"
                                        role="status"
                                        aria-live="polite"
                                        aria-hidden="true"
                                        data-history-status>
                                    <span data-history-loading>
                                        <x-icon type="spinner" />
                                        {{ trans('general.loading') }}
                                    </span>
                                    <span class="hidden" data-history-error>
                                        {{ trans('general.history_load_failed') }}
                                        <button type="button" class="btn btn-default btn-sm" data-history-retry>
                                            <i class="fas fa-sync-alt" aria-hidden="true"></i>
                                            {{ trans('general.retry') }}
                                        </button>
                                    </span>
                                </div>
                                <table
                                        data-columns="{{ \App\Presenters\HistoryPresenter::dataTableLayout() }}"
                                        class="table table-striped snipe-table"
                                        id="assetHistory"
                                        data-id-table="assetHistory"
                                        data-side-pagination="server"
                                        data-sort-order="desc"
                                        data-sort-name="created_at"
                                        data-export-options='{
                                             "fileName": "export-asset-{{  $asset->id }}-history",
                                             "ignoreColumn": ["actions","image","change","checkbox","checkincheckout","icon"]
                                           }'
                                        data-history-url="{{ route('api.assets.history', $asset) }}"
                                        data-cookie-id-table="assetHistory"
                                        data-cookie="true">
                                </table>
                            </div>
                        </div> <!-- /.row -->
                    </div> <!-- /.tab-pane history -->

                    @can('viewFiles', $asset)
                    <div class="tab-pane fade" id="files">
                        <div class="row{{ ($asset->uploads->count() > 0 ) ? '' : ' hidden-print' }}">
                            <div class="col-md-12">
                                @can('createFiles', $asset)
                                    <form id="upload-form" method="POST" action="{{ route('ui.files.store', ['object_type' => 'assets', 'id' => $asset->id]) }}" enctype="multipart/form-data" style="margin:15px 0;">
                                        @csrf
                                        <input type="file" name="file[]" multiple class="form-control" accept="{{ config('filesystems.allowed_upload_mimetypes') }}">
                                        <textarea class="form-control" name="notes" placeholder="{{ trans('general.notes') }}" rows="3" style="margin-top:10px;"></textarea>
                                        <button type="submit" class="btn btn-primary" style="margin-top:10px;">{{ trans('button.upload') }}</button>
                                    </form>
                                @endcan
                                <x-filestable object_type="assets" :object="$asset" />
                            </div> <!-- /.col-md-12 -->
                        </div> <!-- /.row -->
                    </div> <!-- /.tab-pane files -->
                    @endcan

                    @if ($asset->model)
                        @can('viewFiles', $asset->model)
                            <div class="tab-pane fade" id="modelfiles">
                                <div class="row{{ (($asset->model) && ($asset->model->uploads->count() > 0)) ? '' : ' hidden-print' }}">
                                    <div class="col-md-12">
                                        <div class="alert alert-info" role="note">
                                            <x-icon type="info-circle" />
                                            {{ trans('general.model_resources_help', ['model' => $asset->model->name]) }}
                                        </div>
                                        <x-filestable object_type="models" :object="$asset->model" />
                                    </div> <!-- /.col-md-12 -->
                                </div> <!-- /.row -->
                            </div> <!-- /.tab-pane files -->
                        @endcan
                    @endif
            </div><!-- /.tab-content -->
            @can('tests.execute')
                <div class="hardware-tests-tab-fab hidden-md hidden-lg" aria-hidden="true">
                    <button type="button"
                            class="btn btn-primary hardware-tests-tab-fab__button"
                            data-testid="hardware-tests-tab-fab"
                            data-opens-workflow-list="true"
                            aria-label="{{ trans('tests.choose_workflow') }}">
                        <x-icon type="plus" />
                        <span class="hardware-tests-tab-fab__label" data-testid="hardware-tests-tab-fab-label">{{ trans('tests.choose_workflow') }}</span>
                    </button>
                </div>
            @endcan
        </div><!-- nav-tabs-custom -->
    </div>

    <div class="status-history-drawer-backdrop hidden-print" data-status-history-close aria-hidden="true"></div>
    <aside id="asset-status-history-drawer"
           class="status-history-drawer hidden-print"
           role="dialog"
           aria-modal="true"
           aria-labelledby="asset-status-history-title"
           aria-hidden="true">
        <div class="status-history-drawer__header">
            <h2 id="asset-status-history-title">{{ trans('general.status_history') }}</h2>
            <button type="button" class="btn btn-default btn-sm" data-status-history-close aria-label="{{ trans('general.close') }}">
                <i class="fas fa-times" aria-hidden="true"></i>
            </button>
        </div>
        @forelse ($statusEvents as $event)
            <article class="status-history-drawer__event">
                <div class="text-muted small">{{ Helper::getFormattedDateObject($event->created_at, 'datetime', false) }}</div>
                <div class="status-history-drawer__transition">
                    {{ optional($event->fromStatus)->name ?? trans('general.none') }}
                    &rarr;
                    {{ optional($event->toStatus)->name ?? trans('general.none') }}
                </div>
                <div>
                    <strong>{{ trans('general.performed_by') }}:</strong>
                    @if ($event->user)
                        <a href="{{ route('users.show', $event->user->id) }}">{{ $event->user->present()->fullName() }}</a>
                    @else
                        {{ trans('general.system') }}
                    @endif
                </div>
                @if ($event->guard_override_reason || $event->note)
                    <div>
                        <strong>{{ trans('general.notes') }}:</strong>
                        @if ($event->guard_override_reason)
                            <span class="label label-warning">{{ __('Readiness overridden') }}</span>
                            {{ $event->guard_override_reason }}
                            @if ($event->note)<br>@endif
                        @endif
                        {{ $event->note }}
                    </div>
                @endif
            </article>
        @empty
            <p class="text-muted">{{ trans('general.no_results') }}</p>
        @endforelse
    </aside>

@stop
@section('moar_scripts')
    @include ('partials.bootstrap-table')
    <script nonce="{{ csrf_token() }}">
        (function () {
            var drawer = document.getElementById('asset-status-history-drawer');
            var backdrop = document.querySelector('.status-history-drawer-backdrop');
            var openButton = document.querySelector('[data-status-history-open]');
            var closeButtons = document.querySelectorAll('[data-status-history-close]');
            var previousFocus = null;

            if (!drawer || !backdrop || !openButton) {
                return;
            }

            function openDrawer() {
                previousFocus = document.activeElement;
                drawer.classList.add('is-open');
                backdrop.classList.add('is-open');
                drawer.setAttribute('aria-hidden', 'false');
                openButton.setAttribute('aria-expanded', 'true');
                document.body.classList.add('status-history-drawer-open');
                var closeButton = drawer.querySelector('[data-status-history-close]');
                if (closeButton) {
                    closeButton.focus();
                }
            }

            function closeDrawer() {
                drawer.classList.remove('is-open');
                backdrop.classList.remove('is-open');
                drawer.setAttribute('aria-hidden', 'true');
                openButton.setAttribute('aria-expanded', 'false');
                document.body.classList.remove('status-history-drawer-open');
                if (previousFocus && typeof previousFocus.focus === 'function') {
                    previousFocus.focus();
                }
            }

            openButton.addEventListener('click', openDrawer);
            closeButtons.forEach(function (button) {
                button.addEventListener('click', closeDrawer);
            });
            document.addEventListener('keydown', function (event) {
                if (event.key === 'Escape' && drawer.classList.contains('is-open')) {
                    closeDrawer();
                }
            });
        })();
    </script>
    <script nonce="{{ csrf_token() }}">
        (function () {
            var $ = window.jQuery || window.$;
            var table = document.getElementById('assetHistory');
            var status = document.querySelector('[data-history-status]');
            var retry = document.querySelector('[data-history-retry]');
            var readyTimer = null;
            var readyAttempts = 0;
            var requestInProgress = false;
            var historyLoaded = false;

            if (!$ || !table || !status || !retry || !$.fn || !$.fn.bootstrapTable) {
                return;
            }

            var $table = $(table);
            var $status = $(status);

            function showLoading() {
                $status.removeClass('hidden alert-danger').addClass('alert-info').attr('aria-hidden', 'false');
                $status.find('[data-history-loading]').removeClass('hidden');
                $status.find('[data-history-error]').addClass('hidden');
            }

            function showError() {
                requestInProgress = false;
                $status.removeClass('hidden alert-info').addClass('alert-danger').attr('aria-hidden', 'false');
                $status.find('[data-history-loading]').addClass('hidden');
                $status.find('[data-history-error]').removeClass('hidden');
            }

            function hideStatus() {
                requestInProgress = false;
                historyLoaded = true;
                $status.addClass('hidden').attr('aria-hidden', 'true');
            }

            function loadHistory(force) {
                if (requestInProgress || (historyLoaded && !force)) {
                    return;
                }

                if (!$table.data('bootstrap.table')) {
                    readyAttempts += 1;
                    if (readyAttempts > 50) {
                        showError();
                        return;
                    }

                    window.clearTimeout(readyTimer);
                    readyTimer = window.setTimeout(loadHistory, 20);
                    return;
                }

                readyAttempts = 0;
                requestInProgress = true;
                showLoading();
                $table.off('.assetHistoryLoad')
                    .one('load-success.bs.table.assetHistoryLoad', hideStatus)
                    .one('load-error.bs.table.assetHistoryLoad', showError);

                var options = $table.bootstrapTable('getOptions') || {};
                if (options.url) {
                    $table.bootstrapTable('refresh', { silent: false });
                    return;
                }

                $table.bootstrapTable('refreshOptions', {
                    url: table.dataset.historyUrl
                });
            }

            $(document).on('shown.bs.tab', 'a[href="#history"]', function () {
                loadHistory(false);
            });
            retry.addEventListener('click', function () {
                readyAttempts = 0;
                loadHistory(true);
            });

            $(function () {
                if (window.location.hash === '#history' || document.getElementById('history').classList.contains('active')) {
                    loadHistory(false);
                }
            });
        })();
    </script>
    <script nonce="{{ csrf_token() }}">
        (function () {
            var select = document.getElementById('status_select_detail_{{ $asset->id }}');
            var form = document.getElementById('asset-detail-status-form-{{ $asset->id }}');
            var modalElement = document.getElementById('asset-status-confirmation-{{ $asset->id }}');
            var $ = window.jQuery || window.$;

            if (!select || !form || !modalElement || !$ || !$.fn || !$.fn.modal) {
                return;
            }

            var modal = $(modalElement);
            // Bootstrap appends its backdrop to <body>. Keeping a modal inside
            // the tab/detail stacking context can put that backdrop above the
            // dialog and make the entire asset page appear unclickable.
            modal.appendTo(document.body);
            var currentStatusId = String(select.dataset.currentStatusId || '');
            var confirmationHash = '';
            var currentGuard = null;
            var submitting = false;
            var confirmButton = modalElement.querySelector('[data-status-guard-confirm]');
            var reasonInput = modalElement.querySelector('#asset-status-override-reason-{{ $asset->id }}');
            var identifierInput = modalElement.querySelector('#asset-status-identifier-{{ $asset->id }}');
            var errorBox = modalElement.querySelector('[data-status-guard-error]');
            var noteGroup = document.getElementById('status_change_note_detail_group_{{ $asset->id }}');
            var noteInput = document.getElementById('status_change_note_detail_{{ $asset->id }}');
            var noteSubmit = noteGroup ? noteGroup.querySelector('[data-status-note-submit]') : null;

            function setHidden(element, hidden) {
                element.classList.toggle('hidden', hidden);
            }

            function renderList(list, values) {
                list.innerHTML = '';
                values.forEach(function (value) {
                    var item = document.createElement('li');
                    item.textContent = value;
                    list.appendChild(item);
                });
            }

            function showError(message) {
                errorBox.textContent = message || '{{ __('The status change could not be confirmed.') }}';
                setHidden(errorBox, false);
            }

            function restoreCurrentSelection() {
                select.value = currentStatusId;
                $(select).trigger('change.select2');
                updateRequiredNote();
            }

            function selectedOptionRequiresNote() {
                var option = select.options[select.selectedIndex];
                return !!option
                    && option.dataset.requiresNote === '1'
                    && String(select.value) !== currentStatusId;
            }

            function updateRequiredNote() {
                if (!noteGroup || !noteInput) {
                    return;
                }

                var required = selectedOptionRequiresNote();
                noteGroup.style.display = required ? '' : 'none';
                noteInput.disabled = !required;
                noteInput.required = required;
                if (!required) {
                    noteInput.value = '';
                    noteInput.setCustomValidity('');
                }
            }

            function renderGuard(guard) {
                currentGuard = guard;
                confirmationHash = guard.confirmation_hash || '';
                modalElement.querySelector('[data-status-guard-from]').textContent = guard.from_status.name;
                modalElement.querySelector('[data-status-guard-to]').textContent = guard.to_status.name;
                setHidden(errorBox, true);

                var workflowSection = modalElement.querySelector('[data-status-guard-workflow-section]');
                var componentSection = modalElement.querySelector('[data-status-guard-component-section]');
                renderList(modalElement.querySelector('[data-status-guard-workflow-issues]'), guard.workflow_issues || []);
                renderList(modalElement.querySelector('[data-status-guard-component-issues]'), guard.component_issues || []);
                setHidden(workflowSection, !(guard.workflow_issues || []).length);
                setHidden(componentSection, !(guard.component_issues || []).length);
                setHidden(modalElement.querySelector('[data-status-guard-issues]'), !guard.has_issues);
                setHidden(modalElement.querySelector('[data-status-guard-clean]'), !!guard.has_issues);
                setHidden(modalElement.querySelector('[data-status-guard-reason-group]'), !guard.requires_reason);
                setHidden(modalElement.querySelector('[data-status-guard-identifier-group]'), !guard.locked_exit);

                confirmButton.disabled = (!!guard.has_issues && !guard.can_override_issues)
                    || (guard.locked_exit && !guard.can_confirm_locked_exit);
                confirmButton.textContent = guard.has_issues || guard.locked_exit
                    ? '{{ __('Confirm override and change status') }}'
                    : '{{ __('Confirm status change') }}';

                if (guard.has_issues && !guard.can_override_issues) {
                    showError('{{ __('You do not have permission to override these issues. Resolve them before changing this status.') }}');
                }
            }

            function previewStatus() {
                var body = new URLSearchParams();
                body.set('_token', form.querySelector('input[name="_token"]').value);
                body.set('status_id', select.value);

                confirmButton.disabled = true;
                select.disabled = true;
                fetch(select.dataset.statusPreviewUrl, {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    credentials: 'same-origin',
                    body: body
                }).then(function (response) {
                    return response.json().then(function (data) {
                        return { response: response, data: data };
                    });
                }).then(function (result) {
                    if (!result.response.ok) {
                        throw new Error(result.data.message || '{{ __('Unable to inspect this status change.') }}');
                    }

                    renderGuard(result.data);
                    select.disabled = false;
                    modal.modal('show');
                }).catch(function (error) {
                    select.disabled = false;
                    restoreCurrentSelection();
                    window.alert(error.message);
                });
            }

            select.addEventListener('change', function () {
                updateRequiredNote();
                if (String(select.value) === currentStatusId) {
                    return;
                }

                var option = select.options[select.selectedIndex];
                if (option && option.dataset.requiresNote === '1') {
                    noteInput.focus();
                    return;
                }
                if (!option || option.dataset.protectedTransition !== '1') {
                    form.submit();
                    return;
                }

                previewStatus();
            });

            if (noteSubmit && noteInput) {
                noteSubmit.addEventListener('click', function () {
                    if (!selectedOptionRequiresNote()) {
                        return;
                    }

                    if (noteInput.value.trim() === '') {
                        noteInput.setCustomValidity('{{ trans('admin/statuslabels/table.status_change_note_required') }}');
                        noteInput.reportValidity();
                        return;
                    }

                    noteInput.setCustomValidity('');
                    var option = select.options[select.selectedIndex];
                    if (option && option.dataset.protectedTransition === '1') {
                        previewStatus();
                        return;
                    }

                    form.submit();
                });
                noteInput.addEventListener('input', function () {
                    noteInput.setCustomValidity('');
                });
            }

            updateRequiredNote();

            confirmButton.addEventListener('click', function () {
                if (!currentGuard || !confirmationHash || submitting) {
                    return;
                }

                var reason = reasonInput.value.trim();
                if (currentGuard.requires_reason && reason === '') {
                    showError('{{ __('Enter a reason for this protected status change.') }}');
                    reasonInput.focus();
                    return;
                }

                var identifier = identifierInput.value.trim();
                if (currentGuard.locked_exit && identifier === '') {
                    showError('{{ __('Scan the asset QR code or enter the exact asset tag.') }}');
                    identifierInput.focus();
                    return;
                }

                submitting = true;
                confirmButton.disabled = true;
                form.querySelector('input[name="status_confirmation_hash"]').value = confirmationHash;
                form.querySelector('input[name="status_override_reason"]').value = reason;
                form.querySelector('input[name="locked_status_identifier"]').value = identifier;

                var data = new FormData(form);
                data.set('status_id', select.value);

                fetch(form.action, {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    credentials: 'same-origin',
                    body: data
                }).then(function (response) {
                    return response.json().then(function (payload) {
                        return { response: response, payload: payload };
                    });
                }).then(function (result) {
                    if (result.response.status === 409 && result.payload.guard) {
                        submitting = false;
                        renderGuard(result.payload.guard);
                        showError(result.payload.message);
                        return;
                    }

                    if (!result.response.ok) {
                        throw new Error(
                            result.payload.message
                            || (result.payload.errors && Object.values(result.payload.errors).flat().join(' '))
                            || '{{ __('The status change could not be saved.') }}'
                        );
                    }

                    var target = new URL(result.payload.redirect_url, window.location.href);
                    var alreadyOpen = target.href === window.location.href.split('#')[0];
                    target.hash = 'details';
                    window.location.href = target.href;
                    if (alreadyOpen) {
                        // Another # alone only jumps within the page.
                        window.location.reload();
                    }
                }).catch(function (error) {
                    submitting = false;
                    confirmButton.disabled = (!!currentGuard.has_issues && !currentGuard.can_override_issues)
                        || (currentGuard.locked_exit && !currentGuard.can_confirm_locked_exit);
                    showError(error.message);
                });
            });

            modal.on('hidden.bs.modal', function () {
                if (!submitting) {
                    restoreCurrentSelection();
                    confirmationHash = '';
                    currentGuard = null;
                    reasonInput.value = '';
                    identifierInput.value = '';
                    setHidden(errorBox, true);
                }
            });
        })();
    </script>
    <script>
        (function () {
            var $ = window.jQuery || window.$;
            if (!$ || !$.fn || !$.fn.modal) {
                return;
            }

            var componentModals = $('#assetComponentStorageModal, #assetComponentTrayModal');
            var assetModalSelector = [
                '#asset-status-confirmation-{{ $asset->id }}',
                '#assetComponentStorageModal',
                '#assetComponentTrayModal',
                '#hardware-tests-workflow-override-modal',
                '#photoViewerModal'
            ].join(', ');

            // Keep every asset modal next to Bootstrap's body-level backdrop.
            // Nested tab content can create a stacking context which traps touch
            // scrolling behind the backdrop on mobile browsers.
            componentModals.appendTo(document.body);

            $(document).on('hidden.bs.modal.assetScrollRecovery', assetModalSelector, function () {
                window.setTimeout(function () {
                    if ($('.modal.in:visible, .modal:visible').length) {
                        return;
                    }

                    // Bootstrap normally clears these itself. Recover only when
                    // a transition left a stale lock and no modal is still open.
                    $('body').removeClass('modal-open');
                    $('.modal-backdrop').remove();
                }, 0);
            });

            $('#assetComponentStorageModal').on('show.bs.modal', function (event) {
                var button = $(event.relatedTarget);
                var action = button.data('storage-action') || '';
                var name = button.data('storage-name') || '{{ trans('general.none') }}';
                var modal = $(this);

                modal.find('[data-asset-component-storage-form]').attr('action', action);
                modal.find('[data-asset-component-storage-name]').text(name);
            }).on('hidden.bs.modal', function () {
                var modal = $(this);
                var form = modal.find('[data-asset-component-storage-form]');
                form.attr('action', '');
                form[0].reset();
                modal.find('[data-asset-component-storage-name]').text('{{ trans('general.none') }}');
            });

            $('#assetComponentTrayModal').on('show.bs.modal', function (event) {
                var button = $(event.relatedTarget);
                var action = button.data('tray-action') || '';
                var name = button.data('tray-name') || '{{ trans('general.none') }}';
                var serial = button.data('tray-serial') || '';
                var returnTo = button.data('tray-return-to') || '{{ route('hardware.show', $asset) }}#components';
                var modal = $(this);
                var control = modal.find('[data-component-serial-control]').get(0);

                modal.find('[data-asset-component-tray-form]').attr('action', action);
                modal.find('[data-asset-component-tray-name]').text(name);
                modal.find('[data-asset-component-tray-return-to]').val(returnTo);

                if (window.refreshComponentSerialControl) {
                    window.refreshComponentSerialControl(control, serial, button.data('tray-id') || '');
                }
            }).on('hidden.bs.modal', function () {
                var modal = $(this);
                var form = modal.find('[data-asset-component-tray-form]');
                var control = modal.find('[data-component-serial-control]').get(0);

                form.attr('action', '');
                form[0].reset();
                modal.find('[data-asset-component-tray-name]').text('{{ trans('general.none') }}');
                modal.find('[data-asset-component-tray-return-to]').val('{{ route('hardware.show', $asset) }}#components');

                if (window.refreshComponentSerialControl) {
                    window.refreshComponentSerialControl(control, '');
                }
            });
        })();
    </script>
    <script>
        (function () {
            var dropzone = document.getElementById('image-dropzone');
            if (!dropzone) return;
            var input = document.getElementById('image-input');
            var preview = document.getElementById('image-preview');
            var button = document.getElementById('image-upload-btn');
            var files = [];
            var existingCount = {{ $asset->images->count() }};
            var maxSize = 5 * 1024 * 1024; // 5MB

            function updateInput() {
                var dt = new DataTransfer();
                files.forEach(function(f){ dt.items.add(f); });
                input.files = dt.files;
                button.disabled = files.length === 0;
            }

            function addFiles(selected) {
                Array.from(selected).forEach(function(file){
                    if (files.length + existingCount >= 30) {
                        alert('{{ trans('general.too_many_asset_images') }}');
                        return;
                    }
                    if (['image/jpeg','image/png','image/gif'].indexOf(file.type) === -1) {
                        alert('{{ trans('general.invalid_image_type') }}');
                        return;
                    }
                    if (file.size > maxSize) {
                        alert('{{ trans('general.image_too_large', ['size' => '5MB']) }}');
                        return;
                    }
                    files.push(file);
                    var reader = new FileReader();
                    reader.onload = function(e){
                        var col = document.createElement('div');
                        col.className = 'col-sm-3 mb-3 text-center';
                        col.innerHTML = `<img src="${e.target.result}" class="img-thumbnail"><input type="text" name="caption[]" class="form-control mt-1" placeholder="{{ trans('general.caption') }}" required>`;
                        preview.appendChild(col);
                    };
                    reader.readAsDataURL(file);
                });
                updateInput();
            }

            dropzone.addEventListener('click', function(){ input.click(); });
            dropzone.addEventListener('dragover', function(e){ e.preventDefault(); dropzone.classList.add('dropzone-over'); });
            dropzone.addEventListener('dragleave', function(){ dropzone.classList.remove('dropzone-over'); });
            dropzone.addEventListener('drop', function(e){ e.preventDefault(); dropzone.classList.remove('dropzone-over'); addFiles(e.dataTransfer.files); });
            input.addEventListener('change', function(e){ addFiles(e.target.files); });

            document.getElementById('image-upload-form').addEventListener('submit', function(e){
                var captions = preview.querySelectorAll('input[name="caption[]"]');
                for (var i = 0; i < captions.length; i++) {
                    if (!captions[i].value.trim()) {
                        e.preventDefault();
                        alert('{{ trans('general.caption_required') }}');
                        return;
                    }
                }
            });
        })();
    </script>
    <script>
        (function () {
            var fab = document.querySelector('.hardware-tests-tab-fab');
            var testsPane = document.getElementById('tests');
            var workflowChooser = testsPane ? testsPane.querySelector('[data-testid="workflow-progression"]') : null;
            var $ = window.jQuery || window.$;

            if (!fab || !testsPane || !$ || !$.fn || !$.fn.tab) {
                return;
            }

            var $tabLinks = $('.nav-tabs a[data-toggle="tab"]');

            function syncTestsFabVisibility() {
                var isTestsActive = testsPane.classList.contains('active');
                fab.classList.toggle('is-visible', isTestsActive);
                fab.setAttribute('aria-hidden', isTestsActive ? 'false' : 'true');
            }

            function showTabFromHash() {
                var hash = window.location.hash;
                if (!hash) {
                    syncTestsFabVisibility();
                    return;
                }

                var $targetTab = $tabLinks.filter('[href="' + hash + '"]').first();
                if ($targetTab.length) {
                    $targetTab.tab('show');
                    return;
                }

                syncTestsFabVisibility();
            }

            function focusWorkflowChooser() {
                if (workflowChooser) {
                    workflowChooser.scrollIntoView({ behavior: 'smooth', block: 'start' });
                }

            }

            fab.addEventListener('click', function () {
                focusWorkflowChooser();
            });

            $tabLinks.on('shown.bs.tab', syncTestsFabVisibility);
            $(window).on('hashchange', showTabFromHash);

            showTabFromHash();
            syncTestsFabVisibility();
        })();
    </script>
    <script>
        (function () {
            var callout = document.querySelector('.asset-tests-attention');

            if (!callout) {
                return;
            }

            function toggleAttention() {
                var isExpanded = callout.classList.toggle('is-expanded');
                callout.setAttribute('aria-expanded', isExpanded ? 'true' : 'false');
            }

            callout.addEventListener('click', function () {
                toggleAttention();
            });

            callout.addEventListener('keydown', function (event) {
                if (event.key === 'Enter' || event.key === ' ') {
                    event.preventDefault();
                    toggleAttention();
                }
            });
        })();
    </script>
    <script>
        (function () {
            document.addEventListener('click', function (event) {
                var header = event.target.closest('[data-hardware-test-run-header]');
                if (!header) {
                    return;
                }
                if (event.target.closest('.hardware-test-run-row__actions')) {
                    return;
                }
                if (event.target.closest('[data-hardware-test-run-toggle]')) {
                    return;
                }
                var toggle = header.querySelector('[data-hardware-test-run-toggle]');
                if (!toggle) {
                    return;
                }
                toggle.click();
            });
        })();
    </script>
    <div class="modal fade" id="photoViewerModal" tabindex="-1" role="dialog" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-body text-center">
                    <img id="viewerImg" src="" alt="{{ trans('tests.photo_thumbnail_alt') }}">
                </div>
            </div>
        </div>
    </div>
    <script>
        (function () {
            var modalEl = document.getElementById('photoViewerModal');
            var viewerImg = document.getElementById('viewerImg');
            if (!modalEl || !viewerImg) {
                return;
            }

            function getBootstrapNamespace() {
                return window.bootstrap || null;
            }

            function getJquery() {
                return window.jQuery || window.$ || null;
            }

            function createModalController(element) {
                var bootstrapNs = getBootstrapNamespace();
                if (bootstrapNs && bootstrapNs.Modal && typeof bootstrapNs.Modal === 'function') {
                    try {
                        return new bootstrapNs.Modal(element);
                    } catch (error) {
                        // fall back to jQuery
                    }
                }

                var $ = getJquery();
                if ($ && $.fn && $.fn.modal) {
                    var $el = $(element);
                    return {
                        show: function () { $el.modal('show'); },
                        hide: function () { $el.modal('hide'); },
                    };
                }

                return null;
            }

            var modal = createModalController(modalEl);

            document.addEventListener('click', function (event) {
                var trigger = event.target.closest('[data-action="open-photo"]');
                if (!trigger) {
                    return;
                }
                var src = trigger.dataset.photoUrl || trigger.getAttribute('src');
                if (!src) {
                    return;
                }
                viewerImg.src = src;
                if (modal) {
                    modal.show();
                }
            });

            modalEl.addEventListener('hidden.bs.modal', function () {
                viewerImg.src = '';
            });
        })();
    </script>

@stop
