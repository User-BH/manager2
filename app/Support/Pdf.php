<?php

namespace App\Support;

use Mpdf\Config\ConfigVariables;
use Mpdf\Config\FontVariables;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;

/**
 * Builds an mPDF instance pre-configured for Persian/RTL output using the
 * self-hosted Vazirmatn font, so generated invoices match the on-screen UI
 * and render correctly offline (no external font fetch).
 */
class Pdf
{
    public static function make(): Mpdf
    {
        $tmp = storage_path('app/mpdf-tmp');
        if (! is_dir($tmp)) {
            mkdir($tmp, 0775, true);
        }

        $fontDirs = (new ConfigVariables)->getDefaults()['fontDir'];
        $fontData = (new FontVariables)->getDefaults()['fontdata'];

        $mpdf = new Mpdf([
            'mode' => 'utf-8',
            'format' => 'A4',
            'directionality' => 'rtl',
            'tempDir' => $tmp,
            'fontDir' => array_merge($fontDirs, [storage_path('fonts')]),
            'fontdata' => $fontData + [
                'vazirmatn' => [
                    'R' => 'Vazirmatn-Regular.ttf',
                    'B' => 'Vazirmatn-Bold.ttf',
                    'useOTL' => 0xFF,
                    'useKashida' => 75,
                ],
            ],
            'default_font' => 'vazirmatn',
        ]);

        /*
         * ⚠️ این دو باید خاموش بمانند: با روشن‌بودنشان mPDF متنِ فارسی را «زبانِ دیگر» می‌شناسد و به‌جای وزیرمتن فونتِ خودش
         * (XB Riyaz) را می‌نشاند؛ رقمِ لاتینِ همان سطر هم با فونتِ سومی می‌آمد.
         */
        $mpdf->autoScriptToLang = false;
        $mpdf->autoLangToFont = false;
        // «صفحه‌ی ۲ از ۵» با رقمِ فارسی
        $mpdf->defaultPageNumStyle = 'persian';

        return $mpdf;
    }

    /**
     * متنِ آماده‌ی mPDF با رقمِ فارسی در همه‌جا، حتی در داده‌ی کاربر («واحد 6»، نامِ قبض).
     *
     * دست‌نخورده: خودِ برچسب‌ها، سبک، نمودار، و هر چیزی که `dir="ltr"` دارد (شناسه‌ی پیگیری را کاربر در سامانه‌ی بانک می‌نویسد).
     *
     * @param  array<string, mixed>  $data
     */
    public static function html(string $view, array $data = []): string
    {
        $html = view($view, $data)->render();

        return preg_replace_callback(
            '~(?:<style.*?</style>|<svg.*?</svg>|<(\w+)[^>]*\bdir="ltr"[^>]*>.*?</\1>|<[^>]*>|&[#\w]+;)(*SKIP)(*F)|[0-9]+~su',
            fn (array $m): string => Jalali::digits($m[0]),
            $html,
        ) ?? $html;
    }

    /** Render a Blade view to a downloadable PDF string. */
    public static function fromView(string $view, array $data = []): string
    {
        $pdf = self::make();
        $pdf->WriteHTML(self::html($view, $data));

        return $pdf->Output('', Destination::STRING_RETURN);
    }
}
