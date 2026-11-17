<?php

declare(strict_types=1);

namespace App\Core;

final class Response
{
    /** Writes the body piece by piece instead of holding it in memory (see stream()). */
    private ?\Closure $writer = null;

    /** @param array<string, string> $headers */
    public function __construct(
        private string $body = '',
        private int $status = 200,
        private array $headers = [],
    ) {
    }

    /**
     * A download written as it is produced: $writer receives an emit(string)
     * function and calls it for each piece. For files larger than the memory
     * a request may use, such as a database backup.
     *
     * @param callable(callable(string): void): void $writer
     */
    public static function stream(callable $writer, string $filename, string $type): self
    {
        $response = self::download('', $filename, $type);
        $response->writer = \Closure::fromCallable($writer);
        return $response;
    }

    /** The body, collected (a streamed body is produced now). For tests and callers that need it whole. */
    public function body(): string
    {
        if ($this->writer === null) {
            return $this->body;
        }
        $out = '';
        ($this->writer)(static function (string $piece) use (&$out): void {
            $out .= $piece;
        });
        return $out;
    }

    public static function html(string $body, int $status = 200): self
    {
        return new self($body, $status, ['Content-Type' => 'text/html; charset=utf-8']);
    }

    public static function json(mixed $data, int $status = 200): self
    {
        $body = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        return new self($body, $status, ['Content-Type' => 'application/json; charset=utf-8']);
    }

    public static function redirect(string $to, int $status = 302): self
    {
        return new self('', $status, ['Location' => $to]);
    }

    /** A file to save rather than show; never cached, since it holds the user's data. */
    public static function download(string $body, string $filename, string $type): self
    {
        $safe = preg_replace('/[^A-Za-z0-9._-]/', '-', $filename);
        return new self($body, 200, [
            'Content-Type'        => $type,
            'Content-Disposition' => 'attachment; filename="' . $safe . '"',
            'Cache-Control'       => 'no-store',
        ]);
    }

    /** Renders a page inside a layout; see View::render. */
    public static function view(string $view, array $data = [], ?string $layout = 'app', int $status = 200): self
    {
        return self::html(View::render($view, $data, $layout), $status);
    }

    public function send(): void
    {
        if (!headers_sent()) {
            http_response_code($this->status);
            foreach (self::securityHeaders(Request::detectSecure()) + $this->headers as $name => $value) {
                header($name . ': ' . $value);
            }
        }
        if ($this->writer === null) {
            echo $this->body;
            return;
        }
        // No buffering or server compression in the way: pieces go out as they come.
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        if (function_exists('apache_setenv')) {
            @apache_setenv('no-gzip', '1');
        }
        @ini_set('zlib.output_compression', '0');
        ($this->writer)(static function (string $piece): void {
            echo $piece;
            flush();
        });
    }

    /**
     * Sent with every response, here rather than in .htaccess so they do not
     * depend on the host's Apache modules.
     *
     * The policy allows only this site: scripts, styles, fonts, images, form
     * targets and fetch() calls from anywhere else are refused, the page
     * cannot be framed by another site, and there are no plugins. Inline
     * scripts and styles stay allowed: the views use small inline handlers
     * and style attributes, and everything they print is escaped.
     *
     * @return array<string, string>
     */
    public static function securityHeaders(bool $secure): array
    {
        $headers = [
            'Content-Security-Policy' => "default-src 'self'; script-src 'self' 'unsafe-inline'; style-src 'self' 'unsafe-inline'; "
                . "img-src 'self' data:; font-src 'self'; connect-src 'self'; object-src 'none'; base-uri 'self'; "
                . "form-action 'self'; frame-ancestors 'self'",
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(), payment=(), usb=()',
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
        ];
        if ($secure) {
            // Once seen over HTTPS, browsers refuse plain HTTP for a year.
            $headers['Strict-Transport-Security'] = 'max-age=31536000';
        }
        return $headers;
    }
}
