<?php

declare(strict_types=1);

use App\Support\Decimal;
use App\Support\Format;

use function Tests\Support\assertSame;
use function Tests\Support\test;

test('Decimal::normalize accepts machine numbers and rejects the rest', function () {
    $cases = [
        '1234.56' => '1234.56', '  7 ' => '7', '+5' => '5', '-0' => '0', '-0.00' => '0.00',
        '.5' => '0.5', '5.' => '5', '007.10' => '7.10', '-12.5' => '-12.5',
        '0.12345678' => '0.12345678', '9999999999999999.99' => '9999999999999999.99',
    ];
    foreach ($cases as $in => $out) {
        assertSame($out, Decimal::normalize((string) $in), "normalize({$in})");
    }
    foreach (['', '.', 'abc', '1,5', '1.2.3', '1e5', '0.123456789', '12345678901234567', '--1', '1 000'] as $bad) {
        assertSame(null, Decimal::normalize($bad), "normalize({$bad})");
    }
});

test('Decimal::round rounds half away from zero, exactly', function () {
    $cases = [
        ['9.995', 2, '10.00'], ['1.005', 2, '1.01'], ['1.004', 2, '1.00'], ['-1.005', 2, '-1.01'],
        ['-0.004', 2, '0.00'], ['999.5', 0, '1000'], ['0.14820000', 8, '0.14820000'],
        ['4820000', 0, '4820000'], ['12', 2, '12.00'], ['0.000000005', 8, '0.00000001'],
        ['0.1', 0, '0'], ['0.5', 0, '1'],
    ];
    foreach ($cases as [$in, $dec, $out]) {
        assertSame($out, Decimal::round($in, $dec), "round({$in}, {$dec})");
    }
});

test('Decimal::scale counts significant decimals', function () {
    assertSame(0, Decimal::scale('12'));
    assertSame(1, Decimal::scale('1.50'));
    assertSame(8, Decimal::scale('0.00000001'));
    assertSame(0, Decimal::scale('3.000'));
});

test('Format::number follows the user number style', function () {
    Format::configure(['number_format' => 'en']);
    assertSame('1,234,567.89', Format::number('1234567.891', 2));
    assertSame('−4,820,000', Format::number('-4820000', 0));
    assertSame('+12.50', Format::number('12.5', 2, signed: true));
    assertSame('0.00', Format::number('0', 2, signed: true), 'zero has no sign');

    Format::configure(['number_format' => 'eu']);
    assertSame('1.234.567,89', Format::number('1234567.89', 2));

    Format::configure(['number_format' => 'fr']);
    assertSame("1\u{202F}234,50", Format::number('1234.5', 2));
    assertSame('fr-FR', Format::jsLocale());

    Format::configure(['number_format' => 'nonsense']);
    assertSame('1,000.00', Format::number('1000', 2), 'unknown style falls back');
});

test('Format::figure escapes and mutes the decimals', function () {
    Format::configure(['number_format' => 'en']);
    assertSame('−$1,234<span class="fig-dec">.50</span>', Format::figure('-1234.5', 2, '$'));
    assertSame('R$12', Format::figure('12', 0, 'R$'));
    assertSame('&lt;b&gt;5', Format::figure('5', 0, '<b>'), 'symbol escaped');
});

test('Format dates follow the user style and time zone', function () {
    Format::configure(['date_format' => 'dmy', 'timezone' => 'America/Bogota']);
    assertSame('14/09/2026', Format::date('2026-09-14'));
    assertSame('14/09/2026 19:30', Format::dateTime('2026-09-15 00:30:00'), 'UTC midnight is still the 14th in Bogotá');

    Format::configure(['date_format' => 'mdy', 'timezone' => 'Not/AZone']);
    assertSame('09/14/2026', Format::date('2026-09-14'));
    assertSame('UTC', Format::timezone(), 'invalid zone falls back to UTC');

    Format::configure(['date_format' => 'ymd']);
    assertSame('2026-09-14', Format::date('2026-09-14'));
    Format::configure([]);
});

test('Decimal::negate, equals and isPositive', function () {
    assertSame('-12.5', Decimal::negate('12.5'));
    assertSame('3', Decimal::negate('-3'));
    assertSame('0', Decimal::negate('0'));
    assertSame('0.00', Decimal::negate('-0.00'));
    assertSame(true, Decimal::equals('1.50', '1.5'));
    assertSame(true, Decimal::equals('10', '10.00000000'));
    assertSame(false, Decimal::equals('0.00000001', '0'));
    assertSame(true, Decimal::isPositive('0.00000001'));
    assertSame(false, Decimal::isPositive('0.000'));
    assertSame(false, Decimal::isPositive('-1'));
});

test('translation placeholders that share a prefix are filled correctly', function () {
    assertSame('Page 2 of 7', t('transactions.page', ['page' => 2, 'pages' => 7]));
    assertSame('Page 2 of 7', t('transactions.page', ['pages' => 7, 'page' => 2]), 'order does not matter');
    assertSame('missing.key', t('missing.key', ['x' => 1]));
});
