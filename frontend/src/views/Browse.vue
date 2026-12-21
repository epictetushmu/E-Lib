<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import * as booksApi from '@/api/books'
import { isApiSuccess } from '@/types/api'
import type { Book } from '@/types/book'
import BookCard from '@/components/BookCard.vue'

const { t } = useI18n()
const books = ref<Book[]>([])
const loading = ref(true)
/** Message key, so it follows a language switch. */
const error = ref<'' | 'browse.empty' | 'browse.error'>('')

onMounted(async () => {
  try {
    const response = await booksApi.listBooks()
    const body = response.data
    books.value = isApiSuccess(body) ? body.data : []
    if (!books.value.length) {
      error.value = 'browse.empty'
    }
  } catch {
    error.value = 'browse.error'
  } finally {
    loading.value = false
  }
})
</script>

<template>
  <div class="container browse-page" data-testid="browse-page">
    <h1>{{ t('browse.title') }}</h1>

    <div v-if="loading" class="spinner" role="status" :aria-label="t('browse.loading')" data-testid="browse-loading"></div>
    <p v-else-if="error" class="text-muted" data-testid="browse-error">{{ t(error) }}</p>
    <div v-else class="grid-books" data-testid="browse-grid">
      <BookCard v-for="book in books" :key="String(book._id)" :book="book" />
    </div>
  </div>
</template>

<style scoped src="@/css/views/Browse.css"></style>
