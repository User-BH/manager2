@php use App\Support\DonutSvg; use App\Support\Jalali; @endphp
@extends('pdf.layout', ['complexName' => $complex->name, 'complexAddress' => $complex->address])

{{-- گزارشِ هزینه‌ها یا درآمدها (۱۶/۹؛ ظاهرِ تازه: «جزئیات ۳») — همان اعدادِ صفحه و Excel (`Ledger::report`) --}}
@section('title', 'گزارش '.$report['title'].($owner ? ' واحد' : ''))
@section('doc-type', 'گزارش '.$report['title'].($owner ? ' واحد' : ''))
@section('doc-meta')
    <div class="sub">{{ $report['rangeLabel'] }}{{ $owner ? ' — '.$owner : '' }}</div>
    <div class="sub">همه‌ی مبلغ‌ها به {{ $report['currency'] }}</div>
@endsection

@section('content')
    <table class="kpis"><tr>
        <td style="width:33%"><span class="kpi-label">تعداد</span><br><span class="kpi-value">{{ Jalali::digits($report['count']) }}</span></td>
        <td style="width:33%"><span class="kpi-label">جمع</span><br><span class="kpi-value">{{ Jalali::money($report['total']) }}</span></td>
        <td style="width:33%"><span class="kpi-label">میانگین هر ماه</span><br><span class="kpi-value">{{ Jalali::money($report['average']) }}</span></td>
    </tr></table>

    @if ($report['rows'] === [])
        <p class="note">در این بازه چیزی ثبت نشده است.</p>
    @else
        <div class="section">
            <h2>به تفکیک دسته</h2>
            @include('pdf.parts.donut', ['slices' => DonutSvg::slices($report['types']), 'first' => 'دسته', 'second' => 'تعداد'])
        </div>

        @if (count($report['months']) > 1)
            <div class="section">
                <h2>ماه به ماه</h2>
                @include('pdf.parts.bars', ['bars' => $report['months'], 'first' => 'ماه'])
            </div>
        @endif

        <div class="section">
            <h2>جزئیات</h2>
            <table class="items">
                <thead><tr><th style="width:12%">تاریخ</th><th style="width:22%">نام</th><th style="width:18%">دسته</th><th>توضیحات</th><th class="num" style="width:17%">مبلغ</th></tr></thead>
                @foreach ($report['rows'] as $row)
                    @php($alt = $loop->even ? 'alt' : '')
                    <tr>
                        <td class="{{ $alt }}">{{ $row['date'] ?? '—' }}</td><td class="strong {{ $alt }}">{{ $row['title'] }}</td><td class="{{ $alt }}">{{ $row['typeLabel'] }}</td>
                        <td class="{{ $alt }}">{{ $row['description'] ?? '—' }}</td><td class="num {{ $alt }}">{{ Jalali::money($row['amount']) }}</td>
                    </tr>
                @endforeach
                @unless ($report['truncated'])
                    <tr><td class="sum" colspan="4">جمع</td><td class="sum num">{{ Jalali::money($report['total']) }}</td></tr>
                @endunless
            </table>
            @if ($report['truncated'])<p class="note">ردیف‌ها به سقف گزارش رسید؛ جمع‌های بالای گزارش کامل‌اند. برای دیدن همه‌ی ردیف‌ها بازه را کوتاه‌تر کنید.</p>@endif
        </div>
    @endif
@endsection
