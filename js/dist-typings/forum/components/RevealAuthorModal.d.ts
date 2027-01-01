import FormModal, { type IFormModalAttrs } from 'flarum/common/components/FormModal';
import type Post from 'flarum/common/models/Post';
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
    reason: any;
    revealed: {
        author: Author | null;
        ipAddress: string | null;
    } | null;
    className(): string;
    title(): Mithril.Children;
    content(): Mithril.Children;
    form(): Mithril.Children;
    result(): Mithril.Children;
    onsubmit(e: SubmitEvent): void;
}
export {};
