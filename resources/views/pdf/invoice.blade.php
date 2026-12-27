@php use App\Enums\BillStatus; use App\Services\Finance\BillReport; use App\Support\Jalali; use App\Support\PersianWords; @endphp
@extends('pdf.layout', ['complexName' => $bill->complex->name, 'complexAddress' => $bill->complex->address, 'footerName' => 'bill'.$bill->id])

{{-- فاکتورِ یک قبض؛ تکی یا یک صفحه از فایلِ «فاکتورِ همه‌ی واحدها» (`BuildBillsBundleJob`) --}}
@php($currency = $bill->complex->currencyLabel())
@php($tag = match ($bill->status) { BillStatus::Paid => 'tag-ok', BillStatus::Unpaid => 'tag-bad', BillStatus::Void => '', default => 'tag-warn' })
@section('title', 'فاکتور '.$bill->name())
@section('doc-type', 'فاکتور '.$bill->name())
@section('doc-meta')
    <div class="sub">{{ Jalali::periodLabel($bill->period) }} · شماره‌ی فاکتور {{ $bill->id }}</div>
@endsection
@section('footer', 'فاکتور شماره‌ی '.$bill->id)

@section('content')
    <table class="meta">
        <tr>
            <td class="label">واحد</td><td class="strong">{{ $bill->unit->unit_number }}@if ($bill->unit->floor !== null) ({{ $bill->unit->floor == 0 ? 'همکف' : 'طبقه‌ی '.$bill->unit->floor }})@endif</td>
            <td class="label">پرداخت‌کننده</td><td class="strong">{{ $payer ?? '—' }}@if ($bill->responsibleLabel()) ({{ $bill->responsibleLabel() }})@endif</td>
        </tr>
        <tr>
            <td class="label">تاریخ صدور</td><td>{{ Jalali::date($bill->issued_at ?? $bill->created_at) }}</td>
            <td class="label">مهلت پرداخت</td><td>{{ $bill->due_date ? Jalali::date($bill->due_date) : '—' }}</td>
        </tr>
        <tr>
            <td class="label">متراژ</td><td>{{ $bill->unit->area > 0 ? Jalali::quantity($bill->unit->area).' متر مربع' : '—' }}</td>
            <td class="label">وضعیت</td><td><span class="tag {{ $tag }}">&nbsp; {{ $bill->status->label() }} &nbsp;</span></td>
        </tr>
    </table>

    <table class="items">
        <thead>
            <tr><th style="width:8%">ردیف</th><th>شرح</th><th style="width:28%">مبنای محاسبه</th><th style="width:14%">بر عهده‌ی</th><th class="num" style="width:20%">مبلغ ({{ $currency }})</th></tr>
        </thead>
        @foreach ($bill->breakdown ?? [] as $item)
            <tr>
                <td>{{ $loop->iteration }}</td>
                {{-- قبضِ امروزی یک ردیف دارد و برچسبش مبنای تقسیم است؛ قبضِ قدیمی ریزِ چند قاعده --}}
                <td class="strong">{{ $bill->batch ? $bill->name() : $item['label'] }}</td>
                <td>{{ $bill->batch ? $item['label'] : '—' }}</td>
                <td>{{ $item['category'] === 'owner' ? 'مالک' : 'مستأجر' }}</td>
                <td class="num">{{ Jalali::money($item['amount']) }}</td>
            </tr>
        @endforeach
        @if ($bill->penalty_amount > 0)
            <tr><td>{{ count($bill->breakdown ?? []) + 1 }}</td><td class="strong">جریمه‌ی دیرکرد</td><td>—</td><td>—</td><td class="num">{{ Jalali::money($bill->penalty_amount) }}</td></tr>
        @endif
        <tr><td class="sum" colspan="4">جمع فاکتور</td><td class="sum num">{{ Jalali::money($bill->total_amount) }}</td></tr>
    </table>

    @if ($bill->batch?->description)
        <div class="note">{!! nl2br(e($bill->batch->description)) !!}</div>
    @endif

    @if ($bill->settledPayments->isNotEmpty())
        <div class="section">
            <h2>پرداخت‌ها</h2>
            <table class="items">
                <thead><tr><th>زمان پرداخت</th><th>نوع پرداخت</th><th>شناسه‌ی پیگیری</th><th class="num">مبلغ ({{ $currency }})</th></tr></thead>
                @foreach ($bill->settledPayments as $payment)
                    <tr>
                        <td>{{ $payment->paid_at ? Jalali::dateTime($payment->paid_at) : '—' }}</td>
                        <td>{{ $payment->method->label() }}</td>
                        <td dir="ltr" style="text-align:right">{{ $payment->tracking_code ?? $payment->ref_id ?? '—' }}</td>
                        <td class="num">{{ Jalali::money($payment->pivot->amount) }}</td>
                    </tr>
                @endforeach
            </table>
        </div>
    @endif

    <table class="totals">
        <tr><td>جمع فاکتور</td><td class="num">{{ Jalali::money($bill->total_amount) }} {{ $currency }}</td></tr>
        <tr><td>پرداخت‌شده</td><td class="num">{{ Jalali::money($bill->paid_amount) }} {{ $currency }}</td></tr>
        <tr><td class="grand">مانده‌ی قابل پرداخت</td><td class="grand num">{{ Jalali::money($bill->remaining()) }} {{ $currency }}</td></tr>
    </table>
    <p class="note">
        @if ($bill->remaining() > 0)مانده به حروف: <b>{{ PersianWords::of((int) round($bill->remaining())) }} {{ $currency }}</b>
        @else این فاکتور کامل پرداخت شده است.@endif
    </p>
@endsection
