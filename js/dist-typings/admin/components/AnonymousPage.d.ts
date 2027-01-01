import ExtensionPage, { type ExtensionPageAttrs } from 'flarum/admin/components/ExtensionPage';
import type Post from 'flarum/common/models/Post';
import type Mithril from 'mithril';
import type AnonymousBlock from '../../common/models/AnonymousBlock';
import type AnonymousReveal from '../../common/models/AnonymousReveal';
import RecordsState from '../RecordsState';
export default class AnonymousPage extends ExtensionPage {
    reveals: RecordsState<AnonymousReveal>;
    blocks: RecordsState<AnonymousBlock>;
    oninit(vnode: Mithril.Vnode<ExtensionPageAttrs, this>): void;
    content(): JSX.Element;
    table<T extends AnonymousBlock | AnonymousReveal>(name: string, state: RecordsState<T>, heading: Mithril.Children, cell: (record: T) => Mithril.Children): Mithril.Children;
    post(post: Post | false): Mithril.Children;
    unblock(block: AnonymousBlock): Promise<void>;
}
