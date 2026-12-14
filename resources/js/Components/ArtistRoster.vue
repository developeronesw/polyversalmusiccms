<script setup lang="ts">
import { computed, ref } from 'vue'
import { Link, useForm, usePage } from '@inertiajs/vue3'
import ControlIcon from './ControlIcon.vue'
import type { Roster } from './roster'
type Artist = {
  id: number
  name: string
  slug: string
  genre: string | null
  bio: string | null
  kind: string
  user_id: number | null
  active: boolean
  published: boolean
  artwork_id: number | null
}
const props = defineProps<{
  summary: Roster
  artists: {
    data: Artist[]
    current_page?: number
    total?: number
    next_page_url: string | null
    prev_page_url: string | null
  }
  assets: { id: number; artist_id: number; filename: string; kind: string }[]
  releases: {
    id: number
    artist_id: number
    title: string
    status: string
    release_date: string | null
  }[]
}>()
const page = usePage()
const base = '/admin/catalog'
const art = (id: number) => base + '/artwork/' + id
const selected = ref<number | null>(null),
  search = ref(''),
  filter = ref('All'),
  grid = ref(false)
const current = computed(() =>
  props.artists.data.find((a) => a.id === selected.value),
)
const blankArtist = () => ({
  name: '',
  slug: '',
  genre: '',
  bio: '',
  kind: 'human',
  user_id: null as number | null,
  active: true,
  published: false,
  artwork_id: null as number | null,
})
const form = useForm(blankArtist())
const confirmed = ref(false)
const original = ref('')
function choose(a?: Artist) {
  if (
    form.processing ||
    (original.value &&
      original.value !== JSON.stringify(form.data()) &&
      !confirm('Discard unsaved profile changes?'))
  )
    return
  selected.value = a?.id ?? null
  confirmed.value=false
  Object.assign(form, blankArtist())
  form.clearErrors()
  if (a)
    Object.assign(form, {
      name: a.name,
      slug: a.slug,
      bio: a.bio || '',
      genre: a.genre || '',
      kind: a.kind,
      user_id: a.user_id,
      active: a.active,
      published: a.published,
      artwork_id: a.artwork_id,
    })
  original.value = JSON.stringify(form.data())
}
choose(props.artists.data[0])
function save() {
  confirmed.value=false
  const id = selected.value
  form
    .transform((d) => ({ ...d, user_id: d.user_id || null, roster_page: props.artists.current_page || 1 }))
    .post(base + '/artists' + (id ? '/' + id : ''), {
      preserveScroll: true,
      onSuccess: (response) => {
        original.value = ''
        const refreshed = (response.props.artists as typeof props.artists).data.find(
          a=>id ? a.id===id : a.slug===form.slug
        )
        choose(refreshed)
        confirmed.value = !!refreshed || response.props.flash==='Artist profile saved.'
      },
    })
}
const status = (a: Artist) =>
  !a.active ? 'Inactive' : a.published ? 'Active' : 'Draft'
const list = computed(() =>
  props.artists.data.filter(
    (a) =>
      (filter.value === 'All' || filter.value === status(a)) &&
      [a.name, a.genre, a.slug]
        .join(' ')
        .toLowerCase()
        .includes(search.value.trim().toLowerCase()),
  ),
)
const legal = computed(() => props.summary.cases?.[selected.value || 0])
const details = computed(() =>
  props.releases.filter((r) => r.artist_id === selected.value),
)
const pictures = computed(() =>
  props.assets.filter(
    (a) => a.artist_id === selected.value && a.kind === 'artwork',
  ),
)
const checks = computed(() => ({
  'Artist name': !!form.name.trim(),
  'Profile URL': !!form.slug.trim(),
  Genre: !!form.genre.trim(),
  Biography: !!form.bio.trim(),
  'Profile artwork': !!form.artwork_id,
}))
const progress = computed(
  () => Object.values(checks.value).filter(Boolean).length * 20,
)
const cases = computed(() =>
  Object.values(props.summary.cases || {}).filter((c) =>
    ['invited', 'claimed'].includes(c.status),
  ),
)
const metrics = computed(() => [
  ['Active Artists', props.summary.visible, 'Artists'],
  ['Draft Artists', props.summary.draft, 'Custom pages'],
  props.summary.cases
    ? ['Pending Onboarding', cases.value.length, 'Artist signing']
    : [
        'All Artists',
        props.artists.total ?? props.artists.data.length,
        'Artists',
      ],
  ['Releases This Month', props.summary.monthly, 'Releases & tracks'],
  props.summary.cases
    ? [
        'Missing Documents',
        cases.value.reduce(
          (n, c) => n + c.required.length - c.received.length,
          0,
        ),
        'Legal Docs',
      ]
    : ['Media on Page', props.assets.length, 'Media library'],
])
const names: Record<string, string> = {
  id: 'Identification',
  contract: 'Artist contract',
  w9: 'Tax form W-9',
  ownership: 'Ownership evidence',
}
const caseUrl = computed(() =>
  legal.value ? '/admin/legal/' + legal.value.id : '/admin/legal',
)
</script>
<template>
  <main class="pr" aria-label="Catalog management">
    <header class="pr-title">
      <small>ARTIST MANAGEMENT</small>
      <h1>Artist Roster</h1>
      <p>
        Manage signings, profiles, catalog readiness, assets, and status across
        your label roster.
      </p>
    </header>
    <p v-if="confirmed || page.props.flash" role="status" class="text-gold">
      {{ confirmed ? 'Artist profile saved.' : page.props.flash }}
    </p>
    <div class="pr-stats">
      <div v-for="[title, value, icon] in metrics" :key="title" class="pr-card">
        <ControlIcon :name="String(icon)" />
        <div>
          <span style="grid-column: 1/-1">{{ title }}</span
          ><strong>{{ value }}</strong
          ><small
            v-if="
              title === 'Pending Onboarding' || title === 'Missing Documents'
            "
            >This roster page</small
          >
        </div>
      </div>
    </div>
    <div class="pr-grid">
      <nav class="pr-actions">
        <button class="btn" aria-label="New Artist" @click="choose()">
          ＋ New Artist
        </button>
        <Link v-if="summary.cases" href="/admin/legal"
          ><ControlIcon name="Artists" />Invite Artist</Link
        >
        <Link v-if="summary.cases" :href="caseUrl"
          ><ControlIcon name="Artist signing" />{{
            legal ? 'Review case' : 'Start onboarding'
          }}</Link
        >
        <Link href="/admin/catalog?view=media"
          ><ControlIcon name="Media library" />Upload Media</Link
        >
        <Link href="/admin/catalog?view=releases"
          ><ControlIcon name="Releases & tracks" />View Catalog</Link
        >
        <Link href="/admin/website?view=slides"
          ><ControlIcon name="Homepage & sliders" />Slides</Link
        >
      </nav>
      <section class="pr-card pr-list">
        <h2>
          All Artists ({{ artists.total ?? artists.data.length }})<button
            type="button"
            :aria-pressed="grid"
            aria-label="Toggle grid view"
            @click="grid = !grid"
          >
            <ControlIcon name="Overview" />
          </button>
        </h2>
        <input
          type="search"
          v-model="search"
          aria-label="Search current artist page"
          placeholder="Search this page by artist or genre…"
        />
        <div class="pr-filter">
          <button
            v-for="f in ['All', 'Active', 'Draft', 'Inactive']"
            :key="f"
            :aria-pressed="filter === f"
            @click="filter = f"
          >
            {{ f }}
          </button>
        </div>
        <div class="pr-scroll" :class="{ 'pr-tiles': grid }">
          <button
            v-for="a in list"
            :key="a.id"
            class="pr-row"
            :aria-label="'Edit artist ' + a.name"
            :aria-pressed="selected === a.id"
            @click="choose(a)"
          >
            <img
              v-if="a.artwork_id"
              :src="art(a.artwork_id)"
              loading="lazy"
              alt=""
            /><b v-else>{{ a.name.slice(0, 1) }}</b>
            <span
              ><strong>{{ a.name }}</strong
              ><small>{{ a.genre || a.kind }}</small
              ><small
                >{{ summary.releases[a.id] || 0 }} {{ Number(summary.releases[a.id]) === 1 ? 'release' : 'releases' }} ·
                {{ summary.media[a.id] || 0 }} {{ Number(summary.media[a.id]) === 1 ? 'asset' : 'assets' }}</small
              ></span
            >
            <em :class="{ live: status(a) === 'Active' }">{{ status(a) }}</em>
          </button>
          <p v-if="!list.length">
            {{
              artists.data.length
                ? 'No matches on this page.'
                : 'No artist profiles yet.'
            }}
          </p>
        </div>
        <footer>
          <Link v-if="artists.prev_page_url" :href="artists.prev_page_url"
            >Previous</Link
          >
          <Link v-if="artists.next_page_url" :href="artists.next_page_url"
            >Next</Link
          >
        </footer>
      </section>
      <section class="pr-card pr-center">
        <nav class="pr-tabs">
          <strong>Overview</strong><a href="#pr-edit">Profile</a
          ><Link href="/admin/catalog?view=releases">Catalog</Link
          ><template v-if="summary.cases"
            ><Link href="/admin/analytics">Analytics</Link
            ><Link :href="caseUrl">Documents</Link
            ><Link href="/admin/royalties">Payouts</Link></template
          >
        </nav>
        <div class="pr-hero">
          <div class="pr-portrait">
            <img
              v-if="form.artwork_id"
              :src="art(form.artwork_id)"
              alt=""
            /><span v-else>{{ form.name.slice(0, 1) }}</span>
          </div>
          <div>
            <em>{{
              current ? status(current) + ' profile' : 'Create profile'
            }}</em>
            <h2>{{ form.name || 'New Artist' }}</h2>
            <p>{{ form.genre }}</p>
            <p class="pr-bio">{{ form.bio }}</p>
            <div class="pr-facts">
              <span
                ><strong>{{ summary.releases[selected || 0] || 0 }}</strong
                >Releases</span
              ><span
                ><strong>{{ summary.media[selected || 0] || 0 }}</strong
                >Media assets</span
              ><span
                ><strong>{{ form.kind === 'ai' ? 'AI' : 'Human' }}</strong
                >Artist type</span
              >
            </div>
          </div>
        </div>
        <div class="pr-panels">
          <section>
            <h2>Profile Completion</h2>
            <div class="pr-complete">
              <b :style="{ '--progress': progress + '%' }">{{ progress }}%</b>
              <div>
                <p v-for="(ok, k) in checks" :key="k">
                  <i>{{ ok ? '✓' : '○' }}</i> {{ k }}
                </p>
              </div>
            </div>
          </section>
          <section v-if="summary.cases">
            <h2>
              Legal &amp; Compliance <em v-if="legal">{{ legal.status }}</em>
            </h2>
            <template v-if="legal"
              ><p v-for="k in legal.required" :key="k">
                {{ names[k] }}
                <span>{{
                  legal.received.includes(k) ? 'Received' : 'Missing'
                }}</span>
              </p></template
            >
            <p v-else>No legal case selected.</p>
            <Link :href="caseUrl"
              >{{ legal ? 'Open protected case' : 'Manage onboarding' }} →</Link
            >
          </section>
          <section>
            <h2>Recent Releases</h2>
            <p v-for="r in details.slice(0, 4)" :key="r.id">
              {{ r.title }} <span>{{ r.status }}</span>
            </p>
            <p v-if="!details.length">No releases on this page.</p>
            <Link href="/admin/catalog?view=releases">View all releases →</Link>
          </section>
          <section>
            <h2>Artist Artwork</h2>
            <div class="pr-images">
              <button
                v-for="a in pictures.slice(0, 4)"
                :key="a.id"
                :aria-label="'Use ' + a.filename"
                @click="form.artwork_id = a.id"
              >
                <img loading="lazy" :src="art(a.id)" alt="" />
              </button>
            </div>
            <Link href="/admin/catalog?view=media">Manage media →</Link>
          </section>
        </div>
      </section>
      <form id="pr-edit" class="pr-card pr-edit" @submit.prevent="save">
        <h2>
          <ControlIcon name="Custom pages" />{{
            current ? 'Edit Artist Profile' : 'Create artist profile'
          }}
        </h2>
        <fieldset :disabled="form.processing">
          <label
            >Artist name<input
              required
              maxlength="120"
              v-model="form.name"
              @input="
                !selected &&
                (form.slug = ($event.target as HTMLInputElement).value
                  .toLowerCase()
                  .replace(/[^a-z0-9]+/g, '-')
                  .replace(/^-|-$/g, ''))
              "
          /></label>
          <label
            >Artist slug (URL)<input
              required
              maxlength="140"
              v-model="form.slug"
          /></label>
          <label>Genre<input v-model="form.genre" maxlength="100" /></label>
          <label
            >Biography<textarea
              v-model="form.bio"
              rows="3"
              maxlength="10000"
            ></textarea>
          </label>
          <label
            >Profile artwork<select aria-label="Profile artwork" v-model="form.artwork_id">
              <option :value="null">No artwork</option>
              <option
                v-if="
                  form.artwork_id &&
                  !pictures.some((a) => a.id === form.artwork_id)
                "
                :value="form.artwork_id"
              >
                Current artwork
              </option>
              <option v-for="a in pictures" :key="a.id" :value="a.id">
                {{ a.filename }}
              </option>
            </select></label
          >
          <label
            >Artist type<select aria-label="Artist type" v-model="form.kind" :disabled="!!legal">
              <option value="human">Human artist</option>
              <option value="ai">Label-managed AI artist</option>
            </select></label
          >
          <label
            >Existing account ID (optional)<input
              type="number"
              min="1"
              v-model.number="form.user_id"
              :disabled="!!legal"
          /></label>
          <label
            ><input type="checkbox" v-model="form.active" /> Active
            profile</label
          >
          <label
            ><input type="checkbox" v-model="form.published" /> Publish profile
            on public roster</label
          >
        </fieldset>
        <Link v-if="summary.cases" :href="caseUrl"
          >Protected Legal Documents →</Link
        >
        <p v-for="(error, key) in form.errors" :key="key" role="alert">
          {{ error }}
        </p>
        <button class="btn" :disabled="form.processing">
          {{ form.processing ? 'Saving…' : 'Save Changes' }}
        </button>
      </form>
    </div>
  </main>
</template>
