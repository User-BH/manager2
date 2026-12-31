{{-- متنِ صفحه‌ی اصلی در HTML ِ سرور («جزئیات ۷»، بندِ ۱۰): همان محتوای React از همان فایل‌ها؛ با سوارشدنِ React جایش را می‌دهد --}}
<h1>ساکنا؛ مدیریت مجتمع مسکونی و تجاری، ساده، شفاف و یکپارچه</h1>
<p>{{ config('seo.home.description') }}</p>
@include('public.static.links')
<section>
    <h2>امکانات ساکنا برای مدیریت ساختمان</h2>
    @foreach (\App\Support\PublicContent::features() as $feature)
        <article>
            <h3>{{ $feature['title'] }}</h3>
            <p>{{ $feature['description'] }}</p>
        </article>
    @endforeach
</section>
<section>
    <h2>تور پنل ساکنا</h2>
    <ul>
        @foreach (\App\Support\PublicContent::tour() as $item)
            <li><strong>{{ $item['title'] }}</strong>: {{ $item['description'] }}</li>
        @endforeach
    </ul>
</section>
