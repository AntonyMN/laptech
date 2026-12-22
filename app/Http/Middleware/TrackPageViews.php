<?php

namespace App\Http\Middleware;

use App\Models\PageView;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class TrackPageViews
{
    /**
     * Record storefront page views and their HTTP referrers asynchronously-safe after response generation.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! $this->shouldTrack($request, $response)) {
            return $response;
        }

        try {
            $path = '/' . ltrim($request->path(), '/');
            if ($path !== '/') {
                $path = rtrim($path, '/');
            }

            $referrer = trim((string) $request->headers->get('referer', ''));
            $referrerHost = $this->extractReferrerHost($referrer);
            $userAgent = Str::limit((string) $request->userAgent(), 500, '');

            PageView::create([
                'path' => Str::limit($path, 255, ''),
                'full_url' => Str::limit($request->fullUrl(), 1500, ''),
                'route_name' => $request->route()?->getName() ? Str::limit((string) $request->route()->getName(), 120, '') : null,
                'referrer' => $referrer !== '' ? Str::limit($referrer, 1500, '') : null,
                'referrer_host' => $referrerHost,
                'ip_address' => $request->ip(),
                'user_agent' => $userAgent !== '' ? $userAgent : null,
                'device_type' => $this->detectDeviceType($userAgent),
                'user_id' => $request->user()?->id,
            ]);
        } catch (\Throwable $e) {
            // Never allow analytics telemetry to interrupt public browsing.
        }

        return $response;
    }

    protected function shouldTrack(Request $request, Response $response): bool
    {
        if (! $request->isMethod('GET')) {
            return false;
        }

        $status = $response->getStatusCode();
        if ($status < 200 || $status >= 400) {
            return false;
        }

        if ($request->is(
            'admin',
            'admin/*',
            'up',
            'api/*',
            'broadcasting/*',
            'sanctum/*',
            'build/*',
            'storage/*',
            'images/*',
            'downloads/*',
            'robots.txt',
            'sitemap*',
            '.well-known/*'
        )) {
            return false;
        }

        $contentType = strtolower((string) $response->headers->get('Content-Type', ''));
        $isInertia = $request->hasHeader('X-Inertia');

        return $isInertia || str_contains($contentType, 'text/html') || $contentType === '';
    }

    protected function extractReferrerHost(string $referrer): string
    {
        if ($referrer === '') {
            return 'Direct / Bookmark';
        }

        $host = parse_url($referrer, PHP_URL_HOST);
        if (! is_string($host) || $host === '') {
            return 'Direct / Bookmark';
        }

        $host = strtolower($host);
        if (str_starts_with($host, 'www.')) {
            $host = substr($host, 4);
        }

        return Str::limit($host, 190, '');
    }

    protected function detectDeviceType(string $userAgent): string
    {
        if ($userAgent === '') {
            return 'desktop';
        }

        $ua = strtolower($userAgent);

        if (preg_match('/bot|crawl|spider|slurp|curl|wget|python-requests|headless|lighthouse|pingdom|uptime/', $ua)) {
            return 'bot';
        }

        if (preg_match('/ipad|tablet|playbook|silk/', $ua)) {
            return 'tablet';
        }

        if (preg_match('/mobi|android|iphone|ipod|blackberry|opera mini/', $ua)) {
            return 'mobile';
        }

        return 'desktop';
    }
}
