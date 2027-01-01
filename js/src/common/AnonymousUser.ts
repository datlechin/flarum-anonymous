import app from 'flarum/common/app';
import User from 'flarum/common/models/User';
import stringToColor from 'flarum/common/utils/stringToColor';
import type Model from 'flarum/common/Model';

// What core's avatars and names can draw for a post without a user. Never in the store.
export default class AnonymousUser extends User {
  constructor(private readonly number: number | null = null) {
    const displayName = number
      ? app.translator.trans('datlechin-anonymous.lib.numbered_name', { number }, true)
      : app.translator.trans('datlechin-anonymous.lib.name', {}, true);

    super({ type: 'users', attributes: { displayName, username: displayName, avatarUrl: null } } as any, app.store);
  }

  // By name, neighbouring numbers would get the same hue.
  color(): string {
    return this.number ? '#' + stringToColor(String.fromCharCode(this.number * 137)) : super.color();
  }
}

export function anonymousUser(model: Model, attribute = 'anonymousNumber'): AnonymousUser | null {
  const number = model.attribute<number | null | undefined>(attribute);

  return number ? new AnonymousUser(number) : null;
}
