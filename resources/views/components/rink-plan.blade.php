@props(['rink'])
@use('App\Services\GreenService')
{{-- Where a rink lies on its green: every rink as a numbered lane, this one lit with a jack on it. --}}
<div class="rink-plan" aria-hidden="true">
    @foreach (app(GreenService::class)->greens()[$rink->green()] ?? [] as $lane)
        <span @class(['lane', 'is-here' => $lane->sid === $rink->sid])><b>{{ \Illuminate\Support\Str::after($lane->name, '-') }}</b></span>
    @endforeach
</div>
