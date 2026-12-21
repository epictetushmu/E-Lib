<script setup lang="ts">
import { computed, ref } from 'vue'
import { apa, bibtex, ris, type CitableBook } from '@/utils/citation'
import { downloadBlob } from '@/utils/dom'
import { useToast } from '@/composables/useToast'

/** "Cite" button + a native modal <dialog> (Escape and the focus trap come with it) with APA / BibTeX / RIS. */
const props = defineProps<{ book: CitableBook; url: string }>()

const toast = useToast()
const dialog = ref<HTMLDialogElement | null>(null)
// Focus goes back here on close: Safari doesn't focus a clicked button, so it has nothing to restore by itself.
const opener = ref<HTMLButtonElement | null>(null)
const format = ref<'apa' | 'bibtex' | 'ris'>('apa')

const formats = [
  { id: 'apa', label: 'APA' },
  { id: 'bibtex', label: 'BibTeX' },
  { id: 'ris', label: 'RIS' },
] as const

const apaParts = computed(() => apa(props.book, props.url))
const text = computed(() => {
  if (format.value === 'bibtex') return bibtex(props.book, props.url)
  if (format.value === 'ris') return ris(props.book, props.url)
  const { before, title, after } = apaParts.value
  return before + title + after
})
const label = computed(() => formats.find((f) => f.id === format.value)!.label)

const copyFailed = ref(false)

/** Closes on success: toasts sit under a modal dialog's backdrop. A failure is shown in the dialog instead. */
async function copy() {
  copyFailed.value = false
  try {
    await navigator.clipboard.writeText(text.value)
    dialog.value?.close()
    toast.success(`${label.value} citation copied`)
  } catch {
    copyFailed.value = true
  }
}

function download() {
  const [ext, type] = format.value === 'bibtex' ? ['bib', 'application/x-bibtex'] : ['ris', 'application/x-research-info-systems']
  // Blob strings are written as UTF-8, so Greek survives.
  downloadBlob(new Blob([text.value], { type: `${type};charset=utf-8` }), `${props.book.title || 'citation'}.${ext}`)
}
</script>

<template>
  <button
    ref="opener"
    type="button"
    class="btn btn-outline cite-button"
    aria-haspopup="dialog"
    data-testid="cite-button"
    @click="dialog?.showModal()"
  >
    Cite
  </button>

  <dialog
    ref="dialog"
    class="cite-dialog dialog-shell"
    aria-labelledby="cite-dialog-title"
    data-testid="cite-dialog"
    @close="opener?.focus(); copyFailed = false"
  >
    <div class="dialog-head">
      <h2 id="cite-dialog-title">Cite this book</h2>
      <button type="button" class="dialog-close" aria-label="Close" @click="dialog?.close()">&times;</button>
    </div>

    <fieldset class="cite-formats">
      <legend class="visually-hidden">Citation format</legend>
      <label v-for="f in formats" :key="f.id">
        <input v-model="format" type="radio" name="cite-format" :value="f.id" />
        <span>{{ f.label }}</span>
      </label>
    </fieldset>

    <p v-if="format === 'apa'" class="cite-output" data-testid="cite-output">{{ apaParts.before }}<i>{{ apaParts.title }}</i>{{ apaParts.after }}</p>
    <pre v-else class="cite-output" tabindex="0" :aria-label="`${label} citation`" data-testid="cite-output">{{ text }}</pre>

    <p v-if="copyFailed" class="cite-error" role="alert">Could not copy. Select the text above and copy it instead.</p>

    <div class="cite-actions">
      <button type="button" class="btn btn-primary" data-testid="cite-copy" @click="copy">Copy</button>
      <button v-if="format !== 'apa'" type="button" class="btn btn-outline" data-testid="cite-download" @click="download">
        Download .{{ format === 'bibtex' ? 'bib' : 'ris' }}
      </button>
    </div>
  </dialog>
</template>

<style scoped src="@/css/components/CiteDialog.css"></style>
