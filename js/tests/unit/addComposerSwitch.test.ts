import { jest } from '@jest/globals';
import mq from 'mithril-query';
import app from 'flarum/forum/app';
import ItemList from 'flarum/common/utils/ItemList';
import addComposerSwitch from '../../src/forum/addComposerSwitch';
import { choose, isAnonymous } from '../../src/forum/composing';
import bootstrap, { makeDiscussion } from '../bootstrap';

describe('addComposerSwitch', () => {
  let ReplyComposer: any;

  beforeEach(() => {
    bootstrap();
    ReplyComposer = class {
      static initAttrs() {}
      attrs = {};
      composer: any;
      constructor(attributes: object) {
        this.composer = { fields: {}, body: { attrs: { discussion: makeDiscussion(attributes) } } };
      }
      headerItems() {
        return new ItemList();
      }
      data() {
        return { content: 'Hi' };
      }
    };
    addComposerSwitch();
    flarum.reg.add('core', 'forum/components/ReplyComposer', ReplyComposer);
  });

  const confirm = (answer: boolean) => {
    app.confirm = jest.fn<any>().mockResolvedValue(answer) as any;

    return app.confirm;
  };

  const toggle = async (composer: any, checked: boolean) => {
    composer.headerItems().get('anonymous').attrs.onchange(checked);
    await new Promise((resolve) => setTimeout(resolve));
  };

  it('is only there for those who may use it', () => {
    expect(new ReplyComposer({}).headerItems().has('anonymous')).toBe(false);
    expect(new ReplyComposer({ canReplyAnonymously: true }).headerItems().has('anonymous')).toBe(true);
  });

  it('warns whoever can no longer post anonymously where they did', () => {
    const composer = new ReplyComposer({ canReplyAnonymously: false, hasPostedAnonymously: true });

    expect(mq({ view: () => composer.headerItems().toArray() })).toContainRaw('This reply will show your name.');
    expect(composer.data()).toEqual({ content: 'Hi' });
  });

  it('sends the choice', async () => {
    const ask = confirm(true);
    const composer = new ReplyComposer({ canReplyAnonymously: true });
    expect(composer.data()).toEqual({ content: 'Hi' });

    await toggle(composer, true);

    expect(composer.data()).toEqual({ content: 'Hi', isAnonymous: true });
    expect(ask).not.toHaveBeenCalled();
  });

  it('asks before showing the name of someone who was anonymous here', async () => {
    const composer = new ReplyComposer({ canReplyAnonymously: true, hasPostedAnonymously: true });
    confirm(false);
    await toggle(composer, false);
    expect(isAnonymous(composer.composer)).toBe(true);

    confirm(true);
    await toggle(composer, false);
    expect(isAnonymous(composer.composer)).toBe(false);
  });

  it('shows who the post will be from', () => {
    const { composer } = new ReplyComposer({ canReplyAnonymously: true });
    const attrs: any = { composer, user: app.session.user };

    ReplyComposer.initAttrs(attrs);
    expect(attrs.user).toBe(app.session.user);

    choose(composer, true);
    ReplyComposer.initAttrs(attrs);
    expect(attrs.user.displayName()).toBe('Anonymous');
  });
});
