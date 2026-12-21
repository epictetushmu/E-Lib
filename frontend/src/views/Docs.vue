<script setup lang="ts">
import { useI18n } from 'vue-i18n'

const { t, tm, rt } = useI18n()

// Paths and methods aren't translated; descriptions are docs.api.rows, in the same order.
const ENDPOINTS = [
  ['/api/v1/books', 'GET'],
  ['/api/v1/books', 'POST'],
  ['/api/v1/books/featured', 'GET'],
  ['/api/v1/books/list', 'GET'],
  ['/api/v1/reviews/:id', 'GET'],
  ['/api/v1/reviews', 'POST'],
  ['/api/v1/save-book', 'POST'],
  ['/api/v1/saved-books', 'GET'],
  ['/api/v1/login', 'POST'],
  ['/api/v1/signup', 'POST'],
]
/** Code shown after the text of a term list item, by section and index. */
const CODE: Record<string, string> = { 'architecture.4': 'public/dist/', 'security.2': 'password_hash()' }
</script>

<template>
  <div class="container docs-page">
    <h1>{{ t('docs.title') }}</h1>

    <section>
      <h2>{{ t('docs.aboutHeading') }}</h2>
      <p>{{ t('docs.about') }}</p>
      <p class="text-center">
        <a href="https://github.com/epictetushmu/E-Lib" class="btn btn-outline" target="_blank" rel="noopener">{{ t('docs.github') }}</a>
      </p>
    </section>

    <section>
      <h2>{{ t('docs.featuresHeading') }}</h2>
      <div class="feature-grid">
        <div class="card feature-card">
          <h3>{{ t('docs.userFeaturesHeading') }}</h3>
          <ul>
            <li v-for="(item, i) in tm('docs.userFeatures')" :key="i">{{ rt(item) }}</li>
          </ul>
        </div>
        <div class="card feature-card">
          <h3>{{ t('docs.adminFeaturesHeading') }}</h3>
          <ul>
            <li v-for="(item, i) in tm('docs.adminFeatures')" :key="i">{{ rt(item) }}</li>
          </ul>
        </div>
      </div>
    </section>

    <section>
      <h2>{{ t('docs.techHeading') }}</h2>

      <details v-for="section in ['architecture', 'database', 'security']" :key="section" :open="section === 'architecture'">
        <summary>{{ t(`docs.${section}.summary`) }}</summary>
        <p>{{ t(`docs.${section}.intro`) }}</p>
        <ul>
          <li v-if="section === 'database'">{{ t('docs.database.connection') }}</li>
          <li v-for="(item, i) in tm(`docs.${section}.items`)" :key="i">
            <strong>{{ rt(item.term) }}</strong> {{ rt(item.text) }}
            <code v-if="CODE[`${section}.${i}`]">{{ CODE[`${section}.${i}`] }}</code>
          </li>
        </ul>
      </details>

      <details>
        <summary>{{ t('docs.files.summary') }}</summary>
        <p>{{ t('docs.files.intro') }}</p>
        <ul>
          <li v-for="(item, i) in tm('docs.files.items')" :key="i">{{ rt(item) }}</li>
        </ul>
      </details>

      <details>
        <summary>{{ t('docs.api.summary') }}</summary>
        <table class="api-table">
          <thead>
            <tr>
              <th>{{ t('docs.api.endpoint') }}</th>
              <th>{{ t('docs.api.method') }}</th>
              <th>{{ t('docs.api.description') }}</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="([path, method], i) in ENDPOINTS" :key="`${method} ${path}`">
              <td>{{ path }}</td>
              <td>{{ method }}</td>
              <td>{{ t(`docs.api.rows[${i}]`) }}</td>
            </tr>
          </tbody>
        </table>
      </details>
    </section>

    <section>
      <h2>{{ t('docs.requirementsHeading') }}</h2>
      <div class="feature-grid">
        <div class="card feature-card">
          <h3>{{ t('docs.serverHeading') }}</h3>
          <ul>
            <li v-for="(item, i) in tm('docs.server')" :key="i">{{ rt(item) }}</li>
          </ul>
        </div>
        <div class="card feature-card">
          <h3>{{ t('docs.clientHeading') }}</h3>
          <ul>
            <li v-for="(item, i) in tm('docs.client')" :key="i">{{ rt(item) }}</li>
          </ul>
        </div>
      </div>
    </section>

    <section>
      <h2>{{ t('docs.guidesHeading') }}</h2>
      <div class="feature-grid">
        <div class="card feature-card">
          <h3>{{ t('docs.usersGuideHeading') }}</h3>
          <ol>
            <li v-for="(item, i) in tm('docs.usersGuide')" :key="i">{{ rt(item) }}</li>
          </ol>
        </div>
        <div class="card feature-card">
          <h3>{{ t('docs.adminsGuideHeading') }}</h3>
          <ol>
            <li v-for="(item, i) in tm('docs.adminsGuide')" :key="i">{{ rt(item) }}</li>
          </ol>
        </div>
      </div>
    </section>
  </div>
</template>

<style scoped src="@/css/views/Docs.css"></style>
