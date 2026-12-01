<?php

declare(strict_types=1);

namespace App\Support;

/**
 * A zip archive built in memory, for the few files a download needs (an
 * .xlsx is a zip of XML files). PHP's zip extension is not guaranteed on
 * the host, so this writes the format itself: entries compressed with
 * deflate when zlib is there, stored otherwise.
 */
final class Zip
{
    /** @var array<string, string> path => contents */
    private array $files = [];

    public function add(string $path, string $contents): self
    {
        $this->files[$path] = $contents;
        return $this;
    }

    public function build(): string
    {
        $out = '';
        $central = '';
        // A fixed DOS date and time (2000-01-01 00:00): the same input gives the same file.
        $time = 0;
        $date = (20 << 9) | (1 << 5) | 1;
        foreach ($this->files as $path => $data) {
            $crc = crc32($data);
            $deflated = function_exists('gzdeflate') ? gzdeflate($data, 6) : false;
            [$method, $stored] = $deflated !== false && strlen($deflated) < strlen($data) ? [8, $deflated] : [0, $data];
            $offset = strlen($out);
            $common = pack('vvvvvVVVvv', 20, 0x0800, $method, $time, $date, $crc, strlen($stored), strlen($data), strlen($path), 0);
            $out .= "PK\x03\x04" . $common . $path . $stored;
            $central .= "PK\x01\x02" . pack('v', 20) . $common . pack('vvvVV', 0, 0, 0, 0, $offset) . $path;
        }
        $count = count($this->files);
        return $out . $central . "PK\x05\x06" . pack('vvvvVVv', 0, 0, $count, $count, strlen($central), strlen($out), 0);
    }
}
