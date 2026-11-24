<!-- Status -->
<div class="form-group {{ $errors->has('status_id') ? ' has-error' : '' }}">
    <label for="status_id" class="col-md-3 control-label">{{ trans('admin/hardware/form.status') }}</label>
    <div class="col-md-7 col-sm-12">
        @php
            $__status_options = $statuslabel_list;
            $selectedStatus = old('status_id', $item->status_id);
            $canMoveSaleLifecycle = Gate::allows('assets.sale_transition');
            $currentStatusIsLocked = isset($item->assetstatus)
                && app(\App\Services\Assets\AssetStatusTransitionGuardService::class)->isLockedStatus($item->assetstatus);
            $canExitLockedStatus = auth()->user()->isAdmin() || auth()->user()->isSuperUser();
            $statusLabelsById = \App\Models\Statuslabel::query()
                ->whereIn('id', array_keys($__status_options))
                ->get()
                ->keyBy('id');
            $__status_options = collect($__status_options)
                ->filter(function ($label, $id) use ($selectedStatus, $statusLabelsById, $canMoveSaleLifecycle, $currentStatusIsLocked, $canExitLockedStatus) {
                    if ((string) $selectedStatus === (string) $id) {
                        return true;
                    }

                    if ($currentStatusIsLocked && !$canExitLockedStatus) {
                        return false;
                    }

                    $statusLabel = $statusLabelsById->get((int) $id);
                    $isPreSale = \App\Models\Asset::isPreSaleStatus($statusLabel);
                    $isSold = \App\Models\Asset::isSoldStatus($statusLabel);

                    if (($isPreSale || $isSold) && !$canMoveSaleLifecycle) {
                        return false;
                    }

                    return true;
                })
                ->all();
            $selectedStatusLabel = $statusLabelsById->get((int) $selectedStatus);
            $statusChanging = !$item->exists || (int) $selectedStatus !== (int) $item->status_id;
            $showStatusNote = $errors->has('status_change_note')
                || ($statusChanging && (bool) $selectedStatusLabel?->requires_note);
        @endphp

        @if (session('requires_ack_failed_tests'))
            <div class="alert alert-warning" role="alert" style="margin-bottom:10px;">
                <p class="mb-2">{{ trans('tests.status_change_prompt') }}</p>
                @if (session('test_issue_details'))
                    <ul class="mb-0">
                        @foreach ((array) session('test_issue_details') as $detail)
                            <li>{{ $detail }}</li>
                        @endforeach
                    </ul>
                @endif
            </div>
        @endif

        @if (session('requires_ack_component_issues'))
            <div class="alert alert-warning" role="alert" style="margin-bottom:10px;">
                <p class="mb-2">{{ __('Attached damaged or needs-attention components remain on this asset. Submit again to confirm the selling-state change.') }}</p>
                @if (session('component_issue_details'))
                    <ul class="mb-0">
                        @foreach ((array) session('component_issue_details') as $detail)
                            <li>{{ $detail }}</li>
                        @endforeach
                    </ul>
                @endif
            </div>
        @endif

        <select
            name="status_id"
            id="status_select_id"
            class="form-control status_id"
            style="width:100%;"
            aria-label="status_id"
            data-current-status-id="{{ $item->exists ? $item->status_id : '' }}"
            data-is-create="{{ $item->exists ? '0' : '1' }}"
            {{ $required ? 'required' : '' }}
        >
            @foreach($__status_options as $key => $value)
                <option value="{{ $key }}"
                        data-requires-note="{{ (bool) optional($statusLabelsById->get((int) $key))->requires_note ? '1' : '0' }}"
                        {{ (string) $selectedStatus === (string) $key ? 'selected' : '' }}>
                    {{ $value }}
                </option>
            @endforeach
        </select>
        {!! $errors->first('status_id', '<span class="alert-msg" aria-hidden="true"><i class="fas fa-times" aria-hidden="true"></i> :message</span>') !!}

        <div id="status_helptext" style="margin-top:10px;">
            <p id="selected_status_status" style="display:none;"></p>
        </div>

        <div id="status_change_note_group" data-requires-status-note style="display:{{ $showStatusNote ? 'block' : 'none' }}">
            <label for="status_change_note" style="margin-top:10px;">{{ trans('admin/statuslabels/table.status_change_note') }}</label>
            <textarea class="form-control" name="status_change_note" id="status_change_note" rows="3" maxlength="65535" {{ $showStatusNote ? '' : 'disabled' }}>{{ old('status_change_note') }}</textarea>
            <p class="help-block">{{ trans('admin/statuslabels/table.status_change_note_help') }}</p>
            {!! $errors->first('status_change_note', '<span class="alert-msg" aria-hidden="true"><i class="fas fa-times" aria-hidden="true"></i> :message</span>') !!}
        </div>
    </div>
    <div class="col-md-2 col-sm-12 text-left">
        @can('create', \App\Models\Statuslabel::class)
            <a href='{{ route('modal.show', 'statuslabel') }}' data-toggle="modal"  data-target="#createModal" data-select='status_select_id' class="btn btn-sm btn-primary">{{ trans('button.new') }}</a>
        @endcan

        <span class="status_spinner" style="padding-left: 10px; color: green; display:none; width: 30px;"><i class="fas fa-spinner fa-spin" aria-hidden="true"></i> </span>
    </div>

</div>

<script nonce="{{ csrf_token() }}">
    document.addEventListener('DOMContentLoaded', function () {
        var statusSelect = document.getElementById('status_select_id');
        var noteGroup = document.getElementById('status_change_note_group');
        var noteInput = document.getElementById('status_change_note');

        if (!statusSelect || !noteGroup || !noteInput) {
            return;
        }

        function syncStatusNote() {
            var option = statusSelect.options[statusSelect.selectedIndex];
            var isCreate = statusSelect.getAttribute('data-is-create') === '1';
            var currentStatusId = statusSelect.getAttribute('data-current-status-id') || '';
            var statusChanging = isCreate || String(statusSelect.value) !== String(currentStatusId);
            var required = option
                && option.getAttribute('data-requires-note') === '1'
                && statusChanging;
            noteGroup.style.display = required ? 'block' : 'none';
            noteInput.disabled = !required;
            noteInput.required = required;
            if (!required) {
                noteInput.value = '';
            }
        }

        statusSelect.addEventListener('change', syncStatusNote);
        syncStatusNote();
    });
</script>
