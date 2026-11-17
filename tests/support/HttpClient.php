<?php

declare(strict_types=1);

namespace Tests\Support;

use CurlHandle;
use RuntimeException;

final class Response
{
    /** @param array<string, list<string>> $headers lower-cased names */
    public function __construct(
        public readonly int $status,
        public readonly array $headers,
        public readonly string $body,
    ) {
    }

    public function location(): ?string
    {
        return $this->headers['location'][0] ?? null;
    }

    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)][0] ?? null;
    }

    /** CSRF token from <meta name="csrf-token">, as used by fetch calls. */
    public function metaToken(): string
    {
        if (!preg_match('/<meta name="csrf-token" content="([a-f0-9]+)"/', $this->body, $m)) {
            throw new AssertionFailed('No csrf-token meta tag on the page.');
        }
        return $m[1];
    }

    /** @return array<string, mixed> decoded JSON body */
    public function json(): array
    {
        $data = json_decode($this->body, true);
        if (!is_array($data)) {
            throw new AssertionFailed("Expected JSON, got: " . substr($this->body, 0, 200));
        }
        return $data;
    }

    /** CSRF token from the first form on the page. */
    public function csrfToken(): string
    {
        if (!preg_match('/name="_token" value="([a-f0-9]+)"/', $this->body, $m)) {
            throw new AssertionFailed('No CSRF token on the page.');
        }
        return $m[1];
    }
}

/**
 * A browser stand-in: one cURL handle with an in-memory cookie jar, so the
 * session and "remember me" cookies carry across requests. Redirects are
 * not followed, so tests can assert on them.
 */
final class HttpClient
{
    private CurlHandle $curl;

    public function __construct(private string $baseUrl = 'http://localhost')
    {
        $this->curl = curl_init();
        curl_setopt($this->curl, CURLOPT_COOKIEFILE, '');   // enable the cookie engine
    }

    /** @param array<string, string> $headers */
    public function get(string $path, array $headers = []): Response
    {
        return $this->request('GET', $path, null, $headers);
    }

    /**
     * POST a form. The CSRF token is taken from $tokenFrom (a page path)
     * unless $data already holds `_token`.
     *
     * @param array<string, string> $data
     */
    public function post(string $path, array $data = [], ?string $tokenFrom = null): Response
    {
        if (!array_key_exists('_token', $data)) {
            $data['_token'] = $this->get($tokenFrom ?? $path)->csrfToken();
        }
        return $this->request('POST', $path, http_build_query($data));
    }

    /**
     * POST JSON the way app.js api() does: X-CSRF-Token header from the
     * page's <meta name="csrf-token">, JSON accept header.
     *
     * @param array<string, mixed> $data
     */
    public function postJson(string $path, array $data = [], string $tokenFrom = '/dashboard', ?string $token = null): Response
    {
        $token ??= $this->get($tokenFrom)->metaToken();
        return $this->request('POST', $path, json_encode($data, JSON_THROW_ON_ERROR), [
            'Accept'           => 'application/json',
            'X-Requested-With' => 'XMLHttpRequest',
            'X-CSRF-Token'     => $token,
        ], 'application/json');
    }

    /**
     * Uploads a file as multipart form data, the way the import page does
     * (FormData through api(): CSRF in the header, JSON answer).
     */
    public function upload(string $path, string $field, string $filename, string $content, string $tokenFrom = '/dashboard'): Response
    {
        $token = $this->get($tokenFrom)->metaToken();
        $tmp = tempnam(sys_get_temp_dir(), 'qf-upload');
        file_put_contents($tmp, $content);
        try {
            return $this->request('POST', $path, [$field => new \CURLFile($tmp, 'text/csv', $filename)], [
                'Accept'           => 'application/json',
                'X-Requested-With' => 'XMLHttpRequest',
                'X-CSRF-Token'     => $token,
            ]);
        } finally {
            @unlink($tmp);
        }
    }

    /** Sign in through the real form. */
    public function login(string $email, string $password, bool $remember = false): Response
    {
        $data = ['email' => $email, 'password' => $password];
        if ($remember) {
            $data['remember'] = '1';
        }
        return $this->post('/login', $data);
    }

    public function cookie(string $name): ?string
    {
        foreach (curl_getinfo($this->curl, CURLINFO_COOKIELIST) ?: [] as $line) {
            $parts = explode("\t", $line);
            if (($parts[5] ?? null) === $name) {
                return $parts[6] ?? '';
            }
        }
        return null;
    }

    /** Drops one cookie, e.g. the session cookie to simulate a closed browser. */
    public function forgetCookie(string $name): void
    {
        $keep = array_filter(
            curl_getinfo($this->curl, CURLINFO_COOKIELIST) ?: [],
            static fn (string $line) => (explode("\t", $line)[5] ?? null) !== $name
        );
        curl_setopt($this->curl, CURLOPT_COOKIELIST, 'ALL');
        foreach ($keep as $line) {
            curl_setopt($this->curl, CURLOPT_COOKIELIST, $line);
        }
    }

    /** Sets a cookie by hand, e.g. to replay a stolen "remember me" value. */
    public function setCookie(string $name, string $value): void
    {
        curl_setopt($this->curl, CURLOPT_COOKIELIST, "Set-Cookie: {$name}={$value}; path=/");
    }

    /**
     * @param string|array<string, mixed>|null $body  an array is sent as multipart form data
     * @param array<string, string> $headers
     */
    private function request(string $method, string $path, string|array|null $body, array $headers = [], string $contentType = 'application/x-www-form-urlencoded'): Response
    {
        $responseHeaders = [];
        $headerLines = [];
        foreach ($headers as $name => $value) {
            $headerLines[] = "{$name}: {$value}";
        }
        if (is_string($body)) {
            $headerLines[] = 'Content-Type: ' . $contentType;
        }

        if ($method === 'POST') {
            curl_setopt($this->curl, CURLOPT_POST, true);
            curl_setopt($this->curl, CURLOPT_POSTFIELDS, $body ?? '');
        } else {
            curl_setopt($this->curl, CURLOPT_HTTPGET, true);
        }

        curl_setopt_array($this->curl, [
            CURLOPT_URL            => rtrim($this->baseUrl, '/') . $path,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_HTTPHEADER     => $headerLines,
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_HEADERFUNCTION => static function ($ch, string $line) use (&$responseHeaders): int {
                if (str_contains($line, ':')) {
                    [$name, $value] = explode(':', $line, 2);
                    $responseHeaders[strtolower(trim($name))][] = trim($value);
                }
                return strlen($line);
            },
        ]);

        $result = curl_exec($this->curl);
        if ($result === false) {
            throw new RuntimeException("{$method} {$path} failed: " . curl_error($this->curl));
        }
        return new Response((int) curl_getinfo($this->curl, CURLINFO_RESPONSE_CODE), $responseHeaders, (string) $result);
    }
}
