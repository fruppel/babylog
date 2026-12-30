import { useState, type FormEvent } from 'react'
import { api, ApiError } from '../api/client'
import type { VitaminDDose } from '../api/types'
import { Button, ErrorNote, Field, Input, Sheet } from '../components/ui'
import { day, fromLocalInput, toLocalInput } from '../lib/format'

/** Corrects when a dose was given. Only the time: the day stays, so none ends up with two. */
export default function VitaminDTimeSheet({ dose, onClose, onSaved }: { dose: VitaminDDose; onClose: () => void; onSaved: () => void }) {
  const [date, given] = toLocalInput(new Date(dose.givenAt)).split('T')
  const [value, setValue] = useState(given)
  const [error, setError] = useState<string | null>(null)
  const [saving, setSaving] = useState(false)
  const [today, now] = toLocalInput(new Date()).split('T')

  async function submit(e: FormEvent) {
    e.preventDefault()
    setSaving(true)
    setError(null)
    try {
      await api.patch(`/vitamin-d/${dose.id}`, { givenAt: fromLocalInput(`${date}T${value}`) })
      onSaved()
      onClose()
    } catch (e) {
      setError(e instanceof ApiError ? e.message : 'Das hat nicht geklappt.')
    } finally {
      setSaving(false)
    }
  }

  return (
    <Sheet title={`Vitamin D · ${day(dose.givenAt)}`} onClose={onClose}>
      <form onSubmit={submit} className="space-y-4">
        <ErrorNote message={error} />
        <Field label="Gegeben um">
          <Input type="time" required value={value} max={date === today ? now : undefined} onChange={(e) => setValue(e.target.value)} />
        </Field>
        <Button type="submit" disabled={saving} className="w-full">
          Speichern
        </Button>
      </form>
    </Sheet>
  )
}
