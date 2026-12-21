<script setup lang="ts">
import { computed } from 'vue'
import type { RouteLocationRaw } from 'vue-router'
import { useI18n } from 'vue-i18n'
import type { Book } from '@/types/book'
import { idToString } from '@/types/book'
import { thumbnailUrl } from '@/api/books'
import { onThumbnailError } from '@/utils/dom'

const props = defineProps<{
  book: Book
  removable?: boolean
  /** Where the card goes; defaults to the book's page. */
  to?: RouteLocationRaw
  /** Reading progress, shown as a bar under the details. */
  progress?: { page: number; total: number }
  /** Text of the call to action at the bottom. */
  linkLabel?: string
}>()
const emit = defineEmits<{ remove: [] }>()
const { t } = useI18n()

const id = computed(() => idToString(props.book._id))
const cover = computed(() => props.book.thumbnail || thumbnailUrl(id.value))
const visibleCategories = computed(() => (props.book.categories ?? []).slice(0, 2))
const extraCategoryCount = computed(() => Math.max((props.book.categories?.length ?? 0) - 2, 0))
</script>

<template>
  <RouterLink :to="to ?? `/books/${id}`" class="book-card" :data-testid="`book-card-${id}`">
    <button
      v-if="removable"
      type="button"
      class="remove-btn"
      :aria-label="t('bookCard.remove')"
      data-testid="book-card-remove"
      @click.stop.prevent="emit('remove')"
    >
      &times;
    </button>
    <img :src="cover" class="cover" :alt="t('bookCard.coverAlt', { title: book.title })" @error="onThumbnailError" />
    <div class="body">
      <h3 class="title" :title="book.title" data-testid="book-card-title">{{ book.title || t('bookCard.unknownTitle') }}</h3>
      <p class="author">{{ t('bookCard.by', { author: book.author || t('bookCard.unknownAuthor') }) }}</p>
      <p v-if="book.year" class="year">{{ book.year }}</p>
      <div v-if="visibleCategories.length" class="categories">
        <span v-for="category in visibleCategories" :key="category" class="badge">{{ category }}</span>
        <span v-if="extraCategoryCount > 0" class="badge">{{ t('bookCard.more', { count: extraCategoryCount }) }}</span>
      </div>
      <template v-if="progress">
        <progress
          class="progress"
          :value="progress.page"
          :max="progress.total"
          :aria-label="t('bookCard.readTo', { page: progress.page, total: progress.total })"
        ></progress>
        <p class="progress-label">{{ t('bookCard.pageOf', { page: progress.page, total: progress.total }) }}</p>
      </template>
      <span class="view-link">{{ linkLabel ?? t('bookCard.viewDetails') }}</span>
    </div>
  </RouterLink>
</template>

<style scoped src="@/css/components/BookCard.css"></style>
