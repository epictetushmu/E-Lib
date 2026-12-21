<script setup lang="ts">
import { onMounted, onUnmounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import * as booksApi from '@/api/books'
import { isApiSuccess } from '@/types/api'
import type { Book, ReadingListItem } from '@/types/book'
import { useAuthStore } from '@/stores/auth'
import BookCard from '@/components/BookCard.vue'
import LoginForm from '@/components/LoginForm.vue'
import SignupForm from '@/components/SignupForm.vue'

const auth = useAuthStore()
const { t } = useI18n()

const books = ref<Book[]>([])
const loading = ref(true)
/** Message key, so it follows a language switch. */
const loadError = ref<'' | 'home.noFeatured' | 'home.featuredError'>('')

const showAuthModal = ref(false)
const authModalDismissed = ref(false)
const authTab = ref<'login' | 'signup'>('login')

async function loadFeatured() {
  loading.value = true
  loadError.value = ''
  try {
    const response = await booksApi.getFeaturedBooks()
    const body = response.data
    books.value = isApiSuccess(body) ? body.data : []
    if (!books.value.length) {
      loadError.value = 'home.noFeatured'
    }
  } catch {
    loadError.value = 'home.featuredError'
  } finally {
    loading.value = false
  }
}

/* Continue reading: signed-in readers' unfinished books. Optional, so it stays hidden while it loads,
   when there's nothing in progress, or if the request fails — no spinner flashing up for nothing. */
const reading = ref<ReadingListItem[]>([])

async function loadReading() {
  reading.value = []
  if (!auth.isAuthenticated) return
  try {
    const { data } = await booksApi.getReadingList()
    if (isApiSuccess(data) && auth.isAuthenticated) reading.value = data.data
  } catch {
    // stays hidden
  }
}

// Also after signing in from the modal below, without leaving the page.
watch(() => auth.isAuthenticated, loadReading, { immediate: true })

function onScroll() {
  if (auth.isAuthenticated || authModalDismissed.value || showAuthModal.value) return
  if (window.scrollY > window.innerHeight * 0.6) {
    showAuthModal.value = true
  }
}

function dismissModal() {
  showAuthModal.value = false
  authModalDismissed.value = true
}

onMounted(() => {
  loadFeatured()
  window.addEventListener('scroll', onScroll, { passive: true })
})

onUnmounted(() => {
  window.removeEventListener('scroll', onScroll)
})
</script>

<template>
  <div>
    <section class="hero">
      <div class="container hero-inner">
        <p class="hero-kicker">{{ t('home.kicker') }}</p>
        <h1>{{ t('home.quote') }}</h1>
        <p class="hero-attribution">{{ t('home.attribution') }}</p>
        <div class="meander meander--on-dark hero-rule"></div>
        <p class="tagline">
          {{ t('home.tagline') }}
        </p>
        <div class="hero-actions">
          <a href="#featured" class="btn btn-primary">{{ t('home.browseCollection') }}</a>
          <RouterLink to="/search" class="btn btn-outline hero-btn-light">{{ t('home.searchCatalog') }}</RouterLink>
        </div>
      </div>
    </section>

    <section
      v-if="reading.length"
      class="container featured-section reading-section"
      aria-labelledby="continue-reading-title"
      data-testid="continue-reading"
    >
      <h2 id="continue-reading-title" class="section-title">{{ t('home.continueReading') }}</h2>
      <div class="grid-books reading-row">
        <BookCard
          v-for="item in reading"
          :key="item._id"
          :book="item"
          :progress="{ page: item.page, total: item.total_pages }"
          :to="item.can_read ? { path: `/read/${item._id}`, query: { page: item.page } } : `/books/${item._id}`"
          :link-label="item.can_read ? t('home.continueReading') : t('home.borrowAgain')"
        />
      </div>
    </section>

    <section id="featured" class="container featured-section" data-testid="featured-section">
      <h2 class="section-title">{{ t('home.featured') }}</h2>

      <div
        v-if="loading"
        class="spinner"
        role="status"
        :aria-label="t('home.loadingFeatured')"
        data-testid="featured-loading"
      ></div>
      <p v-else-if="loadError" class="text-muted centered" data-testid="featured-error">{{ t(loadError) }}</p>
      <div v-else class="grid-books" data-testid="featured-grid">
        <BookCard v-for="book in books" :key="String(book._id)" :book="book" />
      </div>
    </section>

    <div v-if="showAuthModal" class="modal-overlay" @click.self="dismissModal">
      <div class="modal-panel card">
        <button type="button" class="modal-close" :aria-label="t('common.close')" @click="dismissModal">&times;</button>
        <LoginForm v-if="authTab === 'login'" @success="dismissModal" @switch-to-signup="authTab = 'signup'" />
        <SignupForm v-else @switch-to-login="authTab = 'login'" />
      </div>
    </div>
  </div>
</template>

<style scoped src="@/css/views/Home.css"></style>
