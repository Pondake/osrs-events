<!--
    A grid of tiles or squares and the surface it sits on. Every event type
    with a grid renders this and nothing of its own, so a board and a bingo
    card cannot look like two different products.
-->
<template>
    <div class="isolate">
        <!-- The grid can be wider than the column, so it scrolls. -->
        <div class="relative">
        <div ref="scroller" class="overflow-x-auto" data-tile-scroller @scroll.passive="measure">
            <!-- osrs-border/board-parchment as Tailwind utilities rather than
                 the old app's custom CSS: this codebase writes custom CSS only
                 where Tailwind cannot, and it can. -->
            <div
                class="relative rounded-xl p-1.5 sm:p-3 border-2 border-stone-400 dark:border-stone-600 bg-amber-50/90 dark:bg-stone-900"
                :class="minWidth"
            >
                <slot />
            </div>
        </div>
        <!-- Says there is more board off-screen, which a clipped edge alone
             reads as a layout bug. -->
        <div
            v-if="more.left"
            class="pointer-events-none absolute inset-y-0 left-0 w-8 rounded-l-xl bg-gradient-to-r from-default to-transparent"
            aria-hidden="true"
        />
        <div
            v-if="more.right"
            class="pointer-events-none absolute inset-y-0 right-0 w-8 rounded-r-xl bg-gradient-to-l from-default to-transparent"
            aria-hidden="true"
        />
        </div>
    </div>
</template>

<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue';

defineProps({
    // A board below its minimum width scrolls rather than squeezing its tiles
    // into nothing; a card has no such floor.
    minWidth: { type: String, default: '' },
});

const scroller = ref(null);
const more = ref({ left: false, right: false });

function measure() {
    const el = scroller.value;

    if (!el) return;

    more.value = {
        left: el.scrollLeft > 1,
        right: el.scrollLeft + el.clientWidth < el.scrollWidth - 1,
    };
}

onMounted(() => {
    measure();
    window.addEventListener('resize', measure, { passive: true });
});

onBeforeUnmount(() => window.removeEventListener('resize', measure));
</script>
