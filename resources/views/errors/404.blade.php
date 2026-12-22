@extends('layouts.app', ['title' => "Page not found", 'narrow' => true])

@section('content')
    <div class="page-header">
        <h1>Page not found</h1>
        <p>This page does not exist, or it has moved.</p>
    </div>

    <a class="button" href="{{ route('home') }}">Back to the greens</a>
@endsection
