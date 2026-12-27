@php use App\Support\DonutSvg; use App\Support\Jalali; @endphp
{{-- دایره‌ی سهم‌ها کنارِ جدولِ همان عددها. `$slices`: خروجیِ `DonutSvg::slices` یا همان شکل --}}
<table style="width:100%"><tr>
    <td style="width:68%;vertical-align:middle">
        <table class="items">
            <thead><tr><th style="width:14px"></th><th>{{ $first }}</th><th>{{ $second }}</th><th class="num">سهم</th><th class="num">مبلغ</th></tr></thead>
            @foreach ($slices as $slice)
                <tr>
                    <td><svg width="10" height="10" viewBox="0 0 10 10"><rect x="0" y="0" width="10" height="10" fill="{{ $slice['color'] }}" /></svg></td>
                    <td class="strong">{{ $slice['label'] }}</td>
                    <td>{{ isset($slice['count']) ? Jalali::digits($slice['count']) : '—' }}</td>
                    <td class="num">{{ Jalali::digits($slice['percent']) }}٪</td>
                    <td class="num">{{ Jalali::money($slice['total']) }}</td>
                </tr>
            @endforeach
        </table>
    </td>
    <td style="width:32%;text-align:center;vertical-align:middle">{!! DonutSvg::render($slices, 140) !!}</td>
</tr></table>
