import { jest } from '@jest/globals';
import app from 'flarum/forum/app';
import stopTypingIndicator from '../../src/forum/stopTypingIndicator';
import { choose } from '../../src/forum/composing';
import bootstrap, { makeDiscussion } from '../bootstrap';

class Component {
  [key: string]: any;
  oninit() {}
  oncreate() {}
  onupdate() {}
}

describe('stopTypingIndicator', () => {
  let PostStream: typeof Component;
  let DiscussionComposer: typeof Component;

  beforeEach(() => {
    bootstrap();
    PostStream = class extends Component {};
    DiscussionComposer = class extends Component {};
    PostStream.prototype.oninit = function () {
      this.checkTyping = this.send;
    };
    stopTypingIndicator();
    flarum.reg.add('core', 'forum/components/PostStream', PostStream);
    flarum.reg.add('core', 'forum/components/DiscussionComposer', DiscussionComposer);

    app.composer.body = { attrs: { discussion: makeDiscussion({ canReplyAnonymously: true }) } } as any;
    app.composer.fields = {} as any;
  });

  it('says nothing about typing in a reply while anonymous', () => {
    const stream = new PostStream();
    stream.send = jest.fn();
    stream.oninit();

    stream.checkTyping();
    expect(stream.send).toHaveBeenCalledTimes(1);

    choose(app.composer, true);
    stream.checkTyping();
    expect(stream.send).toHaveBeenCalledTimes(1);

    choose(app.composer, false);
    stream.checkTyping();
    expect(stream.send).toHaveBeenCalledTimes(2);
  });

  it('works without flarum/realtime', () => {
    const stream = new PostStream();
    stream.oninit();

    expect(stream.checkTyping).toBeUndefined();
  });

  it('stops the timer of a new discussion', () => {
    const composer = new DiscussionComposer();
    composer.composer = app.composer;
    composer._composeTypingListener = 1;

    composer.onupdate();
    expect(composer._composeTypingListener).toBe(1);

    choose(app.composer, true);
    composer.onupdate();
    expect(composer._composeTypingListener).toBeNull();
  });
});
