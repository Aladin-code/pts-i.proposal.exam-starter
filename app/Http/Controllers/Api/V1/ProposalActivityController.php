<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Proposals\ListProposalActivities;
use App\Http\Controllers\Controller;
use App\Http\Resources\ActivityResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ProposalActivityController extends Controller
{
    public function index(Request $request, string $proposal, ListProposalActivities $action): AnonymousResourceCollection
    {
        return ActivityResource::collection($action->handle($request->user(), $proposal));
    }
}
