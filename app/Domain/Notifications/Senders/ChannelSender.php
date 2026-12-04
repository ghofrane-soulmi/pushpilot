<?php

namespace App\Domain\Notifications\Senders;

use App\Domain\Notifications\DeploymentMessage;
use App\Domain\Notifications\Enums\ChannelType;
use App\Domain\Notifications\Models\NotificationChannel;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

/**
 * Delivers a DeploymentMessage to Discord, Slack or email (NOT-1).
 * Throws on failure so the queued job can retry.
 */
final class ChannelSender
{
    private const TIMEOUT_SECONDS = 10;

    private const COLORS = [
        'started' => 0x3B82F6,
        'succeeded' => 0x10B981,
        'failed' => 0xEF4444,
        'rolled_back' => 0x8B5CF6,
    ];

    public function send(NotificationChannel $channel, DeploymentMessage $message): void
    {
        if (! $channel->type->isValidTarget($channel->target)) {
            throw new NotificationFailedException("The {$channel->type->label()} target is not valid.");
        }

        try {
            match ($channel->type) {
                ChannelType::Discord => $this->discord($channel->target, $message),
                ChannelType::Slack => $this->slack($channel->target, $message),
                ChannelType::Mail => Mail::to($channel->target)->send(new DeploymentNotificationMail($message)),
            };
        } catch (RequestException $e) {
            // The webhook URL is a credential: never let it reach logs or the browser.
            throw new NotificationFailedException("{$channel->type->label()} answered HTTP {$e->response->status()}.");
        } catch (ConnectionException) {
            throw new NotificationFailedException("Could not reach {$channel->type->label()}.");
        } catch (TransportExceptionInterface) {
            throw new NotificationFailedException('The email could not be sent. Check the mail settings in .env.');
        }
    }

    /**
     * @throws RequestException
     */
    private function discord(string $url, DeploymentMessage $message): void
    {
        $fields = [];

        foreach ($message->fields as $name => $value) {
            $fields[] = ['name' => $name, 'value' => $value, 'inline' => in_array($name, ['Branch', 'Author', 'Duration'], true)];
        }

        Http::timeout(self::TIMEOUT_SECONDS)->withoutRedirecting()->post($url, [
            'username' => 'Pushpilot',
            'allowed_mentions' => ['parse' => []],
            'embeds' => [[
                'title' => $message->title,
                'url' => $message->url,
                'color' => self::COLORS[$message->event->value],
                'description' => $message->error,
                'fields' => $fields,
            ]],
        ])->throw();
    }

    /**
     * @throws RequestException
     */
    private function slack(string $url, DeploymentMessage $message): void
    {
        $lines = [];

        foreach ($message->fields as $name => $value) {
            $lines[] = '*'.$name.':* '.$this->slackEscape($value);
        }

        $blocks = [
            ['type' => 'header', 'text' => ['type' => 'plain_text', 'text' => mb_strimwidth($message->title, 0, 150)]],
            ['type' => 'section', 'text' => ['type' => 'mrkdwn', 'text' => implode("\n", $lines)]],
        ];

        if ($message->error !== null) {
            $blocks[] = ['type' => 'section', 'text' => ['type' => 'mrkdwn', 'text' => $this->slackEscape($message->error)]];
        }

        $blocks[] = ['type' => 'actions', 'elements' => [[
            'type' => 'button',
            'text' => ['type' => 'plain_text', 'text' => 'View log'],
            'url' => $message->url,
        ]]];

        Http::timeout(self::TIMEOUT_SECONDS)->withoutRedirecting()->post($url, [
            'text' => $message->summary(),
            'blocks' => $blocks,
        ])->throw();
    }

    /**
     * Slack treats &, < and > as control characters in mrkdwn.
     */
    private function slackEscape(string $text): string
    {
        return str_replace(['&', '<', '>'], ['&amp;', '&lt;', '&gt;'], $text);
    }
}
