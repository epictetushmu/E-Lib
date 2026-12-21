<script setup lang="ts">
import { useI18n } from 'vue-i18n'

const { t } = useI18n()
</script>

<template>
  <div class="container not-found">
    <h1>404</h1>
    <p class="text-muted">{{ t('notFound.message') }}</p>
    <RouterLink to="/" class="btn btn-primary">{{ t('notFound.backHome') }}</RouterLink>
  </div>
</template>

<style scoped src="@/css/views/NotFound.css"></style>
