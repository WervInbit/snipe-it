@extends('layouts/default')
@section('title', trans('identifiers.results'))
@section('content')
    <div class="box box-default">
        <div class="box-header"><strong>{{ $value }}</strong> ({{ $results->total() }})</div>
        <div class="list-group">
            @forelse ($results as $item)
                <a class="list-group-item" href="{{ $item['url'] }}" style="overflow-wrap:anywhere">
                    <strong>{{ $item['tag'] }}</strong> &middot; {{ $item['serial'] }}
                    <br><small>{{ trans('general.'.$item['type']) }} &middot; {{ $item['model'] }} &middot; {{ $item['status'] }}</small>
                </a>
            @empty
                <p class="list-group-item">{{ trans('identifiers.no_matches') }}</p>
            @endforelse
        </div>
        <div class="box-footer">{{ $results->links() }}</div>
    </div>
@endsection
