<script setup lang="ts">
import { ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useAuth } from '../stores/auth'
import Alert from '../components/Alert.vue'

const auth = useAuth()
const route = useRoute()
const router = useRouter()

const step = ref<'email' | 'code'>('email')
const email = ref('')
const code = ref('')
const busy = ref(false)
const error = ref('')
const info = ref('')

async function sendCode() {
  error.value = ''
  busy.value = true
  try {
    info.value = (await auth.requestCode(email.value)).message
    step.value = 'code'
  } catch (e: any) {
    error.value = e.message
  } finally {
    busy.value = false
  }
}

async function verify() {
  error.value = ''
  busy.value = true
  try {
    await auth.verify(email.value, code.value)
    const redirect = typeof route.query.redirect === 'string' && route.query.redirect.startsWith('/') && !route.query.redirect.startsWith('//') ? route.query.redirect : '/'
    router.replace(redirect)
  } catch (e: any) {
    error.value = e.message
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <div class="mx-auto mt-16 max-w-sm">
    <h1 class="mb-1 flex items-center gap-2 text-3xl font-bold tracking-tight text-accent-600">
      <svg aria-hidden="true" viewBox="0 0 24 24" class="h-8 w-8" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
        <path d="M12 3l7 3v5c0 4.5-3 8.3-7 10-4-1.7-7-5.5-7-10V6l7-3z" />
        <circle cx="12" cy="11" r="2" />
        <path d="M12 13v3" />
      </svg>
      GateKeeper
    </h1>
    <p class="mb-6 text-sm text-slate-600">Request and manage access to our environments and tools.</p>
    <div class="card space-y-4 p-6">
      <Alert v-if="error">{{ error }}</Alert>

      <form v-if="step === 'email'" class="space-y-4" @submit.prevent="sendCode">
        <div>
          <label class="label" for="email">Work email</label>
          <input id="email" v-model="email" type="email" required autofocus autocomplete="email" class="input" />
        </div>
        <button class="btn-primary w-full" :disabled="busy">Email me a login code</button>
      </form>

      <form v-else class="space-y-4" @submit.prevent="verify">
        <Alert kind="info">{{ info }}</Alert>
        <div>
          <label class="label" for="code">6-digit code sent to {{ email }}</label>
          <input id="code" v-model="code" inputmode="numeric" pattern="\d{6}" maxlength="6" required autofocus autocomplete="one-time-code" class="input text-center text-lg tracking-[0.5em]" />
        </div>
        <button class="btn-primary w-full" :disabled="busy">Log in</button>
        <button type="button" class="w-full text-sm text-slate-500 hover:text-slate-700" @click="step = 'email'; code = ''">Use another email or send a new code</button>
      </form>
    </div>
  </div>
</template>
