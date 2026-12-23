<script setup lang="ts">
defineProps<{ title: string; description?: string }>()
</script>

<template>
  <header class="page-heading">
    <div>
      <h1>{{ title }}</h1>
      <p v-if="description">{{ description }}</p>
    </div>
    <div v-if="$slots.default" class="page-heading-actions"><slot /></div>
  </header>
</template>

<style scoped>
.page-heading { display: flex; justify-content: space-between; align-items: flex-end; flex-wrap: wrap; gap: 14px; margin-bottom: 20px; }
.page-heading h1 { margin: 0; font-size: clamp(24px, 3vw, 30px); line-height: 1.2; }
.page-heading p { margin: 8px 0 0; color: var(--admin-muted); font-size: 13px; line-height: 1.55; }
.page-heading-actions { display: flex; align-items: center; gap: 8px; }
</style>
