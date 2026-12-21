import i18n from '@/i18n'

// Reading the locale ref here makes templates that call these re-render on a language switch.
const tag = () => (i18n.global.locale.value === 'el' ? 'el-GR' : 'en-GB')

/** Day/month/year in the active locale and the viewer's local time. Empty for null. */
export function shortDate(iso: string | null | undefined): string {
  if (!iso) return ''
  return new Date(iso).toLocaleDateString(tag(), { day: '2-digit', month: '2-digit', year: 'numeric' })
}

/** Date plus 24-hour time, in the active locale. */
export function shortDateTime(iso: string | null | undefined): string {
  if (!iso) return ''
  return new Date(iso).toLocaleString(tag(), {
    day: '2-digit',
    month: '2-digit',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
    hourCycle: 'h23',
  })
}

/** Server timestamps stored as "Y-m-d H:i:s" (UTC, see App/bootstrap.php) as ISO, so they show in local time. */
export function fromServerTime(value: string | null | undefined): string | null {
  if (!value) return null
  return value.includes('T') ? value : `${value.replace(' ', 'T')}Z`
}
