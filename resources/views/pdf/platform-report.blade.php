@php use App\Support\Jalali; @endphp
@extends('pdf.layout')

@section('title', 'گزارش پلتفرم')
@section('doc-type', 'گزارش پلتفرم')
@section('doc-meta')
    <div class="sub">{{ $data['rangeLabel'] }}</div>
    <div class="sub">داده‌ی آزمایشی شمرده نشده است</div>
@endsection

@section('content')
    <table class="items">
        <thead><tr><th style="width:30%">شاخص</th><th class="num" style="width:24%">مقدار</th><th>تعریف</th></tr></thead>
        @foreach ($rows as $row)
            @php($alt = $loop->even ? 'alt' : '')
            <tr>
                <td class="strong {{ $alt }}">{{ $row[0] }}</td>
                <td class="num {{ $alt }}">{{ is_numeric($row[1]) ? Jalali::money($row[1]) : $row[1] }}</td>
                <td class="muted {{ $alt }}">{{ $row[2] }}</td>
            </tr>
        @endforeach
    </table>
@endsection
