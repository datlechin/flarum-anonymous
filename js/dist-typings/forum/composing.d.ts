import type ComposerState from 'flarum/forum/states/ComposerState';
export declare function canPostAnonymously(composer: ComposerState): boolean;
export declare function hasPostedAnonymously(composer: ComposerState): boolean;
export declare function isAnonymous(composer: ComposerState): boolean;
export declare function choose(composer: ComposerState, anonymous: boolean): void;
