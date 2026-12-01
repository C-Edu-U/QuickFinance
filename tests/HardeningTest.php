<?php

declare(strict_types=1);

use Tests\Support\Fixtures;
use Tests\Support\HttpClient;

use function Tests\Support\assertContains;
use function Tests\Support\assertNotContains;
use function Tests\Support\assertSame;
use function Tests\Support\assertTrue;
use function Tests\Support\test;

test('hardening: every response carries the security headers', function () {
    [, $c] = Fixtures::signedIn('Hard Headers');
    foreach (['/login' => new HttpClient(), '/dashboard' => $c, '/no-such-page' => $c] as $path => $client) {
        $res = $client->get($path);
        $csp = (string) $res->header('Content-Security-Policy');
        foreach (["default-src 'self'", "object-src 'none'", "frame-ancestors 'self'", "form-action 'self'", "connect-src 'self'"] as $rule) {
            assertContains($rule, $csp, "{$path}: {$rule}");
        }
        assertSame('nosniff', $res->header('X-Content-Type-Options'), $path);
        assertContains('camera=()', (string) $res->header('Permissions-Policy'), $path);
    }
    assertContains('no-store', (string) $c->get('/dashboard')->header('Cache-Control'), 'private pages are never cached');
    $json = $c->get('/movements/options', ['Accept' => 'application/json']);
    assertContains("default-src 'self'", (string) $json->header('Content-Security-Policy'), 'JSON too');
    assertSame(null, $json->header('Strict-Transport-Security'), 'HSTS only over HTTPS');
    assertTrue(isset(App\Core\Response::securityHeaders(true)['Strict-Transport-Security']), 'and there it is sent');
});

test('hardening: pages load nothing from other sites', function () {
    [, $c] = Fixtures::signedIn('Hard Local');
    foreach (['/login' => new HttpClient(), '/dashboard' => $c, '/statistics' => $c] as $path => $client) {
        $body = $client->get($path)->body;
        assertSame(0, preg_match('#(?:src|href)="https?://#', $body), "{$path}: no external scripts, styles or links");
        assertContains('/assets/vendor/bootstrap/bootstrap.min.css?v=', $body, $path);
        assertContains('/assets/img/favicon.svg?v=', $body, $path);
    }
    $guest = new HttpClient();
    assertSame(200, $guest->get('/assets/vendor/bootstrap-icons/fonts/bootstrap-icons.woff2')->status, 'the icon font is served from here');
    assertNotContains('sourceMappingURL', $guest->get('/assets/vendor/bootstrap/bootstrap.min.css')->body);
});

test('hardening: static files are cached; missing ones never start the app', function () {
    $c = new HttpClient();
    $css = $c->get('/assets/css/app.css?v=1');
    assertSame(200, $css->status);
    assertContains('max-age=31536000', (string) $css->header('Cache-Control'), 'versioned assets may be kept for a year');
    assertSame('image/svg+xml', explode(';', (string) $c->get('/assets/img/favicon.svg')->header('Content-Type'))[0]);

    foreach (['/favicon.ico', '/assets/js/gone.js', '/apple-touch-icon.png'] as $path) {
        $res = $c->get($path);
        assertSame(404, $res->status, $path);
        assertSame(null, $res->header('Content-Security-Policy'), "{$path}: answered by the web server, not the app");
    }
    assertContains('Disallow: /', $c->get('/robots.txt')->body);
    foreach (['/app/config.php', '/app/routes.php', '/storage/logs/app.log', '/.htaccess'] as $path) {
        assertSame(403, $c->get($path)->status, "{$path} is never served");
    }
    foreach (['/assets/js/charts.js', '/assets/js/txmodal.js'] as $path) {
        assertSame(404, $c->get($path)->status, "{$path}: prototype leftovers are gone");
    }
});

test('accessibility: a skip link, one main landmark, labelled search and notices', function () {
    [, $c] = Fixtures::signedIn('Hard A11y');
    $body = $c->get('/accounts')->body;
    assertContains('<a class="skip" href="#main">Skip to the content</a>', $body);
    assertSame(1, substr_count($body, '<main '), 'one main landmark');
    assertContains('<main class="page" id="main" tabindex="-1">', $body);
    assertContains('aria-label="Search"', $body);
    assertContains('aria-label="Notices"', $body);
    assertSame(0, preg_match('/<button(?![^>]*\baria-label=)[^>]*>\s*<i class="bi [^"]*"><\/i>\s*<\/button>/', $body), 'no icon-only button without a label');
});
