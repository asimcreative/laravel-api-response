<?php

declare(strict_types=1);

namespace AsimCreative\ApiResponse\Tests\Feature;

use AsimCreative\ApiResponse\Tests\Fixtures\UserResource;
use AsimCreative\ApiResponse\Tests\TestCase;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Pagination\Cursor;
use Illuminate\Pagination\CursorPaginator;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use InvalidArgumentException;

final class PaginationAndResourceTest extends TestCase
{
    /**
     * @return array<int, array{id: int, name: string}>
     */
    private function users(): array
    {
        return [
            ['id' => 3, 'name' => 'asim'],
            ['id' => 4, 'name' => 'sara'],
        ];
    }

    private function lengthAware(): LengthAwarePaginator
    {
        return new LengthAwarePaginator($this->users(), 5, 2, 2, ['path' => 'http://localhost/api/users']);
    }

    public function test_length_aware_paginator(): void
    {
        $this->wrap($this->api()->paginated($this->lengthAware(), 'Users.'))
            ->assertOk()
            ->assertExactJson([
                'success' => true,
                'message' => 'Users.',
                'data' => $this->users(),
                'errors' => null,
                'meta' => [
                    'pagination' => [
                        'current_page' => 2,
                        'per_page' => 2,
                        'count' => 2,
                        'from' => 3,
                        'to' => 4,
                        'total' => 5,
                        'last_page' => 3,
                        'has_more_pages' => true,
                        'links' => [
                            'first' => 'http://localhost/api/users?page=1',
                            'last' => 'http://localhost/api/users?page=3',
                            'prev' => 'http://localhost/api/users?page=1',
                            'next' => 'http://localhost/api/users?page=3',
                        ],
                    ],
                ],
            ]);
    }

    public function test_simple_paginator(): void
    {
        $paginator = new Paginator([['id' => 1], ['id' => 2], ['id' => 3]], 2, 1, ['path' => 'http://localhost/api/posts']);

        $this->wrap($this->api()->paginated($paginator))
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.pagination.current_page', 1)
            ->assertJsonPath('meta.pagination.per_page', 2)
            ->assertJsonPath('meta.pagination.has_more_pages', true)
            ->assertJsonPath('meta.pagination.links.prev', null)
            ->assertJsonPath('meta.pagination.links.next', 'http://localhost/api/posts?page=2')
            ->assertJsonMissingPath('meta.pagination.total');
    }

    public function test_cursor_paginator(): void
    {
        $items = [['id' => 1], ['id' => 2], ['id' => 3]];
        $paginator = new CursorPaginator($items, 2, null, [
            'path' => 'http://localhost/api/feed',
            'parameters' => ['id'],
        ]);

        $response = $this->wrap($this->api()->paginated($paginator));

        $response->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.pagination.per_page', 2)
            ->assertJsonPath('meta.pagination.count', 2)
            ->assertJsonPath('meta.pagination.has_more_pages', true)
            ->assertJsonPath('meta.pagination.prev_cursor', null);

        $next = $response->json('meta.pagination.next_cursor');
        $this->assertIsString($next);
        $this->assertSame(2, Cursor::fromEncoded($next)?->parameter('id'));
        $this->assertStringContainsString('cursor=', (string) $response->json('meta.pagination.links.next'));
    }

    public function test_resource_collection_from_paginator(): void
    {
        $collection = UserResource::collection($this->lengthAware());

        $this->wrap($this->api()->paginated($collection))
            ->assertJsonPath('data', [
                ['id' => 3, 'name' => 'ASIM'],
                ['id' => 4, 'name' => 'SARA'],
            ])
            ->assertJsonPath('meta.pagination.total', 5)
            ->assertJsonPath('meta.pagination.current_page', 2);
    }

    public function test_paginated_merges_extra_meta(): void
    {
        $this->wrap($this->api()->paginated($this->lengthAware(), null, ['filters' => ['status' => 'active']]))
            ->assertJsonPath('meta.filters.status', 'active')
            ->assertJsonPath('meta.pagination.total', 5);
    }

    public function test_pagination_meta_key_is_configurable(): void
    {
        config()->set('api-response.pagination_key', 'page');

        $this->wrap($this->api()->paginated($this->lengthAware()))
            ->assertJsonPath('meta.page.total', 5)
            ->assertJsonMissingPath('meta.pagination');
    }

    public function test_success_also_unwraps_paginators(): void
    {
        $this->wrap($this->api()->success($this->lengthAware()))
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.pagination.total', 5);
    }

    public function test_paginated_rejects_a_collection_without_a_paginator(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->api()->paginated(UserResource::collection($this->users()));
    }

    public function test_single_json_resource_is_unwrapped(): void
    {
        $this->wrap($this->api()->success(new UserResource(['id' => 1, 'name' => 'asim'])))
            ->assertExactJson([
                'success' => true,
                'message' => null,
                'data' => ['id' => 1, 'name' => 'ASIM'],
                'errors' => null,
                'meta' => null,
            ]);
    }

    public function test_resource_wrap_setting_does_not_double_wrap(): void
    {
        JsonResource::wrap('data');

        $this->wrap($this->api()->success(new UserResource(['id' => 1, 'name' => 'asim'])))
            ->assertJsonPath('data.id', 1)
            ->assertJsonMissingPath('data.data');
    }

    public function test_plain_resource_collection(): void
    {
        $this->wrap($this->api()->success(UserResource::collection($this->users())))
            ->assertJsonPath('data.0.name', 'ASIM')
            ->assertJsonPath('data.1.name', 'SARA')
            ->assertJsonPath('meta', null);
    }

    public function test_resource_additional_data_goes_to_meta(): void
    {
        $resource = (new UserResource(['id' => 1, 'name' => 'asim']))->additional(['version' => 'v2']);

        $this->wrap($this->api()->success($resource, null, 200, ['request_id' => 'r1']))
            ->assertJsonPath('meta.version', 'v2')
            ->assertJsonPath('meta.request_id', 'r1');
    }
}
