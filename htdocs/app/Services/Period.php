<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Lang;
use DateTimeImmutable;

/**
 * A reporting period: the week, month, quarter or year that contains a day.
 * Weeks start on the user's chosen day (0 = Sunday, 1 = Monday). Periods
 * never start after today; the current one runs to its natural end.
 */
final class Period
{
    public const KINDS = ['week', 'month', 'quarter', 'year'];

    private function __construct(
        public readonly string $kind,
        public readonly string $from,
        public readonly string $to,
        private readonly int $weekStart,
    ) {
    }

    /** From ?period=month&date=Y-m-d; anything unknown falls back to this month. @param array<string, mixed> $query */
    public static function fromQuery(array $query, string $today, int $weekStart): self
    {
        $kind = in_array($query['period'] ?? '', self::KINDS, true) ? (string) $query['period'] : 'month';
        $date = is_string($query['date'] ?? null) ? $query['date'] : '';
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if ($parsed === false || $parsed->format('Y-m-d') !== $date || $date > $today) {
            $date = $today;
        }
        return self::containing($kind, $date, $weekStart);
    }

    public static function containing(string $kind, string $date, int $weekStart): self
    {
        $d = new DateTimeImmutable($date);
        [$from, $to] = match ($kind) {
            'week' => (static function () use ($d, $weekStart): array {
                $start = $d->modify('-' . (((int) $d->format('w') - $weekStart + 7) % 7) . ' days');
                return [$start, $start->modify('+6 days')];
            })(),
            'quarter' => (static function () use ($d): array {
                $start = $d->setDate((int) $d->format('Y'), intdiv((int) $d->format('n') - 1, 3) * 3 + 1, 1);
                return [$start, $start->modify('+2 months')->modify('last day of this month')];
            })(),
            'year' => [$d->setDate((int) $d->format('Y'), 1, 1), $d->setDate((int) $d->format('Y'), 12, 31)],
            default => [$d->modify('first day of this month'), $d->modify('last day of this month')],
        };
        return new self(in_array($kind, self::KINDS, true) ? $kind : 'month', $from->format('Y-m-d'), $to->format('Y-m-d'), $weekStart);
    }

    public function previous(): self
    {
        return self::containing($this->kind, (new DateTimeImmutable($this->from))->modify('-1 day')->format('Y-m-d'), $this->weekStart);
    }

    /** The following period, or null when it would start after today. */
    public function next(string $today): ?self
    {
        $start = (new DateTimeImmutable($this->to))->modify('+1 day')->format('Y-m-d');
        return $start > $today ? null : self::containing($this->kind, $start, $this->weekStart);
    }

    /** The same period, as another kind (keeps the day being looked at). */
    public function as(string $kind, string $today): self
    {
        return self::containing($kind, min($this->to, $today), $this->weekStart);
    }

    /** @return list<self> $count periods ending with this one, oldest first */
    public function trail(int $count): array
    {
        $list = [$this];
        while (count($list) < $count) {
            array_unshift($list, $list[0]->previous());
        }
        return $list;
    }

    public function contains(string $date): bool
    {
        return $date >= $this->from && $date <= $this->to;
    }

    /** Days left after today, when today is inside the period; otherwise null. */
    public function daysLeft(string $today): ?int
    {
        return $this->contains($today) ? (int) (new DateTimeImmutable($today))->diff(new DateTimeImmutable($this->to))->days : null;
    }

    /** Query string that opens this period. */
    public function query(): string
    {
        return '?period=' . $this->kind . '&date=' . $this->from;
    }

    /** "November 2026", "Q4 2026", "2026", "Week of 09/11/2026". */
    public function label(): string
    {
        $d = new DateTimeImmutable($this->from);
        return match ($this->kind) {
            'week'    => t('overview.week_of', ['date' => fmt_date($this->from)]),
            'quarter' => t('overview.quarter', ['q' => intdiv((int) $d->format('n') - 1, 3) + 1, 'year' => $d->format('Y')]),
            'year'    => $d->format('Y'),
            default   => t('dates.month_year', ['month' => self::month($d, false), 'year' => $d->format('Y')]),
        };
    }

    /** Axis label: "Nov", "Q4", "2026", "9 Nov". */
    public function shortLabel(): string
    {
        $d = new DateTimeImmutable($this->from);
        return match ($this->kind) {
            'week'    => t('overview.day_month', ['day' => $d->format('j'), 'month' => self::month($d, true)]),
            'quarter' => t('overview.quarter_short', ['q' => intdiv((int) $d->format('n') - 1, 3) + 1]),
            'year'    => $d->format('Y'),
            default   => self::month($d, true),
        };
    }

    private static function month(DateTimeImmutable $d, bool $short): string
    {
        $names = Lang::group($short ? 'dates.months_short' : 'dates.months');
        return (string) ($names[(int) $d->format('n') - 1] ?? $d->format('m'));
    }
}
