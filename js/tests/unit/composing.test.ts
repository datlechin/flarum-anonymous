import app from 'flarum/forum/app';
import { canPostAnonymously, choose, isAnonymous } from '../../src/forum/composing';
import bootstrap, { makeDiscussion } from '../bootstrap';

const replying = (attributes: object) => ({ fields: {}, body: { attrs: { discussion: makeDiscussion(attributes) } } }) as any;
const starting = (tags: boolean[]) => ({ fields: { tags: tags.map((allowed) => ({ attribute: () => allowed })) }, body: { attrs: {} } }) as any;

describe('composing', () => {
  beforeEach(bootstrap);

  it.each([
    [{}, false],
    [{ canReplyAnonymously: true }, false],
    [{ canReplyAnonymously: true, hasPostedAnonymously: true }, true],
    [{ canReplyAnonymously: true, hasPostedAnonymously: true, lastPostedAnonymously: false }, false],
    [{ canReplyAnonymously: false, hasPostedAnonymously: true }, false],
  ])('starts a reply the way the last one was written: %j', (attributes, expected) => {
    expect(isAnonymous(replying(attributes))).toBe(expected);
  });

  it('keeps what was chosen', () => {
    const composer = replying({ canReplyAnonymously: true, hasPostedAnonymously: true });
    choose(composer, false);

    expect(isAnonymous(composer)).toBe(false);
  });

  it('allows a discussion only where every tag does', () => {
    expect(canPostAnonymously(starting([]))).toBe(false);

    app.forum.pushAttributes({ canStartDiscussionAnonymously: true });

    expect(canPostAnonymously(starting([]))).toBe(true);
    expect(canPostAnonymously(starting([true]))).toBe(true);
    expect(canPostAnonymously(starting([true, false]))).toBe(false);
  });

  it('stays on when a tag is chosen that does not allow it', () => {
    app.forum.pushAttributes({ canStartDiscussionAnonymously: true });
    const composer = starting([false]);
    choose(composer, true);

    expect(isAnonymous(composer)).toBe(true);
  });
});
