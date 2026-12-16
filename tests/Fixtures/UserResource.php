<?php

declare(strict_types=1);

namespace AsimCreative\ApiResponse\Tests\Fixtures;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class UserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->resource['id'],
            'name' => strtoupper($this->resource['name']),
        ];
    }
}
