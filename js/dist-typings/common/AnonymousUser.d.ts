import User from 'flarum/common/models/User';
import type Model from 'flarum/common/Model';
export default class AnonymousUser extends User {
    private readonly number;
    constructor(number?: number | null);
    color(): string;
}
export declare function anonymousUser(model: Model, attribute?: string): AnonymousUser | null;
