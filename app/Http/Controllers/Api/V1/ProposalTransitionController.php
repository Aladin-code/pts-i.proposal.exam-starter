<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Proposals\ApproveProposal;
use App\Actions\Proposals\AssignProjectManager;
use App\Actions\Proposals\DisapproveProposal;
use App\Actions\Proposals\EndorseProposal;
use App\Actions\Proposals\RecommendProposal;
use App\Actions\Proposals\ResubmitProposal;
use App\Actions\Proposals\ReturnIncompleteProposal;
use App\Actions\Proposals\ReturnToDivisionChief;
use App\Actions\Proposals\StartInHouseReview;
use App\Actions\Proposals\SubmitProposal;
use App\Enums\ProposalStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Proposals\TransitionProposalRequest;
use App\Http\Resources\ProposalResource;
use Illuminate\Validation\ValidationException;

class ProposalTransitionController extends Controller
{
    public function store(
        TransitionProposalRequest $request,
        string $proposal,
        SubmitProposal $submit,
        EndorseProposal $endorse,
        AssignProjectManager $assignProjectManager,
        ReturnToDivisionChief $returnToChief,
        StartInHouseReview $startInHouseReview,
        ReturnIncompleteProposal $returnIncomplete,
        ResubmitProposal $resubmit,
        RecommendProposal $recommend,
        ApproveProposal $approve,
        DisapproveProposal $disapprove,
    ): ProposalResource {
        $proposal = match ([$request->fromStatus(), $request->validated('to')]) {
            [ProposalStatus::Draft, ProposalStatus::DivisionReview->value] => $submit->handle($request->user(), $proposal, $request->validated()),
            [ProposalStatus::DivisionReview, ProposalStatus::SeniorOfficerReview->value] => $endorse->handle($request->user(), $proposal, $request->validated()),
            [ProposalStatus::SeniorOfficerReview, ProposalStatus::Assigned->value] => $assignProjectManager->handle($request->user(), $proposal, $request->validated()),
            [ProposalStatus::SeniorOfficerReview, ProposalStatus::DivisionReview->value] => $returnToChief->handle($request->user(), $proposal, $request->validated()),
            [ProposalStatus::Assigned, ProposalStatus::InHouseReview->value],
            [ProposalStatus::Resubmitted, ProposalStatus::InHouseReview->value] => $startInHouseReview->handle($request->user(), $proposal, $request->validated()),
            [ProposalStatus::InHouseReview, ProposalStatus::ReturnedIncomplete->value] => $returnIncomplete->handle($request->user(), $proposal, $request->validated()),
            [ProposalStatus::ReturnedIncomplete, ProposalStatus::Resubmitted->value] => $resubmit->handle($request->user(), $proposal, $request->validated()),
            [ProposalStatus::InHouseReview, ProposalStatus::RecommendedForApproval->value] => $recommend->handle($request->user(), $proposal, $request->validated()),
            [ProposalStatus::RecommendedForApproval, ProposalStatus::Approved->value] => $approve->handle($request->user(), $proposal, $request->validated()),
            [ProposalStatus::RecommendedForApproval, ProposalStatus::Disapproved->value] => $disapprove->handle($request->user(), $proposal, $request->validated()),
            default => throw ValidationException::withMessages([
                'to' => 'The selected transition is invalid for the current status.',
            ]),
        };

        return new ProposalResource($proposal);
    }
}
