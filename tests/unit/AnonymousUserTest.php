<?php

/*
 * This file is part of datlechin/flarum-anonymous.
 *
 * Copyright (c) 2027 Ngo Quoc Dat.
 *
 * For the full copyright and license information, please view the LICENSE.md
 * file that was distributed with this source code.
 */

namespace Datlechin\Anonymous\Tests\unit;

use Datlechin\Anonymous\AnonymousUser;
use Flarum\Locale\TranslatorInterface;
use Flarum\Testing\unit\TestCase;
use Illuminate\Container\Container;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;

class AnonymousUserTest extends TestCase
{
    protected function tearDown(): void
    {
        Container::setInstance(null);

        parent::tearDown();
    }

    #[Test]
    #[TestWith([null, 'datlechin-anonymous.lib.name', []])]
    #[TestWith([2, 'datlechin-anonymous.lib.numbered_name', ['number' => 2]])]
    public function its_name_is_a_label(?int $number, string $key, array $parameters): void
    {
        $translator = $this->createMock(TranslatorInterface::class);
        $translator->expects($this->once())->method('trans')->with($key, ...($parameters ? [$parameters] : []))->willReturn('Anonymous');
        Container::getInstance()->instance(TranslatorInterface::class, $translator);

        $this->assertSame('Anonymous', AnonymousUser::numbered($number)->display_name);
    }

    #[Test]
    public function it_has_no_id_and_no_rights_of_a_member(): void
    {
        $user = AnonymousUser::numbered(1);

        $this->assertNull($user->id);
        $this->assertFalse($user->exists);
        $this->assertTrue($user->isGuest());
    }
}
