import { useState } from 'react'
import type { Feeding } from '../../api/types'
import { Card, Spinner } from '../../components/ui'
import { day, minutes, time } from '../../lib/format'
import { byDay } from '../../lib/useList'
import FeedingForm from './FeedingForm'

type Filter = 'all' | 'L' | 'R' | 'LR'

const FILTERS: { value: Filter; label: string }[] = [
  { value: 'all', label: 'Kein Filter' },
  { value: 'L', label: 'Nur links' },
  { value: 'R', label: 'Nur rechts' },
  { value: 'LR', label: 'Beide Seiten' },
]

/** "Alle Einträge": when, which sides, note, duration. A row opens it for editing. */
export default function FeedingHistory({ babyId, feedings, onChanged }: { babyId: number; feedings: Feeding[] | null; onChanged: () => void }) {
  const [filter, setFilter] = useState<Filter>('all')
  const [editing, setEditing] = useState<Feeding | null>(null)

  if (feedings === null) return <Spinner />

  const shown = filter === 'all' ? feedings : feedings.filter((f) => f.sides === filter)

  return (
    <section>
      <div className="mb-2 flex items-center justify-between px-1">
        <h2 className="text-xs font-bold uppercase tracking-wide text-slate-400">Alle Einträge</h2>
        <select
          value={filter}
          onChange={(e) => setFilter(e.target.value as Filter)}
          className="rounded-lg bg-transparent py-1 text-sm font-semibold text-emerald-600 focus:outline-none"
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
        <p className="py-8 text-center text-sm text-slate-400">Noch keine Einträge.</p>
      ) : (
        <div className="space-y-4">
          {byDay(shown, (f) => day(f.startedAt)).map(([label, entries]) => (
            <div key={label}>
              <h3 className="mb-2 px-1 text-xs font-semibold text-slate-500">{label}</h3>
              <Card className="divide-y divide-slate-50 p-0">
                {entries.map((f) => (
                  <button key={f.id} onClick={() => setEditing(f)} className="flex w-full items-center gap-3 px-4 py-3 text-left hover:bg-emerald-50/50">
                    <span className="tabular w-12 font-semibold text-slate-700">{time(f.startedAt)}</span>
                    <span className="w-8 text-center text-sm font-bold text-emerald-600">{f.sides || '–'}</span>
                    <span className="min-w-0 flex-1 truncate text-sm text-slate-400">{f.note}</span>
                    <span className="tabular text-slate-600">{minutes(f.totalSeconds)}</span>
                  </button>
                ))}
              </Card>
            </div>
          ))}
        </div>
      )}

      {editing && <FeedingForm babyId={babyId} feeding={editing} onClose={() => setEditing(null)} onSaved={onChanged} />}
    </section>
  )
}
