<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\CategoryRepository;
use App\Support\Text;

/** Validates category editor input. Errors are keyed by form field. */
final class CategoryInput
{
    public const NAME_MAX = 40;
    public const GROUP_MAX = 40;
    public const KINDS = ['expense', 'income'];

    /**
     * @param array<string, mixed> $input
     * @param string|null $fixedKind  kind of an existing category (never changes on edit)
     * @return array{0: array{kind: string, name: string, icon: string, color: string, group_name: string}, 1: array<string, string>}
     */
    public static function validate(array $input, int $userId, ?string $fixedKind = null, ?int $exceptId = null): array
    {
        $kind = $fixedKind ?? (string) ($input['kind'] ?? '');
        $data = [
            'kind'       => $kind,
            'name'       => Text::clean($input['name'] ?? ''),
            'group_name' => Text::clean($input['group_name'] ?? ''),
            'icon'       => trim((string) ($input['icon'] ?? '')),
            'color'      => strtolower(trim((string) ($input['color'] ?? ''))),
        ];

        $errors = [];
        if (!in_array($kind, self::KINDS, true)) {
            $errors['kind'] = t('categories.errors.kind');
        }
        if ($data['name'] === '') {
            $errors['name'] = t('categories.errors.name_required');
        } elseif (Text::length($data['name']) > self::NAME_MAX) {
            $errors['name'] = t('categories.errors.name_long', ['max' => self::NAME_MAX]);
        } elseif (!isset($errors['kind']) && (new CategoryRepository())->nameTaken($userId, $kind, $data['name'], $exceptId)) {
            $errors['name'] = t('categories.errors.name_taken');
        }
        if (Text::length($data['group_name']) > self::GROUP_MAX) {
            $errors['group_name'] = t('categories.errors.group_long', ['max' => self::GROUP_MAX]);
        }
        if (!preg_match('/^bi-[a-z0-9-]{1,36}$/', $data['icon'])) {
            $errors['icon'] = t('categories.errors.icon');
        }
        if (!preg_match('/^#[0-9a-f]{6}$/', $data['color'])) {
            $errors['color'] = t('categories.errors.color');
        }
        return [$data, $errors];
    }
}
