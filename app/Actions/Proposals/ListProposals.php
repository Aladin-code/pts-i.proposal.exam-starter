<?php

declare(strict_types=1);

namespace App\Actions\Proposals;

use App\Models\Proposal;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class ListProposals
{
    /**
     * @param  array{status?: string, grant_type?: string, q?: string, page?: int|string, per_page?: int|string}  $filters
     * @return LengthAwarePaginator<int, Proposal>
     */
    public function handle(User $user, array $filters): LengthAwarePaginator
    {
        $query = Proposal::query()->visibleTo($user);

        if (isset($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (isset($filters['grant_type'])) {
            $query->where('grant_type', $filters['grant_type']);
        }

        if (isset($filters['q'])) {
            $query->where('title', 'like', '%'.$filters['q'].'%');
        }

        return $query->latest()
            ->orderByDesc('id')
            ->paginate(
                perPage: (int) ($filters['per_page'] ?? 15),
                page: (int) ($filters['page'] ?? 1),
            )
            ->withQueryString();
    }
}
