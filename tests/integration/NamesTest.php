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

use Flarum\Notification\Job\SendNotificationsJob;
use Flarum\Subscriptions\Job\SendReplyNotification;
use PHPUnit\Framework\Attributes\Test;

class NamesTest extends AnonymousTestCase
{
    protected array $with = ['flarum-mentions', 'flarum-subscriptions'];

    #[Test]
    public function mentions_of_an_anonymous_post_use_its_label(): void
    {
        $id = (int) $this->reply(self::HANA, true)['id'];
        $reply = $this->reply(self::MARCO, false, 1, "@\"[deleted]\"#p$id hello");

        $this->assertStringContainsString('Anonymous 1</a> hello', $reply['attributes']['contentHtml']);
        $this->assertSame("@\"Anonymous 1\"#p$id hello", $this->api('GET', '/api/posts/'.$reply['id'], self::MARCO)['data']['attributes']['content']);

        $this->database()->table('posts')->where('id', 1)->update(['user_id' => null]);
        $this->assertStringContainsString('[deleted]</a> you', $this->reply(self::HANA, false, 1, '@"x"#p1 you')['attributes']['contentHtml']);
    }

    #[Test]
    public function the_page_without_javascript_uses_the_label(): void
    {
        $this->reply(self::HANA, true);

        $html = (string) $this->send($this->request('GET', '/d/1'))->getBody();

        $this->assertStringContainsString('<h2 class="PostUser-name">Anonymous 1</h2>', $html);
        $this->assertStringContainsString('<h2 class="PostUser-name">marco</h2>', $html);
        $this->assertStringNotContainsString('"type":"anonymous"', $html);
        $this->assertStringNotContainsString('secretivehana', $html);
    }

    #[Test]
    public function notifications_carry_the_number(): void
    {
        $named = (int) $this->reply(self::MARCO, false)['id'];
        $this->database()->table('discussion_user')->insert(['user_id' => self::MODERATOR, 'discussion_id' => 1, 'subscription' => 'follow', 'last_read_post_number' => 2]);

        $this->reply(self::HANA, true, 1, "@\"marco\"#p$named hi");
        $this->reply(self::HANA, true, 1, '@"marco"#'.self::MARCO.' hi');
        $this->queue()->run($this->app()->getContainer(), SendNotificationsJob::class, SendReplyNotification::class);

        foreach ([self::MARCO => ['postMentioned', 'userMentioned'], self::MODERATOR => ['newPost']] as $user => $types) {
            $list = array_column($this->api('GET', '/api/notifications', $user)['data'], 'attributes');

            $this->assertEqualsCanonicalizing($types, array_column($list, 'contentType'));
            $this->assertSame([1], array_values(array_unique(array_column($list, 'anonymousNumber'))));
        }
    }
}
