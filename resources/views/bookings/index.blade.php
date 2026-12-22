@extends('layouts.app', ['title' => 'My bookings', 'narrow' => true])

@section('content')
    <div class="page-header">
        <h1>My bookings</h1>
    </div>

    <div class="card">
        {{-- The next game comes first, on turf, then the others in the order they will be played --}}
        @if ($next)
            @include('bookings.row', ['booking' => $next, 'isNext' => true, 'canCancel' => $cancellable[$next->bid]])
        @endif

        @foreach ($upcoming->reject(fn ($booking) => $booking->is($next)) as $booking)
            @include('bookings.row', ['isNext' => false, 'canCancel' => $cancellable[$booking->bid]])
        @endforeach

        @if ($upcoming->isEmpty())
            <div class="empty">
                {{ svg('heroicon-o-calendar-days', 'icon') }}
                <p class="muted">You have no {{ $past->isEmpty() ? 'bookings yet' : 'games coming up' }}. Pick a slot from the <a href="{{ route('home') }}">greens overview</a>.</p>
            </div>
        @endif
    </div>

    @if ($past->isNotEmpty())
        <div class="card" id="past">
            <h2>Past games</h2>

            @foreach ($past as $booking)
                @include('bookings.row', ['isNext' => false, 'canCancel' => false])
            @endforeach

            @if ($past->hasPages())
                <p class="links">
                    @if ($past->previousPageUrl()) <a href="{{ $past->previousPageUrl() }}#past">Newer games</a> @endif
                    @if ($past->nextPageUrl()) <a href="{{ $past->nextPageUrl() }}#past">Older games</a> @endif
                </p>
            @endif
        </div>
    @endif
@endsection
