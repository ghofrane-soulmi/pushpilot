<?php

use App\Domain\Deployments\Enums\DeploymentStatus;
use App\Domain\Deployments\Models\Deployment;
use App\Domain\Deployments\Pipeline\Pipeline;
use App\Domain\Projects\Actions\InitializeProject;
use App\Domain\Projects\Models\Project;
use App\Domain\Servers\Models\Server;
use App\Domain\Servers\Support\SshKeyPair;
use App\Support\Ssh\PhpseclibSshClient;
use App\Support\Ssh\Shell;
use App\Support\Ssh\SshClient;
use Illuminate\Support\Facades\Process;

/*
 * Spec 4.1 / 15: "the live site keeps answering HTTP 200 during a deployment".
 * Nginx in the target container serves /var/www/app/current/public; a curl
 * loop hits it the whole time two deployments switch `current`.
 *
 *   SSH_INTEGRATION=1 php artisan test --group=integration
 */

pest()->group('integration');

function zdTarget(string $command, string $user = 'deployer'): string
{
    return Process::timeout(180)
        ->run(['docker', 'compose', 'exec', '-T', '-u', $user, 'target', 'bash', '-c', $command])
        ->throw()
        ->output();
}

function zdDeploy(Project $project): Deployment
{
    $deployment = Deployment::factory()->for($project)->create();
    app(Pipeline::class)->run($deployment);

    return $deployment->refresh();
}

beforeEach(function () {
    if (! env('SSH_INTEGRATION')) {
        $this->markTestSkipped('Set SSH_INTEGRATION=1 with the target container running.');
    }

    $this->app->bind(SshClient::class, fn () => new PhpseclibSshClient);

    Process::run(['docker', 'compose', 'cp', base_path('tests/Fixtures/sample-app'), 'target:/tmp/pushpilot-zd'])->throw();
    zdTarget('chown -R deployer:deployer /tmp/pushpilot-zd', 'root');
    zdTarget('rm -rf ~/repos-zd /tmp/zd-work && mkdir -p ~/repos-zd'
        .' && git init -q --bare -b main ~/repos-zd/app.git'
        .' && cp -r /tmp/pushpilot-zd /tmp/zd-work && cd /tmp/zd-work && git init -q -b main && git add -A'
        .' && git -c user.name=CI -c user.email=ci@example.com commit -q -m "Zero downtime check"'
        .' && git push -q ~/repos-zd/app.git main');

    $keys = SshKeyPair::generate('pushpilot-zd');
    $this->project = Project::factory()
        ->for(Server::factory()->create([
            'host' => (string) env('SSH_INTEGRATION_HOST', '127.0.0.1'),
            'port' => (int) env('SSH_INTEGRATION_PORT', 2222),
            'username' => 'deployer',
            'private_key' => $keys->privateKey,
            'public_key' => $keys->publicKey,
        ]))
        ->create([
            'slug' => 'pushpilot-zd',
            // The path Nginx serves in the target container.
            'deploy_path' => '/var/www/app',
            'repository_url' => 'ssh://deployer@localhost/home/deployer/repos-zd/app.git',
            'branch' => 'main',
            'php_fpm_service' => 'php8.3-fpm',
            'keep_releases' => 3,
        ]);

    $this->authorized = [$keys->publicKey, $this->project->deploy_public_key];
    foreach ($this->authorized as $key) {
        zdTarget('echo '.Shell::quote($key).' >> ~/.ssh/authorized_keys');
    }

    expect(app(InitializeProject::class)->handle($this->project)->successful)->toBeTrue();
    $this->project->refresh();
});

afterEach(function () {
    if (! isset($this->authorized)) {
        return;
    }

    $filter = implode(' ', array_map(fn (string $key) => '-e '.Shell::quote(explode(' ', $key)[1]), $this->authorized));
    zdTarget('rm -rf /var/www/app/current /var/www/app/releases /var/www/app/shared ~/.ssh/pushpilot_pushpilot-zd ~/repos-zd /tmp/zd-work'
        .' && grep -vF '.$filter.' ~/.ssh/authorized_keys > /tmp/ak; cat /tmp/ak > ~/.ssh/authorized_keys; rm -f /tmp/ak');
});

it('keeps answering HTTP 200 while new releases go live', function () {
    expect(zdDeploy($this->project)->status)->toBe(DeploymentStatus::Succeeded);

    // ~600 requests over the next deployments; any non-200 is printed.
    $loop = Process::timeout(300)->start(['docker', 'compose', 'exec', '-T', 'target', 'bash', '-c',
        'ok=0; bad=0; for i in $(seq 1 600); do code=$(curl -s -o /dev/null -w "%{http_code}" http://localhost/);'
        .' if [ "$code" = 200 ]; then ok=$((ok+1)); else bad=$((bad+1)); echo "FAILED $code"; fi; sleep 0.02; done;'
        .' echo "ok=$ok bad=$bad"',
    ]);

    sleep(1);
    $this->travel(2)->seconds();
    $second = zdDeploy($this->project);
    $this->travel(2)->seconds();
    $third = zdDeploy($this->project);

    $result = $loop->wait();
    $output = trim($result->output());

    expect($second->status)->toBe(DeploymentStatus::Succeeded)
        ->and($third->status)->toBe(DeploymentStatus::Succeeded)
        ->and($output)->toContain('ok=600 bad=0')
        ->and($output)->not->toContain('FAILED')
        ->and(trim(zdTarget('readlink /var/www/app/current')))->toBe("releases/{$third->release_name}");
});
