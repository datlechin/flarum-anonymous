import Model from 'flarum/common/Model';
import type Post from 'flarum/common/models/Post';
import type User from 'flarum/common/models/User';
export default class AnonymousBlock extends Model {
    createdAt(): Date;
    post(): false | Post;
    actor(): false | User;
}
