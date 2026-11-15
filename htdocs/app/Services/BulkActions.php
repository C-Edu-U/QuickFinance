<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Repositories\CategoryRepository;
use App\Repositories\TagRepository;
use App\Support\Text;
use InvalidArgumentException;
use PDO;
use Throwable;

/**
 * Actions on many movements at once, from the transactions page.
 * Ids that are not the user's are dropped before anything happens, and
 * each action runs in one transaction. Balances are never touched except
 * by delete: category, tags and the statistics flag do not move money.
 */
final class BulkActions
{
    public const ACTIONS = ['category', 'tag', 'untag', 'exclude', 'include', 'delete'];
    public const MAX_IDS = 500;

    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Database::connection();
    }

    /**
     * @param list<mixed> $ids
     * @param array<string, mixed> $input  category_id / tag, depending on the action
     * @return array{changed: int, skipped: int}
     * @throws InvalidArgumentException with a translated message on bad input
     */
    public function apply(int $userId, string $action, array $ids, array $input): array
    {
        if (!in_array($action, self::ACTIONS, true)) {
            throw new InvalidArgumentException(t('bulk.errors.action'));
        }
        $owned = $this->owned($userId, $ids);
        if ($owned === []) {
            throw new InvalidArgumentException(t('bulk.errors.none'));
        }

        $this->db->beginTransaction();
        try {
            $result = match ($action) {
                'category' => $this->setCategory($userId, $owned, $input['category_id'] ?? null),
                'tag'      => $this->tag($userId, $owned, (string) ($input['tag'] ?? ''), true),
                'untag'    => $this->tag($userId, $owned, (string) ($input['tag'] ?? ''), false),
                'exclude'  => $this->setExcluded($userId, $owned, true),
                'include'  => $this->setExcluded($userId, $owned, false),
                'delete'   => $this->delete($userId, $owned),
            };
            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
        return $result;
    }

    /**
     * The user's own operations among $ids, with their types.
     *
     * @param list<mixed> $ids
     * @return array<int, string> id => type
     */
    private function owned(int $userId, array $ids): array
    {
        $clean = [];
        foreach (array_slice($ids, 0, self::MAX_IDS) as $id) {
            $id = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($id !== false) {
                $clean[$id] = $id;
            }
        }
        if ($clean === []) {
            return [];
        }
        $stmt = $this->db->prepare('SELECT id, type FROM operations WHERE user_id = ? AND id IN (' . self::marks($clean) . ')');
        $stmt->execute([$userId, ...array_values($clean)]);
        return array_map('strval', $stmt->fetchAll(PDO::FETCH_KEY_PAIR));
    }

    /** Only movements of the category's kind take it; the rest are skipped. @param array<int, string> $owned */
    private function setCategory(int $userId, array $owned, mixed $categoryId): array
    {
        $id = filter_var($categoryId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $category = $id === false ? null : (new CategoryRepository($this->db))->find($userId, $id);
        if ($category === null || $category['archived_at'] !== null) {
            throw new InvalidArgumentException(t('movements.errors.category'));
        }
        $matching = array_keys(array_filter($owned, static fn (string $type) => $type === $category['kind']));
        if ($matching !== []) {
            $this->db->prepare(
                "UPDATE entries SET category_id = ? WHERE user_id = ? AND role = 'main' AND operation_id IN (" . self::marks($matching) . ')'
            )->execute([(int) $category['id'], $userId, ...$matching]);
            $this->touch($userId, $matching);
        }
        return ['changed' => count($matching), 'skipped' => count($owned) - count($matching)];
    }

    /** @param array<int, string> $owned */
    private function tag(int $userId, array $owned, string $name, bool $add): array
    {
        $name = ltrim(Text::clean($name), '#');
        if ($name === '' || Text::length($name) > MovementInput::TAG_MAX) {
            throw new InvalidArgumentException(t('bulk.errors.tag', ['max' => MovementInput::TAG_MAX]));
        }
        $ids = array_keys($owned);
        if ($add) {
            [$tagId] = (new TagRepository($this->db))->idsFor($userId, [$name]);
            $stmt = $this->db->prepare('INSERT IGNORE INTO operation_tags (operation_id, tag_id) VALUES (?, ?)');
            $changed = 0;
            foreach ($ids as $opId) {
                $stmt->execute([$opId, $tagId]);
                $changed += $stmt->rowCount();
            }
        } else {
            $stmt = $this->db->prepare(
                'DELETE ot FROM operation_tags ot JOIN tags t ON t.id = ot.tag_id
                 WHERE t.user_id = ? AND t.name = ? AND ot.operation_id IN (' . self::marks($ids) . ')'
            );
            $stmt->execute([$userId, $name, ...$ids]);
            $changed = $stmt->rowCount();
        }
        if ($changed > 0) {
            $this->touch($userId, $ids);
        }
        return ['changed' => $changed, 'skipped' => count($ids) - $changed];
    }

    /** @param array<int, string> $owned */
    private function setExcluded(int $userId, array $owned, bool $exclude): array
    {
        $ids = array_keys($owned);
        $stmt = $this->db->prepare('UPDATE operations SET exclude_from_stats = ? WHERE user_id = ? AND id IN (' . self::marks($ids) . ')');
        $stmt->execute([$exclude ? 1 : 0, $userId, ...$ids]);
        return ['changed' => $stmt->rowCount(), 'skipped' => count($ids) - $stmt->rowCount()];
    }

    /** Entries and tag links go with each operation (ON DELETE CASCADE). @param array<int, string> $owned */
    private function delete(int $userId, array $owned): array
    {
        $ids = array_keys($owned);
        $stmt = $this->db->prepare('DELETE FROM operations WHERE user_id = ? AND id IN (' . self::marks($ids) . ')');
        $stmt->execute([$userId, ...$ids]);
        return ['changed' => $stmt->rowCount(), 'skipped' => 0];
    }

    /** Marks the movements as edited (their category or tags changed). @param list<int> $ids */
    private function touch(int $userId, array $ids): void
    {
        $this->db->prepare('UPDATE operations SET updated_at = UTC_TIMESTAMP() WHERE user_id = ? AND id IN (' . self::marks($ids) . ')')
            ->execute([$userId, ...$ids]);
    }

    /** @param array<mixed> $values */
    private static function marks(array $values): string
    {
        return implode(',', array_fill(0, count($values), '?'));
    }
}
