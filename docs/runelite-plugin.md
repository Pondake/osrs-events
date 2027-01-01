# 🎣 RuneLite plugin — feasibility notes

> Field notes from building and shipping a working RuneLite → external-service
> integration on **2026-08-19**. Everything marked **[proven]** was observed
> running against a live account, not inferred from documentation.
>
> Context: [ROADMAP.md](./ROADMAP.md) Phase 4 already specifies
> `POST /webhook/runelite`, a per-user token, and auto-completing a tile from a
> matching event. [PROGRESS.md](./PROGRESS.md) already has
> `CompletionSource: MANUAL | RUNELITE`. **The plan was right — this document is
> the evidence that it is buildable, plus the detail needed to build it.**

---

## Why this matters commercially

ROADMAP Phase 5's search note says it plainly: the bingo niche is crowded and
several competitors already ship **automated drop tracking**. Manual screenshot
verification is the single biggest reason a clan picks a competitor. A plugin
that closes a tile the instant the drop happens is the differentiator, not
polish.

The good news is that the hard part is not hard.

---

## What was proven

A RuneLite plugin can push structured, near-real-time game data to an external
HTTP service, with per-user auth, and have it land in under a second.

| Step | Result |
|---|---|
| Plugin reads live game state | **[proven]** via `client.getSkillExperience(skill)` and similar |
| Sends JSON over HTTP with a token | **[proven]** |
| Server accepts and applies it | **[proven]** |
| Latency, event → server | **[proven]** sub-second, repeatedly |
| Only changed values transmitted | **[proven]** idle skills generate zero traffic |

Concretely, gaining fishing XP produced this within about a second of the catch:

```json
{"entities":[{"xp":13041253,"entity_id":"...skill_fishing"}]}
```

Repeated catches tracked cleanly at +80 each. Nothing was polled — the client
pushed on change.

---

## Architecture that works

The integration studied uses a shape that maps almost exactly onto Phase 4:

```
RuneLite client
  └─ plugin subscribes to game events (GameTick, StatChanged, …)
       └─ change detection per field
            └─ coalesce by target id (last write wins in a tick window)
                 └─ optional global tick throttle
                      └─ HTTP POST + long-lived token ──▶ external service
```

Four details worth copying wholesale:

1. **Change detection per field.** Keep `previous*` maps and emit only what
   actually moved. This is what stops a plugin melting a webhook endpoint.
2. **Coalesce by id before sending.** Keep a `Map<targetId, payload>` and
   overwrite — a burst of changes to the same thing becomes one request.
3. **A user-configurable tick throttle.** Lets a player trade latency for
   traffic without a code change.
4. **Config toggles per data type, defaulting to off.** Users opt in to what
   gets sent. It is also a privacy stance you can point at.

For osrs-events the external service is a Laravel route, and the token is the
per-user token Phase 4 already calls for.

---

## Event surface

### Proven available in the integration studied

| Event | Payload | Use for a board |
|---|---|---|
| collection log entry | `item_name` | first-time rare drops — ideal bingo tiles |
| combat task | `task_name`, `tier` | combat achievement tiles |
| achievement diary | `task_name`, `tier` | diary tiles |
| varbit change | `varbit_id`, `old`, `new` | **any** watchable game state |
| idle | — | session boundaries |
| per-skill XP | `xp` per skill, on change | progression tiles, XP races |
| live stats | health, prayer, run energy, spec | not board-relevant, but proves latency |

**The varbit hook is the sleeper.** It turns "watch an arbitrary game variable"
into configuration rather than code — minigame scores, quest stages, diary
progress. It needs the varbit id, which is game knowledge rather than something
derivable from the codebase.

### Available from RuneLite's own API for a purpose-built plugin — not yet tested

A plugin you write is not limited to the above. RuneLite exposes
`LootReceived` / `NpcLootReceived` (the loot tracker's source),
`ItemContainerChanged`, `ChatMessage`, `StatChanged` and more. These are the
right primitives for **quantity** tiles.

> ⚠ **Collection-log events only fire on a _new_ log entry** — the first time an
> item is received. A tile reading "5× Zulrah scale" will **not** work from
> collection-log events; that needs loot events. Do not design tiles around the
> collection log without checking this first.

---

## Development workflow — proven

No special access is required. The plugin template is a normal Gradle project.

```bash
git clone <plugin-repo>
cd <plugin>
./gradlew build          # compiles and runs tests
./gradlew run            # launches a real RuneLite client in developer mode
```

`./gradlew run` is the intended dev loop — it starts an actual client with your
plugin loaded, using your existing `~/.runelite` profile, so settings and other
plugins carry over. The first run pulls the RuneLite client into the Gradle
cache: a few hundred MB, a few minutes, once.

Do **not** try to side-load a JAR. The template's `shadowJar` task bundles the
entire client to support `run`, and is not a distributable plugin artifact.

### Logging into a Jagex Account from a dev client — proven

This is the one genuine snag, and it has an official answer. A Gradle-launched
client never receives the session tokens the Jagex Launcher passes to the client
it spawns, so login fails by default.

Per [the RuneLite wiki](https://github.com/runelite/runelite/wiki/Using-Jagex-Accounts):

1. Launcher version 2.6.3 or newer
2. Start menu → **RuneLite (configure)**
3. Add `--insecure-write-credentials` to **Client arguments**, save
4. Launch once through the Jagex Launcher — this writes
   `~/.runelite/credentials.properties`
5. `./gradlew run` now picks those credentials up automatically

> 🔒 **Treat `credentials.properties` as a password.** It permits login
> *bypassing your password*. Delete it and remove the launcher argument when a
> dev session ends. "End sessions" on runescape.com invalidates it if it ever
> leaks. Never commit it and never let it near a repo.

Practical notes: one session per account, so log out of your normal client
first. Using a spare account for development sidesteps that entirely.

---

## Mapping to tiles

The pieces line up with the existing schema with almost no new concepts:

| Board need | Source | Notes |
|---|---|---|
| Rare drop tile | collection log event | first-time only — see warning above |
| Quantity tile ("5× X") | loot events | needs a purpose-built plugin |
| Skill level / XP tile | live per-skill XP | **[proven]** sub-second |
| Combat achievement tile | combat task event | carries tier |
| Diary tile | achievement diary event | carries tier |
| Minigame score tile | varbit watch | needs the varbit id |
| Boss KC tile | hiscores, or a kill-counter varbit | ⚠ see below |

> ⚠ **Hiscores are useless for live tracking.** Measured: a skill's hiscore XP
> changed **4 times in 2 days** and lagged by more than 24 hours while the
> player was actively training. Anything that must feel live has to come from
> the client, not the hiscores API. Use hiscores only to seed a player's
> starting state.

### Server side

Phase 4's design already matches. Two things worth deciding early:

- **Idempotency.** The client can retry, and a tile must not complete twice. A
  client-generated event id, unique per `(user, event)`, is the simplest guard.
- **Trust boundary.** Anything the plugin sends is user-controlled and trivially
  forgeable — it is a local HTTP client holding a token. For casual clan events
  that is fine. For anything competitive, treat plugin completions as *claims*
  and keep the manual/screenshot path for disputes. `CompletionSource` already
  models this distinction; consider surfacing it in the UI so a board owner can
  see which tiles were auto-claimed.

---

## Distribution

**You do not need to be "a RuneLite developer" to publish.** The Plugin Hub is
open: submit a PR to `runelite/plugin-hub` containing a manifest that points at
your plugin repo and a commit hash. Review is a maintainer reading the code for
obvious abuse. The plugin studied here is a hobbyist project published exactly
that way.

A realistic path:

1. Build against a dev client in a private repo
2. Point it at a staging osrs-events instance
3. Submit to the Plugin Hub once stable
4. Users install from inside RuneLite and paste their board token

---

## Gotchas collected the hard way

- **A field that exists but never changes usually means "not enabled", not "not
  supported".** A stat sat frozen for 24 hours purely because its toggle was off
  in the plugin config. Check configuration before concluding a limitation.
- **Strict server-side validation silently drops unknown fields.** A receiving
  endpoint rejected an added field with a 400 *before* reaching the handler — the
  sending side looked correct and did nothing at all. If you add a field to the
  payload, add it to the request validation in the same commit.
- **Re-adding an integration can rename every identifier it owns.** 148
  identifiers changed prefix in a single step, silently breaking every reference,
  with no error anywhere. Key server records by a stable id you control, never by
  a client-supplied display name.
- **Config changes apply immediately** in RuneLite — no client restart. If a
  toggle appears to have no effect, it did not save.
- **Third-party plugins throw NPEs on startup constantly** (null widgets before
  login). When reading client logs, filter to your own package or you will spend
  the evening chasing other people's exceptions.

---

## Effort estimate

The integration studied implements per-skill XP push in roughly **40 lines** of
Java, following patterns already in that codebase. A purpose-built osrs-events
plugin is a larger job — loot events, a config panel, token handling, retry — but
it is a **days** project, not a months one. The client-side APIs are the easy
part; the real design work is tile matching and the trust model.

---

## Server API — built 2026-09-17

Three routes under `/api/plugin/v1`, all `Authorization: Bearer ose_…` (the
code from /settings/runelite), 60 requests a minute per code.

Every request also carries `X-Plugin-Version` (added 2026-09-24): the
plugin's version, as in `runelite-plugin.properties`. The server keeps the
latest per code (`plugin_tokens.last_plugin_version`) and the one that sent
each report (`plugin_completions.plugin_version`). A missing or malformed
header is stored as null, never refused. While
`runelite_plugin_mode` is `off` all three answer **404**, token or not.

Every answer is counted per hour in `plugin_request_stats` (account, route,
status, version, response time), shown at `/admin/plugin` and pruned after 30
days. What never reaches the app (no answer, 502/503/504 from in front of
it) the plugin counts itself and sends on its next request as
`X-Plugin-Failures: completions:504:2,events:-1:1` (`-1` is no answer). The
server only accepts it from a known code, and only those four statuses, so a
500 the app already counted is never counted twice.

### `GET /events`

The player's running events (not paused, closed, ended or upcoming), joined or
played by a team they are on, and what each can complete right now:

- **Bingo:** every square with no claim yet from this competitor, not a
  wildcard, whose task links a wiki page. A report matches the name of that
  page or the title of the task.
- **Snakes & Ladders:** only the tile the player (or their team) stands on,
  if its task links a wiki page and it is not already claimed.

```json
{
  "mode": "testing",
  "rsn": "Iron Sample",
  "proven": false,
  "characters": [{ "rsn": "Iron Sample", "main": true, "proven": false },
                 { "rsn": "Main Sample", "main": false, "proven": true }],
  "max_characters": 5,
  "events": [{ "id": "…", "title": "…", "type": "BINGO", "url": "…",
    "targets": [{ "kind": "bingo_square", "id": "…", "position": 4,
      "label": "Whip", "name": "Abyssal whip", "match": "abyssal whip",
      "min_quantity": 1, "required_count": 1 }] }],
  "watch": ["abyssal whip"]
}
```

`races` (added 2026-09-24) is every running race the player has entered —
not paused, not ended, not upcoming — as its leaderboard stands:

```json
"races": [{ "id": "…", "title": "Boss of the Month", "type": "DROP_RACE",
  "url": "…", "metric": "Zulrah", "unit": "kills",
  "rank": 3, "entrants": 12, "gained": 42, "live": 5, "leader": 80,
  "ends_at": "2026-10-01T23:59:59+00:00" }]
```

`rank`, `gained` and `live` are the account's line: its best character, the
same one the race page shows (see "Alts"). `rank` is null while nothing has
been measured for it. `entrants` counts ranked lines only; `leader` is the
gained of rank 1, null when nobody is ranked. `unit` is `kills` for a drop
race and `xp` for a skill race. A missing key means a server that predates it.

Every entry in `events` carries `finish` (added 2026-09-24): null until the
account — or its team, on a team event — has finished the card or reached the
last tile, then:

```json
"finish": { "place": 1, "provisional": false, "team": null }
```

`place` is its position on the podium. `provisional` is true while an earlier
submission is still waiting for a host and could take the place; say "you're
in" rather than a number then. `team` is the team's name, null on a solo event.

Every entry in `events` also carries `roll` (added 2026-12-19): null until the
account — or its team — is done on the tile it stands on, on a snakes & ladders
board, then:

```json
"roll": { "turn": 4, "team": false, "allowed": true }
```

`allowed` is whether the dice button would work right now; false means only the
daily limit is in the way, which resets at 00:00 UTC. It is the same rule the
button uses (`PlayerBoardService::rollRefusal()`). `roll` is also null after a
finish and on the last tile. `turn` goes up with every move, so the plugin can
say each state once per turn.

`standing` and `tile` (added 2026-12-19) are what the side panel shows for an
event in `events`:

```json
"standing": { "at": 12, "of": 49, "pending": 0, "rank": 1, "entrants": 3 },
"tile": { "label": "Chicken", "state": "open", "progress": 1, "required": 2, "automatic": true }
```

`at` of `of` is approved squares on a bingo card and the tile number on a
board. `rank` is the place on the event page's leaderboard, the team's on a
team event, and null before there is anything to rank. `pending` counts claims
waiting for a host. `tile` is null for bingo; its `state` is `open`, `pending`,
`rejected` or `done`, `automatic` is whether the plugin can complete it, and a
tile without a task has a null `label` and is `done`. Both are null for a player
without a team on a team event.

`other_events` (added 2026-09-24) lists the events the player is in that are
not running: `upcoming`, `paused`, or `ended` in the last 7 days. It is a key of
its own so a plugin that counts `events` as running ones stays right. Nothing
here is a target and nothing here goes into `watch` — a paused event claims
nothing.

```json
"other_events": [{ "id": "…", "title": "Clan bingo", "type": "BINGO", "url": "…",
  "status": "paused", "starts_at": "2026-09-01T00:00:00+00:00",
  "ends_at": "2026-09-30T23:59:59+00:00",
  "finish": null, "rank": null, "entrants": null }]
```

`finish` is set for bingo and snakes & ladders, as above. `rank` and
`entrants` are set for races, as in `races`; for an ended race they are the
final standing.

`watch` is every `match` in one list: the plugin reports a drop or kill only
when its normalised name is in it.

**A drop race's boss is in `watch` too**, without being a target. It claims
nothing — a race has no square to close — but a reported kill of it raises the
player's standing; see "Drop races count live" below. This is why `watch` is
deliberately a flat list of names and not a structure: the shipped plugin
(0.0.1) reports a kill of any name in it, so the server can put a new kind of
name in there without the plugin changing at all.

`characters` is every OSRS character on the account, main first — see
"Alts" below. `rsn` and `proven` describe the main only, and stay for plugins
that predate alts.

`proven` says whether a client has ever reported this account logged in as
`rsn` — see `POST /identity`. False is not an error; it means every claim this
account makes goes to a host, screenshots included.

### `POST /identity`

```json
{ "rsn": "Iron Sample", "add_alt": true }
```

The character the client is signed in as. Send it once per connection, after
the local player is known. `add_alt` is the plugin's "add new characters as
alts" box; absent means true.

```json
{ "rsn": "Iron Sample", "matched": true, "added": false, "reason": null,
  "proven": true, "characters": [{ "rsn": "Iron Sample", "main": true, "proven": true }] }
```

`matched` is whether the reported character is on the account after this
call. One of the account's characters is proved (its own `osrs_proven_at`).
An unknown one is added as a proved alt (`added: true`) unless `reason` says
why not: `disabled` (the plugin sent `add_alt: false`), `limit` (the account
holds `max_characters` already) or `taken` (another account proved that name).
A mismatch never clears an older proof: somebody logging into their second
character has not stopped owning the first. `rsn` and `proven` in the answer
are the main's.
Renaming the account on the site clears the proof — re-saving the same name
(the recheck button, the canonical-casing rewrite) does not.

**What this proves, exactly.** Somebody playing that character ran a client
holding this account's code. That rules out two accounts claiming one name by
accident, and it rules out typing a name you do not play. It does **not** rule
out forgery: this endpoint is an HTTP call, and a person with their own code
can post any name they like. It is the strongest thing worth asking a game
client for, not identity.

**What it is not.** `osrs_verified_at` is a different column answering a
different question — Wise Old Man has heard of the name. Any real name passes
that, including somebody else's.

### Alts

An account holds up to `max_characters` OSRS characters (an admin setting,
default 5, main included). The main is the first; the rest are alts. An alt
plays exactly like the main: a report from any of the account's characters
counts, for bingo and snakes & ladders squares and for drop-race kills. Two
limits:

- A host can switch alts off per event. The server then ignores a report from
  an alt for that event — it still answers 201, with nothing claimed there.
- A race ranks an account on its best character, never the sum. Each
  character has its own standing; kills count toward the reporter's.

A claim records which character made it (`rsn`), visible to the host and the
player, not to other players.

### `POST /completions`

```json
{ "client_event_id": "uuid", "kind": "item|npc_kill|player_kill", "name": "Prayer potion(4)",
  "quantity": 1, "rsn": "Iron Sample", "occurred_at": "2026-09-17T12:00:00Z",
  "context": {
    "source": "npc_kill|loot|collection_log|kill_count|pet|player_kill",
    "npc_id": 415,
    "npc_name": "Abyssal demon",
    "npc_level": 124,
    "kill_count": 217,
    "region_id": 12441,
    "items": [{ "id": 4151, "name": "Abyssal whip", "quantity": 1 }]
  } }
```

- `201` with `{client_event_id, duplicate: false, claims: [...], progress:
  [...], finishes: [...]}`. `finishes` (added 2026-09-24) lists only the
  finishes this report caused, as
  `{event_id, event_title, place, provisional, team}` — `[]` otherwise.
  `claims` can be empty: nothing open matched. That is still
  recorded. `progress` is the counted targets this report moved **without**
  claiming: each entry is the target as `claims` describes it, plus `done`,
  the competitor's new total, against the target's own `required_count`. It
  is what lets the plugin say `Kurask 2 / 5` in game instead of staying
  silent until the fifth kill. Both lists are stored on the report, so a
  retry answers what the first attempt answered.
  A `collection_log` or `pet` report of an item the same character already
  had counted toward that target, by another source, within 10 minutes, is
  the same item and adds nothing: the log line only fires for a first copy,
  and the pet line has no kill count to collide on.
- `200` with `duplicate: true` and the original `claims` when
  `(account, client_event_id)` was seen before. Retrying is always safe.
- `422` when `rsn` is none of the account's OSRS characters (space, `_` and `-`
  compare equal, case ignored), the payload is invalid, or `context` (or an
  item in it) carries a key outside the ones listed above — added 2026-09-17
  so a client-side typo in a new field is a loud 422, not a silently dropped
  value. If you add a field to `context`, add it to the validation in
  `RunelitePluginController` in the same commit.
- `401` for an unknown code.

A claim is created the way the manual routes create one, with
`completed_via = RUNELITE`, no proof URL, and the status from
`initialClaimStatus('RUNELITE')`: approved only when the host does not review
claims or trusts RuneLite completions. Finishes and notifications run as
usual. `completed_at` is the server clock; `occurred_at` is logged, checked for
plausibility (below) and used to ignore reports from before the event started.
`quantity` is measured against the target's `min_quantity`, and a target
with a `required_count` above 1 is claimed only on the last of the reports it
asks for — see below.

`context` is optional and every field in it is optional — send whatever the
event actually had. It exists so a host reviewing a claim with no screenshot
sees more than "the plugin said so": what was killed and its level, the kill
count, everything else that dropped in the same kill, whether it came from
the collection log, and when. It is stored as-is on the `plugin_completions`
row and surfaced on the claim it created (`bingo_completions` /
`completed_tiles` now carry a `plugin_completion_id`). Deliberately nothing
sensitive goes in it: no chat log, no other players' names, and `region_id`
only — never exact coordinates.

### Drop races count live

A `DROP_RACE` ranks boss killcounts over the event window, measured by Wise Old
Man. Their number lags by hours, which is fine for a month-long race and
useless on the evening it is decided. So a reported kill of the race's boss is
counted too (`RaceKillService`), and the standing keeps **the higher of the
two** numbers.

- **Wise Old Man stays the source.** A player without the plugin is measured
  exactly as before. The live count can only ever be at or below the truth — a
  kill made with the plugin off is simply not in it — so taking the higher of
  the two is what makes the two sources safe to mix. Their API catching up wins
  on its own.
- **Which boss.** `App\Support\BossKillNames` maps a Wise Old Man metric to the
  name the game prints in its killcount chat message, because that is the name
  the plugin reports a kill under. A metric missing from that map has no live
  count and is measured by hiscores alone, which is the honest default for a
  boss whose message nobody has verified.
- **Counted by distinct `context.kill_count`**, the same rule as a counted
  square — a resent report adds nothing.
- **A doubted report counts for nothing.** A claim has a host who can approve
  it; a leaderboard has nobody, so there is no queue to send it to.
- **Nothing is claimed.** `claims` stays empty for a race, so the plugin's
  answer does not change shape.

### Plausibility — doubt means review, never refusal

Every report is checked against what the same account reported before
(`PluginPlausibilityService`). A report that fails is still accepted with a
`201`, stored with its reason codes (`plugin_completions.doubts`), and any claim
it makes starts `PENDING` instead of `APPROVED`, with the reasons shown to the
host in the review dialog. A false positive costs a player one review; a
refusal would cost them the drop. Nothing here proves a report is true — it is
all client-supplied — it only makes a made-up one stand out.

| Code | When |
|---|---|
| `occurred_in_future` | `occurred_at` is more than 2 minutes ahead of the server clock |
| `occurred_too_old` | `occurred_at` is more than 6 hours in the past. The client holds unsent reports only in memory, so an honest one is late by the length of a server outage, not longer |
| `kill_count_dropped` | `context.kill_count` is lower than an earlier report for the same boss by the same character, or higher than a later one (judged by `occurred_at`, so a backlog delivered out of order is fine) |
| `kill_count_jumped` | it rose by more than one kill per 5 seconds since the previous report for that boss, plus one |

- Bosses are told apart by `context.npc_name`, or `npc_id` when there is no
  name. The first report for a boss has nothing to contradict and is never
  doubted on kill count.
- The doubt only takes back the RuneLite trust shortcut
  (`initialClaimStatus($via, $user, $doubtful)`): a board that does not review
  at all has no queue to send the claim to, and a board that does not trust
  RuneLite already queues everything.
- Nothing about the request shape changed. The response is the same, and a
  doubted claim simply says `PENDING` in `claims[].status`.

### How a square is counted

Two numbers, two different questions, sent on every target and both applied
before a claim is made. They are independent and they stack: *"three drops of
at least twenty each"* is `required_count` 3 and `min_quantity` 20.

| Field | Default | Asks |
|---|---|---|
| `min_quantity` | 1 (any amount) | how big a single report has to be |
| `required_count` | 1 (the first one claims it) | how many qualifying reports it takes |

#### Gathered items are not targets

For a wiki item the host picks how it may be obtained (`obtain`): `any` (the
default), `drop` or `gather`. The plugin sees kills, drops and rewards, never
what a player catches, mines or makes, so a `gather` tile is left out of the
targets and its `automatic` is false. `any` and `drop` are the same to the
plugin; they differ in what a host accepts on a claim by hand.

#### Stack size — `min_quantity`

A square or tile can say **"this only counts from N"** (`min_quantity`, 1 by
default — any amount). A report whose `quantity` is below the target's
`min_quantity` claims nothing, and that is not an error: the plugin reports
every drop, most of which are not the one.

It is **one report of at least N, never N reports adding up.** Tempoross drops
a Soaked page in stacks of varying size, and a clan that agreed only the 25
stack counted did not agree that twenty-five single pages count. There is no
accumulating variant.

The bar is sent on every target so the plugin can say what a square is still
waiting for, and it applies to a MANUAL claim too — the claim and review
dialogs print it, so a host judging a screenshot judges by the same number.

#### Repetitions — `required_count`

A square or tile can also say **"do this N times"** (`required_count`, 1 by
default — the first qualifying report claims it). Kill Zalcano five times, get
three clue scrolls. This is the mode a Tempoross square set to 3 was always
meant to be, and the one `min_quantity` cannot express.

Only reports that clear `min_quantity` count toward it, and nothing is claimed
until the last one — the claim, the notification and the finish all land on it.
Every report before that answers a `progress` entry instead of a claim, so the
plugin can announce each step.

**Counting is by distinct kill count per character, not by report.** Three Zalcano kills
arrive as three reports carrying `context.kill_count` 204, 205 and 206, and
that is what says they were three different kills: a report the plugin
replays or duplicates carries a kill count already counted and adds nothing.
Two teammates, or a main and an alt, on the same kill count are two kills.
A report with no kill count — a plain item drop has none — falls back to its
own report id, so each such report is its own event. Send `kill_count` in
`context` wherever the client has one; without it a repeated kill on the same
NPC cannot be told apart from a resend.

A report that happened before the event's start date counts for nothing, so a
client that was offline can send its backlog safely.

A report that counted for nothing — a kill already counted under a fresh
`client_event_id` — answers neither a claim nor a progress entry. Only a
report that moved the number is news.

Progress is per **competitor**: a team bingo counts the team's kills together,
a Snakes & Ladders tile counts the player board's. It is shown as `2 / 5` on
the square or tile and in the claim dialog, so a square three-fifths of the
way there says so instead of sitting silent until the fifth report.

### Name matching

Only the task **title** of a wiki-linked task counts (the square's override
label does not). Both sides go through `App\Support\RuneliteName::normalize`,
and the plugin must apply the same steps:

1. strip `<…>` tags
2. `_` and non-breaking space become a space
3. apostrophes (`'`, `’`, `‘`, `` ` ``) are removed
4. collapse whitespace, trim
5. drop a trailing **numeric** suffix: `Prayer potion(4)`, `Games necklace (8)`
6. lowercase

Non-numeric suffixes stay: `Clue scroll (medium)` and `Berserker ring (i)`
are different items. The exception is an item that only drops in another
state, under a name the wiki redirects to the item's own page: `Bracelet of
ethereum (uncharged)`, `Craw's bow (u)`, `Torva platebody (damaged)`. Those are
listed in `RuneliteName::DROPS_AS`, taken from the wiki's drop tables. The
server adds them to `watch`, so the plugin itself needs no change. A suffix
that is its own page stays its own item: `Yew longbow (u)` is unstrung, not an
uncharged `Yew longbow`.

`kind` is not used for matching yet; a trigger column only gets added if the
test set shows name alone is not enough.

### The test set testers play

`App\Support\PluginTestSet` is the fixed, free-to-play set every tester plays
the same way: an unlisted, open bingo card (`PluginTestSetSeeder`) and, per
scenario, the reports the plugin must send — kind, name, context source,
context fields, quantity, how many, and whether the server must claim or
count.

While the mode is `testing`, `/admin/plugin-tests` shows **every account that
has a plugin code or a report**, on any event, with its full report log, and
judges each against the test set. A scenario passes on any event: testers are
free to make and play their own. The tester sees the same checklist and log on
/settings/runelite (`PluginTestReport` serves both). Outside `testing` the
admin page shows nothing. A tester can start over while testing; that sets
their checklist's start and clears only their own squares and counts on the
test card — the log is kept.

A name sits in one scenario only: the plugin stops reporting a name once its
square is claimed, so two scenarios sharing one would starve each other.

The owner's larger card for edge cases is `RunelitePluginTestSeeder` (an
unlisted bingo card, members content).
