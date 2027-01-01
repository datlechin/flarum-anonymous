import Extend from 'flarum/common/extenders';
import AnonymousBlock from './models/AnonymousBlock';
import AnonymousReveal from './models/AnonymousReveal';

export default [new Extend.Store().add('anonymous-blocks', AnonymousBlock).add('anonymous-reveals', AnonymousReveal)];
