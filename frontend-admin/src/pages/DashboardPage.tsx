import type { Stats } from '../api/types'
import { useAdmin } from './useAdmin'

const TILES: { key: keyof Stats; label: string }[] = [
  { key: 'users', label: 'Konten' },
  { key: 'babies', label: 'Babys' },
  { key: 'newUsers7d', label: 'Neue Konten (7 Tage)' },
  { key: 'activeBabies7d', label: 'Aktive Babys (7 Tage)' },
  { key: 'feedings', label: 'Mahlzeiten' },
  { key: 'diapers', label: 'Windeln' },
  { key: 'weights', label: 'Wiegungen' },
]

export default function DashboardPage() {
  const { data, error } = useAdmin<Stats>('/admin/stats')

  return (
    <>
      {error && <p className="mb-4 text-sm text-rose-600">{error}</p>}
      <div className="grid grid-cols-2 gap-4 lg:grid-cols-4">
        {TILES.map(({ key, label }) => (
          <div key={key} className="rounded-xl bg-white p-5 shadow-sm ring-1 ring-emerald-900/5">
            <p className="text-xs uppercase tracking-wide text-slate-500">{label}</p>
            <p className="mt-1 text-3xl font-bold text-emerald-600">{data ? data[key].toLocaleString('de-DE') : '—'}</p>
          </div>
        ))}
      </div>
    </>
  )
}
