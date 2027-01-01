import app from 'flarum/admin/app';
import drawAnonymousAvatars from '../common/drawAnonymousAvatars';

export { default as extend } from './extend';

app.initializers.add('datlechin-anonymous', () => {
  drawAnonymousAvatars();
});
