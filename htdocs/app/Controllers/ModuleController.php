<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Response;

/** Shell page for modules that are planned but not built yet. */
final class ModuleController
{
    public function placeholder(string $id): Response
    {
        $item = null;
        foreach (require APP_PATH . '/navigation.php' as $entry) {
            if (($entry['id'] ?? null) === $id) {
                $item = $entry;
                break;
            }
        }

        return Response::view('pages/placeholder', [
            'title'  => t('nav.' . $id),
            'active' => $id,
            'module' => $id,
            'sprint' => $item['sprint'] ?? '?',
        ]);
    }
}
