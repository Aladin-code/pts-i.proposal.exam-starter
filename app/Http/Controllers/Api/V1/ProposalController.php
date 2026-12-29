<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Proposals\CreateProposal;
use App\Http\Controllers\Controller;
use App\Http\Requests\Proposals\StoreProposalRequest;
use App\Http\Resources\ProposalResource;

class ProposalController extends Controller
{
    public function store(StoreProposalRequest $request, CreateProposal $action): ProposalResource
    {
        $proposal = $action->handle($request->user(), $request->validated());

        return new ProposalResource($proposal);
    }
}
