import { useState, type FormEvent } from 'react'
import { api, ApiError } from '../../api/client'
import type { Feeding, Side } from '../../api/types'
import { Button, ErrorNote, Field, Input, Segmented, Sheet } from '../../components/ui'
import { fromLocalInput, toLocalInput } from '../../lib/format'

function MinSec({ label, value, onChange }: { label: string; value: number; onChange: (seconds: number) => void }) {
  const m = Math.floor(value / 60)
  const s = value % 60
  return (
    <Field label={label}>
      <div className="flex items-center gap-2">
        <Input type="number" inputMode="numeric" min={0} max={720} value={m} onChange={(e) => onChange(Number(e.target.value || 0) * 60 + s)} aria-label={`${label} Minuten`} />
        <span className="text-sm text-slate-400">min</span>
        <Input type="number" inputMode="numeric" min={0} max={59} value={s} onChange={(e) => onChange(m * 60 + Math.min(59, Number(e.target.value || 0)))} aria-label={`${label} Sekunden`} />
        <span className="text-sm text-slate-400">s</span>
      </div>
    </Field>
  )
}

/** "Manuell hinzufügen" and editing a finished feeding: one form, with delete only when editing. */
export default function FeedingForm({
  babyId,
  feeding,
  onClose,
  onSaved,
}: {
  babyId: number
  feeding?: Feeding
  onClose: () => void
  onSaved: () => void
}) {
  const [startedAt, setStartedAt] = useState(() => toLocalInput(feeding ? new Date(feeding.startedAt) : new Date(Date.now() - 15 * 60000)))
  const [left, setLeft] = useState(feeding?.leftSeconds ?? 0)
  const [right, setRight] = useState(feeding?.rightSeconds ?? 0)
  const [lastSide, setLastSide] = useState<Side>(feeding?.lastSide ?? 'L')
  const [note, setNote] = useState(feeding?.note ?? '')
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
    const body = { startedAt: fromLocalInput(startedAt), leftSeconds: left, rightSeconds: right, lastSide, note }
    run(() => (feeding ? api.patch(`/feedings/${feeding.id}`, body) : api.post(`/babies/${babyId}/feedings`, { type: 'breast', ...body })))
  }

  return (
    <Sheet title={feeding ? 'Stillen bearbeiten' : 'Stillen nachtragen'} onClose={onClose}>
      <form onSubmit={submit} className="space-y-4">
        <ErrorNote message={error} />
        <Field label="Beginn">
          <Input type="datetime-local" required value={startedAt} max={toLocalInput(new Date())} onChange={(e) => setStartedAt(e.target.value)} />
        </Field>
        <MinSec label="Links" value={left} onChange={setLeft} />
        <MinSec label="Rechts" value={right} onChange={setRight} />
        <Field label="Zuletzt angelegt">
          <Segmented<Side>
            value={lastSide}
            onChange={setLastSide}
            options={[
              { value: 'L', label: 'Links' },
              { value: 'R', label: 'Rechts' },
            ]}
          />
        </Field>
        <Field label="Notiz">
          <Input value={note} maxLength={255} onChange={(e) => setNote(e.target.value)} placeholder="optional" />
        </Field>
        <div className="flex gap-3 pt-2">
          {feeding && (
            <Button type="button" variant="danger" disabled={saving} onClick={() => confirm('Diesen Eintrag löschen?') && run(() => api.del(`/feedings/${feeding.id}`))}>
              Löschen
            </Button>
          )}
          <Button type="submit" disabled={saving} className="flex-1">
            Speichern
          </Button>
        </div>
      </form>
    </Sheet>
  )
}
