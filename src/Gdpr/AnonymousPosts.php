<?php

/*
 * This file is part of datlechin/flarum-anonymous.
 *
 * Copyright (c) 2027 Ngo Quoc Dat.
 *
 * For the full copyright and license information, please view the LICENSE.md
 * file that was distributed with this source code.
 */

namespace Datlechin\Anonymous\Gdpr;

use Flarum\Gdpr\Data\Posts;
use Flarum\Notification\Notification;
use Flarum\Post\Post;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

class AnonymousPosts extends Posts
{
    public static function exportDescription(): string
    {
        return self::staticTranslator()->trans('datlechin-anonymous.lib.gdpr.export_description');
    }

    public static function anonymizeDescription(): string
    {
        return self::staticTranslator()->trans('datlechin-anonymous.lib.gdpr.anonymize_description');
    }

    public static function deleteDescription(): string
    {
        return self::staticTranslator()->trans('datlechin-anonymous.lib.gdpr.delete_description');
    }

    public function export(): ?array
    {
        // Whether there are any is itself private, so this is there either way.
        if (! resolve(ExportAccess::class)->granted($this->user)) {
            return ['anonymous-posts/README.txt' => $this->translator->trans('datlechin-anonymous.lib.gdpr.left_out')];
        }

        $ips = $this->table('anonymous_authors')->pluck('ip_address', 'post_id');
        $files = [];

        $this->posts()
            ->where('type', 'comment')
            ->where('is_private', false)
            ->whereVisibleTo($this->user)
            ->eachById(function (Post $post) use (&$files, $ips): void {
                $files[] = ["anonymous-posts/post-{$post->id}.json" => $this->encodeForExport(['ip_address' => $ips[$post->id]] + $this->sanitize($post))];
            });

        return $files;
    }

    public function anonymize(): void
    {
        // A block that says which post it came from would still say who wrote that post.
        $this->table('anonymous_blocks')->update(['post_id' => null]);
        $this->table('anonymous_authors')->update(['user_id' => null, 'ip_address' => null]);
    }

    public function delete(): void
    {
        $discussionIds = $this->posts()->distinct()->pluck('discussion_id')->all();

        Notification::deleteMatching(Notification::query()
            ->whereSubjectModel(Post::class)
            ->whereIn('subject_id', $this->posts()->select('id')));

        $this->posts()->delete();

        foreach (array_chunk($discussionIds, 1000) as $ids) {
            $this->updateDiscussions($ids);
        }

        $this->user->getConnection()->afterCommit(fn () => $this->afterCommit($discussionIds));
    }

    /** @return Builder<Post> */
    private function posts(): Builder
    {
        return Post::query()->whereIn('posts.id', fn (QueryBuilder $query) => $query->select('post_id')->from('anonymous_authors')->where('anonymous_authors.user_id', $this->user->id));
    }

    private function table(string $name): QueryBuilder
    {
        return resolve(ConnectionInterface::class)->table($name)->where('user_id', $this->user->id);
    }
}
