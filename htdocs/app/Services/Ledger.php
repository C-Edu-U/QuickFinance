<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\OperationRepository;
use App\Repositories\TagRepository;
use Throwable;

/**
 * The only way movements are written. Each save or delete is one database
 * transaction: the operation, all its entries and its tags change together
 * or not at all, so balances can never be half-updated.
 */
final class Ledger
{
    private OperationRepository $operations;

    public function __construct(?OperationRepository $operations = null)
    {
        $this->operations = $operations ?? new OperationRepository();
    }

    /**
     * Creates a movement, or replaces one when $id is given.
     *
     * @param array<string, mixed> $input  the dialog's fields
     * @param int|null $importId  the CSV import a new movement comes from
     * @return array{0: ?int, 1: array<string, string>} operation id, or validation errors
     */
    public function save(int $userId, array $input, ?int $id = null, ?int $importId = null): array
    {
        $existing = null;
        if ($id !== null) {
            $existing = $this->operations->find($userId, $id);
            if ($existing === null) {
                return [null, ['_' => 'not_found']];
            }
        }

        [$movement, $errors] = MovementInput::validate($input, $userId, $existing);
        if ($movement === null) {
            return [null, $errors];
        }

        $db = $this->operations->db();
        $db->beginTransaction();
        try {
            if ($id === null) {
                $id = $this->operations->insert($userId, $movement['operation'] + ['import_id' => $importId]);
            } else {
                $this->operations->update($userId, $id, $movement['operation']);
            }
            $this->operations->replaceEntries($userId, $id, $movement['entries']);
            $tags = new TagRepository($db);
            $tags->setForOperation($id, $tags->idsFor($userId, $movement['tags']));
            $db->commit();
        } catch (Throwable $e) {
            $db->rollBack();
            throw $e;
        }
        return [$id, []];
    }

    /** @return bool false when the movement does not exist for this user */
    public function delete(int $userId, int $id): bool
    {
        if ($this->operations->find($userId, $id) === null) {
            return false;
        }
        // Entries and tag links go with it (ON DELETE CASCADE).
        $this->operations->delete($userId, $id);
        return true;
    }
}
