<script setup>
import { ref, watch } from 'vue';

const props = defineProps({
    modelValue: {
        type: String,
        default: '',
    },
    placeholder: {
        type: String,
        default: 'Search orders, customers, SKUs...',
    },
    debounce: {
        type: Number,
        default: 300,
    },
});

const emit = defineEmits(['update:modelValue', 'search']);

const localValue = ref(props.modelValue);
let timer = null;

watch(() => props.modelValue, (newVal) => {
    localValue.value = newVal;
});

const handleInput = (e) => {
    localValue.value = e.target.value;
    clearTimeout(timer);
    timer = setTimeout(() => {
        emit('update:modelValue', localValue.value);
        emit('search', localValue.value);
    }, props.debounce);
};

const clear = () => {
    localValue.value = '';
    emit('update:modelValue', '');
    emit('search', '');
};
</script>

<template>
    <div class="relative rounded-xl bg-white border border-slate-300 focus-within:border-teal-500 focus-within:ring-2 focus-within:ring-teal-500/20 shadow-xs transition-all duration-200">
        <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-slate-400">
            <i class="fa-solid fa-magnifying-glass text-xs"></i>
        </div>
        <input
            type="text"
            :value="localValue"
            @input="handleInput"
            :placeholder="placeholder"
            class="w-full pl-9 pr-8 py-2 bg-transparent text-xs text-slate-800 placeholder-slate-400 border-0 focus:ring-0 focus:outline-none font-sans"
        />
        <button
            v-if="localValue"
            type="button"
            @click="clear"
            class="absolute inset-y-0 right-0 pr-2.5 flex items-center text-slate-400 hover:text-slate-600 transition-colors cursor-pointer"
            title="Clear search"
        >
            <i class="fa-solid fa-xmark text-xs"></i>
        </button>
    </div>
</template>
