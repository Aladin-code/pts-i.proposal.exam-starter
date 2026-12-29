<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Assignees\ListAssignees;
use App\Http\Controllers\Controller;
use App\Http\Resources\AssigneeResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class AssigneeController extends Controller
{
    public function index(Request $request, ListAssignees $action): AnonymousResourceCollection
    {
        $assignees = $action->handle($request->user());

        return AssigneeResource::collection($assignees);
    }
}
