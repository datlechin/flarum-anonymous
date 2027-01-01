import app from 'flarum/forum/app';
import { extend, override } from 'flarum/common/extend';
import Link from 'flarum/common/components/Link';
import Icon from 'flarum/common/components/Icon';
import punctuateSeries from 'flarum/common/helpers/punctuateSeries';
import username from 'flarum/common/helpers/username';
import type Post from 'flarum/common/models/Post';
import { anonymousUser } from '../common/AnonymousUser';

const NAMES_SHOWN = 4;

// Called by the formatter in the composer's preview, see LabelPostMentions.php.
export function labelPostMention(tag: any): boolean {
  const post = app.store.getById<Post>('posts', tag.getAttribute('id'));
  const author = post && anonymousUser(post);

  if (author) tag.setAttribute('displayname', author.displayName());

  return true;
}

// A stand-in for the post itself, so that the one in the store keeps having no user.
function withAuthor(post: Post): Post {
  const author = anonymousUser(post);

  return author ? Object.create(post, { user: { value: () => author } }) : post;
}

// The same person once, as flarum/mentions does for members. It takes all anonymous repliers for one.
export function repliersOf(replies: Post[]): Post[] {
  const seen = new Set<string>();
  const key = (reply: Post) => {
    const user = reply.user();

    return user ? `user-${user.id()}` : `anonymous-${reply.attribute('anonymousNumber') ?? ''}`;
  };
  const isYou = (reply: Post) => !!app.session.user && reply.user() === app.session.user;

  return [...replies]
    .sort((a, b) => Number(isYou(b)) - Number(isYou(a)))
    .filter((reply) => {
      const isNew = !seen.has(key(reply));
      seen.add(key(reply));

      return isNew;
    });
}

export default function addMentionLabels(): void {
  if (!('flarum-mentions' in flarum.extensions)) return;

  override(
    'ext:flarum/mentions/forum/mentionables/PostMention',
    ['replacement', 'matches', 'suggestion'],
    (original: any, post: any, ...args: unknown[]) => original(withAuthor(post), ...args)
  );

  extend('flarum/forum/components/CommentPost', 'footerItems', function (this: any, items: any) {
    const post = this.attrs.post;
    const replies: Post[] = post.mentionedBy() || [];

    if (!items.has('replies') || !replies.some((reply) => anonymousUser(reply))) return;

    const repliers = repliersOf(replies);
    const overLimit = post.mentionedByCount() > NAMES_SHOWN;
    const isYou = (reply: Post) => !!app.session.user && reply.user() === app.session.user;

    const names: any[] = repliers.slice(0, overLimit ? NAMES_SHOWN - 1 : NAMES_SHOWN).map((reply) => (
      <Link href={app.route.post(reply)} data-number={reply.number()}>
        {isYou(reply) ? app.translator.trans('flarum-mentions.forum.post.you_text') : username(reply.user() || anonymousUser(reply))}
      </Link>
    ));

    if (overLimit) names.push(app.translator.trans('flarum-mentions.forum.post.others_text', { count: post.mentionedByCount() - names.length }));

    const you = names.length > 1 ? 'mentioned_by_self_text' : 'mentioned_by_self_only_text';

    items.setContent(
      'replies',
      <div className="Post-mentionedBy">
        <span className="Post-mentionedBy-summary">
          <Icon name="fas fa-reply" />
          {app.translator.trans(`flarum-mentions.forum.post.${isYou(repliers[0]) ? you : 'mentioned_by_text'}`, {
            count: names.length,
            users: punctuateSeries(names),
          })}
        </span>
      </div>
    );
  });
}
