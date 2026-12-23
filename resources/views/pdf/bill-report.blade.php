@php use App\Services\Finance\BillReport; use App\Support\Jalali; @endphp
@extends('pdf.layout', ['complexName' => $complex->name, 'complexAddress' => $complex->address])

{{--
    گزارشِ قبوض (۱۶/۸) — همان اعدادِ صفحه و Excel (`BillReport`).

    نمودارها SVG اند، نه خانه‌ی جدول: mPDF پهنای خانه‌ی خالی را نصف‌نصف می‌کند و میله با عددش نمی‌خواند. یک رنگ برای «پرداخت‌شده» روی زمینه‌ی
    خاکستریِ «مانده»، و عددِ هر ردیف کنارش — پس چاپِ سیاه‌وسفید هم خوانده می‌شود.
--}}
@section('title', 'گزارش '.$report['title'])
@section('doc-type', 'گزارش '.$report['title'])
@section('doc-meta')
    <div class="muted">{{ $report['rangeLabel'] }} — مبالغ به {{ $report['currency'] }}</div>
@endsection

@section('content')
    <table class="items">
        <tr><th>تعداد</th><th>صادرشده</th><th>پرداخت‌شده</th><th>مانده</th><th>جریمه</th></tr>
        <tr>
            <td>{{ Jalali::digits($report['totals']['count']) }}</td>
            <td>{{ Jalali::money($report['totals']['billed']) }}</td>
            <td>{{ Jalali::money($report['totals']['paid']) }}</td>
            <td>{{ Jalali::money($report['totals']['remaining']) }}</td>
            <td>{{ Jalali::money($report['totals']['penalty']) }}</td>
        </tr>
    </table>

    @if ($report['rows'] === [])
        <p class="muted">در این بازه قبضی نیست.</p>
    @else
        <div class="section">
            <h2>وضعیت پرداخت</h2>
            <table class="items">
                @foreach ($report['statuses'] as $status)
                    <tr>
                        <td style="width:30%">{{ $status['label'] }}</td>
                        <td>{{ Jalali::digits($status['count']) }} قبض ({{ Jalali::digits((int) round($status['count'] / max(1, $report['totals']['count']) * 100)) }}٪)</td>
                        <td class="num">{{ Jalali::money($status['amount']) }}</td>
                    </tr>
                @endforeach
            </table>
        </div>

        @foreach (['units' => 'سهم هر واحد', 'months' => 'ماه به ماه', 'bills' => 'قبض‌ها'] as $key => $heading)
            @continue($key === 'months' && count($report['months']) < 2)
            @php($max = max(1, max(array_column($report[$key], 'total'))))
            <div class="section">
                <h2>{{ $heading }} <span class="muted">(رنگی: پرداخت‌شده، خاکستری: مانده)</span></h2>
                <table style="width:100%">
                    @foreach ($report[$key] as $bar)
                        @php($paid = round($bar['paid'] / $max * 340, 1))
                        @php($rest = round(($bar['total'] - $bar['paid']) / $max * 340, 1))
                        <tr>
                            <td style="width:26%;font-size:10px">{{ $bar['label'] }}</td>
                            <td style="width:52%">
                                {{-- از راست پر می‌شود، مثلِ خودِ سطر --}}
                                <svg width="340" height="9" viewBox="0 0 340 9">
                                    @if ($rest > 0)<rect x="{{ 340 - $paid - $rest }}" y="0" width="{{ $rest }}" height="9" fill="#cbd5e1" />@endif
                                    @if ($paid > 0)<rect x="{{ 340 - $paid }}" y="0" width="{{ $paid }}" height="9" fill="#0f6e56" />@endif
                                </svg>
                            </td>
                            <td class="num" style="width:22%;font-size:10px">{{ Jalali::money($bar['paid']) }} از {{ Jalali::money($bar['total']) }}</td>
                        </tr>
                    @endforeach
                </table>
            </div>
        @endforeach

        <div class="section">
            <h2>جزئیات</h2>
            <table class="items" style="font-size:9px">
                <thead><tr>
                    @foreach (BillReport::COLUMNS as $column)<th style="font-size:9px;padding:4px">{{ $column }}</th>@endforeach
                </tr></thead>
                @foreach (BillReport::table($report) as $row)
                    <tr>
                        @foreach ($row as $cell)
                            <td style="padding:4px">{{ is_float($cell) ? Jalali::money($cell) : ($cell ?? '—') }}</td>
                        @endforeach
                    </tr>
                @endforeach
            </table>
            @if ($report['truncated'])<p class="muted">ردیف‌ها به سقفِ گزارش رسید؛ بازه را کوتاه‌تر کنید.</p>@endif
        </div>
    @endif
@endsection
