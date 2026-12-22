<x-filament-panels::page>
    <x-filament::section>
        <ul class="bb-list">
            @forelse ($this->greens() as $green => $row)
                <li>
                    <div class="bb-who">
                        <strong>Green {{ $green }}</strong>
                        <div class="bb-muted bb-small">{{ $row['rinks'] }}</div>
                        <div class="bb-muted bb-small">{{ $row['bookings'] }} {{ \Illuminate\Support\Str::plural('booking', $row['bookings']) }}</div>
                    </div>
                    <x-filament::badge :color="$row['hidden'] ? 'gray' : 'success'">{{ $row['hidden'] ? 'Hidden' : 'Shown to members' }}</x-filament::badge>
                </li>
            @empty
                <li class="bb-muted">No greens yet. Add one above.</li>
            @endforelse
        </ul>
    </x-filament::section>

    <p class="bb-muted bb-small">
        Playing times and capacity for individual rinks are edited on the Rinks page. Deleting is
        only possible while a green has no bookings; hide it instead to keep the club's history.
    </p>
</x-filament-panels::page>
