@extends('layouts.app', ['title' => "This page was open too long", 'narrow' => true])

@section('content')
    <div class="page-header">
        <h1>This page was open too long</h1>
        <p>Nothing was saved. Go back, reload the page and try again.</p>
    </div>

    <a class="button" href="{{ route('home') }}">Back to the greens</a>
@endsection
