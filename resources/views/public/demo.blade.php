{{-- صفحه‌ی دمو (island) + داده‌ی ساخت‌یافته‌ی ویدیو. --}}
@extends('layouts.public')

@section('static')
    @include('public.static.demo')
@endsection

{{-- داده‌ی ساخت‌یافته‌ی ویدیو فقط وقتی خودِ ویدیو هست؛ وگرنه گوگل آن را نامعتبر می‌داند --}}
@if (is_file(public_path('videos/demo.mp4')))
    @push('head')
        <meta name="demo-video" content="1">
    @endpush
    @push('jsonld')
        @php
            $base = rtrim(config('app.url'), '/');
            $video = [
                '@context' => 'https://schema.org',
                '@type' => 'VideoObject',
                'name' => 'دموی پنل مدیریت ساختمان ساکنا',
                'description' => 'یک دور کامل داخل پنل ساکنا: داشبورد، صدور قبض و شارژ، پرداخت آنلاین، اطلاعیه‌ها و گزارش مالی.',
                'thumbnailUrl' => [$base.'/images/hero-building-night.webp'],
                'uploadDate' => date('c', (int) filemtime(public_path('videos/demo.mp4'))),
                'contentUrl' => $base.'/videos/demo.mp4',
                'inLanguage' => 'fa-IR',
                'publisher' => ['@id' => $base.'/#organization'],
            ];
        @endphp
        <script type="application/ld+json">{!! \App\Support\Json::forScript($video) !!}</script>
    @endpush
@endif
