<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import * as adminApi from '@/api/admin'
import type { AdminStats, BookCount, QueryCount } from '@/api/admin'
import { isApiSuccess, requestErrorMessage } from '@/types/api'

const { t, n } = useI18n()
const stats = ref<AdminStats | null>(null)
const loading = ref(true)
const loadError = ref('')

async function load() {
  loading.value = true
  loadError.value = ''
  try {
    const { data: body } = await adminApi.getStats()
    if (isApiSuccess(body)) stats.value = body.data
    else loadError.value = t('admin.stats.loadFailed')
  } catch (err) {
    loadError.value = requestErrorMessage(err, t('admin.stats.loadFailed'))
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
  rows.map((r) => ({ label: r.title, to: `/books/${r.book_id}`, count: r.count }))
const queries = (rows: QueryCount[]): Row[] => rows.map((r) => ({ label: r.query, count: r.count }))

/** The four ranked lists, each drawn the same way: label, count, and a bar relative to the list's top entry. */
const sections = computed(() => {
  const s = stats.value
  if (!s) return []
  const days = t('admin.stats.lastDays', s.search_days)
  return [
    {
      id: 'most-borrowed',
      title: t('admin.stats.mostBorrowed'),
      unit: 'admin.stats.unitLoans',
      hint: t('admin.stats.mostBorrowedHint'),
      empty: t('admin.stats.mostBorrowedEmpty'),
      rows: books(s.most_borrowed),
    },
    {
      id: 'waitlists',
      title: t('admin.stats.waitlists'),
      unit: 'admin.stats.unitWaiting',
      hint: t('admin.stats.waitlistsHint'),
      empty: t('admin.stats.waitlistsEmpty'),
      rows: books(s.waitlists),
    },
    {
      id: 'popular',
      title: t('admin.stats.popular'),
      unit: 'admin.stats.unitSearches',
      hint: days,
      empty: t('admin.stats.popularEmpty'),
      rows: queries(s.popular_searches),
    },
    {
      id: 'zero-results',
      title: t('admin.stats.zeroResults'),
      unit: 'admin.stats.unitSearches',
      hint: `${days} ${t('admin.stats.zeroResultsHint')}`,
      empty: t('admin.stats.zeroResultsEmpty'),
      rows: queries(s.zero_result_searches),
    },
  ].map((section) => ({ ...section, max: Math.max(1, ...section.rows.map((r) => r.count)) }))
})

const overdueRate = computed(() => {
  const rate = stats.value?.loans.overdue_rate
  return rate === null || rate === undefined ? '—' : n(rate, { style: 'percent', maximumFractionDigits: 0 })
})

onMounted(load)
</script>

<template>
  <div class="container admin-page" data-testid="stats-page">
    <header class="admin-header">
      <h1>{{ t('admin.dashboard.statistics') }}</h1>
      <div class="header-actions">
        <RouterLink to="/admin/loans" class="link-btn">{{ t('admin.shared.loans') }}</RouterLink>
        <RouterLink to="/admin" class="link-btn">{{ t('common.backToBooks') }}</RouterLink>
      </div>
    </header>

    <div v-if="loading" class="spinner" role="status" :aria-label="t('admin.stats.loading')"></div>
    <div v-else-if="loadError || !stats" class="state-message" data-testid="stats-error">
      <p>{{ loadError || t('admin.stats.loadFailed') }}</p>
      <button type="button" class="btn btn-outline" @click="load">{{ t('admin.dashboard.tryAgain') }}</button>
    </div>

    <template v-else>
      <dl class="tiles" data-testid="stats-tiles">
        <div class="tile">
          <dt>{{ t('admin.stats.overdueRate') }}</dt>
          <dd :class="{ late: stats.loans.overdue > 0 }">{{ overdueRate }}</dd>
        </div>
        <div class="tile">
          <dt>{{ t('admin.stats.loansOut') }}</dt>
          <dd>{{ stats.loans.active }}</dd>
        </div>
        <div class="tile">
          <dt>{{ t('admin.stats.overdue') }}</dt>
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
              <span class="count">{{ r.count }} <span class="visually-hidden">{{ t(s.unit, r.count) }}</span></span>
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
