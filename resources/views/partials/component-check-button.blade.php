@if ($componentCheck = session()->get('component_check'))
    <div style="margin-top: 10px;" data-testid="component-check-button">
        @if ($componentCheck['run_id'])
            <a class="btn btn-default"
               href="{{ route('test-results.active', ['asset' => $componentCheck['asset_id'], 'run' => $componentCheck['run_id']]) }}">
                {{ trans('tests.component_check_start') }}
            </a>
        @else
            <form method="POST" action="{{ route('test-runs.component-check', $componentCheck['asset_id']) }}">
                @csrf
                <button type="submit" class="btn btn-default">{{ trans('tests.component_check_start') }}</button>
            </form>
        @endif
    </div>
@endif
