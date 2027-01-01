import Model from 'flarum/common/Model';
import type Post from 'flarum/common/models/Post';
import type User from 'flarum/common/models/User';

export default class AnonymousReveal extends Model {
  reason() {
    return Model.attribute<string>('reason').call(this);
  }

  createdAt() {
    return Model.attribute<Date, string>('createdAt', Model.transformDate).call(this);
  }

  post() {
    return Model.hasOne<Post>('post').call(this);
  }

  actor() {
    return Model.hasOne<User>('actor').call(this);
  }
}
