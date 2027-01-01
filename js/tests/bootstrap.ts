import fs from 'fs';
import path from 'path';
import flatten from 'flat';
import jsYaml from 'js-yaml';
import bootstrapForum from '@flarum/jest-config/src/bootstrap/forum';
import app from 'flarum/forum/app';
import Post from 'flarum/common/models/Post';
import Discussion from 'flarum/common/models/Discussion';

export default function bootstrap(): void {
  app.store.data = {};
  bootstrapForum();
  app.boot();
  app.forum.pushAttributes({ apiUrl: 'https://127.0.0.1:9/api' });
  app.translator.addTranslations(flatten(jsYaml.load(fs.readFileSync(path.resolve(process.cwd(), '../locale/en.yml'), 'utf8')) as object));
}

export const makePost = (id: number, attributes = {}, relationships = {}) =>
  app.store.pushObject<Post>({
    type: 'posts',
    id: String(id),
    attributes: { number: id, contentType: 'comment', ...attributes },
    relationships,
  } as any)!;

export const makeDiscussion = (attributes = {}) =>
  app.store.pushObject<Discussion>({ type: 'discussions', id: '1', attributes: { title: 'Help', slug: '1-help', ...attributes } } as any)!;
