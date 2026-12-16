import { useEffect, useRef, useState } from 'react'
import type { Feeding } from '../../api/types'
import { Spinner } from '../../components/ui'
import { clock, dayTime } from '../../lib/format'
import FeedingForm from './FeedingForm'

type Filter = 'all' | 'L' | 'R' | 'LR'

const FILTERS: { value: Filter; label: string }[] = [
  { value: 'all', label: 'Kein Filter' },
  { value: 'L', label: 'Nur links' },
  { value: 'R', label: 'Nur rechts' },
  { value: 'LR', label: 'Beide Seiten' },
]

/** "Alle Einträge": Datum und Uhrzeit, Brust, Notiz, Dauer. A row opens it for editing. */
export default function FeedingHistory({ babyId, feedings, onChanged }: { babyId: number; feedings: Feeding[] | null; onChanged: () => void }) {
  const [filter, setFilter] = useState<Filter>('all')
  const [editing, setEditing] = useState<Feeding | null>(null)
  const section = useRef<HTMLElement>(null)

  // Opened from the green bar, the list starts below the fold on a phone.
  useEffect(() => section.current?.scrollIntoView({ behavior: 'smooth', block: 'start' }), [])

  if (feedings === null) return <Spinner />

  const shown = filter === 'all' ? feedings : feedings.filter((f) => f.sides === filter)

  return (
    <section ref={section} className="scroll-mt-20 rounded-3xl bg-white py-4 shadow-sm ring-1 ring-emerald-900/5">
      <div className="flex items-center justify-between px-4 pb-3">
        <h2 className="text-sm font-bold uppercase tracking-wide text-slate-500">Alle Einträge</h2>
        <select
          value={filter}
          onChange={(e) => setFilter(e.target.value as Filter)}
          className="rounded-xl bg-emerald-50 px-3 py-2 text-sm font-bold uppercase text-emerald-600 focus:outline-none"
          aria-label="Filter"
        >
          {FILTERS.map((f) => (
            <option key={f.value} value={f.value}>
              {f.label}
            </option>
          ))}
        </select>
      </div>

      {shown.length === 0 ? (
        <p className="px-4 py-8 text-center text-sm text-slate-400">Noch keine Einträge.</p>
      ) : (
        <table className="w-full text-left">
          <thead>
            <tr className="border-b border-slate-100 text-sm font-semibold text-slate-800">
              <th className="px-4 py-2 font-semibold">Datum und Uhrzeit</th>
              <th className="px-2 py-2 text-center font-semibold">Brust</th>
              <th className="px-2 py-2 font-semibold">Notiz</th>
              <th className="px-4 py-2 text-right font-semibold">Dauer</th>
            </tr>
          </thead>
          <tbody>
            {shown.map((f) => (
              <tr key={f.id} onClick={() => setEditing(f)} className="cursor-pointer border-b border-slate-50 text-slate-500 last:border-0 hover:bg-emerald-50/50">
                <td className="px-4 py-3 font-medium">{dayTime(f.startedAt)}</td>
                <td className="px-2 py-3 text-center font-semibold">{f.sides || '–'}</td>
                <td className="max-w-24 truncate px-2 py-3 text-sm">{f.note}</td>
                <td className="tabular px-4 py-3 text-right font-medium">{clock(f.totalSeconds)}</td>
              </tr>
            ))}
          </tbody>
        </table>
      )}

      {editing && <FeedingForm babyId={babyId} feeding={editing} onClose={() => setEditing(null)} onSaved={onChanged} />}
    </section>
  )
}
