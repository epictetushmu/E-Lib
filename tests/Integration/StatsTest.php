<?php

namespace Tests\Integration;

use App\Models\Loans;
use App\Models\SearchLog;
use App\Services\BookService;
use MongoDB\BSON\UTCDateTime;
use Tests\Support\IntegrationTestCase;

/**
 * The aggregations behind GET /api/v1/admin/stats, on a real MongoDB (CI: 4.4).
 */
class StatsTest extends IntegrationTestCase
{
    private const BOOK_A = 'bbbbbbbbbbbbbbbbbbbbbbb1';
    private const BOOK_B = 'bbbbbbbbbbbbbbbbbbbbbbb2';
    private const ALICE = 'aaaaaaaaaaaaaaaaaaaaaaa1';
    private const BOB = 'aaaaaaaaaaaaaaaaaaaaaaa2';
    private const CAROL = 'aaaaaaaaaaaaaaaaaaaaaaa3';

    private Loans $loans;
    private SearchLog $searchLog;

    protected function setUp(): void
    {
        parent::setUp();
        $this->loans = new Loans($this->db);
        $this->searchLog = new SearchLog($this->db);
    }

    public function testMostBorrowedCountsLoansNotUncollectedReservations(): void
    {
        $this->loans->borrow(self::BOOK_A, self::ALICE, 5, 14);
        $this->loans->borrow(self::BOOK_A, self::BOB, 5, 14);
        $this->loans->borrow(self::BOOK_B, self::ALICE, 5, 14);
        $this->loans->reserve(self::BOOK_B, self::BOB, 5);
        $this->loans->reserve(self::BOOK_B, self::CAROL, 5);

        $this->assertSame([
            ['book_id' => self::BOOK_A, 'count' => 2],
            ['book_id' => self::BOOK_B, 'count' => 1],
        ], $this->loans->mostBorrowed(10));
        $this->assertCount(1, $this->loans->mostBorrowed(1));
    }

    public function testWaitlistLengthsLongestFirst(): void
    {
        $this->loans->joinWaitlist(self::BOOK_A, self::ALICE);
        $this->loans->joinWaitlist(self::BOOK_B, self::ALICE);
        $this->loans->joinWaitlist(self::BOOK_B, self::BOB);

        $this->assertSame([
            ['book_id' => self::BOOK_B, 'count' => 2],
            ['book_id' => self::BOOK_A, 'count' => 1],
        ], $this->loans->waitlistLengths(10));
    }

    public function testOpenLoansGiveTheOverdueStateLoanStateUses(): void
    {
        $this->loans->checkOut(self::BOOK_A, self::ALICE, 3, 14);       // out
        $this->loans->checkOut(self::BOOK_A, self::BOB, 3, 14);         // made overdue below
        $this->loans->borrow(self::BOOK_B, self::ALICE, 3, 14);         // PDF, active
        $this->loans->borrow(self::BOOK_B, self::BOB, 3, 14);           // PDF, expired below
        $this->loans->reserve(self::BOOK_A, self::CAROL, 3);            // reservation, not a loan
        $this->loans->checkOut(self::BOOK_B, self::CAROL, 3, 14);
        $this->loans->returnBook(self::BOOK_B, self::CAROL);            // returned

        $past = new UTCDateTime((time() - 86400) * 1000);
        $history = $this->mongo->selectCollection('LoanHistory');
        $history->updateOne(['book_id' => self::BOOK_A, 'user_id' => self::BOB], ['$set' => ['due_at' => $past]]);
        $history->updateOne(['book_id' => self::BOOK_B, 'user_id' => self::BOB], ['$set' => ['due_at' => $past]]);

        $states = array_map(fn ($loan) => BookService::loanState($loan), $this->loans->openLoans());
        sort($states);
        $this->assertSame(['active', 'out', 'overdue'], $states);
    }

    public function testSearchLogNormalisesAndSkipsEmptyQueries(): void
    {
        $this->searchLog->log('catalog', '  Plato   Republic ', 3);
        $this->searchLog->log('content', 'plato republic', 0);
        $this->searchLog->log('catalog', '   ', 0);

        $docs = $this->mongo->selectCollection('SearchLog')->find([], ['sort' => ['_id' => 1]])->toArray();
        $this->assertCount(2, $docs);
        $this->assertSame('plato republic', $docs[0]['query']);
        $this->assertSame('catalog', $docs[0]['source']);
        $this->assertSame(3, $docs[0]['results']);
        $this->assertArrayNotHasKey('user_id', (array) $docs[0]);
    }

    public function testTopQueriesCountsTheLast30DaysAndZeroResultSearches(): void
    {
        foreach ([['euclid', 2], ['euclid', 2], ['aristotle', 0], ['homer', 0], ['homer', 0], ['homer', 4]] as [$q, $n]) {
            $this->searchLog->log('catalog', $q, $n);
        }
        // Older than the window: ignored even without the TTL index.
        $this->mongo->selectCollection('SearchLog')->insertOne([
            'query' => 'old', 'source' => 'catalog', 'results' => 0,
            'created_at' => new UTCDateTime((time() - 31 * 86400) * 1000),
        ]);

        $this->assertSame([
            ['query' => 'homer', 'count' => 3],
            ['query' => 'euclid', 'count' => 2],
            ['query' => 'aristotle', 'count' => 1],
        ], $this->searchLog->topQueries(false, 10));
        $this->assertSame([
            ['query' => 'homer', 'count' => 2],
            ['query' => 'aristotle', 'count' => 1],
        ], $this->searchLog->topQueries(true, 10));
    }
}
