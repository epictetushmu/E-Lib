import { createI18n } from 'vue-i18n'
import en from '@/locales/en.json'
import el from '@/locales/el.json'

export type Locale = 'el' | 'en'
export const LOCALES: Locale[] = ['el', 'en']
const STORAGE_KEY = 'e-lib.locale'

// Assignable both ways = identical key sets: a key missing from either locale fails the typecheck.
export const localesMatch: [typeof en, typeof el] = [el, en]

function initialLocale(): Locale {
  try {
    const saved = localStorage.getItem(STORAGE_KEY)
    if (saved === 'el' || saved === 'en') return saved
  } catch {
    // Storage blocked: fall through to the browser language.
  }
  return navigator.language?.toLowerCase().startsWith('el') ? 'el' : 'en'
}

const i18n = createI18n<[typeof en], Locale, false>({
  legacy: false,
  locale: initialLocale(),
  fallbackLocale: 'en',
  messages: { en, el },
})

document.documentElement.lang = i18n.global.locale.value

export function setLocale(locale: Locale) {
  i18n.global.locale.value = locale
  document.documentElement.lang = locale
  try {
    localStorage.setItem(STORAGE_KEY, locale)
  } catch {
    // Not remembered across visits, but the switch still applies.
  }
}

/** For .ts code outside components (stores, composables); components use useI18n(). */
export const t = i18n.global.t

export default i18n
