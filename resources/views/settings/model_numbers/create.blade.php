@extends('layouts/edit-form', [
    'createText' => __('Add Model Number'),
    'updateText' => __('Add Model Number'),
    'formAction' => route('settings.model_numbers.store'),
    'topSubmit' => true,
])

@section('inputFields')
    @csrf

    <div class="form-group{{ $errors->has('model_id') ? ' has-error' : '' }}">
        <label class="col-md-3 control-label" for="model_id">{{ __('Model') }}</label>
        <div class="col-md-7">
            <select name="model_id" id="model_id" class="form-control select2" required>
                <option value="">{{ __('Select a model') }}</option>
                @foreach($models as $modelId => $modelName)
                    <option value="{{ $modelId }}" {{ (int) old('model_id', $selectedModelId) === (int) $modelId ? 'selected' : '' }}>{{ $modelName }}</option>
                @endforeach
            </select>
            {!! $errors->first('model_id', '<span class="alert-msg">:message</span>') !!}
        </div>
    </div>

    <div class="form-group{{ $errors->has('code') ? ' has-error' : '' }}">
        <label class="col-md-3 control-label" for="code">{{ __('Code') }}</label>
        <div class="col-md-7">
            <input type="text" name="code" id="code" class="form-control" value="{{ old('code', request()->query('code')) }}" required>
            <span class="help-block">{{ __('Unique identifier for this preset (e.g., internal SKU or hardware variant code).') }}</span>
            {!! $errors->first('code', '<span class="alert-msg">:message</span>') !!}
        </div>
    </div>

    <div class="form-group{{ $errors->has('label') ? ' has-error' : '' }}">
        <label class="col-md-3 control-label" for="label">{{ __('Label') }}</label>
        <div class="col-md-7">
            <input type="text" name="label" id="label" class="form-control" value="{{ old('label') }}" placeholder="{{ __('Optional human-friendly description') }}">
            <span class="help-block">{{ __('Use labels to describe the variant (e.g., CPU/RAM/storage combination).') }}</span>
            {!! $errors->first('label', '<span class="alert-msg">:message</span>') !!}
        </div>
    </div>

    @if(!$hasExistingNumbers || $canManageLifecycle)
        <div class="form-group">
            <div class="col-md-7 col-md-offset-3">
                <div class="checkbox">
                    <label>
                        <input type="checkbox" name="make_primary" value="1" {{ old('make_primary', $hasExistingNumbers ? null : '1') ? 'checked' : '' }}>
                        {{ __('Make this the default selection for new assets.') }}
                    </label>
                </div>
            </div>
        </div>
    @endif
@endsection

@push('scripts')
    <script nonce="{{ csrf_token() }}">
        $(function () {
            $('.select2').select2();
        });
    </script>
@endpush


