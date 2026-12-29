<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Proposals\CreateProposal;
use App\Actions\Proposals\ViewProposal;
use App\Http\Controllers\Controller;
use App\Http\Requests\Proposals\StoreProposalRequest;
use App\Http\Resources\ProposalResource;
use Illuminate\Http\Request;

class ProposalController extends Controller
{
    public function show(Request $request, string $proposal, ViewProposal $action): ProposalResource
    {
        $proposal = $action->handle($request->user(), $proposal);

        return new ProposalResource($proposal);
    }

    public function store(StoreProposalRequest $request, CreateProposal $action): ProposalResource
    {
        $proposal = $action->handle($request->user(), $request->validated());

        return new ProposalResource($proposal);
    }
}
