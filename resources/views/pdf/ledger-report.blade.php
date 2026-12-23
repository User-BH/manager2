@php use App\Support\DonutSvg; use App\Support\Jalali; @endphp
@extends('pdf.layout', ['complexName' => $complex->name, 'complexAddress' => $complex->address])

{{-- گزارشِ هزینه‌ها یا درآمدها (۱۶/۹) — همان اعدادِ صفحه و Excel (`Ledger::report`) --}}
@section('title', 'گزارش '.$report['title'])
@section('doc-type', 'گزارش '.$report['title'].($owner ? ' واحد' : ''))
@section('doc-meta')
    <div class="muted">{{ $report['rangeLabel'] }} — مبالغ به {{ $report['currency'] }}{{ $owner ? ' — '.$owner : '' }}</div>
@endsection

@section('content')
    <table class="items">
        <tr><th>تعداد</th><th>جمع</th><th>میانگین هر ماه</th></tr>
        <tr>
            <td>{{ Jalali::digits($report['count']) }}</td>
            <td>{{ Jalali::money($report['total']) }}</td>
            <td>{{ Jalali::money($report['average']) }}</td>
        </tr>
    </table>

    @if ($report['rows'] === [])
        <p class="muted">در این بازه چیزی ثبت نشده است.</p>
    @else
        @php($slices = DonutSvg::slices($report['types']))
        <div class="section">
            <h2>به تفکیک دسته</h2>
            <table style="width:100%"><tr>
                <td style="width:62%;vertical-align:middle">
                    <table class="items">
                        @foreach ($slices as $slice)
                            <tr>
                                <td style="width:14px"><svg width="10" height="10" viewBox="0 0 10 10"><rect x="0" y="0" width="10" height="10" fill="{{ $slice['color'] }}" /></svg></td>
                                <td>{{ $slice['label'] }}</td>
                                <td>{{ Jalali::digits($slice['percent']) }}٪</td>
                                <td class="num">{{ Jalali::money($slice['total']) }}</td>
                            </tr>
                        @endforeach
                    </table>
                </td>
                <td style="width:38%;text-align:center;vertical-align:middle">{!! DonutSvg::render($slices) !!}</td>
            </tr></table>
        </div>

        @if (count($report['months']) > 1)
            @php($max = max(1, max(array_column($report['months'], 'total'))))
            <div class="section">
                <h2>ماه به ماه</h2>
                <table style="width:100%">
                    @foreach ($report['months'] as $month)
                        @php($width = round($month['total'] / $max * 340, 1))
                        <tr>
                            <td style="width:26%;font-size:10px">{{ $month['label'] }}</td>
                            <td style="width:52%">
                                <svg width="340" height="9" viewBox="0 0 340 9">
                                    @if ($width > 0)<rect x="{{ 340 - $width }}" y="0" width="{{ $width }}" height="9" fill="#0f6e56" />@endif
                                </svg>
                            </td>
                            <td class="num" style="width:22%;font-size:10px">{{ Jalali::money($month['total']) }}</td>
                        </tr>
                    @endforeach
                </table>
            </div>
        @endif

        <div class="section">
            <h2>جزئیات</h2>
            <table class="items" style="font-size:10px">
                <thead><tr><th>تاریخ</th><th>نام</th><th>دسته</th><th>توضیحات</th><th class="num">مبلغ</th></tr></thead>
                @foreach ($report['rows'] as $row)
                    <tr>
                        <td>{{ $row['date'] ?? '—' }}</td><td>{{ $row['title'] }}</td><td>{{ $row['typeLabel'] }}</td>
                        <td>{{ $row['description'] ?? '—' }}</td><td class="num">{{ Jalali::money($row['amount']) }}</td>
                    </tr>
                @endforeach
            </table>
            @if ($report['truncated'])<p class="muted">ردیف‌ها به سقفِ گزارش رسید؛ بازه را کوتاه‌تر کنید.</p>@endif
        </div>
    @endif
@endsection
