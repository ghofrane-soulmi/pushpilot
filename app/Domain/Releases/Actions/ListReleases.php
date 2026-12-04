<?php

namespace App\Domain\Releases\Actions;

use App\Domain\Deployments\Enums\DeploymentType;
use App\Domain\Deployments\Models\Deployment;
use App\Domain\Projects\Models\Project;
use App\Support\Ssh\Exceptions\SshException;
use App\Support\Ssh\Shell;
use App\Support\Ssh\SshClient;
use Carbon\CarbonImmutable;

/**
 * REL-1: the releases that exist on the server, newest first, which one is
 * live, and the deployment (commit) that built each of them.
 *
 * @phpstan-type Release array{name: string, live: bool, created_at: string|null, deployment: array{id: int, commit_hash: string|null, commit_message: string|null, commit_author: string|null}|null}
 */
final class ListReleases
{
    private const SEPARATOR = '--pushpilot--';

    public function __construct(private readonly SshClient $ssh) {}

    /**
     * @return list<Release>
     *
     * @throws SshException when the server cannot be reached
     */
    public function handle(Project $project): array
    {
        $root = Shell::quote($project->deploy_path);

        try {
            $this->ssh->connect($project->server->credentials());
            $result = $this->ssh->run(
                "cd {$root} && (readlink current || true) && echo ".self::SEPARATOR.' && (ls -1 releases 2>/dev/null || true)',
                timeoutSeconds: 15,
            );
        } finally {
            $this->ssh->disconnect();
        }

        return $this->parse($project, $result->output);
    }

    /**
     * @return list<Release>
     */
    public function parse(Project $project, string $output): array
    {
        [$currentPart, $listPart] = array_pad(explode(self::SEPARATOR, $output, 2), 2, '');

        $live = basename(trim($currentPart));
        $names = array_values(array_filter(
            array_map('trim', explode("\n", $listPart)),
            fn (string $name): bool => preg_match('/^[0-9]{14}$/', $name) === 1,
        ));
        rsort($names);

        $deployments = Deployment::query()
            ->where('project_id', $project->id)
            ->where('type', DeploymentType::Deploy)
            ->whereIn('release_name', $names)
            ->get()
            ->keyBy('release_name');

        return array_map(function (string $name) use ($live, $deployments): array {
            /** @var Deployment|null $deployment */
            $deployment = $deployments->get($name);

            return [
                'name' => $name,
                'live' => $name === $live,
                'created_at' => CarbonImmutable::createFromFormat('YmdHis', $name, 'UTC')?->toIso8601String(),
                'deployment' => $deployment === null ? null : [
                    'id' => $deployment->id,
                    'commit_hash' => $deployment->commit_hash,
                    'commit_message' => $deployment->commit_message,
                    'commit_author' => $deployment->commit_author,
                ],
            ];
        }, $names);
    }
}
