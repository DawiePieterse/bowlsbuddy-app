@extends('layouts.app', ['title' => 'My account', 'narrow' => true])

@section('content')
    <div class="page-header">
        <h1>My account</h1>
        <p>{{ auth()->user()->fullName() }}
            &middot; {{ auth()->user()->phone ? \App\Support\Phone::pretty(auth()->user()->phone) : auth()->user()->email }}</p>
    </div>

    <div class="card">
        <h2>Change cellphone number</h2>
        <p class="muted">The number you log in with.</p>
        <form method="POST" action="{{ route('account.phone') }}">
            @csrf
            @method('PUT')

            <label for="current_password_phone">Current password</label>
            <input id="current_password_phone" type="password" name="current_password" required autocomplete="current-password" @if ($errors->phone->any()) autofocus @endif>
            @error('current_password', 'phone') <div class="error">{{ $message }}</div> @enderror

            <label for="phone">New cellphone number (WhatsApp)</label>
            <input id="phone" type="tel" name="phone" inputmode="tel" placeholder="082 123 4567"
                   value="{{ old('phone', \App\Support\Phone::pretty(auth()->user()->phone)) }}" required>
            @error('phone', 'phone') <div class="error">{{ $message }}</div> @enderror

            <button type="submit">Change number</button>
        </form>
    </div>

    <div class="card">
        <h2>Change password</h2>
        <p class="muted">Use at least 8 characters.</p>
        <form method="POST" action="{{ route('account.password') }}">
            @csrf
            @method('PUT')

            <label for="current_password_pw">Current password</label>
            <input id="current_password_pw" type="password" name="current_password" required autocomplete="current-password" @if ($errors->password->any()) autofocus @endif>
            @error('current_password', 'password') <div class="error">{{ $message }}</div> @enderror

            <label for="password">New password</label>
            <input id="password" type="password" name="password" required autocomplete="new-password">
            @error('password', 'password') <div class="error">{{ $message }}</div> @enderror

            <label for="password_confirmation">New password again</label>
            <input id="password_confirmation" type="password" name="password_confirmation" required autocomplete="new-password">

            <button type="submit">Change password</button>
        </form>
    </div>

    <div class="card">
        <h2>My data</h2>
        <p class="muted">Download everything we store about you as a file.</p>
        <a class="button subtle" href="{{ route('account.data') }}">{{ svg('heroicon-o-arrow-down-tray', 'icon') }}Download my data</a>
    </div>

    <div class="card danger-zone">
        <h2>Delete my account</h2>
        <p class="muted">This removes your account, bookings and payment history for good.</p>
        <form method="POST" action="{{ route('account.destroy') }}"
              onsubmit="return confirm('Delete your account and all your bookings? This cannot be undone.');">
            @csrf
            @method('DELETE')

            <label for="current_password_delete">Current password</label>
            <input id="current_password_delete" type="password" name="current_password" required autocomplete="current-password" @if ($errors->delete->any()) autofocus @endif>
            @error('current_password', 'delete') <div class="error">{{ $message }}</div> @enderror

            <button type="submit" class="danger">Delete my account</button>
        </form>
    </div>
@endsection
