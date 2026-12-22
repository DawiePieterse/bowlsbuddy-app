@extends('layouts.app', ['title' => "Too many tries", 'narrow' => true])

@section('content')
    <div class="page-header">
        <h1>Too many tries</h1>
        <p>Please wait a minute and try again.</p>
    </div>

    <a class="button" href="{{ route('home') }}">Back to the greens</a>
@endsection
