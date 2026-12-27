@php use App\Services\Finance\BillReport; use App\Support\Jalali; @endphp
@extends('pdf.layout', ['complexName' => $complex->name, 'complexAddress' => $complex->address])

{{-- گزارشِ قبوض (۱۶/۸؛ ظاهرِ تازه: «جزئیات ۳») — همان اعدادِ صفحه و Excel (`BillReport`) --}}
@section('title', 'گزارش '.$report['title'])
@section('doc-type', 'گزارش '.$report['title'])
@section('doc-meta')
    <div class="sub">{{ $report['rangeLabel'] }}</div>
    <div class="sub">همه‌ی مبلغ‌ها به {{ $report['currency'] }}</div>
@endsection

@section('content')
    <table class="kpis"><tr>
        <td style="width:20%"><span class="kpi-label">تعداد</span><br><span class="kpi-value">{{ Jalali::digits($report['totals']['count']) }}</span></td>
        <td style="width:20%"><span class="kpi-label">صادرشده</span><br><span class="kpi-value">{{ Jalali::money($report['totals']['billed']) }}</span></td>
        <td style="width:20%"><span class="kpi-label">پرداخت‌شده</span><br><span class="kpi-value">{{ Jalali::money($report['totals']['paid']) }}</span></td>
        <td class="{{ $report['totals']['remaining'] > 0 ? 'danger' : '' }}" style="width:20%"><span class="kpi-label">مانده</span><br><span class="{{ $report['totals']['remaining'] > 0 ? 'kpi-bad' : 'kpi-value' }}">{{ Jalali::money($report['totals']['remaining']) }}</span></td>
        <td style="width:20%"><span class="kpi-label">جریمه‌ی دیرکرد</span><br><span class="kpi-value">{{ Jalali::money($report['totals']['penalty']) }}</span></td>
    </tr></table>

    @if ($report['rows'] === [])
        <p class="note">در این بازه چیزی صادر نشده است.</p>
    @else
        <div class="section">
            <h2>وضعیت پرداخت</h2>
            @include('pdf.parts.donut', ['slices' => BillReport::statusSlices($report), 'first' => 'وضعیت', 'second' => 'تعداد'])
        </div>

        @foreach (['units' => ['سهم هر واحد', 'واحد'], 'months' => ['ماه به ماه', 'ماه'], 'bills' => ['به تفکیک قبض', 'قبض']] as $key => [$heading, $first])
            @continue($key === 'months' && count($report['months']) < 2)
            <div class="section">
                <h2>{{ $heading }}</h2>
                @include('pdf.parts.bars', ['bars' => $report[$key], 'first' => $first])
            </div>
        @endforeach

        <pagebreak />
        <h2>جزئیات</h2>
        <table class="items dense">
            <thead><tr>
                @foreach (BillReport::COLUMNS as $i => $column)<th class="{{ $i >= 4 && $i <= 8 ? 'num' : '' }}">{{ $column }}</th>@endforeach
            </tr></thead>
            @foreach (BillReport::table($report) as $row)
                <tr>
                    @foreach ($row as $cell)
                        <td class="{{ is_float($cell) ? 'num' : '' }} {{ $loop->parent->even ? 'alt' : '' }}">{{ is_float($cell) ? Jalali::money($cell) : ($cell ?? '—') }}</td>
                    @endforeach
                </tr>
            @endforeach
            @unless ($report['truncated'])
                <tr>
                    <td class="sum" colspan="4">جمع</td>
                    @foreach ([$report['totals']['billed'] - $report['totals']['penalty'], $report['totals']['penalty'], $report['totals']['billed'], $report['totals']['paid'], $report['totals']['remaining']] as $sum)
                        <td class="sum num">{{ Jalali::money($sum) }}</td>
                    @endforeach
                    <td class="sum" colspan="3"></td>
                </tr>
            @endunless
        </table>
        @if ($report['truncated'])<p class="note">ردیف‌ها به سقف گزارش رسید؛ جمع‌های بالای گزارش کامل‌اند. برای دیدن همه‌ی ردیف‌ها بازه را کوتاه‌تر کنید.</p>@endif
    @endif
@endsection
