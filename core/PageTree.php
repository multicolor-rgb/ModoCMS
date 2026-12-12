<?php
declare(strict_types=1);

namespace Core;

use PDO;

/**
 * Helpers for the page hierarchy.
 *
 * Every traversal keeps a visited set and a hard depth limit, so a corrupt
 * parent_id cycle (A -> B -> A) can never hang a request or a selector.
 */
final class PageTree
{
    private const MAX_DEPTH = 100;

    /** @return array<int,int> direct and indirect children of a page */
    public static function descendantIds(int $pageId, bool $includeDeleted = false): array
    {
        if ($pageId <= 0) {
            return [];
        }

        $db = Database::getConnection();
        $stmt = $db->prepare("SELECT id, parent_id FROM pages" . ($includeDeleted ? "" : " WHERE deleted_at IS NULL"));
        $stmt->execute();
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $children = [];
        foreach ($rows as $row) {
            $parent = (int) ($row['parent_id'] ?? 0);
            if ($parent > 0) {
                $children[$parent][] = (int) $row['id'];
            }
        }

        $result = [];
        $visited = [$pageId => true];
        $queue = [$pageId];
        $depth = 0;

        while ($queue !== [] && $depth++ < self::MAX_DEPTH) {
            $next = [];
            foreach ($queue as $id) {
                foreach ($children[$id] ?? [] as $childId) {
                    if (isset($visited[$childId])) {
                        continue;
                    }
                    $visited[$childId] = true;
                    $result[] = $childId;
                    $next[] = $childId;
                }
            }
            $queue = $next;
        }

        return $result;
    }

    /**
     * Whether $candidateId is one of $ancestorId's descendants (or the same id).
     */
    public static function isDescendantOrSelf(int $candidateId, int $ancestorId): bool
    {
        if ($candidateId <= 0 || $ancestorId <= 0) {
            return false;
        }
        if ($candidateId === $ancestorId) {
            return true;
        }

        return in_array($candidateId, self::descendantIds($ancestorId), true);
    }

    /** Whether setting $parentId on $pageId would create a parent cycle. */
    public static function wouldCreateCycle(int $pageId, int $parentId): bool
    {
        return $pageId > 0 && $parentId > 0 && self::isDescendantOrSelf($parentId, $pageId);
    }

    /** @return array<int,int> ancestor ids, nearest first, cycle-safe */
    public static function ancestorIds(int $pageId): array
    {
        if ($pageId <= 0) {
            return [];
        }

        $db = Database::getConnection();
        $stmt = $db->prepare("SELECT parent_id FROM pages WHERE id = :id LIMIT 1");
        $result = [];
        $visited = [$pageId => true];
        $current = $pageId;

        for ($depth = 0; $depth < self::MAX_DEPTH; $depth++) {
            $stmt->execute([':id' => $current]);
            $parentId = (int) ($stmt->fetchColumn() ?: 0);
            if ($parentId <= 0 || isset($visited[$parentId])) {
                break;
            }
            $visited[$parentId] = true;
            $result[] = $parentId;
            $current = $parentId;
        }

        return $result;
    }
}
