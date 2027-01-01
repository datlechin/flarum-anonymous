<?php

/*
 * This file is part of datlechin/flarum-anonymous.
 *
 * Copyright (c) 2027 Ngo Quoc Dat.
 *
 * For the full copyright and license information, please view the LICENSE.md
 * file that was distributed with this source code.
 */

namespace Datlechin\Anonymous\Tests\integration;

use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;

class RecordingTransport extends AbstractTransport
{
    /** @var array<int, array{to: string, body: string}> */
    public array $sent = [];

    protected function doSend(SentMessage $message): void
    {
        $this->sent[] = [
            'to' => implode(',', array_map(fn ($address) => $address->getAddress(), $message->getEnvelope()->getRecipients())),
            'body' => quoted_printable_decode($message->toString()),
        ];
    }

    public function __toString(): string
    {
        return 'recording://';
    }
}
