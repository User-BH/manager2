{{--
    ایمیلِ کدِ ورود و تأییدِ ایمیل (مرحلهٔ ۱۶ · فاز ۴).

    چیدمان با جدول و استایلِ درون‌خطی: Outlook و چند سرویسِ ایمیل `<style>`، flex و متغیرِ CSS را دور می‌ریزند. هیچ
    تصویر، فونت یا پیوندِ بیرونی ندارد — نه چیزی برای مسدودشدن هست، نه ردیابِ بازشدن، و نه پیوندی که فیشینگ تقلیدش کند.
--}}
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <title>{{ $heading }}</title>
</head>
<body style="margin:0;padding:0;background-color:#f1f4f2;font-family:Vazirmatn,Tahoma,'Segoe UI',Arial,sans-serif;">
    <div style="display:none;max-height:0;overflow:hidden;opacity:0;">این کد تا {{ $minutes }} دقیقه معتبر است و فقط یک بار به کار می‌رود.</div>
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color:#f1f4f2;">
        <tr>
            <td align="center" style="padding:32px 12px;">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" dir="rtl" style="max-width:520px;background-color:#ffffff;border:1px solid #dfe7e3;border-radius:20px;overflow:hidden;">
                    <tr>
                        <td align="center" bgcolor="#0f6e56" style="background-color:#0f6e56;background-image:linear-gradient(120deg,#085041,#0f6e56 55%,#2a9e7c);padding:30px 24px 26px;">
                            <div style="font-size:26px;font-weight:800;line-height:1.4;color:#ffffff;">{{ $brand }}</div>
                            <div style="font-size:13px;line-height:1.9;color:#d5ece4;">{{ $tagline }}</div>
                        </td>
                    </tr>
                    <tr>
                        <td align="center" style="padding:32px 28px 8px;">
                            <h1 style="margin:0;font-size:20px;line-height:1.7;color:#14211c;">{{ $heading }}</h1>
                            <p style="margin:10px 0 0;font-size:14px;line-height:2;color:#4c5c55;">{{ $intro }}</p>
                        </td>
                    </tr>
                    <tr>
                        <td align="center" style="padding:20px 28px 6px;">
                            <table role="presentation" cellpadding="0" cellspacing="0" style="background-color:#eef7f3;border:1px dashed #2a9e7c;border-radius:16px;">
                                <tr>
                                    <td align="center" dir="ltr" style="padding:18px 30px;font-family:Consolas,'Courier New',monospace;font-size:36px;font-weight:700;letter-spacing:10px;line-height:1.2;color:#0c5a46;">{{ $code }}</td>
                                </tr>
                            </table>
                        </td>
                    </tr>
                    <tr>
                        <td align="center" style="padding:14px 28px 26px;">
                            <p style="margin:0;font-size:13px;line-height:2;color:#4c5c55;">این کد تا <strong style="color:#14211c;">{{ $minutes }} دقیقه</strong> معتبر است و فقط یک بار به کار می‌رود.</p>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:0 28px 28px;">
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color:#fdf6ea;border-radius:14px;">
                                <tr>
                                    <td style="padding:14px 18px;font-size:12.5px;line-height:2.1;color:#6b4a12;">
                                        <strong>امنیتِ حساب:</strong> این کد را به هیچ‌کس ندهید؛ همکارانِ {{ $brand }} هرگز آن را از شما نمی‌پرسند. {{ $warning }}
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>
                    <tr>
                        <td align="center" style="padding:16px 28px 22px;border-top:1px solid #e8eeeb;font-size:11.5px;line-height:2;color:#75857e;">
                            این ایمیل خودکار فرستاده شده است؛ به آن پاسخ ندهید.<br>© {{ $year }} {{ $brand }}
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
