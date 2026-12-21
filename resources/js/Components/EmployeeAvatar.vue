<script setup>
import { ref, computed, watch } from 'vue';

const props = defineProps({
    name: {
        type: String,
        default: 'User',
    },
    src: {
        type: String,
        default: '',
    },
    size: {
        type: String,
        default: 'md', // 'xs', 'sm', 'md', 'lg', 'xl'
    },
    rounded: {
        type: String,
        default: 'full', // 'full', 'lg', 'xl'
    },
    ringClass: {
        type: String,
        default: '',
    },
});

const imgFailed = ref(false);

watch(() => props.src, () => {
    imgFailed.value = false;
});

const normalizedSrc = computed(() => {
    if (!props.src) return '';
    if (props.src.startsWith('http://') || props.src.startsWith('https://') || props.src.startsWith('/')) {
        return props.src;
    }
    return '/' + props.src;
});

const initials = computed(() => {
    const clean = (props.name || '').trim();
    if (!clean) return 'US';
    const parts = clean.split(/\s+/).filter(Boolean);
    if (parts.length >= 2) {
        return (parts[0][0] + parts[parts.length - 1][0]).toUpperCase();
    }
    return clean.substring(0, 2).toUpperCase();
});

const palettes = [
    'from-indigo-500 to-violet-600',
    'from-teal-500 to-emerald-600',
    'from-sky-500 to-blue-600',
    'from-rose-500 to-pink-600',
    'from-amber-500 to-orange-600',
    'from-cyan-500 to-teal-600',
    'from-fuchsia-500 to-purple-600',
];

const gradientClass = computed(() => {
    const str = (props.name || 'User');
    let hash = 0;
    for (let i = 0; i < str.length; i++) {
        hash = str.charCodeAt(i) + ((hash << 5) - hash);
    }
    return palettes[Math.abs(hash) % palettes.length];
});

const sizeClasses = computed(() => {
    switch (props.size) {
        case 'xs': return 'w-5 h-5 text-[9px]';
        case 'sm': return 'w-6 h-6 text-[10px]';
        case 'lg': return 'w-9 h-9 text-xs';
        case 'xl': return 'w-10 h-10 text-sm';
        default: return 'w-8 h-8 text-[11px]';
    }
});

const roundedClass = computed(() => {
    switch (props.rounded) {
        case 'lg': return 'rounded-lg';
        case 'xl': return 'rounded-xl';
        default: return 'rounded-full';
    }
});
</script>

<template>
    <div
        :title="name"
        :class="[
            'inline-flex items-center justify-center font-extrabold text-white overflow-hidden shrink-0 select-none shadow-2xs bg-gradient-to-br',
            sizeClasses,
            roundedClass,
            gradientClass,
            ringClass,
        ]"
    >
        <img
            v-if="normalizedSrc && !imgFailed"
            :src="normalizedSrc"
            :alt="name"
            class="w-full h-full object-cover"
            @error="imgFailed = true"
        />
        <span v-else class="tracking-tight leading-none">{{ initials }}</span>
    </div>
</template>
