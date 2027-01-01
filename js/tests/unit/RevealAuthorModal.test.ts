import { jest } from '@jest/globals';
import mq from 'mithril-query';
import app from 'flarum/forum/app';
import ModalManagerState from 'flarum/common/states/ModalManagerState';
import RevealAuthorModal from '../../src/forum/components/RevealAuthorModal';
import bootstrap, { makePost } from '../bootstrap';

describe('RevealAuthorModal', () => {
  beforeEach(bootstrap);

  const answer = (attributes: object) => {
    const request = jest.fn<any>().mockResolvedValue({ data: { attributes } });
    app.request = request as any;

    return request;
  };

  const open = () =>
    mq(RevealAuthorModal, { post: makePost(7), state: new ModalManagerState(), animateShow: () => {}, animateHide: () => {} } as any);

  it('asks for a reason before it can be sent', () => {
    const modal = open();

    expect(modal.first('button[type=submit]').getAttribute('disabled')).not.toBeNull();
    modal.setValue('textarea', '   ');
    expect(modal.first('button[type=submit]').getAttribute('disabled')).not.toBeNull();
    modal.setValue('textarea', 'Report 41');
    expect(modal.first('button[type=submit]').getAttribute('disabled')).toBeNull();
  });

  it('shows the author without putting them in the store', async () => {
    const request = answer({
      author: { id: '9', username: 'hana', displayName: 'Hana', slug: 'hana', avatarUrl: null },
      ipAddress: '203.0.113.77',
    });
    app.route = Object.assign(() => '/u/hana', app.route) as any;
    const modal = open();

    modal.setValue('textarea', ' Report 41 ');
    modal.trigger('form', 'submit');
    await new Promise((resolve) => setTimeout(resolve));
    modal.redraw();

    expect((request.mock.calls[0][0] as any).body.data).toEqual({
      type: 'anonymous-reveals',
      attributes: { reason: 'Report 41' },
      relationships: { post: { data: { type: 'posts', id: '7' } } },
    });
    expect(modal).toContainRaw('Hana');
    expect(modal).toContainRaw('203.0.113.77');
    expect(app.store.getById('users', '9')).toBeUndefined();
  });

  it('says when the account is gone', async () => {
    answer({ author: null, ipAddress: null });
    const modal = open();

    modal.setValue('textarea', 'Report 41');
    modal.trigger('form', 'submit');
    await new Promise((resolve) => setTimeout(resolve));
    modal.redraw();

    expect(modal).toContainRaw('account no longer exists.');
    expect(modal).toContainRaw('Not kept');
  });
});
