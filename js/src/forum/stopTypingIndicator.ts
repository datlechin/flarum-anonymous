import app from 'flarum/forum/app';
import { extend } from 'flarum/common/extend';
import { isAnonymous } from './composing';

// flarum/realtime tells others who is typing. It offers no hook, so this goes
// through what it leaves on the components, and has to run after it.
export default function stopTypingIndicator(): void {
  extend('flarum/forum/components/PostStream', 'oninit', function (this: any) {
    const checkTyping = this.checkTyping;

    if (!checkTyping) return;

    this.checkTyping = () => {
      if (!isAnonymous(app.composer)) checkTyping();
    };
  });

  extend('flarum/forum/components/DiscussionComposer', ['oncreate', 'onupdate'], function (this: any) {
    if (this._composeTypingListener && isAnonymous(this.composer)) {
      clearInterval(this._composeTypingListener);
      this._composeTypingListener = null;
    }
  });
}
