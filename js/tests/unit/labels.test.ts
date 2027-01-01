import app from 'flarum/forum/app';
import Notification from 'flarum/common/models/Notification';
import User from 'flarum/common/models/User';
import AnonymousUser, { anonymousUser } from '../../src/common/AnonymousUser';
import addLabels from '../../src/forum/addLabels';
import { labelPostMention, repliersOf } from '../../src/forum/addMentionLabels';
import bootstrap, { makePost } from '../bootstrap';

const by = (id: string) => ({ user: { data: { type: 'users', id } } });

describe('labels', () => {
  beforeEach(bootstrap);

  it('names an anonymous post and nothing else', () => {
    expect(anonymousUser(makePost(1, { anonymousNumber: 2 }))?.displayName()).toBe('Anonymous 2');
    expect(anonymousUser(makePost(2, { anonymousNumber: null }))).toBeNull();
    expect(new AnonymousUser().displayName()).toBe('Anonymous');
  });

  it('gives neighbours different colours and keeps out of the store', () => {
    const before = app.store.all('users').length;
    const colours = [1, 2, 3, 4, 5].map((number) => new AnonymousUser(number).color());

    expect(new Set(colours).size).toBe(5);
    expect(app.store.all('users')).toHaveLength(before);
  });

  it('labels a mention in the preview', () => {
    makePost(1, { anonymousNumber: 2 });
    makePost(2);
    const mention = (id: string) => {
      const attributes: Record<string, string> = { id, displayname: '[deleted]' };
      labelPostMention({
        getAttribute: (name: string) => attributes[name],
        setAttribute: (name: string, value: string) => (attributes[name] = value),
      });

      return attributes.displayname;
    };

    expect(mention('1')).toBe('Anonymous 2');
    expect(mention('2')).toBe('[deleted]');
    expect(mention('9')).toBe('[deleted]');
  });

  it('lists each replier once, you first', () => {
    app.store.pushObject<User>({ type: 'users', id: '2', attributes: { username: 'marco', displayName: 'marco' } } as any);
    const replies = [
      makePost(1, { anonymousNumber: 1 }),
      makePost(2, { anonymousNumber: 2 }),
      makePost(3, { anonymousNumber: 1 }),
      makePost(4, {}, by('2')),
      makePost(5, {}, by('1')),
      makePost(6, {}, by('1')),
    ];

    expect(repliersOf(replies).map((post) => post.id())).toEqual(['5', '1', '2', '4']);
  });

  it('says who a notification is from', () => {
    addLabels();
    const from = (attributes: object, relationships = {}) =>
      (new Notification({ type: 'notifications', id: '1', attributes, relationships } as any, app.store).fromUser() || null)?.displayName();

    expect(from({ anonymousNumber: 3 })).toBe('Anonymous 3');
    expect(from({ anonymousNumber: null })).toBeUndefined();
    expect(from({}, { fromUser: { data: { type: 'users', id: '1' } } })).toBe('Admin');
  });
});
