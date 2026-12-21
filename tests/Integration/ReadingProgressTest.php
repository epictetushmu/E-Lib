<?php

namespace Tests\Integration;

use App\Models\Books;
use App\Models\ReadingProgress;
use MongoDB\BSON\ObjectId;
use MongoDB\BSON\UTCDateTime;
use Tests\Support\IntegrationTestCase;

class ReadingProgressTest extends IntegrationTestCase
{
    private const ALICE = 'aaaaaaaaaaaaaaaaaaaaaaa1';
    private const BOB = 'aaaaaaaaaaaaaaaaaaaaaaa2';

    private ReadingProgress $progress;

    protected function setUp(): void
    {
        parent::setUp();
        $this->progress = new ReadingProgress($this->db);
    }

    private function book(string $title, string $status = 'public'): string
    {
        $id = new ObjectId();
        $this->mongo->selectCollection('Books')->insertOne(['_id' => $id, 'title' => $title, 'status' => $status]);
        return (string) $id;
    }

    /** Save, then pin updated_at so the order doesn't depend on two saves landing in the same millisecond. */
    private function saveAt(string $userId, string $bookId, int $page, int $total, int $minutesAgo): void
    {
        $this->progress->save($userId, $bookId, $page, $total);
        $this->mongo->selectCollection('ReadingProgress')->updateOne(
            ['_id' => "$userId:$bookId"],
            ['$set' => ['updated_at' => new UTCDateTime((time() - $minutesAgo * 60) * 1000)]]
        );
    }

    public function testSaveUpsertsOneDocPerUserAndBook(): void
    {
        $book = $this->book('Odyssey');
        $this->progress->save(self::ALICE, $book, 3, 100);
        $this->progress->save(self::ALICE, $book, 42, 100);
        $this->progress->save(self::BOB, $book, 7, 100);

        $this->assertSame(2, $this->mongo->selectCollection('ReadingProgress')->countDocuments());
        $this->assertSame(42, $this->progress->get(self::ALICE, $book)['page']);
        $this->assertSame(7, $this->progress->get(self::BOB, $book)['page']);
        $this->assertNull($this->progress->get(self::ALICE, $this->book('Unread')));
    }

    public function testInProgressListsUnfinishedPublicBooksMostRecentFirst(): void
    {
        $older = $this->book('Older');
        $newer = $this->book('Newer');
        $finished = $this->book('Finished');
        $draft = $this->book('Draft', 'draft');
        $this->saveAt(self::ALICE, $older, 5, 100, 60);
        $this->saveAt(self::ALICE, $newer, 50, 100, 1);
        $this->saveAt(self::ALICE, $finished, 100, 100, 0);
        $this->saveAt(self::ALICE, $draft, 5, 100, 0);
        $this->saveAt(self::ALICE, (string) new ObjectId(), 5, 100, 0); // its book is gone
        $this->saveAt(self::BOB, $older, 5, 100, 0);

        $rows = $this->progress->inProgressFor(self::ALICE, 10);

        $this->assertSame([$newer, $older], array_column($rows, 'book_id'));
        $this->assertSame('Newer', $rows[0]['book']['title']);
        $this->assertCount(1, $this->progress->inProgressFor(self::ALICE, 1));
    }

    public function testDeletingABookDeletesItsProgress(): void
    {
        $book = $this->book('Doomed');
        $kept = $this->book('Kept');
        $this->progress->save(self::ALICE, $book, 3, 10);
        $this->progress->save(self::BOB, $book, 4, 10);
        $this->progress->save(self::ALICE, $kept, 5, 10);

        (new Books($this->db))->deleteBook($book);

        $this->assertNull($this->progress->get(self::ALICE, $book));
        $this->assertNull($this->progress->get(self::BOB, $book));
        $this->assertNotNull($this->progress->get(self::ALICE, $kept));
    }
}
