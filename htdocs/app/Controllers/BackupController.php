<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Log;
use App\Core\Request;
use App\Core\Response;
use App\Core\Router;
use App\Services\DatabaseBackup;

/**
 * The administrator's backup of the whole database, every user included,
 * downloaded from Preferences › Data. Anyone else gets a plain 404: the
 * page does not admit to existing.
 */
final class BackupController
{
    public function download(Request $request): Response
    {
        if (!Auth::isAdmin()) {
            return Router::error(404, $request);
        }
        @set_time_limit(120);
        $withRates = ($request->query['rates'] ?? '') === '1';
        $backup = new DatabaseBackup();
        Log::event('backup.downloaded', ['rates' => $withRates]);
        $gzip = DatabaseBackup::canCompress();
        return Response::stream(
            static fn (callable $emit) => $backup->write($emit, $withRates, $gzip),
            $backup->filename($gzip),
            $gzip ? 'application/gzip' : 'application/sql; charset=utf-8',
        );
    }
}
