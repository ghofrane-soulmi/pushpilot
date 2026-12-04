<?php

use App\Domain\Deployments\Enums\DeploymentStatus;
use App\Domain\Deployments\Enums\DeploymentType;
use App\Domain\Deployments\Jobs\DeployJob;
use App\Domain\Deployments\Models\Deployment;
use App\Domain\Deployments\Pipeline\Pipeline;
use App\Domain\Projects\Models\Project;
use App\Domain\Releases\Actions\ListReleases;
use App\Models\User;
use App\Support\Ssh\CommandResult;
use App\Support\Ssh\Exceptions\SshConnectionException;
use App\Support\Ssh\FakeSshClient;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-04 09:00:00', 'UTC'));
    config(['pushpilot.health_check.delay' => 0]);

    $this->owner = User::factory()->create();
    $this->ssh = FakeSshClient::swap()
        ->respondTo("readlink '/var/www/shop/current'", "releases/20261201080000\n");

    $this->project = Project::factory()->initialized()->create([
        'slug' => 'shop',
        'deploy_path' => '/var/www/shop',
        'php_fpm_service' => 'php8.3-fpm',
        'health_check_url' => 'https://shop.example.com/up',
        'health_check_status' => 200,
        'auto_rollback' => true,
    ]);
});

function deployShop(Project $project): Deployment
{
    $deployment = Deployment::factory()->for($project)->create();
    app(Pipeline::class)->run($deployment);

    return $deployment->refresh();
}

describe('PRJ-8: health check', function () {
    it('remembers the previously live release and passes on the expected status', function () {
        Http::fake(['shop.example.com/*' => Http::response('OK', 200)]);

        $deployment = deployShop($this->project);

        expect($deployment->status)->toBe(DeploymentStatus::Succeeded)
            ->and($deployment->previous_release)->toBe('20261201080000');
        Http::assertSentCount(1);
    });

    it('retries before giving up', function () {
        Http::fakeSequence('shop.example.com/*')->push('booting', 503)->push('OK', 200);

        expect(deployShop($this->project)->status)->toBe(DeploymentStatus::Succeeded);
        Http::assertSentCount(2);
    });

    it('rolls back automatically when the check keeps failing', function () {
        Http::fake(['shop.example.com/*' => Http::response('down', 500)]);

        $deployment = deployShop($this->project);

        expect($deployment->status)->toBe(DeploymentStatus::RolledBack)
            ->and($deployment->error_message)->toContain('HTTP 500')->toContain('Rolled back to release 20261201080000');

        $this->ssh->assertRanInOrder([
            "cd '/var/www/shop' && ln -nfs 'releases/20261204090000' current.tmp && mv -Tf current.tmp current",
            "cd '/var/www/shop' && test -d 'releases/20261201080000' && ln -nfs 'releases/20261201080000' current.tmp && mv -Tf current.tmp current",
        ]);
        Http::assertSentCount(3);

        // Cleanup is skipped: the failed release stays for inspection.
        expect(collect($this->ssh->commands())->contains(fn ($c) => str_contains($c, 'tail -n +')))->toBeFalse();
    });

    it('leaves the new release live and fails when automatic rollback is off', function () {
        $this->project->update(['auto_rollback' => false]);
        Http::fake(['shop.example.com/*' => Http::response('down', 500)]);

        $deployment = deployShop($this->project);

        expect($deployment->status)->toBe(DeploymentStatus::Failed)
            ->and($deployment->warnings[0])->toContain('automatic rollback is off');
        $this->ssh->assertNotRan("cd '/var/www/shop' && test -d 'releases/20261201080000' && ln -nfs 'releases/20261201080000' current.tmp && mv -Tf current.tmp current");
    });

    it('treats an unreachable URL as a failure', function () {
        Http::fake(fn () => throw new ConnectionException('timed out'));

        expect(deployShop($this->project)->status)->toBe(DeploymentStatus::RolledBack);
    });

    it('is skipped when no health-check URL is set', function () {
        $this->project->update(['health_check_url' => null, 'auto_rollback' => false]);
        Http::fake();

        expect(deployShop($this->project)->status)->toBe(DeploymentStatus::Succeeded);
        Http::assertNothingSent();
    });
});

describe('REL-2 / REL-4: rollback', function () {
    it('queues a rollback deployment and opens it', function () {
        Queue::fake();
        Deployment::factory()->for($this->project)->succeeded()->create([
            'release_name' => '20261201080000',
            'commit_message' => 'Stable version',
        ]);

        $response = $this->actingAs($this->owner)
            ->post(route('projects.releases.rollback', ['project' => $this->project, 'release' => '20261201080000']));

        $rollback = Deployment::query()->where('type', DeploymentType::Rollback)->sole();
        $response->assertRedirect(route('deployments.show', $rollback));

        expect($rollback->release_name)->toBe('20261201080000')
            ->and($rollback->commit_message)->toBe('Stable version')
            ->and($rollback->user_id)->toBe($this->owner->id);
        Queue::assertPushed(DeployJob::class);
    });

    it('switches current to the release and reloads, without building anything', function () {
        $rollback = Deployment::factory()->for($this->project)->create([
            'type' => DeploymentType::Rollback,
            'release_name' => '20261201080000',
        ]);

        app(Pipeline::class)->run($rollback);

        expect($rollback->refresh()->status)->toBe(DeploymentStatus::Succeeded)
            ->and($rollback->release_name)->toBe('20261201080000')
            ->and($this->ssh->commands())->toBe([
                "test -d '/var/www/shop/releases/20261201080000' && test -d '/var/www/shop/releases/20261201080000/public'",
                "cd '/var/www/shop' && ln -nfs 'releases/20261201080000' current.tmp && mv -Tf current.tmp current",
                "sudo -n systemctl reload 'php8.3-fpm'",
            ]);
    });

    it('refuses a release that is gone and never deletes anything', function () {
        $this->ssh->respondToPattern('/^test -d /', CommandResult::failure(1));
        $rollback = Deployment::factory()->for($this->project)->create([
            'type' => DeploymentType::Rollback,
            'release_name' => '20261101000000',
        ]);

        app(Pipeline::class)->run($rollback);

        expect($rollback->refresh()->status)->toBe(DeploymentStatus::Failed)
            ->and($rollback->error_message)->toContain('no longer on the server');
        expect(collect($this->ssh->commands())->contains(fn ($c) => str_contains($c, 'rm -rf')))->toBeFalse();
    });

    it('only accepts release names, never paths', function () {
        $this->actingAs($this->owner)
            ->post("/projects/{$this->project->id}/releases/..%2F..%2Fetc/rollback")
            ->assertNotFound();
    });
});

describe('REL-1: releases list', function () {
    it('lists releases newest first with the live one and its commit', function () {
        Deployment::factory()->for($this->project)->succeeded()->create(['release_name' => '20261202100000', 'commit_message' => 'Add search']);

        $releases = app(ListReleases::class)->parse(
            $this->project,
            "releases/20261202100000\n--pushpilot--\n20261201080000\n20261202100000\nnot-a-release\n",
        );

        expect(array_column($releases, 'name'))->toBe(['20261202100000', '20261201080000'])
            ->and($releases[0]['live'])->toBeTrue()
            ->and($releases[0]['deployment']['commit_message'])->toBe('Add search')
            ->and($releases[1]['live'])->toBeFalse()
            ->and($releases[1]['deployment'])->toBeNull()
            ->and($releases[1]['created_at'])->toBe('2026-12-01T08:00:00+00:00');
    });

    it('shows the releases page', function () {
        $this->ssh->respondToPattern('/readlink current \|\| true/', "releases/20261201080000\n--pushpilot--\n20261201080000\n");

        $this->actingAs($this->owner)
            ->get(route('projects.releases.index', $this->project))
            ->assertInertia(fn (Assert $page) => $page
                ->component('projects/Releases')
                ->where('error', null)
                ->has('releases', 1)
                ->where('releases.0.live', true));
    });

    it('explains when the server cannot be reached', function () {
        $this->ssh->failConnectionWith(new SshConnectionException('Connection refused'));

        $this->actingAs($this->owner)
            ->get(route('projects.releases.index', $this->project))
            ->assertInertia(fn (Assert $page) => $page->where('error', fn ($error) => str_contains($error, 'Connection refused')));
    });
});
