<?php

/*
 * فقط برای محیط زنده‌ی محلی (scripts/live-audit.mjs --site): نشست یک حساب نمونه را می‌سازد و کوکی‌اش را چاپ می‌کند،
 * چون سایت اصلی بی سامانه‌ی پیامک واقعی کد ورود نمی‌فرستد. داخل کانتینر و با دیتابیس همان کانتینر اجرا می‌شود.
 */

use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

chdir('/var/www/html');
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (DB::connection()->getDatabaseName() !== 'live_site' || config('database.connections.mysql.host') !== 'database') {
    exit("فقط روی دیتابیس محیط زنده‌ی محلی\n");
}

$request = Request::create('http://localhost:8088/auth');
$session = $app['session']->driver();
$session->start();
$request->setLaravelSession($session);
$app->instance('request', $request);
Auth::login(User::where('username', getenv('LIVE_USER'))->firstOrFail());
$session->save();

$name = config('session.cookie');
$key = $app['encrypter']->getKey();
echo json_encode(['name' => $name, 'value' => $app['encrypter']->encrypt(CookieValuePrefix::create($name, $key).$session->getId(), false)]);
