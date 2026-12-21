<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { MathfieldElement } from 'mathlive'
import katex from 'katex'
import 'katex/dist/katex.min.css'

/**
 * Visual equation editor: type maths the way it looks (1/2 becomes a fraction, sqrt a root),
 * or click a symbol. Hands back LaTeX, which is what notes store and KaTeX renders.
 */
const props = defineProps<{ latex?: string; display?: boolean; editing?: boolean }>()
const emit = defineEmits<{ insert: [latex: string, display: boolean]; close: [] }>()
const { t } = useI18n()

// MathLive draws with the KaTeX fonts already loaded above; no sounds.
MathfieldElement.fontsDirectory = null
MathfieldElement.soundsDirectory = null

const dialog = ref<HTMLDialogElement | null>(null)
const fieldHost = ref<HTMLElement | null>(null)
const display = ref(props.display ?? true)
const empty = ref(!props.latex)
let field: MathfieldElement | null = null

/** `#@` takes the current selection, `#?` is a box to fill in, `#0` places the cursor. */
const palette = computed(() => [
  {
    label: t('equation.groups.structures'),
    items: [
      { tex: '\\frac{a}{b}', insert: '\\frac{#@}{#?}', name: t('equation.symbols.fraction') },
      { tex: '\\sqrt{x}', insert: '\\sqrt{#0}', name: t('equation.symbols.sqrt') },
      { tex: '\\sqrt[n]{x}', insert: '\\sqrt[#?]{#0}', name: t('equation.symbols.nthRoot') },
      { tex: 'x^{n}', insert: '#@^{#?}', name: t('equation.symbols.power') },
      { tex: 'x_{i}', insert: '#@_{#?}', name: t('equation.symbols.subscript') },
      { tex: '\\left(x\\right)', insert: '\\left(#0\\right)', name: t('equation.symbols.brackets') },
      { tex: '\\sum_{i}^{n}', insert: '\\sum_{#?}^{#?}', name: t('equation.symbols.sum') },
      { tex: '\\int_{a}^{b}', insert: '\\int_{#?}^{#?}', name: t('equation.symbols.integral') },
      { tex: '\\lim_{x\\to a}', insert: '\\lim_{#?\\to#?}', name: t('equation.symbols.limit') },
      { tex: '\\binom{n}{k}', insert: '\\binom{#?}{#?}', name: t('equation.symbols.binomial') },
      { tex: '\\begin{pmatrix}a&b\\\\c&d\\end{pmatrix}', insert: '\\begin{pmatrix}#?&#?\\\\#?&#?\\end{pmatrix}', name: t('equation.symbols.matrix') },
      { tex: '\\vec{v}', insert: '\\vec{#0}', name: t('equation.symbols.vector') },
    ],
  },
  {
    label: t('equation.groups.relations'),
    items: [
      { tex: '\\le', insert: '\\le', name: t('equation.symbols.le') },
      { tex: '\\ge', insert: '\\ge', name: t('equation.symbols.ge') },
      { tex: '\\ne', insert: '\\ne', name: t('equation.symbols.ne') },
      { tex: '\\approx', insert: '\\approx', name: t('equation.symbols.approx') },
      { tex: '\\pm', insert: '\\pm', name: t('equation.symbols.pm') },
      { tex: '\\times', insert: '\\times', name: t('equation.symbols.times') },
      { tex: '\\cdot', insert: '\\cdot', name: t('equation.symbols.dot') },
      { tex: '\\infty', insert: '\\infty', name: t('equation.symbols.infinity') },
      { tex: '\\to', insert: '\\to', name: t('equation.symbols.arrow') },
      { tex: '\\Rightarrow', insert: '\\Rightarrow', name: t('equation.symbols.implies') },
      { tex: '\\in', insert: '\\in', name: t('equation.symbols.in') },
      { tex: '\\forall', insert: '\\forall', name: t('equation.symbols.forall') },
      { tex: '\\exists', insert: '\\exists', name: t('equation.symbols.exists') },
      { tex: '\\partial', insert: '\\partial', name: t('equation.symbols.partial') },
    ],
  },
  {
    label: t('equation.groups.greek'),
    items: ['alpha', 'beta', 'gamma', 'delta', 'epsilon', 'theta', 'lambda', 'mu', 'pi', 'sigma', 'phi', 'omega', 'Delta', 'Sigma', 'Omega'].map(
      (g) => ({ tex: `\\${g}`, insert: `\\${g}`, name: g }),
    ),
  },
])

function glyph(tex: string): string {
  return katex.renderToString(tex, { throwOnError: false })
}

function add(insert: string) {
  field?.executeCommand(['insert', insert, { selectionMode: 'placeholder' }])
  field?.focus()
}

/**
 * Puts the caret in the field. MathLive's focus() is a no-op while it believes it still has focus,
 * and it can miss losing focus (seen inside the highlight popover), so if the browser's focus
 * really is elsewhere, focus its internal input directly.
 */
function focusField() {
  if (!field) return
  field.focus()
  if (document.activeElement !== field) {
    field.shadowRoot?.querySelector<HTMLElement>('.ML__keyboard-sink')?.focus()
  }
}

// Choosing a placement shouldn't strand the caret on the radio button.
watch(display, focusField)

function submit() {
  const latex = field?.getValue('latex').trim() ?? ''
  if (latex) emit('insert', latex, display.value)
}

onMounted(() => {
  // Attach first: MathLive throws "Mathfield not mounted" if configured while detached.
  field = new MathfieldElement()
  fieldHost.value?.appendChild(field)
  field.value = props.latex ?? ''
  field.smartFence = true
  field.menuItems = []
  field.addEventListener('input', () => (empty.value = !field?.getValue('latex').trim()))
  field.addEventListener('keydown', (event) => {
    if (event.key === 'Enter' && (event.ctrlKey || event.metaKey)) {
      event.preventDefault()
      submit()
    }
  })

  // The on-screen symbol keyboard must live inside the modal, or it would sit behind it.
  if (dialog.value) window.mathVirtualKeyboard.container = dialog.value
  dialog.value?.showModal()
  field.focus()
})

onBeforeUnmount(() => {
  window.mathVirtualKeyboard.hide()
  window.mathVirtualKeyboard.container = document.body
})
</script>

<template>
  <!-- Esc closes this dialog only (MathLive cancels the native dialog cancel, so handle it here), never the popover underneath. -->
  <dialog
    ref="dialog"
    class="equation-dialog dialog-shell"
    aria-labelledby="equation-dialog-title"
    @cancel.prevent="emit('close')"
    @keydown.esc.stop="emit('close')"
  >
    <div class="equation-head dialog-head">
      <h2 id="equation-dialog-title">{{ editing ? t('equation.editTitle') : t('equation.title') }}</h2>
      <button type="button" class="equation-close dialog-close" :aria-label="t('common.close')" @click="emit('close')">&times;</button>
    </div>

    <!-- A click anywhere on the writing area, incl. its empty padding, lands in the field. -->
    <div ref="fieldHost" class="equation-field" @pointerup="focusField"></div>
    <i18n-t keypath="equation.tip" tag="p" class="equation-tip">
      <template #frac><kbd>1/2</kbd></template>
      <template #pow><kbd>^</kbd></template>
      <template #sqrt><kbd>sqrt</kbd></template>
      <template #alpha><kbd>alpha</kbd></template>
    </i18n-t>

    <div class="equation-palette">
      <section v-for="(group, gi) in palette" :key="gi" :aria-label="group.label">
        <h3>{{ group.label }}</h3>
        <div class="equation-keys">
          <!-- eslint-disable vue/no-v-html -- KaTeX output for our own fixed symbol list -->
          <button
            v-for="item in group.items"
            :key="item.insert"
            type="button"
            class="equation-key"
            :title="item.name"
            :aria-label="item.name"
            @mousedown.prevent
            @click="add(item.insert)"
            v-html="glyph(item.tex)"
          ></button>
          <!-- eslint-enable vue/no-v-html -->
        </div>
      </section>
    </div>

    <div class="equation-foot">
      <fieldset class="equation-mode">
        <legend class="visually-hidden">{{ t('equation.placement') }}</legend>
        <label @mousedown.prevent><input v-model="display" type="radio" :value="false" /> {{ t('equation.inline') }}</label>
        <label @mousedown.prevent><input v-model="display" type="radio" :value="true" /> {{ t('equation.block') }}</label>
      </fieldset>
      <div class="equation-actions">
        <button type="button" class="link-btn" @click="emit('close')">{{ t('common.cancel') }}</button>
        <button type="button" class="btn btn-primary" :disabled="empty" @click="submit">
          {{ editing ? t('equation.update') : t('equation.insert') }}
        </button>
      </div>
    </div>
  </dialog>
</template>

<style scoped src="@/css/components/EquationDialog.css"></style>
