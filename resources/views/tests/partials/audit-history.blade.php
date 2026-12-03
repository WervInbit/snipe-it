@if($audits->isNotEmpty())
<div class="card mb-3">
    <div class="card-header">{{ trans('tests.audit_trail') }}</div>
    <div class="card-body p-0">
        <table class="table table-sm mb-0">
            <thead>
                <tr>
                    <th>{{ trans('tests.run_or_result') }}</th>
                    <th>{{ trans('tests.field') }}</th>
                    <th>{{ trans('general.user') }}</th>
                    <th>{{ trans('tests.timestamp') }}</th>
                    <th>{{ trans('tests.before') }}</th>
                    <th>{{ trans('tests.after') }}</th>
                </tr>
            </thead>
            <tbody>
            @foreach($audits as $audit)
                <tr>
                    <td>
                        @php($auditable = $audit->auditable)
                        @if($auditable instanceof \App\Models\TestRun)
                            {{ $auditable->display_name }} #{{ $auditable->id }}
                        @elseif($auditable instanceof \App\Models\WorkflowLegacyAttestation)
                            {{ $auditable->item_name_snapshot ?: trans('tests.legacy_evidence_title') }}
                            ({{ $auditable->profile_name_snapshot ?: trans('tests.workflow_profile') }} #{{ $auditable->id }})
                        @elseif($auditable instanceof \App\Models\TestResult)
                            {{ optional($auditable->type)->name ?? trans('general.unknown') }}
                            ({{ optional($auditable->testRun)->display_name ?? trans('tests.workflow_run') }} #{{ $auditable->workflow_run_id }})
                        @else
                            {{ trans('general.unknown') }} #{{ $audit->auditable_id }}
                        @endif
                    </td>
                    <td>{{ $audit->field }}</td>
                    <td>{{ optional($audit->user)->name }}</td>
                    <td>{{ $audit->created_at }}</td>
                    <td>{{ $audit->before }}</td>
                    <td>{{ $audit->after }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
</div>
@endif
