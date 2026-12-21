<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'
import { useI18n } from 'vue-i18n'
import * as booksApi from '@/api/books'
import * as reviewsApi from '@/api/reviews'
import * as usersApi from '@/api/users'
import * as adminApi from '@/api/admin'
import { isApiSuccess, apiErrorMessage, requestErrorMessage, type ApiError } from '@/types/api'
import type { Book } from '@/types/book'
import type { Review } from '@/types/review'
import { useAuthStore } from '@/stores/auth'
import { useToast } from '@/composables/useToast'
import { downloadBlob, onThumbnailError } from '@/utils/dom'
import StarRating from '@/components/StarRating.vue'
import SpineLabel from '@/components/SpineLabel.vue'
import { shortDate } from '@/utils/date'
import ReviewList from '@/components/ReviewList.vue'
import ReviewForm from '@/components/ReviewForm.vue'
import CiteDialog from '@/components/CiteDialog.vue'

const route = useRoute()
const auth = useAuthStore()
const toast = useToast()
const { t } = useI18n()
const bookId = route.params.id as string

const book = ref<Book | null>(null)
const reviews = ref<Review[]>([])
const loading = ref(true)
const notFound = ref(false)

const saving = ref(false)
const saved = ref(false)
const downloading = ref(false)

const bookUrl = `${location.origin}/books/${bookId}`
const cover = computed(() => book.value?.thumbnail || booksApi.thumbnailUrl(bookId))
const loan = computed(() => book.value?.loan ?? null)
const isPhysical = computed(() => book.value?.file_type === 'physical')
const isDownloadable = computed(() => book.value?.downloadable !== false && !loan.value && !isPhysical.value)
const lending = ref(false)
const checkoutEmail = ref('')

/** Where the caller stands with this book; drives the loan panel's headline and actions. */
const loanState = computed(() => {
  const l = loan.value
  if (!l) return 'reference'
  if (l.due_at) return 'out'
  if (l.pickup_by) return 'held'
  if (l.position) return 'queued'
  return l.available > 0 && !l.waiting ? 'open' : 'full'
})

const loanCopy = computed(() => {
  const l = loan.value
  const physical = isPhysical.value
  if (!l) return { headline: t('bookDetail.loan.referenceOnly'), detail: t('bookDetail.loan.readInLibrary') }
  switch (loanState.value) {
    case 'out':
      return physical
        ? { headline: t('bookDetail.loan.dueBack', { date: shortDate(l.due_at) }), detail: t('bookDetail.loan.returnToDesk') }
        : {
            headline: t('bookDetail.loan.yoursUntil', { date: shortDate(l.due_at) }),
            detail: t('bookDetail.loan.endsByItself'),
          }
    case 'held':
      return {
        headline: t('bookDetail.loan.heldUntil', { date: shortDate(l.pickup_by) }),
        detail: physical ? t('bookDetail.loan.pickUpAtDesk') : t('bookDetail.loan.startBefore'),
      }
    case 'queued':
      return {
        headline: t('bookDetail.loan.position', { position: l.position }),
        detail: physical ? t('bookDetail.loan.notifyPickup') : t('bookDetail.loan.notifyFree'),
      }
    case 'open':
      return physical
        ? {
            headline: t('bookDetail.loan.onShelf', { available: l.available, copies: l.copies }),
            detail: t('bookDetail.loan.reserveDetail', { pickup: t('common.days', l.pickup_days), loan: t('common.days', l.loan_days) }),
          }
        : {
            headline: t('bookDetail.loan.copiesFree', { available: l.available, copies: l.copies }, l.copies),
            detail: t('bookDetail.loan.borrowDetail', l.loan_days),
          }
    default:
      return {
        headline: t('bookDetail.loan.allOut', l.copies),
        detail: l.waiting ? t('bookDetail.loan.waiting', l.waiting) : t('bookDetail.loan.joinWaitlistHint'),
      }
  }
})
const myReview = computed(() => reviews.value.find((r) => r.user_id === auth.claims?.user_id))

async function loadReviews() {
  try {
    const reviewResponse = await reviewsApi.getReviews(bookId)
    const reviewBody = reviewResponse.data
    reviews.value = isApiSuccess(reviewBody) ? reviewBody.data : []
  } catch {
    reviews.value = []
  }
}

async function handleSave() {
  saving.value = true
  try {
    const response = await usersApi.saveBook(bookId)
    const body = response.data
    if (isApiSuccess(body)) {
      saved.value = true
      toast.success(t('bookDetail.savedToast'))
    } else {
      toast.error(apiErrorMessage(body as ApiError, t('bookDetail.saveFailed')))
    }
  } catch (err) {
    toast.error(requestErrorMessage(err, t('bookDetail.saveError')))
  } finally {
    saving.value = false
  }
}

/** Borrow (PDF) / reserve (physical) / return / cancel / desk checkout, then reload the loan state. */
async function lendingAction(request: () => Promise<{ data: unknown }>, success: string, failure: string) {
  lending.value = true
  try {
    const { data: body } = await request()
    if (isApiSuccess(body as ApiError)) {
      toast.success(success)
      await loadBook()
    } else {
      toast.error(apiErrorMessage(body as ApiError, failure))
    }
  } catch (err) {
    toast.error(requestErrorMessage(err, failure))
  } finally {
    lending.value = false
  }
}

const handleBorrow = () =>
  lendingAction(
    () => booksApi.borrowBook(bookId),
    isPhysical.value ? t('bookDetail.toast.reserved') : t('bookDetail.toast.borrowed'),
    isPhysical.value ? t('bookDetail.toast.reserveFailed') : t('bookDetail.toast.borrowFailed'),
  )

const handleReturn = () =>
  lendingAction(
    () => booksApi.returnBook(bookId),
    isPhysical.value ? t('bookDetail.toast.reservationCancelled') : t('bookDetail.toast.returned'),
    t('bookDetail.toast.tryAgain'),
  )

const handleRenew = () =>
  lendingAction(() => booksApi.renewBook(bookId), t('bookDetail.toast.renewed'), t('bookDetail.toast.renewFailed'))

const handleJoinWaitlist = () =>
  lendingAction(
    () => booksApi.joinWaitlist(bookId),
    t('bookDetail.toast.joinedWaitlist'),
    t('bookDetail.toast.joinFailed'),
  )

const handleLeaveWaitlist = () =>
  lendingAction(() => booksApi.leaveWaitlist(bookId), t('bookDetail.toast.leftWaitlist'), t('bookDetail.toast.tryAgain'))

const handleCheckout = () =>
  lendingAction(
    () => adminApi.checkOut(bookId, checkoutEmail.value.trim()),
    t('bookDetail.toast.checkedOut', { email: checkoutEmail.value.trim() }),
    t('bookDetail.toast.checkoutFailed'),
  ).then(() => (checkoutEmail.value = ''))

async function handleDownload() {
  downloading.value = true
  try {
    const response = await booksApi.downloadBook(bookId)
    downloadBlob(response.data, `${book.value?.title || 'book'}.pdf`)
  } catch {
    toast.error(t('bookDetail.downloadFailed'))
  } finally {
    downloading.value = false
  }
}

async function loadBook() {
  const { data: body } = await booksApi.getBook(bookId)
  if (isApiSuccess(body)) {
    book.value = body.data
    document.title = book.value.title || t('bookDetail.pageTitle')
  } else {
    notFound.value = true
  }
}

onMounted(async () => {
  try {
    await loadBook()
  } catch {
    notFound.value = true
  } finally {
    loading.value = false
  }

  await loadReviews()
})
</script>

<template>
  <div class="container detail-page">
    <div v-if="loading" class="spinner" role="status" :aria-label="t('bookDetail.loadingLabel')"></div>

    <div v-else-if="notFound" class="not-found">
      <h2>{{ t('bookDetail.notFound') }}</h2>
      <RouterLink to="/browse" class="btn btn-outline">{{ t('bookDetail.backToBrowse') }}</RouterLink>
    </div>

    <div v-else-if="book" class="detail-grid">
      <div class="cover-column">
        <img :src="cover" class="cover" :alt="t('bookDetail.coverAlt', { title: book.title })" @error="onThumbnailError" />

        <div class="actions">
          <section v-if="isPhysical || loan" class="loan-panel" :aria-label="t('bookDetail.borrowing')" data-testid="loan-panel">
            <div class="loan-head">
              <SpineLabel v-if="isPhysical && book.shelf_location" :call-number="book.shelf_location" />
              <div>
                <p class="loan-headline" :data-testid="`loan-state-${loanState}`">{{ loanCopy.headline }}</p>
                <p class="loan-detail">{{ loanCopy.detail }}</p>
              </div>
            </div>

            <div v-if="loan && auth.isAuthenticated" class="loan-actions">
              <template v-if="loanState === 'out'">
                <RouterLink v-if="!isPhysical" :to="`/read/${bookId}`" class="btn btn-primary" data-testid="read-loan-button">
                  {{ t('bookDetail.read') }}
                </RouterLink>
                <button
                  v-if="loan.renewals_left"
                  type="button"
                  class="btn btn-outline"
                  :disabled="lending"
                  data-testid="renew-button"
                  @click="handleRenew"
                >
                  {{ t('bookDetail.renewFor', loan.loan_days) }}
                </button>
                <button
                  v-if="!isPhysical"
                  type="button"
                  class="btn btn-outline"
                  :disabled="lending"
                  data-testid="return-button"
                  @click="handleReturn"
                >
                  {{ t('bookDetail.returnNow') }}
                </button>
              </template>
              <template v-else-if="loanState === 'held'">
                <button
                  v-if="!isPhysical"
                  type="button"
                  class="btn btn-primary"
                  :disabled="lending"
                  data-testid="start-reading-button"
                  @click="handleBorrow"
                >
                  {{ t('bookDetail.startReading') }}
                </button>
                <button
                  type="button"
                  class="btn btn-outline"
                  :disabled="lending"
                  data-testid="cancel-reservation-button"
                  @click="handleReturn"
                >
                  {{ isPhysical ? t('bookDetail.cancelReservation') : t('bookDetail.letItGo') }}
                </button>
              </template>
              <button
                v-else-if="loanState === 'queued'"
                type="button"
                class="btn btn-outline"
                :disabled="lending"
                data-testid="leave-waitlist-button"
                @click="handleLeaveWaitlist"
              >
                {{ t('bookDetail.leaveWaitlist') }}
              </button>
              <button
                v-else-if="loanState === 'open'"
                type="button"
                class="btn btn-primary"
                :disabled="lending"
                :data-testid="isPhysical ? 'reserve-button' : 'borrow-button'"
                @click="handleBorrow"
              >
                {{ isPhysical ? t('bookDetail.reserveForPickup') : t('bookDetail.borrowFor', loan.loan_days) }}
              </button>
              <button
                v-else-if="loanState === 'full'"
                type="button"
                class="btn btn-primary"
                :disabled="lending"
                data-testid="join-waitlist-button"
                @click="handleJoinWaitlist"
              >
                {{ t('bookDetail.joinWaitlist') }}
              </button>
            </div>

            <form
              v-if="auth.isAdmin && isPhysical && loan"
              class="checkout-form"
              data-testid="checkout-form"
              @submit.prevent="handleCheckout"
            >
              <label for="checkout-email">{{ t('bookDetail.checkoutLabel') }}</label>
              <div class="checkout-row">
                <input
                  id="checkout-email"
                  v-model="checkoutEmail"
                  type="email"
                  required
                  :placeholder="t('bookDetail.readerEmail')"
                  data-testid="checkout-email"
                />
                <button type="submit" class="btn btn-outline" :disabled="lending">{{ t('bookDetail.checkOut') }}</button>
              </div>
            </form>
          </section>
          <RouterLink
            v-else
            :to="`/read/${bookId}`"
            class="btn btn-outline full-width"
            data-testid="preview-button"
          >
            {{ t('bookDetail.onlinePreview') }}
          </RouterLink>
          <template v-if="auth.isAuthenticated">
            <button
              type="button"
              class="btn btn-outline full-width"
              :disabled="saving || saved"
              data-testid="save-button"
              @click="handleSave"
            >
              {{ saved ? t('bookDetail.savedToList') : saving ? t('bookDetail.saving') : t('bookDetail.saveToList') }}
            </button>
            <template v-if="isPhysical || loan"></template>
            <button
              v-else-if="isDownloadable"
              type="button"
              class="btn btn-primary full-width"
              :disabled="downloading"
              data-testid="download-button"
              @click="handleDownload"
            >
              {{ downloading ? t('bookDetail.downloading') : t('bookDetail.downloadPdf') }}
            </button>
            <button
              v-else
              type="button"
              class="btn btn-outline full-width"
              disabled
              :title="t('bookDetail.notDownloadable')"
              data-testid="download-disabled-button"
            >
              {{ t('bookDetail.downloadDisabled') }}
            </button>
          </template>
          <p v-else class="text-muted login-hint" data-testid="login-hint">
            <RouterLink :to="{ path: '/login', query: { redirect: route.fullPath } }">{{ t('bookDetail.loginLink') }}</RouterLink>
            {{ isPhysical ? t('bookDetail.loginTo.reserve') : loan ? t('bookDetail.loginTo.borrow') : t('bookDetail.loginTo.read') }}
          </p>
        </div>
      </div>

      <div class="info-column">
        <h1 data-testid="book-title">{{ book.title || t('bookDetail.untitled') }}</h1>

        <div v-if="book.average_rating" class="rating-row">
          <StarRating :rating="book.average_rating" />
          <span class="text-muted" data-testid="book-rating">({{ book.average_rating }})</span>
        </div>

        <div v-if="book.categories?.length" class="categories">
          <span v-for="category in book.categories" :key="category" class="badge">{{ category }}</span>
        </div>
        <p v-else class="badge standalone">{{ t('bookDetail.uncategorized') }}</p>

        <p class="description">{{ book.description || t('bookDetail.noDescription') }}</p>

        <div class="meta-grid">
          <div>
            <p><strong>{{ t('bookDetail.meta.author') }}</strong> {{ book.author || t('bookDetail.unknown') }}</p>
            <p v-if="book.published_date"><strong>{{ t('bookDetail.meta.published') }}</strong> {{ book.published_date }}</p>
            <p v-if="book.isbn"><strong>{{ t('bookDetail.meta.isbn') }}</strong> {{ book.isbn }}</p>
          </div>
          <div>
            <p v-if="book.language"><strong>{{ t('bookDetail.meta.language') }}</strong> {{ book.language }}</p>
            <p v-if="book.pages"><strong>{{ t('bookDetail.meta.pages') }}</strong> {{ book.pages }}</p>
            <p v-if="book.publisher"><strong>{{ t('bookDetail.meta.publisher') }}</strong> {{ book.publisher }}</p>
          </div>
        </div>
        <CiteDialog :book="book" :url="bookUrl" />

        <hr />
        <!-- Keyed so the form re-initialises from myReview once reviews load or a new review is saved. -->
        <ReviewForm
          v-if="auth.isAuthenticated"
          :key="myReview?.created_at ?? 'new'"
          :book-id="bookId"
          :existing="myReview"
          @submitted="loadReviews"
        />
        <p v-else class="alert alert-info">
          <RouterLink :to="{ path: '/login', query: { redirect: route.fullPath } }">{{ t('bookDetail.loginLink') }}</RouterLink>
          {{ t('bookDetail.loginTo.review') }}
        </p>
        <ReviewList :reviews="reviews" :book-id="bookId" @changed="loadReviews" />
      </div>
    </div>
  </div>
</template>

<style scoped src="@/css/views/BookDetail.css"></style>
