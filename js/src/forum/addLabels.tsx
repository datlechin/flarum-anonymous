import app from 'flarum/forum/app';
import { extend, override } from 'flarum/common/extend';
import Avatar from 'flarum/common/components/Avatar';
import Badge from 'flarum/common/components/Badge';
import Icon from 'flarum/common/components/Icon';
import Link from 'flarum/common/components/Link';
import Tooltip from 'flarum/common/components/Tooltip';
import humanTime from 'flarum/common/helpers/humanTime';
import username from 'flarum/common/helpers/username';
import Notification from 'flarum/common/models/Notification';
import type User from 'flarum/common/models/User';
import AnonymousUser, { anonymousUser } from '../common/AnonymousUser';
import { isAnonymous } from './composing';

export default function addLabels(): void {
  extend('flarum/forum/components/PostUser', 'noUserViewItems', function (this: any, items: any, _user: unknown, post: any) {
    const author = anonymousUser(post);

    if (!author) return;

    const Heading = this.headingTag();
    const name = username(author);

    items.setContent(
      'postUser-name',
      <Heading className="PostUser-name">
        <Avatar user={author} className="Post-avatar" />{' '}
        {post.attribute('isOwnAnonymous') ? app.translator.trans('datlechin-anonymous.forum.post.own_name', { username: name }) : name}
      </Heading>
    );

    if (post.attribute('anonymousNumber') === post.discussion()?.attribute('anonymousNumber')) {
      items.add(
        'postUser-badges',
        <ul className="PostUser-badges badges badges--packed">
          <li className="item-anonymousStarter">
            <Badge type="anonymousStarter" icon="fas fa-pen" label={app.translator.trans('datlechin-anonymous.forum.post.starter_badge')} />
          </li>
        </ul>,
        90
      );
    }
  });

  override('flarum/forum/components/CommentPost', 'avatar', function (this: any, original: any) {
    const author = anonymousUser(this.attrs.post);

    return author ? <Avatar user={author} className="Post-avatar" /> : original();
  });

  override('flarum/forum/components/EventPost', 'content', function (this: any, original: any) {
    const post = this.attrs.post;
    const author = anonymousUser(post);

    if (!author) return original();

    const data = { ...this.descriptionData(), user: author, username: username(author), time: humanTime(post.createdAt()) };

    return [<div className="EventPost-info">{this.description(data)}</div>];
  });

  override('flarum/forum/components/PostPreview', 'view', function (this: any, original: any) {
    const post = this.attrs.post;
    const author = anonymousUser(post);

    if (!author) return original();

    return (
      <Link className="PostPreview" href={app.route.post(post)} onclick={this.attrs.onclick}>
        <span className="PostPreview-content">
          <Avatar user={author} /> {username(author)} <span className="PostPreview-excerpt">{this.excerpt()}</span>
        </span>
      </Link>
    );
  });

  override('flarum/forum/components/TerminalPost', 'view', function (this: any, original: any) {
    const discussion = this.attrs.discussion;
    const lastPost = this.attrs.lastPost && !!discussion.replyCount();
    const author = anonymousUser(discussion, lastPost ? 'lastPostedAnonymousNumber' : 'anonymousNumber');
    const time = lastPost ? discussion.lastPostedAt() : discussion.createdAt();

    if (!author || !time) return original();

    return (
      <span>
        {lastPost && <Icon name="fas fa-reply" />}{' '}
        {app.translator.trans(`core.forum.discussion_list.${lastPost ? 'replied' : 'started'}_text`, { user: author, ago: humanTime(time) })}
      </span>
    );
  });

  extend('flarum/forum/components/DiscussionListItem', 'authorItems', function (this: any, items: any) {
    const author = this.attrs.author ? null : anonymousUser(this.attrs.post ?? this.attrs.discussion);

    if (!author || !items.has('avatar')) return;

    items.setContent(
      'avatar',
      <Tooltip text={this.authorTooltipText(author)} position="right">
        <span className="DiscussionListItem-author-avatar">
          <Avatar user={author} title="" />
        </span>
      </Tooltip>
    );
  });

  override(Notification.prototype, 'fromUser', function (this: Notification, original: () => User | null | false) {
    return original() || (anonymousUser(this) as any);
  });

  override('flarum/forum/components/ReplyPlaceholder', 'view', function (this: any, original: any) {
    if (!app.composer.composingReplyTo(this.attrs.discussion) || !isAnonymous(app.composer)) return original();

    const author = new AnonymousUser();
    const ComposerPostPreview = flarum.reg.get('core', 'forum/components/ComposerPostPreview') as any;

    return (
      <article className="Post CommentPost editing" aria-busy="true">
        <div className="Post-container">
          <div className="Post-side">
            <Avatar user={author} className="Post-avatar" />
          </div>
          <div className="Post-main">
            <header className="Post-header">
              <div className="PostUser">
                <h2 className="PostUser-name">{username(author)}</h2>
              </div>
            </header>
            <div className="Post-body">
              <ComposerPostPreview className="Post-body" composer={app.composer} surround={this.anchorPreview.bind(this)} />
            </div>
          </div>
        </div>
      </article>
    );
  });

  flarum.reg.onLoad('core', 'forum/components/EditPostComposer', (EditPostComposer: any) => {
    extend(EditPostComposer, 'initAttrs', function (_: unknown, attrs: any) {
      attrs.user ||= anonymousUser(attrs.post);
    });
  });
}
