import app from 'flarum/forum/app';
import FormModal, { type IFormModalAttrs } from 'flarum/common/components/FormModal';
import Avatar from 'flarum/common/components/Avatar';
import Button from 'flarum/common/components/Button';
import Form from 'flarum/common/components/Form';
import FormGroup from 'flarum/common/components/FormGroup';
import IPAddress from 'flarum/common/components/IPAddress';
import LabelValue from 'flarum/common/components/LabelValue';
import Link from 'flarum/common/components/Link';
import username from 'flarum/common/helpers/username';
import Stream from 'flarum/common/utils/Stream';
import type Post from 'flarum/common/models/Post';
import User from 'flarum/common/models/User';
import type Mithril from 'mithril';

interface Author {
  id: string;
  username: string;
  displayName: string;
  slug: string;
  avatarUrl: string | null;
}

interface IRevealAuthorModalAttrs extends IFormModalAttrs {
  post: Post;
}

export default class RevealAuthorModal extends FormModal<IRevealAuthorModalAttrs> {
  reason = Stream('');
  revealed: { author: Author | null; ipAddress: string | null } | null = null;

  className(): string {
    return 'RevealAuthorModal Modal--small';
  }

  title(): Mithril.Children {
    return app.translator.trans('datlechin-anonymous.forum.reveal.title');
  }

  content(): Mithril.Children {
    return <div className="Modal-body">{this.revealed ? this.result() : this.form()}</div>;
  }

  form(): Mithril.Children {
    return (
      <Form description={app.translator.trans('datlechin-anonymous.forum.reveal.help')}>
        <FormGroup
          type="textarea"
          name="reason"
          label={app.translator.trans('datlechin-anonymous.forum.reveal.reason_label')}
          stream={this.reason}
          maxlength={500}
          rows={3}
          required
          disabled={this.loading}
        />
        <div className="Form-group Form-controls">
          <Button type="submit" className="Button Button--primary Button--block" loading={this.loading} disabled={!this.reason().trim()}>
            {app.translator.trans('datlechin-anonymous.forum.reveal.submit_button')}
          </Button>
        </div>
      </Form>
    );
  }

  result(): Mithril.Children {
    const { author, ipAddress } = this.revealed!;
    const user = author && new User({ type: 'users', id: author.id, attributes: author } as any, app.store);

    return (
      <Form>
        <div className="Form-group RevealAuthorModal-author">
          {user ? (
            <Link href={app.route('user', { username: author!.slug })} target="_blank">
              <Avatar user={user} /> {username(user)}
            </Link>
          ) : (
            app.translator.trans('datlechin-anonymous.lib.author_gone')
          )}
        </div>
        <LabelValue
          label={app.translator.trans('datlechin-anonymous.forum.reveal.ip_label')}
          value={ipAddress ? <IPAddress ip={ipAddress} /> : app.translator.trans('datlechin-anonymous.forum.reveal.no_ip')}
        />
        <p className="helpText">{app.translator.trans('datlechin-anonymous.forum.reveal.logged')}</p>
      </Form>
    );
  }

  onsubmit(e: SubmitEvent): void {
    e.preventDefault();

    this.loading = true;

    // Not through the store, where the name would stay for the rest of the visit.
    app
      .request<any>({
        method: 'POST',
        url: `${app.forum.attribute('apiUrl')}/anonymous-reveals`,
        errorHandler: this.onerror.bind(this),
        body: {
          data: {
            type: 'anonymous-reveals',
            attributes: { reason: this.reason().trim() },
            relationships: { post: { data: { type: 'posts', id: this.attrs.post.id() } } },
          },
        },
      })
      .then(({ data }) => {
        this.revealed = data.attributes;
      })
      .catch(() => {})
      .then(() => this.loaded());
  }
}
