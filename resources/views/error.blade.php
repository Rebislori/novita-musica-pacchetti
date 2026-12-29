@extends('layouts.page')

@section('content')
    <h1>{{ $title }}</h1>
    <p>{{ $help }}</p>
    <p><a href="{{ route('home') }}">{{ __('errors.home') }}</a></p>
@endsection
