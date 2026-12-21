<script setup lang="ts">
import { ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useToast } from '@/composables/useToast'
import * as usersApi from '@/api/users'
import { isApiSuccess, apiErrorMessage, requestErrorMessage, type ApiError } from '@/types/api'

const emit = defineEmits<{ success: []; 'switch-to-login': [] }>()

const toast = useToast()
const { t } = useI18n()

const username = ref('')
const email = ref('')
const password = ref('')
const confirmPassword = ref('')
const terms = ref(false)
const error = ref('')
const success = ref('')
const submitting = ref(false)

function validate(): string | null {
  if (!username.value || !email.value || !password.value || !confirmPassword.value) {
    return t('auth.validation.required')
  }
  if (password.value !== confirmPassword.value) {
    return t('auth.validation.mismatch')
  }
  if (password.value.length < 8) {
    return t('auth.validation.tooShort')
  }
  if (!/\d/.test(password.value)) {
    return t('auth.validation.needsNumber')
  }
  if (!/[!@#$%^&*(),.?":{}|<>]/.test(password.value)) {
    return t('auth.validation.needsSpecial')
  }
  if (!terms.value) {
    return t('auth.validation.needsTerms')
  }
  return null
}

async function handleSubmit() {
  error.value = ''
  success.value = ''
  const validationError = validate()
  if (validationError) {
    error.value = validationError
    return
  }

  submitting.value = true
  try {
    const response = await usersApi.signup(username.value.trim(), email.value.trim(), password.value)
    const body = response.data
    if (isApiSuccess(body)) {
      success.value = t('auth.accountCreated')
      toast.success(t('auth.accountCreatedToast'))
      emit('success')
      setTimeout(() => emit('switch-to-login'), 1200)
    } else {
      error.value = apiErrorMessage(body as ApiError, t('auth.signupFailed'))
    }
  } catch (err) {
    error.value = requestErrorMessage(err, t('auth.signupError'))
  } finally {
    submitting.value = false
  }
}
</script>

<template>
  <form class="signup-form" data-testid="signup-form" @submit.prevent="handleSubmit">
    <h2>{{ t('auth.createAccount') }}</h2>
    <p v-if="error" class="alert alert-danger" role="alert" data-testid="signup-error">{{ error }}</p>
    <p v-if="success" class="alert alert-success" role="status" data-testid="signup-success">{{ success }}</p>

    <div class="form-field">
      <label for="signup-username">{{ t('common.username') }}</label>
      <input
        id="signup-username"
        v-model="username"
        type="text"
        required
        autocomplete="name"
        data-testid="signup-username"
      />
    </div>
    <div class="form-field">
      <label for="signup-email">{{ t('common.email') }}</label>
      <input id="signup-email" v-model="email" type="email" required autocomplete="email" data-testid="signup-email" />
    </div>
    <div class="form-field">
      <label for="signup-password">{{ t('common.password') }}</label>
      <input
        id="signup-password"
        v-model="password"
        type="password"
        minlength="8"
        required
        autocomplete="new-password"
        data-testid="signup-password"
      />
      <small class="text-muted">{{ t('auth.passwordHint') }}</small>
    </div>
    <div class="form-field">
      <label for="signup-confirm">{{ t('auth.confirmPassword') }}</label>
      <input
        id="signup-confirm"
        v-model="confirmPassword"
        type="password"
        required
        autocomplete="new-password"
        data-testid="signup-confirm"
      />
    </div>
    <label class="terms-check">
      <input v-model="terms" type="checkbox" required data-testid="signup-terms" />
      <i18n-t keypath="auth.agreeTo" tag="span">
        <template #terms><a href="/terms" target="_blank">{{ t('auth.terms') }}</a></template>
      </i18n-t>
    </label>

    <button type="submit" class="btn btn-primary full-width" :disabled="submitting" data-testid="signup-submit">
      {{ submitting ? t('auth.creatingAccount') : t('auth.signUp') }}
    </button>

    <p class="switch-link">
      {{ t('auth.haveAccount') }}
      <a href="#" @click.prevent="emit('switch-to-login')">{{ t('auth.login') }}</a>
    </p>
  </form>
</template>

<style scoped src="@/css/components/SignupForm.css"></style>
