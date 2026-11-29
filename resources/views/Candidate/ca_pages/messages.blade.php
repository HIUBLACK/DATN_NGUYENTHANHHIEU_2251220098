@extends('Candidate.master')

@section('content')
    <section class="site-section">
        <div class="container">
            @include('shared.messaging-inbox', ['routePrefix' => 'candidate.messages'])
        </div>
    </section>
@endsection
