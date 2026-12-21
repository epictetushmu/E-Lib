<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import * as adminApi from '@/api/admin'
import { isApiSuccess, requestErrorMessage } from '@/types/api'
import { useToast } from '@/composables/useToast'
import { downloadBlob } from '@/utils/dom'
import { shortDateTime } from '@/utils/date'

const toast = useToast()
const { t } = useI18n()

type Tab = 'errors' | 'requests' | 'system'
const activeTab = ref<Tab>('errors')

const errorLines = ref<string[]>([])
const requestLines = ref<string[]>([])
const loading = ref(true)
const loadError = ref('')
const autoRefresh = ref(false)
let refreshTimer: ReturnType<typeof setInterval> | null = null

const systemInfo = computed(() => ({
  [t('admin.logs.pageLoaded')]: shortDateTime(new Date().toISOString()),
  [t('admin.logs.browser')]: navigator.userAgent,
  [t('admin.logs.screenResolution')]: `${window.screen.width}x${window.screen.height}`,
  [t('admin.logs.cookiesEnabled')]: navigator.cookieEnabled ? t('admin.logs.yes') : t('admin.logs.no'),
}))

function lineVariant(line: string): string {
  if (/ERROR|Fatal|Exception/i.test(line)) return 'error'
  if (/WARNING/i.test(line)) return 'warning'
  if (/INFO|Notice/i.test(line)) return 'info'
  return ''
}

async function loadLogs() {
  loading.value = true
  loadError.value = ''
  try {
    const response = await adminApi.getLogs()
    const body = response.data
    if (isApiSuccess(body)) {
      errorLines.value = Array.isArray(body.data.errors) ? body.data.errors : [String(body.data.errors)]
      requestLines.value = Array.isArray(body.data.requests) ? body.data.requests : [String(body.data.requests)]
    } else {
      loadError.value = t('admin.logs.loadFailed')
    }
  } catch (err) {
    loadError.value = requestErrorMessage(err, t('admin.logs.loadFailed'))
  } finally {
    loading.value = false
  }
}

function toggleAutoRefresh() {
  if (autoRefresh.value) {
    refreshTimer = setInterval(loadLogs, 10000)
  } else if (refreshTimer) {
    clearInterval(refreshTimer)
    refreshTimer = null
  }
}

function downloadActiveTab() {
  let content = ''
  let filename = 'logs.txt'
  if (activeTab.value === 'errors') {
    content = errorLines.value.join('\n')
    filename = 'error-logs.txt'
  } else if (activeTab.value === 'requests') {
    content = requestLines.value.join('\n')
    filename = 'request-logs.txt'
  } else {
    content = Object.entries(systemInfo.value)
      .map(([k, v]) => `${k}: ${v}`)
      .join('\n')
    filename = 'system-info.txt'
  }

  downloadBlob(new Blob([content], { type: 'text/plain' }), filename)
}

async function refresh() {
  await loadLogs()
  toast.success(t('admin.logs.refreshed'))
}

onBeforeUnmount(() => {
  if (refreshTimer) clearInterval(refreshTimer)
})

onMounted(loadLogs)
</script>

<template>
  <div class="container logs-page">
    <h1>{{ t('admin.logs.heading') }}</h1>
    <p class="text-muted">{{ t('admin.logs.intro') }}</p>

    <div class="logs-layout">
      <div class="logs-sidebar">
        <div class="tabs-vertical">
          <button type="button" :class="{ active: activeTab === 'errors' }" @click="activeTab = 'errors'">{{ t('admin.logs.errorLogs') }}</button>
          <button type="button" :class="{ active: activeTab === 'requests' }" @click="activeTab = 'requests'">{{ t('admin.logs.requestLogs') }}</button>
          <button type="button" :class="{ active: activeTab === 'system' }" @click="activeTab = 'system'">{{ t('admin.logs.systemInfo') }}</button>
        </div>
        <div class="sidebar-actions">
          <button type="button" class="btn btn-outline full-width" @click="refresh">{{ t('admin.logs.refresh') }}</button>
          <button type="button" class="btn btn-outline full-width" @click="downloadActiveTab">{{ t('admin.logs.download') }}</button>
        </div>
      </div>

      <div class="card logs-content-card">
        <div class="logs-content-header">
          <h3>{{ activeTab === 'errors' ? t('admin.logs.errorLogs') : activeTab === 'requests' ? t('admin.logs.requestLogs') : t('admin.logs.systemInfo') }}</h3>
          <label class="auto-refresh-toggle">
            <input v-model="autoRefresh" type="checkbox" @change="toggleAutoRefresh" />
            {{ t('admin.logs.autoRefresh') }}
          </label>
        </div>

        <div v-if="loading" class="spinner" role="status" :aria-label="t('admin.logs.loading')"></div>
        <p v-else-if="loadError" class="alert alert-danger">{{ loadError }}</p>

        <div v-else class="log-content">
          <template v-if="activeTab === 'errors'">
            <p v-if="!errorLines.length" class="text-muted">{{ t('admin.logs.noErrors') }}</p>
            <div v-for="(line, i) in errorLines" :key="i" class="log-line" :class="lineVariant(line)">{{ line }}</div>
          </template>
          <template v-else-if="activeTab === 'requests'">
            <p v-if="!requestLines.length" class="text-muted">{{ t('admin.logs.noRequests') }}</p>
            <div v-for="(line, i) in requestLines" :key="i" class="log-line">{{ line }}</div>
          </template>
          <template v-else>
            <div v-for="(value, key) in systemInfo" :key="key" class="log-line">
              <strong>{{ key }}:</strong> {{ value }}
            </div>
          </template>
        </div>
      </div>
    </div>
  </div>
</template>

<style scoped src="@/css/views/admin/Logs.css"></style>
