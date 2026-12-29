<?php

namespace App\Services\Assistant\Dashboard;

use App\Http\Middleware\TouchPresence;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Pipeline\Pipeline;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\MiddlewareNameResolver;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Facade;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * همان داده‌ای که صفحه نشان می‌دهد («جزئیات ۵»، بندِ ۱۵): مسیرِ GET ِ همان صفحه، درونِ همین درخواست، با حساب و زمینه‌ی همین نشست.
 *
 * دستیار برای هر بخش پرس‌وجوی خودش را ندارد: دو پرس‌وجو دو عدد می‌سازند و دو قاعده‌ی دسترسی. این‌جا میدل‌ورهای خودِ مسیر (نقش،
 * مجوزِ مدیرِ فرعی، پلن، قفلِ داشبورد) اجرا می‌شوند، پس هرچه صفحه نشان ندهد دستیار هم نمی‌بیند. گروهِ `web` دوباره اجرا نمی‌شود —
 * درخواستِ بیرونی از آن گذشته است — و سهمیه‌ی نرخ همان سهمیه‌ی پرسش است.
 *
 * 🔴 هیچ نوشتنی نمی‌ماند: همه درونِ یک تراکنش است که همیشه برمی‌گردد (صفحه‌ای که با باز شدن «دیده شد» می‌زند، با پرسش نمی‌زند).
 */
final class PageReader
{
    /** در مسیر بودنشان این‌جا معنا ندارد: یک بار اجرا شده‌اند یا اثرِ جانبی دارند */
    private const SKIPPED = ['web', TouchPresence::class, 'presence'];

    public function __construct(private readonly Application $app, private readonly Router $router) {}

    /**
     * @param  array<string, scalar>  $query
     * @return array<string, mixed>|null null یعنی این حساب این صفحه را نمی‌بیند
     */
    public function read(string $path, array $query = []): ?array
    {
        /** @var Request $outer */
        $outer = $this->app->make('request');
        $inner = $this->request($outer, $path, $query);

        $this->swap($inner);
        DB::beginTransaction();
        try {
            $route = $this->router->getRoutes()->match($inner);
            $inner->setRouteResolver(fn () => $route);
            $response = (new Pipeline($this->app))->send($inner)->through($this->middleware($route->gatherMiddleware()))
                ->then(fn (Request $request) => $this->router->prepareResponse($request, $route->run()));
        } catch (HttpExceptionInterface|AuthorizationException|AuthenticationException|HttpResponseException|ModelNotFoundException|ValidationException) {
            return null;
        } finally {
            DB::rollBack();
            $this->swap($outer);
        }

        if (! $response instanceof JsonResponse || $response->getStatusCode() !== 200) {
            return null;
        }
        $data = json_decode((string) $response->getContent(), true);

        return is_array($data) ? $data : null;
    }

    /** @param  array<string, scalar>  $query */
    private function request(Request $outer, string $path, array $query): Request
    {
        $inner = Request::create('/api/v1/'.ltrim($path, '/'), 'GET', $query, $outer->cookies->all(), [], ['HTTP_ACCEPT' => 'application/json', 'REMOTE_ADDR' => (string) $outer->ip()]);
        $inner->attributes->add($outer->attributes->all());
        $inner->setUserResolver($outer->getUserResolver());
        if ($outer->hasSession()) {
            $inner->setLaravelSession($outer->session());
        }

        return $inner;
    }

    private function swap(Request $request): void
    {
        $this->app->instance('request', $request);
        Facade::clearResolvedInstance('request');
    }

    /**
     * @param  list<string>  $names
     * @return list<string>
     */
    private function middleware(array $names): array
    {
        $resolved = [];
        foreach ($names as $name) {
            if (in_array($name, self::SKIPPED, true) || str_starts_with($name, 'throttle:') || str_starts_with($name, ThrottleRequests::class)) {
                continue;
            }
            $resolved = [...$resolved, ...(array) MiddlewareNameResolver::resolve($name, $this->router->getMiddleware(), $this->router->getMiddlewareGroups())];
        }

        return [...$resolved, SubstituteBindings::class];
    }
}
