<?php

use App\Domain\Activity\Models\Activity;
use App\Domain\Projects\Models\Project;
use App\Domain\Servers\Models\Server;
use App\Models\User;
use App\Support\Ssh\FakeSshClient;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->owner = User::factory()->create(['name' => 'Ada']);
    FakeSshClient::swap();
});

it('records server changes', function () {
    $this->actingAs($this->owner)->post(route('servers.store'), [
        'name' => 'prod-1', 'host' => '203.0.113.10', 'port' => 22, 'username' => 'deployer',
    ]);

    $activity = Activity::sole();

    expect($activity->action)->toBe('server.created')
        ->and($activity->user_id)->toBe($this->owner->id)
        ->and($activity->properties)->toBe(['name' => 'prod-1', 'host' => '203.0.113.10'])
        ->and($activity->subject_id)->toBe(Server::sole()->id);
});

it('records deployments and rollbacks against their project', function () {
    Queue::fake();
    $project = Project::factory()->initialized()->create(['name' => 'Shop']);

    $this->actingAs($this->owner)->post(route('projects.deploy', $project));
    $this->actingAs($this->owner)->post(route('projects.releases.rollback', ['project' => $project, 'release' => '20261201080000']));

    expect(Activity::query()->orderBy('id')->pluck('action')->all())->toBe(['deployment.started', 'rollback.started'])
        ->and(Activity::query()->pluck('project_id')->unique()->all())->toBe([$project->id]);
});

it('records the variable name but never the value of an .env change', function () {
    $project = Project::factory()->create(['name' => 'Shop']);

    $this->actingAs($this->owner)->put(route('projects.environment.set', $project), [
        'key' => 'STRIPE_SECRET',
        'value' => 'sk_live_must_never_be_logged',
    ]);

    $activity = Activity::sole();

    expect($activity->action)->toBe('environment.variable_set')
        ->and($activity->properties)->toBe(['variable' => 'STRIPE_SECRET'])
        ->and(json_encode(DB::table('activity_log')->get()))->not->toContain('sk_live_must_never_be_logged');
});

it('never records the webhook secret', function () {
    $project = Project::factory()->create();

    $this->actingAs($this->owner)->post(route('projects.webhook-secret', $project));

    expect(Activity::sole()->action)->toBe('webhook_secret.generated')
        ->and(json_encode(DB::table('activity_log')->get()))->not->toContain($project->refresh()->webhook_secret);
});

it('shows readable entries, newest first', function () {
    $project = Project::factory()->create(['name' => 'Shop']);
    $this->actingAs($this->owner)->put(route('projects.environment.set', $project), ['key' => 'APP_ENV', 'value' => 'production']);
    $this->actingAs($this->owner)->post(route('projects.webhook-secret', $project));

    $this->actingAs($this->owner)
        ->get(route('activity'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('Activity')
            ->has('activities.data', 2)
            ->where('activities.data.0.description', 'Generated a new webhook secret for Shop')
            ->where('activities.data.1.description', 'Set APP_ENV in the .env of Shop')
            ->where('activities.data.1.user', 'Ada'));
});

it('filters by project and by user (ACT-2)', function () {
    $shop = Project::factory()->create(['name' => 'Shop']);
    $blog = Project::factory()->create(['name' => 'Blog']);
    $other = User::factory()->create(['name' => 'Grace']);

    $this->actingAs($this->owner)->post(route('projects.webhook-secret', $shop));
    $this->actingAs($other)->post(route('projects.webhook-secret', $blog));

    $this->actingAs($this->owner)
        ->get(route('activity', ['project' => $blog->id]))
        ->assertInertia(fn (Assert $page) => $page->has('activities.data', 1)->where('activities.data.0.user', 'Grace'));

    $this->actingAs($this->owner)
        ->get(route('activity', ['user' => $this->owner->id]))
        ->assertInertia(fn (Assert $page) => $page->has('activities.data', 1)->where('activities.data.0.project.name', 'Shop'));
});

it('keeps the activity page behind login', function () {
    $this->get(route('activity'))->assertRedirect(route('login'));
});
