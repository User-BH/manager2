@php use App\Support\Jalali; @endphp
@extends('pdf.layout', ['complexName' => $complex->name, 'complexAddress' => $complex->address])

{{-- خلاصه‌ی بسته‌ی خروجیِ واحد (۱۴/۱۱). فقط داده‌ی خودِ حساب؛ جزئیاتِ کامل در data.json است. --}}
@section('content')
    <h2>خلاصه‌ی خروجیِ اطلاعات</h2>
    <p>{{ $user->name }} — {{ Jalali::dateTime(now()) }}</p>

    <h3>واحدها</h3>
    <table>
        <thead><tr><th>شماره</th><th>طبقه</th><th>متراژ</th></tr></thead>
        <tbody>
            @foreach ($data['units'] as $unit)
                <tr><td>{{ $unit['unit_number'] }}</td><td>{{ $unit['floor'] }}</td><td>{{ $unit['area'] }}</td></tr>
            @endforeach
        </tbody>
    </table>

    <h3>صورت‌حساب‌ها</h3>
    <table>
        <thead><tr><th>دوره</th><th>مبلغ</th><th>پرداخت‌شده</th><th>وضعیت</th></tr></thead>
        <tbody>
            @foreach (array_slice($data['bills'], 0, 200) as $bill)
                <tr>
                    <td>{{ Jalali::periodLabel($bill['period']) }}</td>
                    <td>{{ Jalali::money($bill['total_amount']) }}</td>
                    <td>{{ Jalali::money($bill['paid_amount']) }}</td>
                    <td>{{ $bill['status'] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <h3>شمارِ ردیف‌های بسته</h3>
    <table>
        <tbody>
            <tr><td>پرداخت‌ها</td><td>{{ Jalali::digits(count($data['payments'])) }}</td></tr>
            <tr><td>اطلاعیه‌ها</td><td>{{ Jalali::digits(count($data['announcements'])) }}</td></tr>
            <tr><td>تیکت‌ها</td><td>{{ Jalali::digits(count($data['support_tickets'])) }}</td></tr>
            <tr><td>خسارات و حوادث</td><td>{{ Jalali::digits(count($data['incidents'])) }}</td></tr>
            <tr><td>قراردادها</td><td>{{ Jalali::digits(count($data['contracts'])) }}</td></tr>
            <tr><td>صورت‌جلسات</td><td>{{ Jalali::digits(count($data['meeting_minutes'])) }}</td></tr>
        </tbody>
    </table>
@endsection
