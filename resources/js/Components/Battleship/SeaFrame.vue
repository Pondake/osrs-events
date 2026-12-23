<template>
    <div class="relative aspect-square overflow-hidden border-2 border-[#0f3546] bg-[#1f5a73] touch-manipulation select-none">
        <pixel-art kind="water" :width="128" :height="128" class="absolute inset-0 size-full" />
        <slot />
    </div>
</template>

<script setup>
import PixelArt from '@/Components/Battleship/PixelArt.vue';
</script>
