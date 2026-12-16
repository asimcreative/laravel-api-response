<?php

declare(strict_types=1);

namespace AsimCreative\ApiResponse\Tests\Fixtures;

use AsimCreative\ApiResponse\Concerns\ApiResponds;
use Illuminate\Http\JsonResponse;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Routing\Controller;

final class UserController extends Controller
{
    use ApiResponds;

    public function index(): JsonResponse
    {
        $paginator = new LengthAwarePaginator(
            [['id' => 1, 'name' => 'asim'], ['id' => 2, 'name' => 'sara']],
            5,
            2,
            1,
            ['path' => 'http://localhost/api/users'],
        );

        return $this->paginated(UserResource::collection($paginator));
    }

    public function show(): JsonResponse
    {
        return $this->success(new UserResource(['id' => 1, 'name' => 'asim']), 'User found.');
    }

    public function store(): JsonResponse
    {
        return $this->created(['id' => 3], 'User created.');
    }

    public function destroy(): JsonResponse
    {
        return $this->noContent();
    }

    public function missing(): JsonResponse
    {
        return $this->notFound('User not found.');
    }

    public function guest(): JsonResponse
    {
        return $this->unauthorized();
    }

    public function denied(): JsonResponse
    {
        return $this->forbidden();
    }

    public function invalid(): JsonResponse
    {
        return $this->validationError(['email' => ['The email field is required.']]);
    }

    public function failed(): JsonResponse
    {
        return $this->error('Payment gateway is down.', 503, null, ['retry_after' => 30]);
    }
}
