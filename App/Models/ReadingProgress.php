<?php

namespace App\Models;

use MongoDB\BSON\UTCDateTime;

/**
 * The page each reader is on in each PDF: one document per user and book, _id "<userId>:<bookId>"
 * (like Waitlist and Friendships), so saving is a plain upsert and there's never a duplicate.
 * A book counts as finished once page reaches total_pages.
 */
class ReadingProgress extends BaseModel
{
    protected string $collection = 'ReadingProgress';

    public function save(string $userId, string $bookId, int $page, int $totalPages): void
    {
        $this->db->findOneAndUpdate(
            $this->collection,
            ['_id' => "$userId:$bookId"],
            ['$set' => [
                'user_id' => $userId,
                'book_id' => $bookId,
                'page' => $page,
                'total_pages' => $totalPages,
                'updated_at' => new UTCDateTime(),
            ]],
            ['upsert' => true]
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    public function get(string $userId, string $bookId): ?array
    {
        return $this->db->findOne($this->collection, ['_id' => "$userId:$bookId"]);
    }

    /**
     * Unfinished books the user has been reading, most recent first, each with its public book under `book`
     * (drafts and deleted books drop out here, before the limit).
     *
     * @return list<array<string, mixed>>
     */
    public function inProgressFor(string $userId, int $limit): array
    {
        return array_values($this->db->aggregate($this->collection, [
            ['$match' => ['user_id' => $userId, '$expr' => ['$lt' => ['$page', '$total_pages']]]],
            ['$sort' => ['updated_at' => -1]],
            ['$lookup' => [
                'from' => 'Books',
                'let' => ['bookId' => ['$toObjectId' => '$book_id']],
                'pipeline' => [
                    ['$match' => ['$expr' => ['$eq' => ['$_id', '$$bookId']], 'status' => 'public']],
                    ['$project' => ['title' => 1, 'author' => 1, 'status' => 1, 'loan_copies' => 1]],
                ],
                'as' => 'book',
            ]],
            ['$unwind' => '$book'],
            ['$limit' => $limit],
        ]));
    }

    public function deleteForBook(string $bookId): void
    {
        $this->db->delete($this->collection, ['book_id' => $bookId]);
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
