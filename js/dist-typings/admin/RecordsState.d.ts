import PaginatedListState from 'flarum/common/states/PaginatedListState';
import type Model from 'flarum/common/Model';
export default class RecordsState<T extends Model> extends PaginatedListState<T> {
    private readonly resource;
    constructor(resource: string);
    get type(): string;
    items(): T[];
}
