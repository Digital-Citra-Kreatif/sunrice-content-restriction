@extends(\Sunrice\Account\View\Layout::site())
@include(\Sunrice\Account\View\Layout::view('partials.push-styles'))

@push('head')
    <meta name="robots" content="noindex">
@endpush

@section('content')
    <article class="content-restricted">
        <h1 class="content-restricted__title">{{ $title }}</h1>
        @foreach ($previewParagraphs as $paragraph)
            <p class="content-restricted__preview">{{ $paragraph }}</p>
        @endforeach
        @include('content-restriction::paywall', ['inline' => false])
    </article>
@endsection
