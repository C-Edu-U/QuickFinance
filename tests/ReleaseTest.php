<?php

declare(strict_types=1);

use App\Core\Release;
use Tests\Support\Fixtures;
use Tests\Support\HttpClient;

use function Tests\Support\assertContains;
use function Tests\Support\assertNotContains;
use function Tests\Support\assertSame;
use function Tests\Support\assertTrue;
use function Tests\Support\test;

test('release: the build holds what the host needs and nothing private', function () {
    $out = sys_get_temp_dir() . '/qf-release-test';
    $log = (string) shell_exec('php ' . escapeshellarg(dirname(__DIR__) . '/bin/release.php') . ' --out=' . escapeshellarg($out) . ' 2>&1');
    assertContains('QuickFinance 0.1.0', $log);
    try {
        // Private and temporary files stay home.
        assertSame(false, is_file("{$out}/htdocs/app/config.php"), 'no credentials');
        assertSame([], glob("{$out}/htdocs/storage/logs/*.log") ?: [], 'no logs');
        assertSame(true, is_file("{$out}/htdocs/storage/logs/.gitkeep") && is_file("{$out}/htdocs/storage/.htaccess"), 'the log folder and its guard');
        foreach (['index.php', '.htaccess', 'robots.txt', 'app/config.example.php', 'app/VERSION', 'assets/js/app.js', 'assets/vendor/bootstrap/bootstrap.min.css'] as $file) {
            assertSame(true, is_file("{$out}/htdocs/{$file}"), $file);
        }

        // The manifest names the migrations; install.sql holds them all, in order.
        $release = require "{$out}/htdocs/app/release.php";
        $expected = array_map(static fn ($f) => basename($f, '.sql'), glob(dirname(__DIR__) . '/database/migrations/*.sql'));
        assertSame($expected, $release['migrations']);
        assertSame('0.1.0', $release['version']);
        assertTrue((bool) preg_match('/^[0-9a-f]{7}$/', $release['commit']), 'the commit it was built from');
        $install = (string) file_get_contents("{$out}/install.sql");
        $at = -1;
        foreach ($expected as $name) {
            $pos = strpos($install, "INSERT IGNORE INTO schema_migrations (version) VALUES ('{$name}');");
            assertTrue($pos !== false && $pos > $at, "{$name} in install.sql, in order");
            $at = $pos;
        }
        assertSame(count($expected), count(glob("{$out}/migrations/*.sql")), 'and each on its own for upgrades');

        // The zip has the same files, intact.
        $zip = unzipAll((string) file_get_contents("{$out}/quickfinance-0.1.0.zip"));
        $manifest = (string) file_get_contents("{$out}/MANIFEST.txt");
        assertSame(count($zip), substr_count($manifest, "\n") - 2, 'every file listed');
        assertSame(file_get_contents("{$out}/htdocs/index.php"), $zip['index.php']);
        assertSame(false, isset($zip['app/config.php']));
        assertContains(hash('sha256', $zip['app/release.php']) . '  app/release.php', $manifest);
    } finally {
        shell_exec('rm -rf ' . escapeshellarg($out));
    }
});

test('release: plain HTTP goes to the configured https address, never to the request’s host', function () {
    $server = ['REQUEST_URI' => '/transactions?type=expense', 'HTTP_HOST' => 'evil.example'];
    assertSame('https://money.example.com/transactions?type=expense', Release::httpsRedirect($server, 'https://money.example.com', true));
    assertSame('https://money.example.com:8443/x', Release::httpsRedirect(['REQUEST_URI' => '/x'], 'https://money.example.com:8443/', true));
    assertSame(null, Release::httpsRedirect($server + ['HTTPS' => 'on'], 'https://money.example.com', true), 'already secure');
    assertSame(null, Release::httpsRedirect($server + ['HTTP_X_FORWARDED_PROTO' => 'https'], 'https://money.example.com', true), 'secure behind a proxy');
    assertSame(null, Release::httpsRedirect($server, 'https://money.example.com', false), 'switched off');
    assertSame(null, Release::httpsRedirect($server, 'http://localhost:8080', true), 'no https address to go to');
});

test('release: the health page reports the release and pending migrations', function () {
    $page = (new HttpClient())->get('/health?token=local')->body;
    assertContains('Version', $page);
    assertContains('0.1.0 (working copy)', $page);
    assertContains(count(Release::info()['migrations']) . ' applied, none pending', $page);
    assertContains('max_allowed_packet', $page);
    assertNotContains('HTTPS detected', $page);
    [, $member] = Fixtures::signedIn('Release Member');
    assertSame(404, $member->get('/health')->status, 'not for members');
});
