<template>
    <event-seo-head :event="liveEvent" />

    <u-main>
        <u-page>
            <u-container class="py-8 sm:py-12">
                <u-breadcrumb :items="breadcrumbs" class="mb-4" />

                <deleted-event-notice v-if="liveEvent.deleted_at" :event="liveEvent" class="mb-6" />

                <event-page-header>
                    <event-type-heading
                        :event="liveEvent"
                        :streaming="streaming"
                        :stale="stale"
                        :share-visits="shareVisits"
                    >
                        <template #meta>
                            <span class="inline-flex items-center gap-1.5" :title="$t('bingo.size_hint')">
                                <u-icon name="i-lucide-grid-3x3" class="size-4 shrink-0" />
                                {{ $t('bingo.size_option', { size: liveCard.size }) }}
                            </span>
                            <span
                                class="inline-flex items-center gap-1.5"
                                :title="$t(winKey + '_hint')"
                            >
                                <u-icon name="i-lucide-trophy" class="size-4 shrink-0" />
                                {{ $t(winKey) }}
                            </span>
                        </template>
                    </event-type-heading>

                    <template #actions>
                        <span class="text-sm text-muted">
                            {{ $t('bingo.squares_done', { done: completed.length, total: squares.length }) }}
                        </span>

                        <u-button
                            :href="`/events/${liveEvent.id}/participants`"
                            color="neutral"
                            variant="outline"
                            size="sm"
                            icon="i-lucide-users-round"
                            :label="$t('participants.open')"
                        />

                        <!-- Bingo had no way of saying you were playing at
                             all: taking part was inferred from having claimed
                             a square, so an empty card meant an empty event. -->
                        <join-event-button v-if="!joined && !needsInvite && !isPaused && status !== 'ended' && status !== 'deleted'" :event-id="liveEvent.id" :needs-team="needsTeam" :teams="teamOptions" :entry="teamEntry" :quiet="canEdit" size="sm" />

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
                            v-if="summarised && !hasSettledWinner(liveFinishes)"
                            color="neutral"
                            variant="outline"
                            size="sm"
                            icon="i-lucide-scroll-text"
                            :label="$t('events.summary_title')"
                            :loading="summaryLoading"
                            @click="showSummary"
                        />
                        <share-event-button v-if="status !== 'deleted'" :event="liveEvent" :visits="shareVisits" class="hidden lg:inline-flex" />
                        <event-manage-menu v-if="canEdit" :items="manageItems" @select="onManage" />
                        <event-more-menu v-if="joined" :items="moreItems" @select="onMore" />
                    </template>
                </event-page-header>

                <!-- Full page width, not the heading's half: these are
                     page-wide news and used to stop where the action bar
                     began. -->
                <event-notices
                    :event="liveEvent"
                    :finishes="liveFinishes"
                    :can-edit="canEdit"
                    :viewing-as-admin="viewingAsAdmin"
                    :admin-edit-url="adminEditUrl"
                    :webhook-failed-at="webhookFailedAt"
                    :replayable="canReplay"
                    :summarised="summarised"
                    :summary-loading="summaryLoading"
                    :load-summary="loadSummary"
                    @replay="watchReplay"
                    @summary="showSummary"
                    class="mb-6"
                />

                <client-only>
                    <event-summary-modal v-if="summary" v-model:open="summaryOpen" :summary="summary" />
                </client-only>

                <client-only>
                    <event-launchpad v-if="launchpad" :event="liveEvent" :launchpad="launchpad" class="mb-6" @settings="openSettingsTab" />
                </client-only>

                <div v-if="reviewQueue.length" class="hidden sm:block mb-6">
                    <review-queue-bar :claims="reviewQueue" @open="showReviewModal = true" />
                </div>

                <!-- The way in, for a listed invite-only event. Since
                     2026-08-31 such an event opens for everyone, so it no
                     longer renders Boards/AccessGate — and the code field
                     lived there. Directly under the header, because it is the
                     first thing a reader without access needs. -->
                <invite-code-card v-if="needsInvite && status !== 'ended'" :event-id="event.id" class="mb-6" />

                <!-- A rejected claim used to explain itself only in the
                     square's `title` attribute — invisible on touch, and a
                     hover away from being missed anywhere else. It is the
                     one thing on this page a player has to read, so it says
                     itself, and steps through the rest when there are
                     several. -->
                <u-alert
                    v-if="visibleRejection"
                    :key="visibleRejection.position"
                    icon="i-lucide-circle-x"
                    color="error"
                    variant="subtle"
                    class="mb-6"
                    :title="$t('bingo.rejected_title', { square: visibleRejection.label })"
                    :description="visibleRejection.reviewNote || $t('bingo.rejected_no_reason')"
                    :close="true"
                    @update:open="dismissRejection"
                >
                    <template v-if="rejections.length > 1" #actions>
                        <div class="flex items-center gap-1">
                            <u-button
                                icon="i-lucide-chevron-left"
                                size="xs"
                                color="error"
                                variant="ghost"
                                :disabled="rejectionIndex === 0"
                                :aria-label="$t('bingo.rejected_previous')"
                                @click="rejectionIndex--"
                            />
                            <span class="text-xs tabular-nums text-error/90">
                                {{ rejectionIndex + 1 }} / {{ rejections.length }}
                            </span>
                            <u-button
                                icon="i-lucide-chevron-right"
                                size="xs"
                                color="error"
                                variant="ghost"
                                :disabled="rejectionIndex >= rejections.length - 1"
                                :aria-label="$t('bingo.rejected_next')"
                                @click="rejectionIndex++"
                            />
                        </div>
                    </template>
                </u-alert>

                <!-- Which place, not just that you won. On a card that
                     keeps running after the first win — the default — "you
                     won" said the same thing to the team that got there
                     first and to the one that got there fourth. -->
                <transition
                    enter-active-class="motion-safe:transition motion-safe:duration-500 motion-safe:ease-out"
                    enter-from-class="motion-safe:opacity-0 motion-safe:scale-95 motion-safe:-translate-y-2"
                >
                    <u-alert
                        v-if="hasWon"
                        icon="i-lucide-party-popper"
                        color="success"
                        variant="subtle"
                        class="mb-6"
                        :title="finishTitle"
                        :description="finishDescription"
                    />
                </transition>

                <!-- A TEAM event where you are on no assigned team: you can
                     look, but a claim would score against nobody. -->
                <u-alert
                    v-if="!hasWon && !canPlay && !canEdit && joined && liveEvent.mode === 'TEAM'"
                    icon="i-lucide-users"
                    color="warning"
                    variant="subtle"
                    class="mb-6"
                    :title="$t(teamEntry.hostAssigns ? 'events.team_waiting_title' : 'bingo.no_team')"
                    :description="teamEntry.hostAssigns ? $t('events.team_waiting_desc') : undefined"
                    :actions="teamEntry.choices.length ? [{ label: $t('events.choose_team'), color: 'neutral', variant: 'outline', onClick: () => (showTeamEntry = true) }] : undefined"
                />

                <!-- Closing the list right after creating the event left a
                     blank card with nothing pointing back to it. -->
                <div
                    v-if="canEdit && status !== 'ended' && emptySquares > 0"
                    class="mb-6 flex flex-col sm:flex-row sm:items-center gap-3 rounded-lg ring ring-primary/60 bg-primary/5 p-4"
                >
                    <u-icon name="i-lucide-grid-3x3" class="hidden sm:block size-6 text-primary shrink-0" />
                    <div class="flex-1 min-w-0">
                        <p class="font-semibold text-highlighted">
                            {{ emptySquares === squares.length
                                ? $t('bingo.setup_empty_title')
                                : $t('bingo.setup_partial_title', { count: emptySquares, total: squares.length }) }}
                        </p>
                        <p class="text-sm text-muted">{{ $t('bingo.setup_desc') }}</p>
                    </div>
                    <div class="flex flex-wrap gap-2 shrink-0">
                        <u-button
                            icon="i-lucide-dices"
                            :loading="rollingCard"
                            :label="emptySquares === squares.length ? $t('tile_list.start_random_title') : $t('tile_list.fill_empty')"
                            @click="rollCard"
                        />
                        <u-button
                            color="neutral"
                            variant="outline"
                            icon="i-lucide-list-ordered"
                            :label="$t('tile_list.title')"
                            @click="showTileList = true"
                        />
                    </div>
                </div>

                <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 items-start">
                    <div ref="replayStage" class="scroll-mt-20 lg:col-span-2">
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
                                :people="orderableRows"
                                :only="replay.only.value"
                                @close="replay.close"
                                @follow="replay.toggleOnly"
                                @follow-all="replay.setOnly([])"
                            />
                        </client-only>
                        <!-- The "click a square" line moved into the
                             Information card on the right, next to the rules
                             it belongs with. It sat above the grid, which
                             pushed the board a line out of alignment with the
                             cards beside it for the sake of a sentence read
                             once.
                             The editing notice stays: that one is about a
                             mode you are currently in, and belongs where the
                             mode is. -->
                        <!-- The board's surface, notice and edit ring: the
                             same component, no props that let the two drift.
                             The card used to carry a box, a ring and a line of
                             small text of its own, so the same mode looked
                             different depending on which event you opened. -->
                        <tile-surface
                            :editing="editing"
                            :label="$t('bingo.editing_squares_notice')"
                            @done="editing = false"
                        >
                        <div class="relative">
                            <!-- The line itself, drawn over the grid.
                                 Tinting the squares alone told you which
                                 ones without telling you they were a LINE —
                                 and on a card with several near-misses the
                                 tint could read as any of them. One stroke
                                 end to end says which, at a glance, and says
                                 it in one shape rather than five.

                                 pointer-events-none or the stroke would eat
                                 the hover that draws it. -->
                            <svg
                                v-if="lineStrokes.length"
                                class="absolute inset-0 w-full h-full pointer-events-none z-10"
                                viewBox="0 0 100 100"
                                preserveAspectRatio="none"
                                aria-hidden="true"
                            >
                                <!-- Every line through this square, not just
                                     the closest one: a centre square sits on
                                     four, and showing one of them silently
                                     hid the other three.

                                     Thin and faint. A single 6px stroke read
                                     as a decision the card had made rather
                                     than a hint about it — at 3px and 0.35
                                     it stays legible over the squares
                                     without competing with them. The nearest
                                     line is a shade stronger so "which am I
                                     closest to" still has an answer. -->
                                <line
                                    v-for="(stroke, i) in lineStrokes"
                                    :key="i"
                                    :x1="stroke.x1"
                                    :y1="stroke.y1"
                                    :x2="stroke.x2"
                                    :y2="stroke.y2"
                                    stroke="var(--ui-primary)"
                                    stroke-linecap="round"
                                    :opacity="stroke.nearest ? 0.5 : 0.22"
                                    :style="{ strokeWidth: stroke.nearest ? '3px' : '2px' }"
                                    vector-effect="non-scaling-stroke"
                                />
                            </svg>

                        <div class="grid gap-1" :class="gridClass">
                            <div v-for="square in squares" :key="square.id" class="group relative min-w-0" :data-tile-position="square.position" @contextmenu="onSquareContextMenu($event, square)">
                            <button
                                type="button"
                                class="@container relative w-full aspect-square overflow-hidden min-w-0 rounded-md p-1.5 sm:p-2 flex flex-col items-center justify-center text-center gap-1 sm:gap-2 transition-all duration-150"
                                :class="[squareClass(square), hasRequirement(square) ? 'pb-3.5 sm:pb-5' : '', quick.position === square.position ? 'board-tile--filling' : '']"
                                :disabled="!opensQuickFill(square) && ((!canPlay && !canEdit) || (square.isWildcard && !editing) || (square.hidden && !canEdit))"
                                :title="squareTitle(square)"
                                :aria-label="squareTitle(square)"
                                @click="onSquareClick(square)"
                                @pointerenter="onSquarePointerEnter($event, square)"
                                @pointerleave="hoveredPosition = null"
                                @focus="onSquareFocus($event, square)"
                                @blur="hoveredPosition = null"
                            >
                                <!-- Points sit in the corner rather than in the
                                     label: they matter when choosing what to go
                                     for, not when reading what a square is. -->
                                <!-- A host sees a hidden square in full; this
                                     marks it as one players cannot. -->
                                <u-icon
                                    v-if="square.hidden && square.label"
                                    name="i-lucide-eye-off"
                                    class="absolute top-1 left-1 size-3.5 text-muted"
                                />
                                <span
                                    v-if="square.points !== 1 && square.points !== null"
                                    class="absolute top-1 right-1 text-[10px] font-semibold text-muted tabular-nums"
                                >{{ square.points }}</span>

                                <!-- What the square asks for, along its
                                     bottom edge. Both requirements were loose
                                     corner badges, and there are two of them
                                     now: on a 9x9 card they shared 33px with
                                     the points, the icon and a face. One
                                     strip, same place on both board types —
                                     see RequirementRail. -->
                                <requirement-rail
                                    :required-count="square.requiredCount"
                                    :min-quantity="square.minQuantity"
                                    :progress="progressOn(square)"
                                />
                                <!-- The icon grows when there is no label to
                                     share the square with — an unnamed square
                                     is mostly empty space, and a 24px glyph
                                     floating in it reads as an accident. -->
                                <u-icon
                                    v-if="square.hidden && !square.label"
                                    name="i-lucide-eye-off"
                                    class="size-6 text-dimmed shrink-0"
                                />
                                <u-icon
                                    v-else-if="square.isWildcard"
                                    name="i-lucide-star"
                                    class="text-warning shrink-0"
                                    :class="square.label ? 'size-5' : 'size-8'"
                                />
                                <!-- Lockout: another team holds it. Ahead of
                                     the pending clock, because a claim of
                                     yours waiting behind theirs is no longer
                                     the news on this square. -->
                                <u-icon v-else-if="!replay.active.value && lockHolder(square)" name="i-lucide-lock" class="size-5 text-muted shrink-0" />
                                <u-icon v-else-if="!replay.active.value && statusOf(square) === 'PENDING'" name="i-lucide-clock" class="size-5 text-warning shrink-0" />
                                <u-icon v-else-if="!replay.active.value && statusOf(square) === 'REJECTED'" name="i-lucide-x" class="size-5 text-error shrink-0" />
                                <img
                                    v-else-if="square.iconUrl"
                                    :src="square.iconUrl"
                                    alt=""
                                    class="object-contain shrink-0 [image-rendering:pixelated]"
                                    :class="square.label ? 'size-[clamp(1.75rem,28cqi,5rem)]' : 'size-[clamp(2.5rem,40cqi,7rem)]'"
                                />

                                <!-- On a phone a square stops being a label
                                     and becomes a token.
                                     A 5x5 grid leaves about 65px a side, and
                                     four things were competing for it: the
                                     points, the icon, two lines of 11px text
                                     and a face. The text is the one that
                                     cannot work at that size — "Complete
                                     a..." carries nothing — so it goes, and
                                     the icon grows into the room.
                                     Nothing becomes unreachable: tapping the
                                     square opens the claim dialog with the
                                     full title on it, and "Fill in tiles"
                                     lists every square in words.
                                     Only when an icon is there to carry the
                                     meaning. A square with a task and no icon
                                     would otherwise be blank. -->
                                <span
                                    v-if="square.label"
                                    class="text-[clamp(11px,6cqi,15px)] leading-tight"
                                    :class="square.iconUrl
                                        ? 'hidden sm:line-clamp-2'
                                        : (hasRequirement(square) ? 'line-clamp-1 sm:line-clamp-2' : 'line-clamp-2')"
                                >{{ square.label }}</span>
                                <span
                                    v-else-if="!square.iconUrl && !square.isWildcard && !square.hidden"
                                    class="text-[11px] leading-tight text-dimmed italic"
                                >{{ $t('bingo.empty_square') }}</span>

                                <!-- Who got it. A tick told you a square was
                                     done and nothing else; on a team card the
                                     interesting part is which team, and on a
                                     solo one it is who beat you to it.
                                     Capped at three faces plus a count — see
                                     BingoService::approvedBy().

                                     `xs` rather than `3xs`: at 16px inside a
                                     square that is 90px wide you could not
                                     tell there was a face there at all, which
                                     is the whole point of putting one on. -->
                                <span v-if="holdersOf(square).length" class="flex items-center -space-x-1.5 mt-0.5">
                                    <!-- One holder gets a full-size face; a
                                         crowd steps down so three still fit
                                         across a square. `xs` was still too
                                         small to register as a person at a
                                         glance on a desktop — but on a phone
                                         a square is 65px and an `md` avatar
                                         plus a label was taller than that, so
                                         one tile stood proud of its row.
                                         The square cannot grow any more
                                         (overflow-hidden above), and this
                                         stops the face being clipped by it. -->
                                    <u-avatar
                                        v-for="(holder, i) in holdersOf(square)"
                                        :key="i"
                                        :src="holder.avatarUrl ?? undefined"
                                        :alt="holder.name ?? undefined"
                                        :icon="holder.name === null ? 'i-lucide-user' : undefined"
                                        :title="holder.name ?? $t('events.anonymous_player')"
                                        :size="avatarSize(holdersOf(square).length)"
                                        class="ring-2 ring-default"
                                    />
                                    <span
                                        v-if="extraHolders(square) > 0"
                                        class="pl-2 text-[11px] font-medium text-muted tabular-nums"
                                    >+{{ extraHolders(square) }}</span>
                                </span>
                            </button>
                            <!-- A sibling of the square, not inside it: the
                                 square stays the host's own way to claim it,
                                 and this opens the claims waiting on it. -->
                            <button
                                v-if="pendingOn(square.position)"
                                type="button"
                                class="absolute -top-1.5 -right-1.5 z-20 min-w-5 h-5 px-1 rounded-full bg-warning text-inverted text-[11px] font-bold tabular-nums flex items-center justify-center shadow-md ring-2 ring-default before:absolute before:-inset-3 before:content-['']"
                                :aria-label="$tChoice('board.review_square', pendingOn(square.position), { count: pendingOn(square.position) })"
                                :title="$tChoice('board.review_square', pendingOn(square.position), { count: pendingOn(square.position) })"
                                @click="reviewPosition(square.position)"
                            >{{ pendingOn(square.position) }}</button>
                            <button
                                v-if="offersQuickFill && !editing && quick.position === null && !isSquareEmpty(square)"
                                type="button"
                                class="quick-fill-handle right-1 size-7 bg-default ring ring-default shadow-sm"
                                :class="pendingOn(square.position) ? 'top-5' : 'top-1'"
                                :aria-label="$t('tile_editor.quick_edit_square_n', { n: square.position + 1 })"
                                :title="$t('bingo.edit_square')"
                                @click="quick.open(square.position)"
                            >
                                <u-icon name="i-lucide-pencil" class="size-3.5" />
                            </button>
                            <span
                                v-if="orderByPosition.get(square.position)"
                                class="absolute -top-1.5 -left-1.5 z-20 min-w-5 h-5 px-1 rounded-full bg-primary text-inverted text-[11px] font-bold tabular-nums flex items-center justify-center shadow-md ring-2 ring-default pointer-events-none"
                            >{{ orderByPosition.get(square.position) }}</span>
                            </div>
                        </div>
                        </div>
                        </tile-surface>
                    </div>

                    <div class="space-y-6">
                        <u-card :ui="{ body: 'p-0 sm:p-0' }">
                            <template #header>
                                <span class="font-semibold">{{ $t('bingo.standings') }}</span>
                            </template>

                            <ul v-if="shownRows.length" class="divide-y divide-default">
                                <li
                                    v-for="(row, index) in shownRows"
                                    :key="row.id ?? index"
                                    class="flex items-center gap-3 px-4 py-3"
                                    :class="[
                                        row.id ? 'cursor-pointer hover:bg-elevated/60' : '',
                                        row.id && (pinnedRowId === row.id || replay.only.value.includes(row.id)) ? 'outline-2 -outline-offset-2 outline-primary' : '',
                                        replay.only.value.length && !replay.only.value.includes(row.id) ? 'opacity-50' : '',
                                    ]"
                                    @mouseenter="hoveredRowId = replay.active.value ? null : row.id"
                                    @mouseleave="hoveredRowId = null"
                                    @click="replay.active.value ? row.id && replay.toggleOnly(row.id) : togglePinned(row)"
                                >
                                    <span class="w-6 text-sm font-semibold tabular-nums" :class="index < 3 ? 'text-primary' : 'text-muted'">
                                        {{ index + 1 }}
                                    </span>
                                    <!-- An icon rather than initials when there is
                                         nobody to initial: UAvatar derives them from
                                         `alt`, so the anonymous label came back as a
                                         monogram of itself ("Ap"). -->
                                    <u-avatar
                                        :src="row.avatarUrl ?? undefined"
                                        :alt="row.name ?? undefined"
                                        :icon="row.name === null ? 'i-lucide-user' : undefined"
                                        size="sm"
                                    />
                                    <div class="flex-1 min-w-0">
                                        <!-- A null name is not a missing one: on a
                                             listed invite-only event the progress is
                                             public and the roster is not, so the row
                                             is deliberately faceless. See
                                             BoardAccessService::canSeeParticipants(). -->
                                        <p class="truncate" :class="row.name === null ? 'text-muted italic' : ''">
                                            {{ row.name ?? $t('events.anonymous_player') }}
                                        </p>
                                        <p class="text-xs text-muted">
                                            {{ $tChoice('bingo.lines_done', row.lines, { count: row.lines }) }} · {{ row.squares }}
                                        </p>
                                    </div>
                                    <span class="text-sm font-medium text-highlighted tabular-nums shrink-0">
                                        {{ $tChoice('bingo.score', row.points, { points: row.points }) }}
                                    </span>
                                    <u-icon v-if="row.won" name="i-lucide-trophy" class="size-4 text-warning shrink-0" />
                                </li>
                            </ul>

                            <p v-else class="px-4 py-10 text-center text-sm text-muted">{{ $t('bingo.no_standings') }}</p>
                            <p v-if="orderableRows.length && !pinnedRow && !replay.active.value" class="px-4 pb-3 text-xs text-muted text-center">{{ $t('bingo.claim_order_hint') }}</p>
                        </u-card>

                        <u-card v-if="pinnedRow && !replay.active.value" class="ring-2 ring-primary">
                            <template #header>
                                <div class="flex items-center gap-2">
                                    <span class="flex-1 min-w-0 truncate font-semibold">{{ $t('bingo.claim_order_title', { name: pinnedRow.name }) }}</span>
                                    <template v-if="orderableRows.length > 1">
                                        <u-button icon="i-lucide-chevron-left" variant="ghost" color="neutral" size="xs" :aria-label="$t('bingo.claim_order_previous')" @click="cyclePinned(-1)" />
                                        <u-button icon="i-lucide-chevron-right" variant="ghost" color="neutral" size="xs" :aria-label="$t('bingo.claim_order_next')" @click="cyclePinned(1)" />
                                    </template>
                                    <u-button icon="i-lucide-x" variant="ghost" color="neutral" size="xs" :aria-label="$t('bingo.claim_order_close')" @click="pinnedRowId = null" />
                                </div>
                            </template>
                            <div v-if="!pinnedClaims.length" class="space-y-2">
                                <u-skeleton v-for="i in 3" :key="i" class="h-6 w-full" />
                            </div>
                            <ol v-else class="flex flex-col gap-0.5 -mx-2 max-h-72 overflow-y-auto text-sm">
                                <li
                                    v-for="(claim, i) in pinnedClaims"
                                    :key="i"
                                    class="flex items-start gap-2 px-2 py-1 rounded-md hover:bg-elevated"
                                    @mouseenter="highlightPosition = claim.position"
                                    @mouseleave="highlightPosition = null"
                                >
                                    <span class="w-5 text-right text-xs font-bold text-muted tabular-nums shrink-0 pt-0.5">{{ i + 1 }}</span>
                                    <div class="flex-1 min-w-0">
                                        <div class="truncate">{{ squareLabel(claim.position) }}</div>
                                        <div class="text-xs text-muted" :title="formatEventMoment(claim.at)">{{ sinceStart(claim.at) }}</div>
                                    </div>
                                </li>
                            </ol>
                        </u-card>

                        <u-card>
                            <template #header>
                                <span class="font-semibold">{{ $t('board.information') }}</span>
                            </template>
                            <!-- Size, win condition and dates moved up into
                                 the heading, where they are read once rather
                                 than hunted for in a sidebar. What is left is
                                 what the heading has no room for. -->
                            <div class="space-y-2 text-sm">
                                <div v-if="liveCard.lineBonus" class="flex items-center gap-2">
                                    <u-icon name="i-lucide-plus" class="size-4 text-muted shrink-0" />
                                    <span>{{ $t('bingo.line_bonus') }}: {{ liveCard.lineBonus }}</span>
                                </div>
                                <!-- How to play, beside the rules it plays
                                     by. Hidden while editing, when clicking a
                                     square does something else entirely. -->
                                <div v-if="!editing && canPlay" class="flex items-center gap-2">
                                    <u-icon name="i-lucide-mouse-pointer-click" class="size-4 text-muted shrink-0" />
                                    <span>{{ $t('bingo.mark_hint') }}</span>
                                </div>

                                <div v-if="liveCard.lockout" class="flex items-center gap-2">
                                    <u-icon name="i-lucide-lock" class="size-4 text-muted shrink-0" />
                                    <span>{{ $t('bingo.info_lockout') }}</span>
                                </div>

                                <!-- Reveal: how far the draw has got, and for
                                     a host the button that makes the next one. -->
                                <template v-if="reveal">
                                    <div class="flex items-start gap-2">
                                        <u-icon name="i-lucide-eye" class="size-4 text-muted shrink-0 mt-0.5" />
                                        <span>
                                            {{ reveal.remaining > 0
                                                ? $t('bingo.info_reveal_count', { revealed: reveal.revealed, remaining: reveal.remaining })
                                                : $t(reveal.revealed ? 'bingo.info_reveal_done' : 'bingo.info_reveal_empty', { revealed: reveal.revealed }) }}
                                            <span v-if="nextRevealText" class="block text-xs text-muted">{{ nextRevealText }}</span>
                                        </span>
                                    </div>
                                    <u-button
                                        v-if="canEdit"
                                        color="primary"
                                        variant="outline"
                                        size="xs"
                                        icon="i-lucide-shuffle"
                                        class="mt-1"
                                        :label="$t('bingo.reveal_next')"
                                        :disabled="reveal.remaining < 1 || status === 'ended'"
                                        :loading="revealing"
                                        @click="revealNext"
                                    />
                                </template>

                                <div class="flex items-center gap-2">
                                    <u-icon :name="liveCard.requiresApproval ? 'i-lucide-gavel' : 'i-lucide-zap'" class="size-4 text-muted shrink-0" />
                                    <span>{{ liveCard.requiresApproval ? $t('bingo.info_reviewed') : $t('bingo.info_instant') }}</span>
                                </div>

                                <!-- The two numbers a square can carry, named.
                                     On a 9x9 card the rail has room for the
                                     figures and nothing else, and "x25" next
                                     to "2 / 5" is two different questions in
                                     the same handwriting. Only shown when the
                                     card actually uses them. -->
                                <div v-if="usesCounts" class="flex items-start gap-2">
                                    <u-icon name="i-lucide-repeat-2" class="size-4 text-muted shrink-0 mt-0.5" />
                                    <span>{{ $t('bingo.legend_required_count') }}</span>
                                </div>
                                <div v-if="usesMinQuantity" class="flex items-start gap-2">
                                    <u-icon name="i-lucide-layers" class="size-4 text-muted shrink-0 mt-0.5" />
                                    <span>{{ $t('bingo.legend_min_quantity') }}</span>
                                </div>

                            </div>
                        </u-card>

                        <!-- Handing out a link is running the event, not
                             configuring it. Renders itself away for anyone
                             but a host of an invite-only event. -->
                        <host-invite-card
                            :event-id="liveEvent.id"
                            :access-mode="liveEvent.access_mode"
                            :can-edit="canEdit"
                        />
                    </div>
                </div>

                <review-queue-bar placement="sticky" :claims="reviewQueue" @open="showReviewModal = true" />
            </u-container>
        </u-page>

        <!-- ClientOnly + async, like every other modal here: u-modal reaches
             the '#imports' virtual specifier that breaks the SSR build. -->
        <client-only>
            <bingo-claim-modal
                v-if="claimingSquare"
                v-model:open="claimModalOpen"
                :can-edit="canEdit && !replay.active.value && status !== 'ended'"
                @edit="editFromDetail(claimingSquare)"
                :event-id="liveEvent.id"
                :square="claimingSquare"
                :claim="claims[claimingSquare.position] ?? null"
                :locked-by="lockLabel(claimingSquare)"
                :requires-approval="liveCard.requiresApproval"
                :progress="progressOn(claimingSquare)"
                :detail="detailFor(claimingSquare)"
                :detail-loading="detailLoading"
                :can-claim="canPlay && !isPaused && status !== 'upcoming' && !claimingSquare.hidden"
                :allow-alts="liveEvent.allow_alts ?? true"
            />
            <template v-if="canEdit">
                <!-- Mounted closed rather than behind `v-if="editingSquare"`.
                     It is a lazily loaded chunk: behind that v-if the fetch
                     only STARTED on the click that was supposed to open it,
                     so the dialog turned up a round trip later — long enough
                     to read as a click that did nothing, with no error and no
                     failed request to show for it. The dialogs below were
                     always mounted closed, which is why they were the ones
                     that "always worked". Same change as the board's
                     TileEditModal. -->
                <bingo-square-modal
                    v-model:open="squareModalOpen"
                    :event-id="liveEvent.id"
                    :square="editingSquare"
                />
                <quick-fill-panel v-if="quickFill" :quick="quick" />
                <board-settings-modal
                    v-model:open="showSettingsModal"
                    :board="liveEvent"
                    :webhook-url="webhookUrl"
                    :announcements="announcements"
                    :initial-tab="settingsTab"
                    :finishes="liveFinishes"
                />
                <tile-list-editor
                    v-model:open="showTileList"
                    :event-id="liveEvent.id"
                    type="BINGO"
                    :items="squares"
                    :total="liveCard.size * liveCard.size"
                    :reviewing="reviewingRoll"
                />
                <bingo-review-modal v-model:open="showReviewModal" :event-id="liveEvent.id" :claims="pending" />
                <!-- The single-claim path onSquareClick() takes for a
                     reviewed square: same dialog, one claim instead of the
                     whole queue, so flipping a verdict doesn't require
                     hunting for it in a list of nothing-else-pending. -->
                <bingo-review-modal v-model:open="squareReviewModalOpen" :event-id="liveEvent.id" :claims="squareReviewClaims" />
            </template>
        </client-only>
    </u-main>

    <client-only>
        <team-entry-modal v-model:open="showTeamEntry" :event-id="liveEvent.id" :teams="teamOptions" :entry="teamEntry" />
    </client-only>
</template>

<script setup>
import { computed, defineAsyncComponent, onMounted, ref, watch } from 'vue';
import { dropQueryParam, takeQueryParam } from '@/Support/queryParam';
import { router, usePage } from '@inertiajs/vue3';
import EventSeoHead from '@/Components/EventSeoHead.vue';
import { trans } from 'laravel-vue-i18n';
import { eventStatus, ordinal, relativeTime, hasSettledWinner } from '@/Support/board';
import { formatEventMoment } from '@/Support/eventTime';
import EventManageMenu from '@/Components/EventManageMenu.vue';
import ReviewQueueBar from '@/Components/ReviewQueueBar.vue';
import EventMoreMenu from '@/Components/EventMoreMenu.vue';
import TileSurface from '@/Components/TileSurface.vue';
import { openLinesThrough, strokesFor } from '@/Support/bingoLines';
import { celebrate } from '@/Support/celebrate';
import { useQuickFill } from '@/Composables/useQuickFill';
import { DETAIL_CLOSES_IN } from '@/Support/quickFill';
import { useEventStream } from '@/Composables/useEventStream';
import { useLaunchpadState } from '@/Composables/useLaunchpadState';
import ClientOnly from '@/Components/ClientOnly.vue';
import EventTypeHeading from '@/Components/EventTypeHeading.vue';
import DeletedEventNotice from '@/Components/DeletedEventNotice.vue';
import EventPageHeader from '@/Components/EventPageHeader.vue';
import ShareEventButton from '@/Components/ShareEventButton.vue';
import EventNotices from '@/Components/EventNotices.vue';
import InviteCodeCard from '@/Components/InviteCodeCard.vue';
import HostInviteCard from '@/Components/HostInviteCard.vue';
import JoinEventButton from '@/Components/JoinEventButton.vue';
import TeamEntryModal from '@/Components/TeamEntryModal.vue';
import { NO_TEAM_ENTRY } from '@/Support/teamSelect';
import RequirementRail from '@/Components/RequirementRail.vue';
import EventReplayBar from '@/Components/EventReplayBar.vue';
import { useEventSummary } from '@/Composables/useEventSummary';
import { useBingoTimeline } from '@/Composables/useBingoTimeline';

const EventSummaryModal = defineAsyncComponent(() => import('@/Components/EventSummaryModal.vue'));
const QuickFillPanel = defineAsyncComponent(() => import('@/Components/QuickFillPanel.vue'));
const BingoSquareModal = defineAsyncComponent(() => import('@/Components/BingoSquareModal.vue'));
const EventLaunchpad = defineAsyncComponent(() => import('@/Components/EventLaunchpad.vue'));
const BingoClaimModal = defineAsyncComponent(() => import('@/Components/BingoClaimModal.vue'));
const BingoReviewModal = defineAsyncComponent(() => import('@/Components/BingoReviewModal.vue'));
const BoardSettingsModal = defineAsyncComponent(() => import('@/Components/BoardSettingsModal.vue'));
const TileListEditor = defineAsyncComponent(() => import('@/Components/TileListEditor.vue'));

const props = defineProps({
    // True when this reader is looking at an invite-only event they are
    // not in yet — the code field lives on the page now, not on a gate.
    needsInvite: { type: Boolean, default: false },
    canStream: { type: Boolean, default: true },
    event: { type: Object, required: true },
    card: { type: Object, required: true },
    claims: { type: Object, default: () => ({}) },
    // How far this viewer is toward each "do this N times" square, keyed by
    // position — see BoardController::showBingo. Per competitor, so it comes
    // from the page render and is refreshed by a partial reload rather than
    // riding the public live channel.
    progress: { type: Object, default: () => ({}) },
    // Who has the one square the dialog is open on, and who is on the way to
    // it. An optional prop: it arrives only on the partial reload
    // openSquareDetail() makes, and is null on every other render.
    squareDetail: { type: Object, default: null },
    completed: { type: Array, default: () => [] },
    completedLines: { type: Array, default: () => [] },
    hasWon: { type: Boolean, default: false },
    canPlay: { type: Boolean, default: false },
    standings: { type: Array, default: () => [] },
    pending: { type: Array, default: () => [] },
    // Who holds each approved square, keyed by position — see
    // BingoService::approvedBy(). Public data: an approved claim is already
    // in the standings.
    approvedBy: { type: Object, default: () => ({}) },
    // Every approved claim in order, loaded on first use — see BingoService::timeline().
    timeline: { type: Array, default: null },
    // Who did what, once the event is over. See EventSummaryService.
    summary: { type: Object, default: null },
    canEdit: { type: Boolean, default: false },
    // The beta way of filling squares, on the card itself.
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
    // A team card with no team of theirs on it, and the teams they run that
    // could be brought in — see TeamEntryModal.
    needsTeam: { type: Boolean, default: false },
    teamOptions: { type: Array, default: () => [] },
    // The event's own teams and whether this reader may still pick, see EventParticipationService::teamEntry().
    teamEntry: { type: Object, default: () => NO_TEAM_ENTRY },
    // The podium, in the order it was earned — see EventFinishService.
    // `hasWon` above is still computed live because it drives this card's own
    // highlighting; this is the recorded, ordered version of the same fact,
    // and the only one that can say who got there first.
    finishes: { type: Array, default: () => [] },
    // This viewer's own place, if they have one.
    myFinish: { type: Object, default: null },
});

// Still needed here, even though the heading renders its own copy: the live
// channel closes on an ended event rather than holding a PHP worker open to
// watch a card that cannot change.
/**
 * The event as it is now: the prop for the first paint, then whatever the
 * channel sends. Built from one place on the server (App\Support\EventCard)
 * so the page cannot tell which one it is looking at.
 */
const liveEvent = ref({ ...props.event });
watch(() => props.event, (value) => (liveEvent.value = { ...value }));

const status = computed(() => eventStatus(liveEvent.value));

// Same first-paint-then-stream shape as the standings: a card being won is a
// fact about the event, so every open page hears it on the channel.
const liveFinishes = ref([...props.finishes]);
watch(() => props.finishes, (value) => (liveFinishes.value = [...value]));

const breadcrumbs = computed(() => [
    { label: trans('nav.home'), icon: 'i-lucide-house', href: '/' },
    { label: trans('nav.events'), href: '/events' },
    { label: liveEvent.value.title },
]);

// From the live event, not the initial prop: a host pausing mid-event reaches
// every open card through the stream, which carries paused_at in its
// fingerprint (see SignalsEventEdits).
const isPaused = computed(() => Boolean(liveEvent.value.paused_at));

/**
 * The host's side of this page, in one menu — see EventManageMenu for why.
 * Built here rather than inside it because every one of these is this page's
 * own state: a mode it toggles, a dialog it owns, a queue it counts.
 */
const manageItems = computed(() => [
    ...(launchpadHidden.value ? [{ key: 'launchpad', label: trans('launchpad.show'), icon: 'i-lucide-rocket' }] : []),
    { key: 'edit', label: editing.value ? trans('bingo.editing_tiles') : trans('bingo.edit_tiles'), icon: 'i-lucide-grid-2x2-plus', active: editing.value },
    { key: 'tiles', label: trans(emptySquares.value ? 'tile_list.open' : 'tile_list.open_full'), icon: emptySquares.value ? 'i-lucide-list-checks' : 'i-lucide-list-ordered' },
    { key: 'settings', label: trans('board.event_settings'), icon: 'i-lucide-settings' },
    // Same entry BoardShow's menu carries, for the same reason: where the
    // event stands is what a host opens this menu for most often.
    { key: 'status', label: trans('events.status_menu'), icon: statusIcon.value },
    { key: 'review', label: trans('bingo.review_queue'), icon: 'i-lucide-gavel', badge: props.pending.length },
]);

/**
 * What the winner's banner says, in three states: the place is not settled
 * yet, the card was won first, or it was won in some later place. A card
 * that keeps running after the first win — the default — had "you won"
 * saying the same thing to the team that got there first and the one that
 * got there fourth.
 */
// Only on the change, never on a page load that already shows a finish, and
// not while the place is provisional — an earlier claim may still overtake it.
const page = usePage();
watch(() => props.myFinish, (now, before) => {
    if (now && !now.provisional && (!before || before.provisional)) celebrate(page.props.auth?.user?.display, 'BINGO');
});

const finishTitle = computed(() => {
    if (!props.myFinish) return trans('bingo.you_won');
    if (props.myFinish.provisional) return trans('board.finished_pending_title');
    if (props.myFinish.rank === 1) return trans(liveEvent.value.mode === 'TEAM' ? 'board.won_team' : 'board.won_solo');

    return trans('board.finished_place', { place: ordinal(props.myFinish.rank) });
});

const finishDescription = computed(() => {
    if (!props.myFinish) return undefined;
    if (props.myFinish.provisional) return trans('board.finished_pending_desc');
    if (liveEvent.value.closed_at) return trans('board.finished_closed');

    // Only after mount: the server does not know the viewer's clock.
    return trans('board.finished_continue', { when: formatEventMoment(liveEvent.value.end_date, mounted.value ? undefined : 'UTC') });
});

/** Reports the state rather than naming the action — see BoardShow. */
const statusIcon = computed(() => ({
    upcoming: 'i-lucide-clock',
    live: 'i-lucide-circle-play',
    paused: 'i-lucide-pause',
    ended: 'i-lucide-flag',
}[status.value] ?? 'i-lucide-circle-play'));

const settingsTab = ref('basics');

const { local: launchpadState, load: loadLaunchpad, save: saveLaunchpad } = useLaunchpadState(props.event.id);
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

function onManage(key) {
    if (key === 'launchpad') saveLaunchpad({ hidden: false });
    if (key === 'edit') editing.value = ! editing.value;
    if (key === 'tiles') showTileList.value = true;
    if (key === 'review') showReviewModal.value = true;

    if (key === 'settings' || key === 'status') {
        settingsTab.value = key === 'status' ? 'danger' : 'basics';
        showSettingsModal.value = true;
    }
}

// Seeded from the server render, then kept current by the channel. The
// squares are streamed too, so an author's edit lands on every open card
// rather than only on the next page load.
const rows = ref([...props.standings]);
/**
 * The card's own settings, as they are now.
 *
 * Its size drives the grid. The squares were streamed and this was not, so a
 * host resizing a card mid-event sent everyone 36 squares to draw in five
 * columns. `requiresApproval` matters as much and less visibly: it decides
 * whether clicking a square opens a claim dialog or ticks it off, so a viewer
 * on a stale copy plays by a rule that has been switched off.
 *
 * The squares stay in their own ref — they arrive on the same message, under
 * their own key, and there are far more of them than there are settings.
 */
const liveCard = ref({ ...props.card });
watch(() => props.card, (value) => (liveCard.value = { ...value }));

const squares = ref([...props.card.squares]);

/**
 * Reveal: where the draw stands, or null on a card that shows everything.
 * Streamed, so a draw reaches every open card.
 */
const reveal = ref(props.card.revealState ?? null);
watch(() => props.card.revealState, (value) => (reveal.value = value ?? null));

// Only after mount: a time relative to now would differ between the server
// render and the browser.
const mounted = ref(false);
onMounted(() => (mounted.value = true));

const nextRevealText = computed(() => {
    const at = reveal.value?.nextAt;

    if (!mounted.value || !at || reveal.value.remaining < 1) return null;

    return new Date(at) > new Date()
        ? trans('bingo.info_reveal_next', { when: relativeTime(at) })
        : trans('bingo.info_reveal_soon');
});

const revealing = ref(false);

function revealNext() {
    revealing.value = true;
    router.post(`/events/${liveEvent.value.id}/bingo/reveal`, {}, {
        preserveScroll: true,
        onFinish: () => (revealing.value = false),
    });
}

/**
 * The live channel is shared by every viewer, so it sends a hidden square as a
 * blank even to a host. A host keeps their own copy of those; one they do not
 * have yet (reveal just switched on, the card grew) is fetched.
 */
function withHostCopies(incoming) {
    if (!props.canEdit) return incoming;

    const current = new Map(squares.value.map((square) => [square.id, square]));

    if (incoming.some((square) => square.hidden && !current.get(square.id)?.hidden)) {
        router.reload({ only: ['card'] });
    }

    return incoming.map((square) => (square.hidden ? (current.get(square.id) ?? square) : square));
}

const holders = ref({ ...props.approvedBy });
const winLines = ref(props.card.winLines ?? ['ROW', 'COLUMN', 'DIAGONAL']);

const summarised = computed(() => status.value === 'ended');
const { summary, isOpen: summaryOpen, loading: summaryLoading, load: loadSummary, show: showSummary } = useEventSummary(props);

const {
    hoveredRowId,
    pinnedRowId,
    highlightPosition,
    pinnedClaims,
    orderByPosition,
    replay,
    replayHolders,
    replayRows,
    freshPosition,
    startReplay,
} = useBingoTimeline({ props, card: liveCard, squares, winLines, onReplayEnd: showSummary });

const replayStage = ref(null);
const canReplay = computed(() => status.value === 'ended' && rows.value.length > 0);

function watchReplay() {
    startReplay();
    replayStage.value?.scrollIntoView({ behavior: 'smooth', block: 'start' });
}

const shownRows = computed(() => (replay.active.value && replay.steps.value.some((claim) => claim.competitor) ? replayRows.value : rows.value));
const pinnedRow = computed(() => rows.value.find((row) => row.id === pinnedRowId.value) ?? null);
const orderableRows = computed(() => rows.value.filter((row) => row.id));

function togglePinned(row) {
    if (!row.id || replay.active.value) return;
    pinnedRowId.value = pinnedRowId.value === row.id ? null : row.id;
}

function cyclePinned(step) {
    const list = orderableRows.value;
    const at = list.findIndex((row) => row.id === pinnedRowId.value);
    pinnedRowId.value = list[(at + step + list.length) % list.length].id;
}

function squareLabel(position) {
    const square = squares.value.find((s) => s.position === position);

    return square?.label || trans('bingo.empty_square');
}

// "2d 4h", "3h 12m" or "12m" after the event started.
function sinceStart(at) {
    const minutes = Math.max(0, Math.round((new Date(at) - new Date(liveEvent.value.start_date)) / 60000));
    const days = Math.floor(minutes / 1440);
    const hours = Math.floor((minutes % 1440) / 60);
    const rest = minutes % 60;
    const time = days ? `${days}d ${hours}h` : hours ? `${hours}h ${rest}m` : `${rest}m`;

    return trans('bingo.claim_order_after', { time });
}

/**
 * A copy of a prop only stays right if something copies it again.
 *
 * The channel was the only thing that did, which made your OWN actions the
 * slowest ones on the page: approving a claim returns fresh props from the
 * server, but the standings on screen kept the numbers from before the
 * approval until the stream got round to saying so. Reported as approving a
 * square and being told "nobody has marked a square yet" with the counter
 * beside it reading 1 of 16.
 */
watch(() => props.standings, (value) => (rows.value = [...value]));
watch(() => props.card.squares, (value) => (squares.value = [...value]));
watch(() => props.approvedBy, (value) => (holders.value = { ...value }));
watch(() => props.card.winLines, (value) => {
    if (value) winLines.value = value;
});

/**
 * How big a face can be without breaking the square it sits in.
 *
 * A tile is 65px a side on a phone and about 110px on a desktop, and an `md`
 * avatar is 32px — fine in the second, too tall in the first once a label or
 * a second face joins it. Reported as one tile standing proud of its row.
 */
const narrow = ref(false);

onMounted(() => {
    const query = window.matchMedia('(max-width: 639px)');

    narrow.value = query.matches;
    query.addEventListener('change', (event) => (narrow.value = event.matches));

    warmDialog();
});

function avatarSize(holders) {
    if (narrow.value) return holders === 1 ? 'xs' : '2xs';

    return holders === 1 ? 'md' : 'sm';
}

const shownHolders = computed(() => (replay.active.value ? replayHolders.value : holders.value));

function holdersOf(square) {
    return shownHolders.value[square.position]?.holders ?? [];
}

// The count beyond the three faces shown, or 0.
function extraHolders(square) {
    const entry = shownHolders.value[square.position];

    return entry ? Math.max(0, entry.total - entry.holders.length) : 0;
}

/**
 * Claims, as the server last saw them.
 *
 * Held from the first message rather than from the page: that message is the
 * state the server has now, and reloading on it would mean a request per
 * connection — including the reconnect that happens every 45 seconds by
 * design.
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
    const only = ['pending', 'claims', 'progress', 'completed', 'completedLines', 'hasWon', 'myFinish'];
    // An open dialog's "who has it" would otherwise keep saying nobody.
    if (claimModalOpen.value && claimingSquare.value) {
        router.reload({ only: [...only, 'squareDetail'], data: { square: claimingSquare.value.position }, preserveUrl: true });
    } else {
        router.reload({ only });
    }
}

const { streaming, stale } = useEventStream({
    // A finished card cannot change. Holding a PHP worker open to watch it
    // not change is the one cost this feature has.
    url: () => (status.value === 'ended' || !props.canStream ? null : `/events/${liveEvent.value.id}/stream`),
    event: 'bingo',
    onMessage: (payload) => {
        rows.value = payload.standings;
        // Merged, not replaced, so a field the channel does not know about
        // survives the first push.
        if (payload.event) {
            liveEvent.value = { ...liveEvent.value, ...payload.event };
            // The same card the settings modal edits, from the same builder.
            if (payload.event.card) liveCard.value = { ...liveCard.value, ...payload.event.card };
        }
        if (payload.squares) squares.value = withHostCopies(payload.squares);
        if ('revealState' in payload) reveal.value = payload.revealState;
        if (payload.approvedBy) holders.value = payload.approvedBy;
        // A host changing which shapes count mid-event reaches every open
        // card, so the hint never points at a line that stopped counting.
        if (payload.winLines) winLines.value = payload.winLines;

        // Guarded rather than assigned blind: an older SSR bundle may still
        // be streaming payloads from before this existed, and replacing the
        // podium with `undefined` would empty it on the first push.
        if (payload.finishes) liveFinishes.value = payload.finishes;

        // What a host decided about YOUR square is yours: the verdict, the
        // note, whether it completed a line. None of it can ride a channel
        // every viewer shares, so the page fetches its own copy — and only
        // when a claim was actually ruled on, rather than on every push.
        //
        // This used to be gated on `canEdit`, so only hosts ever refreshed.
        // A player watched the standings award them points while their own
        // square still read "waiting for review" — the card rendering half
        // pending, half approved.
        if (payload.claims_version) applyClaimsVersion(payload.claims_version);
    },
});

// Written out per size rather than built as `grid-cols-${n}` — Tailwind scans
// source text, so an interpolated class name is never generated and the grid
// would collapse to one column.
const GRID_CLASSES = {
    3: 'grid-cols-3',
    4: 'grid-cols-4',
    5: 'grid-cols-5',
    6: 'grid-cols-6',
    7: 'grid-cols-7',
    8: 'grid-cols-8',
    9: 'grid-cols-9',
    10: 'grid-cols-10',
};
const gridClass = computed(() => GRID_CLASSES[liveCard.value.size] ?? GRID_CLASSES[5]);

const inLine = computed(() => new Set(props.completedLines.flat()));

function statusOf(square) {
    return props.claims[square.position]?.status ?? null;
}

/**
 * The square the pointer is on, and the squares that would finish a line
 * through it.
 *
 * Bingo is a game about lines, and the card showed none of them until one
 * was already complete — so "what do I still need" was a question you
 * answered by counting rows with your finger. Hovering a square now lights
 * up every square on its best unfinished line.
 *
 * "Best" = the line it belongs to that you are closest to finishing. A
 * square in the middle of a 5x5 sits on four lines, and highlighting all
 * four lights up most of the card, which says nothing.
 */
const hoveredPosition = ref(null);

// A tap is not a hover. On a phone the tap also focuses the square, and the
// dialog hands focus back to it on close, so the hint stayed on the card
// until something else was tapped. Mouse and keyboard only.
function onSquarePointerEnter(event, square) {
    if (event.pointerType === 'mouse') hoveredPosition.value = square.position;
}

function onSquareFocus(event, square) {
    if (event.target.matches(':focus-visible')) hoveredPosition.value = square.position;
}

const mine = computed(() => new Set(props.completed));

function progressOn(square) {
    return mine.value.has(square?.position) ? square.requiredCount : props.progress[square?.position] ?? 0;
}

/**
 * The line the hovered square would finish, as positions.
 *
 * Silent while editing: in that mode a click changes what a square ASKS for,
 * and a hint about completing lines is answering a question nobody is asking
 * — it also fights the ring that marks the mode.
 */
const suggestedPositions = computed(() => {
    if (editing.value || hoveredPosition.value === null) return [];

    // A line through a square another team holds can never be finished.
    return openLinesThrough(hoveredPosition.value, liveCard.value.size, mine.value, winLines.value)
        .filter((line) => !line.some((position) => lockedPositions.value.has(position)));
});

/**
 * Lockout: the team holding a square, when it is not yours.
 *
 * Read off the faces the card already carries. On a lockout card a square
 * has one holder at most, and it is yours exactly when it is among your own
 * approved squares.
 */
/** How this card is won: lockout is decided on the count when it closes. */
const winKey = computed(() => {
    if (liveCard.value.lockout) return 'bingo.win_lockout';

    return liveCard.value.winCondition === 'FULL_HOUSE' ? 'bingo.win_full_house' : 'bingo.win_line';
});

function lockHolder(square) {
    if (!liveCard.value.lockout || mine.value.has(square.position)) return null;

    const entry = holders.value[square.position];

    return entry?.total ? (entry.holders[0] ?? {}) : null;
}

const lockedPositions = computed(() => new Set(
    squares.value.filter((square) => lockHolder(square)).map((square) => square.position),
));

// What the square says about who holds it. A team kept anonymous on a
// listed invite-only event is "another team", not a blank.
function lockLabel(square) {
    const holder = square ? lockHolder(square) : null;

    if (!holder) return null;

    return holder.name
        ? trans('bingo.lockout_taken_by', { team: holder.name })
        : trans('bingo.lockout_taken_anonymous');
}

// The squares to tint: every square on every candidate line, minus what you
// already hold and minus the one under the pointer, which has its own hover
// state.
const suggestedLine = computed(() => new Set(
    suggestedPositions.value.flat().filter((p) => !mine.value.has(p) && p !== hoveredPosition.value),
));

// One stroke per candidate line, nearest-to-finishing marked — see
// Support/bingoLines.js, which is also where the server's own definition of
// a line is mirrored.
const lineStrokes = computed(() => strokesFor(suggestedPositions.value, liveCard.value.size, mine.value));

function squareClass(square) {
    if (replay.active.value && !square.isWildcard) {
        if (square.position === freshPosition.value) return 'ring-2 ring-primary bg-primary/20 text-highlighted';

        return shownHolders.value[square.position]
            ? 'ring-1 ring-success/40 bg-success/10'
            : 'board-tile bg-stone-200/80 dark:bg-stone-800/80 backdrop-blur-[2px]';
    }

    if (highlightPosition.value === square.position || orderByPosition.value.has(square.position)) {
        return highlightPosition.value === square.position
            ? 'ring-2 ring-primary bg-primary/20 text-highlighted'
            : 'ring-1 ring-primary/60 bg-primary/10 text-highlighted';
    }

    // Part of the line the hovered square would complete. Checked before
    // everything else so the hint is visible on a square whose own state
    // would otherwise paint over it.
    if (suggestedLine.value.has(square.position)) {
        return 'ring-1 ring-primary bg-primary/10 text-highlighted';
    }

    // A free square is already everyone's, so it reads as done from the
    // start — and distinctly from a square you completed, or the fact that
    // it costs nothing to have is invisible.
    if (square.isWildcard) {
        return 'ring-1 ring-warning/50 bg-warning/10 text-highlighted';
    }

    // Not drawn yet: a face-down square for players, a dashed outline of what
    // is coming for a host.
    if (square.hidden) {
        return square.label
            ? 'border border-dashed border-accented bg-elevated/50 text-muted'
            : 'board-tile bg-stone-300/70 dark:bg-stone-900/70';
    }

    // Taken by another team: settled, and not yours to have.
    if (lockHolder(square)) return 'ring-1 ring-accented bg-elevated';

    const state = statusOf(square);

    // Four states, not two. A pending claim is visibly different from an
    // approved one, or a player cannot tell whether a host has looked yet.
    if (state === 'APPROVED') {
        return inLine.value.has(square.position)
            ? 'ring-1 ring-success bg-success/20 text-highlighted'
            : 'ring-1 ring-success/40 bg-success/10';
    }

    if (state === 'PENDING') return 'ring-1 ring-warning/50 bg-warning/10';
    if (state === 'REJECTED') return 'ring-1 ring-error/40 bg-error/5';

    // An untouched square is an untouched board tile: the same translucent
    // stone ground, no ring of its own, brightening on hover. It used to be
    // `bg-default` with a ring, which read as a filled card next to the
    // board's recessed tiles — the same grid, twice, looking like two
    // different things. The tinted states below keep their ring, because
    // there the ring IS the state.
    return 'board-tile bg-stone-200/80 dark:bg-stone-800/80 backdrop-blur-[2px]';
}

// Whether the card uses either counting mode at all. The legend is only
// worth its two lines on a card that has squares it explains.
const usesCounts = computed(() => squares.value.some((square) => square.requiredCount > 1));
const usesMinQuantity = computed(() => squares.value.some((square) => square.minQuantity > 1));

// Whether the bottom rail is there, so the square can keep its content
// clear of it — see RequirementRail.
function hasRequirement(square) {
    return square.requiredCount > 1 || square.minQuantity > 1;
}

function squareTitle(square) {
    if (square.hidden) {
        return square.label ? trans('bingo.hidden_square_host', { square: square.label }) : trans('bingo.hidden_square');
    }
    if (square.isWildcard) return trans('bingo.wildcard_desc');
    if (editing.value) return trans('bingo.edit_tiles_desc');
    if (lockHolder(square)) return lockLabel(square);

    // A claimed square says a click opens it rather than what the verdict
    // was — the verdict is on the square already, and the reason lives in
    // the dialog where there is room for it.
    if (statusOf(square)) return trans('bingo.open_claim');

    // The threshold spelled out rather than left as a bare "×25" in the
    // corner — the badge is a reminder, this is what it means.
    const notices = [
        square.requiredCount > 1
            ? trans('common.progress_notice', { done: progressOn(square), total: square.requiredCount })
            : null,
        square.minQuantity > 1 ? trans('common.min_quantity_notice', { n: square.minQuantity }) : null,
    ].filter(Boolean);

    if (notices.length) {
        return [square.label, ...notices].filter(Boolean).join('. ');
    }

    return square.label ?? '';
}

/**
 * This viewer's rejected claims, worst-case several at once.
 *
 * Dismissals are held in a Set of positions rather than removing rows, so a
 * claim that is rejected again after a re-submission comes back — the point
 * of the notice is that you find out, and "I closed it once" is not the same
 * as "I know".
 */
const dismissedRejections = ref(new Set());

const rejections = computed(() => squares.value
    .filter((square) => props.claims[square.position]?.status === 'REJECTED')
    .filter((square) => !dismissedRejections.value.has(square.position))
    .map((square) => ({
        position: square.position,
        label: square.label || trans('bingo.square_number', { n: square.position + 1 }),
        reviewNote: props.claims[square.position]?.reviewNote ?? null,
    })));

const rejectionIndex = ref(0);

const visibleRejection = computed(() => rejections.value[Math.min(rejectionIndex.value, rejections.value.length - 1)] ?? null);

function dismissRejection() {
    if (!visibleRejection.value) return;

    const next = new Set(dismissedRejections.value);
    next.add(visibleRejection.value.position);
    dismissedRejections.value = next;
    rejectionIndex.value = 0;
}

const editing = ref(false);
// Opened automatically on ?setup=tiles — the redirect BoardController::store
// sends a brand-new event to. onMounted rather than at setup, because
// `location` does not exist during SSR.
const showTileList = ref(false);
onMounted(() => {
    if (props.canEdit && new URLSearchParams(window.location.search).get('setup') === 'tiles') {
        showTileList.value = true;
    }
});
watch(showTileList, (open) => {
    if (!open) dropQueryParam('setup');
});

const isSquareEmpty = (square) => !square.label && !square.isWildcard;
const emptySquares = computed(() => squares.value.filter((square) => isSquareEmpty(square) && !square.hidden).length);

const quick = useQuickFill({
    kind: 'bingo',
    eventId: () => liveEvent.value.id,
    records: squares,
    total: () => squares.value.length,
    reload: ['card', 'launchpad'],
});

const offersQuickFill = computed(() => props.quickFill && !replay.active.value && status.value !== 'ended');

/** An empty or a free square has nothing to show a host, so a click on one edits it. */
function opensQuickFill(square) {
    return quick.position !== null || (offersQuickFill.value && (isSquareEmpty(square) || square.isWildcard));
}

function onSquareContextMenu(event, square) {
    if (!offersQuickFill.value) return;

    event.preventDefault();
    quick.open(square.position);
}
const rollingCard = ref(false);
const reviewingRoll = ref(false);

watch(showTileList, (open) => {
    if (!open) reviewingRoll.value = false;
});

function rollCard() {
    router.post(`/events/${liveEvent.value.id}/bingo/fill`, {}, {
        preserveScroll: true,
        onStart: () => { rollingCard.value = true; },
        onSuccess: () => {
            reviewingRoll.value = true;
            showTileList.value = true;
        },
        onError: (errors) => console.error(errors),
        onFinish: () => { rollingCard.value = false; },
    });
}
const showSettingsModal = ref(false);
const showReviewModal = ref(false);
const squareModalOpen = ref(false);
const editingSquare = ref(null);
const claimModalOpen = ref(false);
const claimingSquare = ref(null);
const detailLoading = ref(false);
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
    const load = () => import('@/Components/BingoClaimModal.vue');

    if (typeof window.requestIdleCallback === 'function') {
        window.requestIdleCallback(load);

        return;
    }

    setTimeout(load, 1000);
}

// A host reviewing one specific square's claim rather than the whole pending
// queue — see the note on squareReviewModalOpen below.
const squareReviewModalOpen = ref(false);
const squareReviewClaims = ref([]);

const showTeamEntry = ref(false);

const moreItems = computed(() => [
    ...(props.teamEntry.canChange ? [{ key: 'team', label: trans('events.team_change'), icon: 'i-lucide-users' }] : []),
    { key: 'leave', label: trans('events.leave_event'), icon: 'i-lucide-log-out', color: 'error' },
]);

function onMore(key) {
    if (key === 'team') showTeamEntry.value = true;
    if (key === 'leave') {
        router.delete(`/events/${liveEvent.value.id}/join`, {
            preserveScroll: true,
            onError: (errors) => console.error(errors),
        });
    }
}

const reviewQueue = computed(() => (props.canEdit && liveCard.value.requiresApproval ? props.pending : []));

const pendingCounts = computed(() => reviewQueue.value.reduce((counts, claim) => {
    counts[claim.position] = (counts[claim.position] ?? 0) + 1;

    return counts;
}, {}));

function pendingOn(position) {
    return editing.value ? 0 : (pendingCounts.value[position] ?? 0);
}

function reviewPosition(position) {
    squareReviewClaims.value = reviewQueue.value.filter((claim) => claim.position === position);
    squareReviewModalOpen.value = true;
}

function openSquareEditor(square) {
    if (props.quickFill) {
        quick.open(square.position);

        return;
    }

    editingSquare.value = square;
    squareModalOpen.value = true;
}

function editFromDetail(square) {
    claimModalOpen.value = false;
    setTimeout(() => openSquareEditor(square), DETAIL_CLOSES_IN);
}

function onSquareClick(square) {
    if (opensQuickFill(square) || editing.value) {
        openSquareEditor(square);

        return;
    }

    // Free to everyone, so there is nothing to claim or withdraw. The server
    // refuses it too; this just stops the click from looking like it did
    // something.
    if (square.isWildcard) return;

    const existingStatus = statusOf(square);

    // A host clicking a square whose claim has already been reviewed is not
    // going to ask the claim dialog for a withdrawal the server would refuse
    // (BingoController::claim's `already_reviewed` branch) — they are the one
    // who CAN still change it, through review(), not claim(). Sent straight
    // there instead of into a dialog whose only button is disabled.
    //
    // Only reachable on a card that reviews claims at all: on one that
    // doesn't, nothing is ever "reviewed" in the first place — every claim
    // lands APPROVED on submission and stays withdrawable by its owner.
    if (existingStatus && existingStatus !== 'PENDING' && liveCard.value.requiresApproval && props.canEdit) {
        const claim = props.claims[square.position];

        squareReviewClaims.value = [{
            id: claim.id,
            position: square.position,
            label: square.label || trans('bingo.square_number', { n: square.position + 1 }),
            iconUrl: square.iconUrl,
            minQuantity: square.minQuantity,
            requiredCount: square.requiredCount,
            completedVia: claim.completedVia,
            proofUrl: claim.proofUrl,
            note: claim.note,
            runeliteContext: claim.runeliteContext,
            // What already happened, so the review dialog opens on the
            // verdict instead of a fresh Approve/Reject pair.
            status: claim.status,
            reviewedByName: claim.reviewedByName,
            reviewedAt: claim.reviewedAt,
            reviewNote: claim.reviewNote,
        }];
        squareReviewModalOpen.value = true;

        return;
    }

    openSquareDetail(square);
}

/**
 * The dialog every non-editing click ends at.
 *
 * It used to be a claim dialog, and only a player on a running card ever saw
 * it: a click while paused, before the start date, or by somebody who had not
 * joined did nothing at all. What the square asks for, who has it and how far
 * everyone else is are not privileges of taking part — so the dialog opens
 * for all of them and offers the form only to whoever may use it (`canClaim`).
 *
 * A card that counts claims instantly used to claim on the bare click. That
 * skipped the one screen that says what the square wants, so it now lands
 * here too, with a single button and no form.
 */
// Only once it is the square actually being asked about: a stale payload
// from the previously opened square would put the wrong faces on this one
// for as long as the request takes.
function detailFor(square) {
    return props.squareDetail?.position === square?.position ? props.squareDetail : null;
}

function openSquareDetail(square) {
    claimingSquare.value = square;
    claimModalOpen.value = true;

    // Fetched per square rather than shipped with the card — see
    // BoardController::squareDetail(). `preserveUrl` keeps `?square=` out of
    // the address bar: it is how the dialog asks, not where the reader is.
    detailLoading.value = true;
    router.reload({
        only: ['squareDetail'],
        data: { square: square.position },
        preserveUrl: true,
        onFinish: () => (detailLoading.value = false),
    });
}
</script>
