import { extend } from 'flarum/common/extend';
import Avatar from 'flarum/common/components/Avatar';
import Icon from 'flarum/common/components/Icon';
import AnonymousUser from './AnonymousUser';

export default function drawAnonymousAvatars(): void {
  extend(Avatar.prototype, 'view', function (vnode: any) {
    if (this.attrs.user instanceof AnonymousUser) {
      vnode.children = [<Icon name="fas fa-user-secret" />];
    }
  });
}
