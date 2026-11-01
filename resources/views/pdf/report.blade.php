@php use App\Support\Jalali; @endphp
@extends('pdf.layout', ['complexName' => $complex->name, 'complexAddress' => $complex->address])

{{--
    گزارشِ مرکزِ گزارش (۱۴/۳؛ سندِ مدیر ۱۷.۴) — همان ردیف‌ها، فیلترها و جمع‌هایی که صفحه و Excel از `ReportCenter` می‌گیرند.
--}}
@section('title', $report['title'])
@section('doc-type', 'گزارشِ '.$report['title'])
@section('doc-meta')
    <div class="muted">از {{ Jalali::date($from) }} تا {{ Jalali::date($to) }}</div>
@endsection

@section('content')
    @if ($report['rows'] === [])
        <p class="muted">در این بازه ردیفی نیست.</p>
    @else
        <table class="items">
            <tr>
                @foreach ($report['columns'] as $column)
                    <th>{{ $column }}</th>
                @endforeach
            </tr>
            @foreach ($report['rows'] as $row)
                <tr>
                    @foreach ($row as $cell)
                        <td class="{{ is_float($cell) || is_int($cell) ? 'num' : '' }}">
                            {{ is_float($cell) ? Jalali::money($cell) : ($cell ?? '—') }}
                        </td>
                    @endforeach
                </tr>
            @endforeach
        </table>
    @endif

    <div class="section">
        @foreach ($report['totals'] as $key => $value)
            <div>
                <strong>{{ ['total' => 'جمع', 'count' => 'تعداد', 'opening' => 'مانده‌ی آغاز', 'in' => 'جمعِ ورودی', 'out' => 'جمعِ خروجی', 'closing' => 'مانده‌ی پایان'][$key] ?? $key }}:</strong>
                {{ $key === 'count' ? Jalali::digits((int) $value) : Jalali::money($value) }}
            </div>
        @endforeach
        @if ($report['truncated'])
            <p class="muted">ردیف‌ها به سقفِ گزارش رسید؛ بازه را کوتاه‌تر کنید.</p>
        @endif
    </div>
@endsection
