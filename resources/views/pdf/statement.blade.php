@php use App\Support\Jalali; @endphp
@extends('pdf.layout', ['complexName' => $complex->name, 'complexAddress' => $complex->address])

{{-- تسویه‌حسابِ یک واحد، برای تخلیه یا فروش --}}
@php($currency = $complex->currencyLabel())
@section('title', 'تسویه‌حساب واحد '.$unit->unit_number)
@section('doc-type', 'تسویه‌حساب واحد '.$unit->unit_number)
@section('doc-meta')
    <div class="sub">همه‌ی مبلغ‌ها به {{ $currency }}</div>
@endsection

@section('content')
    <table class="meta">
        <tr><td class="label">طبقه</td><td>{{ $unit->floor === null ? '—' : ($unit->floor == 0 ? 'همکف' : $unit->floor) }}</td><td class="label">متراژ</td><td>{{ Jalali::quantity($unit->area) }} متر مربع</td></tr>
        <tr><td class="label">مالک</td><td>{{ $unit->owners->pluck('name')->join('، ') ?: '—' }}</td><td class="label">مستأجر</td><td>{{ $unit->tenants->pluck('name')->join('، ') ?: '—' }}</td></tr>
    </table>

    <h2>صورت‌حساب‌ها</h2>
    <table class="items">
        <thead><tr><th>قبض</th><th>ماه</th><th class="num">مبلغ</th><th class="num">پرداخت‌شده</th><th class="num">مانده</th><th>وضعیت</th></tr></thead>
        @foreach ($bills as $bill)
            @php($alt = $loop->even ? 'alt' : '')
            <tr>
                <td class="strong {{ $alt }}">{{ $bill->name() }}</td>
                <td class="{{ $alt }}">{{ Jalali::periodLabel($bill->period) }}</td>
                <td class="num {{ $alt }}">{{ Jalali::money($bill->total_amount) }}</td>
                <td class="num {{ $alt }}">{{ Jalali::money($bill->paid_amount) }}</td>
                <td class="num {{ $alt }}">{{ Jalali::money($bill->remaining()) }}</td>
                <td class="{{ $alt }}">{{ $bill->status->label() }}</td>
            </tr>
        @endforeach
    </table>

    <table class="totals"><tr><td class="grand">بدهی قابل تسویه</td><td class="grand num">{{ Jalali::money($totalDebt) }} {{ $currency }}</td></tr></table>
@endsection
