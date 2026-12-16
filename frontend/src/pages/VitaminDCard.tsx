import { useState } from 'react'
import { api, ApiError } from '../api/client'
import type { VitaminDDose } from '../api/types'
import { useAuth } from '../auth/AuthContext'
import { SunIcon } from '../components/Icons'
import { Button, Card } from '../components/ui'
import { time, todayStartIso } from '../lib/format'

/**
 * Today's vitamin D: one tap when given, and who gave it when for the other parent. Both phones
 * tapping at once get a 409 from the second; reloading then shows the first one's tick.
 */
export default function VitaminDCard({ babyId, dose, onChanged }: { babyId: number; dose: VitaminDDose | null; onChanged: () => Promise<void> }) {
  const { user } = useAuth()
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState<string | null>(null)

  async function act(request: () => Promise<unknown>) {
    setBusy(true)
    setError(null)
    try {
      await request()
    } catch (e) {
      if (!(e instanceof ApiError && e.status === 409)) setError(e instanceof ApiError ? e.message : 'Das hat nicht geklappt.')
    } finally {
      await onChanged().catch(() => {})
      setBusy(false)
    }
  }

  const by = dose?.createdBy ? (dose.createdBy === user?.email ? 'dir' : dose.createdBy.split('@')[0]) : null

  return (
    <Card tone={dose ? 'plain' : 'soft'} className="flex items-center gap-3">
      <div className={`rounded-xl p-2 ${dose ? 'bg-emerald-50 text-emerald-600' : 'bg-surface text-emerald-600'}`}>
        <SunIcon />
      </div>
      <div className="min-w-0 flex-1">
        <p className="text-xs font-bold uppercase tracking-wide text-slate-400">Vitamin D</p>
        {dose ? (
          <p className="font-semibold text-slate-700">
            ✓ Um {time(dose.givenAt)}
            {by && <span className="font-normal text-slate-500"> von {by}</span>}
          </p>
        ) : (
          <p className="font-semibold text-slate-700">Heute noch nicht gegeben</p>
        )}
        {error && <p className="text-sm text-rose-600">{error}</p>}
      </div>
      {dose ? (
        <button disabled={busy} onClick={() => act(() => api.del(`/vitamin-d/${dose.id}`))} className="shrink-0 text-sm font-semibold text-slate-500 disabled:opacity-50">
          Rückgängig
        </button>
      ) : (
        <Button disabled={busy} className="shrink-0 py-2" onClick={() => act(() => api.post(`/babies/${babyId}/vitamin-d`, { since: todayStartIso() }))}>
          Gegeben
        </Button>
      )}
    </Card>
  )
}
