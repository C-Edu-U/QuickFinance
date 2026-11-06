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

    /** @param array<string, string> $headers */
    private function request(string $method, string $path, ?string $body, array $headers = []): Response
    {
        $responseHeaders = [];
        $headerLines = [];
        foreach ($headers as $name => $value) {
            $headerLines[] = "{$name}: {$value}";
        }
        if ($body !== null) {
            $headerLines[] = 'Content-Type: application/x-www-form-urlencoded';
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
