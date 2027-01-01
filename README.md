# Anonymous

[![License](https://img.shields.io/badge/license-MIT-blue.svg)](https://github.com/datlechin/flarum-anonymous/blob/main/LICENSE.md) [![Latest Stable Version](https://img.shields.io/packagist/v/datlechin/flarum-anonymous.svg)](https://packagist.org/packages/datlechin/flarum-anonymous) [![Total Downloads](https://img.shields.io/packagist/dt/datlechin/flarum-anonymous.svg)](https://packagist.org/packages/datlechin/flarum-anonymous) [![Sponsor](https://img.shields.io/github/sponsors/datlechin?logo=githubsponsors&label=Sponsor)](https://github.com/sponsors/datlechin)

Let members post without showing their name.

![A discussion between two anonymous members and two named ones](https://raw.githubusercontent.com/datlechin/flarum-anonymous/main/screenshots/discussion.png)

## Install

```sh
composer require datlechin/flarum-anonymous
```

Enable Anonymous under Admin > Extensions, then choose who may start discussions and reply anonymously. Nobody can until you do. Needs Flarum 2.1 and PHP 8.3.

## Post anonymously

Turn on **Post anonymously** in the composer.

![The switch in the composer](https://raw.githubusercontent.com/datlechin/flarum-anonymous/main/screenshots/composer.png)

- A person keeps one number within a discussion, such as Anonymous 2, and gets a new one in the next.
- They can still edit, hide and rename what they wrote, and are told about replies.
- A post can't be switched between anonymous and named later.
- Once they leave the page, only a moderator can restore a reply they hid.
- The switch stays on where you posted anonymously before, and asks before it shows your name.

## Permissions

| Permission | By default |
| --- | --- |
| Start discussions anonymously | Nobody, can be set per tag |
| Reply to discussions anonymously | Nobody, can be set per tag |
| Block people from posting anonymously | Moderators |
| See who wrote anonymous posts | Admins |

### Blocking

Moderators can block whoever wrote a post from posting anonymously. They aren't told who it is.

### Revealing

![A reason is needed to reveal an author](https://raw.githubusercontent.com/datlechin/flarum-anonymous/main/screenshots/reveal.png)

Revealing an author needs a reason. Who asked, when and why is listed on the extension's page, without the name that was found.

## What is hidden

Posts are saved without an author. Who wrote them is kept in a separate table, so other extensions see a post by a deleted user.

- The audit log, uploaded files, polls, webhooks, notifications and emails don't name the author.
- The IP address is deleted after 90 days. This needs [the scheduler](https://docs.flarum.org/2.x/scheduler).
- A GDPR export includes a person's own anonymous posts. Somebody else exporting it gets them only if they may see authors.

## What is not hidden

- When a member was last seen, and that they are online.
- That somebody is typing, before they turn the switch on.
- How they write, and what they tell about themselves.
- Anything, from someone who can read the database or its backups.
- What an extension this one doesn't know about records on its own.

## Disabling

Anonymous posts show as written by "[deleted]", and get their labels back when you enable it again. Purging its data deletes who wrote them for good.

## Update

```sh
composer update datlechin/flarum-anonymous
php flarum migrate
php flarum cache:clear
```

The [changelog](https://github.com/datlechin/flarum-anonymous/blob/main/CHANGELOG.md) lists what changed.

## Sponsors

If this extension is useful to you, you can sponsor the work via [GitHub Sponsors](https://github.com/sponsors/datlechin) or [Buy Me a Coffee](https://buymeacoffee.com/ngoquocdat).

## Links

- [Discuss](https://discuss.flarum.org/d/40810)
- [Packagist](https://packagist.org/packages/datlechin/flarum-anonymous)
- [GitHub](https://github.com/datlechin/flarum-anonymous)
- [Report an issue](https://github.com/datlechin/flarum-anonymous/issues)
