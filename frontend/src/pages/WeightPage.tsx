import { useState, type FormEvent } from 'react'
import { api, ApiError } from '../api/client'
import type { Weight } from '../api/types'
import { useBaby } from '../baby/BabyContext'
import { Button, Card, ErrorNote, Field, Input, Sheet, Spinner } from '../components/ui'
import WeightChart from '../components/WeightChart'
import { day, fromLocalInput, grams, kilograms, toLocalInput } from '../lib/format'
import { parseGrams } from '../lib/entries'
import { useList } from '../lib/useList'

function WeightForm({ babyId, entry, onClose, onSaved }: { babyId: number; entry?: Weight; onClose: () => void; onSaved: () => void }) {
  const [value, setValue] = useState(entry ? String(entry.grams) : '')
  const [measuredAt, setMeasuredAt] = useState(toLocalInput(entry ? new Date(entry.measuredAt) : new Date()))
  const [note, setNote] = useState(entry?.note ?? '')
  const [error, setError] = useState<string | null>(null)
  const parsed = parseGrams(value)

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
    if (parsed === null) return setError('Bitte ein Gewicht in Gramm (z. B. 4120) oder Kilogramm (z. B. 4,12) eingeben.')
    const body = { grams: parsed, measuredAt: fromLocalInput(measuredAt), note }
    run(() => (entry ? api.patch(`/weights/${entry.id}`, body) : api.post(`/babies/${babyId}/weights`, body)))
  }

  return (
    <Sheet title={entry ? 'Gewicht bearbeiten' : 'Gewicht eintragen'} onClose={onClose}>
      <form onSubmit={submit} className="space-y-4">
        <ErrorNote message={error} />
        <Field label="Gewicht" hint={parsed ? `= ${grams(parsed)}` : 'In Gramm (4120) oder Kilogramm (4,12).'}>
          <Input inputMode="decimal" required autoFocus value={value} onChange={(e) => setValue(e.target.value)} placeholder="z. B. 4120" />
        </Field>
        <Field label="Gewogen am">
          <Input type="datetime-local" required value={measuredAt} max={toLocalInput(new Date())} onChange={(e) => setMeasuredAt(e.target.value)} />
        </Field>
        <Field label="Notiz">
          <Input value={note} maxLength={255} onChange={(e) => setNote(e.target.value)} placeholder="z. B. U3 beim Kinderarzt" />
        </Field>
        <div className="flex gap-3 pt-2">
          {entry && (
            <Button type="button" variant="danger" onClick={() => confirm('Diesen Eintrag löschen?') && run(() => api.del(`/weights/${entry.id}`))}>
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

export default function WeightPage() {
  const baby = useBaby()
  const { items, reload } = useList<Weight>(`/babies/${baby.id}/weights`, 'weights')
  const [adding, setAdding] = useState(false)
  const [editing, setEditing] = useState<Weight | null>(null)

  const latest = items?.[0]

  return (
    <div className="space-y-4">
      <div className="flex items-center justify-between">
        <h1 className="text-xl font-bold text-slate-800">Gewicht</h1>
        <Button onClick={() => setAdding(true)} className="py-2">
          + Eintragen
        </Button>
      </div>

      {items === null ? (
        <Spinner />
      ) : items.length === 0 ? (
        <Card className="py-10 text-center">
          <p className="font-semibold text-slate-700">Noch kein Gewicht eingetragen.</p>
          <p className="mt-1 text-sm text-slate-500">Zum Beispiel das Geburtsgewicht.</p>
        </Card>
      ) : (
        <>
          <Card>
            <p className="text-xs font-semibold uppercase tracking-wide text-slate-400">Zuletzt · {day(latest!.measuredAt)}</p>
            <p className="mt-1 text-3xl font-bold text-emerald-600">{kilograms(latest!.grams)}</p>
            <div className="flex flex-wrap gap-x-3">
              {items.length > 1 && <Delta from={items[1].grams} to={latest!.grams} />}
              {baby.birthWeight && <FromBirth birthWeight={baby.birthWeight} grams={latest!.grams} />}
            </div>
            <div className="mt-4">
              <WeightChart weights={items} birthWeight={baby.birthWeight} />
            </div>
          </Card>

          <Card className="divide-y divide-slate-50 p-0">
            {items.map((w, i) => (
              <button key={w.id} onClick={() => setEditing(w)} className="flex w-full items-center gap-3 px-4 py-3 text-left hover:bg-emerald-50/50">
                <span className="flex-1">
                  <span className="block font-medium text-slate-700">{day(w.measuredAt)}</span>
                  {w.note && <span className="block truncate text-xs text-slate-400">{w.note}</span>}
                </span>
                {items[i + 1] && <Delta from={items[i + 1].grams} to={w.grams} small />}
                <span className="tabular w-20 text-right font-semibold text-slate-700">{grams(w.grams)}</span>
              </button>
            ))}
          </Card>
        </>
      )}

      {adding && <WeightForm babyId={baby.id} onClose={() => setAdding(false)} onSaved={reload} />}
      {editing && <WeightForm babyId={baby.id} entry={editing} onClose={() => setEditing(null)} onSaved={reload} />}
    </div>
  )
}

/** "−1,0 % zur Geburt": the figure midwife and paediatrician ask for in the first weeks. */
function FromBirth({ birthWeight, grams: current }: { birthWeight: number; grams: number }) {
  const percent = ((current - birthWeight) / birthWeight) * 100
  const rounded = Math.round(percent * 10) / 10
  const sign = rounded > 0 ? '+' : rounded < 0 ? '−' : '±'
  return (
    <span className="text-sm font-semibold text-slate-500">
      {sign}
      {Math.abs(rounded).toLocaleString('de-DE', { minimumFractionDigits: 1, maximumFractionDigits: 1 })} % zur Geburt
    </span>
  )
}

function Delta({ from, to, small = false }: { from: number; to: number; small?: boolean }) {
  const d = to - from
  const text = `${d > 0 ? '+' : d < 0 ? '−' : '±'}${Math.abs(d).toLocaleString('de-DE')} g`
  return <span className={`${small ? 'text-xs' : 'text-sm'} font-semibold ${d >= 0 ? 'text-emerald-600' : 'text-slate-500'}`}>{text}</span>
}
