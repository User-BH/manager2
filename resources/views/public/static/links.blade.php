{{-- پیوندهای اصلیِ سایت با نامِ روشن: پایه‌ی «پیوندهای زیرِ نتیجه» (sitelinks) در گوگل --}}
<nav aria-label="بخش‌های سایت">
    <ul>
        @foreach (\App\Support\SiteLinks::all() as $link)
            <li><a href="{{ $link['path'] }}">{{ $link['title'] }}</a>: {{ $link['description'] }}</li>
        @endforeach
    </ul>
</nav>
