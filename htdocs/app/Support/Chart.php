<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Small charts drawn on the server as SVG: no chart library to download,
 * colours from the theme's CSS, the same picture in tests and in the
 * browser. Every chart also needs its numbers as a table for screen readers
 * (Chart::table); the drawing itself is aria-hidden.
 *
 * Series:  ['class' => 'cf-in', 'values' => list<?float>, 'kind' => 'bar'|'line'|'area']
 * Bars of one group sit side by side, or on top of each other when
 * 'stacked' is set. Lines and areas join the centres of the groups and skip
 * gaps (null). Values are already in the unit shown.
 */
final class Chart
{
    public const W = 600;
    public const H = 160;

    /** Steps for a round scale: 1, 1.5, 2… times a power of ten. */
    private const STEPS = [1, 1.5, 2, 2.5, 3, 4, 5, 6, 8, 10];

    /**
     * @param list<string> $labels   one per group; '' leaves the axis blank there
     * @param list<array{class: string, values: list<?float>, kind?: string}> $series
     * @param list<string> $titles   hover text per group (plain text)
     * @param array{stacked?: bool, zero?: bool, on?: ?int} $opts
     *   zero: the scale includes 0 (default; lines may set false); on: a group to highlight on the axis
     */
    public static function render(array $labels, array $series, array $titles = [], array $opts = []): string
    {
        $n = max(1, count($labels));
        $stacked = $opts['stacked'] ?? false;
        $bars = array_values(array_filter($series, static fn ($s) => ($s['kind'] ?? 'bar') === 'bar'));
        $lines = array_values(array_filter($series, static fn ($s) => ($s['kind'] ?? 'bar') !== 'bar'));

        // The values the scale must hold.
        $values = [];
        foreach ($lines as $s) {
            $values = array_merge($values, array_filter($s['values'], static fn ($v) => $v !== null));
        }
        for ($i = 0; $i < $n; $i++) {
            if ($stacked) {
                $values[] = array_sum(array_map(static fn ($s) => max(0.0, (float) ($s['values'][$i] ?? 0)), $bars));
            } else {
                foreach ($bars as $s) {
                    if (($s['values'][$i] ?? null) !== null) {
                        $values[] = (float) $s['values'][$i];
                    }
                }
            }
        }
        [$lo, $hi, $ticks] = self::scale($values, $opts['zero'] ?? true);
        $y = static fn (float $v): float => round(self::H * ($hi - $v) / ($hi - $lo), 2);
        $base = $y(max($lo, min($hi, 0.0)));
        $gw = self::W / $n;

        $svg = '';
        foreach ($ticks as $t) {
            if (abs($t) > 1e-9 || $lo > 0) {
                $svg .= '<line class="cf-grid" x1="0" x2="' . self::W . '" y1="' . $y($t) . '" y2="' . $y($t) . '" vector-effect="non-scaling-stroke"/>';
            }
        }
        for ($i = 0; $i < $n; $i++) {
            $svg .= '<g>' . (isset($titles[$i]) ? '<title>' . e($titles[$i]) . '</title>' : '')
                . '<rect class="cf-hit" x="' . round($i * $gw, 2) . '" y="0" width="' . round($gw, 2) . '" height="' . self::H . '"/>';
            if ($stacked) {
                $bw = $gw * 0.56;
                $x = $i * $gw + ($gw - $bw) / 2;
                $top = 0.0;
                foreach ($bars as $s) {
                    $v = max(0.0, (float) ($s['values'][$i] ?? 0));
                    if ($v > 0) {
                        $svg .= self::rect($s['class'], $x, $y($top + $v), $bw, $y($top) - $y($top + $v));
                        $top += $v;
                    }
                }
            } elseif ($bars !== []) {
                $m = count($bars);
                $gap = $m > 1 ? $gw * 0.04 : 0;
                $bw = ($gw * ($m > 1 ? 0.64 : 0.6) - $gap * ($m - 1)) / $m;
                $x = $i * $gw + ($gw - ($bw * $m + $gap * ($m - 1))) / 2;
                foreach ($bars as $k => $s) {
                    $v = $s['values'][$i] ?? null;
                    if ($v !== null && abs($v) > 1e-9) {
                        // A signed series is coloured by the sign of each value: class-pos / class-neg.
                        $class = !empty($s['signed']) ? $s['class'] . ($v < 0 ? '-neg' : '-pos') : $s['class'];
                        $svg .= self::rect($class, $x + $k * ($bw + $gap), min($y((float) $v), $base), $bw, abs($y((float) $v) - $base));
                    }
                }
            }
            $svg .= '</g>';
        }
        $svg .= '<line class="cf-zero" x1="0" x2="' . self::W . '" y1="' . $base . '" y2="' . $base . '" vector-effect="non-scaling-stroke"/>';
        foreach ($lines as $s) {
            $svg .= self::line($s, $n, $gw, $y, $base);
        }

        $html = '<div class="cf" aria-hidden="true"><div class="cf-plot">';
        foreach ($ticks as $t) {
            $html .= '<span class="cf-tick fig" style="top:' . number_format($y($t) / self::H * 100, 2, '.', '') . '%">' . e(self::compact($t)) . '</span>';
        }
        // Axis labels sit under their group's centre, so a long label never wraps in a narrow slot.
        $html .= '<svg viewBox="0 0 ' . self::W . ' ' . self::H . '" preserveAspectRatio="none" focusable="false">' . $svg . '</svg></div><div class="cf-axis cf-axis-pos">';
        $shown = array_keys(array_filter($labels, static fn ($l) => $l !== ''));
        foreach ($labels as $i => $label) {
            if ($label !== '') {
                // On a phone a long axis keeps every other label (and always the highlighted one).
                $on = ($opts['on'] ?? null) === $i;
                $alt = count($shown) > 6 && array_search($i, $shown, true) % 2 === 1 && !$on;
                $html .= '<span class="' . trim(($on ? 'on' : '') . ($alt ? ' alt' : '')) . '" style="left:' . number_format(($i + 0.5) / $n * 100, 3, '.', '') . '%">' . e($label) . '</span>';
            }
        }
        return $html . '</div></div>';
    }

    /**
     * Numbers of a chart as a table only screen readers see.
     *
     * @param list<string> $headers
     * @param list<list<string>> $rows  first cell is the row header
     */
    public static function table(string $caption, array $headers, array $rows, string $id = ''): string
    {
        $html = '<table class="visually-hidden"' . ($id !== '' ? ' id="' . e($id) . '"' : '') . '><caption>' . e($caption) . '</caption><thead><tr>';
        foreach ($headers as $h) {
            $html .= '<th>' . e($h) . '</th>';
        }
        $html .= '</tr></thead><tbody>';
        foreach ($rows as $row) {
            $html .= '<tr><th>' . e((string) array_shift($row)) . '</th>';
            foreach ($row as $cell) {
                $html .= '<td>' . e((string) $cell) . '</td>';
            }
            $html .= '</tr>';
        }
        return $html . '</tbody></table>';
    }

    /**
     * A row-sized bar series (sparkline); the last bar is the current one.
     *
     * @param list<float> $values
     */
    public static function spark(array $values): string
    {
        $n = max(1, count($values));
        $max = max(1e-9, ...array_map(static fn ($v) => max(0.0, $v), $values ?: [0.0]));
        $w = 100 / $n;
        $svg = '';
        foreach (array_values($values) as $i => $v) {
            $h = max(0.0, $v) / $max * 22;
            $svg .= '<rect class="' . ($i === $n - 1 ? 'cf-spark-on' : 'cf-spark') . '" x="' . round($i * $w + $w * 0.15, 2) . '" y="' . round(24 - max($h, 1), 2)
                . '" width="' . round($w * 0.7, 2) . '" height="' . round(max($h, 1), 2) . '"/>';
        }
        return '<svg class="spark" viewBox="0 0 100 24" preserveAspectRatio="none" aria-hidden="true" focusable="false">' . $svg . '</svg>';
    }

    /** Short axis figures in the user's number format: 950, 3.9k, 1.2M. */
    public static function compact(float $v): string
    {
        $a = abs($v);
        [$div, $unit] = $a >= 1e6 ? [1e6, 'M'] : ($a >= 1e3 ? [1e3, 'k'] : [1, '']);
        $dec = ($div > 1 && $a / $div < 10) || ($div === 1 && $a > 0 && $a < 10 && floor($a) != $a) ? 1 : 0;
        $text = fmt_number(number_format($a / $div, $dec, '.', ''), $dec) . $unit;
        return ($v < 0 ? '−' : '') . $text;
    }

    /**
     * A round scale holding every value: [low, high, ticks]. With $zero the
     * scale starts at 0 (or below it for negative values); without it a
     * line can float in its own band.
     *
     * @param list<float> $values
     * @return array{0: float, 1: float, 2: list<float>}
     */
    public static function scale(array $values, bool $zero = true): array
    {
        $max = $values === [] ? 0.0 : max($values);
        $min = $values === [] ? 0.0 : min($values);
        if (!$zero && $min > 0 && ($max - $min) < $max * 0.5) {
            $span = max($max - $min, $max * 0.02, 1.0);
            $step = self::round($span / 2);
            $lo = floor($min / $step) * $step;
            $hi = $lo + 2 * $step;
            while ($hi < $max) {
                $hi += $step;
            }
            $ticks = [];
            for ($t = $hi; $t >= $lo - 1e-9; $t -= $step) {
                $ticks[] = round($t, 10);
            }
            return [$lo, $hi, $ticks];
        }
        $hi = $max > 0 ? self::round($max) : ($min < 0 ? 0.0 : 1.0);
        $lo = $min < 0 ? -self::round(-$min) : 0.0;
        $ticks = [$hi];
        if ($hi > 0) {
            $ticks[] = $hi / 2;
        }
        $ticks[] = 0.0;
        // The lowest tick only when it has room below zero.
        if ($lo < 0 && ($hi > 0 ? -$lo / ($hi - $lo) > 0.12 : true)) {
            $ticks[] = $lo;
        }
        return [$lo, $hi, array_values(array_unique($ticks, SORT_REGULAR))];
    }

    /** The smallest round number (STEPS × 10ⁿ) at or above $v. */
    private static function round(float $v): float
    {
        if ($v <= 0) {
            return 1.0;
        }
        $mag = 10 ** floor(log10($v));
        foreach (self::STEPS as $step) {
            if ($step * $mag >= $v - 1e-9) {
                return $step * $mag;
            }
        }
        return 10 * $mag;
    }

    private static function rect(string $class, float $x, float $y, float $w, float $h): string
    {
        return '<rect class="' . e($class) . '" x="' . round($x, 2) . '" y="' . round($y, 2) . '" width="' . round(max(0.0, $w), 2) . '" height="' . round(max(0.0, $h), 2) . '"/>';
    }

    /** A line (or a filled area) through the group centres, broken where a value is missing. */
    private static function line(array $s, int $n, float $gw, callable $y, float $base): string
    {
        $runs = [[]];
        for ($i = 0; $i < $n; $i++) {
            $v = $s['values'][$i] ?? null;
            if ($v === null) {
                $runs[] = [];
                continue;
            }
            $runs[count($runs) - 1][] = [round($i * $gw + $gw / 2, 2), $y((float) $v)];
        }
        $out = '';
        foreach ($runs as $points) {
            if ($points === []) {
                continue;
            }
            $path = implode(' ', array_map(static fn ($p) => $p[0] . ',' . $p[1], $points));
            if (($s['kind'] ?? '') === 'area' && count($points) > 1) {
                $out .= '<polygon class="' . e($s['class']) . '-fill" points="' . $points[0][0] . ',' . $base . ' ' . $path . ' ' . end($points)[0] . ',' . $base . '"/>';
            }
            $out .= count($points) === 1
                ? '<circle class="' . e($s['class']) . '-dot" cx="' . $points[0][0] . '" cy="' . $points[0][1] . '" r="2.5"/>'
                : '<polyline class="' . e($s['class']) . '" points="' . $path . '" vector-effect="non-scaling-stroke"/>';
        }
        return $out;
    }
}
