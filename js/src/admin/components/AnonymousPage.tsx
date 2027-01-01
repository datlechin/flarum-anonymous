import app from 'flarum/admin/app';
import ExtensionPage, { type ExtensionPageAttrs } from 'flarum/admin/components/ExtensionPage';
import Alert from 'flarum/common/components/Alert';
import Button from 'flarum/common/components/Button';
import Form from 'flarum/common/components/Form';
import Link from 'flarum/common/components/Link';
import LoadingIndicator from 'flarum/common/components/LoadingIndicator';
import Placeholder from 'flarum/common/components/Placeholder';
import humanTime from 'flarum/common/helpers/humanTime';
import username from 'flarum/common/helpers/username';
import type Post from 'flarum/common/models/Post';
import type Mithril from 'mithril';
import type AnonymousBlock from '../../common/models/AnonymousBlock';
import type AnonymousReveal from '../../common/models/AnonymousReveal';
import RecordsState from '../RecordsState';

const trans = (key: string, params = {}) => app.translator.trans(`datlechin-anonymous.admin.${key}`, params);

export default class AnonymousPage extends ExtensionPage {
  reveals = new RecordsState<AnonymousReveal>('anonymous-reveals');
  blocks = new RecordsState<AnonymousBlock>('anonymous-blocks');

  oninit(vnode: Mithril.Vnode<ExtensionPageAttrs, this>) {
    super.oninit(vnode);

    if (!this.extension || !this.isEnabled()) return;

    this.reveals.refresh();
    this.blocks.refresh();
  }

  content() {
    return (
      <div className="ExtensionPage-settings">
        <div className="container">
          <Form>
            <div className="Form-group">
              <Alert dismissible={false}>{trans('uninstall_note')}</Alert>
            </div>
            <div className="Form-group">
              <label id="AnonymousPage-reveals">{trans('reveals.title')}</label>
              <p className="helpText">{trans('reveals.help')}</p>
              {this.table('reveals', this.reveals, trans('reveals.reason'), (reveal) => reveal.reason())}
            </div>
            <div className="Form-group">
              <label id="AnonymousPage-blocks">{trans('blocks.title')}</label>
              <p className="helpText">{trans('blocks.help')}</p>
              {this.table('blocks', this.blocks, trans('blocks.actions'), (block) => (
                <Button className="Button Button--link" onclick={() => this.unblock(block)}>
                  {trans('blocks.remove_button')}
                </Button>
              ))}
            </div>
          </Form>
        </div>
      </div>
    );
  }

  table<T extends AnonymousBlock | AnonymousReveal>(
    name: string,
    state: RecordsState<T>,
    heading: Mithril.Children,
    cell: (record: T) => Mithril.Children
  ): Mithril.Children {
    if (state.isInitialLoading()) return <LoadingIndicator />;
    if (!state.items().length) return <Placeholder text={trans(`${name}.empty`)} />;

    return (
      <>
        <div className="AnonymousTable-wrapper" role="region" tabindex="0" aria-labelledby={`AnonymousPage-${name}`}>
          <table className="AnonymousTable">
            <thead>
              <tr>
                <th scope="col">{trans('columns.post')}</th>
                <th scope="col">{trans('columns.actor')}</th>
                <th scope="col">{trans('columns.date')}</th>
                <th scope="col">{heading}</th>
              </tr>
            </thead>
            <tbody>
              {state.items().map((record) => (
                <tr key={record.id()}>
                  <td>{this.post(record.post())}</td>
                  <td>{username(record.actor())}</td>
                  <td>{humanTime(record.createdAt())}</td>
                  <td>{cell(record)}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
        {state.hasNext() && (
          <Button className="Button" loading={state.isLoadingNext()} onclick={() => state.loadNext()}>
            {trans('load_more_button')}
          </Button>
        )}
      </>
    );
  }

  post(post: Post | false): Mithril.Children {
    const discussion = post && post.discussion();

    if (!post || !discussion) return <span className="helpText">{trans('post_gone')}</span>;

    return (
      <Link href={`${app.forum.attribute('baseUrl')}/d/${discussion.slug()}/${post.number()}`} external target="_blank">
        {trans('post_link', { title: discussion.title(), number: post.number() })}
      </Link>
    );
  }

  async unblock(block: AnonymousBlock): Promise<void> {
    const confirmed = await app.confirm({
      message: trans('blocks.remove_confirmation'),
      confirmText: trans('blocks.remove_button'),
    });

    if (!confirmed) return;

    await block.delete();
    this.blocks.refresh();
  }
}
