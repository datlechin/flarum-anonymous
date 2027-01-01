import app from 'flarum/forum/app';
import type ComposerState from 'flarum/forum/states/ComposerState';
import type Discussion from 'flarum/common/models/Discussion';

const discussionOf = (composer: ComposerState): Discussion | undefined => composer.body.attrs.discussion;

export function canPostAnonymously(composer: ComposerState): boolean {
  const discussion = discussionOf(composer);

  if (discussion) return !!discussion.attribute('canReplyAnonymously');

  const tags: any[] = (composer.fields as any).tags ?? [];

  return !!app.forum.attribute('canStartDiscussionAnonymously') && tags.every((tag) => tag.attribute('canStartAnonymously'));
}

export function hasPostedAnonymously(composer: ComposerState): boolean {
  return !!discussionOf(composer)?.attribute('hasPostedAnonymously');
}

// Goes on the way the last post here was written, since a slip would undo the anonymity of all of them.
export function isAnonymous(composer: ComposerState): boolean {
  const chosen = (composer.fields as any).isAnonymous;

  if (chosen !== undefined) return !!chosen;

  const discussion = discussionOf(composer);

  return !!discussion && canPostAnonymously(composer) && !!(discussion.attribute('lastPostedAnonymously') ?? hasPostedAnonymously(composer));
}

export function choose(composer: ComposerState, anonymous: boolean): void {
  (composer.fields as any).isAnonymous = anonymous;
}
