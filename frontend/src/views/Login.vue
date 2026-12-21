<script setup lang="ts">
import { onMounted } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import LoginForm from '@/components/LoginForm.vue'
import { useToast } from '@/composables/useToast'

const route = useRoute()
const router = useRouter()
const toast = useToast()
const { t } = useI18n()

onMounted(() => {
  if (route.query.reason === 'session_expired') {
    toast.info(t('auth.sessionExpired'))
  }
})

const redirect = typeof route.query.redirect === 'string' ? route.query.redirect : undefined
</script>

<template>
  <div class="container auth-page">
    <div class="card auth-card">
      <LoginForm :redirect="redirect" @switch-to-signup="router.push('/signup')" />
    </div>
  </div>
</template>

<style scoped src="@/css/views/Login.css"></style>
