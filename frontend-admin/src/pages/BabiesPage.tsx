import type { AdminBaby } from '../api/types'
import { date, useAdmin } from './useAdmin'

/** Babies with their caregivers and how much has been logged — counts only, never the entries. */
export default function BabiesPage() {
  const { data, error } = useAdmin<{ babies: AdminBaby[] }>('/admin/babies')

  return (
    <div className="overflow-hidden rounded-xl bg-white shadow-sm ring-1 ring-emerald-900/5">
      {error && <p className="p-4 text-sm text-rose-600">{error}</p>}
      <table className="w-full text-left text-sm">
        <thead className="bg-emerald-50/60 text-xs uppercase tracking-wide text-slate-500">
          <tr>
            <th className="px-4 py-3">Name</th>
            <th className="px-4 py-3">Geboren</th>
            <th className="px-4 py-3">Bezugspersonen</th>
            <th className="px-4 py-3 text-right">Mahlzeiten</th>
            <th className="px-4 py-3 text-right">Windeln</th>
            <th className="px-4 py-3 text-right">Wiegungen</th>
          </tr>
        </thead>
        <tbody className="divide-y divide-slate-100">
          {data?.babies.map((b) => (
            <tr key={b.id}>
              <td className="px-4 py-3 font-medium text-slate-700">{b.name}</td>
              <td className="px-4 py-3 text-slate-500">{date(b.birthDate)}</td>
              <td className="px-4 py-3 text-slate-500">{b.caregivers.map((c) => c.email).join(', ')}</td>
              <td className="px-4 py-3 text-right text-slate-500">{b.feedings}</td>
              <td className="px-4 py-3 text-right text-slate-500">{b.diapers}</td>
              <td className="px-4 py-3 text-right text-slate-500">{b.weights}</td>
            </tr>
          ))}
        </tbody>
      </table>
      {data?.babies.length === 0 && <p className="p-6 text-center text-sm text-slate-400">Keine Babys.</p>}
    </div>
  )
}
