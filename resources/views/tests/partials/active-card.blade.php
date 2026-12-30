@php
    use App\Models\TestResult;

    $status = $result['status'] ?? TestResult::STATUS_NVT;
    $note = $result['note'] ?? '';
    $hasNote = trim((string) $note) !== '';
    $photos = $result['photos'] ?? [];
    $hasPhoto = !empty($photos);
    $isRequired = $result['is_required'] ?? true;
    $passLabel = $result['pass_label'] ?? trans('tests.status_pass');
    $failLabel = $result['fail_label'] ?? trans('tests.status_fail');
    $canChange = $result['can_update'] ?? $canUpdate ?? false;
    $isReplaced = $result['is_replaced'] ?? false;
@endphp

<article class="testing-card{{ $status === TestResult::STATUS_PASS ? ' testing-card--completed' : '' }}{{ $isReplaced ? ' testing-card--replaced' : '' }}"
         id="test-{{ $result['id'] }}"
         data-result-id="{{ $result['id'] }}"
         data-testid="test-item-{{ $result['slug'] }}"
         data-test-label="{{ $result['label'] }}"
         data-current-status="{{ $status }}"
         data-initial-status="{{ $status }}"
         data-is-required="{{ $isRequired ? '1' : '0' }}"
         data-counts="{{ ($result['counts'] ?? $isRequired) ? '1' : '0' }}"
         data-locked="{{ ($result['is_locked'] ?? false) ? '1' : '0' }}"
         data-status-pass-label="{{ $passLabel }}"
         data-status-fail-label="{{ $failLabel }}">
    <div class="testing-card__body">
        <div class="testing-card__head">
            <div>
            <div class="testing-card__title h5 mb-0">
                {{ $result['label'] }}
                @if(!$isRequired)
                    <span class="testing-card__optional">{{ trans('tests.optional') }}</span>
                @endif
            </div>
            @if(!empty($result['notice']))
                <div class="testing-card__notice" data-testid="check-notice">{{ $result['notice'] }}</div>
            @endif
            </div>
            @if(!empty($result['instructions']))
                <button type="button"
                        class="btn btn-link p-0 text-muted"
                        data-action="toggle-help"
                        data-bs-toggle="collapse"
                        data-bs-target="#instructions-{{ $result['id'] }}"
                        aria-controls="instructions-{{ $result['id'] }}"
                        aria-expanded="false">
                    <i class="fas fa-circle-info" aria-hidden="true"></i>
                    <span class="visually-hidden">{{ trans('tests.show_instructions') }}</span>
                </button>
            @endif
        </div>

        <div class="btn-group testing-card__toggle testing-card__toggle--center" role="group" aria-label="{{ trans('tests.set_status') }}">
            <button type="button"
                    class="btn btn-outline-success"
                    data-action="set-pass"
                    aria-pressed="{{ $status === TestResult::STATUS_PASS ? 'true' : 'false' }}"
                    {{ $canChange ? '' : 'disabled' }}>
                <i class="fas fa-check me-1" aria-hidden="true"></i>{{ $passLabel }}
            </button>
            <button type="button"
                    class="btn btn-outline-danger"
                    data-action="set-fail"
                    aria-pressed="{{ $status === TestResult::STATUS_FAIL ? 'true' : 'false' }}"
                    {{ $canChange ? '' : 'disabled' }}>
                <i class="fas fa-xmark me-1" aria-hidden="true"></i>{{ $failLabel }}
            </button>
        </div>
        <div class="testing-card__unsaved" data-unsaved role="status" hidden></div>
    </div>

    @if(!empty($result['instructions']))
        <section class="collapse testing-drawer" id="instructions-{{ $result['id'] }}">
            <div class="testing-drawer__body small text-muted">
                {!! nl2br(e($result['instructions'])) !!}
            </div>
        </section>
    @endif

    <div class="testing-card__footer">
        <button type="button"
                class="testing-card__cta testing-card__cta--center text-start"
                data-action="toggle-note"
                data-bs-toggle="collapse"
                data-bs-target="#note-{{ $result['id'] }}"
                aria-controls="note-{{ $result['id'] }}"
                aria-expanded="false">
            <span class="testing-card__cta-content">
                <i class="fas fa-note-sticky" aria-hidden="true"></i>
                <span class="testing-card__cta-label">{{ trans('tests.note_cta') }}</span>
            </span>
            <span class="testing-card__cta-indicator {{ $hasNote ? 'is-active' : '' }}"
                  data-note-indicator
                  aria-hidden="true"></span>
        </button>
        <button type="button"
                class="testing-card__cta testing-card__cta--center text-start"
                data-action="toggle-photos"
                data-bs-toggle="collapse"
                data-bs-target="#photos-{{ $result['id'] }}"
                aria-controls="photos-{{ $result['id'] }}"
                aria-expanded="false">
            <span class="testing-card__cta-content">
                <i class="fas fa-camera" aria-hidden="true"></i>
                <span class="testing-card__cta-label">{{ trans('tests.photo_cta') }}</span>
            </span>
            <span class="testing-card__cta-indicator {{ $hasPhoto ? 'is-active' : '' }}"
                  data-photo-indicator
                  aria-hidden="true"></span>
        </button>
    </div>

    <section class="collapse testing-drawer" id="note-{{ $result['id'] }}" data-role="drawer-note">
        <div class="testing-drawer__body">
            <label class="form-label small" for="note-field-{{ $result['id'] }}">{{ trans('tests.note_field_label') }}</label>
            <textarea id="note-field-{{ $result['id'] }}"
                      class="form-control"
                      rows="3"
                      maxlength="2000"
                      data-bind="note"
                      {{ $canChange ? '' : 'readonly' }}>{{ $note }}</textarea>
            <small class="text-muted d-block mt-1" data-note-saved>
                @if($result['note_saved_at'])
                    {{ trans('tests.note_saved_at', ['time' => $result['note_saved_at']]) }}
                @endif
            </small>
        </div>
    </section>

        <section class="collapse testing-drawer" id="photos-{{ $result['id'] }}" data-role="drawer-photos">
            <div class="testing-drawer__body">
                <div class="alert alert-info py-2 small" role="note">
                    <i class="fas fa-lock" aria-hidden="true"></i>
                    {{ trans('tests.evidence_privacy_notice') }}
                </div>
                <div class="d-flex align-items-center gap-2 flex-nowrap overflow-auto" data-photo-gallery>
                    @forelse($photos as $photo)
                        <div class="testing-photos-thumb" data-photo-node="true" data-photo-id="{{ $photo['id'] }}">
                            <img src="{{ $photo['url'] }}" alt="{{ trans('tests.photo_thumbnail_alt') }}" data-action="open-photo" data-photo-id="{{ $photo['id'] }}">
                            @if($canChange && !empty($photo['id']))
                                <button type="button" class="btn btn-link text-danger p-0 small mt-1" data-action="confirm-remove-photo" data-photo-id="{{ $photo['id'] }}">
                                    {{ trans('tests.remove_photo') }}
                                </button>
                            @endif
                        </div>
                    @empty
                        <span class="text-muted small" data-photo-empty>{{ trans('tests.photo_drawer_empty') }}</span>
                    @endforelse
                    @if($canChange)
                        <label class="btn btn-outline-secondary btn-sm mb-0">
                            <i class="fas fa-camera me-1" aria-hidden="true"></i>{{ trans('tests.add_photo_cta') }}
                            <input type="file"
                                   class="testing-photo-input d-none"
                                   accept="image/jpeg,image/png,image/gif"
                                   data-action="upload-photo"
                                   multiple>
                        </label>
                    @endif
                </div>
            </div>
        </section>
</article>
