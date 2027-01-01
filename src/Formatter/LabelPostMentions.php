<?php

/*
 * This file is part of datlechin/flarum-anonymous.
 *
 * Copyright (c) 2027 Ngo Quoc Dat.
 *
 * For the full copyright and license information, please view the LICENSE.md
 * file that was distributed with this source code.
 */

namespace Datlechin\Anonymous\Formatter;

use Datlechin\Anonymous\AnonymousLabels;
use Datlechin\Anonymous\AnonymousUser;
use Flarum\Locale\TranslatorInterface;
use s9e\TextFormatter\Configurator;
use s9e\TextFormatter\Renderer;
use s9e\TextFormatter\Utils;

// Runs after flarum/mentions, which takes a post with no user for a deleted user's.
class LabelPostMentions
{
    public function __construct(
        private readonly AnonymousLabels $labels,
        private readonly TranslatorInterface $translator
    ) {
    }

    public function configure(Configurator $config): void
    {
        $config->tags['POSTMENTION']->filterChain
            ->append([self::class, 'keep'])
            ->setJS('function(tag) { return flarum.extensions["datlechin-anonymous"].labelPostMention(tag); }');
    }

    public static function keep(): bool
    {
        return true;
    }

    public function render(Renderer $renderer, mixed $context, string $xml): string
    {
        $deleted = $this->deletedText();

        foreach (Utils::getAttributeValues($xml, 'POSTMENTION', 'id') as $id) {
            $this->labels->defer((int) $id);
        }

        return Utils::replaceAttributes($xml, 'POSTMENTION', function (array $attributes) use ($deleted): array {
            if (! ($attributes['deleted'] ?? false) && ($attributes['displayname'] ?? null) === $deleted) {
                $attributes['displayname'] = $this->label((int) $attributes['id']) ?? $deleted;
            }

            return $attributes;
        });
    }

    public function unparse(mixed $context, string $text): string
    {
        $pattern = '/@"'.preg_quote($this->deletedText(), '/').'"#p(\d+)/';

        return preg_replace_callback($pattern, function (array $match): string {
            $label = $this->label((int) $match[1]);

            return $label === null ? $match[0] : "@\"$label\"#p$match[1]";
        }, $text) ?? $text;
    }

    private function label(int $postId): ?string
    {
        $number = $this->labels->get($postId);

        return $number === null ? null : AnonymousUser::numbered($number)->display_name;
    }

    private function deletedText(): string
    {
        return $this->translator->trans('core.lib.username.deleted_text');
    }
}
