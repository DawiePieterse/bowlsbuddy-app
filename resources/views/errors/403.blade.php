@extends('layouts.app', ['title' => "You can't open this page", 'narrow' => true])

@section('content')
    <div class="page-header">
        <h1>You can't open this page</h1>
        <p>Your account has no access to it. If you think it should, ask the Club Secretary.</p>
    </div>

    <a class="button" href="{{ route('home') }}">Back to the greens</a>
@endsection
