<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Proposals\AssignProjectManager;
use App\Actions\Proposals\EndorseProposal;
use App\Actions\Proposals\SubmitProposal;
use App\Enums\ProposalStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Proposals\TransitionProposalRequest;
use App\Http\Resources\ProposalResource;

class ProposalTransitionController extends Controller
{
    public function store(
        TransitionProposalRequest $request,
        string $proposal,
        SubmitProposal $submit,
        EndorseProposal $endorse,
        AssignProjectManager $assignProjectManager,
    ): ProposalResource {
        $proposal = match ($request->validated('to')) {
            ProposalStatus::Assigned->value => $assignProjectManager->handle($request->user(), $proposal, $request->validated()),
            ProposalStatus::SeniorOfficerReview->value => $endorse->handle($request->user(), $proposal, $request->validated()),
            default => $submit->handle($request->user(), $proposal, $request->validated()),
        };

        return new ProposalResource($proposal);
    }
}
