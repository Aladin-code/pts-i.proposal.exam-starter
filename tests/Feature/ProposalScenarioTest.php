<?php

declare(strict_types=1);

use App\Enums\Division;
use App\Enums\Role;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;

it('completes the HTTP proposal lifecycle including both return loops and a final decision', function (
    Division $division,
    string $decision,
) {
    $this->seed(DatabaseSeeder::class);
    $users = User::all();
    $tokens = [];
    foreach ($users as $user) {
        app('auth')->forgetGuards();
        $login = $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password'])
            ->assertOk()->assertJsonPath('user.role', $user->role->value)->assertJsonPath('user.division', $user->division->value);
        $tokens[$user->id] = $login->json('token');
    }

    $actors = $users->filter(fn (User $user): bool => $user->division === $division)->keyBy(fn (User $user): string => $user->role->value);
    $owner = $actors[Role::Proponent->value];
    $chief = $actors[Role::DivisionChief->value];
    $senior = $actors[Role::SeniorOfficer->value];
    $manager = $actors[Role::ProjectManager->value];
    $otherChief = $users->first(fn (User $user): bool => $user->role === Role::DivisionChief && $user->division !== $division);
    $otherManager = $users->first(fn (User $user): bool => $user->role === Role::ProjectManager && $user->division !== $division);
    $as = function (User $user) use ($tokens) {
        app('auth')->forgetGuards();

        return $this->withToken($tokens[$user->id]);
    };

    $payload = ['title' => 'Rice research', 'description' => 'Research description', 'grant_type' => 'ips'];
    $disposable = $as($owner)->postJson('/api/v1/proposals', $payload)->assertCreated()->json('id');
    $as($owner)->patchJson('/api/v1/proposals/'.$disposable, ['title' => 'Edited draft'])->assertOk();
    $as($owner)->deleteJson('/api/v1/proposals/'.$disposable)->assertNoContent();
    $as($owner)->getJson('/api/v1/proposals/'.$disposable)->assertNotFound();
    $id = $as($owner)->postJson('/api/v1/proposals', $payload)->assertCreated()->json('id');
    $path = '/api/v1/proposals/'.$id;
    $as($owner)->getJson('/api/v1/proposals?status=draft&grant_type=ips&q=Rice&per_page=1&page=1')
        ->assertOk()->assertJsonPath('data.*.id', [$id])->assertJsonPath('meta.total', 1);
    $as($chief)->postJson('/api/v1/proposals', $payload)->assertForbidden();
    $as($otherChief)->getJson($path)->assertNotFound();
    $as($manager)->getJson($path)->assertNotFound();
    $as($chief)->getJson('/api/v1/assignees')->assertOk()->assertJsonPath('data.0.id', $senior->id);
    $as($senior)->getJson('/api/v1/assignees')->assertOk()->assertJsonPath('data.0.id', $manager->id);

    $steps = [
        [$owner, 'division-review'],
        [$chief, 'senior-officer-review'],
        [$senior, 'division-review'],
        [$chief, 'senior-officer-review'],
        [$senior, 'assigned'],
        [$manager, 'in-house-review'],
        [$manager, 'returned-incomplete'],
        [$owner, 'resubmitted'],
        [$manager, 'in-house-review'],
        [$manager, 'recommended-for-approval'],
        [$chief, $decision],
    ];
    foreach ($steps as $index => [$actor, $target]) {
        $as($actor)->postJson($path.'/transitions', [
            'to' => $target, 'comment' => 'Scenario review note.',
            'senior_officer_id' => $senior->id, 'project_manager_id' => $manager->id,
        ])->assertOk()->assertJsonPath('status', $target);
        $this->assertDatabaseCount('activities', $index + 1);
        $as($otherManager)->getJson($path)->assertNotFound();
        if ($target === 'returned-incomplete') {
            $as($owner)->patchJson($path, ['title' => 'Forbidden edit'])->assertUnprocessable();
        }
    }

    $as($owner)->getJson($path.'/activities')->assertOk()
        ->assertJsonCount(11, 'data')
        ->assertJsonPath('data.*.to_status', array_column($steps, 1));
    foreach ([$owner, $chief, $senior, $manager] as $actor) {
        $as($actor)->getJson($path)->assertOk()->assertJsonPath('allowed_transitions', []);
        $as($actor)->postJson($path.'/transitions', ['to' => 'division-review'])->assertUnprocessable();
    }
    $this->assertDatabaseCount('activities', 11);
})->with([Division::RICUD, Division::RDMD])->with(['approved', 'disapproved']);
