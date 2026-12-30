import { useState, type FormEvent } from 'react'
import { useNavigate, useSearchParams } from 'react-router'
import { api, ApiError } from '../api/client'
import type { Baby } from '../api/types'
import { useAuth } from '../auth/AuthContext'
import { useBabies } from '../baby/BabyContext'
import { Button, Card, ErrorNote, Field, Input, Segmented, Sheet } from '../components/ui'
import { parseGrams } from '../lib/entries'
import { age, grams, longDate, todayDate } from '../lib/format'
import { setThemeChoice, themeChoice, type ThemeChoice } from '../lib/theme'

type Sex = '' | 'female' | 'male'

function BabyForm({ baby, onClose }: { baby?: Baby; onClose: () => void }) {
  const { reload, select } = useBabies()
  const [name, setName] = useState(baby?.name ?? '')
  const [birthDate, setBirthDate] = useState(baby?.birthDate ?? todayDate())
  const [sex, setSex] = useState<Sex>(baby?.sex ?? '')
  const [birthWeight, setBirthWeight] = useState(baby?.birthWeight ? String(baby.birthWeight) : '')
  const [vitaminD, setVitaminD] = useState(baby?.vitaminDFrom != null)
  const [vitaminDFrom, setVitaminDFrom] = useState(baby?.vitaminDFrom ?? todayDate())
  const [pumpingSetsNextSide, setPumpingSetsNextSide] = useState(baby?.pumpingSetsNextSide ?? false)
  const [error, setError] = useState<string | null>(null)

  async function run(request: () => Promise<Baby | void>) {
    try {
      const saved = await request()
      await reload()
      if (saved) select(saved.id)
      onClose()
    } catch (e) {
      setError(e instanceof ApiError ? e.message : 'Das hat nicht geklappt.')
    }
  }

  function submit(e: FormEvent) {
    e.preventDefault()
    const weight = birthWeight.trim() === '' ? null : parseGrams(birthWeight)
    if (birthWeight.trim() !== '' && weight === null) {
      setError('Das Geburtsgewicht ist keine Zahl, die ich verstehe – z. B. 3070 oder 3,07.')
      return
    }
    const body = { name, birthDate, sex: sex || null, birthWeight: weight, vitaminDFrom: vitaminD ? vitaminDFrom : null, pumpingSetsNextSide }
    run(() => (baby ? api.patch<Baby>(`/babies/${baby.id}`, body) : api.post<Baby>('/babies', body)))
  }

  return (
    <Sheet title={baby ? `${baby.name} bearbeiten` : 'Baby hinzufügen'} onClose={onClose}>
      <form onSubmit={submit} className="space-y-4">
        <ErrorNote message={error} />
        <Field label="Name">
          <Input required maxLength={100} autoFocus={!baby} value={name} onChange={(e) => setName(e.target.value)} />
        </Field>
        <Field label="Geburtsdatum">
          <Input type="date" required value={birthDate} onChange={(e) => setBirthDate(e.target.value)} />
        </Field>
        <Field label="Geschlecht">
          <Segmented<Sex>
            value={sex}
            onChange={setSex}
            options={[
              { value: 'female', label: 'Mädchen' },
              { value: 'male', label: 'Junge' },
              { value: '', label: 'Keine Angabe' },
            ]}
          />
        </Field>
        <Field label="Geburtsgewicht">
          <Input inputMode="decimal" placeholder="z. B. 3070 g oder 3,07 kg" value={birthWeight} onChange={(e) => setBirthWeight(e.target.value)} />
        </Field>
        <div className="space-y-2">
          <label className="flex cursor-pointer items-center gap-3 text-sm font-medium text-slate-700">
            <input type="checkbox" checked={vitaminD} onChange={(e) => setVitaminD(e.target.checked)} className="h-5 w-5 rounded accent-emerald-500" />
            Vitamin D täglich abhaken
          </label>
          {vitaminD && (
            <Field label="Ab">
              <Input type="date" required value={vitaminDFrom} onChange={(e) => setVitaminDFrom(e.target.value)} />
            </Field>
          )}
        </div>
        <label className="flex cursor-pointer items-center gap-3 text-sm font-medium text-slate-700">
          <input type="checkbox" checked={pumpingSetsNextSide} onChange={(e) => setPumpingSetsNextSide(e.target.checked)} className="h-5 w-5 rounded accent-emerald-500" />
          Nächste Seite auch nach Abpumpen wechseln
        </label>
        <div className="flex gap-3 pt-2">
          {baby && (
            <Button
              type="button"
              variant="danger"
              onClick={() => confirm(`${baby.name} mit allen Einträgen löschen? Das gilt auch für alle anderen Bezugspersonen.`) && run(() => api.del(`/babies/${baby.id}`))}
            >
              Löschen
            </Button>
          )}
          <Button type="submit" className="flex-1">
            Speichern
          </Button>
        </div>
      </form>
    </Sheet>
  )
}

/** Who else keeps this log: add a partner by the address they registered with, or remove someone. */
function Caregivers({ baby }: { baby: Baby }) {
  const { user } = useAuth()
  const { reload } = useBabies()
  const [email, setEmail] = useState('')
  const [error, setError] = useState<string | null>(null)

  async function run(request: () => Promise<unknown>) {
    setError(null)
    try {
      await request()
      setEmail('')
      await reload()
    } catch (e) {
      setError(e instanceof ApiError ? e.message : 'Das hat nicht geklappt.')
    }
  }

  return (
    <div className="mt-3 border-t border-slate-100 pt-3">
      <p className="mb-2 text-xs font-bold uppercase tracking-wide text-slate-400">Bezugspersonen</p>
      <ul className="space-y-1">
        {baby.caregivers.map((c) => (
          <li key={c.id} className="flex items-center justify-between text-sm">
            <span className="truncate text-slate-600">
              {c.email}
              {c.id === user?.id && <span className="text-slate-400"> (du)</span>}
            </span>
            {baby.caregivers.length > 1 && (
              <button
                onClick={() => confirm(c.id === user?.id ? `${baby.name} verlassen?` : `${c.email} entfernen?`) && run(() => api.del(`/babies/${baby.id}/caregivers/${c.id}`))}
                className="text-xs font-semibold text-rose-500"
              >
                {c.id === user?.id ? 'Verlassen' : 'Entfernen'}
              </button>
            )}
          </li>
        ))}
      </ul>
      <form
        onSubmit={(e) => {
          e.preventDefault()
          run(() => api.post(`/babies/${baby.id}/caregivers`, { email }))
        }}
        className="mt-3 flex gap-2"
      >
        <Input type="email" required placeholder="E-Mail des Partners" value={email} onChange={(e) => setEmail(e.target.value)} />
        <Button type="submit" variant="soft" className="shrink-0 py-2">
          Hinzufügen
        </Button>
      </form>
      <p className="mt-1 text-xs text-slate-400">Die Person braucht ein eigenes Babylog-Konto.</p>
      <div className="mt-2">
        <ErrorNote message={error} />
      </div>
    </div>
  )
}

export default function MorePage() {
  const { babies } = useBabies()
  const { user, logout } = useAuth()
  const navigate = useNavigate()
  const [params, setParams] = useSearchParams()
  const [editing, setEditing] = useState<Baby | null>(null)
  const [theme, setTheme] = useState<ThemeChoice>(themeChoice)
  const adding = params.get('add') === '1' || babies.length === 0

  async function signOut() {
    await api.post('/auth/logout').catch(() => {})
    logout()
    navigate('/login')
  }

  return (
    <div className="space-y-4">
      <h1 className="text-xl font-bold text-slate-800">Babys</h1>

      {babies.length === 0 && (
        <Card tone="soft" className="text-center">
          <p className="text-lg font-bold text-emerald-700">Willkommen bei Babylog!</p>
          <p className="mt-1 text-sm text-slate-600">Leg zuerst dein Baby an. Wenn dein Partner schon eines angelegt hat, kann er dich dort als Bezugsperson hinzufügen.</p>
        </Card>
      )}

      {babies.map((b) => (
        <Card key={b.id}>
          <div className="flex items-start justify-between gap-3">
            <div>
              <p className="text-lg font-bold text-slate-800">{b.name}</p>
              <p className="text-sm text-slate-500">
                geboren am {longDate(b.birthDate)} · {age(b.birthDate)}
              </p>
              {(b.birthWeight || b.vitaminDFrom) && (
                <p className="text-sm text-slate-500">
                  {[b.birthWeight && `${grams(b.birthWeight)} bei Geburt`, b.vitaminDFrom && `Vitamin D ab ${longDate(b.vitaminDFrom)}`].filter(Boolean).join(' · ')}
                </p>
              )}
            </div>
            <Button variant="soft" className="py-2" onClick={() => setEditing(b)}>
              Bearbeiten
            </Button>
          </div>
          <Caregivers baby={b} />
        </Card>
      ))}

      <Button variant="soft" className="w-full" onClick={() => setParams({ add: '1' })}>
        + Baby hinzufügen
      </Button>

      <section className="pt-4">
        <h2 className="mb-2 px-1 text-xs font-bold uppercase tracking-wide text-slate-400">Darstellung</h2>
        <Segmented<ThemeChoice>
          value={theme}
          onChange={(choice) => {
            setThemeChoice(choice)
            setTheme(choice)
          }}
          options={[
            { value: 'auto', label: 'Automatisch' },
            { value: 'light', label: 'Hell' },
            { value: 'dark', label: 'Dunkel' },
          ]}
        />
      </section>

      <section>
        <h2 className="mb-2 px-1 text-xs font-bold uppercase tracking-wide text-slate-400">Konto</h2>
        <Card className="flex items-center justify-between">
          <span className="truncate text-sm text-slate-600">{user?.email}</span>
          <Button variant="ghost" className="py-2" onClick={signOut}>
            Abmelden
          </Button>
        </Card>
      </section>

      {adding && <BabyForm onClose={() => setParams({})} />}
      {editing && <BabyForm baby={editing} onClose={() => setEditing(null)} />}
    </div>
  )
}
