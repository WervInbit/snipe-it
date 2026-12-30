@extends('layouts/default')

@php
    use App\Models\TestResult;
@endphp

@section('title')
    {{ trans('tests.workflows') }}
@endsection

@push('css')
<style>
    .testing-page {
        --testing-bg: #ecf2fb;
        --testing-card: #fdfefe;
        --testing-border: rgba(15, 23, 42, 0.08);
        --testing-shadow: 0 20px 40px rgba(15, 23, 42, 0.08), 0 6px 18px rgba(15, 23, 42, 0.05);
        --testing-radius: 18px;
        --testing-space-sm: 0.75rem;
        --testing-space-md: 1.25rem;
        --testing-space-lg: 1.75rem;
        background: radial-gradient(circle at top, #f8fbff 0%, var(--testing-bg) 70%);
        min-height: calc(100vh - 80px);
    }

    .testing-shell {
        max-width: 1280px;
        margin: 0 auto;
        padding: var(--testing-space-lg) clamp(0.75rem, 3vw, 1.75rem) 3rem;
    }

    .testing-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(340px, 1fr));
        gap: var(--testing-space-lg);
    }

    .testing-grid.compact-2col {
        grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
    }

    .testing-card {
        position: relative;
        background: var(--testing-card);
        border-radius: var(--testing-radius);
        border: 1px solid var(--testing-border);
        box-shadow: var(--testing-shadow);
        display: flex;
        flex-direction: column;
        min-height: 100%;
    }

    .testing-card--completed {
        border-color: rgba(22, 163, 74, 0.55);
        background: #f0fdf4;
        box-shadow: 0 14px 32px rgba(22, 101, 52, 0.12);
    }

    /* The answer about a component that was replaced since. */
    .testing-card--replaced,
    .testing-card--replaced.testing-card--completed {
        background: #f1f3f5;
        border-color: #d8dde3;
        box-shadow: none;
    }

    .testing-check {
        margin-bottom: var(--testing-space-lg);
    }

    .testing-check h2 {
        margin: 0 0 0.25rem;
        font-size: 1.6rem;
        font-weight: 600;
    }

    .testing-complete {
        margin-top: 1.5rem;
        text-align: right;
    }

    .testing-complete .help-block {
        margin: 0.5rem 0 0;
    }

    .testing-card__body {
        padding: var(--testing-space-md);
        display: flex;
        flex-direction: column;
        gap: var(--testing-space-md);
        flex: 1 1 auto;
    }

    .testing-card__head {
        display: flex;
        justify-content: space-between;
        gap: 0.75rem;
    }

    .testing-card__title {
        font-weight: 700;
        font-size: 1.25rem;
    }

    .testing-card__optional {
        display: inline-flex;
        align-items: center;
        padding: 0.2rem 0.5rem;
        margin-left: 0.4rem;
        font-size: 0.65rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.04em;
        border-radius: 999px;
        color: #92400e;
        background: #fef3c7;
        border: 1px solid rgba(146, 64, 14, 0.2);
    }

    .testing-card__attribute {
        font-size: 0.85rem;
    }

    .testing-card__notice {
        margin-top: 0.35rem;
        color: #92400e;
    }

    .testing-card--unsaved {
        border-color: #d97706;
    }

    .testing-card__unsaved {
        color: #92400e;
        font-weight: 600;
        text-align: center;
    }

    /* On the edge of the card, so the checks below don't move under a finger. */
    .testing-card__unsaved--edge {
        position: absolute;
        top: 0;
        left: 50%;
        transform: translate(-50%, -50%);
        padding: 0.1rem 1rem;
        font-size: 1.15rem;
        white-space: nowrap;
        pointer-events: none;
        background: #fef3c7;
        border: 1px solid #d97706;
        border-radius: 999px;
    }

    .testing-unsaved {
        position: fixed;
        inset: auto 0 0;
        z-index: 1030;
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: center;
        gap: 0.75rem;
        padding: 0.85rem 1rem;
        color: #78350f;
        background: #fef3c7;
        border-top: 2px solid #d97706;
    }

    .testing-unsaved[hidden],
    .testing-unsaved [hidden] {
        display: none;
    }

    /* Room to scroll the last buttons above the bar. */
    .testing-has-unsaved .testing-shell {
        padding-bottom: 11rem;
    }

    .testing-card__toggle {
        gap: 1rem;
        justify-content: center;
    }

    .testing-card__toggle .btn {
        font-weight: 600;
        padding: 1rem 1.25rem;
        font-size: 1.05rem;
        min-width: clamp(7rem, 40%, 11rem);
        justify-content: center;
        flex: 1 1 45%;
    }

    .testing-card__toggle--center {
        display: flex;
        justify-content: center;
    }

    .testing-card__toggle .btn[aria-pressed="true"] {
        color: #fff;
    }

    /* Chosen, but not confirmed by the server yet. */
    .testing-card__toggle .btn[aria-pressed="mixed"] {
        color: #334155;
        background: #e2e8f0;
        border-color: #94a3b8;
    }

    .testing-card--unsaved .testing-card__toggle .btn[aria-pressed="mixed"] {
        color: #78350f;
        background: #fef3c7;
        border: 2px dashed #d97706;
        padding: calc(1rem - 1px) calc(1.25rem - 1px); /* The wider border adds no height. */
    }

    .testing-card__toggle .btn[data-action="set-pass"][aria-pressed="true"] {
        background: #16a34a;
        border-color: #15803d;
    }

    .testing-card__toggle .btn[data-action="set-fail"][aria-pressed="true"] {
        background: #dc2626;
        border-color: #b91c1c;
    }

    .testing-card__footer {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        border-top: 1px solid var(--testing-border);
    }

    .testing-card__cta {
        border: none;
        background: transparent;
        padding: 0.85rem;
        font-weight: 600;
        font-size: 0.95rem;
        display: grid;
        grid-template-columns: auto 1fr auto;
        align-items: center;
        gap: 0.75rem;
    }

    .testing-card__cta:not(:last-child) {
        border-right: 1px solid var(--testing-border);
    }

    .testing-card__cta--center {
        justify-content: center;
    }

    .testing-card__cta-indicator {
        width: 12px;
        height: 12px;
        border-radius: 50%;
        border: 2px solid #cbd5f5;
        transition: background 0.2s ease, border-color 0.2s ease;
        justify-self: flex-end;
    }

    .testing-card__cta-indicator.is-active {
        background: #2563eb;
        border-color: #2563eb;
    }

    .testing-card__cta-content {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 0.35rem;
        font-size: 0.95rem;
    }

    .testing-card__cta-label {
        font-weight: 600;
    }

    .testing-photo-input {
        display: none !important;
    }
    .testing-drawer {
        border-top: 1px solid var(--testing-border);
        background: rgba(248, 250, 252, 0.9);
    }

    .testing-drawer__body {
        padding: 1rem;
    }

    .testing-viewer__close {
        position: absolute;
        top: 0;
        right: 0;
        z-index: 1;
        width: 44px;
        height: 44px;
        color: #fff;
        font-size: 32px;
        text-shadow: none;
        opacity: 1;
    }

    .testing-viewer__close:hover,
    .testing-viewer__close:focus {
        color: #fff;
        opacity: 0.8;
    }

    .testing-viewer__photo {
        padding-top: 44px;
        text-align: center;
    }

    .testing-photos-thumb--waiting {
        width: 9rem;
        flex: none;
        color: #92400e;
    }

    .testing-photos-thumb img,
    .testing-photos-thumb canvas {
        width: 80px;
        height: 80px;
        object-fit: cover;
        border-radius: 12px;
        border: 1px solid var(--testing-border);
    }

    #photoViewerModal img {
        max-width: 100%;
        max-height: 100%;
        width: auto;
        height: auto;
        object-fit: contain;
    }

    [data-photo-gallery] {
        display: flex;
        flex-wrap: nowrap;
        gap: 0.75rem;
        overflow-x: auto;
    }

    @media (max-width: 576px) {
        .testing-shell {
            padding-inline: 1rem;
        }

        .testing-card__body {
            padding: 1rem;
            gap: 0.95rem;
        }

        .testing-card__footer {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }

        .testing-card__cta:not(:last-child) {
            border-right: 1px solid var(--testing-border);
            border-bottom: none;
        }

        .testing-card__cta {
            display: flex;
            align-items: center;
            gap: 0.6rem;
            justify-content: flex-start;
            text-align: left;
            padding: 0.7rem;
        }

        .testing-card__cta-content {
            justify-content: flex-start;
        }

        .testing-card__cta-indicator {
            margin-left: auto;
        }

        .testing-grid {
            grid-template-columns: repeat(auto-fit, minmax(260px, 1fr));
            gap: var(--testing-space-md);
        }

        .testing-grid.compact-2col {
            grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
        }
    }
</style>
@endpush

@section('content')
<div class="testing-page">
    <div class="testing-shell">
        @if (!$run)
            <div class="card border-0 shadow-sm p-5 text-center mx-auto" style="max-width: 520px;">
                <h2 class="h5 mb-3">{{ trans('tests.no_active_run') }}</h2>
                <p class="text-muted mb-4">{{ trans('tests.start_run_cta') }}</p>
                @include('tests.partials.workflow-progression', ['workflowContext' => 'tests-empty'])
            </div>
        @else
            <main>
                @if ($run->isComponentCheck())
                    <header class="testing-check" data-testid="component-check-heading">
                        <h2>{{ $run->display_name }}</h2>
                        @foreach ($checkDetails as $detail)
                            <div class="text-muted">{{ $detail }}</div>
                        @endforeach
                    </header>
                @endif
                <div id="testGrid" class="testing-grid" data-mode="one">
                    @foreach ($legacyEntries as $entry)
                        <article class="testing-card" data-testid="legacy-workflow-card">
                            <div class="testing-card__body">
                                <div class="testing-card__head">
                                    <div>
                                        <div class="testing-card__title">{{ $entry['item']->name }}</div>
                                        <div class="text-muted">{{ $entry['profile']->name }}</div>
                                    </div>
                                    <span class="label label-info">{{ trans('tests.legacy_accepted') }}</span>
                                </div>
                                <p class="mb-0">{{ trans('tests.legacy_not_executed') }}</p>
                                @if ($entry['attestation']?->source_tested_at)
                                    <p class="text-muted mb-0">{{ trans('tests.legacy_original_date_value', ['date' => $entry['attestation']->source_tested_at->format('Y-m-d')]) }}</p>
                                @endif
                            </div>
                        </article>
                    @endforeach
                    @forelse ($results as $result)
                        @include('tests.partials.active-card', ['result' => $result, 'canUpdate' => $canUpdate])
                    @empty
                        @if ($legacyEntries->isEmpty())
                            <div class="alert alert-info mb-0">
                                {{ trans('tests.no_results_in_group') }}
                            </div>
                        @endif
                    @endforelse
                </div>
                <div class="testing-complete" data-testid="workflow-done-area">
                    <button type="button"
                            class="btn btn-primary btn-lg"
                            id="tests-complete-btn"
                            {{ (($progress['remaining'] ?? 0) > 0) ? 'disabled' : '' }}>
                        {{ trans('tests.done') }}
                    </button>
                    <p class="help-block text-muted" id="tests-complete-help">
                        {{ (($progress['remaining'] ?? 0) > 0)
                            ? trans('tests.complete_required_first')
                            : trans('tests.done_returns_to_workflow') }}
                    </p>
                </div>
            </main>

            <div class="testing-unsaved" id="tests-unsaved" data-testid="tests-unsaved" role="alert" hidden>
                <span data-unsaved-text></span>
                <button type="button" class="btn btn-primary" data-unsaved-sign-in hidden>{{ trans('auth/general.login') }}</button>
                <button type="button" class="btn btn-default" data-unsaved-retry>{{ trans('tests.send_again') }}</button>
            </div>

            <div class="modal fade" id="photoDeleteModal" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered">
                    <div class="modal-content">
                        <div class="modal-header">
                            <button type="button" class="close" data-dismiss="modal" aria-label="{{ trans('general.close') }}"><span aria-hidden="true">&times;</span></button>
                            <h4 class="modal-title">{{ trans('tests.photo_delete_title') }}</h4>
                        </div>
                        <div class="modal-body">
                            {{ trans('tests.photo_delete_body') }}
                            <p class="text-danger" data-photo-delete-error role="alert" hidden>{{ trans('tests.photo_not_deleted') }}</p>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-default" data-dismiss="modal">{{ trans('general.cancel') }}</button>
                            <button type="button" class="btn btn-danger" id="confirmPhotoDeleteBtn">{{ trans('tests.photo_delete_confirm') }}</button>
                        </div>
                    </div>
                </div>
            </div>

            <div class="modal fade" id="photoViewerModal" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-fullscreen">
                    <div class="modal-content bg-black">
                        <button type="button" class="close testing-viewer__close" data-dismiss="modal" aria-label="{{ trans('general.close') }}"><span aria-hidden="true">&times;</span></button>
                        <div class="modal-body testing-viewer__photo">
                            <img id="viewerImg" src="" alt="" class="img-fluid">
                        </div>
                    </div>
                </div>
            </div>
        @endif
    </div>
</div>
@endsection
@section('moar_scripts')
<script>
    window.TestsActiveConfig = {
        assetId: @json($asset->id),
        runId: @json(optional($run)->id),
        userId: @json(auth()->id()),
        endpoints: {
            partialUpdate: '{{ $run ? route('test-results.partial-update', [$asset->id, $run->id, 'result' => 'RESULT_ID']) : '' }}',
        },
        canUpdate: {{ ($canUpdate ?? false) ? 'true' : 'false' }},
        actions: {
            completeUrl: @json(route('hardware.show', $asset) . '#tests'),
            signInUrl: @json(route('session.signed-in', ['back' => request()->getRequestUri()])),
        },
        messages: {
            noteSaved: @json(trans('tests.note_saved_at', ['time' => ':time'])),
            notSaved: @json(trans('tests.not_saved_yet')),
            photoRefused: @json(trans('tests.photo_refused')),
            photoLost: @json(trans('tests.photo_lost')),
            unsavedOffline: @json(trans('tests.unsaved_offline')),
            unsavedSignedOut: @json(trans('tests.unsaved_signed_out')),
            unsavedFailed: @json(trans('tests.unsaved_failed')),
            unsavedRefused: @json(trans('tests.unsaved_refused')),
            unsavedChanged: @json(trans('tests.unsaved_changed')),
            unsavedPhoto: @json(trans('tests.unsaved_photo')),
            photoDrawerEmpty: @json(trans('tests.photo_drawer_empty')),
            removePhoto: @json(trans('tests.remove_photo')),
            completeRequiredFirst: @json(trans('tests.complete_required_first')),
            completeWaitingForSaves: @json(trans('tests.complete_waiting_for_saves')),
            completeUnsaved: @json(trans('tests.complete_unsaved')),
            completeReady: @json(trans('tests.done_returns_to_workflow')),
        },
        layoutKey: 'tests.layout.active.oneCol',
    };
</script>
@php($testsActiveAsset = public_path('js/dist/tests-active.js'))
@if (file_exists($testsActiveAsset))
    <script src="{{ asset('js/dist/tests-active.js') }}?v={{ filemtime($testsActiveAsset) }}"></script>
@endif
@endsection


