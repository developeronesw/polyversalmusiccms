<script setup lang="ts">
import { Link, useForm, usePage } from '@inertiajs/vue3'
import { computed, ref } from 'vue'
type Candidate = { version: string; sha256: string }
const props = defineProps<{
  version: string
  result?: {
    status: string
    version?: string
    tag?: string
    message: string
  } | null
  stageResult?: { status: string; version?: string; message: string } | null
  verificationReady: boolean
  managedEnabled: boolean
  candidates: Candidate[]
  activation?: { status?: string; version?: string }
}>()
const page = usePage()
const check = useForm({})
const stage = useForm({ tag: '' })
const approve = useForm({ version: '', sha256: '', password: '' })
const selected = ref('')
const consent = ref(false)
const candidate = computed(() =>
  props.candidates.find((c) => c.sha256 === selected.value),
)
const busy = computed(() =>
  ['pending', 'running', 'review_required'].includes(
    props.activation?.status || '',
  ),
)
function download() {
  if (props.result?.tag) {
    stage.tag = props.result.tag
    stage.post('/admin/updates/stage')
  }
}
function activate() {
  if (candidate.value && consent.value) {
    approve.version = candidate.value.version
    approve.sha256 = candidate.value.sha256
    approve.post('/admin/updates/activate', {
      onFinish: () => approve.reset('password'),
    })
  }
}
</script>
<template>
  <main class="mx-auto max-w-3xl p-6">
    <Link href="/admin" class="text-gold">← Label Control</Link>
    <header class="pv-title-row">
      <div>
        <p class="pv-eyebrow">SYSTEM / GITHUB</p>
        <h1>Software Updates</h1>
      </div>
    </header>
    <div class="grid gap-3 md:grid-cols-3 mb-5">
      <section class="panel">
        <small>Installed version</small>
        <h2>{{ version }}</h2>
        <a
          href="https://github.com/developeronesw/polyversalmusiccms/releases"
          rel="noopener noreferrer"
          target="_blank"
          class="text-gold"
          >GitHub releases ↗</a
        >
      </section>
      <section class="panel">
        <small>Release verification</small>
        <h2>
          {{
            verificationReady
              ? 'Public key present'
              : 'Signing key setup required'
          }}
        </h2>
        <p>Verified packages: {{ candidates.length }}</p>
      </section>
      <section class="panel">
        <small>Managed activation</small>
        <h2>{{ managedEnabled ? 'Enabled in configuration' : 'Disabled' }}</h2>
        <p>{{ activation?.status || 'No recorded request' }}</p>
      </section>
    </div>
    <section class="panel grid gap-4">
      <h2>Check for a signed release</h2>
      <p class="text-sm text-white/60">
        Official repository: developeronesw/polyversalmusiccms
      </p>
      <button
        class="btn"
        :disabled="check.processing || stage.processing"
        @click="check.post('/admin/updates/check')"
      >
        {{ check.processing ? 'Checking GitHub…' : 'Check for updates' }}
      </button>
      <div v-if="result">
        <p class="text-gold">{{ result.status }} {{ result.version }}</p>
        <p>{{ result.message }}</p>
      </div>
      <div class="border-t border-white/10 pt-4">
        <p class="mb-3 text-sm">
          {{
            verificationReady
              ? 'Release verification key configured.'
              : 'Release verification key has not been provisioned.'
          }}
        </p>
        <button
          class="btn"
          :disabled="
            !verificationReady ||
            result?.status !== 'available' ||
            !result?.tag ||
            stage.processing ||
            check.processing
          "
          @click="download"
        >
          {{
            stage.processing
              ? 'Verifying and staging…'
              : 'Verify & download release'
          }}
        </button>
        <p v-if="stageResult" class="mt-4 text-gold">
          {{ stageResult.message }}
        </p>
      </div>
    </section>
    <section class="panel grid gap-4 mt-5">
      <h2 class="text-xl">Activate a staged release</h2>
      <p v-if="!managedEnabled" class="text-sm text-white/60">
        Managed activation is disabled until a server operator provisions an
        isolated deployment service, trusted key, backup recipient and empty
        upgrade database.
      </p>
      <template v-else
        ><p class="text-sm text-white/60">
          The deployment service will only claim a release matching its
          root-owned approval plan. The website may enter maintenance mode.
          Unclaimed requests expire after one hour.
        </p>
        <p v-if="activation?.status" class="text-gold">
          Latest request: {{ activation.status }} {{ activation.version }}
        </p>
        <p v-if="page.props.flash" class="text-gold" role="status">
          {{ page.props.flash }}
        </p>
        <form class="grid gap-3" @submit.prevent="activate">
          <label class="field"
            >Staged release<select v-model="selected" required>
              <option value="">Select verified package</option>
              <option v-for="c in candidates" :key="c.sha256" :value="c.sha256">
                {{ c.version }} · {{ c.sha256.slice(0, 12) }}
              </option>
            </select></label
          ><label class="field"
            >Confirm account password<input
              v-model="approve.password"
              type="password"
              autocomplete="current-password"
              required /></label
          ><label class="flex items-start gap-2 text-sm"
            ><input type="checkbox" v-model="consent" /> I authorize this update
            and its maintenance window.</label
          >
          <p v-for="(e, k) in approve.errors" :key="k" class="text-red-300">
            {{ e }}
          </p>
          <button
            class="btn"
            :disabled="!candidate || !consent || approve.processing || busy"
          >
            Authorize &amp; activate update
          </button>
        </form></template
      >
    </section>
    <p class="text-sm mt-4 text-white/60">
      Downloads never overwrite the running application. Activation uses a
      separate database and retains the prior installation for pre-traffic
      rollback.
    </p>
  </main>
</template>
