@extends('Candidate.master')

@section('content')
    <section class="site-section candidate-account-page recommendation-page">
        <div class="container">
            @include('Candidate.recommendation-results')
        </div>
    </section>
@endsection
