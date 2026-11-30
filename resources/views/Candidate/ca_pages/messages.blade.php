@extends('Candidate.master')

@section('content')
    <section class="site-section candidate-messaging-section" aria-label="Hộp thư ứng viên">
        <div class="container">
            @include('shared.messaging-inbox', ['routePrefix' => 'candidate.messages'])
        </div>
    </section>
@endsection
