{{-- متنِ صفحه‌ی دمو در HTML ِ سرور: همان کارت‌ها و عکس‌های `demo.json` و `panel-tour.json` --}}
<h1>دموی ساکنا، سامانه‌ی مدیریت ساختمان</h1>
<p>{{ config('seo.demo.description') }}</p>
@foreach (\App\Support\PublicContent::demoCards() as $card)
    <article>
        <h2>{{ $card['title'] }}</h2>
        <p>{{ $card['description'] }}</p>
    </article>
@endforeach
@foreach (\App\Support\PublicContent::tour() as $item)
    <figure>
        <img src="/images/tour/{{ $item['image'] }}.webp" alt="{{ $item['title'] }} در داشبورد ساکنا" width="800" height="1000" loading="lazy">
        <figcaption>{{ $item['description'] }}</figcaption>
    </figure>
@endforeach
@include('public.static.links')
