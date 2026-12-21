<script setup lang="ts">
import { ref } from 'vue'
import { useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { LOCALES, setLocale } from '@/i18n'
import { useAuthStore } from '@/stores/auth'
import { useToast } from '@/composables/useToast'
import * as usersApi from '@/api/users'

const router = useRouter()
const auth = useAuthStore()
const toast = useToast()
const { t, locale } = useI18n()

const searchTerm = ref('')
const menuOpen = ref(false)
const mobileOpen = ref(false)

function submitSearch() {
  const term = searchTerm.value.trim()
  if (!term) return
  mobileOpen.value = false
  router.push({ path: '/search', query: { q: term } })
}

async function handleLogout() {
  try {
    await usersApi.logout()
  } catch {
    // Session cookie may already be gone; token-based logout still proceeds client-side.
  }
  auth.logout()
  menuOpen.value = false
  mobileOpen.value = false
  toast.info(t('nav.loggedOut'))
  router.push('/')
}
</script>

<template>
  <nav class="navbar" data-testid="navbar">
    <div class="container navbar-inner">
      <RouterLink to="/" class="brand" data-testid="navbar-brand" @click="mobileOpen = false">
        {{ t('nav.brand') }}
      </RouterLink>

      <button
        type="button"
        class="nav-toggle"
        :aria-expanded="mobileOpen"
        aria-controls="nav-collapse"
        :aria-label="t('nav.toggleMenu')"
        data-testid="nav-toggle"
        @click="mobileOpen = !mobileOpen"
      >
        <span class="nav-toggle-bar"></span>
        <span class="nav-toggle-bar"></span>
        <span class="nav-toggle-bar"></span>
      </button>

      <div id="nav-collapse" class="nav-collapse" :class="{ open: mobileOpen }">
        <div class="nav-links">
          <RouterLink to="/" class="nav-link" data-testid="nav-link-home" @click="mobileOpen = false">{{ t('nav.home') }}</RouterLink>
          <RouterLink to="/browse" class="nav-link" data-testid="nav-link-browse" @click="mobileOpen = false">{{ t('nav.browse') }}</RouterLink>
        </div>

        <form class="search-form" data-testid="nav-search-form" @submit.prevent="submitSearch">
          <input
            v-model="searchTerm"
            type="search"
            :placeholder="t('nav.searchPlaceholder')"
            :aria-label="t('nav.searchLabel')"
            data-testid="nav-search-input"
          />
          <button type="submit" class="btn btn-primary" data-testid="nav-search-submit">
            {{ t('common.search') }}
          </button>
        </form>

        <div class="lang-switch" role="group" :aria-label="t('nav.language')" data-testid="nav-lang-switch">
          <button
            v-for="code in LOCALES"
            :key="code"
            type="button"
            class="lang-btn"
            :lang="code"
            :aria-pressed="locale === code"
            :data-testid="`nav-lang-${code}`"
            @click="setLocale(code)"
          >
            {{ code.toUpperCase() }}
          </button>
        </div>

        <div class="auth-area">
          <template v-if="auth.isAuthenticated">
            <button type="button" class="user-chip" data-testid="nav-user-chip" @click="menuOpen = !menuOpen">
              <span class="avatar">{{ (auth.username || '?').charAt(0).toUpperCase() }}</span>
              <span class="username" data-testid="nav-username">{{ auth.username }}</span>
            </button>
            <div v-if="menuOpen" class="user-menu" data-testid="nav-user-menu" @click="menuOpen = false">
              <RouterLink to="/profile" class="user-menu-item" data-testid="nav-menu-profile" @click="mobileOpen = false">{{ t('nav.profile') }}</RouterLink>
              <RouterLink
                v-if="auth.isAdmin"
                to="/admin"
                class="user-menu-item"
                data-testid="nav-menu-dashboard"
                @click="mobileOpen = false"
              >
                {{ t('nav.dashboard') }}
              </RouterLink>
              <button type="button" class="user-menu-item" data-testid="nav-menu-logout" @click="handleLogout">
                {{ t('nav.logout') }}
              </button>
            </div>
          </template>
          <template v-else>
            <RouterLink to="/login" class="btn btn-outline" data-testid="nav-login-link" @click="mobileOpen = false">{{ t('nav.login') }}</RouterLink>
            <RouterLink to="/signup" class="btn btn-primary" data-testid="nav-signup-link" @click="mobileOpen = false">{{ t('nav.signup') }}</RouterLink>
          </template>
        </div>
      </div>
    </div>
  </nav>
</template>

<style scoped src="@/css/components/NavBar.css"></style>
