@php use App\Support\Jalali; @endphp
{{--
    نمودارِ میله‌ایِ افقی از راست. SVG است، نه خانه‌ی جدول: mPDF پهنای خانه‌ی خالی را نصف‌نصف می‌کند و میله با عددش نمی‌خواند.
    عددِ هر ردیف کنارِ میله نوشته می‌شود، پس چاپِ سیاه‌وسفید هم خوانده می‌شود.

    `$bars`: label، total و (اختیاری) paid
--}}
@php($split = isset($bars[0]['paid']))
@php($max = max(1, max(array_column($bars, 'total'))))
<table class="items">
    <thead><tr>
        <th style="width:24%">{{ $first }}</th>
        <th style="width:42%">
            @if ($split)
                <svg width="8" height="8" viewBox="0 0 8 8"><rect x="0" y="0" width="8" height="8" fill="#7fe0c0" /></svg> پرداخت‌شده
                &nbsp; <svg width="8" height="8" viewBox="0 0 8 8"><rect x="0" y="0" width="8" height="8" fill="#cbd5e1" /></svg> مانده
            @endif
        </th>
        @if ($split)<th class="num" style="width:15%">پرداخت‌شده</th>@endif
        <th class="num" style="width:{{ $split ? 19 : 34 }}%">{{ $split ? 'مبلغ کل' : 'مبلغ' }}</th>
    </tr></thead>
    @foreach ($bars as $bar)
        @php($full = round($bar['total'] / $max * 280, 1))
        @php($done = $split ? round($bar['paid'] / $max * 280, 1) : $full)
        <tr>
            <td class="{{ $loop->even ? 'alt' : '' }}">{{ $bar['label'] }}</td>
            <td class="{{ $loop->even ? 'alt' : '' }}">
                <svg width="280" height="10" viewBox="0 0 280 10">
                    @if ($full > 0)<rect x="{{ 280 - $full }}" y="0" rx="2" width="{{ $full }}" height="10" fill="#cbd5e1" />@endif
                    @if ($done > 0)<rect x="{{ 280 - $done }}" y="0" rx="2" width="{{ $done }}" height="10" fill="#12936f" />@endif
                </svg>
            </td>
            @if ($split)<td class="num {{ $loop->even ? 'alt' : '' }}">{{ Jalali::money($bar['paid']) }}</td>@endif
            <td class="num strong {{ $loop->even ? 'alt' : '' }}">{{ Jalali::money($bar['total']) }}</td>
        </tr>
    @endforeach
</table>
