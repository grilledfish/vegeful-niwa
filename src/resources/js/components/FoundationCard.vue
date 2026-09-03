<script setup>
defineProps({
    title: { type: String, required: true },
    description: { type: String, required: true },
});
</script>

<template>
    <article class="foundation-card">
        <div class="foundation-card__icon" aria-hidden="true"><slot name="icon">✓</slot></div>
        <div><h2>{{ title }}</h2><p>{{ description }}</p></div>
    </article>
</template>
