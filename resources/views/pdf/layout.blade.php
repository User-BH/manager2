@php use App\Support\Jalali; @endphp
{{--
    قالبِ مشترکِ همه‌ی PDFها (R28؛ ظاهرِ تازه: «جزئیات ۳»، بندِ ۱۰).

    ─── چرا CSS درون‌خطی ──────────────────────────────────────────────────────
    mPDF فایلِ CSSِ بیرونی را از دیسک می‌خواند و مسیرها در استقرار فرق می‌کنند.

    ─── محدودیت‌های mPDF که این قالب با آن‌ها ساخته شده ───────────────────────
    - گوشه‌ی گرد و `inline-block` در خانه‌ی جدول کار نمی‌کند؛ کارت‌ها خانه‌ی جدول با لبه‌ی رنگی‌اند.
    - سبکِ `tr` به خانه‌ها نمی‌رسد؛ کلاس‌ها روی خودِ `td` اند.
    - رقم‌ها را `Pdf::html` فارسی می‌کند؛ این‌جا لازم نیست.
--}}
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="utf-8">
    <title>@yield('title')</title>
    <style>
        @page { margin: 12mm 12mm 18mm 12mm; margin-footer: 7mm; }

        body { font-family: vazirmatn; color: #1f2937; font-size: 11px; line-height: 1.7; }
        h2 { font-size: 13px; color: #085041; margin: 0 0 6px; }
        p { margin: 0 0 6px; }

        .band { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
        .band td { background-color: #0f6e56; color: #ffffff; padding: 12px 16px; vertical-align: middle; }
        .band .sub { color: #cfe6de; font-size: 10px; }
        .complex { font-size: 17px; font-weight: bold; }
        .doc-type { font-size: 15px; font-weight: bold; }

        .muted { color: #64748b; font-size: 10px; }
        .num { text-align: left; }
        .strong { font-weight: bold; color: #111827; }

        .kpis { width: 100%; border-collapse: separate; border-spacing: 5px 0; margin-bottom: 4px; }
        .kpis td { background-color: #f1f7f5; border-top: 3px solid #0f6e56; padding: 8px 10px; text-align: center; }
        .kpi-label { color: #475569; font-size: 10px; }
        .kpi-value { font-size: 14px; font-weight: bold; color: #085041; }
        .kpis td.danger { background-color: #fdf2f2; border-top-color: #b91c1c; }
        .kpi-bad { font-size: 14px; font-weight: bold; color: #b91c1c; }

        table.meta { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
        table.meta td { padding: 6px 10px; border: 1px solid #dfe7e4; }
        table.meta td.label { background-color: #f1f7f5; color: #475569; width: 17%; }

        table.items { width: 100%; border-collapse: collapse; }
        table.items th { background-color: #0f6e56; color: #ffffff; text-align: right; padding: 7px 8px; font-size: 10px; font-weight: bold; }
        table.items td { padding: 6px 8px; border-bottom: 1px solid #e2e8f0; }
        table.items td.alt { background-color: #f7faf9; }
        table.items th.num, table.items td.num { text-align: left; }
        table.items td.sum { background-color: #e3f0ec; border-top: 2px solid #0f6e56; font-weight: bold; color: #085041; }
        table.dense { font-size: 9px; }
        table.dense th { font-size: 9px; padding: 5px; }
        table.dense td { padding: 4px 5px; }

        table.totals { width: 58%; border-collapse: collapse; margin-top: 12px; }
        table.totals td { padding: 6px 10px; border-bottom: 1px solid #e2e8f0; }
        table.totals td.grand { background-color: #0f6e56; color: #ffffff; font-size: 13px; font-weight: bold; border: 0; }

        .tag { font-size: 10px; background-color: #e2e8f0; color: #334155; }
        .tag-owner { background-color: #dbeafe; color: #1e40af; }
        .tag-ok { background-color: #dcfce7; color: #166534; }
        .tag-warn { background-color: #fef3c7; color: #92400e; }
        .tag-bad { background-color: #fee2e2; color: #991b1b; }

        .section { margin-top: 16px; }
        .note { margin-top: 12px; padding: 8px 12px; background-color: #f7faf9; border-right: 3px solid #0f6e56; }
        .footer { color: #64748b; font-size: 9px; border-top: 1px solid #dfe7e4; padding-top: 4px; }
    </style>
</head>
<body>
    {{-- فوترِ تکرارشونده در همه‌ی صفحه‌ها؛ در فایلِ چندفاکتوری هر فاکتور فوترِ نام‌دارِ خودش را دارد --}}
    @php($footer = $footerName ?? 'page')
    <htmlpagefooter name="{{ $footer }}">
        <div class="footer">
            <table style="width:100%"><tr>
                <td style="font-size:9px;color:#64748b">{{ $complexName ?? config('brand.name') }} · @yield('title')</td>
                <td style="font-size:9px;color:#64748b;text-align:center">@hasSection('footer')@yield('footer')@else صفحه‌ی {PAGENO} از {nbpg}@endif</td>
                <td style="font-size:9px;color:#64748b;text-align:left">تهیه‌شده با {{ config('brand.name') }} در {{ Jalali::dateTime(now()) }}</td>
            </tr></table>
        </div>
    </htmlpagefooter>
    <sethtmlpagefooter name="{{ $footer }}" value="on" />

    <table class="band"><tr>
        <td>
            <div class="complex">{{ $complexName ?? config('brand.name') }}</div>
            @if (! empty($complexAddress))<div class="sub">{{ $complexAddress }}</div>@endif
        </td>
        <td class="num">
            <div class="doc-type">@yield('doc-type')</div>
            @yield('doc-meta')
        </td>
    </tr></table>

    @yield('content')
</body>
</html>
