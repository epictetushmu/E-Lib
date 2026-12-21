<?php

namespace Tests\Unit\Services;

use App\Models\Books;
use App\Models\Loans;
use App\Models\SearchLog;
use App\Services\StatsService;
use Tests\Support\ServiceTestCase;

class StatsServiceTest extends ServiceTestCase
{
    private const LIVE = 'aaaaaaaaaaaaaaaaaaaaaaa1';
    private const DELETED = 'aaaaaaaaaaaaaaaaaaaaaaa2';

    public function testDeletedBooksAreLeftOutOfTheBookLists(): void
    {
        $loans = $this->createStub(Loans::class);
        $loans->method('openLoans')->willReturn([]);
        $loans->method('mostBorrowed')->willReturn([
            ['book_id' => self::DELETED, 'count' => 5],
            ['book_id' => self::LIVE, 'count' => 3],
        ]);
        $loans->method('waitlistLengths')->willReturn([['book_id' => self::DELETED, 'count' => 2]]);
        $books = $this->createStub(Books::class);
        $books->method('findAll')->willReturn([['_id' => self::LIVE, 'title' => 'Elements']]);
        $searchLog = $this->createStub(SearchLog::class);
        $searchLog->method('topQueries')->willReturn([]);

        $service = $this->makeService(StatsService::class, 'loans', $loans);
        $this->inject($service, 'books', $books);
        $this->inject($service, 'searchLog', $searchLog);
        $stats = $service->adminStats();

        $this->assertSame([['book_id' => self::LIVE, 'title' => 'Elements', 'count' => 3]], $stats['most_borrowed']);
        $this->assertSame([], $stats['waitlists']);
    }
}
