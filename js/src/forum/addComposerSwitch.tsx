import app from 'flarum/forum/app';
import { extend } from 'flarum/common/extend';
import Switch from 'flarum/common/components/Switch';
import type ComposerState from 'flarum/forum/states/ComposerState';
import AnonymousUser from '../common/AnonymousUser';
import { canPostAnonymously, choose, hasPostedAnonymously, isAnonymous } from './composing';

const COMPOSERS = ['forum/components/ReplyComposer', 'forum/components/DiscussionComposer'];

async function toggle(composer: ComposerState, anonymous: boolean): Promise<void> {
  if (!anonymous && hasPostedAnonymously(composer)) {
    const confirmed = await app.confirm({
      title: app.translator.trans('datlechin-anonymous.forum.composer.confirm_title'),
      message: app.translator.trans('datlechin-anonymous.forum.composer.confirm_message'),
      confirmText: app.translator.trans('datlechin-anonymous.forum.composer.confirm_button'),
      danger: true,
    });

    if (!confirmed) return;
  }

  choose(composer, anonymous);
  m.redraw();
}

export default function addComposerSwitch(): void {
  COMPOSERS.forEach((path) => {
    extend(`flarum/${path}`, 'headerItems', function (this: any, items: any) {
      const composer: ComposerState = this.composer;
      const on = isAnonymous(composer);

      if (canPostAnonymously(composer) || on) {
        items.add(
          'anonymous',
          <Switch state={on} disabled={this.attrs.disabled || this.loading} onchange={(checked: boolean) => toggle(composer, checked)}>
            {app.translator.trans('datlechin-anonymous.forum.composer.switch_label')}
          </Switch>,
          -10
        );
      } else if (hasPostedAnonymously(composer)) {
        items.add('anonymous', <span className="helpText">{app.translator.trans('datlechin-anonymous.forum.composer.named_warning')}</span>, -10);
      }
    });

    extend(`flarum/${path}`, 'data', function (this: any, data: any) {
      if (isAnonymous(this.composer)) data.isAnonymous = true;
    });

    flarum.reg.onLoad('core', path, (Composer: any) => {
      extend(Composer, 'initAttrs', function (_: unknown, attrs: any) {
        if (!attrs.composer || !isAnonymous(attrs.composer)) return;

        attrs.user = new AnonymousUser();
        attrs.submitLabel = app.translator.trans('datlechin-anonymous.forum.composer.submit_button');
      });
    });
  });
}
