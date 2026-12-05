<?php

use App\Domain\Deployments\Enums\DeploymentStatus;
use App\Domain\Deployments\Models\Deployment;
use App\Domain\Deployments\Pipeline\Pipeline;
use App\Domain\Notifications\DeploymentMessage;
use App\Domain\Notifications\Enums\ChannelType;
use App\Domain\Notifications\Enums\NotificationEvent;
use App\Domain\Notifications\Jobs\SendDeploymentNotification;
use App\Domain\Notifications\Models\NotificationChannel;
use App\Domain\Notifications\Senders\ChannelSender;
use App\Domain\Notifications\Senders\DeploymentNotificationMail;
use App\Domain\Projects\Models\Project;
use App\Models\User;
use App\Support\Ssh\FakeSshClient;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Inertia\Support\SessionKey;
use Inertia\Testing\AssertableInertia as Assert;

// Invented webhook URLs, assembled from parts so secret scanners do not
// mistake them for leaked credentials.
const DISCORD_URL = 'https://discord.com/api/webhooks/'.'123456789012/'.'AbCdEfGhIjKlMnOpQrStUvWxYz_0123456789';
const SLACK_URL = 'https://hooks.slack.com/services/'.'T0001ABCD/'.'B0001EFGH/'.'abcdefghijklmnopqrstuvwx';

beforeEach(function () {
    $this->owner = User::factory()->create();
    $this->project = Project::factory()->initialized()->withEnv("DB_PASSWORD=hunter2-very-secret\n")->create(['name' => 'Shop', 'branch' => 'main']);
});

function addChannel(Project $project, ChannelType $type, string $target, array $events = ['started', 'succeeded', 'failed', 'rolled_back']): NotificationChannel
{
    return $project->notificationChannels()->create(['type' => $type, 'target' => $target, 'events' => $events, 'enabled' => true]);
}

describe('NOT-1: managing channels', function () {
    it('adds a channel with an encrypted target and shows it masked', function () {
        $this->actingAs($this->owner)
            ->post(route('projects.notifications.store', $this->project), [
                'type' => 'discord',
                'target' => DISCORD_URL,
                'events' => ['succeeded', 'failed'],
            ])
            ->assertRedirect(route('projects.notifications.index', $this->project));

        $raw = DB::table('notification_channels')->value('target');
        expect($raw)->not->toContain('discord.com')
            ->and(NotificationChannel::sole()->target)->toBe(DISCORD_URL);

        $this->actingAs($this->owner)
            ->get(route('projects.notifications.index', $this->project))
            ->assertDontSee('AbCdEfGhIjKlMnOpQrStUvWxYz', false)
            ->assertInertia(fn (Assert $page) => $page
                ->component('projects/Notifications')
                ->where('channels.0.target', 'discord.com/…6789')
                ->where('channels.0.events', ['succeeded', 'failed']));
    });

    it('only accepts official webhook hosts and real email addresses', function (string $type, string $target) {
        $this->actingAs($this->owner)
            ->post(route('projects.notifications.store', $this->project), ['type' => $type, 'target' => $target, 'events' => ['failed']])
            ->assertSessionHasErrors('target');

        expect(NotificationChannel::count())->toBe(0);
    })->with([
        'internal address as discord' => ['discord', 'http://169.254.169.254/latest/meta-data'],
        'look-alike discord host' => ['discord', 'https://discord.com.evil.example/api/webhooks/123456789/abcdefghijklmnopqrstuvwxyz'],
        'http discord' => ['discord', 'http://discord.com/api/webhooks/123456789012/AbCdEfGhIjKlMnOpQrStUvWxYz'],
        'discord url for slack' => ['slack', DISCORD_URL],
        'localhost as slack' => ['slack', 'https://localhost/services/T0001ABCD/B0001EFGH/abcdefghijklmnop'],
        'not an email' => ['mail', 'ops@'],
    ]);

    it('requires at least one event', function () {
        $this->actingAs($this->owner)
            ->post(route('projects.notifications.store', $this->project), ['type' => 'mail', 'target' => 'ops@example.com', 'events' => []])
            ->assertSessionHasErrors('events');
    });

    it('removes a channel, but only from its own project', function () {
        $channel = addChannel($this->project, ChannelType::Mail, 'ops@example.com');
        $other = Project::factory()->create();

        $this->actingAs($this->owner)
            ->delete(route('projects.notifications.destroy', ['project' => $other, 'channel' => $channel]))
            ->assertNotFound();

        $this->actingAs($this->owner)
            ->delete(route('projects.notifications.destroy', ['project' => $this->project, 'channel' => $channel]));

        expect(NotificationChannel::count())->toBe(0);
    });
});

describe('NOT-2 / NOT-3: deployment events', function () {
    it('queues one notification per subscribed channel on each status change', function () {
        Queue::fake([SendDeploymentNotification::class]);
        FakeSshClient::swap();
        addChannel($this->project, ChannelType::Discord, DISCORD_URL, ['started', 'succeeded']);
        addChannel($this->project, ChannelType::Mail, 'ops@example.com', ['failed']);

        $deployment = Deployment::factory()->for($this->project)->create();
        app(Pipeline::class)->run($deployment);

        expect($deployment->refresh()->status)->toBe(DeploymentStatus::Succeeded);
        Queue::assertPushed(SendDeploymentNotification::class, 2);
        Queue::assertPushed(SendDeploymentNotification::class, fn ($job) => $job->message['event'] === 'started');
        Queue::assertPushed(SendDeploymentNotification::class, fn ($job) => $job->message['event'] === 'succeeded'
            && $job->message['fields']['Project'] === 'Shop'
            && $job->message['url'] === route('deployments.show', $deployment));
    });

    it('sends a Discord embed with the deployment details and a link to the log', function () {
        Http::fake(['discord.com/*' => Http::response(null, 204)]);
        $channel = addChannel($this->project, ChannelType::Discord, DISCORD_URL);
        $deployment = Deployment::factory()->for($this->project)->succeeded()->create(['commit_message' => 'Fix checkout', 'commit_author' => 'Grace']);

        (new SendDeploymentNotification($channel->id, DeploymentMessage::for($deployment, NotificationEvent::Succeeded)->toArray()))
            ->handle(app(ChannelSender::class));

        Http::assertSent(function (HttpRequest $request) use ($deployment) {
            $embed = $request['embeds'][0];
            $fields = collect($embed['fields'])->pluck('value', 'name');

            return $request->url() === DISCORD_URL
                && $embed['title'] === 'Deployment succeeded: Shop'
                && $embed['url'] === route('deployments.show', $deployment)
                && $fields['Commit'] === 'aaaaaaa Fix checkout'
                && $fields['Author'] === 'Grace'
                && $fields['Branch'] === 'main'
                && isset($fields['Duration'])
                && $request['allowed_mentions'] === ['parse' => []];
        });
    });

    it('sends a Slack message with a View log button', function () {
        Http::fake(['hooks.slack.com/*' => Http::response('ok')]);
        $channel = addChannel($this->project, ChannelType::Slack, SLACK_URL);
        $deployment = Deployment::factory()->for($this->project)->create(['status' => DeploymentStatus::Failed, 'error_message' => 'Composer <failed> & stopped']);

        (new SendDeploymentNotification($channel->id, DeploymentMessage::for($deployment, NotificationEvent::Failed)->toArray()))
            ->handle(app(ChannelSender::class));

        Http::assertSent(fn (HttpRequest $request) => $request['text'] === 'Deployment failed: Shop (not known yet)'
            && str_contains(json_encode($request['blocks']), 'Composer &lt;failed&gt; &amp; stopped')
            && collect($request['blocks'])->last()['elements'][0]['url'] === route('deployments.show', $deployment));
    });

    it('sends an email', function () {
        Mail::fake();
        $channel = addChannel($this->project, ChannelType::Mail, 'ops@example.com');
        $deployment = Deployment::factory()->for($this->project)->succeeded()->create();

        (new SendDeploymentNotification($channel->id, DeploymentMessage::for($deployment, NotificationEvent::Succeeded)->toArray()))
            ->handle(app(ChannelSender::class));

        Mail::assertSent(DeploymentNotificationMail::class, fn ($mail) => $mail->hasTo('ops@example.com')
            && $mail->envelope()->subject === '[Pushpilot] Deployment succeeded: Shop');
    });

    it('never puts secrets in a message', function () {
        $deployment = Deployment::factory()->for($this->project)->create([
            'status' => DeploymentStatus::Failed,
            'error_message' => 'Install Composer dependencies failed (exit code 1).',
        ]);

        $payload = json_encode(DeploymentMessage::for($deployment, NotificationEvent::Failed)->toArray());

        expect($payload)->not->toContain('hunter2')
            ->not->toContain('PRIVATE KEY')
            ->not->toContain($this->project->webhook_secret);
    });

    it('does not affect the deployment when queuing notifications fails', function () {
        Queue::fake([SendDeploymentNotification::class]);
        FakeSshClient::swap();
        addChannel($this->project, ChannelType::Discord, DISCORD_URL);

        // Any failure while looking up channels (database error, bad data...).
        NotificationChannel::retrieved(fn () => throw new RuntimeException('notifications are broken'));

        try {
            $deployment = Deployment::factory()->for($this->project)->create();
            app(Pipeline::class)->run($deployment);

            expect($deployment->refresh()->status)->toBe(DeploymentStatus::Succeeded);
            Queue::assertNothingPushed();
        } finally {
            NotificationChannel::flushEventListeners();
        }
    });
});

describe('NOT-4: test notification', function () {
    it('sends a test message right away', function () {
        Http::fake(['discord.com/*' => Http::response(null, 204)]);
        $channel = addChannel($this->project, ChannelType::Discord, DISCORD_URL);

        $this->actingAs($this->owner)
            ->post(route('projects.notifications.test', ['project' => $this->project, 'channel' => $channel]))
            ->assertInertiaFlash('toast.type', 'success');

        Http::assertSent(fn (HttpRequest $request) => str_starts_with($request['embeds'][0]['title'], '[Test]'));
    });

    it('reports a failure without revealing the webhook URL', function () {
        Http::fake(['discord.com/*' => Http::response(['message' => 'Unknown Webhook'], 404)]);
        $channel = addChannel($this->project, ChannelType::Discord, DISCORD_URL);

        $response = $this->actingAs($this->owner)
            ->post(route('projects.notifications.test', ['project' => $this->project, 'channel' => $channel]))
            ->assertInertiaFlash('toast.type', 'error');

        $toast = $response->baseRequest->session()->get(SessionKey::FLASH_DATA)['toast']['message'];

        expect($toast)->toContain('Discord answered HTTP 404')
            ->not->toContain('AbCdEfGhIjKlMnOpQrStUvWxYz');
    });
});
