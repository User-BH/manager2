{{-- متنِ صفحه‌ی پشتیبانی در HTML ِ سرور: همه‌ی پرسش و پاسخ‌های `support-topics.json` --}}
<h1>پشتیبانی و راهنمای ساکنا</h1>
<p>{{ config('seo.support.description') }}</p>
@foreach (\App\Support\PublicContent::supportTopics() as $topic)
    <section>
        <h2>{{ $topic['title'] }}</h2>
        @foreach ($topic['entries'] as $entry)
            <h3>{{ $entry['question'] }}</h3>
            <p>{{ \App\Support\PublicContent::plain($entry['answer']) }}</p>
        @endforeach
    </section>
@endforeach
@include('public.static.links')
