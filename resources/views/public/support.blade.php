{{-- صفحه‌ی پشتیبانی (island) + داده‌ی ساخت‌یافته‌ی پرسش‌های متداول. --}}
@extends('layouts.public')

@section('static')
    @include('public.static.support')
@endsection

@push('jsonld')
    @php
        /*
         * FAQPage از **همان** فایلی که صفحه نشان می‌دهد (مرحلهٔ ۷ · فاز ۴).
         *
         * 🔴 پیش از این پنج پرسش اینجا جدا نوشته شده بود که هیچ‌کدام روی صفحه
         * نبودند — و قاعده‌ی گوگل همین است که دادهٔ ساخت‌یافته باید همان محتوای
         * دیدنیِ صفحه باشد. چند ادعایش هم درست نبود («راه‌اندازیِ پنل رایگان
         * است»؛ مدیر با تهیه‌ی اشتراک مجتمع می‌سازد).
         */
        $faqPage = [
            '@context' => 'https://schema.org',
            '@type' => 'FAQPage',
            'mainEntity' => array_map(fn (array $entry) => [
                '@type' => 'Question',
                'name' => $entry['question'],
                'acceptedAnswer' => ['@type' => 'Answer', 'text' => \App\Support\PublicContent::plain($entry['answer'])],
            ], \App\Support\PublicContent::faq()),
        ];
    @endphp
    <script type="application/ld+json">{!! \App\Support\Json::forScript($faqPage) !!}</script>
@endpush
