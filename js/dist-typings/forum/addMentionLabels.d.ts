import type Post from 'flarum/common/models/Post';
export declare function labelPostMention(tag: any): boolean;
export declare function repliersOf(replies: Post[]): Post[];
export default function addMentionLabels(): void;
