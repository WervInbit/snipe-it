@php
    use App\Services\WorkflowProgressionService;

    $checkUser = auth()->user();
    // The steps it needs now, and the ones that were filled in already.
    $restrictedProfile = collect([$check['strictest_profile']])
        ->concat($check['run']?->workflows(withReplaced: false) ?? [])
        ->filter()
        ->first(fn ($profile): bool => !$checkUser || !$profile->canBeExecutedBy($checkUser));
    $canEditCheck = $check['run'] && !$restrictedProfile && Gate::allows('update', $check['run']);
    $checkIsDone = $check['state'] === WorkflowProgressionService::STATE_COMPLETED_SUCCESSFULLY;
    [$checkStateLabel, $checkStateClass] = match ($check['state']) {
        WorkflowProgressionService::STATE_COMPLETED_SUCCESSFULLY => [__('Completed successfully'), 'label-success'],
        WorkflowProgressionService::STATE_COMPLETED_WITH_ISSUES => [__('Completed with issues'), 'label-warning'],
        WorkflowProgressionService::STATE_IN_PROGRESS => [__('In progress'), 'label-default'],
        default => [__('Not started'), 'label-default'],
    };
@endphp

<li class="workflow-progression__item{{ $checkIsDone ? ' workflow-progression__item--completed' : '' }}"
    data-testid="component-check-step"
    data-component-check-state="{{ $check['state'] }}">
    <span class="workflow-progression__number" aria-hidden="true">
        <i class="fas fa-screwdriver-wrench"></i>
    </span>
    <div>
        <span class="workflow-progression__name">{{ $check['title'] }}</span>
        <div class="workflow-progression__meta">
            <span class="label {{ $checkStateClass }}">{{ $checkStateLabel }}</span>
            @foreach($check['details'] as $detail)
                <div>{{ $detail }}</div>
            @endforeach
            @if(!$checkIsDone && $restrictedProfile)
                <div>{{ __('Restricted to :level users.', ['level' => ucfirst($restrictedProfile->execution_level)]) }}</div>
            @endif
        </div>
    </div>
    <div class="workflow-progression__actions">
        @if($check['run'])
            @if($canEditCheck)
                <a class="btn btn-primary btn-sm"
                   href="{{ route('test-results.active', ['asset' => $asset->id, 'run' => $check['run']->id]) }}">
                    {{ $check['state'] === WorkflowProgressionService::STATE_IN_PROGRESS ? __('Continue') : __('Edit') }}
                </a>
            @endif
        @elseif(!($canStartRun ?? false) || $restrictedProfile)
            <button type="button" class="btn btn-default btn-sm" disabled>{{ __('Unavailable') }}</button>
        @elseif($check['can_be_done'])
            <form method="POST" action="{{ route('test-runs.component-check', $asset->id) }}">
                @csrf
                <button type="submit" class="btn btn-primary btn-sm">{{ __('Start') }}</button>
            </form>
        @endif
    </div>
</li>
