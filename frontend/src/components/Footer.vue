<script setup lang="ts">
import { useI18n } from 'vue-i18n'

const { t } = useI18n()
const year = new Date().getFullYear()
</script>

<template>
  <footer class="site-footer">
    <div class="meander meander--on-dark"></div>
    <div class="container footer-grid">
      <div>
        <h4>{{ t('footer.quickLinks') }}</h4>
        <ul>
          <li><RouterLink to="/">{{ t('nav.home') }}</RouterLink></li>
          <li><RouterLink to="/browse">{{ t('nav.browse') }}</RouterLink></li>
          <li><RouterLink to="/docs">{{ t('footer.docs') }}</RouterLink></li>
        </ul>
      </div>
      <div>
        <h4>{{ t('footer.contact') }}</h4>
        <ul class="plain">
          <li>{{ t('footer.address') }}</li>
          <li><a href="mailto:info@epictetuslibrary.org">info@epictetuslibrary.org</a></li>
          <li><a href="https://ee.hmu.gr" target="_blank" rel="noopener">ee.hmu.gr</a></li>
        </ul>
      </div>
      <div>
        <h4>{{ t('footer.followUs') }}</h4>
        <div class="social-links">
          <a href="https://www.linkedin.com/company/epictetus-hmu" target="_blank" rel="noopener" aria-label="LinkedIn">LinkedIn</a>
          <a href="https://www.instagram.com/ee.epictetus_/" target="_blank" rel="noopener" aria-label="Instagram">Instagram</a>
          <a href="https://github.com/epictetushmu" target="_blank" rel="noopener" aria-label="GitHub">GitHub</a>
        </div>
      </div>
    </div>
    <div class="container footer-bottom">
      <small>{{ t('footer.rights', { year }) }}</small>
      <small class="text-muted">
        {{ t('footer.projectOf') }}
        <a href="https://ee.hmu.gr" target="_blank" rel="noopener">{{ t('footer.department') }}</a>
      </small>
    </div>
  </footer>
</template>

<style scoped src="@/css/components/Footer.css"></style>
