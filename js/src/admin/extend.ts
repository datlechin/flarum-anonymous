import app from 'flarum/admin/app';
import Extend from 'flarum/common/extenders';
import commonExtend from '../common/extend';
import AnonymousPage from './components/AnonymousPage';

export default [
  ...commonExtend,

  new Extend.Admin()
    .page(AnonymousPage)
    .permission(
      () => ({
        icon: 'fas fa-user-secret',
        label: app.translator.trans('datlechin-anonymous.admin.permissions.start_label'),
        permission: 'discussion.startAnonymously',
      }),
      'start',
      60
    )
    .permission(
      () => ({
        icon: 'fas fa-user-secret',
        label: app.translator.trans('datlechin-anonymous.admin.permissions.reply_label'),
        permission: 'discussion.replyAnonymously',
      }),
      'reply',
      60
    )
    .permission(
      () => ({
        icon: 'fas fa-ban',
        label: app.translator.trans('datlechin-anonymous.admin.permissions.block_label'),
        permission: 'datlechin-anonymous.block',
      }),
      'moderate',
      30
    )
    .permission(
      () => ({
        icon: 'fas fa-user-tag',
        label: app.translator.trans('datlechin-anonymous.admin.permissions.reveal_label'),
        permission: 'datlechin-anonymous.reveal',
      }),
      'moderate',
      29
    ),
];
