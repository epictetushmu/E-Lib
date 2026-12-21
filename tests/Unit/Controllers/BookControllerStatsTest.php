<?php

namespace Tests\Unit\Controllers;

use App\Controllers\BookController;
use App\Services\BookService;
use App\Services\StatsService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use Tests\Support\InjectsMocks;

/**
 * BookController's statistics branches: GET /api/v1/admin/stats is admin-only (JwtAuthMiddleware only checks
 * for a valid token, so the controller must turn non-admins away), and only plain text catalog searches
 * are logged.
 */
class BookControllerStatsTest extends TestCase
{
    use InjectsMocks;

    protected function tearDown(): void
    {
        $_SESSION = [];
        $_GET = [];
    }

    private function controller(StatsService $stats, ?BookService $books = null): BookController
    {
        $controller = (new ReflectionClass(BookController::class))->newInstanceWithoutConstructor();
        $this->inject($controller, 'statsService', $stats);
        if ($books !== null) {
            $this->inject($controller, 'bookService', $books);
        }
        return $controller;
    }

    public function testNonAdminGetsNoStats(): void
    {
        $_SESSION = ['user_id' => 'aaaaaaaaaaaaaaaaaaaaaaa1'];
        $stats = $this->createMock(StatsService::class);
        $stats->expects($this->never())->method('adminStats');

        $this->controller($stats)->adminStats();
    }

    public function testAdminGetsTheStats(): void
    {
        $_SESSION = ['user_id' => 'aaaaaaaaaaaaaaaaaaaaaaa1', 'isAdmin' => true];
        $stats = $this->createMock(StatsService::class);
        $stats->expects($this->once())->method('adminStats')->willReturn(['loans' => []]);

        $this->controller($stats)->adminStats();
    }

    /**
     * @return array<string, array{array<string, mixed>, int, bool}>
     */
    public static function catalogRequests(): array
    {
        return [
            'plain text search' => [['q' => 'Euclid'], 1, true],
            'default sort sent explicitly' => [['q' => 'Euclid', 'sort' => 'title'], 1, true],
            'second page' => [['q' => 'Euclid', 'page' => '2'], 2, false],
            'filtered' => [['q' => 'Euclid', 'category' => ['Maths']], 1, false],
            'year range' => [['q' => 'Euclid', 'year_from' => '1990'], 1, false],
            're-sorted' => [['q' => 'Euclid', 'sort' => 'newest'], 1, false],
        ];
    }

    /**
     * @param array<string, mixed> $get
     */
    #[DataProvider('catalogRequests')]
    public function testOnlyPlainTextCatalogSearchesAreLogged(array $get, int $page, bool $logged): void
    {
        $_GET = $get;
        $books = $this->createMock(BookService::class);
        $books->method('catalog')->willReturn([
            'books' => [], 'total' => 0, 'page' => $page, 'pageSize' => 24, 'facets' => [], 'years' => null,
        ]);
        $stats = $this->createMock(StatsService::class);
        $stats->expects($logged ? $this->once() : $this->never())->method('logSearch')->with('catalog', 'Euclid', 0);

        $this->controller($stats, $books)->catalog();
    }

    public function testAdminSearchesAreNotLogged(): void
    {
        $_SESSION = ['user_id' => 'aaaaaaaaaaaaaaaaaaaaaaa1', 'isAdmin' => true];
        $_GET = ['q' => 'Euclid'];
        $books = $this->createMock(BookService::class);
        $books->method('catalog')->willReturn([
            'books' => [], 'total' => 0, 'page' => 1, 'pageSize' => 24, 'facets' => [], 'years' => null,
        ]);
        $stats = $this->createMock(StatsService::class);
        $stats->expects($this->never())->method('logSearch');

        $this->controller($stats, $books)->catalog();
    }
}
