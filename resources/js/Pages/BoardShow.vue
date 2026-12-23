<template>
    <event-seo-head :event="liveBoard" />

    <u-main>
        <u-page>
            <u-container class="py-12">
                <u-breadcrumb :items="breadcrumbs" class="mb-4" />

                <deleted-event-notice v-if="liveBoard.deleted_at" :event="liveBoard" class="mb-6" />

                <!-- u-page-header dropped entirely, not just its title slot:
                     it styles everything inside #title as a title, so the
                     description came out in the same uppercase display face
                     as the heading. A plain flex row instead, matching the
                     bingo and race pages so all three announce themselves the
                     same way. -->
                <event-page-header>
                    <event-type-heading
                        :event="liveBoard"
                        :streaming="streaming"
                        :stale="stale"
                        :share-visits="shareVisits"
                    >
                            <template #meta>
                                <span class="inline-flex items-center gap-1.5" :title="$t('admin.board_size_desc')">
                                    <u-icon name="i-lucide-grid-3x3" class="size-4 shrink-0" />
                                    {{ sizeLabel }}
                                </span>
                                <span
                                    class="inline-flex items-center gap-1.5"
                                    :title="liveBoard.mode === 'TEAM' ? $t('admin.board_mode_team_hint') : $t('admin.board_mode_solo_hint')"
                                >
                                    <u-icon :name="liveBoard.mode === 'TEAM' ? 'i-lucide-users' : 'i-lucide-user'" class="size-4 shrink-0" />
                                    {{ liveBoard.mode === 'TEAM' ? $t('admin.board_mode_team') : $t('admin.board_mode_solo') }}
                                </span>
                            </template>
                    </event-type-heading>

                    <template #actions>
                            <u-button
                                :href="`/events/${liveBoard.id}/participants`"
                                color="neutral"
                                variant="outline"
                                size="sm"
                                icon="i-lucide-users-round"
                                :label="$t('participants.open')"
                            />
                            <u-button
                                v-if="canEdit || adminEditUrl"
                                :href="`/events/${liveBoard.id}/progress`"
                                color="neutral"
                                variant="outline"
                                size="sm"
                                icon="i-lucide-chart-no-axes-gantt"
                                :label="$t(liveBoard.mode === 'TEAM' ? 'progress.heading_team' : 'progress.heading_solo')"
                            />

                            <!-- Phone and tablet only: from lg the sidebar's
                                 join card sits beside this header, and two
                                 identical buttons in one view compete. Below
                                 lg that card falls under the whole board. -->
                            <div v-if="!joined && !needsInvite && !isPaused && !isEnded && !isDeleted" class="contents lg:hidden">
                                <join-event-button
                                    :event-id="liveBoard.id"
                                    :needs-team="needsTeam"
                                    :teams="teamOptions" :entry="teamEntry"
                                    :quiet="canEdit"
                                    size="sm"
                                />
                            </div>
                            <u-button
                                v-if="canReplay && !replay.active.value && !hasSettledWinner(liveFinishes)"
                                color="neutral"
                                variant="outline"
                                size="sm"
                                icon="i-lucide-history"
                                :label="$t('events.replay_open')"
                                @click="startReplay"
                            />
                            <u-button
                                v-if="isEnded && !hasSettledWinner(liveFinishes)"
                                color="neutral"
                                variant="outline"
                                size="sm"
                                icon="i-lucide-scroll-text"
                                :label="$t('events.summary_title')"
                                :loading="summaryLoading"
                                @click="showSummary"
                            />
                            <share-event-button v-if="!isDeleted" :event="liveBoard" :visits="shareVisits" class="hidden lg:inline-flex" />
                            <event-manage-menu v-if="canEdit" :items="manageItems" @select="onManage" />
                            <event-more-menu v-if="moreItems.length" :items="moreItems" @select="onMore" />
                    </template>
                </event-page-header>

                <!-- Full page width, not the heading's half: these are
                     page-wide news and used to stop where the action bar
                     began. -->
                <event-notices
                    :event="liveBoard"
                    :finishes="liveFinishes"
                    :can-edit="canEdit"
                    :viewing-as-admin="viewingAsAdmin"
                    :admin-edit-url="adminEditUrl"
                    :webhook-failed-at="webhookFailedAt"
                    :replayable="canReplay"
                    :summarised="isEnded"
                    :summary-loading="summaryLoading"
                    :load-summary="loadSummary"
                    @replay="watchReplay"
                    @summary="showSummary"
                    class="mb-6"
                />

                <client-only>
                    <event-summary-modal v-if="summary" v-model:open="summaryOpen" :summary="summary" :color-of="replayColor" />
                </client-only>

                <client-only>
                    <event-launchpad v-if="launchpad" :event="liveBoard" :launchpad="launchpad" class="mb-6" @settings="openSettingsTab" />
                </client-only>

                <div v-if="reviewQueue.length" class="hidden sm:block mb-6">
                    <review-queue-bar :claims="reviewQueue" @open="showReviewModal = true" />
                </div>

                <!-- The way in, for a listed invite-only event. Since
                     2026-08-31 such an event opens for everyone, so it no
                     longer renders Boards/AccessGate — and the code field
                     lived there. Directly under the header, because it is the
                     first thing a reader without access needs. -->
                <invite-code-card v-if="needsInvite && !isEnded" :event-id="liveBoard.id" class="mb-6" />

                <!-- Being teamless used to REPLACE the board with this,
                     which meant somebody arriving at a public team event —
                     possibly to decide whether to join it — was shown a
                     roster problem instead of the event. The board is public
                     reading; the team is only needed to play, so it is said
                     once you have joined, next to what it is about. The
                     prompt for anyone who has not joined yet lives on the
                     join button, where the decision is. -->
                <u-alert
                    v-if="joined && needsTeam"
                    color="warning"
                    variant="subtle"
                    icon="i-lucide-users"
                    :title="$t(teamEntry.hostAssigns ? 'events.team_waiting_title' : 'board.no_team_title')"
                    :description="noTeamText"
                    :actions="teamEntry.hostAssigns ? undefined : [{ label: $t('events.choose_team'), color: 'neutral', variant: 'outline', onClick: () => (showTeamEntry = true) }]"
                    class="mt-8"
                />

                <div class="mt-8 flex flex-col lg:flex-row gap-8 items-start">
                    <!-- `isolate` seals the pill's z-index into this box. Without
                         it that z-10 sits in the root stacking context and climbs
                         over a teleported modal. -->
                    <div ref="replayStage" class="flex-1 w-full min-w-0 isolate scroll-mt-20">
                        <client-only>
                            <event-replay-bar
                                v-if="replay.active.value"
                                :index="replay.index.value"
                                :total="replay.total.value"
                                :playing="replay.playing.value"
                                :speed="replay.speed.value"
                                :at="replay.current.value?.at ?? null"
                                class="mb-3"
                                @toggle="replay.toggle"
                                @seek="replay.seek"
                                @speed="replay.setSpeed"
                                :people="replayPeople"
                                :only="replay.only.value"
                                @close="closeReplay"
                                @follow="replay.toggleOnly"
                                @follow-all="replay.setOnly([])"
                            />
                        </client-only>
                        <tile-surface
                            :editing="editMode"
                            :label="$t('board.editing_tiles_notice')"
                            :min-width="minWidthClass"
                            @done="editMode = false"
                        >

                            <!-- The overlay is positioned on THIS box, not on the
                                 parchment around it: the border's p-3 used to sit
                                 inside the overlay's inset-0, so a viewBox unit was
                                 a fraction of a box 24px wider than the grid and
                                 every connector landed up to ten pixels off its
                                 tile — worst at the edges, where a snake looked
                                 like it started outside the board. -->
                            <div ref="boardBox" class="relative" :class="[spotlight ? 'board-spotlight' : '', jumps.active ? 'board-placing' : '']">
                            <!-- Percentage coordinates, not pixels: the grid is
                                 fluid-width, so the overlay scales with it without a
                                 ResizeObserver. Geometry lives in
                                 Support/snakesLadders.js.

                                 Two passes with the grid between: the whole drawing
                                 underneath, then the same drawing clipped to each
                                 connector's own two tiles on top. -->
                            <!-- Not on a phone. The net is drawn across the
                                 whole board and every line crosses tiles it
                                 has nothing to do with; at 44px a tile that
                                 is the difference between a readable grid and
                                 a tangle. What a reader needs from it — is
                                 there a jump on this tile, and where does it
                                 go — the ring, the corner arrow and the
                                 dialog all say without drawing over anything.
                                 Hovering is a desktop gesture anyway: a tap
                                 opens the dialog, so highlighting one line on
                                 touch was never on offer. -->
                            <board-connectors v-if="!narrow" :connections="snakeLadderConnections" :active-key="activeConnector" :passed-position="playerBoard?.current_position ?? null" />
                            <!-- Pass-through until the menu has loaded, then
                                 the menu itself — see BoardTileMenu.vue for
                                 why it cannot simply be written here. The
                                 grid below is the trigger; which tile the
                                 menu is about is set by the tile's own
                                 @contextmenu, which runs first. -->
                            <component
                                :is="tileMenuWrapper"
                                :items="tileMenuItems"
                                :disabled="!tileMenuTarget"
                            >
                            <div :class="gridClass" class="grid gap-0.5 sm:gap-1" @contextmenu.capture="tileMenuTarget = null">
                                <!-- Not gated on playerBoard existing — reaching this
                                     page at all already implies BoardAccess (see
                                     BoardController::show()'s access-gate redirect),
                                     and PlayerBoardController lazily creates the
                                     PlayerBoard row on first roll/toggle, same as the
                                     old getOrCreatePlayerBoard(). Gating the click on
                                     playerBoard already existing was a genuine
                                     dead-end bug: a brand-new player could never
                                     start, since nothing before this point ever
                                     creates that row. Caught by testing the actual
                                     cold-start flow through a real browser, not just
                                     curling a pre-seeded player's board. -->
                                <div v-for="tile in orderedTiles" :key="tile.position" class="group relative min-w-0" :data-tile-position="tile.position">
                                <button
                                    type="button"
                                    class="@container block w-full aspect-square rounded-md relative cursor-pointer overflow-hidden"
                                    :class="tileClasses(tile)"
                                    :title="tileHint(tile)"
                                    :aria-label="tileHint(tile)"
                                    @click="handleTileClick(tile)"
                                    @contextmenu="onTileContextMenu($event, tile)"
                                    @pointerenter="$event.pointerType === 'mouse' && highlightConnector(tile)"
                                    @pointerleave="clearConnector"
                                    @focus="$event.target.matches(':focus-visible') && highlightConnector(tile)"
                                    @blur="clearConnector"
                                >
                                    <!-- Everything a tile SHOWS lives in here, so a passed
                                         tile can grey out what it says without its
                                         background going translucent and letting the
                                         connector through at full strength.
                                         No z-index: paint order here stays DOM order, so
                                         nothing can climb above a teleported modal. -->
                                    <span class="board-tile__content">
                                    <!-- The one tile that gets a top label, not just the
                                         --current ring/tint app.css already applies: the
                                         ring reads as "highlighted" on a screenshot but
                                         doesn't say WHICH highlight it is next to the
                                         --past styling on tiles behind it. -->
                                    <transition name="here-label">
                                        <div
                                            v-if="isCurrentTile(tile) && !walker && !editMode && !replay.active.value"
                                            class="board-tile--here-label absolute top-0 inset-x-0 z-10 text-[8px] sm:text-[10px] font-bold uppercase tracking-wide text-center leading-tight py-0.5 truncate px-0.5"
                                        >
                                            {{ $t('board.you_are_here') }}
                                        </div>
                                    </transition>

                                    <div class="absolute inset-0 flex flex-col items-center justify-center px-1 overflow-hidden" :class="hasRequirement(tile) ? 'sm:pt-4 pb-4' : 'sm:pt-4'">
                                        <!-- On a phone a tile stops being a
                                             label and becomes a token. A 9x9
                                             board leaves 44px a side, and two
                                             lines of 12px text in it carry
                                             nothing — "Complete a..." is not
                                             a task. The icon takes the room
                                             instead and the title is one tap
                                             away in the dialog. Same trade
                                             the bingo squares already make.
                                             Only where an icon is there to
                                             carry the meaning: a tile with a
                                             task and no icon keeps its
                                             words. -->
                                        <img
                                            v-if="tile.task?.icon_url && !isJumpTile(tile)"
                                            :src="tile.task.icon_url"
                                            :alt="tileTitle(tile)"
                                            class="object-contain shrink-0 mb-0.5 max-h-[52%] max-w-[64%] sm:max-h-[24%] sm:max-w-[36%]"
                                            loading="lazy"
                                        />
                                        <!-- A jump tile is not an unfilled one.
                                             The plus invites a host to put a
                                             task here and a player to expect
                                             one, and neither is true: landing
                                             on a snake moves you on in the
                                             same roll. Where it goes, instead
                                             — the corner arrow already says
                                             which way. -->
                                        <template v-else-if="endOf(tile)">
                                            <u-icon name="i-lucide-flag" class="size-5 text-primary shrink-0" />
                                            <span class="text-[10px] sm:text-xs font-semibold leading-tight text-highlighted">{{ endName(tile) }}</span>
                                        </template>
                                        <u-icon v-else-if="isTileEmpty(tile) && !isJumpTile(tile)" name="i-lucide-plus" class="size-5 text-muted/50 shrink-0" />

                                        <!-- A task with no icon of its own. Two
                                             clipped words ("Compl a...", "Comm
                                             choi...") say nothing and are the
                                             loudest thing on a 44px tile, so on
                                             a phone they become one glyph: there
                                             is a task here, tap it. Above `sm`
                                             the words fit and stay. -->
                                        <u-icon
                                            v-if="!isJumpTile(tile) && !isTileEmpty(tile) && !tile.task?.icon_url"
                                            name="i-lucide-scroll-text"
                                            class="size-5 text-muted shrink-0 sm:hidden"
                                        />

                                        <p
                                            v-if="!isJumpTile(tile) && !isTileEmpty(tile)"
                                            class="w-full text-xs font-medium text-center leading-tight text-default shrink-0 hidden"
                                            :class="tile.task?.icon_url ? 'sm:line-clamp-2' : 'sm:line-clamp-3'"
                                        >
                                            {{ tileTitle(tile) }}
                                        </p>
                                    </div>

                                    <!-- What the tile asks for, in the same
                                         strip the bingo squares use. Both
                                         numbers used to run on after the
                                         title, which is the line with the
                                         least room on the tile. -->
                                    <requirement-rail
                                        :required-count="tile.required_count"
                                        :min-quantity="tile.min_quantity"
                                        :progress="progressOn(tile)"
                                    />

                                    <span class="absolute top-1 left-1 text-xs font-bold text-muted leading-none">{{ tile.position + 1 }}</span>

                                    <span v-if="tile.type === 'SNAKE'" class="absolute top-1 right-1 text-error">
                                        <u-icon name="i-lucide-move-down" class="size-3" />
                                    </span>
                                    <span v-else-if="tile.type === 'LADDER'" class="absolute top-1 right-1 text-success">
                                        <u-icon name="i-lucide-move-up" class="size-3" />
                                    </span>

                                    <span v-if="isTileCompleted(tile)" class="absolute inset-0 flex items-center justify-center bg-success/20 rounded-md">
                                        <u-icon name="i-lucide-check-circle-2" class="size-5 text-success" />
                                    </span>

                                    <div v-if="playersOnTile(tile.position).length" class="absolute right-0.5 flex flex-wrap-reverse justify-end gap-0.5 max-w-[calc(100%-4px)]" :class="hasRequirement(tile) ? 'bottom-4' : 'bottom-0.5'">
                                        <!-- A marker has to survive the tile it sits
                                             on: its own ground and a ring that
                                             does not borrow the tile's colour. -->
                                        <u-avatar
                                            v-for="p in playersOnTile(tile.position).slice(0, narrow ? 1 : 3)"
                                            :key="p.id"
                                            :src="p.avatarUrl ?? undefined"
                                            :alt="namesArePublic ? p.name : undefined"
                                            :icon="namesArePublic ? undefined : 'i-lucide-user'"
                                            size="xs"
                                            class="ring-2 ring-primary bg-elevated shadow-md"
                                            :class="spotlight && p.id === spotlight.id ? 'board-spotlit-piece' : ''"
                                        />
                                        <!-- An avatar is half a tile on a phone,
                                             so three of them push the icon out.
                                             One face and a count instead; who is
                                             actually standing there is in the
                                             dialog a tap away. -->
                                        <span
                                            v-if="playersOnTile(tile.position).length > (narrow ? 1 : 3)"
                                            class="text-[10px] font-semibold leading-none bg-elevated rounded-full size-5 flex items-center justify-center ring-2 ring-primary shadow-md"
                                        >
                                            +{{ playersOnTile(tile.position).length - (narrow ? 1 : 3) }}
                                        </span>
                                    </div>
                                    </span>
                                </button>
                                <button
                                    v-if="pendingOn(tile.position)"
                                    type="button"
                                    class="absolute -top-1.5 -right-1.5 z-20 min-w-5 h-5 px-1 rounded-full bg-warning text-inverted text-[11px] font-bold tabular-nums flex items-center justify-center shadow-md ring-2 ring-default before:absolute before:-inset-3 before:content-['']"
                                    :aria-label="$tChoice('board.review_square', pendingOn(tile.position), { count: pendingOn(tile.position) })"
                                    :title="$tChoice('board.review_square', pendingOn(tile.position), { count: pendingOn(tile.position) })"
                                    @click="reviewPosition(tile.position)"
                                >{{ pendingOn(tile.position) }}</button>
                                <template v-if="offersQuickFill && !jumps.active && quick.position === null">
                                    <button
                                        v-if="!editMode && (!isTileEmpty(tile) || isJumpTile(tile))"
                                        type="button"
                                        class="quick-fill-handle right-1 size-7 bg-default ring ring-default shadow-sm"
                                        :class="pendingOn(tile.position) ? 'top-5' : 'top-1'"
                                        :aria-label="$t('tile_editor.quick_edit_n', { n: tile.position + 1 })"
                                        :title="$t('board.menu_edit_tile')"
                                        @click="quick.open(tile.position)"
                                    >
                                        <u-icon name="i-lucide-pencil" class="size-3.5" />
                                    </button>
                                    <template v-else-if="isTileEmpty(tile) && !isJumpTile(tile) && canHoldJump(tile.position, tileCount)">
                                        <button
                                            v-for="type in ['SNAKE', 'LADDER']"
                                            :key="type"
                                            type="button"
                                            tabindex="-1"
                                            class="quick-fill-handle quick-fill-piece bottom-0.5 size-[34%] max-h-9 max-w-9 touch-none cursor-grab"
                                            :class="type === 'SNAKE' ? 'left-0.5' : 'right-0.5'"
                                            :aria-label="$t(type === 'SNAKE' ? 'tile_editor.quick_snake_from' : 'tile_editor.quick_ladder_from', { n: tile.position + 1 })"
                                            :title="$t(type === 'SNAKE' ? 'tile_editor.type_snake' : 'tile_editor.type_ladder')"
                                            @pointerdown="jumps.grab(type, tile.position, $event)"
                                            @click="jumps.pick(type, tile.position)"
                                        >
                                            <jump-piece :type="type" class="quick-fill-piece__art size-full" />
                                        </button>
                                    </template>
                                </template>
                                </div>
                            </div>
                            </component>

                            <board-connectors v-if="!narrow" :connections="snakeLadderConnections" :active-key="activeConnector" :passed-position="playerBoard?.current_position ?? null" clip-ends />

                            <board-connectors v-if="jumps.preview" :connections="[jumps.preview]" />
                            <!-- The one a phone does show: that of the tile being looked at. -->
                            <transition :name="openConnector?.from === justPlaced ? 'connector-keep' : 'connector-reveal'">
                                <board-connectors v-if="narrow && !jumps.preview && openConnector" :key="openConnector.key" :connections="[openConnector]" />
                            </transition>

                            <replay-trails v-if="replay.active.value" :trails="replayTrails" :cols="cols" :active-id="replay.current.value?.playerId ?? null" />

                            <board-route v-if="routeMoves.length && !editMode && !replay.active.value" :key="routeRow?.id" :moves="routeMoves" :cols="cols" :compact="narrow" :highlight-seq="routeStepSeq" />

                            <!-- The piece that moves. Bigger than the avatars
                                 stacked on a tile, and drawn after the top
                                 connector pass so it rides ON the snake rather
                                 than under it. -->
                            <div
                                v-for="piece in movingPieces"
                                :key="piece.id"
                                class="board-walker"
                                :style="{ left: `${piece.at.x}%`, top: `${piece.at.y}%`, '--walker-size': piece.at.size }"
                                aria-hidden="true"
                            >
                                <u-avatar
                                    :src="piece.avatarUrl ?? undefined"
                                    :alt="namesArePublic ? piece.name : undefined"
                                    :icon="namesArePublic ? undefined : 'i-lucide-user'"
                                    size="md"
                                    class="ring-2 ring-primary"
                                />
                            </div>
                            </div>
                        </tile-surface>
                    </div>

                    <div class="w-full lg:w-64 shrink-0 flex flex-col gap-4">

                        <!-- Ported from Sidebar.vue: the dice roller only appears once the
                             CURRENT tile is marked complete — rolling isn't always available,
                             it's the reward for finishing what you're standing on. This isn't
                             enforced server-side either (old or new backend) — it's a UI pace,
                             not a hard rule — but the UI gate itself was missing entirely here. -->
                        <!-- Shown whether or not you may roll yet, and saying
                             which. Hiding the card until the current tile was
                             ticked off made the board look like it was
                             missing its main control — reported as "where is
                             the dice, snakes and ladders does not work at
                             all", which is the correct reading of a page with
                             no way to play on it. The gate is a pace, not a
                             secret. -->
                        <!-- Finished. The dice card is replaced rather than
                             disabled: a player standing on the last tile
                             could still press it, and every roll clamped to
                             where they already were — so the button burnt one
                             of their daily rolls and moved nobody. This is
                             also the part that survives a refresh, which the
                             old celebration modal did not: the modal is the
                             moment, this is the state. -->
                        <u-card v-if="playerBoard && hasFinished">
                            <template #header>
                                <span class="font-semibold">{{ $t('board.finished_title') }}</span>
                            </template>

                            <!-- While an earlier claim is still being checked
                                 this says the run is in and nothing about
                                 which place it took: a place that is about to
                                 move is not one to print. -->
                            <div v-if="finishIsProvisional" class="text-center py-2 space-y-2">
                                <p class="text-4xl">🏁</p>
                                <p class="font-semibold">{{ $t('board.finished_pending_title') }}</p>
                                <p class="text-sm text-muted leading-relaxed">{{ $t('board.finished_pending_desc') }}</p>
                            </div>

                            <div v-else class="text-center py-2 space-y-2">
                                <p class="text-4xl">{{ medal(myFinish.rank) ?? '🏁' }}</p>
                                <p class="font-semibold">
                                    {{ myFinish.rank === 1 ? wonLabel : $t('board.finished_place', { place: ordinal(myFinish.rank) }) }}
                                </p>
                                <p class="text-sm text-muted leading-relaxed">{{ finishSubtitle }}</p>
                                <u-button
                                    :href="`/events/${liveBoard.id}/participants#leaderboard`"
                                    variant="soft"
                                    color="primary"
                                    size="sm"
                                    icon="i-lucide-trophy"
                                    :label="$t('leaderboard.title')"
                                />
                            </div>
                        </u-card>

                        <!-- Not playable right now: paused, upcoming, or
                             over. A card headed "Roll the dice" whose body
                             says the event has ended is a control promising
                             something it cannot do — reported from exactly
                             that state, on an ended board, with the dev
                             force-roll buttons still sitting under the
                             heading because they were only ever gated on the
                             environment. The heading names the state
                             instead, and nothing inside offers a roll. -->
                        <u-card v-else-if="playerBoard && !canPlayNow">
                            <template #header>
                                <span class="font-semibold">{{ $t(statusLabelKey) }}</span>
                            </template>

                            <p class="text-sm text-muted">
                                {{ isEnded ? $t('events.ended_notice') : (isPaused ? $t('events.paused_notice') : $t('events.not_started')) }}
                            </p>
                        </u-card>

                        <u-card v-else-if="playerBoard && !turnCard">
                            <template #header>
                                <span class="font-semibold">{{ $t('board.roll_dice') }}</span>
                            </template>

                            <!-- Local only, and inside the playable branch so it
                                 cannot offer a roll the server would refuse. -->
                            <dev-force-roll v-if="canForceRoll" :disabled="rolling" @roll="roll" />

                            <dice-roller
                                v-if="canRoll"
                                :rolling="rolling"
                                :last-roll="lastRoll"
                                :rolls-today="playerBoard?.dice_rolls_today ?? 0"
                                :roll-limit="liveBoard.dice_roll_limit"
                                @roll="roll"
                            />

                            <!-- Playable, but not yet: the tile you are
                                 standing on has to be ticked off first. The
                                 paused/ended/upcoming wordings moved up to
                                 the status card above, which is the one that
                                 renders in those states — leaving them here
                                 meant this card had to be headed "Roll the
                                 dice" to say "you cannot roll". -->
                            <p v-else class="text-sm text-muted">
                                {{ currentClaim?.status === 'PENDING' ? $t('board.roll_awaiting_review') : $t('board.roll_needs_current_tile') }}
                            </p>
                        </u-card>

                        <!-- No board of your own yet. The dice wait for the
                             join now: rolling does still create a board, but
                             offering a passer-by the die made joining look
                             like the long way round to the same thing, and
                             put the decision after the act.

                             Joining itself stays open while upcoming — that's
                             signing up ahead of the start, which is normal
                             and is what the header's own join button already
                             allows (EventParticipationService::join() has
                             never checked isUpcoming, only isPaused). Only
                             the dice — actually playing — wait for the start
                             date, same as everywhere else this pass touched. -->
                        <u-card v-if="!playerBoard && !needsInvite && !isDeleted">
                            <p class="text-sm text-muted">
                                {{ sidebarStateText }}
                            </p>
                            <div v-if="!isPaused && !isEnded" class="mt-3 flex flex-col gap-3">
                                <join-event-button v-if="!joined && !needsInvite" :event-id="liveBoard.id" :joined="false" :needs-team="needsTeam" :teams="teamOptions" :entry="teamEntry" />
                                <!-- No die without a team: rolling creates the
                                     board you play on, and on a team event
                                     that board is the TEAM's — so the server
                                     has nothing to make one from and answers
                                     with an error toast. Offering the roll
                                     anyway was how somebody with no team got
                                     a die and a refusal instead of the
                                     reason. -->
                                <dice-roller v-if="joined && !isUpcoming && !needsTeam" :rolling="rolling" :last-roll="lastRoll" :rolls-today="0" :roll-limit="liveBoard.dice_roll_limit" @roll="roll" />
                                <u-button v-else-if="joined && needsTeam && !teamEntry.hostAssigns" color="neutral" variant="outline" block icon="i-lucide-users" :label="$t('events.choose_team')" @click="showTeamEntry = true" />
                            </div>
                        </u-card>

                        <!-- While you can play, the task and the dice are one
                             card in the order a turn goes: do the task, then
                             roll. As two cards they were swapped twice, and
                             whichever came first, half the turn was out of
                             order. -->
                        <u-card v-if="currentTile && !endOf(currentTile)">
                            <template #header>
                                <div class="flex items-center justify-between gap-2">
                                    <span class="font-semibold">{{ turnCard ? $t('board.your_turn', { n: currentTile.position + 1 }) : $t('board.your_task') }}</span>
                                    <!-- A button rather than a bare icon — a wiki
                                         link is the one external action on this
                                         card and should read as one — but a short
                                         one. "Open the wiki page" beside the title
                                         in a 256px column left the heading three
                                         words on three lines. The full sentence
                                         stays as the accessible name. -->
                                    <u-button
                                        v-if="currentTile.task?.wiki_url"
                                        :href="currentTile.task.wiki_url"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        size="xs"
                                        color="neutral"
                                        variant="outline"
                                        class="shrink-0"
                                        trailing-icon="i-lucide-external-link"
                                        :label="$t('tile_editor.wiki')"
                                        :title="$t('tile_editor.open_wiki_page')"
                                        :aria-label="$t('tile_editor.open_wiki_page')"
                                    />
                                </div>
                            </template>
                            <p v-if="turnCard" class="text-xs font-semibold uppercase tracking-wide text-muted mb-2">{{ $t('board.turn_step_task') }}</p>
                            <div class="flex items-start gap-3">
                                <img
                                    v-if="currentTile.task?.icon_url"
                                    :src="currentTile.task.icon_url"
                                    :alt="currentTileTitle"
                                    class="size-10 object-contain shrink-0"
                                />
                                <u-icon v-else name="i-lucide-scroll-text" class="size-10 text-muted shrink-0" />

                                <div class="flex-1 min-w-0">
                                    <!-- The bar on the tile you are standing
                                         on, in the panel that tells you what
                                         to go and do. -->
                                    <p class="font-semibold text-sm">
                                        {{ currentTileTitle }}
                                        <span v-if="currentTile.min_quantity > 1" class="text-muted tabular-nums">
                                            {{ $t('common.min_quantity_badge', { n: currentTile.min_quantity }) }}
                                        </span>
                                        <span v-if="currentTile.required_count > 1" class="text-muted tabular-nums">
                                            {{ $t('common.progress_badge', { done: progressOn(currentTile), total: currentTile.required_count }) }}
                                        </span>
                                    </p>
                                    <p class="text-xs text-muted mt-0.5">{{ $t('board.tile', { n: currentTile.position + 1 }) }}</p>
                                    <p v-if="currentTile.min_quantity > 1" class="text-xs text-muted mt-1">
                                        {{ $t('common.min_quantity_notice', { n: currentTile.min_quantity }) }}
                                    </p>
                                    <p v-if="currentTile.required_count > 1" class="text-xs text-muted mt-1">
                                        {{ $t('common.progress_notice', { done: progressOn(currentTile), total: currentTile.required_count }) }}
                                    </p>
                                    <p v-if="currentTile.task?.description" class="text-xs text-muted mt-1 leading-relaxed">
                                        {{ currentTile.task.description }}
                                    </p>
                                    <u-badge v-if="currentTile.type !== 'NORMAL'" :color="currentTile.type === 'SNAKE' ? 'error' : 'success'" size="sm" class="mt-1">
                                        {{ currentTile.type === 'SNAKE' ? '🐍' : '🪜' }} → {{ $t('board.tile', { n: (currentTile.target_position ?? 0) + 1 }) }}
                                    </u-badge>
                                </div>
                            </div>

                            <!-- Joining before the start date creates a
                                 PlayerBoard at tile 0 (EventParticipationService
                                 ::join() doesn't gate on isUpcoming, only the
                                 dice do) — so this card, and the tick button
                                 on it, is reachable the same way the dice
                                 were. Same fix. -->
                            <!-- The ACTION is gated on the event still
                                 running; the verdict on a claim already made
                                 is not. Both used to sit behind this guard
                                 together, so the player whose finishing claim
                                 was rejected — the ruling that had just cost
                                 them the event — was shown no status, no host
                                 note and no way to open the claim, precisely
                                 when it mattered most. Anything already
                                 submitted stays readable for as long as the
                                 event does. -->
                            <div v-if="claimAreaIsShown(liveBoard, currentClaim)" class="mt-3">
                                <!-- Same trust problem bingo solved, applied
                                     here: on a board that requires approval a
                                     click opens the claim dialog (proof, then
                                     wait on a host) instead of scoring itself.
                                     See docs/backlog.md, "Snakes & Ladders
                                     task tiles have no claim/approve flow". -->
                                <template v-if="requiresApproval">
                                    <u-button
                                        v-if="!currentClaim && canPlay"
                                        color="success"
                                        variant="solid"
                                        size="sm"
                                        icon="i-lucide-check"
                                        block
                                        :label="$t('board.complete_tile')"
                                        @click="showClaimModal = true"
                                    />
                                    <div v-else-if="currentClaim" class="space-y-2">
                                        <div class="flex items-center gap-2 text-sm">
                                            <u-icon :name="claimStatusIcon" class="size-4 shrink-0" :class="claimStatusClass" />
                                            <span :class="claimStatusClass">{{ $t(`board.status_${currentClaim.status.toLowerCase()}`) }}</span>
                                        </div>
                                        <u-button
                                            size="sm"
                                            variant="outline"
                                            color="neutral"
                                            block
                                            :label="$t('board.view_claim')"
                                            @click="onViewClaim"
                                        />
                                    </div>
                                </template>
                                <template v-else-if="canPlay">
                                    <u-button
                                        v-if="!currentTileCompleted"
                                        color="success"
                                        variant="solid"
                                        size="sm"
                                        icon="i-lucide-check"
                                        block
                                        :label="$t('board.complete_tile')"
                                        @click="toggleTile(currentTile)"
                                    />
                                    <u-button
                                        v-else
                                        color="neutral"
                                        variant="outline"
                                        size="sm"
                                        icon="i-lucide-x"
                                        block
                                        :label="$t('board.uncomplete_tile')"
                                        @click="toggleTile(currentTile)"
                                    />
                                </template>
                            </div>

                            <div v-if="turnCard" class="mt-4 pt-4 border-t border-default">
                                <p class="text-xs font-semibold uppercase tracking-wide mb-2" :class="canRoll ? 'text-muted' : 'text-dimmed'">{{ $t('board.turn_step_roll') }}</p>
                                <dev-force-roll v-if="canForceRoll" :disabled="rolling" @roll="roll" />
                                <dice-roller
                                    v-if="canRoll"
                                    :rolling="rolling"
                                    :last-roll="lastRoll"
                                    :rolls-today="playerBoard?.dice_rolls_today ?? 0"
                                    :roll-limit="liveBoard.dice_roll_limit"
                                    @roll="roll"
                                />
                                <p v-else class="text-sm text-muted">
                                    {{ currentClaim?.status === 'PENDING' ? $t('board.roll_awaiting_review') : $t('board.turn_roll_after_task') }}
                                </p>
                            </div>
                        </u-card>

                        <u-card v-if="clickedTile && clickedTile.position !== playerBoard?.current_position" class="ring-2 ring-primary shadow-lg shadow-primary/25">
                            <template #header>
                                <div class="flex items-center justify-between gap-2">
                                    <span class="font-semibold">{{ $t('board.tile_info') }}</span>
                                    <div class="flex items-center gap-1 shrink-0">
                                        <u-button
                                            v-if="clickedTile.task?.wiki_url"
                                            :href="clickedTile.task.wiki_url"
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            size="xs"
                                            color="neutral"
                                            variant="outline"
                                            trailing-icon="i-lucide-external-link"
                                            :label="$t('tile_editor.wiki')"
                                            :title="$t('tile_editor.open_wiki_page')"
                                            :aria-label="$t('tile_editor.open_wiki_page')"
                                        />
                                        <u-button size="xs" variant="soft" color="primary" icon="i-lucide-x" :aria-label="$t('common.close')" @click="clickedTile = null" />
                                    </div>
                                </div>
                            </template>
                            <div class="flex items-start gap-3">
                                <img
                                    v-if="clickedTile.task?.icon_url"
                                    :src="clickedTile.task.icon_url"
                                    :alt="clickedTileTitle"
                                    class="size-10 object-contain shrink-0"
                                />
                                <u-icon v-else :name="endOf(clickedTile) ? 'i-lucide-flag' : 'i-lucide-scroll-text'" class="size-10 text-muted shrink-0" />

                                <div class="flex-1 min-w-0">
                                    <p class="font-semibold text-sm">
                                        {{ clickedTileTitle }}
                                        <span v-if="clickedTile.min_quantity > 1" class="text-muted tabular-nums">
                                            {{ $t('common.min_quantity_badge', { n: clickedTile.min_quantity }) }}
                                        </span>
                                        <span v-if="clickedTile.required_count > 1" class="text-muted tabular-nums">
                                            {{ $t('common.progress_badge', { done: progressOn(clickedTile), total: clickedTile.required_count }) }}
                                        </span>
                                    </p>
                                    <p class="text-xs text-muted mt-0.5">{{ $t('board.tile', { n: clickedTile.position + 1 }) }}</p>
                                    <p v-if="endOf(clickedTile)" class="text-xs text-muted mt-1">{{ $t(`board.${endOf(clickedTile)}_desc`) }}</p>
                                    <p v-if="clickedTile.min_quantity > 1" class="text-xs text-muted mt-1">
                                        {{ $t('common.min_quantity_notice', { n: clickedTile.min_quantity }) }}
                                    </p>
                                    <p v-if="clickedTile.required_count > 1" class="text-xs text-muted mt-1">
                                        {{ $t('common.progress_notice', { done: progressOn(clickedTile), total: clickedTile.required_count }) }}
                                    </p>
                                    <p v-if="clickedTile.task?.description" class="text-xs text-muted mt-1 leading-relaxed">
                                        {{ clickedTile.task.description }}
                                    </p>
                                    <u-badge v-if="clickedTile.type !== 'NORMAL'" :color="clickedTile.type === 'SNAKE' ? 'error' : 'success'" size="sm" class="mt-1">
                                        {{ clickedTile.type === 'SNAKE' ? '🐍' : '🪜' }} → {{ $t('board.tile', { n: (clickedTile.target_position ?? 0) + 1 }) }}
                                    </u-badge>
                                </div>
                            </div>

                            <standing-here-list
                                class="mt-4 pt-4 border-t border-default"
                                :players="standingOn(clickedTile.position)"
                                :named="namesArePublic"
                            />
                        </u-card>

                        <!-- Dates, size and mode are in the page heading;
                             this keeps only what the heading has no room for. -->
                        <u-card>
                            <template #header>
                                <span class="font-semibold">{{ $t('boards.meta') }}</span>
                            </template>
                            <div class="flex flex-wrap gap-2">
                                <u-badge color="neutral" variant="subtle" icon="i-lucide-dice-6" :title="$t('board.roll_limit_hint')">
                                    {{ liveBoard.dice_roll_limit
                                        ? $tChoice('boards.roll_limit', liveBoard.dice_roll_limit, { limit: liveBoard.dice_roll_limit })
                                        : $t('dice.unlimited') }}
                                </u-badge>
                                <u-badge
                                    color="neutral"
                                    variant="subtle"
                                    :icon="requiresApproval ? 'i-lucide-gavel' : 'i-lucide-zap'"
                                    :title="requiresApproval ? $t('board.info_reviewed') : $t('board.info_instant')"
                                >
                                    {{ requiresApproval ? $t('board.info_reviewed') : $t('board.info_instant') }}
                                </u-badge>
                            </div>
                            <div v-if="liveBoard.authors?.length" class="mt-4 pt-4 border-t border-default">
                                <p class="text-xs text-muted mb-2">{{ $t('admin.editors') }}</p>
                                <div class="flex flex-wrap gap-2">
                                    <div v-for="author in liveBoard.authors" :key="author.id" class="flex items-center gap-1.5">
                                        <u-avatar :src="author.user.avatar_url ?? undefined" :alt="author.user.nickname || author.user.discord_username" size="xs" />
                                        <span class="text-xs">{{ author.user.nickname || author.user.discord_username }}</span>
                                    </div>
                                </div>
                            </div>
                        </u-card>
                        <!-- Renders itself away for anyone but a host of an
                             invite-only event. -->
                        <host-invite-card
                            :event-id="liveBoard.id"
                            :access-mode="liveBoard.access_mode"
                            :can-edit="canEdit"
                        />
                        <u-card v-if="livePlayers.length">
                            <template #header>
                                <div class="flex items-center justify-between">
                                    <span class="font-semibold">{{ $t('leaderboard.title') }}</span>
                                    <u-button :href="`/events/${liveBoard.id}/participants#leaderboard`" variant="ghost" size="xs" color="neutral" trailing-icon="i-lucide-external-link" />
                                </div>
                            </template>
                            <!-- -mx-2 undoes the rows' px-2, which only exists for the own-row highlight. -->
                            <div class="flex flex-col gap-1 -mx-2">
                                <div
                                    v-for="(p, i) in (showAllPlayers ? rankedPlayers : rankedPlayers.slice(0, 5))"
                                    :key="p.id"
                                    class="flex items-center gap-2 px-2 py-1.5 rounded-lg text-sm"
                                    :class="[
                                        isMyPlayerRow(p) ? 'bg-primary/10 ring-1 ring-primary/30' : 'hover:bg-elevated',
                                        hasRoute(p) ? 'cursor-pointer' : '',
                                        pinnedRowId === p.id || replay.only.value.includes(p.id) ? 'outline-2 outline-primary' : '',
                                        replay.only.value.length && !replay.only.value.includes(p.id) ? 'opacity-50' : '',
                                    ]"
                                    @mouseenter="spotlightId = pieceId(p); hoveredRowId = p.id"
                                    @mouseleave="spotlightId = null; hoveredRowId = null"
                                    @click="replay.active.value ? replay.toggleOnly(p.id) : togglePinned(p)"
                                >
                                    <span class="w-4 text-center text-xs font-bold shrink-0" :class="i < 3 ? 'text-primary' : 'text-muted'">{{ i + 1 }}</span>
                                    <span v-if="replay.active.value && replayColor(p.id)" class="size-2.5 rounded-full shrink-0" :style="{ background: replayColor(p.id) }" />
                                    <img
                                        v-if="p.team?.icon_url || p.team?.guild_icon_url"
                                        :src="p.team.icon_url || p.team.guild_icon_url"
                                        :alt="p.team.name"
                                        class="size-6 object-contain shrink-0"
                                        style="image-rendering: pixelated"
                                    />
                                    <span
                                        v-else-if="p.team"
                                        class="size-6 rounded shrink-0 bg-primary/20 flex items-center justify-center text-[8px] font-bold text-primary"
                                    >
                                        {{ p.team.name.slice(0, 2).toUpperCase() }}
                                    </span>
                                    <!-- An icon rather than initials when there is
                                         nobody to initial: UAvatar derives them
                                         from `alt`, so the anonymous label came
                                         back as a monogram of itself ("Ap"). -->
                                    <u-avatar
                                        v-else
                                        :src="p.user?.avatar_url ?? undefined"
                                        :alt="namesArePublic ? playerName(p) : undefined"
                                        :icon="namesArePublic ? undefined : 'i-lucide-user'"
                                        size="xs"
                                        class="shrink-0"
                                    />
                                    <span class="flex-1 min-w-0 truncate font-medium" :class="namesArePublic ? '' : 'text-muted italic'">{{ playerName(p) }}</span>
                                    <!-- Said in a word, not only in a tint.
                                         A row shaded 10% against a dark
                                         panel is easy to miss, and "which of
                                         these is mine" is the first question
                                         anyone asks of a leaderboard. -->
                                    <u-badge
                                        v-if="isMyPlayerRow(p)"
                                        :label="liveBoard.mode === 'TEAM' ? $t('board.your_team') : $t('board.you')"
                                        color="primary"
                                        variant="soft"
                                        size="xs"
                                        class="shrink-0"
                                    />
                                    <!-- A finisher is not "at tile 49 with 0
                                         to go" like everybody parked on the
                                         last square; they are done, and the
                                         place they came in is the only number
                                         about them that still matters. -->
                                    <span v-if="finishRankFor(p)" class="text-lg leading-none shrink-0" :title="$t('board.finished_place', { place: ordinal(finishRankFor(p)) })">
                                        {{ medal(finishRankFor(p)) ?? `#${finishRankFor(p)}` }}
                                    </span>
                                    <!-- Home, but not yet in a place: an
                                         earlier claim is still unreviewed, and
                                         approving it moves this row down. A
                                         medal here announced the wrong
                                         competitor while the winning claim sat
                                         unopened in the queue — the very thing
                                         the finish card above refuses to do. -->
                                    <span v-else-if="finishFor(p)" class="text-lg leading-none shrink-0" :title="$t('board.finished_unsettled')">🏁</span>
                                    <span v-else class="text-xs text-muted shrink-0">#{{ p.current_position + 1 }}</span>
                                    <span
                                        v-if="!finishFor(p)"
                                        class="text-xs font-semibold w-10 text-right shrink-0"
                                        :class="p.pathHasSnake ? 'text-error' : p.pathHasLadder ? 'text-success' : 'text-muted'"
                                    >
                                        {{ p.tilesRemaining }}🔲
                                    </span>
                                    <span v-else class="text-xs font-semibold w-10 text-right shrink-0 text-success">
                                        {{ $t('board.finished_short') }}
                                    </span>
                                </div>
                            </div>
                            <div v-if="livePlayers.length > 5" class="mt-1 text-center">
                                <u-button
                                    variant="ghost"
                                    size="xs"
                                    color="neutral"
                                    :trailing-icon="showAllPlayers ? 'i-lucide-chevron-up' : 'i-lucide-chevron-down'"
                                    :label="showAllPlayers ? $t('board.leaderboard_fewer') : $t('board.leaderboard_more', { count: livePlayers.length })"
                                    @click="showAllPlayers = !showAllPlayers"
                                />
                            </div>
                            <p v-if="routedPlayers.length && !pinnedRow && !replay.active.value" class="mt-2 text-xs text-muted text-center">{{ $t('board.route_hint') }}</p>
                        </u-card>

                        <u-card v-if="pinnedRow" class="ring-2 ring-primary">
                            <template #header>
                                <div class="flex items-center gap-2">
                                    <span class="flex-1 min-w-0 truncate font-semibold">{{ $t('board.route_title', { name: playerName(pinnedRow) }) }}</span>
                                    <u-button
                                        v-if="routedPlayers.length > 1"
                                        icon="i-lucide-chevron-left"
                                        variant="ghost"
                                        color="neutral"
                                        size="xs"
                                        :aria-label="$t('board.route_previous')"
                                        @click="cyclePinned(-1)"
                                    />
                                    <u-button
                                        v-if="routedPlayers.length > 1"
                                        icon="i-lucide-chevron-right"
                                        variant="ghost"
                                        color="neutral"
                                        size="xs"
                                        :aria-label="$t('board.route_next')"
                                        @click="cyclePinned(1)"
                                    />
                                    <u-button icon="i-lucide-x" variant="ghost" color="neutral" size="xs" :aria-label="$t('board.route_close')" @click="pinnedRowId = null" />
                                </div>
                            </template>
                            <p v-if="liveRoutes && !pinnedMoves.length" class="text-sm text-muted">{{ $t('board.route_none') }}</p>
                            <ol class="flex flex-col gap-0.5 -mx-2 max-h-72 overflow-y-auto text-sm">
                                <li
                                    v-for="move in pinnedMoves"
                                    :key="move.seq"
                                    class="flex items-start gap-2 px-2 py-1 rounded-md hover:bg-elevated"
                                    @mouseenter="routeStepSeq = move.seq"
                                    @mouseleave="routeStepSeq = null"
                                >
                                    <span class="w-5 text-right text-xs font-bold text-muted tabular-nums shrink-0 pt-0.5">{{ move.seq }}</span>
                                    <div class="flex-1 min-w-0">
                                        <div>
                                            {{ $t('board.route_step', { n: move.rolled, from: move.from + 1, to: move.landed + 1 }) }}
                                            <span v-if="move.jump === 'ladder'" class="text-success">{{ $t('board.route_ladder', { tile: move.to + 1 }) }}</span>
                                            <span v-else-if="move.jump === 'snake'" class="text-error">{{ $t('board.route_snake', { tile: move.to + 1 }) }}</span>
                                        </div>
                                        <div v-if="move.by && liveBoard.mode === 'TEAM'" class="text-xs text-muted truncate">{{ $t('board.route_by', { name: move.by }) }}</div>
                                    </div>
                                </li>
                            </ol>
                        </u-card>
                    </div>
                </div>

                <review-queue-bar placement="sticky" :claims="reviewQueue" @open="showReviewModal = true" />
            </u-container>
        </u-page>

        <!-- The moment, not the state: the card in the sidebar is what is
             still there tomorrow. It can say which place now, because the
             server decided it — the guess this replaces knew only that the
             last tile had been ticked. -->
        <u-modal v-model:open="showCompleted" :title="myFinish?.rank === 1 ? wonLabel : $t('board.completed')">
            <template #body>
                <div class="text-center py-6">
                    <p class="text-6xl mb-4">{{ medal(myFinish?.rank) ?? '🎉' }}</p>
                    <!-- First place gets told it won, in as many words. Every
                         other place gets told which one it is — "board
                         complete" said the same thing to whoever got home
                         first and to whoever came fourth. -->
                    <p class="font-semibold mb-1">
                        {{ myFinish?.rank === 1 ? $t('board.won_congrats') : $t('board.finished_place', { place: ordinal(myFinish?.rank) }) }}
                    </p>
                    <p class="text-muted">
                        {{ liveBoard.closed_at ? $t('board.completed_desc_closed') : $t('board.completed_desc') }}
                    </p>
                </div>
            </template>
            <template #footer>
                <u-button block color="primary" :label="$t('common.close')" @click="showCompleted = false" />
            </template>
        </u-modal>

        <client-only>
            <!-- Editor-only, and mounted only for an editor: the settings
                 modal loads the event's team list as soon as it exists, so a
                 player's console filled with 403s from a request they were
                 never allowed to make. Same gating SkillRace and Bingo
                 already had. -->
            <template v-if="canEdit">
                <board-settings-modal
                    v-model:open="showSettingsModal"
                    :board="liveBoard"
                    :webhook-url="webhookUrl"
                    :announcements="announcements"
                    :initial-tab="settingsTab"
                    :finishes="liveFinishes"
                />
                <tile-list-editor
                    v-model:open="showTileList"
                    :event-id="liveBoard.id"
                    type="SNAKES_LADDERS"
                    :items="tiles"
                    :total="tileCount"
                />
                <tile-review-modal v-model:open="showReviewModal" :event-id="liveBoard.id" :claims="livePending" />
                <!-- The single-claim path onViewClaim() takes for a claim
                     that has already been approved — see BingoReviewModal's
                     equivalent on the bingo page for the same reasoning. -->
                <tile-review-modal v-model:open="tileReviewModalOpen" :event-id="liveBoard.id" :claims="tileReviewClaims" />
                <!-- Mounted closed, with the other host dialogs, rather than
                     behind `v-if="editingTile"`. It is a lazily loaded chunk:
                     behind that v-if the fetch only STARTED on the click that
                     was supposed to open it, so the dialog appeared a round
                     trip later — and a slow answer reads as a click that did
                     nothing at all, with no error and no failed request to
                     show for it. The dialogs above were always mounted
                     closed, which is why they were the ones that "always
                     worked". Same reason BingoSquareModal is mounted this way
                     on the bingo page. -->
                <tile-edit-modal
                    v-model:open="tileEditOpen"
                    :event-id="liveBoard.id"
                    :position="editingTile?.position ?? 0"
                    :tile-count="tileCount"
                    :tile="editingTile?.id ? editingTile : null"
                />
                <quick-fill-panel v-if="quickFill" :quick="quick" :jumps="jumps" />
            </template>
            <team-entry-modal v-model:open="showTeamEntry" :event-id="liveBoard.id" :teams="teamOptions" :entry="teamEntry" />
            <!-- The tapped tile, on a width where the sidebar card that
                 normally answers this is far below the board. Same dialog as
                 the claim one below, because it is the same question with
                 the action left off unless you are standing on the tile. -->
            <tile-claim-modal
                v-if="detailTile"
                v-model:open="showDetailModal"
                :can-edit="offersEditing"
                @edit="editFromDetail(detailTile)"
                :event-id="liveBoard.id"
                :tile="detailTile"
                :tile-title="tileTitle(detailTile) ?? endName(detailTile) ?? trans('board.tile', { n: detailTile.position + 1 })"
                :claim="playerBoard?.claims?.[detailTile.id] ?? null"
                :can-act="canPlay"
                :allow-alts="liveBoard.allow_alts ?? true"
                :progress="progressOn(detailTile)"
                :detail="detailFor(detailTile)"
                :detail-loading="detailLoading"
                :cannot-act-reason="detailClaimBlockedReason"
                :standing-here="standingOn(detailTile.position)"
                :names-are-public="namesArePublic"
            />

            <tile-claim-modal
                v-if="currentTile"
                v-model:open="showClaimModal"
                :can-edit="offersEditing"
                @edit="editFromDetail(currentTile)"
                :event-id="liveBoard.id"
                :tile="currentTile"
                :tile-title="currentTileTitle"
                :claim="currentClaim"
                :can-act="canPlay"
                :allow-alts="liveBoard.allow_alts ?? true"
                :progress="progressOn(currentTile)"
                :standing-here="standingOn(currentTile.position)"
                :names-are-public="namesArePublic"
            />
        </client-only>
    </u-main>
</template>

<script setup>
import { computed, defineAsyncComponent, defineComponent, onMounted, ref, shallowRef, watch } from 'vue';
import { dropQueryParam, takeQueryParam } from '@/Support/queryParam';
import { router, usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import BoardRoute from '@/Components/BoardRoute.vue';
import EventReplayBar from '@/Components/EventReplayBar.vue';
import ReplayTrails from '@/Components/ReplayTrails.vue';
import ClientOnly from '@/Components/ClientOnly.vue';
import EventSeoHead from '@/Components/EventSeoHead.vue';
import BoardConnectors from '@/Components/BoardConnectors.vue';
import EventTypeHeading from '@/Components/EventTypeHeading.vue';
import DeletedEventNotice from '@/Components/DeletedEventNotice.vue';
import EventPageHeader from '@/Components/EventPageHeader.vue';
import ShareEventButton from '@/Components/ShareEventButton.vue';
import EventNotices from '@/Components/EventNotices.vue';
import InviteCodeCard from '@/Components/InviteCodeCard.vue';
import HostInviteCard from '@/Components/HostInviteCard.vue';
import JoinEventButton from '@/Components/JoinEventButton.vue';
import RequirementRail from '@/Components/RequirementRail.vue';
import TeamEntryModal from '@/Components/TeamEntryModal.vue';
import { NO_TEAM_ENTRY } from '@/Support/teamSelect';
import DiceRoller from '@/Components/DiceRoller.vue';
import DevForceRoll from '@/Components/DevForceRoll.vue';
import EventManageMenu from '@/Components/EventManageMenu.vue';
import EventMoreMenu from '@/Components/EventMoreMenu.vue';
import ReviewQueueBar from '@/Components/ReviewQueueBar.vue';
import TileSurface from '@/Components/TileSurface.vue';
import JumpPiece from '@/Components/JumpPiece.vue';
import StandingHereList from '@/Components/StandingHereList.vue';
import { BOARD_STATUS_STYLE, BOARD_TILE_COUNT, BOARD_MIN_WIDTH, canHoldJump, claimAreaIsShown, openEnd, formatBoardSize, eventStatus, finishSubtitle as finishSubtitleFor, ordinal, settledPlace, hasSettledWinner } from '@/Support/board';
import { celebrate } from '@/Support/celebrate';
import { moveFromStream } from '@/Support/boardRoute';
import { DETAIL_CLOSES_IN, blankDraft } from '@/Support/quickFill';
import { connection, endTiles, isSameRow, jumpParts, tileCenter, travelPath } from '@/Support/snakesLadders';
import { useEventStream } from '@/Composables/useEventStream';
import { useJumpPlacement } from '@/Composables/useJumpPlacement';
import { usePhone } from '@/Composables/usePhone';
import { useQuickFill } from '@/Composables/useQuickFill';
import { useLaunchpadState } from '@/Composables/useLaunchpadState';
import { trailColor } from '@/Support/trailColors';
import { useEventSummary } from '@/Composables/useEventSummary';
import { useReplay } from '@/Composables/useReplay';

const EventSummaryModal = defineAsyncComponent(() => import('@/Components/EventSummaryModal.vue'));
const BoardSettingsModal = defineAsyncComponent(() => import('@/Components/BoardSettingsModal.vue'));
const EventLaunchpad = defineAsyncComponent(() => import('@/Components/EventLaunchpad.vue'));
const TileListEditor = defineAsyncComponent(() => import('@/Components/TileListEditor.vue'));
const TileEditModal = defineAsyncComponent(() => import('@/Components/TileEditModal.vue'));
const QuickFillPanel = defineAsyncComponent(() => import('@/Components/QuickFillPanel.vue'));
const TileClaimModal = defineAsyncComponent(() => import('@/Components/TileClaimModal.vue'));
const TileReviewModal = defineAsyncComponent(() => import('@/Components/TileReviewModal.vue'));

const props = defineProps({
    // True when this reader is looking at an invite-only event they are
    // not in yet — the code field lives on the page now, not on a gate.
    needsInvite: { type: Boolean, default: false },
    canStream: { type: Boolean, default: true },
    // Local development only — see BoardController::show.
    canForceRoll: { type: Boolean, default: false },
    board: { type: Object, required: true },
    tiles: { type: Array, required: true },
    // Who has the one tile the dialog is open on, and who is on the way to
    // it. An optional prop: it arrives only on the partial reload
    // openTileDetail() makes, and is null on every other render.
    tileDetail: { type: Object, default: null },
    playerBoard: { type: Object, default: null },
    players: { type: Array, default: () => [] },
    // Every recorded move, keyed by player board id.
    routes: { type: Object, default: () => ({}) },
    // Who did what, once the event is over. See EventSummaryService.
    summary: { type: Object, default: null },
    // Whether the pieces on this board may be named. False on a listed
    // invite-only event, where the progress is public and the roster is
    // not — see BoardAccessService::canSeeParticipants(). Sent as its own
    // flag because a row with no user is otherwise indistinguishable from
    // a deleted account, which is a different thing to say.
    namesArePublic: { type: Boolean, default: true },
    hasTeam: { type: Boolean, default: true },
    // Teams this reader runs that are not in the event yet — see
    // TeamEntryModal. Empty for everyone with nothing to offer.
    teamOptions: { type: Array, default: () => [] },
    // The event's own teams and whether this reader may still pick, see EventParticipationService::teamEntry().
    teamEntry: { type: Object, default: () => NO_TEAM_ENTRY },
    canEdit: { type: Boolean, default: false },
    // The beta way of filling tiles, on the board itself.
    quickFill: { type: Boolean, default: false },
    shareVisits: { type: Number, default: null },
    // True only when a site admin is reading a private event they were never
    // invited to — the heading says so rather than letting it be silent.
    viewingAsAdmin: { type: Boolean, default: false },
    adminEditUrl: { type: String, default: null },
    // Editors only — see BoardSettingsModal's own note on why this is not
    // part of the event payload.
    webhookUrl: { type: String, default: null },
    // Withheld from a non-editor for the same reason the URL is: it is
    // about a field only a host can reach. See EventNotices.
    webhookFailedAt: { type: String, default: null },
    launchpad: { type: Object, default: null },
    // The announcements tab's contents, server-resolved. Null for anyone
    // who cannot edit 2014 see BoardController::announcementSettings().
    announcements: { type: Object, default: null },
    joined: { type: Boolean, default: false },
    // The host's review queue — see BoardReviewService::pendingQueue(). Empty
    // for anyone else, so asking for it costs a player nothing.
    pending: { type: Array, default: () => [] },
    // The podium, in the order it was earned — see EventFinishService. A
    // page prop rather than a browser-side guess: finishing used to be
    // worked out here, by comparing the ticked tile's position against the
    // tile count, which reached one person and did not survive their
    // refresh.
    finishes: { type: Array, default: () => [] },
    // This viewer's own place, if they have one. Kept apart from the list
    // above because that list is anonymised on a private event, and being
    // told your own name is not a leak.
    myFinish: { type: Object, default: null },
});

/**
 * The event as it is now: the prop for the first paint, then whatever the
 * channel sends. Built from one place on the server (App\Support\EventCard)
 * so the page cannot tell which one it is looking at — a host moving the end
 * date or renaming the event has to reach everyone playing on it.
 */
const liveBoard = ref({ ...props.board });
watch(() => props.board, (value) => (liveBoard.value = { ...value }));

// The grid's own shape, for the heading's meta line. Via the shared helper
// rather than a second copy of the same lookup.
const sizeLabel = computed(() => formatBoardSize(liveBoard.value.size));

// Computed, not a static array — the title comes from the live channel too,
// and a host renaming the event mid-visit should not leave a stale trail.
const breadcrumbs = computed(() => [
    { label: trans('nav.home'), icon: 'i-lucide-house', href: '/' },
    { label: trans('nav.events'), href: '/events' },
    { label: liveBoard.value.title },
]);

// Everyone's positions, seeded from the render and then kept current by the
// board's own channel — a roll moves one player and everybody watching should
// see it, the same as a bingo square being ticked.
const livePlayers = ref([...props.players]);

// Loaded the first time somebody picks a player; see BoardController::show().
const liveRoutes = ref(null);
watch(() => props.routes, (value) => {
    if (value) liveRoutes.value = { ...value };
});

// Same first-paint-then-stream shape as the players list: somebody getting
// home is a fact about the board, so every open page hears it on the
// channel rather than on their next reload.
const liveFinishes = ref([...props.finishes]);
watch(() => props.finishes, (value) => (liveFinishes.value = [...value]));
/**
 * A player's label: their name, or the anonymous stand-in.
 *
 * Three states, not two. A named player, a genuinely deleted account, and a
 * player whose name this reader is not entitled to — the last one is new
 * (2026-08-31) and must not borrow the "deleted" wording, which would tell
 * every visitor to a listed invite-only board that its whole roster left.
 */
function playerName(p) {
    if (!props.namesArePublic) return trans('events.anonymous_player');

    return p.team?.name ?? p.user?.nickname ?? p.user?.discord_username ?? trans('common.deleted_user');
}

const liveTiles = ref([...props.tiles]);
const livePending = ref([...props.pending]);
/**
 * A copy of a prop only stays right if something copies it again.
 *
 * The channel was the only thing that did, which made your OWN actions the
 * slowest ones on the page: the server sends fresh props straight back, and
 * this list kept the numbers from before until the stream got round to
 * saying so. Found on the bingo card — approving a claim left the standings
 * reading "nobody has marked a square yet" next to a counter saying 1 of 16.
 */
watch(() => props.players, (value) => (livePlayers.value = [...value]));
watch(() => props.tiles, (value) => (liveTiles.value = [...value]));
watch(() => props.pending, (value) => (livePending.value = [...value]));

/**
 * Claim state, as the server last saw it — same pattern Bingo.vue's
 * applyClaimsVersion() uses, for the same reason: what a host decided about
 * YOUR claim is yours, and cannot ride a channel every viewer shares. Held
 * from the first message rather than from the page, so a reconnect (every
 * 45 seconds by design) never counts as a change.
 */
let claimsVersion = null;

function applyClaimsVersion(version) {
    if (claimsVersion === null) {
        claimsVersion = version;

        return;
    }

    if (version === claimsVersion) return;

    claimsVersion = version;

    // `pending` is the host's review queue; it comes back empty for anyone
    // else, so asking for it costs a player nothing.
    //
    // `myFinish` rides along because it is the one thing on this page that
    // the stream cannot carry: the podium is public and arrives on the
    // channel, but *your own place* is yours, so it only ever comes back on
    // a visit. Reported directly — a player whose winning claim had just
    // been approved watched the banner update to say two teams had finished
    // while their own sidebar still offered them a dice roll, because
    // `hasFinished` reads this prop and nothing was refreshing it.
    const only = ['playerBoard', 'pending', 'myFinish', 'finishes'];
    // An open dialog's "who has it" would otherwise keep saying nobody.
    if (showDetailModal.value && detailTile.value) {
        router.reload({ only: [...only, 'tileDetail'], data: { tile: detailTile.value.position }, preserveUrl: true });
    } else {
        router.reload({ only });
    }
}

// Destructured now, because the status dot in the heading reports the
// connection — see EventTypeHeading. This page never showed a live indicator
// at all, so a board quietly kept itself up to date and never said so.
const { streaming, stale } = useEventStream({
    url: () => (props.canStream ? `/events/${liveBoard.value.id}/stream` : null),
    event: 'players',
    onMessage: (payload) => {
        livePlayers.value = payload.players;

        // Merged, not replaced, so a field the channel does not know about
        // survives the first push.
        if (payload.event) liveBoard.value = { ...liveBoard.value, ...payload.event };

        // The board itself, so a host putting a task on a tile or moving a
        // ladder reaches everyone looking at it — the same way a bingo card's
        // squares always did. Guarded because an older SSR bundle may still
        // be streaming payloads without them.
        if (payload.tiles) liveTiles.value = payload.tiles;

        // What a host decided about a claim — approved, rejected — only
        // when it actually changed, rather than on every push.
        if (payload.claims_version) applyClaimsVersion(payload.claims_version);

        // Guarded rather than assigned blind: an older SSR bundle may still
        // be streaming payloads from before this existed, and replacing the
        // podium with `undefined` would empty it on the first push.
        if (payload.finishes) liveFinishes.value = payload.finishes;
    },
});


const showSettingsModal = ref(false);
const editingTile = ref(null);
// Which tile the editor is about, and whether it is showing, are two
// refs rather than one: the dialog is mounted closed (see its comment in
// the template), so "no tile chosen yet" cannot be the same state as
// "not mounted". Matches Bingo's editingSquare/squareModalOpen pair.
const tileEditOpen = ref(false);
const showClaimModal = ref(false);
const showReviewModal = ref(false);
// A host reviewing this one tile's claim rather than the whole pending
// queue — see onViewClaim() below.
const tileReviewModalOpen = ref(false);
const tileReviewClaims = ref([]);

const reviewQueue = computed(() => (props.canEdit && requiresApproval.value ? livePending.value : []));

const pendingCounts = computed(() => reviewQueue.value.reduce((counts, claim) => {
    counts[claim.position] = (counts[claim.position] ?? 0) + 1;

    return counts;
}, {}));

function pendingOn(position) {
    return editMode.value ? 0 : (pendingCounts.value[position] ?? 0);
}

function reviewPosition(position) {
    tileReviewClaims.value = reviewQueue.value.filter((claim) => claim.position === position);
    tileReviewModalOpen.value = true;
}

// Opened automatically on ?setup=tiles — the redirect a freshly created
// event arrives on. onMounted because `location` does not exist during SSR.
const showTileList = ref(false);
onMounted(() => {
    if (props.canEdit && new URLSearchParams(window.location.search).get('setup') === 'tiles') {
        showTileList.value = true;
    }
});
watch(showTileList, (open) => {
    if (!open) dropQueryParam('setup');
});
const editMode = ref(false);

// ------------------------------------------------------- tile context menu

/**
 * Renders its children and nothing else — what wraps the grid until the real
 * menu has loaded, and what the SERVER renders, always. `<ClientOnly>` would
 * have been the usual way to keep @nuxt/ui's interactive components out of
 * the SSR graph, but it renders nothing on the server and the board is the
 * page; this keeps the grid in the server's HTML unchanged and adds no
 * element of its own.
 */
const TileMenuPassthrough = defineComponent({
    name: 'TileMenuPassthrough',
    inheritAttrs: false,
    setup: (_, { slots }) => () => slots.default?.(),
});

const tileMenuWrapper = shallowRef(TileMenuPassthrough);

onMounted(() => {
    tileMenuWrapper.value = defineAsyncComponent(() => import('@/Components/BoardTileMenu.vue'));
});

/**
 * The tile the menu is about.
 *
 * Set by the tile's own `contextmenu` handler, cleared by a capture-phase
 * handler on the grid — capture runs on the way down, so the reset always
 * lands before a tile sets itself, and a right-click on the gap between two
 * tiles ends with null. Null disables the menu, which gives the browser's
 * own back: on a plain background that is the more useful menu.
 */
const tileMenuTarget = ref(null);

/**
 * What acting on this tile means, mirroring the sidebar card's buttons
 * exactly rather than inventing a second set of rules — the two are the same
 * decision reached from two places, and a menu that offers "Mark as
 * complete" where the card offers a claim dialog would be lying about what
 * the click does.
 *
 * Only ever the tile the player is standing on: completion is a claim about
 * where you are, not about a square you happened to right-click.
 */
function tileMenuActions(tile) {
    if (!isCurrentTile(tile)) return [];

    if (requiresApproval.value) {
        // A verdict already given stays readable after the event closes —
        // same split as claimAreaIsShown(): making a move needs a live
        // event, reading the ruling on one does not.
        if (currentClaim.value) {
            return [{
                label: trans('board.view_claim'),
                icon: 'i-lucide-file-search',
                onSelect: () => (showClaimModal.value = true),
            }];
        }

        return canPlay.value ? [{
            label: trans('board.complete_tile'),
            icon: 'i-lucide-check',
            onSelect: () => (showClaimModal.value = true),
        }] : [];
    }

    return canPlay.value ? [{
        label: currentTileCompleted.value ? trans('board.uncomplete_tile') : trans('board.complete_tile'),
        icon: currentTileCompleted.value ? 'i-lucide-x' : 'i-lucide-check',
        onSelect: () => toggleTile(tile),
    }] : [];
}

/**
 * Groups render with a separator between them, host tools first: they are
 * the rows a player will never see, so putting them anywhere else would
 * shift every other row's position depending on who is reading.
 */
const tileMenuItems = computed(() => {
    const tile = tileMenuTarget.value;

    if (!tile) return [];

    const groups = [];

    if (props.canEdit) {
        groups.push([
            { label: trans('board.menu_host'), type: 'label' },
            {
                label: trans('board.menu_edit_tile'),
                icon: 'i-lucide-pencil',
                // Deliberately not gated on editMode: needing to turn a mode
                // on before a right-click will offer the one thing a host
                // right-clicks a tile for is the kind of step that makes a
                // menu not worth opening.
                onSelect: () => openTileEditor(tile),
            },
        ]);
    }

    const details = [];

    // Not offered on the tile you are standing on: the sidebar's own
    // "Selected tile" card hides itself for that one (the current-task card
    // above it is already saying the same thing), so the row would have
    // closed the menu and changed nothing on screen.
    if (!isCurrentTile(tile)) {
        details.push({
            label: trans('board.menu_details'),
            icon: 'i-lucide-panel-right',
            onSelect: () => (clickedTile.value = tile),
        });
    }

    // Only when there is one. A row that is present but dead on most tiles
    // teaches people the menu is mostly greyed out.
    if (tile.task?.wiki_url && !isJumpTile(tile)) {
        details.push({
            label: trans('tile_editor.open_wiki_page'),
            icon: 'i-lucide-book-open',
            to: tile.task.wiki_url,
            target: '_blank',
            rel: 'noopener noreferrer',
        });
    }

    if (details.length) groups.push(details);

    const actions = tileMenuActions(tile);

    if (actions.length) groups.push(actions);

    return groups;
});

const rolling = ref(false);
const lastRoll = ref(null);
const showCompleted = ref(false);

// --------------------------------------------------------------- finishing

/**
 * Whether a roll is on offer at all — which is a different question from
 * whether this player may roll *yet* (that is `canRoll`, and it is about the
 * tile they are standing on). Ended outranks the rest here the same way it
 * does in eventStatus(), and a finished player is done regardless.
 */
const canPlayNow = computed(() => !isPaused.value
    && !isEnded.value
    && !isUpcoming.value
    && !hasFinished.value);

/**
 * Whether the event is in a state that accepts moves at all.
 *
 * canPlayNow without the "and you are not already home" clause, because this
 * gates the tile card's actions rather than the dice. Named so the difference
 * between "the event takes moves" and "you may make one" stays visible at the
 * call site — see claimAreaIsShown(), which is the other half: what is
 * readable there does not need the event to take moves.
 */
const canPlay = computed(() => eventStatus(liveBoard.value) === 'live');

/** The state's own label, for the card that stands in for the dice. */
const statusLabelKey = computed(() => (BOARD_STATUS_STYLE[eventStatus(liveBoard.value)] ?? BOARD_STATUS_STYLE.live).labelKey);

/** This viewer's own place, or null while they are still playing. */
const myFinish = computed(() => props.myFinish);
const hasFinished = computed(() => myFinish.value !== null);

/**
 * Whether this viewer's place is still up for grabs.
 *
 * True while an earlier claim is sitting in the review queue: approving it
 * pushes this finish down a place. The page says the run is in, and stays
 * quiet about which place it took.
 */
const finishIsProvisional = computed(() => myFinish.value?.provisional === true);

/** Any dialog that a celebration must not land on top of — or behind. */
const aDialogIsOpen = computed(() => showReviewModal.value
    || showClaimModal.value
    || tileReviewModalOpen.value
    || showSettingsModal.value
    || showTileList.value
    || tileEditOpen.value);

/**
 * The celebration, fired by the server's answer rather than by a guess made
 * here. Watching `myFinish` rather than calling it from toggleTile() also
 * covers the case that guess could never have handled: on a board that
 * reviews claims, the run ends when the host approves the last tile, which
 * happens in somebody else's browser and arrives here on the live stream.
 *
 * Three things hold it back: a piece still walking (see the watcher beside
 * `walker`), and two that were reported:
 *
 *  - **A provisional place.** A host who approves the second submission
 *    first must not set off a celebration for a competitor an earlier claim
 *    is about to overtake.
 *  - **Another dialog.** A host is usually also a player, so approving the
 *    claim that finishes their own team's run opened this *underneath* the
 *    review queue they were working in — a modal behind a modal. It waits
 *    for them to finish reviewing.
 */
const celebrationPending = ref(false);

watch(() => props.myFinish, (now, before) => {
    if (now && !before) celebrationPending.value = true;
});

/**
 * "You won" or "Your team won" — a team event is won by the team, and
 * telling one member they personally won it reads wrong to the other five.
 */
const wonLabel = computed(() => (liveBoard.value.mode === 'TEAM'
    ? trans('board.won_team')
    : trans('board.won_solo')));

/**
 * The line under your own place, which depends on whose run ended the event.
 *
 * "That was the winning run" was printed for every finisher on a closed
 * event, so second place was congratulated on winning — on a STOP event, by
 * definition, by the run that had just beaten them.
 */
const finishSubtitle = computed(() => finishSubtitleFor(
    liveBoard.value.closed_at,
    myFinish.value?.rank,
    liveBoard.value.end_date,
));

/** 1st, 2nd, 3rd — then plain numbers, which is what a medal is for. */
function medal(rank) {
    return ['🥇', '🥈', '🥉'][rank - 1] ?? null;
}

/**
 * This player row's finish, or null while they are still walking.
 * Matched on team on a TEAM event and on user otherwise — the same either/or
 * the finish itself is recorded against.
 */
function finishFor(player) {
    const key = liveBoard.value.mode === 'TEAM' ? player.team_id : player.user_id;

    if (!key) return null;

    return liveFinishes.value.find((f) => (liveBoard.value.mode === 'TEAM' ? f.teamId : f.userId) === key) ?? null;
}

/**
 * Where a player row sits on the podium, so the sidebar can medal it — or
 * null while that place can still move.
 *
 * Having finished and having a place are two different facts, and this list
 * printed the second whenever the first was true. A competitor whose finish
 * is provisional is home; which place they came in is not settled until the
 * queue is clear of everyone who could still beat them, so the medal waits
 * and a flag stands in for it.
 */
function finishRankFor(player) {
    return settledPlace(finishFor(player));
}

// Everyone who got home sits on the last tile, so position alone cannot order them.
const rankedPlayers = computed(() => [...livePlayers.value].sort((a, b) => {
    const ra = finishFor(a)?.rank ?? Infinity;
    const rb = finishFor(b)?.rank ?? Infinity;

    return ra !== rb ? ra - rb : b.current_position - a.current_position;
}));
const showOtherPlayers = ref(false);

/**
 * Somebody reading the event rather than playing it.
 *
 * The toggle exists to keep your own marker findable in a crowd, so it only
 * means anything to somebody who has one. Without a player board every row
 * is an "other" player, which made the default state hide the entire board —
 * a spectator opened a live event and saw an empty grid with a button
 * offering to show them the players, which is the wrong way round. They
 * cannot join, so there is nothing to withhold: they get the full board and
 * no button.
 */
const isSpectator = computed(() => props.playerBoard === null);
const showingOthers = computed(() => isSpectator.value || showOtherPlayers.value);

// The tile the player last clicked (for inspection), separate from
// currentTile (where they actually are). Ported from the old Sidebar.vue's
// "Selected tile" panel — clicking a tile previews it, it does not toggle
// completion; only the current-position tile's own button in the sidebar
// can mark it complete, matching the old app (you complete tiles you've
// actually reached, not any tile you click).
const clickedTile = ref(null);

// The tapped tile's own dialog, and the payload it opens onto. Separate from
// `clickedTile` because the sidebar card keeps following every click while
// the dialog only exists under `lg` — see handleTileClick().
const detailTile = ref(null);
const showDetailModal = ref(false);
const detailLoading = ref(false);

/**
 * Why the dialog shows no claim form, or null when it shows one.
 *
 * A tile is claimed by standing on it, so every other tile is readable and
 * not claimable. Saying which of the three reasons applies is the difference
 * between a quiet dialog and one that looks broken.
 */
const detailClaimBlockedReason = computed(() => {
    const end = endOf(detailTile.value);

    if (end) return trans(`board.${end}_desc`);
    if (!props.playerBoard) return trans('board.detail_join_to_claim_tile');
    if (!canPlay.value) return trans('board.detail_event_not_live');
    if (detailTile.value?.position !== props.playerBoard.current_position) {
        return trans('board.detail_not_your_tile');
    }

    return null;
});

/**
 * Whether the viewport is narrow enough that the sidebar's tile card is no
 * longer beside the board. Matches the `lg:` the layout itself splits on.
 *
 * Set after mount, never during render — `matchMedia` does not exist on the
 * server. Same pattern as Bingo.vue's avatar sizing.
 */
const narrow = ref(false);
/**
 * Warm the dialog's chunk while the board is being read.
 *
 * It is loaded on demand, which was right while it was a claim dialog you
 * opened now and then. It is now the way a tile is read at all on a phone —
 * the connector net and the sidebar card are both gone at that width — and a
 * tap that does nothing for a second reads as a dead board.
 *
 * Idle rather than immediately: it must not compete with the first paint.
 */
function warmDialog() {
    const load = () => import('@/Components/TileClaimModal.vue');

    if (typeof window.requestIdleCallback === 'function') {
        window.requestIdleCallback(load);

        return;
    }

    setTimeout(load, 1000);
}


/** The live answer. `narrow` is the reactive copy the template reads. */
function isNarrow() {
    return window.matchMedia('(max-width: 1023px)').matches;
}

onMounted(() => {
    const query = window.matchMedia('(max-width: 1023px)');

    narrow.value = query.matches;
    query.addEventListener('change', (event) => (narrow.value = event.matches));

    warmDialog();

    // A 7x7 or 9x9 board is wider than a phone and scrolls sideways; start
    // that scroller on the player's own tile instead of its left edge.
    // Only sideways: scrollIntoView would also move the page.
    const tile = props.playerBoard && document.querySelector(`[data-tile-position="${props.playerBoard.current_position}"]`);
    const scroller = tile?.closest('[data-tile-scroller]');

    if (query.matches && scroller) {
        const offset = tile.getBoundingClientRect().left - scroller.getBoundingClientRect().left;

        scroller.scrollLeft += offset - (scroller.clientWidth - tile.offsetWidth) / 2;
    }
});

// Fed by PlayerBoardController::roll()'s 'last-roll' session flash (kept
// separate from the already-formatted 'board-save' toast text — see
// HandleInertiaRequests) — DiceRoller needs the raw number to pick a face.
const inertiaPage = usePage();
watch(
    () => inertiaPage.props?.flash?.lastRoll,
    (value) => {
        if (value !== null && value !== undefined) lastRoll.value = value;
    },
);

const GRID_CLASSES = { SIZE_5X5: 'grid-cols-5', SIZE_7X7: 'grid-cols-7', SIZE_9X9: 'grid-cols-9' };
const gridClass = computed(() => GRID_CLASSES[liveBoard.value.size] ?? GRID_CLASSES.SIZE_7X7);
const minWidthClass = computed(() => BOARD_MIN_WIDTH[liveBoard.value.size] ?? BOARD_MIN_WIDTH.SIZE_7X7);

const cols = computed(() => ({ SIZE_5X5: 5, SIZE_7X7: 7, SIZE_9X9: 9 }[liveBoard.value.size] ?? 7));
const tileCount = computed(() => BOARD_TILE_COUNT[liveBoard.value.size] ?? 49);

const quick = useQuickFill({
    kind: 'board',
    eventId: () => liveBoard.value.id,
    records: liveTiles,
    total: () => tileCount.value,
    reload: ['tiles', 'launchpad'],
});

const boardBox = ref(null);

const isPhone = usePhone();
const justPlaced = ref(null);
let justPlacedTimer;

const jumps = useJumpPlacement({
    box: boardBox,
    cols,
    total: tileCount,
    confirms: isPhone,
    place(from, type, target) {
        quick.save(from, { ...blankDraft(), type, target });
        quick.close({ force: true });
        justPlaced.value = from;
        clearTimeout(justPlacedTimer);
        justPlacedTimer = setTimeout(() => (justPlaced.value = null), 3000);
    },
});

const boardIsFull = computed(() => orderedTiles.value.every((t) => !isTileEmpty(t) || isJumpTile(t) || endOf(t)));

// Ported from the old Sidebar.vue's "your task" panel — shows the task
// (icon/title/description) for whichever real tile the player is currently
// standing on, plus the complete/uncomplete action. Distinct from clicking
// a tile directly in the grid: this is the always-visible "what do I do
// next" panel the old app had and this page was missing entirely.
const currentTile = computed(() => {
    if (!props.playerBoard) return null;
    return liveTiles.value.find((t) => t.position === props.playerBoard.current_position) ?? null;
});
const currentTileTitle = computed(() => currentTile.value?.title_override ?? currentTile.value?.task?.title ?? endName(currentTile.value) ?? trans('tile_editor.no_task'));
const currentTileCompleted = computed(() => !!currentTile.value && (props.playerBoard?.completedTileIds.includes(currentTile.value.id) ?? false));

// Whether this board makes you prove it — same setting bingo cards carry,
// read off the live event so a host flipping it mid-event reaches an open
// board through the stream.
const requiresApproval = computed(() => Boolean(liveBoard.value.requires_approval));

// This player's own claim on the tile they are standing on, whatever its
// state — see PlayerBoard.claims (keyed by tile id) in BoardController::show.
const currentClaim = computed(() => (
    currentTile.value ? (props.playerBoard?.claims?.[currentTile.value.id] ?? null) : null
));

/**
 * How far this player is toward a "do this N times" tile, keyed by tile id —
 * see BoardController::show. Theirs, not the board's, so it travels with
 * playerBoard rather than with the tiles the live channel pushes to everyone.
 */
function progressOn(tile) {
    return props.playerBoard?.progress?.[tile?.id] ?? 0;
}

const CLAIM_STATUS_ICON = { PENDING: 'i-lucide-clock', APPROVED: 'i-lucide-circle-check', REJECTED: 'i-lucide-circle-x' };
const CLAIM_STATUS_CLASS = { PENDING: 'text-warning', APPROVED: 'text-success', REJECTED: 'text-error' };
const claimStatusIcon = computed(() => CLAIM_STATUS_ICON[currentClaim.value?.status] ?? 'i-lucide-circle-dot');
const claimStatusClass = computed(() => CLAIM_STATUS_CLASS[currentClaim.value?.status] ?? 'text-muted');

/**
 * "View claim" on a tile a host has already approved goes to the review
 * flow instead of the claim dialog — the claim dialog's withdraw button is
 * refused there anyway (PlayerBoardController::toggleTile's
 * `already_reviewed` branch), and review() is the endpoint that can
 * actually flip it. A REJECTED claim is not redirected: the claimant can
 * still clear that one themselves to try again, so there is nothing here a
 * host needs to reach that the claim dialog does not already offer.
 */
function onViewClaim() {
    if (props.canEdit && currentClaim.value?.status === 'APPROVED' && requiresApproval.value) {
        tileReviewClaims.value = [{
            id: currentClaim.value.id,
            position: currentTile.value.position,
            label: currentTileTitle.value,
            iconUrl: currentTile.value.task?.icon_url,
            completedVia: currentClaim.value.completedVia,
            proofUrl: currentClaim.value.proofUrl,
            note: currentClaim.value.note,
            runeliteContext: currentClaim.value.runeliteContext,
            // What already happened, so the review dialog opens on the
            // verdict instead of a fresh Approve/Reject pair.
            status: currentClaim.value.status,
            reviewedByName: currentClaim.value.reviewedByName,
            reviewedAt: currentClaim.value.reviewedAt,
            reviewNote: currentClaim.value.reviewNote,
        }];
        tileReviewModalOpen.value = true;

        return;
    }

    showClaimModal.value = true;
}

/**
 * Whether the square you are standing on actually asks for anything.
 *
 * Tiles are created when somebody edits them, so most squares on a board have
 * no row at all — and a square with no task has nothing to complete.
 */
const currentTileHasTask = computed(() => Boolean(
    currentTile.value && (currentTile.value.task_id || currentTile.value.title_override),
));

/**
 * Rolling is the reward for finishing what you are standing on — but only
 * when there is something to finish.
 *
 * Gating on `currentTileCompleted` alone meant landing on an empty square
 * left you with no dice, no "mark as complete" button, and no way forward:
 * the board simply stopped. Reported as joining a board and seeing no way to
 * begin, which is what happens on tile 1 of any board whose first square is
 * empty — that is to say, nearly all of them.
 */
const canRoll = computed(() => !currentTileHasTask.value || currentTileCompleted.value);

// The task and the dice in one card — only while there is a task to do and a
// roll to earn. Otherwise the dice keep a card of their own.
const turnCard = computed(() => Boolean(props.playerBoard) && canPlayNow.value && !hasFinished.value && currentTileHasTask.value);

/**
 * What the sidebar card says while there is no board of your own yet, in the
 * order the states rule each other out: over, stopped, not started, no team,
 * joined-and-ready, not joined.
 */
const sidebarStateText = computed(() => {
    if (isEnded.value) return trans('events.ended_notice');
    if (isPaused.value) return trans('events.paused_notice');
    if (isUpcoming.value) return trans('events.not_started');
    if (! props.joined) return trans('events.join_hint');

    return needsTeam.value ? noTeamText.value : trans('board.get_started_desc');
});

// A team event is played per team, so somebody on none of the event's teams
// has nothing to play on — but plenty to read. Drives the notice above the
// board and the prompt on the join button, neither of which hides the event.
const needsTeam = computed(() => liveBoard.value.mode === 'TEAM' && ! props.hasTeam);

const noTeamText = computed(() => {
    if (props.teamEntry.hostAssigns) return trans('events.team_waiting_desc');

    return trans(props.teamEntry.choices.length ? 'events.team_choose_body' : 'board.no_team_desc');
});

const showTeamEntry = ref(false);

// Read off the live event rather than the initial prop, so a host pausing
// mid-game reaches an open board through the stream — the fingerprint carries
// paused_at (see SignalsEventEdits) and this is what it lands on.
const isPaused = computed(() => Boolean(liveBoard.value.paused_at));

// Same "ended outranks paused" rule EventTypeHeading already uses for its
// status badge (eventStatus() in Support/board.js) — the badge said "Ended"
// on this exact page while the dice/complete-tile controls stayed live,
// because they only ever checked isPaused. Ended events must refuse both.
const isEnded = computed(() => eventStatus(liveBoard.value) === 'ended');

const isDeleted = computed(() => eventStatus(liveBoard.value) === 'deleted');

// Same class of gap as isEnded's own comment above, a second time: the badge
// already says "Upcoming" for a board dated to start next month, but the
// dice and the tick-tile button worked anyway, because neither checked the
// start date at all. Reported directly from exactly that state.
const isUpcoming = computed(() => eventStatus(liveBoard.value) === 'upcoming');

/** The host's tools, in one menu — see EventManageMenu. */
const manageItems = computed(() => [
    ...(launchpadHidden.value ? [{ key: 'launchpad', label: trans('launchpad.show'), icon: 'i-lucide-rocket' }] : []),
    { key: 'edit', label: editMode.value ? trans('bingo.editing_tiles') : trans('bingo.edit_tiles'), icon: 'i-lucide-grid-2x2-plus', active: editMode.value },
    { key: 'tiles', label: trans(boardIsFull.value ? 'tile_list.open_full' : 'tile_list.open'), icon: boardIsFull.value ? 'i-lucide-list-ordered' : 'i-lucide-list-checks' },
    { key: 'settings', label: trans('board.event_settings'), icon: 'i-lucide-settings' },
    // Its own entry rather than "go to settings, then the last tab": where
    // an event stands — and pausing, ending or reopening it — is the thing a
    // host opens this menu for most often, and it was four clicks deep in a
    // tab called "Stop". Same panel either way; this one just lands on it.
    { key: 'status', label: trans('events.status_menu'), icon: statusIcon.value },
    ...(requiresApproval.value ? [{ key: 'review', label: trans('bingo.review_queue'), icon: 'i-lucide-gavel', badge: livePending.value.length }] : []),
]);

const moreItems = computed(() => [
    ...(otherPlayers.value.length > 0 && !isSpectator.value
        ? [{ key: 'players', label: showOtherPlayers.value ? trans('board.hide_players') : trans('board.show_players'), icon: 'i-lucide-map-pin' }]
        : []),
    ...(props.teamEntry.canChange ? [{ key: 'team', label: trans('events.team_change'), icon: 'i-lucide-users' }] : []),
    ...(props.joined ? [{ key: 'leave', label: trans('events.leave_event'), icon: 'i-lucide-log-out', color: 'error' }] : []),
]);

function onMore(key) {
    if (key === 'team') showTeamEntry.value = true;
    if (key === 'players') showOtherPlayers.value = ! showOtherPlayers.value;

    if (key === 'leave') {
        router.delete(`/events/${liveBoard.value.id}/join`, {
            preserveScroll: true,
            onError: (errors) => console.error(errors),
        });
    }
}

function onManage(key) {
    if (key === 'launchpad') saveLaunchpad({ hidden: false });
    if (key === 'edit') editMode.value = ! editMode.value;
    if (key === 'tiles') showTileList.value = true;
    if (key === 'settings') showSettingsModal.value = true;
    if (key === 'review') showReviewModal.value = true;

    // The same dialog, opened on the tab that was asked for. `settingsTab`
    // is read by BoardSettingsModal only when it opens, so setting it in the
    // same tick as `open` is enough.
    if (key === 'status') {
        settingsTab.value = 'danger';
        showSettingsModal.value = true;
    } else if (key === 'settings') {
        settingsTab.value = 'basics';
    }
}

/**
 * The menu row's icon reports the state rather than naming the action — a
 * host glancing at the menu can see that an event is paused without opening
 * anything.
 */
const statusIcon = computed(() => ({
    upcoming: 'i-lucide-clock',
    live: 'i-lucide-circle-play',
    paused: 'i-lucide-pause',
    ended: 'i-lucide-flag',
}[eventStatus(liveBoard.value)] ?? 'i-lucide-circle-play'));

const settingsTab = ref('basics');

const { local: launchpadState, load: loadLaunchpad, save: saveLaunchpad } = useLaunchpadState(props.board.id);
onMounted(loadLaunchpad);
const launchpadHidden = computed(() => Boolean(props.launchpad && launchpadState.value.hidden));

function openSettingsTab(tab) {
    settingsTab.value = tab;
    showSettingsModal.value = true;
}

// "Event settings" on the participants page links here with ?settings=<tab>.
onMounted(() => {
    const tab = takeQueryParam('settings');

    if (tab && props.canEdit) openSettingsTab(tab);
});

const clickedTileTitle = computed(() => clickedTile.value?.title_override ?? clickedTile.value?.task?.title ?? endName(clickedTile.value) ?? trans('tile_editor.no_task'));

// Ported from useBoardPage's otherPlayerStates/boardPlayerStates split — "me"
// is whichever row matches my user (SOLO) or my team (TEAM); everyone else
// only renders on the grid once the "show other players" toggle is on.
const authUser = computed(() => inertiaPage.props.auth?.user ?? null);
const isMyPlayerRow = (p) => (liveBoard.value.mode === 'TEAM' ? p.team_id === props.playerBoard?.team_id : p.user_id === authUser.value?.id);
const otherPlayers = computed(() => livePlayers.value.filter((p) => !isMyPlayerRow(p)));

/**
 * The pieces in motion. A roll is two motions: the walk the dice bought and,
 * if it lands on one, the ride that follows. Paced differently on purpose —
 * walking is the player's doing, the ride is the board's.
 */
const WALK_MS_PER_TILE = 300;
const HOP_MS_PER_RUNG = 105;
const SLIDE_MS_PER_UNIT = 11;
const SLIDE_MIN_MS = 420;
const LIFT_MS = 220;
const LAND_MS = 260;

/**
 * Every piece currently in motion, keyed by its player board id.
 *
 * A map rather than one piece, because a move no longer belongs only to the
 * person who rolled: the stream carries everybody's, and two people can be
 * walking at once on a busy board.
 */
const walkers = ref(new Map());

/** The viewer's own piece, which is the one the roll button drives. */
const walker = computed(() => walkers.value.get(props.playerBoard?.id) ?? null);

// Held back until the piece is home: on an open Finish the roll itself ends the run.
watch([celebrationPending, finishIsProvisional, aDialogIsOpen, rolling, walker], () => {
    if (celebrationPending.value && !finishIsProvisional.value && !aDialogIsOpen.value && !rolling.value && !walker.value) {
        celebrationPending.value = false;
        showCompleted.value = true;
        celebrate(authUser.value?.display, 'SNAKES_LADDERS');
    }
}, { immediate: true });

/** Every piece in motion, with the face to draw for it. */
const movingPieces = computed(() =>
    [...walkers.value.entries()].map(([id, at]) => {
        const player = livePlayers.value.find((p) => p.id === id);

        return {
            id,
            at,
            name: player ? playerName(player) : '',
            avatarUrl: player?.team?.icon_url ?? player?.team?.guild_icon_url ?? player?.user?.avatar_url ?? null,
        };
    }),
);

const prefersReducedMotion = () =>
    typeof window !== 'undefined' && window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;

const wait = (ms) => new Promise((resolve) => setTimeout(resolve, ms));

/** Ease the piece into and out of every leg, so it does not jerk at corners. */
const easeInOut = (t) => (t < 0.5 ? 2 * t * t : 1 - (-2 * t + 2) ** 2 / 2);

/**
 * Run a piece along a list of points over `duration`.
 *
 * `sizeAt` turns a slide into a step: swelling through the middle of a leg is
 * the only way to read as a hop on a board seen from directly above.
 */
function glide(id, points, duration, sizeAt = null) {
    return new Promise((resolve) => {
        if (points.length === 0) {
            resolve();

            return;
        }

        const start = performance.now();

        const frame = (now) => {
            const t = Math.min(1, (now - start) / duration);
            const at = easeInOut(t) * (points.length - 1);
            const i = Math.min(points.length - 1, Math.floor(at));
            const next = points[Math.min(points.length - 1, i + 1)];
            const f = at - i;

            place(id, {
                x: points[i].x + (next.x - points[i].x) * f,
                y: points[i].y + (next.y - points[i].y) * f,
                size: sizeAt ? sizeAt(t) : 1,
            });

            if (t < 1) {
                requestAnimationFrame(frame);
            } else {
                resolve();
            }
        };

        requestAnimationFrame(frame);
    });
}

/** Reassigns the map so Vue sees the change — a Map mutation is invisible. */
function place(id, at) {
    const next = new Map(walkers.value);

    if (at === null) {
        next.delete(id);
    } else {
        next.set(id, at);
    }

    walkers.value = next;
}

/** A step: a small bob, so a walk reads as footfalls rather than a drift. */
const stepSize = (t) => 1 + 0.1 * Math.sin(Math.PI * t);

/** A hop: a real one, because a ladder is climbed rung by rung. */
const hopSize = (t) => 1 + 0.34 * Math.sin(Math.PI * t);

/** Where a tile's avatar stack sits, which is where a piece rests. */
function restingSpot(position) {
    const n = cols.value;
    const centre = tileCenter(position, n);
    const cell = 100 / n;

    return { centre, corner: { x: centre.x + cell * 0.3, y: centre.y + cell * 0.3 } };
}

/** The size a resting marker is drawn at, relative to the moving piece. */
const RESTING_SIZE = 0.42;

/** Stand up off the tile before setting off — the mirror of land(). */
async function lift(id, position) {
    const { centre, corner } = restingSpot(position);

    place(id, { ...corner, size: RESTING_SIZE });
    await glide(id, [corner, centre], LIFT_MS, (t) => RESTING_SIZE + (1 - RESTING_SIZE) * t);
}

/**
 * Settle onto the destination: shrink into the corner where the tile's marker
 * stack sits, so the piece becomes the marker rather than swapping with it.
 */
async function land(id, position) {
    const { centre, corner } = restingSpot(position);

    await glide(id, [centre, corner], LAND_MS, (t) => 1 - (1 - RESTING_SIZE) * t);
}

/**
 * Walk the dice, then ride whatever was waiting.
 *
 * Driven by what the server flashed back, not by arithmetic repeated here.
 * Where a roll lands and where a snake then sends you is the one thing the
 * board must not get wrong twice — and the first version of this did re-derive
 * it in the browser, which was both a second source of truth and, as it turned
 * out, quietly broken.
 */
/**
 * One token per piece. A second roll landing mid-animation would otherwise run
 * two loops over the same piece; each run stands down once a newer one exists.
 */
/** The two animation switches, from the account's display preferences. */
const ownAnimationOn = computed(() => authUser.value?.display?.animate_own_moves ?? true);
const othersAnimationOn = computed(() => authUser.value?.display?.animate_other_moves ?? true);

/**
 * Whether the OS preference may be overruled, and only because somebody said
 * so on the settings page. Off unless asked for: the browser is reporting a
 * choice its owner made, and a site that ignores that by default has decided
 * it knows better.
 */
const playWhenReduced = computed(() => authUser.value?.display?.play_when_reduced_motion ?? false);

/** Reduced motion wins, unless this account has overridden it. */
const motionAllowed = () => !prefersReducedMotion() || playWhenReduced.value;

const moveTokens = new Map();

/**
 * The newest move sequence already accounted for, per piece. Seeded on first
 * render, or the first stream tick replays everyone's last roll.
 */
const seenMoves = new Map();

async function playMove(id, { from, landed, to, jump }) {
    if (!motionAllowed()) {
        return;
    }

    const token = (moveTokens.get(id) ?? 0) + 1;
    moveTokens.set(id, token);
    const current = () => moveTokens.get(id) === token;

    const n = cols.value;
    const cell = 100 / n;

    await lift(id, from);

    if (!current()) {
        return;
    }

    for (let position = from + 1; position <= landed && current(); position++) {
        // eslint-disable-next-line no-await-in-loop -- a walk is sequential
        await glide(id, [tileCenter(position - 1, n), tileCenter(position, n)], WALK_MS_PER_TILE, stepSize);
    }

    if (jump && current()) {
        const points = travelPath(landed, to, n, jump === 'snake' ? 'SNAKE' : 'LADDER');
        const length = points.reduce(
            (sum, p, i) => (i === 0 ? 0 : sum + Math.hypot(p.x - points[i - 1].x, p.y - points[i - 1].y)),
            0,
        );

        if (jump === 'snake') {
            // A slide, in one motion. Nobody takes steps down a snake.
            await glide(id, points, Math.max(SLIDE_MIN_MS, length * SLIDE_MS_PER_UNIT), stepSize);
        } else {
            // Rung by rung. Spaced the same way the ladder's own rungs are, so
            // the piece lands on them rather than passing over them — one long
            // glide up a ladder was the one part of this that looked like a
            // line being drawn instead of somebody climbing.
            const hops = Math.max(2, Math.round(length / (cell * 0.42)));

            for (let i = 1; i <= hops && current(); i++) {
                const at = (k) => points[Math.min(points.length - 1, Math.round(((points.length - 1) * k) / hops))];

                // eslint-disable-next-line no-await-in-loop -- a climb is sequential
                await glide(id, [at(i - 1), at(i)], HOP_MS_PER_RUNG, hopSize);
            }
        }
    }

    if (!current()) {
        return;
    }

    await wait(120);
    await land(id, to);

    // Only the run that is still current clears the piece — otherwise a
    // superseded one wipes the walker out from under its replacement.
    if (current()) {
        place(id, null);
    }
}

/**
 * Play everybody else's moves off the live stream — without this the animation
 * belongs only to whoever rolled, and every other viewer sees a teleport.
 *
 * Driven by the sequence number, not the position: two rolls can finish on the
 * same tile, and that is the move most worth watching.
 */
watch(
    () => livePlayers.value.map((p) => `${p.id}:${p.move_seq ?? 0}`).join(','),
    () => {
        for (const player of livePlayers.value) {
            const seq = player.move_seq ?? 0;
            const seen = seenMoves.get(player.id);

            seenMoves.set(player.id, seq);

            // First sight of a piece is a baseline, not a move — otherwise
            // opening the page replays whatever everyone did last.
            if (seen === undefined || seq <= seen || player.last_move_from === null) {
                continue;
            }

            const route = liveRoutes.value?.[player.id] ?? [];
            if (liveRoutes.value && (!route.length || route[route.length - 1].seq < seq)) {
                liveRoutes.value = { ...liveRoutes.value, [player.id]: [...route, moveFromStream(player)] };
            }

            if (isMyPlayerRow(player) ? !ownAnimationOn.value : !othersAnimationOn.value) {
                continue;
            }

            playMove(player.id, {
                from: player.last_move_from,
                landed: player.last_move_landed,
                to: player.current_position,
                jump: player.last_move_jump,
            });
        }
    },
    { immediate: true },
);

// Local development only: drive the animation without a round trip.
if (typeof window !== 'undefined' && props.canForceRoll) {
    window.__boardPlayMove = (move) => playMove(props.playerBoard?.id ?? 'dev', move);
}

function playersOnTile(position) {
    // Nobody's piece while editing: the tiles are being rewritten, and a stack
    // of avatars on a tile you are about to change is noise about a game that
    // is paused for the moment.
    if (editMode.value) {
        return [];
    }

    return livePlayers.value
        .filter((p) => !replay.active.value || !replay.only.value.length || replay.only.value.includes(p.id))
        .filter((p) => replay.active.value || isMyPlayerRow(p) || showingOthers.value || pieceId(p) === spotlight.value?.id)
        .filter((p) => (replay.active.value ? replayPositions.value[p.id] ?? p.current_position : p.current_position) === position)
        // A piece that is walking is drawn by the walker instead, so it is
        // not also sitting on the tile it is leaving.
        .filter((p) => !walkers.value.has(p.id))
        .map((p) => ({
            id: pieceId(p),
            // Falls through to the deleted-player label rather than a hardcoded
            // 'Player': a board keeps the space somebody occupied after
            // they close their account, and an unlabelled row reads as a bug.
            name: playerName(p),
            avatarUrl: p.team?.icon_url ?? p.team?.guild_icon_url ?? p.user?.avatar_url ?? null,
        }));
}

function pieceId(p) {
    return p.team?.id ?? p.user_id;
}

/**
 * The leaderboard row being pointed at: its piece and tile stand out and the
 * rest of the board steps back. Shown even with other players hidden, since
 * "where is this team?" is the question being asked.
 */
const spotlightId = ref(null);

// A clicked leaderboard row keeps its spotlight and shows its route until it
// is closed; hovering another row previews that one meanwhile. By row id, not
// piece id: on an anonymous board every piece id is null.
const pinnedRowId = ref(null);
const showAllPlayers = ref(false);
const hoveredRowId = ref(null);
const routeStepSeq = ref(null);

const routeOf = (row) => (row ? liveRoutes.value?.[row.id] ?? [] : []);
const hasRoute = (row) => (row?.move_seq ?? 0) > 0;
let routesRequested = false;

watch([hoveredRowId, pinnedRowId], () => {
    if (routesRequested || (!hoveredRowId.value && !pinnedRowId.value)) return;
    routesRequested = true;
    router.reload({ only: ['routes'], preserveUrl: true, onError: () => (routesRequested = false) });
});
const routedPlayers = computed(() => livePlayers.value.filter(hasRoute));
// The progress page links here with ?route=<player board id>.
onMounted(() => {
    pinnedRowId.value = new URL(window.location.href).searchParams.get('route');
});

const pinnedRow = computed(() => livePlayers.value.find((row) => row.id === pinnedRowId.value) ?? null);
const pinnedMoves = computed(() => routeOf(pinnedRow.value));
const routeRow = computed(() => livePlayers.value.find((row) => row.id === (hoveredRowId.value ?? pinnedRowId.value)) ?? null);
const routeMoves = computed(() => routeOf(routeRow.value));

function togglePinned(row) {
    if (!hasRoute(row)) return;
    pinnedRowId.value = pinnedRowId.value === row.id ? null : row.id;
}

function cyclePinned(step) {
    const list = routedPlayers.value;
    const at = list.findIndex((row) => row.id === pinnedRowId.value);
    pinnedRowId.value = list[(at + step + list.length) % list.length].id;
}

// Piece positions while a finished event is replayed, keyed by player board id.
const replayPositions = ref({});
const { summary, isOpen: summaryOpen, loading: summaryLoading, load: loadSummary, show: showSummary } = useEventSummary(props);
const replayStage = ref(null);
const canReplay = computed(() => isEnded.value && routedPlayers.value.length > 0);

const replay = useReplay({
    stepMs: 1400,
    keyOf: (step) => step.playerId,
    onStep: (step) => {
        replayPositions.value = { ...replayPositions.value, [step.playerId]: step.to };
        playMove(step.playerId, step);
    },
    onSeek: (count) => {
        for (const id of walkers.value.keys()) moveTokens.set(id, (moveTokens.get(id) ?? 0) + 1);
        walkers.value = new Map();

        const positions = {};
        for (const step of replay.steps.value) positions[step.playerId] ??= step.from;
        for (const step of replay.steps.value.slice(0, count)) positions[step.playerId] = step.to;
        replayPositions.value = positions;
    },
    onEnd: showSummary,
});

const replayColor = (id) => {
    const at = routedPlayers.value.findIndex((row) => row.id === id);

    return at < 0 ? null : trailColor(at);
};

const replayPeople = computed(() => routedPlayers.value.map((p) => ({
    id: p.id,
    name: playerName(p),
    avatarUrl: p.team?.icon_url ?? p.team?.guild_icon_url ?? p.user?.avatar_url ?? null,
    color: replayColor(p.id),
})));

const replayTrails = computed(() => {
    if (!replay.active.value) return [];

    const byPlayer = new Map();
    for (const step of replay.steps.value.slice(0, replay.index.value)) {
        if (!byPlayer.has(step.playerId)) byPlayer.set(step.playerId, []);
        byPlayer.get(step.playerId).push(step);
    }

    return [...byPlayer].map(([id, moves]) => ({ id, color: replayColor(id), moves }));
});

function closeReplay() {
    replay.close();
    for (const id of walkers.value.keys()) moveTokens.set(id, (moveTokens.get(id) ?? 0) + 1);
    walkers.value = new Map();
    replayPositions.value = {};
}

function watchReplay() {
    startReplay();
    replayStage.value?.scrollIntoView({ behavior: 'smooth', block: 'start' });
}

function startReplay() {
    pinnedRowId.value = null;

    const begin = () => {
        const steps = Object.entries(liveRoutes.value ?? {})
            .flatMap(([playerId, moves]) => moves.map((move) => ({ ...move, playerId })))
            .sort((a, b) => (a.at ?? '').localeCompare(b.at ?? '') || a.seq - b.seq);

        replay.start(steps);
    };

    if (liveRoutes.value) {
        begin();

        return;
    }

    routesRequested = true;
    router.reload({
        only: ['routes'],
        preserveUrl: true,
        onSuccess: () => {
            liveRoutes.value = { ...props.routes };
            begin();
        },
        onError: (errors) => {
            routesRequested = false;
            console.error(errors);
        },
    });
}

// A selected tile holds the same effect until another is picked or its card
// is closed; pointing at a row takes over while the pointer is there.
const spotlight = computed(() => {
    if (replay.active.value) return null;

    const p = livePlayers.value.find((row) => pieceId(row) === spotlightId.value) ?? (spotlightId.value === null ? pinnedRow.value : null);

    if (p) return { id: pieceId(p), position: p.current_position };

    if (clickedTile.value && !editMode.value && clickedTile.value.position !== props.playerBoard?.current_position) {
        return { id: null, position: clickedTile.value.position };
    }

    return null;
});

// Unlike playersOnTile(), ignores the show-other-players toggle and walking pieces.
function standingOn(position) {
    return livePlayers.value
        .filter((p) => p.current_position === position)
        .map((p) => ({
            id: p.team?.id ?? p.user_id,
            name: playerName(p),
            avatarUrl: p.team?.icon_url ?? p.team?.guild_icon_url ?? p.user?.avatar_url ?? null,
            isYou: isMyPlayerRow(p),
        }))
        .sort((a, b) => Number(b.isYou) - Number(a.isYou));
}

// Ported from the old GameBoard.vue's orderedTiles: a board doesn't get a
// full grid of Tile rows created on creation — only positions someone has
// actually configured exist. Missing positions render as NORMAL placeholder
// tiles (matching the old "empty-{position}" convention) so the grid is
// always complete regardless of how many tiles have been set up. Displayed
// in boustrophedon (snake) order — row 0 at the bottom-left, alternating
// direction per row — the actual Snakes & Ladders board numbering, not a
// plain reading order.
const orderedTiles = computed(() => {
    const n = cols.value;
    const tileMap = new Map(liveTiles.value.map((t) => [t.position, t]));
    const result = [];

    for (let row = n - 1; row >= 0; row--) {
        const leftToRight = row % 2 === 0;
        for (let col = 0; col < n; col++) {
            const adjustedCol = leftToRight ? col : n - 1 - col;
            const position = row * n + adjustedCol;
            if (position >= tileCount.value) continue;
            result.push(tileMap.get(position) ?? { id: null, position, type: 'NORMAL', target_position: null, task: null, title_override: null });
        }
    }

    return result;
});

// The shapes are built here rather than in the template, so a board with a
// dozen connectors walks its tiles once per change instead of once per render
// — and both overlay layers read the same computed array.
//
// The live copy, so a ladder moved mid-event redraws on every open board
// rather than only after a reload.
const snakeLadderConnections = computed(() => {
    const n = cols.value;

    return liveTiles.value
        .filter((t) => (t.type === 'SNAKE' || t.type === 'LADDER') && t.target_position !== null)
        // Being moved: the preview stands in for it.
        .filter((t) => t.position !== jumps.active?.from)
        .map((t) => {
            // Null for a tile pointing at itself — bad data rather than a
            // connector, and there is no shape to draw for it.
            const conn = connection(t.position, t.target_position, n);

            if (conn === null) {
                return null;
            }

            return {
                // Position, not index: a stable key across a tile being
                // added or removed.
                key: `${t.type}-${t.position}`,
                type: t.type,
                // A jump along a row gets a bridge instead of a ladder —
                // see isSameRow() for why that case is different in kind.
                parts: jumpParts(t.type, conn, isSameRow(t.position, t.target_position, n)),
                // The two tiles this connector belongs to. The top pass clips
                // itself to them, which is what lets its ends come out over
                // the grid while the rest of it stays behind.
                ends: endTiles(t.position, t.target_position, n),
                // Which tiles light this connector up when pointed at.
                tiles: [t.position, t.target_position],
                // Where you get on. Kept on the shape so the overlay can dim
                // what is behind you without the shapes being rebuilt every
                // time somebody moves.
                from: t.position,
            };
        })
        .filter(Boolean);
});

/**
 * The connector being pointed at. Either end lights the whole thing: the
 * question asked of a snake is always about the other tile. Mouse and
 * keyboard only: a tap focuses the tile, and the dialog hands focus back on
 * close, which kept both ends lit after it was gone.
 */
const activeConnector = ref(null);

const connectorByTile = computed(() => {
    const map = new Map();

    for (const conn of snakeLadderConnections.value) {
        for (const position of conn.tiles) {
            map.set(position, conn.key);
        }
    }

    return map;
});

function highlightConnector(tile) {
    activeConnector.value = connectorByTile.value.get(tile.position) ?? null;
}

function clearConnector() {
    activeConnector.value = null;
}

/** True for both ends of whichever connector is lit. */
function isLinkedTile(tile) {
    return activeConnector.value !== null && connectorByTile.value.get(tile.position) === activeConnector.value;
}

// Ported 1:1 from the old BoardTile.vue's tileClass computed: an unconfigured
// tile (no task, no title_override — includes the "not created yet"
// placeholder from orderedTiles) is "empty"; everything else gets a light
// primary tint. Outline-only (no background fill) for snake/ladder/current —
// .board-tile--snake/--ladder/--current in resources/css/app.css — plus
// --past for grayed-out already-passed tiles. This replaces an earlier
// version that improvised its own bg-tint palette instead of using the CSS
// classes that were already sitting there unused.
function isTileEmpty(tile) {
    return !tile.task && !tile.title_override;
}

/**
 * A snake or a ladder — a move rather than a thing to do.
 *
 * Kept separate from isTileEmpty(): both are true of the same tile, and they
 * mean opposite things. Empty is a hole a host still has to fill; a jump is
 * finished, and having no task is the whole point of it.
 */
function isJumpTile(tile) {
    return tile.type === 'SNAKE' || tile.type === 'LADDER';
}

/** See openEnd(). */
function endOf(tile) {
    return tile ? openEnd(tile, tileCount.value) : null;
}

function endName(tile) {
    const end = endOf(tile);

    return end ? trans(`board.${end}`) : null;
}

function tileTitle(tile) {
    return tile.title_override ?? tile.task?.title ?? null;
}

// Whether the bottom rail is there, so the tile can keep its content and its
// player markers clear of it — see RequirementRail.
function hasRequirement(tile) {
    return tile.required_count > 1 || tile.min_quantity > 1;
}

// What hovering or focusing the tile says. The rail prints two numbers and no
// units; this is where they are spelled out, in the same words the claim
// dialog uses.
function tileHint(tile) {
    const name = tileTitle(tile) ?? endName(tile) ?? trans('board.tile', { n: tile.position + 1 });

    const notices = [
        tile.required_count > 1
            ? trans('common.progress_notice', { done: progressOn(tile), total: tile.required_count })
            : null,
        tile.min_quantity > 1 ? trans('common.min_quantity_notice', { n: tile.min_quantity }) : null,
    ].filter(Boolean);

    return [name, ...notices].join('. ');
}

function isTileCompleted(tile) {
    return props.playerBoard?.completedTileIds.includes(tile.id) ?? false;
}

function isCurrentTile(tile) {
    const current = props.playerBoard?.current_position;

    return current !== undefined && current !== null && tile.position === current;
}

function tileClasses(tile) {
    const current = props.playerBoard?.current_position;

    // The ground the connector shows through: 90% under a task so its title
    // stays legible, 80% on an empty tile so a snake behind it still reads.
    const ground = isTileEmpty(tile)
        ? 'bg-stone-200/80 dark:bg-stone-800/80'
        : 'bg-stone-100/90 dark:bg-stone-800/90';

    const classes = ['board-tile', ground, 'backdrop-blur-[2px]'];

    if (tile.type === 'SNAKE') classes.push('board-tile--snake');
    if (tile.type === 'LADDER') classes.push('board-tile--ladder');

    if (current !== undefined && current !== null && tile.id !== null) {
        if (tile.position === current) classes.push('board-tile--current');
        else if (tile.position < current) classes.push('board-tile--past');
    }

    if (isTileCompleted(tile)) classes.push('board-tile--completed');

    if (isLinkedTile(tile)) classes.push('board-tile--linked');

    if (spotlight.value?.position === tile.position) classes.push('board-tile--spotlit');

    if (jumps.canLand(tile.position)) classes.push('board-tile--landable');

    if ([quick.position, jumps.active?.from, jumps.active?.over].includes(tile.position)) classes.push('board-tile--filling');

    return classes;
}

const offersEditing = computed(() => props.canEdit && !replay.active.value && !isEnded.value);

const openConnector = computed(() => {
    const position = quick.position ?? (showDetailModal.value ? detailTile.value?.position : justPlaced.value);

    return snakeLadderConnections.value.find((connector) => connector.from === position) ?? null;
});

const offersQuickFill = computed(() => props.quickFill && !replay.active.value && !isEnded.value);

/** An empty tile has nothing to show a host, so a click on one fills it. */
function opensQuickFill(tile) {
    return offersQuickFill.value && isTileEmpty(tile) && !isJumpTile(tile);
}

function onTileContextMenu(event, tile) {
    if (!opensQuickFill(tile)) {
        tileMenuTarget.value = tile;

        return;
    }

    event.preventDefault();
    event.stopPropagation();
    quick.open(tile.position);
}

/** The one way into the tile editor: the board, and the tile's own menu. */
function openTileEditor(tile) {
    if (props.quickFill) {
        quick.open(tile.position);

        return;
    }

    editingTile.value = tile;
    tileEditOpen.value = true;
}

function editFromDetail(tile) {
    showDetailModal.value = false;
    showClaimModal.value = false;
    setTimeout(() => openTileEditor(tile), DETAIL_CLOSES_IN);
}

// Ported from useBoardPage's handleTileClick: in edit mode a click opens the
// tile editor (including on an unconfigured tile — that's how you configure
// one); otherwise it selects the tile for the sidebar's "Selected tile"
// preview. It does NOT toggle completion — see the clickedTile declaration
// above for why that's deliberate, not a missing feature.
function handleTileClick(tile) {
    if (jumps.active) {
        jumps.choose(tile.position);

        return;
    }

    if (opensQuickFill(tile)) {
        quick.open(tile.position);

        return;
    }

    if (editMode.value) {
        if (!props.canEdit) return;
        openTileEditor(tile);
        return;
    }
    // Under `lg` the sidebar card sits below the whole board, so the dialog
    // answers instead. Selecting the tile as well would leave its spotlight
    // on the board after the dialog closes, with the only way out a close
    // button far down the page. `isNarrow()` rather than `narrow`: the ref is
    // seeded in onMounted, and the first tap can land before that.
    if (isNarrow()) {
        clickedTile.value = null;
        openTileDetail(tile);

        return;
    }

    clickedTile.value = tile;
}

/**
 * The tapped tile's dialog: what it asks for, who has it, how far everyone
 * is, and the claim form only when this is the tile you are standing on.
 *
 * Fetched per tile rather than shipped with the page — see
 * BoardController::tileDetail(). `preserveUrl` keeps `?tile=` out of the
 * address bar: it is how the dialog asks, not where the reader is.
 */
function openTileDetail(tile) {
    detailTile.value = tile;
    showDetailModal.value = true;
    detailLoading.value = true;

    router.reload({
        only: ['tileDetail'],
        data: { tile: tile.position },
        preserveUrl: true,
        onFinish: () => (detailLoading.value = false),
    });
}

// Only once it is the tile actually being asked about — a payload still in
// flight for the previous tile would put the wrong faces on this one.
function detailFor(tile) {
    return props.tileDetail?.position === tile?.position ? props.tileDetail : null;
}

function roll(force = null) {
    rolling.value = true;

    router.post(
        `/events/${liveBoard.value.id}/roll`,
        force ? { force } : {},
        {
            preserveScroll: true,
            onFinish: () => (rolling.value = false),
            // The page Inertia hands the callback, not usePage() — that one
            // is read too early here and comes back with the previous visit's
            // flash, which is how this silently animated nothing at all.
            onSuccess: (page) => {
                const move = page?.props?.flash?.lastMove;

                if (move && props.playerBoard) {
                    // Remembered so the same move arriving on the stream a
                    // moment later is not walked a second time.
                    seenMoves.set(props.playerBoard.id, move.seq);

                    if (ownAnimationOn.value) {
                        playMove(props.playerBoard.id, move);
                    }
                }
            },
        },
    );
}

// Ported from the old useBoardPage's onCompleteTile.
//
// Called "bingo" until 2026-08-20, which was a misnomer waiting to collide:
// this fires on finishing a Snakes & Ladders board, and BINGO is becoming
// a separate event type with its own line/full-board rules (ROADMAP phase 5).
//
// Whether the run is over is no longer decided here. It used to be: this
// compared the ticked tile's position against the tile count and popped the
// celebration itself, which was wrong in three ways at once — a refresh
// erased it, nobody else was ever told, and on a board that reviews claims
// it congratulated the player before the host had seen the proof. The server
// stamps the finish (EventFinishService) and `myFinish` comes back with the
// visit; the watch below is what celebrates.
function toggleTile(tile) {
    router.post(`/events/${liveBoard.value.id}/tiles/${tile.id}/toggle`, currentTileCompleted.value ? { withdraw: true } : { claim: true }, {
        preserveScroll: true,
    });
}
</script>
