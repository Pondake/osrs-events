<?php

namespace App\Support;

use App\Models\AuditLog;
use App\Models\Event;
use App\Models\PluginRequestStat;
use App\Models\PushSubscription;
use App\Models\UserNotification;
use Carbon\CarbonInterval;

/**
 * The text of `/privacy` and `/terms`, in one place.
 *
 * These are CMS pages like any other — an admin can edit them at admin →
 * Content — but they are the two whose text has to match what the code
 * actually does, and the code changes far more often than anybody remembers
 * to reread a policy. So the accurate version lives here, in the repository,
 * next to the schema it describes.
 *
 * **Two consumers, one source.** PageSeeder plants them on a fresh install;
 * `pages:sync-legal` applies them to a database where the rows already exist,
 * because the seeder uses firstOrCreate and will never touch an existing page.
 * Without that second route, editing this file would silently fix nothing on
 * any environment that had already run.
 *
 * Written from what the schema stores, checked against it on 2026-08-24. It is
 * still a legal document and still wants a human read before launch: being
 * accurate is the floor here, not the whole bar.
 */
final class LegalPages
{
    public const SLUGS = ['privacy', 'terms'];

    /** Rewritten by `pages:sync-legal --slug=privacy` in the deploy script, so CMS edits do not last. */
    public const SYNCED_ON_DEPLOY = ['privacy'];

    /**
     * How long an idle session survives, in words.
     *
     * Read from config rather than typed into the copy, for the same reason
     * the audit log's ninety days is: it is a retention period stated as a
     * promise, and a promise that can drift away from `config/session.php`
     * without anything failing is worse than no promise. LegalPagesTest pins
     * the two together.
     *
     * The number is the session driver's own — Laravel's database handler
     * deletes rows whose last activity is older than this.
     */
    private static function sessionLifetime(): string
    {
        return CarbonInterval::minutes((int) config('session.lifetime'))
            ->cascade()
            ->forHumans();
    }

    /** @return array<int, array<string, mixed>> */
    public static function privacy(): array
    {
        return [
            ['type' => 'prose', 'props' => ['text' => 'OSRS Events is run by one person as a free, ad-free hobby project. This page says exactly what it stores about you and why. Last updated December 2026.']],
            ['type' => 'separator', 'props' => []],
            [
                'type' => 'section',
                'props' => ['title' => 'What we store'],
                'blocks' => [
                    ['type' => 'prose', 'props' => ['text' => 'Only what the site needs to work. Which of these exist depends on how you signed up:']],
                    ['type' => 'list', 'props' => ['items' => [
                        ['text' => '**Discord ID, username and avatar**, if you log in with Discord, so we can recognise you and show you to your clan.'],
                        ['text' => '**Email address and a hashed password**, if you sign up directly instead. The password is hashed, never stored as you typed it.'],
                        ['text' => '**Your OSRS account names**. At least one is required, because events are scored from the public hiscores and those are looked up by name. You can add alts too. If you prove that a name is yours, we store when and how you did.'],
                        ['text' => '**A display name**, if you set one instead of using your Discord name.'],
                        ['text' => '**Your Discord servers**, cached from Discord when you log in, so events restricted to a server know whether you are in it.'],
                        ['text' => '**Event progress**: which events you joined, your position on a board, tiles you completed, the proof links and notes you add to a claim, and XP figures read from the hiscores.'],
                        ['text' => '**Events you are still setting up**. A half-filled create-event form is saved so you can finish it later. At most five are kept, and you can discard them yourself.'],
                        ['text' => '**When you were last active**, so admins can see whether the site is being used. Nobody else sees it.'],
                    ]]],
                ],
            ],
            ['type' => 'separator', 'props' => []],
            [
                'type' => 'section',
                'props' => ['title' => 'Staying signed in'],
                'blocks' => [
                    ['type' => 'prose', 'props' => ['text' => 'Being logged in means a session record, and a session record includes **your IP address and your browser\'s user-agent string** alongside your account. It is deleted when you log out, and a session you leave alone is discarded after **'.self::sessionLifetime().' of inactivity**, and that is the whole of how long it is kept. Admin actions are recorded with an IP address too; see below.']],
                ],
            ],
            ['type' => 'separator', 'props' => []],
            [
                'type' => 'section',
                'props' => ['title' => 'Notifications'],
                'blocks' => [
                    ['type' => 'prose', 'props' => ['text' => 'Turning on notifications registers **the device you turned them on from**. That means storing an address your browser hands out for this purpose, the keys needed to encrypt a message so only that device can read it, and the browser\'s user-agent string so you can tell your own devices apart in settings. Each device you enable is its own record, and you can remove any of them under Settings → Notifications.']],
                    ['type' => 'prose', 'props' => ['text' => 'A notification is delivered by the push service your browser belongs to: Google for Chrome, Apple for Safari, Mozilla for Firefox. **They carry the message, and they cannot read it**: it is encrypted with your device\'s keys before it leaves this server. They do learn that this site sent your device something, and when.']],
                    ['type' => 'prose', 'props' => ['text' => 'Every notification also lands in the bell at the top of the site, whether or not you turned on notifications for a device. Those lines are deleted after **'.UserNotification::RETENTION_DAYS.' days**.']],
                    ['type' => 'prose', 'props' => ['text' => 'If your account has an email address, hosts of events you joined can also have the site email you when their event is paused, cancelled or started again. There is no marketing mail of any kind, and nothing else is ever sent to that address.']],
                ],
            ],
            ['type' => 'separator', 'props' => []],
            [
                'type' => 'section',
                'props' => ['title' => 'The RuneLite plugin'],
                'blocks' => [
                    ['type' => 'prose', 'props' => ['text' => 'The OSRS Events plugin for RuneLite is optional. If you connect it, it sends this site what it needs to complete tiles for you:']],
                    ['type' => 'list', 'props' => ['items' => [
                        ['text' => '**A connection code**, created under Settings. We store only a scrambled (hashed) version of it, plus when it was last used and which plugin version used it.'],
                        ['text' => '**What happened in-game** (a kill, a drop, a kill count or a pet), with the OSRS name it happened on, the time, the monster and items involved, and the game region it happened in.'],
                        ['text' => '**How its requests went**: per hour, how many it made, whether they worked, any error and how long the answer took, so we can see when the plugin is failing. No IP address is kept, and these counts are deleted after **'.PluginRequestStat::RETENTION_DAYS.' days**.'],
                    ]]],
                    ['type' => 'prose', 'props' => ['text' => 'It never sends chat, other players\' names or your exact position. Disconnecting the plugin under Settings stops it immediately. What it already reported stays with your account, because the tiles it completed are built on it, and goes when your account does.']],
                ],
            ],
            ['type' => 'separator', 'props' => []],
            [
                'type' => 'section',
                'props' => ['title' => 'Teams and invites'],
                'blocks' => [
                    ['type' => 'list', 'props' => ['items' => [
                        ['text' => '**An invite link records who created it and who used it**, so a host can see who joined their event and revoke a link that is being passed around. Both survive the invite being used.'],
                        ['text' => '**A team can be tied to a Discord server**, and then stores that server\'s id and name so membership of it can be checked.'],
                    ]]],
                ],
            ],
            ['type' => 'separator', 'props' => []],
            [
                'type' => 'section',
                'props' => ['title' => 'Counting visits'],
                'blocks' => [
                    ['type' => 'prose', 'props' => ['text' => 'We count visits with **Umami**, a counter that runs on our own server. It sets no cookies. For each page view it stores the address of the page, the site you came from, your browser, operating system, type of device, screen size and language, and the country and region your connection is in.']],
                    ['type' => 'prose', 'props' => ['text' => 'Your IP address and browser are used to work out a code that keeps the page views of one visitor together. That code changes every month, and **the IP address itself is not stored** with the visits. The counter never receives your account, your OSRS names or the title of an event. The address of an event page does contain the id of that event.']],
                ],
            ],
            ['type' => 'separator', 'props' => []],
            [
                'type' => 'section',
                'props' => ['title' => 'What we do not do'],
                'blocks' => [
                    ['type' => 'list', 'props' => ['items' => [
                        ['text' => 'We do not read your Discord messages. The login only ever asks for your identity and your server list.'],
                        ['text' => 'We do not run advertising or third-party tracking of any kind, and we do not record your clicks or your screen. Visits are counted on our own server; see Counting visits. We also count how often an event was opened from a link made with its Share button. That is a single number per event; to count each visitor only once a day, a one-way hash of their IP address is kept until it expires after 24 hours. It is not linked to an account.'],
                        ['text' => 'We do not sell or share your data with anyone.'],
                    ]]],
                ],
            ],
            ['type' => 'separator', 'props' => []],
            [
                'type' => 'section',
                'props' => ['title' => 'Admin actions are logged'],
                'blocks' => [
                    ['type' => 'prose', 'props' => ['text' => 'Actions taken by site admins, such as granting a role or deleting an account, are recorded in an audit log so there is a record of who did what. An entry keeps the display name of the account it was about **even after that account is deleted**, because an entry that reads "deleted user" is not a record of anything. It also stores the IP address the action came from.']],
                    ['type' => 'prose', 'props' => ['text' => '**Entries are deleted after 90 days.** That is the whole retention period, and it is the reason the paragraph above is a limit rather than an open ending.']],
                ],
            ],
            ['type' => 'separator', 'props' => []],
            [
                'type' => 'section',
                'props' => ['title' => 'Other services'],
                'blocks' => [
                    ['type' => 'prose', 'props' => ['text' => 'A few outside services are involved, and each has its own policy:']],
                    ['type' => 'list', 'props' => ['items' => [
                        ['text' => '**Discord**, for logging in. See [their privacy policy](https://discord.com/privacy). Profile pictures are shown straight from Discord\'s image server, so Discord can see the IP address of anyone viewing a page with a Discord avatar on it.'],
                        ['text' => '**[Wise Old Man](https://wiseoldman.net)**, for reading OSRS hiscores. We send them the OSRS account name you gave us so they can return your XP. Nothing else about you is sent.'],
                        ['text' => '**Your browser\'s push service** (Google, Apple or Mozilla), but only if you turn notifications on, and only ever carrying a message they cannot read.'],
                        ['text' => '**[RuneLite](https://runelite.net)**, only if you use the plugin. The plugin runs inside RuneLite and sends its reports straight to this site, not through RuneLite.'],
                        ['text' => '**Our hosting provider and email provider**, who run the server this site lives on and deliver the email it sends. They process data only to keep the site running, on our behalf, and do nothing else with it.'],
                    ]]],
                    ['type' => 'prose', 'props' => ['text' => 'One more, only where a host has set it up: an event can be pointed at a **Discord webhook**, and when it is, that event\'s title and whether it has been paused or cancelled are posted into that server. That is a destination the host chooses, not us.']],
                ],
            ],
            ['type' => 'separator', 'props' => []],
            [
                'type' => 'section',
                'props' => ['title' => 'How long things are kept'],
                'blocks' => [
                    ['type' => 'list', 'props' => ['items' => [
                        ['text' => '**Your account and everything tied to it** (names, progress, plugin reports, devices, drafts) for as long as the account exists. Deleting it removes all of that straight away.'],
                        ['text' => '**Sessions**: '.self::sessionLifetime().' of inactivity, or until you log out.'],
                        ['text' => '**Notifications in the bell**: '.UserNotification::RETENTION_DAYS.' days.'],
                        ['text' => '**Visit counts**: until we delete them ourselves. There is no IP address or account in them.'],
                        ['text' => '**Audit log entries**: '.AuditLog::retentionDays().' days.'],
                        ['text' => '**Plugin request counts**: '.PluginRequestStat::RETENTION_DAYS.' days.'],
                        ['text' => '**A device registered for notifications** stays until you remove it. Once its push service tells us it no longer exists, it is deleted within '.PushSubscription::EXPIRED_RETENTION_DAYS.' days.'],
                        ['text' => '**A deleted event** is hidden for '.Event::DELETED_RETENTION_DAYS.' days, so one deleted by mistake can be restored, and then erased for good. Your own progress in it goes when your account does.'],
                    ]]],
                    ['type' => 'prose', 'props' => ['text' => 'The database is also backed up, so a deleted record can survive in a backup until that backup is replaced.']],
                ],
            ],
            ['type' => 'separator', 'props' => []],
            [
                'type' => 'section',
                'props' => ['title' => 'Your data is yours'],
                'blocks' => [
                    ['type' => 'prose', 'props' => ['text' => 'You can change your display name and OSRS username yourself under Settings, choose which notifications you get, and remove any device you registered. You can also **delete your account yourself**, under Settings → Account. Nobody has to approve it and you do not have to ask anyone. It takes your progress with it, and the page tells you what happens to any event you host before you confirm.']],
                    ['type' => 'prose', 'props' => ['text' => 'If you cannot reach that page, because you have lost access to the account or something is broken, mail us and we will do it for you.']],
                    ['type' => 'links', 'props' => ['links' => [
                        ['label' => 'Delete your account', 'to' => '/settings/account', 'icon' => 'i-lucide-trash-2', 'variant' => 'outline'],
                        ['label' => 'Ask us to do it', 'to' => 'mailto:dev@absolit.nl', 'icon' => 'i-lucide-mail', 'variant' => 'ghost'],
                    ]]],
                ],
            ],
            ['type' => 'separator', 'props' => []],
            [
                'type' => 'callout',
                'props' => [
                    'color' => 'neutral',
                    'icon' => 'i-lucide-info',
                    'title' => 'Changes to this policy',
                    'description' => 'If what we store changes, this page changes with it. It is dated at the top so you can tell when it last did.',
                ],
            ],
        ];
    }

    /** @return array<int, array<string, mixed>> */
    public static function terms(): array
    {
        return [
            ['type' => 'prose', 'props' => ['text' => 'Using OSRS Events means accepting what is on this page. It is a free hobby project, and these terms are written to match that rather than to sound like a law firm. Last updated August 2026.']],
            ['type' => 'separator', 'props' => []],
            [
                'type' => 'section',
                'props' => ['title' => 'Your account'],
                'blocks' => [
                    ['type' => 'list', 'props' => ['items' => [
                        ['text' => 'Sign in with Discord or with an email address. Either is fine.'],
                        ['text' => 'One account per person. Extra accounts made to enter an event twice will be removed.'],
                        ['text' => 'Give your real OSRS account name. Events are scored from the hiscores, so a wrong name only means you score nothing.'],
                        ['text' => 'You are responsible for what happens under your account.'],
                    ]]],
                ],
            ],
            ['type' => 'separator', 'props' => []],
            [
                'type' => 'section',
                'props' => ['title' => 'Joining somebody else\'s event'],
                'blocks' => [
                    ['type' => 'prose', 'props' => ['text' => 'An event has a host, and joining one gives that host a say over your participation in it. They can:']],
                    ['type' => 'list', 'props' => ['items' => [
                        ['text' => 'See your display name and your OSRS account name, and your progress in their event.'],
                        ['text' => 'Approve or reject the squares you claim, and remove you from the event.'],
                        ['text' => 'Pause, cancel or delete the event, which deletes everybody\'s progress in it, including yours.'],
                        ['text' => 'Point the event at a Discord server, where its title and status are then posted.'],
                    ]]],
                    ['type' => 'prose', 'props' => ['text' => 'None of that reaches beyond their event. A host is not an administrator: they cannot see your email address, your other events, or anything about your account you did not bring into theirs.']],
                ],
            ],
            ['type' => 'separator', 'props' => []],
            [
                'type' => 'section',
                'props' => ['title' => 'Running one'],
                'blocks' => [
                    ['type' => 'prose', 'props' => ['text' => 'The other side of the same paragraph. If you host an event, the people in it have trusted you with the list above, so run it the way you would want somebody else to run one you had joined, and do not use what you can see there for anything other than running it.']],
                ],
            ],
            ['type' => 'separator', 'props' => []],
            [
                'type' => 'section',
                'props' => ['title' => 'Fair use'],
                'blocks' => [
                    ['type' => 'prose', 'props' => ['text' => 'Behave the way you would want everyone else to. Specifically, do not:']],
                    ['type' => 'list', 'props' => ['items' => [
                        ['text' => 'Harass, abuse or impersonate other players.'],
                        ['text' => 'Scrape the site or hammer it with automated requests.'],
                        ['text' => 'Exploit bugs instead of reporting them. Reporting one is genuinely appreciated.'],
                        ['text' => 'Falsify event progress or claim tiles you did not complete.'],
                    ]]],
                ],
            ],
            ['type' => 'separator', 'props' => []],
            [
                'type' => 'section',
                'props' => ['title' => 'No guarantees'],
                'blocks' => [
                    ['type' => 'prose', 'props' => ['text' => 'This is provided as-is. It may go down, lose data, or change without warning, and it depends on outside services (Discord for login, the OSRS hiscores through Wise Old Man for scoring) that can be unavailable on their own schedule. Accounts that break these terms can be removed.']],
                ],
            ],
            ['type' => 'separator', 'props' => []],
            [
                'type' => 'callout',
                'props' => [
                    'color' => 'warning',
                    'icon' => 'i-lucide-alert-triangle',
                    'title' => 'Not affiliated with Jagex',
                    // Exact wording required by Jagex's Fan Content Policy §8.1,
                    // not a paraphrase — the policy specifies this sentence
                    // verbatim as the required attribution, not just "say
                    // something like this". Kept in step with the same
                    // sentence in the site-wide footer (common.not_affiliated).
                    'description' => "Created using intellectual property belonging to Jagex Limited under the terms of Jagex's Fan Content Policy. This content is not endorsed by or affiliated with Jagex.",
                ],
            ],
        ];
    }

    /**
     * @return array<int, array<string, mixed>> the blocks for one legal slug
     */
    public static function blocksFor(string $slug): array
    {
        return match ($slug) {
            'privacy' => self::privacy(),
            'terms' => self::terms(),
        };
    }
}
