<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Proposals\CreateProposal;
use App\Actions\Proposals\DeleteProposal;
use App\Actions\Proposals\ListProposals;
use App\Actions\Proposals\UpdateProposal;
use App\Actions\Proposals\ViewProposal;
use App\Http\Controllers\Controller;
use App\Http\Requests\Proposals\ListProposalsRequest;
use App\Http\Requests\Proposals\StoreProposalRequest;
use App\Http\Requests\Proposals\UpdateProposalRequest;
use App\Http\Resources\ProposalResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\Response;

class ProposalController extends Controller
{
    public function index(ListProposalsRequest $request, ListProposals $action): AnonymousResourceCollection
    {
        $proposals = $action->handle($request->user(), $request->validated());

        return ProposalResource::collection($proposals);
    }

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

    public function update(UpdateProposalRequest $request, string $proposal, UpdateProposal $action): ProposalResource
    {
        $proposal = $action->handle($request->user(), $proposal, $request->validated());

        return new ProposalResource($proposal);
    }

    public function destroy(Request $request, string $proposal, DeleteProposal $action): Response
    {
        $action->handle($request->user(), $proposal);

        return response()->noContent();
    }
}
