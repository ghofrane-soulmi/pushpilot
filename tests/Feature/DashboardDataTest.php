<?php

use App\Domain\Deployments\Enums\DeploymentStatus;
use App\Domain\Deployments\Events\DeploymentUpdated;
use App\Domain\Deployments\Models\Deployment;
use App\Domain\Projects\Models\Project;
use App\Domain\Servers\Models\Server;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->owner = User::factory()->create();
});

it('shows each project with its live release and last deployment (DSH-1)', function () {
    $server = Server::factory()->reachable()->create(['name' => 'prod-1']);
    $shop = Project::factory()->for($server)->initialized()->withEnv("DB_PASSWORD=hunter2-secret\n")->create(['name' => 'Shop']);
    Project::factory()->for($server)->create(['name' => 'Blog']);

    Deployment::factory()->for($shop)->succeeded()->create(['release_name' => '20261201080000', 'commit_hash' => str_repeat('a', 40)]);
    $failed = Deployment::factory()->for($shop)->create(['status' => DeploymentStatus::Failed]);

    $this->actingAs($this->owner)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertDontSee('hunter2-secret', false)
        ->assertDontSee('PRIVATE KEY', false)
        ->assertInertia(fn (Assert $page) => $page
            ->component('Dashboard')
            ->has('projects', 2)
            ->where('projects.0.name', 'Blog')
            ->where('projects.0.last_deployment', null)
            ->where('projects.1.name', 'Shop')
            ->where('projects.1.server', 'prod-1')
            ->where('projects.1.live_release', '20261201080000')
            ->where('projects.1.live_commit', 'aaaaaaa')
            ->where('projects.1.last_deployment.id', $failed->id)
            ->where('projects.1.last_deployment.status', 'failed'));
});

it('lists the ten most recent deployments, newest first (DSH-2)', function () {
    $project = Project::factory()->initialized()->create(['name' => 'Shop']);
    Deployment::factory()->for($project)->succeeded()->count(12)->create();

    $this->actingAs($this->owner)
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('recentDeployments', 10)
            ->where('recentDeployments.0.id', Deployment::max('id'))
            ->where('recentDeployments.0.project.name', 'Shop'));
});

it('shows server reachability (DSH-3)', function () {
    Server::factory()->reachable()->create(['name' => 'alpha']);
    Server::factory()->create(['name' => 'beta']);

    $this->actingAs($this->owner)
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('servers.0.status', 'reachable')
            ->where('servers.1.status', 'unknown'));
});

it('feeds the dashboard live on the private projects channel', function () {
    $deployment = Deployment::factory()->create();
    $event = new DeploymentUpdated($deployment);

    expect(collect($event->broadcastOn())->pluck('name')->all())
        ->toBe(['private-deployments.'.$deployment->id, 'private-projects'])
        ->and($event->broadcastWith()['project_id'])->toBe($deployment->project_id);
});

it('lets only a signed-in owner join the projects channel', function () {
    $this->post('/broadcasting/auth', ['channel_name' => 'private-projects', 'socket_id' => '1.1'])->assertStatus(302);

    $this->actingAs($this->owner)
        ->post('/broadcasting/auth', ['channel_name' => 'private-projects', 'socket_id' => '1.1'])
        ->assertOk();
});
