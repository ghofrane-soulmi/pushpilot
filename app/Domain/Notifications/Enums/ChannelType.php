<?php

namespace App\Domain\Notifications\Enums;

/**
 * NOT-1. Webhook targets are restricted to the services' official hosts so a
 * channel can never make Pushpilot call an arbitrary or internal URL (SSRF).
 */
enum ChannelType: string
{
    case Discord = 'discord';
    case Slack = 'slack';
    case Mail = 'mail';

    public function label(): string
    {
        return match ($this) {
            self::Discord => 'Discord',
            self::Slack => 'Slack',
            self::Mail => 'Email',
        };
    }

    public function isValidTarget(string $target): bool
    {
        return match ($this) {
            self::Discord => preg_match('#^https://(discord\.com|discordapp\.com)/api/webhooks/[0-9]{5,30}/[A-Za-z0-9_-]{20,100}$#', $target) === 1,
            self::Slack => preg_match('#^https://hooks\.slack\.com/services/[A-Z0-9]{6,20}/[A-Z0-9]{6,20}/[A-Za-z0-9]{16,40}$#', $target) === 1,
            self::Mail => filter_var($target, FILTER_VALIDATE_EMAIL) !== false,
        };
    }

    public function targetHint(): string
    {
        return match ($this) {
            self::Discord => 'A Discord webhook URL: https://discord.com/api/webhooks/…',
            self::Slack => 'A Slack incoming webhook URL: https://hooks.slack.com/services/…',
            self::Mail => 'An email address',
        };
    }
}
