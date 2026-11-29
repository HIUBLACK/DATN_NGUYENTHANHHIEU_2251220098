@extends('employer.layout')

@section('content')
    @include('shared.messaging-inbox', ['routePrefix' => 'recruiter.messages'])
@endsection
