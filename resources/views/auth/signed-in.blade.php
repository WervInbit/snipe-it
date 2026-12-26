@extends('layouts/basic')

@section('content')
    <div class="container" style="max-width: 40rem; margin-top: 3rem;">
        <div class="alert alert-success" role="status" data-testid="signed-in-again">
            {{ trans('general.signed_in_again') }}
        </div>
        @if($back)
            <a class="btn btn-primary" href="{{ $back }}">{{ trans('general.back_to_page') }}</a>
        @endif
    </div>
@stop

@push('js')
    <script nonce="{{ csrf_token() }}">
        (function () {
            var back = @json($back);

            if (! window.opener && back) {
                // This browser had no second tab to open, so the page itself is gone.
                window.location.replace(back);
                return;
            }

            if ('BroadcastChannel' in window) {
                new BroadcastChannel('snipeit-session').postMessage('signed-in');
            }
            // Give the message time to leave before this tab goes.
            window.setTimeout(function () {
                window.close();
            }, 500);
        })();
    </script>
@endpush
