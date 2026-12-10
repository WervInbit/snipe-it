@extends('layouts/default')

@section('title')
    {{ trans('general.asset_creation_complete') }}
@parent
@stop

@section('content')
    <div class="row">
        <div class="col-md-10 col-md-offset-1">
            <div class="box box-success" data-testid="asset-creation-result">
                <div class="box-header with-border">
                    <h2 class="box-title">{{ trans('general.asset_creation_complete') }}</h2>
                </div>
                <div class="box-body">
                    <p>
                        {{ $createdAssets->count() === 1
                            ? trans('general.asset_creation_summary')
                            : trans('general.assets_creation_summary', ['count' => $createdAssets->count()]) }}
                    </p>

                    <div class="table-responsive hidden-xs" data-testid="asset-creation-desktop-results">
                        <table class="table table-striped">
                            <thead>
                                <tr>
                                    <th>{{ trans('admin/hardware/form.tag') }}</th>
                                    <th>{{ trans('admin/hardware/form.serial') }}</th>
                                    <th>{{ trans('general.model') }}</th>
                                    <th class="text-right">{{ trans('general.actions') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($createdAssets as $createdAsset)
                                    @php
                                        $template = $snipeSettings->qr_label_template ?? config('qr_templates.default');
                                    @endphp
                                    <tr>
                                        <td>
                                            <a href="{{ route('hardware.show', $createdAsset) }}">{{ $createdAsset->asset_tag }}</a>
                                        </td>
                                        <td>{{ $createdAsset->serial ?: '-' }}</td>
                                        <td>{{ $createdAsset->model?->name ?: '-' }}</td>
                                        <td class="text-right">
                                            <button
                                                type="button"
                                                class="btn btn-success btn-sm qr-server-print-button"
                                                data-print-url="{{ route('hardware.print-label', $createdAsset) }}"
                                                data-template="{{ $template }}"
                                            >
                                                <x-icon type="print" /> {{ trans('general.print_qr') }}
                                            </button>
                                            <a href="{{ route('hardware.show', $createdAsset) }}" class="btn btn-primary btn-sm">
                                                {{ trans('general.open_asset') }}
                                            </a>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    <div class="visible-xs-block" data-testid="asset-creation-mobile-results">
                        @foreach ($createdAssets as $createdAsset)
                            @php
                                $template = $snipeSettings->qr_label_template ?? config('qr_templates.default');
                            @endphp
                            <div class="well well-sm" data-testid="asset-creation-mobile-result">
                                <div>
                                    <a href="{{ route('hardware.show', $createdAsset) }}">
                                        <strong>{{ $createdAsset->asset_tag }}</strong>
                                    </a>
                                    @if ($createdAsset->serial)
                                        <span class="pull-right text-muted">{{ $createdAsset->serial }}</span>
                                    @endif
                                </div>
                                <div class="text-muted text-overflow" title="{{ $createdAsset->model?->name ?: '-' }}">
                                    {{ $createdAsset->model?->name ?: '-' }}
                                </div>
                                <div class="row" style="margin-top: 8px;">
                                    <div class="col-xs-6">
                                        <button
                                            type="button"
                                            class="btn btn-success btn-sm btn-block qr-server-print-button"
                                            data-print-url="{{ route('hardware.print-label', $createdAsset) }}"
                                            data-template="{{ $template }}"
                                        >
                                            <x-icon type="print" /> {{ trans('general.print_qr') }}
                                        </button>
                                    </div>
                                    <div class="col-xs-6">
                                        <a href="{{ route('hardware.show', $createdAsset) }}" class="btn btn-primary btn-sm btn-block">
                                            {{ trans('general.open_asset') }}
                                        </a>
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>

                    @if (!empty($failures))
                        <div class="alert alert-warning">
                            <strong>{{ trans('general.creation_failures') }}</strong>
                            <ul>
                                @foreach ($failures as $failure)
                                    <li>{{ $failure }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif
                </div>
                <div class="box-footer">
                    @can('create', \App\Models\Asset::class)
                        <a href="{{ route('hardware.create') }}" class="btn btn-default">
                            <x-icon type="plus" /> {{ trans('general.create_another_asset') }}
                        </a>
                    @endcan
                    <a href="{{ route('hardware.show', $anchorAsset) }}" class="btn btn-primary pull-right hidden-xs">
                        {{ trans('general.open_asset') }}
                    </a>
                </div>
            </div>
        </div>
    </div>
@stop

@section('moar_scripts')
    @parent
    @include('hardware.partials.qr-label-print-script')
@stop
