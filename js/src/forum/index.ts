import app from 'flarum/forum/app';
import drawAnonymousAvatars from '../common/drawAnonymousAvatars';
import addComposerSwitch from './addComposerSwitch';
import addLabels from './addLabels';
import addMentionLabels from './addMentionLabels';
import addPostControls from './addPostControls';
import stopTypingIndicator from './stopTypingIndicator';

export { default as extend } from './extend';
export { labelPostMention } from './addMentionLabels';

app.initializers.add('datlechin-anonymous', () => {
  drawAnonymousAvatars();
  addLabels();
  addMentionLabels();
  addComposerSwitch();
  stopTypingIndicator();
  addPostControls();
});
