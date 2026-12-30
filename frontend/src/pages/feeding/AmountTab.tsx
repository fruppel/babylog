import { useState, type FormEvent } from 'react'
import { api, ApiError } from '../../api/client'
import type { Feeding } from '../../api/types'
import { useBaby } from '../../baby/BabyContext'
import { Button, Card, ErrorNote, Field, Input, Sheet, Spinner } from '../../components/ui'
import { parseMl } from '../../lib/entries'
import { day, fromLocalInput, millilitres, time, toLocalInput } from '../../lib/format'
import { byDay, useList } from '../../lib/useList'
import AmountFields from './AmountFields'
import type { AmountKind } from './amountKinds'

function amountError(kind: AmountKind): string {
  return `Bitte eine Menge zwischen 1 und ${kind.maxMl} ml eingeben.`
}

function total(entries: Feeding[]): number {
  return entries.reduce((sum, e) => sum + (e.amountMl ?? 0), 0)
}

function choiceLabel(kind: AmountKind, entry: Feeding): string {
  return kind.options.find((o) => o.value === entry[kind.choice])?.label ?? '–'
}

/**
 * Flasche and Abpumpen: an amount and a choice (milk, or sides), starting from the last entry's, as
 * the next one is mostly the same; one tap saves it as of now. Then every entry, with each day's
 * total.
 */
export default function AmountTab({ kind }: { kind: AmountKind }) {
  const baby = useBaby()
  const { items, reload } = useList<Feeding>(`/babies/${baby.id}/feedings?type=${kind.type}`, 'feedings')
  // Null until touched, so the last entry's values show through once they are loaded.
  const [typedAmount, setAmount] = useState<string | null>(null)
  const [chosen, setChoice] = useState<string | null>(null)
  const [at, setAt] = useState<string | null>(null)
  const [error, setError] = useState<string | null>(null)
  const [saving, setSaving] = useState(false)
  const [flash, setFlash] = useState<string | null>(null)
  const [editing, setEditing] = useState<Feeding | null>(null)

  if (items === null) return <Spinner />

  const amount = typedAmount ?? String(items[0]?.amountMl ?? 100)
  const choice = chosen ?? items[0]?.[kind.choice] ?? kind.defaultChoice

  async function save(e: FormEvent) {
    e.preventDefault()
    const amountMl = parseMl(amount, kind.maxMl)
    if (amountMl === null) return setError(amountError(kind))
    setSaving(true)
    setError(null)
    try {
      await api.post(`/babies/${baby.id}/feedings`, { type: kind.type, amountMl, [kind.choice]: choice, ...(at ? { startedAt: fromLocalInput(at) } : {}) })
      setAt(null)
      setFlash(`${millilitres(amountMl)} gespeichert`)
      setTimeout(() => setFlash(null), 2000)
      await reload()
    } catch (e) {
      setError(e instanceof ApiError ? e.message : 'Das hat nicht geklappt.')
    } finally {
      setSaving(false)
    }
  }

  return (
    <div className="space-y-4">
      <Card className="px-4 py-6">
        <form onSubmit={save} className="space-y-5">
          <AmountFields kind={kind} amount={amount} choice={choice} onAmount={setAmount} onChoice={setChoice} />
          <div className="flex items-center justify-between gap-3 text-sm">
            {at === null ? (
              <>
                <span className="font-semibold text-slate-700">Jetzt</span>
                <button type="button" onClick={() => setAt(toLocalInput(new Date()))} className="font-semibold text-emerald-600">
                  Andere Uhrzeit
                </button>
              </>
            ) : (
              <>
                <Input type="datetime-local" required value={at} max={toLocalInput(new Date())} onChange={(e) => setAt(e.target.value)} aria-label="Uhrzeit" />
                <button type="button" onClick={() => setAt(null)} className="shrink-0 font-semibold text-slate-500">
                  Jetzt
                </button>
              </>
            )}
          </div>
          <Button type="submit" disabled={saving} className="w-full">
            Speichern
          </Button>
        </form>
        {flash && <p className="mt-3 rounded-xl bg-emerald-500 px-3 py-2 text-center text-sm font-semibold text-white">{flash} ✓</p>}
        {error && (
          <div className="mt-3">
            <ErrorNote message={error} />
          </div>
        )}
      </Card>

      {items.length === 0 ? (
        <p className="py-8 text-center text-sm text-slate-400">{kind.empty}</p>
      ) : (
        byDay(items, (e) => day(e.startedAt)).map(([label, entries]) => (
          <section key={label}>
            <div className="mb-2 flex items-baseline justify-between px-1">
              <h2 className="text-xs font-bold uppercase tracking-wide text-slate-400">{label}</h2>
              <span className="tabular text-sm font-semibold text-emerald-600">{millilitres(total(entries))}</span>
            </div>
            <Card className="divide-y divide-slate-50 p-0">
              {entries.map((e) => (
                <button key={e.id} onClick={() => setEditing(e)} className="flex w-full items-center gap-3 px-4 py-3 text-left hover:bg-emerald-50/50">
                  <span className="tabular w-12 font-semibold text-slate-700">{time(e.startedAt)}</span>
                  <span className="text-slate-600">{choiceLabel(kind, e)}</span>
                  <span className="min-w-0 flex-1 truncate text-sm text-slate-400">{e.note}</span>
                  <span className="tabular text-slate-600">{millilitres(e.amountMl ?? 0)}</span>
                </button>
              ))}
            </Card>
          </section>
        ))
      )}

      {editing && <AmountSheet kind={kind} entry={editing} onClose={() => setEditing(null)} onSaved={reload} />}
    </div>
  )
}

function AmountSheet({ kind, entry, onClose, onSaved }: { kind: AmountKind; entry: Feeding; onClose: () => void; onSaved: () => void }) {
  const [amount, setAmount] = useState(String(entry.amountMl ?? ''))
  const [choice, setChoice] = useState<string>(entry[kind.choice] ?? kind.defaultChoice)
  const [startedAt, setStartedAt] = useState(toLocalInput(new Date(entry.startedAt)))
  const [note, setNote] = useState(entry.note ?? '')
  const [error, setError] = useState<string | null>(null)
  const [saving, setSaving] = useState(false)

  async function run(request: () => Promise<unknown>) {
    setSaving(true)
    setError(null)
    try {
      await request()
      onSaved()
      onClose()
    } catch (e) {
      setError(e instanceof ApiError ? e.message : 'Das hat nicht geklappt.')
    } finally {
      setSaving(false)
    }
  }

  function submit(e: FormEvent) {
    e.preventDefault()
    const amountMl = parseMl(amount, kind.maxMl)
    if (amountMl === null) return setError(amountError(kind))
    run(() => api.patch(`/feedings/${entry.id}`, { startedAt: fromLocalInput(startedAt), amountMl, [kind.choice]: choice, note }))
  }

  return (
    <Sheet title={kind.editTitle} onClose={onClose}>
      <form onSubmit={submit} className="space-y-4">
        <ErrorNote message={error} />
        <AmountFields kind={kind} amount={amount} choice={choice} onAmount={setAmount} onChoice={setChoice} />
        <Field label="Uhrzeit">
          <Input type="datetime-local" required value={startedAt} max={toLocalInput(new Date())} onChange={(e) => setStartedAt(e.target.value)} />
        </Field>
        <Field label="Notiz">
          <Input value={note} maxLength={255} onChange={(e) => setNote(e.target.value)} placeholder="optional" />
        </Field>
        <div className="flex gap-3 pt-2">
          <Button type="button" variant="danger" disabled={saving} onClick={() => confirm('Diesen Eintrag löschen?') && run(() => api.del(`/feedings/${entry.id}`))}>
            Löschen
          </Button>
          <Button type="submit" disabled={saving} className="flex-1">
            Speichern
          </Button>
        </div>
      </form>
    </Sheet>
  )
}
