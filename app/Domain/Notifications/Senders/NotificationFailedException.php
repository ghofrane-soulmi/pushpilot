<?php

namespace App\Domain\Notifications\Senders;

use RuntimeException;

/**
 * A notification could not be delivered. The message is safe to log and to
 * show: it never contains the webhook URL or token.
 */
final class NotificationFailedException extends RuntimeException {}
