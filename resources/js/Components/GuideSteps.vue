<template>
    <div class="grid gap-10 lg:grid-cols-12 lg:gap-12">
        <div :class="$slots.media ? 'lg:col-span-6' : 'lg:col-span-12'">
            <h3 v-if="title" class="text-xl text-highlighted sm:text-2xl">{{ title }}</h3>
            <p v-if="subtitle" class="mt-2 text-muted">{{ subtitle }}</p>

            <!-- Numbered squares joined by a line, like tiles on a board. -->
            <ol :class="[{ 'mt-8': title }, $slots.media ? 'space-y-7' : 'grid gap-x-12 gap-y-7 md:grid-cols-2']">
                <li v-for="(step, i) in steps" :key="step.title" class="relative flex gap-5">
                    <span
                        v-if="$slots.media && i < steps.length - 1"
                        class="absolute top-10 -bottom-7 left-5 w-0.5 -translate-x-1/2 bg-accented"
                        aria-hidden="true"
                    />
                    <span class="grid size-10 shrink-0 place-items-center bg-elevated font-bold tabular-nums text-primary ring ring-accented" aria-hidden="true">{{ i + 1 }}</span>
                    <div class="pt-1.5">
                        <p class="font-semibold text-highlighted">{{ step.title }}</p>
                        <p class="mt-1 text-muted text-pretty">{{ step.description }}</p>
                    </div>
                </li>
            </ol>
        </div>

        <div v-if="$slots.media" class="lg:col-span-5 lg:col-start-8">
            <slot name="media" />
        </div>
    </div>
</template>

<script setup>
defineProps({
    title: { type: String, default: null },
    subtitle: { type: String, default: null },
    // { title, description }[]
    steps: { type: Array, required: true },
});
</script>
