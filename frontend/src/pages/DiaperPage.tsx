import { useState, type FormEvent } from 'react'
import { api, ApiError } from '../api/client'
import type { Diaper } from '../api/types'
import { useBaby } from '../baby/BabyContext'
import { Button, Card, ErrorNote, Field, Input, Sheet, Spinner } from '../components/ui'
import { day, fromLocalInput, time, toLocalInput } from '../lib/format'
import { DIAPER_KINDS as KINDS, diaperEmoji, diaperLabel } from '../lib/entries'
import { byDay, useList } from '../lib/useList'

/** Windel: one tap logs a change now; "Andere Uhrzeit" first for one that was forgotten. */
export default function DiaperPage() {
  const baby = useBaby()
  const { items, reload } = useList<Diaper>(`/babies/${baby.id}/diapers`, 'diapers')
  const [at, setAt] = useState<string | null>(null)
  const [error, setError] = useState<string | null>(null)
  const [saving, setSaving] = useState(false)
  const [editing, setEditing] = useState<Diaper | null>(null)
  const [flash, setFlash] = useState<string | null>(null)

  async function log(kind: (typeof KINDS)[number]) {
    setSaving(true)
    setError(null)
    try {
      await api.post(`/babies/${baby.id}/diapers`, { wet: kind.wet, dirty: kind.dirty, ...(at ? { changedAt: fromLocalInput(at) } : {}) })
      setAt(null)
      setFlash(`${kind.label} gespeichert`)
      setTimeout(() => setFlash(null), 2000)
      await reload()
    } catch (e) {
      setError(e instanceof ApiError ? e.message : 'Das hat nicht geklappt.')
    } finally {
      setSaving(false)
    }
  }

  const today = items?.filter((d) => day(d.changedAt) === 'Heute') ?? []

  return (
    <div className="space-y-4">
      <h1 className="text-xl font-bold text-slate-800">Windel</h1>

      <Card>
        <div className="grid grid-cols-2 gap-3">
          {KINDS.map((k) => (
            <button
              key={k.label}
              onClick={() => log(k)}
              disabled={saving}
              className="flex flex-col items-center gap-1 rounded-2xl bg-emerald-50 py-5 text-emerald-700 ring-1 ring-emerald-100 transition-all hover:bg-emerald-100 active:scale-95 disabled:opacity-50"
            >
              <span className="text-3xl" aria-hidden>
                {k.emoji}
              </span>
              <span className="text-base font-bold">{k.label}</span>
            </button>
          ))}
        </div>
        <div className="mt-4 flex items-center justify-between gap-3 text-sm">
          {at === null ? (
            <>
              <span className="text-slate-500">Wird jetzt gespeichert.</span>
              <button onClick={() => setAt(toLocalInput(new Date()))} className="font-semibold text-emerald-600">
                Andere Uhrzeit
              </button>
            </>
          ) : (
            <>
              <Input type="datetime-local" value={at} max={toLocalInput(new Date())} onChange={(e) => setAt(e.target.value)} aria-label="Uhrzeit" />
              <button onClick={() => setAt(null)} className="shrink-0 font-semibold text-slate-500">
                Jetzt
              </button>
            </>
          )}
        </div>
        {flash && <p className="mt-3 rounded-xl bg-emerald-500 px-3 py-2 text-center text-sm font-semibold text-white">{flash} ✓</p>}
        <div className="mt-3">
          <ErrorNote message={error} />
        </div>
      </Card>

      <div className="grid grid-cols-3 gap-3 text-center">
        {[
          ['Heute', today.length],
          ['Nass', today.filter((d) => d.wet).length],
          ['Voll', today.filter((d) => d.dirty).length],
        ].map(([label, n]) => (
          <Card key={label} className="py-3">
            <p className="text-2xl font-bold text-emerald-600">{n}</p>
            <p className="text-xs font-semibold uppercase tracking-wide text-slate-400">{label}</p>
          </Card>
        ))}
      </div>

      {items === null ? (
        <Spinner />
      ) : items.length === 0 ? (
        <p className="py-8 text-center text-sm text-slate-400">Noch keine Windel eingetragen.</p>
      ) : (
        byDay(items, (d) => day(d.changedAt)).map(([label, entries]) => (
          <section key={label}>
            <h2 className="mb-2 px-1 text-xs font-bold uppercase tracking-wide text-slate-400">{label}</h2>
            <Card className="divide-y divide-slate-50 p-0">
              {entries.map((d) => (
                <button key={d.id} onClick={() => setEditing(d)} className="flex w-full items-center gap-3 px-4 py-3 text-left hover:bg-emerald-50/50">
                  <span className="tabular w-12 font-semibold text-slate-700">{time(d.changedAt)}</span>
                  <span className="w-12 text-center" aria-hidden>
                    {diaperEmoji(d)}
                  </span>
                  <span className="flex-1 text-slate-600">{diaperLabel(d)}</span>
                  {d.note && <span className="max-w-32 truncate text-sm text-slate-400">{d.note}</span>}
                </button>
              ))}
            </Card>
          </section>
        ))
      )}

      {editing && <DiaperSheet diaper={editing} onClose={() => setEditing(null)} onSaved={reload} />}
    </div>
  )
}

function DiaperSheet({ diaper, onClose, onSaved }: { diaper: Diaper; onClose: () => void; onSaved: () => void }) {
  const [changedAt, setChangedAt] = useState(toLocalInput(new Date(diaper.changedAt)))
  const [wet, setWet] = useState(diaper.wet)
  const [dirty, setDirty] = useState(diaper.dirty)
  const [note, setNote] = useState(diaper.note ?? '')
  const [error, setError] = useState<string | null>(null)

  async function run(request: () => Promise<unknown>) {
    try {
      await request()
      onSaved()
      onClose()
    } catch (e) {
      setError(e instanceof ApiError ? e.message : 'Das hat nicht geklappt.')
    }
  }

  function submit(e: FormEvent) {
    e.preventDefault()
    run(() => api.patch(`/diapers/${diaper.id}`, { changedAt: fromLocalInput(changedAt), wet, dirty, note }))
  }

  const toggle = (on: boolean, label: string, set: (v: boolean) => void) => (
    <button type="button" onClick={() => set(!on)} aria-pressed={on} className={`flex-1 rounded-xl py-3 font-semibold ring-1 ${on ? 'bg-emerald-500 text-white ring-emerald-500' : 'bg-surface text-slate-500 ring-slate-200'}`}>
      {label}
    </button>
  )

  return (
    <Sheet title="Windel bearbeiten" onClose={onClose}>
      <form onSubmit={submit} className="space-y-4">
        <ErrorNote message={error} />
        <Field label="Uhrzeit">
          <Input type="datetime-local" required value={changedAt} max={toLocalInput(new Date())} onChange={(e) => setChangedAt(e.target.value)} />
        </Field>
        <div className="flex gap-3">
          {toggle(wet, '💧 Nass', setWet)}
          {toggle(dirty, '💩 Voll', setDirty)}
        </div>
        <Field label="Notiz">
          <Input value={note} maxLength={255} onChange={(e) => setNote(e.target.value)} placeholder="optional" />
        </Field>
        <div className="flex gap-3 pt-2">
          <Button type="button" variant="danger" onClick={() => confirm('Diesen Eintrag löschen?') && run(() => api.del(`/diapers/${diaper.id}`))}>
            Löschen
          </Button>
          <Button type="submit" className="flex-1">
            Speichern
          </Button>
        </div>
      </form>
    </Sheet>
  )
}
