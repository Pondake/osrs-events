<template>
    <div class="relative overflow-x-clip">
        <transition name="scene">
            <div :key="size" class="relative isolate w-full" :style="{ aspectRatio: `${scene.w} / ${scene.h}` }">
                <img
                    v-for="light in ['dusk', 'glow-a', 'glow-b']"
                    :key="light"
                    :src="camp.files[`camp-${size}-${light}`]"
                    alt=""
                    :width="scene.w"
                    :height="scene.h"
                    loading="lazy"
                    class="absolute inset-0 size-full"
                    :class="light"
                >

                <!-- Shadows fall on the camp only, not on the page around it. -->
                <transition-group tag="div" name="shadow" class="camp-ground absolute inset-0" :style="{ '--ground': `url(${camp.files[`camp-${size}-dusk`]})` }" aria-hidden="true">
                    <div v-for="person in people" :key="person.key" class="absolute" :style="person.place">
                        <div :style="person.shadow"><img :src="person.image" alt="" loading="lazy" class="camp-shadow w-full" :style="{ transformOrigin: person.shadow.transformOrigin }"></div>
                    </div>
                </transition-group>

                <div class="camp-fire absolute" :style="fire" aria-hidden="true" />

                <transition-group tag="ul" name="camper" :duration="1100">
                    <li v-for="person in people" :key="person.key" class="absolute" :style="person.place">
                        <div class="camper">
                            <img :src="person.image" alt="" loading="lazy" class="w-full">
                            <div class="absolute inset-0" :style="{ opacity: person.lit }">
                                <img :src="person.litImage" alt="" loading="lazy" class="glow-a w-full">
                            </div>
                        </div>
                        <div class="camp-name absolute left-1/2 flex w-max max-w-40 -translate-x-1/2 flex-col items-center text-center" :style="{ bottom: person.labelAt }">
                            <supporter-name :supporter="person" class="text-lg leading-none text-[#ffff00] sm:text-xl sm:leading-none" />
                            <span class="mt-0.5 text-sm leading-none text-white">{{ parts(person) }}</span>
                        </div>
                    </li>
                </transition-group>
            </div>
        </transition>

        <div v-if="others.length" class="mt-6 max-w-3xl">
            <h2 class="text-2xl text-highlighted">{{ $t('supporters.more_title') }}</h2>
            <ul class="mt-4 grid gap-x-8 gap-y-3 sm:grid-cols-2">
                <li v-for="person in others" :key="person.id" class="min-w-0">
                    <supporter-name :supporter="person" class="font-semibold text-highlighted" />
                    <span class="block text-sm text-muted">{{ parts(person) }}</span>
                </li>
            </ul>
        </div>
    </div>
</template>

<script setup>
import { computed } from 'vue';
import { trans } from 'laravel-vue-i18n';
import SupporterName from '@/Components/SupporterName.vue';
import { firelight, shadowMatrix, stepBack } from '@/Support/campLight';
import { campPlaces } from '@/Support/campPlaces';
import camp from '@/supporters-camp.json';

/** The supporters around a campfire that grows with them. Whoever is left when the largest is full is listed below it. */
const props = defineProps({
    // { id, name, kind, link, roles }[]
    supporters: { type: Array, required: true },
    // 'wide' or 'tall' (phones and tablets)
    layout: { type: String, required: true },
});

// Height of the name above the feet, in the units of the picture.
const LABEL = { person: 2.02, clan: 3.02 };

// The smallest camp with a place for everybody, else the largest.
const size = computed(() => {
    const sizes = Object.keys(camp.layouts).filter((name) => name.startsWith(props.layout));

    return sizes.find((name) => camp.layouts[name].slots.length >= props.supporters.length) ?? sizes.at(-1);
});
const scene = computed(() => camp.layouts[size.value]);
const percent = (value) => `${+(value * 100).toFixed(2)}%`;

// Where everybody stood last, so a change moves as few people as it can. Empty on the first render, on the server too.
let stood = new Map();

const people = computed(() => {
    const seen = { person: 0, clan: 0 };
    const placed = props.supporters.slice(0, scene.value.slots.length);
    const slots = campPlaces(scene.value.slots, placed, stood).map((index) => scene.value.slots[index]);
    const taken = slots.map((slot) => slot.at);

    stood = new Map(placed.map((supporter, index) => [supporter.id, slots[index].at]));

    return placed.map((supporter, index) => {
        const kind = supporter.kind === 'clan' ? 'clan' : 'person';
        const slot = slots[index];
        const [width, height] = camp.sprite[kind];
        const look = seen[kind]++ % camp.counts[kind];
        const side = slot.x < 0.5 ? 'left' : 'right';
        const feet = percent(1 - camp.feet / height);

        return {
            ...supporter,
            // Somebody who gets another place fades out and in again, rather than walk across the camp.
            key: `${supporter.id}:${slot.at}`,
            image: camp.files[`${kind}-${look}-${side}`],
            litImage: camp.files[`${kind}-${look}-${side}-lit`],
            lit: firelight(slot.at, taken),
            labelAt: percent((camp.feet + LABEL[kind]) / height),
            shadow: { transform: shadowMatrix(slot.at), transformOrigin: `50% ${feet}` },
            place: {
                left: percent(slot.x),
                top: percent(slot.y),
                width: percent(width * slot.unit),
                transform: `translate(-50%, -${feet})`,
                zIndex: 100 + Math.round(slot.at[1] * 10),
                '--back': stepBack(slot.at, camp.sprite[kind]),
            },
        };
    });
});

const others = computed(() => props.supporters.slice(scene.value.slots.length));

const fire = computed(() => ({
    left: percent(scene.value.fire.x),
    top: percent(scene.value.fire.y),
    width: percent(scene.value.fire.w),
    height: percent(scene.value.fire.h),
    zIndex: 100,
    backgroundImage: `url(${camp.files[`fire-${size.value}`]})`,
    backgroundSize: `${camp.frames * 100}% 100%`,
    '--frames': camp.frames,
}));

const parts = (person) => person.roles.map((role) => trans(`supporters.part_${role}`)).join(' + ');
</script>

<style scoped>
/* The strip holds the frames side by side; the last step would land one frame past its end. */
.camp-fire {
    animation: camp-fire 1s steps(var(--frames)) infinite;
}

@keyframes camp-fire {
    to { background-position-x: calc(100% * var(--frames) / (var(--frames) - 1)); }
}

/* Two pictures lit from a slightly different spot, so the light and the shadows wander as they fade. */
.glow-a { animation: glow-a 2.7s linear infinite; }
.glow-b { animation: glow-b 1.9s linear infinite; }

@keyframes glow-a {
    0%, 100% { opacity: 0.8; }
    12% { opacity: 0.98; }
    21% { opacity: 0.66; }
    34% { opacity: 1; }
    46% { opacity: 0.76; }
    60% { opacity: 0.95; }
    71% { opacity: 0.6; }
    86% { opacity: 1; }
}

@keyframes glow-b {
    0%, 100% { opacity: 0.1; }
    16% { opacity: 0.6; }
    29% { opacity: 0.2; }
    45% { opacity: 0.8; }
    58% { opacity: 0.25; }
    75% { opacity: 0.65; }
    88% { opacity: 0.05; }
}

.camp-ground {
    mask: var(--ground) 0 0 / 100% 100% no-repeat;
}

.camp-shadow {
    filter: brightness(0) blur(1px);
    opacity: 0.32;
    animation: camp-shadow 1.9s ease-in-out infinite;
}

@keyframes camp-shadow {
    0%, 100% { transform: scaleY(1); }
    16% { transform: scaleY(1.1) skewX(2.5deg); }
    29% { transform: scaleY(0.96); }
    45% { transform: scaleY(1.13) skewX(-2deg); }
    58% { transform: scaleY(1) skewX(1deg); }
    75% { transform: scaleY(1.08) skewX(-3deg); }
    88% { transform: scaleY(0.95); }
}

/* A larger or smaller camp takes the place of the last one. */
.scene-enter-active, .scene-leave-active { transition: opacity 0.6s; }
.scene-enter-from, .scene-leave-to { opacity: 0; }
.scene-leave-active { position: absolute; top: 0; left: 0; }

/* Coming is a few steps towards the fire, going a few steps back from it. */
.camper-enter-active .camper { animation: arrive 0.8s 0.3s ease-out both; }
.camper-leave-active .camper { animation: arrive 0.8s ease-in reverse both; }
.camper-enter-active .camp-name { animation: appear 1.1s ease-in both; }
.camper-leave-active .camp-name { opacity: 0; transition: opacity 0.3s; }
.shadow-enter-active, .shadow-leave-active { transition: opacity 0.8s; }
.shadow-enter-active { transition-delay: 0.3s; }
.shadow-enter-from, .shadow-leave-to { opacity: 0; }

@keyframes arrive {
    from { transform: translate(var(--back)); opacity: 0; }
}

@keyframes appear {
    0%, 60% { opacity: 0; }
}

/* Yellow text over a player's head, the way the game draws it. */
.camp-name {
    font-family: var(--font-osrs-game);
    text-shadow: 1px 1px 0 #000, -1px 1px 0 #000, 1px -1px 0 #000, -1px -1px 0 #000, 0 2px 0 #000;
}

@media (prefers-reduced-motion: reduce) {
    .camp-fire, .glow-a, .camp-shadow, .camper, .camp-name { animation: none !important; }
    .glow-b { animation: none; opacity: 0; }
    .scene-enter-active, .scene-leave-active { transition: none; }
}
</style>
