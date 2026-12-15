@extends('layouts/default')

@section('title')
    {{ trans('admin/settings/printers.title') }}
    @parent
@stop

@section('header_right')
    <a href="{{ route('settings.index') }}" class="btn btn-primary">{{ trans('general.back') }}</a>
@stop

@section('content')
    @php
        $enabledQueues = old('queues', session()->hasOldInput() ? [] : $selectedQueues);
        $enabledQueues = is_array($enabledQueues) ? $enabledQueues : [];
        $chosenDefault = old('default_queue', $defaultQueue);
    @endphp
    <div class="row">
        <div class="col-md-8 col-md-offset-2">
            <form method="POST" action="{{ route('settings.printers.save') }}">
                @csrf
                <div class="box box-default">
                    <div class="box-header with-border">
                        <h2 class="box-title">{{ trans('admin/settings/printers.title') }}</h2>
                    </div>
                    <div class="box-body">
                        <p>{{ trans('admin/settings/printers.help') }}</p>
                        <p><strong>{{ trans('admin/settings/printers.'.($managed ? 'managed' : 'environment')) }}</strong></p>
                        <p><strong>{{ trans('admin/settings/printers.server') }}:</strong> {{ $cupsServer ?: trans('admin/settings/printers.local_server') }}</p>
                        @if (!$cupsAvailable)
                            <div class="alert alert-warning" role="status">{{ trans('admin/settings/printers.unavailable') }}</div>
                        @endif
                        <a href="{{ route('settings.printers.index') }}" class="btn btn-default">{{ trans('admin/settings/printers.refresh') }}</a>
                        <div class="table-responsive">
                            <table class="table table-striped">
                                <thead>
                                    <tr>
                                        <th>{{ trans('admin/settings/printers.enabled') }}</th>
                                        <th>{{ trans('admin/settings/printers.queue') }}</th>
                                        <th>{{ trans('admin/settings/printers.status') }}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse ($queues as $queue)
                                        <tr>
                                            <td><input type="checkbox" name="queues[]" value="{{ $queue }}" id="queue-{{ $loop->index }}" @checked(in_array($queue, $enabledQueues, true))></td>
                                            <td>
                                                <label for="queue-{{ $loop->index }}">{{ $queueLabels[$queue] ?? $queue }}</label>
                                                @if (isset($queueLabels[$queue]))
                                                    <code>{{ $queue }}</code>
                                                @endif
                                            </td>
                                            <td>
                                                {{ trans('admin/settings/printers.'.($queueStatuses[$queue]['state'] ?? 'unknown')) }}
                                                @if (!empty($queueStatuses[$queue]['reason']))
                                                    <div class="small text-muted">{{ $queueStatuses[$queue]['reason'] }}</div>
                                                @endif
                                            </td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="3">{{ trans('admin/settings/printers.empty') }}</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                        <p class="help-block">{{ trans('admin/settings/printers.status_help') }}</p>
                        <div class="form-group {{ $errors->has('additional_queues') || $errors->has('queues') || $errors->has('queues.*') ? 'has-error' : '' }}">
                            <label for="additional-queues">{{ trans('admin/settings/printers.additional') }}</label>
                            <textarea name="additional_queues" id="additional-queues" class="form-control" rows="3">{{ is_string(old('additional_queues')) ? old('additional_queues') : '' }}</textarea>
                            <p class="help-block">{{ trans('admin/settings/printers.additional_help') }}</p>
                        </div>
                        <div class="form-group {{ $errors->has('default_queue') ? 'has-error' : '' }}">
                            <label for="default-queue">{{ trans('admin/settings/printers.default') }}</label>
                            <select name="default_queue" id="default-queue" class="form-control">
                                <option value="">{{ trans('admin/settings/printers.first_enabled') }}</option>
                                @foreach ($queues as $queue)
                                    <option value="{{ $queue }}" @selected($chosenDefault === $queue)>{{ $queueLabels[$queue] ?? $queue }}</option>
                                @endforeach
                            </select>
                            <p class="help-block">{{ trans('admin/settings/printers.default_help') }}</p>
                        </div>
                        @if ($errors->any())
                            <div class="alert alert-danger" role="alert">
                                <ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
                            </div>
                        @endif
                    </div>
                    <div class="box-footer text-right">
                        <button type="submit" class="btn btn-primary">{{ trans('general.save') }}</button>
                    </div>
                </div>
            </form>
            @if ($managed)
                <form method="POST" action="{{ route('settings.printers.save') }}">
                    @csrf
                    <p class="help-block">{{ trans('admin/settings/printers.restore_help') }}</p>
                    <button class="btn btn-default" name="restore_environment" value="1" type="submit">
                        {{ trans('admin/settings/printers.restore') }}
                    </button>
                </form>
            @endif
        </div>
    </div>
@stop
