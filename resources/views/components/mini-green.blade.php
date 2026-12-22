@props(['rinks', 'direction' => null, 'closed' => false])
{{-- A green from above: a lane per rink, running in the day's direction of play, each lane the rink's day from
     start to end with a bowl on every booked slot. Decoration for sighted members; the text beside it says it all. --}}
<span @class(['mini-green', 'is-ew' => $direction === \App\Services\GreenService::DIRECTIONS['EW'], 'is-closed' => $closed]) aria-hidden="true">
    @foreach ($rinks as $slots)
        <span class="lane">@foreach ($slots as $state)<i class="s-{{ $state }}"></i>@endforeach</span>
    @endforeach
</span>
