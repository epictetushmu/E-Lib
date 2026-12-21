<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'
import { useI18n } from 'vue-i18n'
import * as usersApi from '@/api/users'
import * as booksApi from '@/api/books'
import * as friendsApi from '@/api/friends'
import { isApiSuccess, apiErrorMessage, requestErrorMessage, type ApiError } from '@/types/api'
import type { Book } from '@/types/book'
import { idToString, type LoanRecord } from '@/types/book'
import LoanStatus from '@/components/LoanStatus.vue'
import { shortDate, shortDateTime } from '@/utils/date'
import { useAuthStore } from '@/stores/auth'
import { useToast } from '@/composables/useToast'
import BookCard from '@/components/BookCard.vue'

const auth = useAuthStore()
const route = useRoute()
const toast = useToast()
const { t } = useI18n()

const tabs = ['saved', 'loans', 'friends', 'notifications', 'downloaded', 'account'] as const
type Tab = (typeof tabs)[number]
const activeTab = ref<Tab>('saved')

const profileLoading = ref(true)
const email = ref('')
const memberSince = ref('')

const savedBooks = ref<Book[]>([])
const savedLoading = ref(true)
const savedError = ref('')

const downloadedBooks = ref<Book[]>([])
const downloadedLoading = ref(true)
const downloadedLoaded = ref(false)
const downloadedError = ref('')

// Seeded synchronously from the cached login/profile state (not just left
// blank until loadProfile()'s GET resolves) so the field always shows
// something immediately; usernameTouched then stops that GET from clobbering
// an edit the user already started typing before it resolves.
const usernameInput = ref(auth.username ?? '')
const usernameTouched = ref(false)
const usernameSaving = ref(false)
const usernameError = ref('')

const currentPassword = ref('')
const newPassword = ref('')
const confirmPassword = ref('')
const passwordSaving = ref(false)
const passwordError = ref('')
const passwordSuccess = ref('')

const avatarInitial = computed(() => (auth.username || '?').charAt(0).toUpperCase())

async function loadProfile() {
  profileLoading.value = true
  try {
    const response = await usersApi.getProfile()
    const body = response.data
    if (isApiSuccess(body)) {
      email.value = body.data.email
      if (!usernameTouched.value) {
        usernameInput.value = body.data.username
      }
      auth.setProfile({
        id: body.data._id,
        email: body.data.email,
        username: body.data.username,
        isAdmin: body.data.isAdmin,
      })
      if (body.data.createdAt) {
        memberSince.value = body.data.createdAt
      }
    }
  } finally {
    profileLoading.value = false
  }
}

async function loadSaved() {
  savedLoading.value = true
  savedError.value = ''
  try {
    const response = await usersApi.getSavedBooks()
    const body = response.data
    savedBooks.value = isApiSuccess(body) ? body.data : []
  } catch {
    savedError.value = t('profile.saved.loadError')
  } finally {
    savedLoading.value = false
  }
}

async function loadDownloaded() {
  if (downloadedLoaded.value) return
  downloadedLoading.value = true
  downloadedError.value = ''
  try {
    const response = await usersApi.getDownloadedBooks()
    const body = response.data
    downloadedBooks.value = isApiSuccess(body) ? body.data : []
    downloadedLoaded.value = true
  } catch {
    downloadedError.value = t('profile.downloaded.loadError')
  } finally {
    downloadedLoading.value = false
  }
}

const loans = ref<LoanRecord[] | null>(null)
const notifications = ref<usersApi.UserNotification[]>([])
const unread = computed(() => notifications.value.filter((n) => !n.read).length)

async function loadLoans() {
  try {
    const { data: body } = await usersApi.getMyLoans()
    loans.value = isApiSuccess(body) ? body.data : []
  } catch {
    loans.value = []
  }
}

async function renewLoan(l: LoanRecord) {
  try {
    const { data: body } = await booksApi.renewBook(l.book_id)
    if (isApiSuccess(body)) {
      toast.success(t('profile.loans.renewedUntil', { date: shortDate(body.data.due_at) }))
      await loadLoans()
    } else {
      toast.error(apiErrorMessage(body as ApiError, t('profile.loans.renewFailed')))
    }
  } catch (err) {
    toast.error(requestErrorMessage(err, t('profile.loans.renewFailed')))
  }
}

async function loadNotifications() {
  try {
    const { data: body } = await usersApi.getNotifications()
    if (isApiSuccess(body)) notifications.value = body.data
  } catch {
    // The badge is a convenience; the tab retries when opened.
  }
}

const friends = ref<friendsApi.Friend[] | null>(null)
const incoming = computed(() => (friends.value ?? []).filter((f) => f.status === 'incoming'))
const sharing = ref<friendsApi.Sharing | null>(null)
// Labels are profile.sharing.options.<key>.
const sharingOptions: (keyof friendsApi.Sharing)[] = ['saved', 'reviews', 'loans', 'downloads', 'notes']
// Requests that need an answer first, then friends, then requests still waiting on the other reader.
const friendGroups = computed(() =>
  (
    [
      { status: 'incoming', title: 'profile.friends.groups.incoming' },
      { status: 'friends', title: 'profile.friends.groups.friends' },
      { status: 'outgoing', title: 'profile.friends.groups.outgoing' },
    ] as const
  ).map((g) => ({ ...g, items: (friends.value ?? []).filter((f) => f.status === g.status) })),
)
const friendEmail = ref('')
const friendSending = ref(false)

async function loadFriends() {
  try {
    const { data: body } = await friendsApi.getFriends()
    friends.value = isApiSuccess(body) ? body.data : []
  } catch {
    friends.value = []
  }
}

async function loadSharing() {
  try {
    const { data: body } = await friendsApi.getSharing()
    if (isApiSuccess(body)) sharing.value = body.data
  } catch {
    // The switches stay hidden; the tab retries when reopened.
  }
}

async function toggleSharing(key: keyof friendsApi.Sharing, value: boolean) {
  try {
    const { data: body } = await friendsApi.setSharing({ [key]: value })
    if (isApiSuccess(body)) {
      sharing.value = body.data
      return
    }
    toast.error(apiErrorMessage(body as ApiError, t('profile.sharing.saveFailed')))
  } catch (err) {
    toast.error(requestErrorMessage(err, t('profile.sharing.saveFailed')))
  }
  await loadSharing() // put the checkbox back to what's stored
}

async function sendFriendRequest() {
  if (!friendEmail.value.trim()) return
  friendSending.value = true
  try {
    const { data: body } = await friendsApi.sendRequest(friendEmail.value.trim())
    if (isApiSuccess(body)) {
      toast.success(body.data)
      friendEmail.value = ''
      await loadFriends()
    } else {
      toast.error(apiErrorMessage(body as ApiError, t('profile.friends.sendFailed')))
    }
  } catch (err) {
    toast.error(requestErrorMessage(err, t('profile.friends.sendFailed')))
  } finally {
    friendSending.value = false
  }
}

async function answerFriend(f: friendsApi.Friend, accept: boolean) {
  if (f.status === 'friends' && !confirm(t('profile.friends.confirmRemove', { name: f.username }))) return
  try {
    const { data: body } = accept ? await friendsApi.acceptRequest(f.user_id) : await friendsApi.removeFriend(f.user_id)
    if (!isApiSuccess(body)) toast.error(apiErrorMessage(body as ApiError, t('common.somethingWentWrong')))
  } catch (err) {
    toast.error(requestErrorMessage(err, t('common.somethingWentWrong')))
  }
  await loadFriends()
}

function selectTab(tab: Tab) {
  activeTab.value = tab
  if (tab === 'downloaded') {
    loadDownloaded()
  } else if (tab === 'loans') {
    loadLoans()
  } else if (tab === 'friends') {
    loadFriends()
    loadSharing()
  } else if (tab === 'notifications') {
    loadNotifications().then(() => {
      if (unread.value) usersApi.markNotificationsRead().catch(() => {})
    })
  }
}

async function removeSavedBook(book: Book) {
  const id = idToString(book._id)
  try {
    const response = await usersApi.removeBook(id)
    const body = response.data
    if (isApiSuccess(body)) {
      savedBooks.value = savedBooks.value.filter((b) => idToString(b._id) !== id)
      toast.success(t('profile.saved.removed'))
    } else {
      toast.error(apiErrorMessage(body as ApiError, t('profile.saved.removeFailed')))
    }
  } catch {
    toast.error(t('profile.saved.removeError'))
  }
}

async function saveUsername() {
  usernameError.value = ''
  const trimmed = usernameInput.value.trim()
  if (trimmed.length < 3) {
    usernameError.value = t('profile.account.usernameTooShort')
    return
  }
  usernameSaving.value = true
  try {
    const response = await usersApi.updateProfile(trimmed)
    const body = response.data
    if (isApiSuccess(body)) {
      auth.setProfile({
        id: auth.profile?.id ?? '',
        email: email.value,
        username: trimmed,
        isAdmin: auth.isAdmin,
      })
      toast.success(t('profile.account.usernameUpdated'))
    } else {
      usernameError.value = apiErrorMessage(body as ApiError, t('profile.account.usernameFailed'))
    }
  } catch (err) {
    usernameError.value = requestErrorMessage(err, t('profile.account.errorTryAgain'))
  } finally {
    usernameSaving.value = false
  }
}

async function submitPasswordChange() {
  passwordError.value = ''
  passwordSuccess.value = ''

  if (newPassword.value !== confirmPassword.value) {
    passwordError.value = t('profile.account.passwordMismatch')
    return
  }
  if (newPassword.value.length < 8) {
    passwordError.value = t('profile.account.passwordTooShort')
    return
  }

  passwordSaving.value = true
  try {
    const response = await usersApi.changePassword(currentPassword.value, newPassword.value)
    const body = response.data
    if (isApiSuccess(body)) {
      passwordSuccess.value = t('profile.account.passwordUpdatedFull')
      toast.success(t('profile.account.passwordUpdated'))
      currentPassword.value = ''
      newPassword.value = ''
      confirmPassword.value = ''
    } else {
      passwordError.value = apiErrorMessage(body as ApiError, t('profile.account.passwordFailed'))
    }
  } catch (err) {
    passwordError.value = requestErrorMessage(err, t('profile.account.passwordFailedRetry'))
  } finally {
    passwordSaving.value = false
  }
}

onMounted(() => {
  loadProfile()
  loadSaved()
  loadNotifications()
  // /profile?tab=friends — where the friend page's back link lands. Opening the Friends tab loads friends and
  // sharing itself; otherwise load them now, for the requests badge and so the tab opens complete.
  const tab = typeof route.query.tab === 'string' && tabs.includes(route.query.tab as Tab) ? (route.query.tab as Tab) : null
  if (tab) selectTab(tab)
  if (tab !== 'friends') {
    loadFriends()
    loadSharing()
  }
})
</script>

<template>
  <div class="container profile-page" data-testid="profile-page">
    <div class="card profile-header">
      <div class="avatar-lg">{{ avatarInitial }}</div>
      <div>
        <h1 data-testid="profile-username-heading">{{ auth.username || t('profile.user') }}</h1>
        <p class="text-muted" data-testid="profile-email">{{ profileLoading ? t('common.loading') : email }}</p>
        <p v-if="memberSince" class="text-muted small" data-testid="profile-member-since">{{ t('profile.memberSince', { date: shortDate(memberSince) }) }}</p>
      </div>
    </div>

    <div class="tabs">
      <button
        type="button"
        :class="{ active: activeTab === 'saved' }"
        data-testid="profile-tab-saved"
        @click="selectTab('saved')"
      >
        {{ t('profile.tabs.saved') }}
      </button>
      <button
        type="button"
        :class="{ active: activeTab === 'loans' }"
        data-testid="profile-tab-loans"
        @click="selectTab('loans')"
      >
        {{ t('profile.tabs.loans') }}
      </button>
      <button
        type="button"
        :class="{ active: activeTab === 'friends' }"
        data-testid="profile-tab-friends"
        @click="selectTab('friends')"
      >
        {{ t('profile.tabs.friends') }}<span v-if="incoming.length" class="unread-badge" :aria-label="t('profile.tabs.requestsCount', incoming.length)">{{ incoming.length }}</span>
      </button>
      <button
        type="button"
        :class="{ active: activeTab === 'notifications' }"
        data-testid="profile-tab-notifications"
        @click="selectTab('notifications')"
      >
        {{ t('profile.tabs.notifications') }}<span v-if="unread" class="unread-badge" :aria-label="t('profile.tabs.unreadCount', unread)">{{ unread }}</span>
      </button>
      <button
        type="button"
        :class="{ active: activeTab === 'downloaded' }"
        data-testid="profile-tab-downloaded"
        @click="selectTab('downloaded')"
      >
        {{ t('profile.tabs.downloaded') }}
      </button>
      <button
        type="button"
        :class="{ active: activeTab === 'account' }"
        data-testid="profile-tab-account"
        @click="selectTab('account')"
      >
        {{ t('profile.tabs.account') }}
      </button>
    </div>

    <section v-if="activeTab === 'saved'" class="tab-panel">
      <div v-if="savedLoading" class="spinner" role="status" :aria-label="t('profile.saved.loading')"></div>
      <p v-else-if="savedError" class="text-muted">{{ savedError }}</p>
      <div v-else-if="!savedBooks.length" class="empty-state">
        <p>{{ t('profile.saved.empty') }}</p>
        <RouterLink to="/browse" class="btn btn-primary">{{ t('profile.browseBooks') }}</RouterLink>
      </div>
      <div v-else class="grid-books">
        <BookCard v-for="book in savedBooks" :key="String(book._id)" :book="book" removable @remove="removeSavedBook(book)" />
      </div>
    </section>

    <section v-else-if="activeTab === 'loans'" class="tab-panel">
      <div v-if="loans === null" class="spinner" role="status" :aria-label="t('profile.loans.loading')"></div>
      <div v-else-if="!loans.length" class="empty-state">
        <p>{{ t('profile.loans.empty') }}</p>
        <RouterLink to="/browse" class="btn btn-primary">{{ t('profile.browseBooks') }}</RouterLink>
      </div>
      <ul v-else class="loan-list" data-testid="my-loans">
        <li v-for="l in loans" :key="l.id" class="card loan-item">
          <div class="loan-main">
            <RouterLink v-if="l.book_title" :to="`/books/${l.book_id}`" class="loan-title">{{ l.book_title }}</RouterLink>
            <span v-else class="loan-title text-muted">{{ t('common.deletedBook') }}</span>
            <span class="loan-when">
              <template v-if="l.status === 'reserved'">
                {{ t(l.kind === 'physical' ? 'profile.loans.pickUpBy' : 'profile.loans.startReadingBy', { date: shortDate(l.pickup_by) }) }}
              </template>
              <template v-else-if="l.status === 'out' || l.status === 'active'">{{ t('profile.loans.due', { date: shortDate(l.due_at) }) }}</template>
              <template v-else-if="l.status === 'overdue'">{{ t('profile.loans.wasDue', { date: shortDate(l.due_at) }) }}</template>
              <template v-else-if="l.returned_at">{{ t('profile.loans.returnedOn', { date: shortDate(l.returned_at) }) }}</template>
              <template v-else>{{ shortDate(l.borrowed_at ?? l.reserved_at) }}</template>
              · {{ l.kind === 'physical' ? t('profile.loans.physical') : 'PDF' }}
            </span>
          </div>
          <div class="loan-side">
            <button
              v-if="(l.status === 'out' || l.status === 'active') && l.renewals < 2"
              type="button"
              class="btn btn-outline btn-sm"
              @click="renewLoan(l)"
            >
              {{ t('profile.loans.renew') }}
            </button>
            <LoanStatus :status="l.status" />
          </div>
        </li>
      </ul>
    </section>

    <section v-else-if="activeTab === 'friends'" class="tab-panel friends-panel">
      <div class="friends-main">
        <div v-if="friends === null" class="spinner" role="status" :aria-label="t('profile.friends.loading')"></div>
        <div v-else-if="!friends.length" class="empty-state">
          <p>{{ t('profile.friends.empty') }}</p>
        </div>
        <template v-else>
          <template v-for="group in friendGroups" :key="group.status">
            <h3 v-if="group.items.length" class="friends-heading">{{ t(group.title) }}</h3>
            <ul v-if="group.items.length" class="loan-list" data-testid="friends">
              <li v-for="f in group.items" :key="f.user_id" class="card loan-item" :class="{ unread: f.status === 'incoming' }">
                <div class="loan-main">
                  <RouterLink v-if="f.status === 'friends'" :to="`/friends/${f.user_id}`" class="loan-title">{{ f.username }}</RouterLink>
                  <span v-else class="loan-title">{{ f.username }}</span>
                  <span class="loan-when">
                    <template v-if="f.status === 'friends'">{{ t('profile.friends.since', { date: shortDate(f.since) }) }}</template>
                    <template v-else-if="f.status === 'incoming'">{{ t('profile.friends.wantsToBeFriend') }}</template>
                    <template v-else>{{ t('profile.friends.sentOn', { date: shortDate(f.since) }) }}</template>
                  </span>
                </div>
                <div class="loan-side">
                  <button v-if="f.status === 'incoming'" type="button" class="btn btn-primary btn-sm" @click="answerFriend(f, true)">
                    {{ t('profile.friends.accept') }}
                  </button>
                  <button type="button" class="btn btn-outline btn-sm" @click="answerFriend(f, false)">
                    {{ f.status === 'friends' ? t('profile.friends.remove') : f.status === 'incoming' ? t('profile.friends.decline') : t('profile.friends.cancelRequest') }}
                  </button>
                </div>
              </li>
            </ul>
          </template>
        </template>
      </div>

      <aside class="friends-aside">
        <form class="card account-card" data-testid="friend-request-form" @submit.prevent="sendFriendRequest">
          <h3>{{ t('profile.friends.addTitle') }}</h3>
          <p class="text-muted small">{{ t('profile.friends.addHint') }}</p>
          <div class="form-field">
            <label for="friend-email">{{ t('profile.friends.theirEmail') }}</label>
            <input id="friend-email" v-model="friendEmail" type="email" required autocomplete="off" data-testid="friend-email-input" />
          </div>
          <button type="submit" class="btn btn-primary" :disabled="friendSending">
            {{ friendSending ? t('profile.friends.sending') : t('profile.friends.sendRequest') }}
          </button>
        </form>

        <div
          v-if="sharing"
          class="card account-card"
          role="group"
          aria-labelledby="sharing-heading"
          data-testid="sharing-settings"
        >
          <h3 id="sharing-heading">{{ t('profile.sharing.title') }}</h3>
          <label v-for="key in sharingOptions" :key="key" class="sharing-option">
            <input
              type="checkbox"
              :checked="sharing[key]"
              :data-testid="`sharing-${key}`"
              @change="toggleSharing(key, ($event.target as HTMLInputElement).checked)"
            />
            {{ t(`profile.sharing.options.${key}`) }}
          </label>
          <p class="text-muted small sharing-hint">{{ t('profile.sharing.hint') }}</p>
        </div>
      </aside>
    </section>

    <section v-else-if="activeTab === 'notifications'" class="tab-panel">
      <div v-if="!notifications.length" class="empty-state">
        <p>{{ t('profile.notifications.empty') }}</p>
      </div>
      <ul v-else class="loan-list" data-testid="notifications">
        <li v-for="n in notifications" :key="n.id" class="card loan-item" :class="{ unread: !n.read }">
          <div class="loan-main">
            <span>{{ n.message }}</span>
            <span class="loan-when">{{ shortDateTime(n.created_at) }}</span>
          </div>
          <div class="loan-side">
            <RouterLink v-if="n.book_id" :to="`/books/${n.book_id}`" class="link-btn">{{ t('profile.notifications.openBook') }}</RouterLink>
          </div>
        </li>
      </ul>
    </section>

    <section v-else-if="activeTab === 'downloaded'" class="tab-panel">
      <div v-if="downloadedLoading" class="spinner" role="status" :aria-label="t('profile.downloaded.loading')"></div>
      <p v-else-if="downloadedError" class="text-muted">{{ downloadedError }}</p>
      <div v-else-if="!downloadedBooks.length" class="empty-state">
        <p>{{ t('profile.downloaded.empty') }}</p>
        <RouterLink to="/browse" class="btn btn-primary">{{ t('profile.browseBooks') }}</RouterLink>
      </div>
      <div v-else class="grid-books">
        <BookCard v-for="book in downloadedBooks" :key="String(book._id)" :book="book" />
      </div>
    </section>

    <section v-else class="tab-panel account-panel">
      <div class="card account-card">
        <h3>{{ t('profile.account.editUsername') }}</h3>
        <p v-if="usernameError" class="alert alert-danger" data-testid="profile-username-error">{{ usernameError }}</p>
        <div class="form-field">
          <label for="profile-username">{{ t('common.username') }}</label>
          <input
            id="profile-username"
            v-model="usernameInput"
            type="text"
            minlength="3"
            required
            data-testid="profile-username-input"
            @input="usernameTouched = true"
          />
        </div>
        <button
          type="button"
          class="btn btn-primary"
          :disabled="usernameSaving"
          data-testid="profile-save-username"
          @click="saveUsername"
        >
          {{ usernameSaving ? t('profile.saving') : t('common.save') }}
        </button>
      </div>

      <div class="card account-card">
        <h3>{{ t('profile.account.changePassword') }}</h3>
        <p v-if="passwordError" class="alert alert-danger" data-testid="profile-password-feedback">{{ passwordError }}</p>
        <p v-if="passwordSuccess" class="alert alert-success" data-testid="profile-password-feedback">{{ passwordSuccess }}</p>
        <form @submit.prevent="submitPasswordChange">
          <div class="form-field">
            <label for="current-password">{{ t('profile.account.currentPassword') }}</label>
            <input
              id="current-password"
              v-model="currentPassword"
              type="password"
              autocomplete="current-password"
              required
              data-testid="profile-current-password"
            />
          </div>
          <div class="form-field">
            <label for="new-password">{{ t('profile.account.newPassword') }}</label>
            <input
              id="new-password"
              v-model="newPassword"
              type="password"
              minlength="8"
              autocomplete="new-password"
              required
              data-testid="profile-new-password"
            />
          </div>
          <div class="form-field">
            <label for="confirm-new-password">{{ t('profile.account.confirmPassword') }}</label>
            <input
              id="confirm-new-password"
              v-model="confirmPassword"
              type="password"
              minlength="8"
              autocomplete="new-password"
              required
              data-testid="profile-confirm-new-password"
            />
          </div>
          <button type="submit" class="btn btn-primary" :disabled="passwordSaving" data-testid="profile-update-password">
            {{ passwordSaving ? t('profile.account.updating') : t('profile.account.updatePassword') }}
          </button>
        </form>
      </div>
    </section>
  </div>
</template>

<style scoped src="@/css/views/Profile.css"></style>
