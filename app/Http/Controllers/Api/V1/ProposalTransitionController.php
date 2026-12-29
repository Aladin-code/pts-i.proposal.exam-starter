<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Proposals\SubmitProposal;
use App\Http\Controllers\Controller;
use App\Http\Requests\Proposals\SubmitProposalRequest;
use App\Http\Resources\ProposalResource;

class ProposalTransitionController extends Controller
{
    public function store(SubmitProposalRequest $request, string $proposal, SubmitProposal $action): ProposalResource
    {
        $proposal = $action->handle($request->user(), $proposal, $request->validated());

        return new ProposalResource($proposal);
    }
}
