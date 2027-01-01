import PaginatedListState from 'flarum/common/states/PaginatedListState';
import type Model from 'flarum/common/Model';

export default class RecordsState<T extends Model> extends PaginatedListState<T> {
  constructor(private readonly resource: string) {
    super({}, 1, 20);
  }

  get type(): string {
    return this.resource;
  }

  items(): T[] {
    return this.getAllItems();
  }
}
