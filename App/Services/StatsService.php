<?php

namespace App\Services;

use App\Helpers\Database\MongoHelper;
use App\Models\Books;
use App\Models\Loans;
use App\Models\SearchLog;

/**
 * The admin statistics page (GET /api/v1/admin/stats), and the search log it reads.
 */
class StatsService
{
    private const TOP = 10;

    private Books $books;
    private Loans $loans;
    private SearchLog $searchLog;

    public function __construct()
    {
        $this->books = new Books();
        $this->loans = new Loans();
        $this->searchLog = new SearchLog();
    }

    /**
     * @param 'catalog'|'content' $source
     */
    public function logSearch(string $source, string $query, int $results): void
    {
        $this->searchLog->log($source, $query, $results);
    }

    /**
     * @return array{
     *     loans: array{active: int, overdue: int, overdue_rate: float|null},
     *     most_borrowed: list<array{book_id: string, title: string|null, count: int}>,
     *     waitlists: list<array{book_id: string, title: string|null, count: int}>,
     *     popular_searches: list<array{query: string, count: int}>,
     *     zero_result_searches: list<array{query: string, count: int}>,
     *     search_days: int
     * }
     */
    public function adminStats(): array
    {
        $active = $overdue = 0;
        foreach ($this->loans->openLoans() as $loan) {
            $state = BookService::loanState($loan);
            $active += (int) in_array($state, ['active', 'out', 'overdue'], true);
            $overdue += (int) ($state === 'overdue');
        }

        return [
            'loans' => ['active' => $active, 'overdue' => $overdue, 'overdue_rate' => $active > 0 ? $overdue / $active : null],
            'most_borrowed' => $this->withTitles($this->loans->mostBorrowed(self::TOP)),
            // ponytail: top 20 lines only; page it if a library ever has more books with queues than that
            'waitlists' => $this->withTitles($this->loans->waitlistLengths(20)),
            'popular_searches' => $this->searchLog->topQueries(false, self::TOP),
            'zero_result_searches' => $this->searchLog->topQueries(true, self::TOP),
            'search_days' => SearchLog::RETENTION_DAYS,
        ];
    }

    /**
     * @param list<array{book_id: string, count: int}> $rows
     * @return list<array{book_id: string, title: string|null, count: int}>
     */
    private function withTitles(array $rows): array
    {
        $ids = array_map(fn ($row) => MongoHelper::createObjectId($row['book_id']), $rows);
        $titles = [];
        foreach ($this->books->findAll(['_id' => ['$in' => $ids]], ['projection' => ['title' => 1], 'limit' => 0]) as $book) {
            $titles[(string) $book['_id']] = (string) ($book['title'] ?? '');
        }
        return array_map(fn ($row) => [
            'book_id' => $row['book_id'],
            'title' => $titles[$row['book_id']] ?? null,
            'count' => $row['count'],
        ], $rows);
    }
}
