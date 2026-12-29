<?php

/*
 * شماره‌ی آخرین تغییرِ یک گفت‌وگو — بی لاراول، تا هر ثانیه پرسیدنش ارزان باشد. توضیح: `App\Services\Messenger\LiveSignal`.
 *
 * نام فقط ۴۰ رقمِ شانزده‌شانزدهی است؛ پس هیچ مسیرِ دیگری خواندنی نیست.
 */
header_remove('X-Powered-By');
header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

$channel = $_GET['c'] ?? '';
$version = is_string($channel) && preg_match('/\A[a-f0-9]{40}\z/', $channel) === 1
    ? @file_get_contents(__DIR__.'/../storage/app/live/'.$channel)
    : false;

if ($version === false) {
    http_response_code(404);
    exit;
}

echo $version;
