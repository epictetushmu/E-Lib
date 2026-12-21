<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import * as adminApi from '@/api/admin'
import type { AdminStats, BookCount, QueryCount } from '@/api/admin'
import { isApiSuccess, requestErrorMessage } from '@/types/api'

const stats = ref<AdminStats | null>(null)
const loading = ref(true)
const loadError = ref('')

async function load() {
  loading.value = true
  loadError.value = ''
  try {
    const { data: body } = await adminApi.getStats()
    if (isApiSuccess(body)) stats.value = body.data
    else loadError.value = 'Failed to load statistics.'
  } catch (err) {
    loadError.value = requestErrorMessage(err, 'Failed to load statistics.')
  } finally {
    loading.value = false
  }
}

interface Row {
  label: string
  to?: string
  count: number
}

const books = (rows: BookCount[]): Row[] =>
  rows.map((r) => ({ label: r.title ?? 'Deleted book', to: r.title === null ? undefined : `/books/${r.book_id}`, count: r.count }))
const queries = (rows: QueryCount[]): Row[] => rows.map((r) => ({ label: r.query, count: r.count }))

/** The four ranked lists, each drawn the same way: label, count, and a bar relative to the list's top entry. */
const sections = computed(() => {
  const s = stats.value
  if (!s) return []
  const days = `Last ${s.search_days} days.`
  return [
    { id: 'most-borrowed', title: 'Most borrowed', unit: 'loans', hint: 'All time.', empty: 'No books have been borrowed yet.', rows: books(s.most_borrowed) },
    { id: 'waitlists', title: 'Waitlists', unit: 'waiting', hint: 'Books readers are queueing for right now.', empty: 'Nobody is waiting for a book.', rows: books(s.waitlists) },
    { id: 'popular', title: 'Popular searches', unit: 'searches', hint: days, empty: 'No searches yet.', rows: queries(s.popular_searches) },
    {
      id: 'zero-results',
      title: 'Searches with no results',
      unit: 'searches',
      hint: `${days} What readers look for and the library doesn't have.`,
      empty: 'Every search found something.',
      rows: queries(s.zero_result_searches),
    },
  ].map((section) => ({ ...section, max: Math.max(1, ...section.rows.map((r) => r.count)) }))
})

const overdueRate = computed(() => {
  const rate = stats.value?.loans.overdue_rate
  return rate === null || rate === undefined ? '—' : `${Math.round(rate * 100)}%`
})

onMounted(load)
</script>

<template>
  <div class="container admin-page" data-testid="stats-page">
    <header class="admin-header">
      <h1>Statistics</h1>
      <div class="header-actions">
        <RouterLink to="/admin/loans" class="link-btn">Loans</RouterLink>
        <RouterLink to="/admin" class="link-btn">Back to books</RouterLink>
      </div>
    </header>

    <div v-if="loading" class="spinner" role="status" aria-label="Loading statistics"></div>
    <div v-else-if="loadError || !stats" class="state-message" data-testid="stats-error">
      <p>{{ loadError || 'Failed to load statistics.' }}</p>
      <button type="button" class="btn btn-outline" @click="load">Try again</button>
    </div>

    <template v-else>
      <dl class="tiles" data-testid="stats-tiles">
        <div class="tile">
          <dt>Overdue rate</dt>
          <dd :class="{ late: stats.loans.overdue > 0 }">{{ overdueRate }}</dd>
        </div>
        <div class="tile">
          <dt>Loans out now</dt>
          <dd>{{ stats.loans.active }}</dd>
        </div>
        <div class="tile">
          <dt>Overdue</dt>
          <dd :class="{ late: stats.loans.overdue > 0 }">{{ stats.loans.overdue }}</dd>
        </div>
      </dl>

      <div class="sections">
        <section v-for="s in sections" :key="s.id" :aria-labelledby="`${s.id}-heading`" :data-testid="`stats-${s.id}`">
          <h2 :id="`${s.id}-heading`">{{ s.title }}</h2>
          <p class="text-muted hint">{{ s.hint }}</p>
          <p v-if="!s.rows.length" class="empty text-muted">{{ s.empty }}</p>
          <ol v-else class="ranked">
            <li v-for="(r, i) in s.rows" :key="`${i}-${r.label}`">
              <span class="label">
                <RouterLink v-if="r.to" :to="r.to">{{ r.label }}</RouterLink>
                <template v-else>{{ r.label }}</template>
              </span>
              <span class="count">{{ r.count }} <span class="visually-hidden">{{ s.unit }}</span></span>
              <span class="bar" aria-hidden="true"><span :style="{ width: `${(r.count / s.max) * 100}%` }"></span></span>
            </li>
          </ol>
        </section>
      </div>
    </template>
  </div>
</template>

<style scoped src="@/css/views/admin/Dashboard.css"></style>
<style scoped src="@/css/views/admin/Stats.css"></style>
