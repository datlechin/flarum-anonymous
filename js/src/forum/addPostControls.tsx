import app from 'flarum/forum/app';
import { extend } from 'flarum/common/extend';
import Button from 'flarum/common/components/Button';
import PostControls from 'flarum/forum/utils/PostControls';
import type Post from 'flarum/common/models/Post';

async function block(post: Post): Promise<void> {
  const confirmed = await app.confirm({
    title: app.translator.trans('datlechin-anonymous.forum.block.title'),
    message: app.translator.trans('datlechin-anonymous.forum.block.message'),
    confirmText: app.translator.trans('datlechin-anonymous.forum.block.submit_button'),
    danger: true,
  });

  if (!confirmed) return;

  await app.store.createRecord('anonymous-blocks').save({ relationships: { post } });
  app.alerts.show({ type: 'success' }, app.translator.trans('datlechin-anonymous.forum.block.done_message'));
}

async function unblock(post: Post, id: number): Promise<void> {
  await app.request({ method: 'DELETE', url: `${app.forum.attribute('apiUrl')}/anonymous-blocks/${id}` });

  post.pushAttributes({ anonymousBlockId: null });
  app.alerts.show({ type: 'success' }, app.translator.trans('datlechin-anonymous.forum.block.undone_message'));
  m.redraw();
}

export default function addPostControls(): void {
  extend(PostControls as any, 'moderationControls', function (items: any, post: any) {
    if (post.contentType() !== 'comment' || !post.attribute('isAnonymous') || post.attribute('isOwnAnonymous')) return;

    if (app.forum.attribute('canRevealAnonymousAuthors')) {
      items.add(
        'revealAnonymousAuthor',
        <Button icon="fas fa-user-secret" onclick={() => app.modal.show(() => import('./components/RevealAuthorModal'), { post })}>
          {app.translator.trans('datlechin-anonymous.forum.post_controls.reveal_button')}
        </Button>,
        -10
      );
    }

    if (app.forum.attribute('canBlockAnonymousAuthors')) {
      const id = post.attribute('anonymousBlockId');

      items.add(
        'blockAnonymousAuthor',
        <Button icon="fas fa-ban" onclick={() => (id ? unblock(post, id) : block(post)).catch(() => {})}>
          {app.translator.trans(`datlechin-anonymous.forum.post_controls.${id ? 'unblock' : 'block'}_button`)}
        </Button>,
        -20
      );
    }
  });
}
