<script setup lang="ts">
import { useI18n } from 'vue-i18n'

defineProps<{ rating: number; max?: number }>()
const { t } = useI18n()
</script>

<template>
  <span class="star-rating" :aria-label="t('reviews.ratedOutOf', { rating, max: max ?? 5 })">
    <span v-for="i in max ?? 5" :key="i" class="star" :class="{ filled: i <= Math.round(rating) }">★</span>
  </span>
</template>

<style scoped src="@/css/components/StarRating.css"></style>
