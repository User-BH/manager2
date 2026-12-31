{{-- بازگشتی از درگاه که به هیچ سفارشی نمی‌خورد (`GatewayReturnController`)؛ سبکِ درون‌خطیِ صفحه‌ی ۴۰۴ --}}
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>پرداخت شناخته نشد — ساکنا</title>
    <meta name="apple-mobile-web-app-title" content="ساکنا">
    <meta name="application-name" content="ساکنا">
    @include('partials.theme-init')
    <style>
        :root { color-scheme: light; }

        * { box-sizing: border-box; }

        body {
            margin: 0;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 1.5rem;
            background: #f6f7f6;
            color: #1d2421;
            font-family: Vazirmatn, 'Segoe UI', Tahoma, sans-serif;
            line-height: 1.9;
        }

        .card {
            width: 100%;
            max-width: 30rem;
            background: #fff;
            border: 1px solid #e3e6e3;
            border-radius: 1rem;
            padding: 2.5rem 2rem;
            text-align: center;
        }

        h1 { margin: 0 0 .75rem; font-size: 1.35rem; }

        p { margin: 0 0 1.5rem; font-size: .95rem; color: #5f6a64; }

        nav { display: flex; flex-wrap: wrap; gap: .75rem; justify-content: center; }

        nav a {
            display: inline-block;
            padding: .65rem 1.25rem;
            border-radius: .75rem;
            border: 1px solid #d3d8d4;
            color: #1d2421;
            font-weight: 600;
            text-decoration: none;
        }

        nav a.primary { background: #0f6e56; border-color: #0f6e56; color: #fff; }

        nav a:focus-visible { outline: 2px solid #0f6e56; outline-offset: 2px; }

        .dark { color-scheme: dark; }
        .dark body { background: #0f1411; color: #eef2ef; }
        .dark .card { background: #161c19; border-color: #28332d; }
        .dark p { color: #a9b3ad; }
        .dark nav a { border-color: #344038; color: #eef2ef; }
        .dark nav a.primary { background: #2a9e7c; border-color: #2a9e7c; color: #fff; }
        .dark nav a:focus-visible { outline-color: #2a9e7c; }
    </style>
</head>
<body>
    <main class="card">
        <h1>این پرداخت شناخته نشد</h1>

        <p>
            اطلاعات بازگشت از بانک کامل نبود، برای همین چیزی ثبت نشد. وضعیت پرداخت را در ساکنا ببینید.
            اگر مبلغی از کارت شما کم شده و آن‌جا ثبت نشده است، پیش از پرداخت دوباره با پشتیبانی تماس بگیرید.
        </p>

        <nav aria-label="راه‌های بازگشت">
            <a class="primary" href="/dashboard">رفتن به داشبورد</a>
            <a href="/support">پشتیبانی</a>
        </nav>
    </main>
    @include('partials.preview-banner')
</body>
</html>
