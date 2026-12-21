<?php

namespace App\Models;

use MongoDB\BSON\UTCDateTime;

/**
 * One document per text search (catalog or content search), for the admin statistics page: what readers
 * look for, and what finds nothing. Anonymous on purpose — no user id, just the normalised query.
 *
 * Old entries are dropped by the TTL index from scripts/db-setup.php; the queries also filter by age, so
 * stats stay right on a database where the index hasn't been created yet.
 */
class SearchLog extends BaseModel
{
    protected string $collection = 'SearchLog';

    public const RETENTION_DAYS = 30;
    private const MAX_QUERY_LENGTH = 200;

    /**
     * Record a search. Never throws: a failed log must not break the search it describes.
     *
     * @param 'catalog'|'content' $source
     */
    public function log(string $source, string $query, int $results): void
    {
        $query = mb_substr(mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $query))), 0, self::MAX_QUERY_LENGTH);
        if ($query === '') {
            return;
        }
        try {
            $this->db->insert($this->collection, [
                'query' => $query, 'source' => $source, 'results' => $results, 'created_at' => new UTCDateTime(),
            ]);
        } catch (\Throwable $e) {
            error_log('Search log failed: ' . $e->getMessage());
        }
    }

    /**
     * Most frequent queries of the last RETENTION_DAYS, optionally only those that found nothing.
     *
     * ponytail: groups every logged search of the window on each stats page view — fine up to a few hundred
     * thousand searches a month; beyond that, keep per-day counts (upsert on query+day) instead of raw rows.
     *
     * @return list<array{query: string, count: int}>
     */
    public function topQueries(bool $zeroResultsOnly, int $limit): array
    {
        $match = ['created_at' => ['$gte' => new UTCDateTime((time() - self::RETENTION_DAYS * 86400) * 1000)]];
        if ($zeroResultsOnly) {
            $match['results'] = 0;
        }
        $rows = $this->db->aggregate($this->collection, [
            ['$match' => $match],
            ['$group' => ['_id' => '$query', 'count' => ['$sum' => 1]]],
            ['$sort' => ['count' => -1, '_id' => 1]],
            ['$limit' => $limit],
        ]);
        return array_map(fn ($row) => ['query' => (string) $row['_id'], 'count' => (int) $row['count']], $rows);
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, string>
     */
    public function validate(array $data): array
    {
        return [];
    }
}
