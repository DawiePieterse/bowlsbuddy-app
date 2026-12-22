@use('App\Services\DisplacedBookings')
@php($reservation = $booking->reservations->first())
<div @class(['booking-row', 'is-cancelled' => $booking->status === 'cancelled', 'is-next' => $isNext])>
    <div class="day" aria-hidden="true">
        <b>{{ $reservation?->date->format('j') }}</b>
        <small>{{ $reservation?->date->format('M') }}</small>
    </div>
    <div class="details {{ $booking->status === 'cancelled' ? 'cancelled' : '' }}">
        @if ($isNext)<div class="next-label">Your next game</div>@endif
        <div class="when">{{ $reservation?->date->format('D j M Y') }}</div>
        <div class="muted">
            {{ substr($reservation?->time_start ?? '', 0, 5) }}&ndash;{{ substr($reservation?->time_end ?? '', 0, 5) }}
            &middot; Rink {{ $booking->rink?->name }}@if ($booking->playerNames()), with {{ implode(', ', $booking->playerNames()) }}@endif
            @if ($booking->status === 'cancelled') &middot; cancelled{{ ($closure = $booking->meta(DisplacedBookings::REASON)) ? ' because '.$closure : '' }} @endif
        </div>
    </div>
    @if ($canCancel)
        <form method="POST" action="{{ route('bookings.cancel', $booking) }}"
              onsubmit="return confirm('Cancel this booking?');">
            @csrf
            <button type="submit" class="subtle small warn">Cancel</button>
        </form>
    @endif
</div>
