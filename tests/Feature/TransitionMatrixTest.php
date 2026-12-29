<?php

declare(strict_types=1);

use App\Enums\ProposalStatus;

dataset('all proposal status pairs', function () {
    foreach (ProposalStatus::cases() as $from) {
        foreach (ProposalStatus::cases() as $to) {
            yield $from->value.' -> '.$to->value => [$from, $to];
        }
    }
});

it('enforces every valid and invalid status pair through HTTP', function (ProposalStatus $from, ProposalStatus $to) {
    $review = createInHouseProposalForTest();
    $proposal = $review['proposal'];
    $proposal->status = $from;
    $proposal->save();
    $actor = match ($from) {
        ProposalStatus::Draft, ProposalStatus::ReturnedIncomplete => $review['owner'],
        ProposalStatus::DivisionReview, ProposalStatus::RecommendedForApproval,
        ProposalStatus::Approved, ProposalStatus::Disapproved => $review['chief'],
        ProposalStatus::SeniorOfficerReview => $review['senior'],
        default => $review['manager'],
    };
    $validPairs = [
        'draft -> division-review',
        'division-review -> senior-officer-review',
        'senior-officer-review -> assigned',
        'senior-officer-review -> division-review',
        'assigned -> in-house-review',
        'in-house-review -> returned-incomplete',
        'returned-incomplete -> resubmitted',
        'resubmitted -> in-house-review',
        'in-house-review -> recommended-for-approval',
        'recommended-for-approval -> approved',
        'recommended-for-approval -> disapproved',
    ];
    $valid = in_array($from->value.' -> '.$to->value, $validPairs, true);
    $before = $proposal->getAttributes();
    $token = $actor->createToken('test')->plainTextToken;
    $response = $this->withToken($token)->postJson('/api/v1/proposals/'.$proposal->id.'/transitions', [
        'to' => $to->value, 'comment' => 'Transition matrix verification.',
        'senior_officer_id' => $review['senior']->id, 'project_manager_id' => $review['manager']->id,
    ]);

    if ($valid) {
        $response->assertOk()->assertJsonPath('status', $to->value);
        $this->assertDatabaseCount('activities', 5);
        $this->assertDatabaseHas('activities', [
            'proposal_id' => $proposal->id, 'actor_id' => $actor->id,
            'from_status' => $from->value, 'to_status' => $to->value,
        ]);
    } else {
        $response->assertUnprocessable()->assertJsonValidationErrors(['to']);
        expect($proposal->refresh()->getAttributes())->toBe($before);
        $this->assertDatabaseCount('activities', 4);
    }
})->with('all proposal status pairs');
