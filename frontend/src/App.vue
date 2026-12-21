<script setup lang="ts">
import { useRoute } from 'vue-router'
import { useI18n } from 'vue-i18n'
import NavBar from '@/components/NavBar.vue'
import Footer from '@/components/Footer.vue'
import ToastContainer from '@/components/ToastContainer.vue'

const route = useRoute()
const { t } = useI18n()
</script>

<template>
  <div class="app-shell" :class="{ 'app-shell--immersive': route.meta.immersive }">
    <a href="#main-content" class="skip-link">{{ t('app.skipToContent') }}</a>
    <NavBar />
    <main id="main-content" class="app-main">
      <RouterView />
    </main>
    <Footer v-if="!route.meta.immersive" />
    <ToastContainer />
  </div>
</template>

<style scoped src="@/css/App.css"></style>
